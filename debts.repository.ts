// =====================================================================
// src/debts/debts.repository.ts
// =====================================================================
// Raw SQL data access. NO ORM. Every query is parameterized.
// All write methods expect a `client` (transaction client) so the
// caller controls the transaction boundary.
// =====================================================================

import { Injectable, Inject } from '@nestjs/common';
import { Pool, PoolClient } from 'pg';
import { PG_POOL } from '../database/database.constants';
import { DebtRow, PaymentRow, PaymentAllocationRow, DebtWithBalance } from './types/debt.types';
import { DebtStatus } from './types/debt-status.enum';
import { PaymentStatus } from './types/payment-status.enum';

type Tx = Pool | PoolClient;

@Injectable()
export class DebtsRepository {
  constructor(@Inject(PG_POOL) private readonly pool: Pool) {}

  // -------------------------------------------------------------------
  // DEBTS
  // -------------------------------------------------------------------

  async findOpenDebtByActivation(
    tx: Tx,
    tenantId: string,
    activationId: string,
  ): Promise<DebtRow | null> {
    const sql = `
      SELECT * FROM debts
      WHERE tenant_id = $1
        AND activation_id = $2
        AND status <> 'cleared'
      LIMIT 1
    `;
    const { rows } = await tx.query(sql, [tenantId, activationId]);
    return rows[0] ?? null;
  }

  async findDebtById(
    tx: Tx,
    tenantId: string,
    debtId: string,
    forUpdate = false,
  ): Promise<DebtRow | null> {
    const sql = `
      SELECT * FROM debts
      WHERE tenant_id = $1 AND id = $2
      ${forUpdate ? 'FOR UPDATE' : ''}
    `;
    const { rows } = await tx.query(sql, [tenantId, debtId]);
    return rows[0] ?? null;
  }

  async insertDebt(
    tx: Tx,
    data: {
      tenantId: string;
      activationId: string;
      userId: string;
      serviceId: string;
      managerId: string;
      currency: string;
      originalAmount: string;
      dueAt: Date;
      graceUntil: Date;
      createdBy: string;
    },
  ): Promise<DebtRow> {
    const sql = `
      INSERT INTO debts (
        tenant_id, activation_id, user_id, service_id, manager_id,
        currency, original_amount, due_at, grace_until, created_by
      )
      VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10)
      RETURNING *
    `;
    const { rows } = await tx.query(sql, [
      data.tenantId,
      data.activationId,
      data.userId,
      data.serviceId,
      data.managerId,
      data.currency,
      data.originalAmount,
      data.dueAt,
      data.graceUntil,
      data.createdBy,
    ]);
    return rows[0];
  }

  async updateDebtStatus(
    tx: Tx,
    tenantId: string,
    debtId: string,
    expectedStatus: DebtStatus,
    newStatus: DebtStatus,
    extra: Partial<{
      enforced_at: Date | null;
      closed_at: Date | null;
      written_off_at: Date | null;
      suspend_failed_at: Date | null;
      suspend_failure_reason: string | null;
      suspend_retry_count: number;
      reactivate_failed_at: Date | null;
      reactivate_failure_reason: string | null;
      reactivate_retry_count: number;
    }> = {},
  ): Promise<DebtRow | null> {
    const sets: string[] = ['status = $3'];
    const params: unknown[] = [tenantId, debtId, newStatus];
    let i = 4;

    for (const [col, val] of Object.entries(extra)) {
      if (val === undefined) continue;
      sets.push(`${col} = $${i}`);
      params.push(val);
      i++;
    }

    const sql = `
      UPDATE debts
      SET ${sets.join(', ')}
      WHERE tenant_id = $1
        AND id = $2
        AND status = $3
      RETURNING *
    `;
    const { rows } = await tx.query(sql, params);
    return rows[0] ?? null;
  }

