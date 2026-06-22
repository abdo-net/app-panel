// =====================================================================
// src/debts/integration/activation-integration.ts
// =====================================================================
// Patch for the existing ActivationModule.
//
// Drop-in replacement for ActivationService.activate(). The original
// signature is preserved; the only change is: when payment_mode ==
// 'debt', the debt is created INSIDE the same DB transaction as the
// activation. If debt creation fails, activation rolls back.
//
// USAGE: import { activateUserWithDebt } from this file and call from
//        ActivationService. Replace the body of the existing
//        ActivationService.activate() with this implementation.
// =====================================================================

import { PoolClient } from 'pg';
import { DebtsService } from '../debts.service';
import { CreateDebtDto } from '../dto/create-debt.dto';
import { PaymentMode } from '../../activation/payment-mode.enum';

export interface ActivateUserParams {
  tenantId: string;
  userId: string;
  serviceId: string;
  planId: string;
  managerId: string;
  currency: string;
  amount: string;             // package price
  paymentMode: PaymentMode;
  paymentModeMeta?: {
    dueAt?: Date;             // required if paymentMode == 'debt'
    gracePeriodHours?: number;
  };
  actorId: string;
}

export interface ActivateUserResult {
  activation_id: string;
  user_state: 'ACTIVE' | 'ACTIVE_WITH_DEBT';
  debt_id?: string;
}

/**
 * Activation flow with debt support.
 *
 * IMPORTANT: must be called with an open transaction client.
 * Caller owns BEGIN/COMMIT/ROLLBACK.
 */
export async function activateUserWithDebt(
  tx: PoolClient,
  debtsService: DebtsService,
  params: ActivateUserParams,
): Promise<ActivateUserResult> {
  const { tenantId } = params;

  // 1) Insert activation row (existing logic from ActivationModule)
  const activationSql = `
    INSERT INTO activations (
      tenant_id, user_id, service_id, plan_id, manager_id,
      currency, amount, payment_mode, status, created_by
    )
    VALUES ($1, $2, $3, $4, $5, $6, $7, $8, 'active', $9)
    RETURNING id
  `;
  const activationRes = await tx.query<{ id: string }>(activationSql, [
    tenantId,
    params.userId,
    params.serviceId,
    params.planId,
    params.managerId,
    params.currency,
    params.amount,
    params.paymentMode,
    params.actorId,
  ]);
  const activationId = activationRes.rows[0].id;

  // 2) If cash: normal flow, return.
  if (params.paymentMode === PaymentMode.Cash) {
    await tx.query(`UPDATE users SET state = 'ACTIVE' WHERE id = $1`, [params.userId]);
    return {
      activation_id: activationId,
      user_state: 'ACTIVE',
    };
  }

  // 3) DEBT MODE — create debt INSIDE the activation transaction.
  //    The CreateDebtDto fields are validated by class-validator at the
  //    controller boundary; here we ensure minimum invariants.
  if (!params.paymentModeMeta?.dueAt) {
    throw new Error('paymentModeMeta.dueAt required for debt mode');
  }
  if (!params.paymentModeMeta?.gracePeriodHours || params.paymentModeMeta.gracePeriodHours < 0) {
    throw new Error('paymentModeMeta.gracePeriodHours required for debt mode');
  }

  const idempotencyKey = await tx
    .query<{ id: string }>(
      `SELECT gen_random_uuid()::text AS id`,
    )
    .then((r) => r.rows[0].id);

  const createDebtDto: CreateDebtDto = {
    service_id: params.serviceId,
    user_id: params.userId,
    manager_id: params.managerId,
    currency: params.currency,
    amount: params.amount,
    due_at: params.paymentModeMeta.dueAt.toISOString(),
    grace_period_hours: params.paymentModeMeta.gracePeriodHours,
    idempotency_key: idempotencyKey,
  };

  const debt = await debtsService.createDebtForActivation(
    activationId,
    createDebtDto,
    params.actorId,
    tx, // <-- SAME transaction
  );

  // 4) Set user state to ACTIVE_WITH_DEBT
  await tx.query(
    `UPDATE users SET state = 'ACTIVE_WITH_DEBT' WHERE id = $1`,
    [params.userId],
  );

  // 5) Activation is complete. Caller commits.
  return {
    activation_id: activationId,
    user_state: 'ACTIVE_WITH_DEBT',
    debt_id: debt.id,
  };
}
