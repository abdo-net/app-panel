// =====================================================================
// src/debts/types/debt-status.enum.ts
// =====================================================================
// Allowed debt statuses. EXACTLY these four — no more.
// =====================================================================

export enum DebtStatus {
  ActiveWithDebt = 'active_with_debt',
  Overdue = 'overdue',
  Suspended = 'suspended',
  Cleared = 'cleared',
}

export const DEBT_STATUS_VALUES = Object.values(DebtStatus);

export function isTerminalDebtStatus(s: DebtStatus): boolean {
  // 'cleared' is the only soft-terminal state — debt is closed but ledger history remains.
  // 'written_off' is tracked via written_off_at column, not as a separate enum value.
  return s === DebtStatus.Cleared;
}

export function isBlockingDebtStatus(s: DebtStatus): boolean {
  return s === DebtStatus.Overdue || s === DebtStatus.Suspended;
}

export function canTransitionTo(from: DebtStatus, to: DebtStatus): boolean {
  const ALLOWED: Record<DebtStatus, ReadonlyArray<DebtStatus>> = {
    [DebtStatus.ActiveWithDebt]: [DebtStatus.Overdue, DebtStatus.Cleared, DebtStatus.Suspended],
    [DebtStatus.Overdue]: [DebtStatus.Suspended, DebtStatus.Cleared],
    [DebtStatus.Suspended]: [DebtStatus.Cleared],
    [DebtStatus.Cleared]: [], // terminal
  };
  return ALLOWED[from]?.includes(to) ?? false;
}