  async clearReactivateFailure(
    tx: Tx,
    tenantId: string,
    debtId: string,
  ): Promise<void> {
    await tx.query(
      `UPDATE debts
         SET reactivate_failed_at = NULL,
             reactivate_failure_reason = NULL
       WHERE tenant_id = $1 AND id = $2`,
      [tenantId, debtId],
    );
  }

  async clearSuspendFailure(
    tx: Tx,
    tenantId: string,
    debtId: string,
  ): Promise<void> {
    await tx.query(
      `UPDATE debts
         SET suspend_failed_at = NULL,
             suspend_failure_reason = NULL
       WHERE tenant_id = $1 AND id = $2`,
      [tenantId, debtId],
    );
  }

  /**
   * Returns debts with their computed outstanding amount.
   * Uses v_debt_outstanding view. NEVER persists the result.
   */
  async listDebtsWithBalance(
    tx: Tx,
    tenantId: string,
    opts: {
      userId?: string;
      statuses?: DebtStatus[];
      cursor?: string;
      limit: number;
    },
  ): Promise<{ items: DebtWithBalance[]; nextCursor: string | null }> {
    const params: unknown[] = [tenantId];
    const where: string[] = ['d.tenant_id = $1'];

    if (opts.userId) {
      params.push(opts.userId);
      where.push(`d.user_id = $${params.length}`);
    }

    if (opts.statuses && opts.statuses.length > 0) {
      params.push(opts.statuses);
      where.push(`d.status = ANY($${params.length}::debt_status[])`);
    }

    if (opts.cursor) {
      const decoded = Buffer.from(opts.cursor, 'base64').toString('utf8');
      params.push(decoded);
      where.push(`d.created_at < $${params.length}`);
    }

    params.push(opts.limit + 1);
    const limitParam = params.length;

    const sql = `
      SELECT
        d.*,
        COALESCE(v.allocated_amount, 0)::text   AS allocated_amount,
        COALESCE(v.outstanding_amount, 0)::text AS outstanding_amount
      FROM debts d
      LEFT JOIN v_debt_outstanding v ON v.debt_id = d.id
      WHERE ${where.join(' AND ')}
      ORDER BY d.created_at DESC
      LIMIT $${limitParam}
    `;
    const { rows } = await tx.query<DebtWithBalance>(sql, params);

    let nextCursor: string | null = null;
    if (rows.length > opts.limit) {
      const last = rows[opts.limit - 1];
      nextCursor = Buffer.from(last.created_at.toISOString()).toString('base64');
    }
    return { items: rows.slice(0, opts.limit), nextCursor };
  }

  async getDebtWithBalance(
    tx: Tx,
    tenantId: string,
    debtId: string,
  ): Promise<DebtWithBalance | null> {
    const sql = `
      SELECT
        d.*,
        COALESCE(v.allocated_amount, 0)::text   AS allocated_amount,
        COALESCE(v.outstanding_amount, 0)::text AS outstanding_amount
      FROM debts d
      LEFT JOIN v_debt_outstanding v ON v.debt_id = d.id
      WHERE d.tenant_id = $1 AND d.id = $2
    `;
    const { rows } = await tx.query<DebtWithBalance>(sql, [tenantId, debtId]);
    return rows[0] ?? null;
  }

  async getDebtStatusFast(
    tx: Tx,
    tenantId: string,
    debtId: string,
  ): Promise<{
    debt_id: string;
    user_id: string;
    activation_id: string;
    status: DebtStatus;
    outstanding_amount: string;
    currency: string;
    due_at: Date;
    grace_until: Date;
  } | null> {
    const sql = `
      SELECT
        d.id               AS debt_id,
        d.user_id,
        d.activation_id,
        d.status,
        COALESCE(v.outstanding_amount, 0)::text AS outstanding_amount,
        d.currency,
        d.due_at,
        d.grace_until
      FROM debts d
      LEFT JOIN v_debt_outstanding v ON v.debt_id = d.id
      WHERE d.tenant_id = $1 AND d.id = $2
    `;
    const { rows } = await tx.query(sql, [tenantId, debtId]);
    return rows[0] ?? null;
  }

