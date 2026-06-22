// =====================================================================
// src/debts/mappers.ts
// =====================================================================
// Row -> DTO converters. Decimal strings preserved exactly (no floats).
// =====================================================================

import { DebtRow, DebtWithBalance, PaymentRow } from './types/debt.types';
import { DebtStatus, isBlockingDebtStatus } from './types/debt-status.enum';

export function toDebtResponse(d: DebtWithBalance | (DebtRow & {
  allocated_amount: string;
  outstanding_amount: string;
})) {
  return {
    id: d.id,
    activation_id: d.activation_id,
    user_id: d.user_id,
    service_id: d.service_id,
    manager_id: d.manager_id,
    status: d.status as DebtStatus,
    currency: d.currency,
    original_amount: d.original_amount,
    allocated_amount: d.allocated_amount,
    outstanding_amount: d.outstanding_amount,
    due_at: d.due_at.toISOString(),
    grace_until: d.grace_until.toISOString(),
    enforced_at: d.enforced_at ? d.enforced_at.toISOString() : null,
    closed_at: d.closed_at ? d.closed_at.toISOString() : null,
    written_off_at: d.written_off_at ? d.written_off_at.toISOString() : null,
    created_at: d.created_at.toISOString(),
    updated_at: d.updated_at.toISOString(),
  };
}

export function toDebtStatusResponse(row: {
  debt_id: string;
  user_id: string;
  activation_id: string;
  status: DebtStatus;
  outstanding_amount: string;
  currency: string;
  due_at: Date;
  grace_until: Date;
}) {
  const outstanding = BigInt(
    row.outstanding_amount.replace('.', '').padEnd(1, '0').split('.')[0].padEnd(
      row.outstanding_amount.split('.')[0].length + 4,
      '0',
    ),
  );
  return {
    debt_id: row.debt_id,
    user_id: row.user_id,
    activation_id: row.activation_id,
    status: row.status,
    outstanding_amount: row.outstanding_amount,
    currency: row.currency,
    due_at: row.due_at.toISOString(),
    grace_until: row.grace_until.toISOString(),
    is_blocking: isBlockingDebtStatus(row.status) && outstanding > 0n,
    is_suspended: row.status === DebtStatus.Suspended,
  };
}

export function toPaymentResponse(
  p: PaymentRow & { remaining_unallocated?: string },
) {
  return {
    id: p.id,
    status: p.status,
    amount: p.amount,
    currency: p.currency,
    user_id: p.user_id,
    manager_id: p.manager_id,
    method: p.method,
    external_ref: p.external_ref,
    remaining_unallocated: p.remaining_unallocated ?? p.amount,
    received_at: p.received_at.toISOString(),
    created_at: p.created_at.toISOString(),
  };
}
