// =====================================================================
// src/debts/dto/writeoff-debt.dto.ts
// =====================================================================
// Body for POST /v1/debts/:id/writeoff
// =====================================================================

import { IsString, MinLength, IsUUID } from 'class-validator';

export class WriteoffDebtDto {
  @IsString()
  @MinLength(16, { message: 'reason must be at least 16 characters (audit requirement)' })
  reason!: string;

  @IsUUID('4')
  idempotency_key!: string;
}
