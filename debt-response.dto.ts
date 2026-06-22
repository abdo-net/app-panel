// =====================================================================
// src/debts/dto/debt-response.dto.ts
// =====================================================================

import { DebtStatus } from '../types/debt-status.enum';

export class DebtResponseDto {
  id!: string;
  activation_id!: string;
  user_id!: string;
  service_id!: string;
  manager_id!: string;
  status!: DebtStatus;
  currency!: string;
  original_amount!: string;
  allocated_amount!: string;       // computed
  outstanding_amount!: string;     // computed
  due_at!: string;                 // ISO-8601 UTC
  grace_until!: string;            // ISO-8601 UTC
  enforced_at!: string | null;
  closed_at!: string | null;
  written_off_at!: string | null;
  created_at!: string;
  updated_at!: string;
}

export class DebtStatusResponseDto {
  debt_id!: string;
  user_id!: string;
  activation_id!: string;
  status!: DebtStatus;
  outstanding_amount!: string;
  currency!: string;
  due_at!: string;
  grace_until!: string;
  is_blocking!: boolean;
  is_suspended!: boolean;
}

export class PaymentResponseDto {
  id!: string;
  status!: string;
  amount!: string;
  remaining_unallocated!: string;
  currency!: string;
  user_id!: string;
  manager_id!: string;
  method!: string;
  external_ref!: string | null;
  received_at!: string;
  created_at!: string;
}

export class AllocateResponseDto {
  allocation_id!: string;
  payment_id!: string;
  debt_id!: string;
  amount!: string;
  payment_remaining_unallocated!: string;
  debt_outstanding_after!: string;
  debt_status_after!: DebtStatus;
}

export class EnforceResponseDto {
  debt_id!: string;
  previous_status!: DebtStatus;
  new_status!: DebtStatus;
  core_engine_called!: boolean;
  outbox_emitted!: string[];
}
