-- =====================================================================
-- Migration 013 — Debt System
-- RADIUS-SYS — ISP control layer
-- =====================================================================
--
-- Adds the Debt System tables. Reuses the existing ledger_entries,
-- outbox, audit_log, and idempotency_keys tables — does NOT create
-- duplicates.
--
-- STRICT RULES enforced:
--   * NO stored balance columns
--   * Outstanding balance is ALWAYS derived:
--       outstanding(debt) = original_amount - SUM(payment_allocations.amount)
--   * Original amount is the contract principal at activation time.
--     It is an attribute of the debt, NOT a derived balance.
--   * One open debt per activation (UNIQUE partial index).
--   * All time fields are TIMESTAMPTZ (UTC stored, local rendered).
--
-- This migration is idempotent: safe to re-run.
-- =====================================================================

BEGIN;

-- ---------------------------------------------------------------------
-- ENUM types
-- ---------------------------------------------------------------------
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'debt_status') THEN
    CREATE TYPE debt_status AS ENUM (
      'active_with_debt',
      'overdue',
      'suspended',
      'cleared'
    );
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'payment_status') THEN
    CREATE TYPE payment_status AS ENUM (
      'received',
      'allocated',
      'reversed'
    );
  END IF;
END
$$;

-- ---------------------------------------------------------------------
-- TABLE: debts
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS debts (
  id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id               UUID NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  activation_id           UUID NOT NULL REFERENCES activations(id) ON DELETE RESTRICT,
  user_id                 UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  service_id              UUID NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
  manager_id              UUID NOT NULL REFERENCES managers(id) ON DELETE RESTRICT,

  currency                CHAR(3) NOT NULL,
  original_amount         NUMERIC(18,4) NOT NULL CHECK (original_amount > 0),

  due_at                  TIMESTAMPTZ NOT NULL,
  grace_until             TIMESTAMPTZ NOT NULL,

  status                  debt_status NOT NULL DEFAULT 'active_with_debt',

  enforced_at             TIMESTAMPTZ,
  closed_at               TIMESTAMPTZ,
  written_off_at          TIMESTAMPTZ,

  -- Failure-tracking columns for reconciliation cron
  suspend_failed_at       TIMESTAMPTZ,
  suspend_failure_reason  TEXT,
  suspend_retry_count     INTEGER NOT NULL DEFAULT 0,

  reactivate_failed_at    TIMESTAMPTZ,
  reactivate_failure_reason TEXT,
  reactivate_retry_count  INTEGER NOT NULL DEFAULT 0,

  created_at              TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at              TIMESTAMPTZ NOT NULL DEFAULT now(),
  created_by              UUID NOT NULL,
  version                 INTEGER NOT NULL DEFAULT 1,

  CONSTRAINT debts_grace_after_due CHECK (grace_until >= due_at)
);

-- One open debt per activation (cleared debts don't count)
CREATE UNIQUE INDEX IF NOT EXISTS debts_one_open_per_activation
  ON debts (activation_id)
  WHERE status <> 'cleared';

-- Overdue sweep: find active_with_debt rows past due
CREATE INDEX IF NOT EXISTS debts_overdue_sweep
  ON debts (tenant_id, due_at)
  WHERE status = 'active_with_debt';

-- Enforcement sweep: find overdue rows past grace
CREATE INDEX IF NOT EXISTS debts_enforcement_sweep
  ON debts (tenant_id, grace_until)
  WHERE status = 'overdue';

-- Reconciliation sweep: find rows where core-engine calls failed
CREATE INDEX IF NOT EXISTS debts_reconcile_suspend
  ON debts (tenant_id, suspend_failed_at)
  WHERE suspend_failed_at IS NOT NULL;

CREATE INDEX IF NOT EXISTS debts_reconcile_reactivate
  ON debts (tenant_id, reactivate_failed_at)
  WHERE reactivate_failed_at IS NOT NULL;

-- List by user
CREATE INDEX IF NOT EXISTS debts_by_user
  ON debts (tenant_id, user_id, status);

-- ---------------------------------------------------------------------
-- TABLE: payments
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payments (
  id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       UUID NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  user_id         UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  manager_id      UUID NOT NULL REFERENCES managers(id) ON DELETE RESTRICT,

  currency        CHAR(3) NOT NULL,
  amount          NUMERIC(18,4) NOT NULL CHECK (amount > 0),
  method          TEXT NOT NULL,
  external_ref    TEXT,

  status          payment_status NOT NULL DEFAULT 'received',
  received_at     TIMESTAMPTZ NOT NULL DEFAULT now(),

  created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
  created_by      UUID NOT NULL
);

CREATE INDEX IF NOT EXISTS payments_by_user
  ON payments (tenant_id, user_id, status);

CREATE INDEX IF NOT EXISTS payments_by_received_at
  ON payments (tenant_id, received_at DESC);

-- ---------------------------------------------------------------------
-- TABLE: payment_allocations
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payment_allocations (
  id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       UUID NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
  payment_id      UUID NOT NULL REFERENCES payments(id) ON DELETE CASCADE,
  debt_id         UUID NOT NULL REFERENCES debts(id) ON DELETE RESTRICT,
  amount          NUMERIC(18,4) NOT NULL CHECK (amount > 0),
  allocated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
  allocated_by    UUID NOT NULL,

  CONSTRAINT payment_allocations_unique_per_debt UNIQUE (payment_id, debt_id)
);

CREATE INDEX IF NOT EXISTS payment_allocations_by_debt
  ON payment_allocations (tenant_id, debt_id);

CREATE INDEX IF NOT EXISTS payment_allocations_by_payment
  ON payment_allocations (payment_id);

-- ---------------------------------------------------------------------
-- Trigger: keep updated_at fresh on debts
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION debts_touch_updated_at()
RETURNS TRIGGER AS $$
BEGIN
  NEW.updated_at := now();
  NEW.version    := COALESCE(OLD.version, 0) + 1;
  RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_debts_updated_at ON debts;
CREATE TRIGGER trg_debts_updated_at
  BEFORE UPDATE ON debts
  FOR EACH ROW EXECUTE FUNCTION debts_touch_updated_at();

-- ---------------------------------------------------------------------
-- View (read-only convenience): debt_outstanding
--
-- Computes outstanding = original_amount - SUM(allocations).
-- This is the ONLY source of truth for balances. NEVER persist.
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_debt_outstanding AS
SELECT
  d.id                                                    AS debt_id,
  d.tenant_id,
  d.activation_id,
  d.user_id,
  d.manager_id,
  d.currency,
  d.original_amount,
  COALESCE(SUM(pa.amount), 0)                             AS allocated_amount,
  d.original_amount - COALESCE(SUM(pa.amount), 0)         AS outstanding_amount
FROM debts d
LEFT JOIN payment_allocations pa
  ON pa.debt_id = d.id
  AND pa.tenant_id = d.tenant_id
GROUP BY d.id;

COMMENT ON TABLE debts IS
  'Debt System — one row per obligation tied to an activation. NO stored balance; use v_debt_outstanding.';
COMMENT ON TABLE payments IS
  'Debt System — money received from a user. Does NOT know which debt it pays; that is payment_allocations job.';
COMMENT ON TABLE payment_allocations IS
  'Debt System — binds a payment to a debt with a portion of the payment amount.';
COMMENT ON VIEW v_debt_outstanding IS
  'Read-only view computing outstanding = original_amount - SUM(allocations). NEVER materialize or persist.';

COMMIT;
