// =====================================================================
// src/debts/dto/enforce-debt.dto.ts
// =====================================================================
// Body for POST /v1/debts/:id/enforce
// =====================================================================

import { IsIn, IsString, MinLength, IsUUID } from 'class-validator';

export type EnforceAction = 'suspend' | 'reinstate';

export class EnforceDebtDto {
  @IsIn(['suspend', 'reinstate'])
  action!: EnforceAction;

  @IsString()
  @MinLength(16, { message: 'reason must be at least 16 characters (audit requirement)' })
  reason!: string;

  @IsUUID('4')
  idempotency_key!: string;
}