  async getActiveDebtForUser(
    tx: Tx,
    tenantId: string,
    userId: string,
  ): Promise<DebtWithBalance | null> {
    const sql = `
      SELECT
        d.*,
        COALESCE(v.allocated_amount, 0)::text   AS allocated_amount,
        COALESCE(v.outstanding_amount, 0)::text AS outstanding_amount
      FROM debts d
      LEFT JOIN v_debt_outstanding v ON v.debt_id = d.id
      WHERE d.tenant_id = $1
        AND d.user_id = $2
        AND d.status <> 'cleared'
      ORDER BY d.due_at ASC
      LIMIT 1
    `;
    const { rows } = await tx.query<DebtWithBalance>(sql, [tenantId, userId]);
    return rows[0] ?? null;
  }

  // -------------------------------------------------------------------
  // Sweep queries — used by cron jobs.
  // FOR UPDATE SKIP LOCKED makes them safe across replicas.
  // -------------------------------------------------------------------

  async claimOverdueBatch(
    tx: Tx,
    tenantId: string,
    batchSize: number,
  ): Promise<DebtRow[]> {
    const sql = `
      WITH candidates AS (
        SELECT id
        FROM debts
        WHERE tenant_id = $1
          AND status = 'active_with_debt'
          AND due_at < now()
        ORDER BY due_at
        LIMIT $2
        FOR UPDATE SKIP LOCKED
      )
      UPDATE debts d
      SET status = 'overdue'
      FROM candidates c
      WHERE d.id = c.id
      RETURNING d.*
    `;
    const { rows } = await tx.query(sql, [tenantId, batchSize]);
    return rows;
  }

  async claimEnforcementBatch(
    tx: Tx,
    tenantId: string,
    batchSize: number,
  ): Promise<DebtRow[]> {
    const sql = `
      WITH candidates AS (
        SELECT id
        FROM debts
        WHERE tenant_id = $1
          AND status = 'overdue'
          AND grace_until < now()
        ORDER BY grace_until
        LIMIT $2
        FOR UPDATE SKIP LOCKED
      )
      UPDATE debts d
      SET status = 'suspended',
        enforced_at = now()
      FROM candidates c
      WHERE d.id = c.id
      RETURNING d.*
    `;
    const { rows } = await tx.query(sql, [tenantId, batchSize]);
    return rows;
  }

  async claimFailedSuspends(
    tx: Tx,
    tenantId: string,
    maxRetries: number,
    batchSize: number,
  ): Promise<DebtRow[]> {
    const sql = `
      SELECT *
      FROM debts
      WHERE tenant_id = $1
        AND status = 'suspended'
        AND suspend_failed_at IS NOT NULL
        AND suspend_retry_count < $2
      ORDER BY suspend_failed_at
      LIMIT $3
      FOR UPDATE SKIP LOCKED
    `;
    const { rows } = await tx.query(sql, [tenantId, maxRetries, batchSize]);
    return rows;
  }

  async claimFailedReactivates(
    tx: Tx,
    tenantId: string,
    maxRetries: number,
    batchSize: number,
  ): Promise<DebtRow[]> {
    const sql = `
      SELECT *
      FROM debts
      WHERE tenant_id = $1
        AND status = 'cleared'
        AND reactivate_failed_at IS NOT NULL
        AND reactivate_retry_count < $2
      ORDER BY reactivate_failed_at
      LIMIT $3
      FOR UPDATE SKIP LOCKED
    `;
    const { rows } = await tx.query(sql, [tenantId, maxRetries, batchSize]);
    return rows;
  }

  // -------------------------------------------------------------------
  // PAYMENTS
  // -------------------------------------------------------------------

