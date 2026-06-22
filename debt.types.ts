// =====================================================================
// src/debts/types/debt.types.ts
// =====================================================================
// Internal row shapes — mirror the database schema exactly.
// All amounts are NUMERIC strings (decimal-safe, never floats).
// =====================================================================

import { DebtStatus } from './debt-status.enum';
import { PaymentStatus, PaymentMethod } from './payment-status.enum';

export interface DebtRow {
  id: string;
  tenant_id: string;
  activation_id: string;
  user_id: string;
  service_id: string;
  manager_id: string;

  currency: string;
  original_amount: string;

  due_at: Date;
  grace_until: Date;

  status: DebtStatus;

  enforced_at: Date | null;
  closed_at: Date | null;
  written_off_at: Date | null;

  suspend_failed_at: Date | null;
  suspend_failure_reason: string | null;
  suspend_retry_count: number;

  reactivate_failed_at: Date | null;
  reactivate_failure_reason: string | null;
  reactivate_retry_count: number;

  created_at: Date;
  updated_at: Date;
  created_by: string;
  version: number;
}

export interface PaymentRow {
  id: string;
  tenant_id: string;
  user_id: string;
  manager_id: string;

  currency: string;
  amount: string;
  method: PaymentMethod | string;
  external_ref: string | null;

  status: PaymentStatus;
  received_at: Date;

  created_at: Date;
  created_by: string;
}

export interface PaymentAllocationRow {
  id: string;
  tenant_id: string;
  payment_id: string;
  debt_id: string;
  amount: string;
  allocated_at: Date;
  allocated_by: string;
}

/**
 * Debt with computed monetary figures.
 * outstanding_amount is ALWAYS derived — never persist this shape.
 */
export interface DebtWithBalance extends DebtRow {
  allocated_amount: string;
  outstanding_amount: string;
}

export interface DebtAllocationSummary {
  id: string;
  payment_id: string;
  amount: string;
  allocated_at: Date;
}

// Outbox event names — single source of truth.
export const DEBT_OUTBOX_EVENTS = {
  DebtCreated: 'debt.created',
  DebtOverdue: 'debt.overdue',
  DebtPaid: 'debt.paid',
  DebtClosed: 'debt.closed',
  DebtWrittenOff: 'debt.written_off',
  ServiceSuspendedDueDebt: 'service.suspended_due_debt',
  PaymentReceived: 'payment.received',
  PaymentAllocated: 'payment.allocated',
} as const;

export type DebtOutboxEventName =
  (typeof DEBT_OUTBOX_EVENTS)[keyof typeof DEBT_OUTBOX_EVENTS];

// Ledger entry types this module emits into the existing ledger_entries table.
export const DEBT_LEDGER_ENTRY_TYPES = {
  DebtOpened: 'debt.opened',
  PaymentReceived: 'payment.received',
  PaymentAllocated: 'payment.allocated',
  DebtClosed: 'debt.closed',
  DebtWrittenOff: 'debt.written_off',
} as const;

// Account IDs from the Billing chart of accounts.
// REPLACE with real values during deployment.
export const LEDGER_ACCOUNTS = {
  AR: '1100', // Accounts Receivable
  Cash: '1000',
  UnallocatedPayments: '1099',
  DeferredRevenue: '4000',
  Revenue: '4100',
  BadDebt: '5300',
} as const;
