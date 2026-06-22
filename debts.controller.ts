// =====================================================================
// src/debts/debts.controller.ts
// =====================================================================
// HTTP surface. All routes wired into existing NestJS guards:
//   - JwtAuthGuard
//   - TenantScopeGuard     (extracts tenant_id + manager_scope)
//   - AclGuard             (role / scope checks)
//   - IdempotencyGuard     (rejects mutations without Idempotency-Key)
// =====================================================================

import {
  Controller,
  Get,
  Post,
  Body,
  Param,
  Query,
  UseGuards,
  HttpCode,
  ParseUUIDPipe,
} from '@nestjs/common';
import { DebtsService } from './debts.service';
import { CreateDebtDto } from './dto/create-debt.dto';
import { RegisterPaymentDto } from './dto/register-payment.dto';
import { AllocatePaymentDto } from './dto/allocate-payment.dto';
import { EnforceDebtDto } from './dto/enforce-debt.dto';
import { WriteoffDebtDto } from './dto/writeoff-debt.dto';
import { ListDebtsQueryDto } from './dto/list-debts.query';
import { JwtAuthGuard } from '../auth/jwt-auth.guard';
import { TenantScopeGuard } from '../tenant/tenant-scope.guard';
import { AclGuard } from '../acl/acl.guard';
import { IdempotencyGuard } from '../idempotency/idempotency.guard';
import { ActorId } from '../auth/actor.decorator';
import { ActivationClient } from '../integration/activation.client';

@Controller()
@UseGuards(JwtAuthGuard, TenantScopeGuard, AclGuard, IdempotencyGuard)
export class DebtsController {
  constructor(
    private readonly debts: DebtsService,
    private readonly activation: ActivationClient,
  ) {}

  // =====================================================================
  // INTERNAL — called by Activation Module during activation
  // =====================================================================
  @Post('internal/v1/activations/:activation_id/debt')
  @HttpCode(201)
  async createDebtForActivation(
    @Param('activation_id', ParseUUIDPipe) activationId: string,
    @Body() dto: CreateDebtDto,
    @ActorId() actorId: string,
  ) {
    const debt = await this.debts.createDebtForActivation(activationId, dto, actorId);
    return {
      data: {
        id: debt.id,
        activation_id: debt.activation_id,
        status: debt.status,
        original_amount: debt.original_amount,
        currency: debt.currency,
        due_at: debt.due_at.toISOString(),
        grace_until: debt.grace_until.toISOString(),
      },
    };
  }

  // =====================================================================
  // LIST — GET /v1/debts?user_id=...
  // =====================================================================
  @Get('v1/debts')
  async listDebts(@Query() query: ListDebtsQueryDto) {
    return this.debts.listDebts(query);
  }

  // =====================================================================
  // GET single — GET /v1/debts/:id
  // =====================================================================
  @Get('v1/debts/:id')
  async getDebtById(@Param('id', ParseUUIDPipe) id: string) {
    return { data: await this.debts.getDebtById(id) };
  }

  // =====================================================================
  // STATUS (hot path) — GET /v1/debts/:id/status
  // =====================================================================
  @Get('v1/debts/:id/status')
  async getDebtStatus(@Param('id', ParseUUIDPipe) id: string) {
    return { data: await this.debts.getDebtStatus(id) };
  }

  // =====================================================================
  // MANUAL ENFORCE — POST /v1/debts/:id/enforce
  // =====================================================================
  @Post('v1/debts/:id/enforce')
  @HttpCode(200)
  async enforceDebt(
    @Param('id', ParseUUIDPipe) id: string,
    @Body() dto: EnforceDebtDto,
    @ActorId() actorId: string,
  ) {
    return { data: await this.debts.enforceDebt(id, dto, actorId) };
  }

  // =====================================================================
  // WRITE-OFF — POST /v1/debts/:id/writeoff
  // =====================================================================
  @Post('v1/debts/:id/writeoff')
  @HttpCode(200)
  async writeoffDebt(
    @Param('id', ParseUUIDPipe) id: string,
    @Body() dto: WriteoffDebtDto,
    @ActorId() actorId: string,
  ) {
    return { data: await this.debts.writeoffDebt(id, dto, actorId) };
  }

  // =====================================================================
  // PAYMENTS
  // =====================================================================

  @Post('v1/payments')
  @HttpCode(201)
  async registerPayment(
    @Body() dto: RegisterPaymentDto,
    @ActorId() actorId: string,
  ) {
    const result = await this.debts.registerPayment(dto, actorId);
    return {
      data: {
        payment: result.payment,
        allocations: result.allocations,
      },
    };
  }

  @Post('v1/payments/:id/allocate')
  @HttpCode(200)
  async allocatePayment(
    @Param('id', ParseUUIDPipe) id: string,
    @Body() dto: AllocatePaymentDto,
    @ActorId() actorId: string,
  ) {
    return { data: await this.debts.allocatePayment(id, dto, actorId) };
  }

  // =====================================================================
  // USER VIEW — GET /v1/users/:id/debts
  // =====================================================================
  @Get('v1/users/:id/debts')
  async listUserDebts(
    @Param('id', ParseUUIDPipe) id: string,
    @Query() query: Omit<ListDebtsQueryDto, 'user_id'>,
  ) {
    return this.debts.listDebts({ ...query, user_id: id });
  }
}