  async insertPayment(
    tx: Tx,
    data: {
      tenantId: string;
      userId: string;
      managerId: string;
      currency: string;
      amount: string;
      method: string;
      externalRef: string | null;
      receivedAt: Date;
      createdBy: string;
    },
  ): Promise<PaymentRow> {
    const sql = `
      INSERT INTO payments (
        tenant_id, user_id, manager_id, currency, amount,
        method, external_ref, received_at, created_by
      )
      VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9)
      RETURNING *
    `;
    const { rows } = await tx.query(sql, [
      data.tenantId,
      data.userId,
      data.managerId,
      data.currency,
      data.amount,
      data.method,
      data.externalRef,
      data.receivedAt,
      data.createdBy,
    ]);
    return rows[0];
  }

  async findPaymentById(
    tx: Tx,
    tenantId: string,
    paymentId: string,
    forUpdate = false,
  ): Promise<PaymentRow | null> {
    const sql = `
      SELECT * FROM payments
      WHERE tenant_id = $1 AND id = $2
      ${forUpdate ? 'FOR UPDATE' : ''}
    `;
    const { rows } = await tx.query(sql, [tenantId, paymentId]);
    return rows[0] ?? null;
  }

  async getPaymentRemainingUnallocated(
    tx: Tx,
    tenantId: string,
    paymentId: string,
  ): Promise<string> {
    const sql = `
      SELECT
        p.amount - COALESCE(SUM(pa.amount), 0) AS remaining
      FROM payments p
      LEFT JOIN payment_allocations pa
        ON pa.payment_id = p.id AND pa.tenant_id = p.tenant_id
      WHERE p.tenant_id = $1 AND p.id = $2
      GROUP BY p.id
    `;
    const { rows } = await tx.query(sql, [tenantId, paymentId]);
    return rows[0]?.remaining ?? '0';
  }

  async markPaymentAllocated(
    tx: Tx,
    tenantId: string,
    paymentId: string,
  ): Promise<void> {
    await tx.query(
      `UPDATE payments
         SET status = 'allocated'
       WHERE tenant_id = $1 AND id = $2 AND status = 'received'`,
      [tenantId, paymentId],
    );
  }

  // -------------------------------------------------------------------
  // PAYMENT_ALLOCATIONS
  // -------------------------------------------------------------------

  async insertAllocation(
    tx: Tx,
    data: {
      tenantId: string;
      paymentId: string;
      debtId: string;
      amount: string;
      allocatedBy: string;
    },
  ): Promise<PaymentAllocationRow> {
    const sql = `
      INSERT INTO payment_allocations (
        tenant_id, payment_id, debt_id, amount, allocated_by
      )
      VALUES ($1, $2, $3, $4, $5)
      RETURNING *
    `;
    const { rows } = await tx.query(sql, [
      data.tenantId,
      data.paymentId,
      data.debtId,
      data.amount,
      data.allocatedBy,
    ]);
    return rows[0];
  }

  async listAllocationsByDebt(
    tx: Tx,
    tenantId: string,
    debtId: string,
  ): Promise<PaymentAllocationRow[]> {
    const { rows } = await tx.query(
      `SELECT * FROM payment_allocations
        WHERE tenant_id = $1 AND debt_id = $2
        ORDER BY allocated_at DESC`,
      [tenantId, debtId],
    );
    return rows;
  }

  /**
   * Find the next debt to auto-allocate against.
   * Oldest open debt first. Locked for update.
   */
  async pickNextDebtForAllocation(
    tx: Tx,
    tenantId: string,
    userId: string,
    excludeDebtId: string | null,
  ): Promise<DebtRow | null> {
    const params: unknown[] = [tenantId, userId];
    let exclude = '';
    if (excludeDebtId) {
      params.push(excludeDebtId);
      exclude = `AND id <> $${params.length}`;
    }
    const sql = `
      SELECT * FROM debts
      WHERE tenant_id = $1
        AND user_id = $2
        AND status IN ('active_with_debt', 'overdue')
        ${exclude}
      ORDER BY due_at ASC
      LIMIT 1
      FOR UPDATE
    `;
    const { rows } = await tx.query(sql, params);
    return rows[0] ?? null;
  }
}
