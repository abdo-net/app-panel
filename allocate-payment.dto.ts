// =====================================================================
// src/debts/dto/allocate-payment.dto.ts
// =====================================================================
// Body for POST /v1/payments/:id/allocate
// =====================================================================

import { IsUUID, IsString, IsNotEmpty, IsPositive } from 'class-validator';

export class AllocatePaymentDto {
  @IsUUID('4')
  debt_id!: string;

  @IsString()
  @IsNotEmpty()
  amount!: string; // decimal string, must be > 0

  @IsUUID('4')
  idempotency_key!: string;
}
