// =====================================================================
// src/activation/activation.service.ts  (MODIFIED — debt integration)
// =====================================================================
// CHANGES vs original (minimal diff):
//
//   1. Import DebtsService + activateUserWithDebt.
//   2. In activate(), when paymentMode === DEBT, call the helper which
//      creates the debt INSIDE the activation DB transaction. Failure
//      of the debt step rolls back the activation.
//   3. ActivationModule imports DebtsModule.
//
// All other behavior unchanged.
// =====================================================================

import { Injectable, Logger } from '@nestjs/common';
import { Pool, PoolClient } from 'pg';
import { Inject } from '@nestjs/common';
import { PG_POOL } from '../database/database.constants';
import { DebtsService } from '../debts/debts.service';
import { activateUserWithDebt, ActivateUserParams, ActivateUserResult } from '../debts/integration/activation-integration';
import { PaymentMode } from './payment-mode.enum';
import { CoreEngineClient } from '../core-engine/core-engine.client';

@Injectable()
export class ActivationService {
  private readonly log = new Logger(ActivationService.name);

  constructor(
    @Inject(PG_POOL) private readonly pool: Pool,
    private readonly debts: DebtsService,
    private readonly core: CoreEngineClient,
  ) {}

  /**
   * Activate a user. The activation and (if debt mode) the debt are
   * created in a single DB transaction. If anything fails, everything
   * rolls back.
   */
  async activate(params: ActivateUserParams): Promise<ActivateUserResult> {
    const client: PoolClient = await this.pool.connect();
    try {
      await client.query('BEGIN');

      // ---- CASH FLOW: unchanged ----
      if (params.paymentMode === PaymentMode.Cash) {
        const cashResult = await activateUserWithDebt(client, this.debts, {
          ...params,
          paymentMode: PaymentMode.Cash,
        });

        // Activate service on CoreEngine (network effect).
        await this.core.activate({
          tenantId: params.tenantId,
          userId: params.userId,
          activationId: cashResult.activation_id,
          planId: params.planId,
        });

        await client.query('COMMIT');
        return cashResult;
      }

      // ---- DEBT FLOW: create debt in same transaction ----
      const debtResult = await activateUserWithDebt(client, this.debts, params);

      // Activate service on CoreEngine (network effect). User is
      // ACTIVE_WITH_DEBT but service IS on — debt throttling is
      // applied later by the Quota Engine when status becomes overdue.
      await this.core.activate({
        tenantId: params.tenantId,
        userId: params.userId,
        activationId: debtResult.activation_id,
        planId: params.planId,
      });

      await client.query('COMMIT');
      return debtResult;
    } catch (err) {
      await client.query('ROLLBACK');
      throw err;
    } finally {
      client.release();
    }
  }
}
