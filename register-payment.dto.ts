// =====================================================================
// src/debts/dto/register-payment.dto.ts
// =====================================================================
// Body for POST /v1/payments
// =====================================================================

import {
  IsUUID,
  IsString,
  IsNotEmpty,
  IsISO4217CurrencyCode,
  IsIn,
  IsOptional,
  IsDateString,
  MaxLength,
} from 'class-validator';
import { PaymentMethod } from '../types/payment-status.enum';

export class RegisterPaymentDto {
  @IsUUID('4')
  user_id!: string;

  @IsUUID('4')
  manager_id!: string;

  @IsISO4217CurrencyCode()
  currency!: string;

  @IsString()
  @IsNotEmpty()
  amount!: string; // decimal string

  @IsIn(Object.values(PaymentMethod))
  method!: PaymentMethod;

  @IsOptional()
  @IsString()
  @MaxLength(256)
  external_ref?: string;

  @IsOptional()
  @IsDateString()
  received_at?: string;

  @IsUUID('4')
  idempotency_key!: string;
}
