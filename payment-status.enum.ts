// =====================================================================
// src/debts/types/payment-status.enum.ts
// =====================================================================

export enum PaymentStatus {
  Received = 'received',
  Allocated = 'allocated',
  Reversed = 'reversed',
}

export const PAYMENT_STATUS_VALUES = Object.values(PaymentStatus);

export enum PaymentMethod {
  Cash = 'cash',
  BankTransfer = 'bank_transfer',
  Card = 'card',
  MobileMoney = 'mobile_money',
  Agent = 'agent',
}
