// =====================================================================
// src/debts/dto/create-debt.dto.ts
// =====================================================================
// Body for POST /internal/v1/activations/:activation_id/debt
// Internal-only — called by Activation Module inside its DB transaction.
// =====================================================================

import {
  IsUUID,
  IsString,
  IsNotEmpty,
  Length,
  IsPositive,
  IsISO4217CurrencyCode,
  IsDateString,
  IsInt,
  Min,
  Max,
} from 'class-validator';
import { Type } from 'class-transformer';

export class CreateDebtDto {
  @IsUUID('4')
  service_id!: string;

  @IsUUID('4')
  user_id!: string;

  @IsUUID('4')
  manager_id!: string;

  @IsISO4217CurrencyCode()
  currency!: string;

  @IsString()
  @IsNotEmpty()
  amount!: string; // decimal string, e.g. "1500.00"

  @IsDateString()
  due_at!: string; // ISO-8601 UTC

  @IsInt()
  @Min(0)
  @Max(720) // max 30 days
  @Type(() => Number)
  grace_period_hours!: number;

  @IsUUID('4')
  idempotency_key!: string;
}
