// =====================================================================
// src/debts/dto/list-debts.query.ts
// =====================================================================
// Query params for GET /v1/users/:id/debts and GET /v1/debts?user_id=...
// =====================================================================

import { IsOptional, IsIn, IsInt, Min, Max, IsString, IsUUID } from 'class-validator';
import { Type } from 'class-transformer';
import { DEBT_STATUS_VALUES, DebtStatus } from '../types/debt-status.enum';

export class ListDebtsQueryDto {
  @IsOptional()
  @IsUUID('4')
  user_id?: string;

  @IsOptional()
  @IsIn(DEBT_STATUS_VALUES, { each: true })
  status?: DebtStatus | DebtStatus[];

  @IsOptional()
  @IsString()
  cursor?: string;

  @IsOptional()
  @IsInt()
  @Min(1)
  @Max(200)
  @Type(() => Number)
  limit?: number = 50;
}
