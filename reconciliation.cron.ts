// =====================================================================
// src/debts/cron/reconciliation.cron.ts
// =====================================================================
// RETRIES failed CoreEngineClient calls.
//
//   1. debts WHERE status = 'suspended' AND suspend_failed_at IS NOT NULL
//        → re-call core.suspend + core.disconnectSession
//
//   2. debts WHERE status = 'cleared' AND reactivate_failed_at IS NOT NULL
//        → re-call core.reactivate
//
// Idempotency: the CoreEngineClient must be idempotent on (tenant,
// user, ref_table, ref_id). State on the row is the source of truth.
//
// Bounded retries: rows are skipped after MAX_RETRIES.
// =====================================================================

import { Injectable, Logger } from '@nestjs/common';
import { Cron, CronExpression } from '@nestjs/schedule';
import { Pool } from 'pg';
import { Inject } from '@nestjs/common';
import { PG_POOL } from '../../database/database.constants';
import { DebtsRepository } from '../debts.repository';
import { CoreEngineClient } from '../../core-engine/core-engine.client';
import { TenantContext } from '../../tenant/tenant.context';

const MAX_RETRIES = 10;
const BATCH_SIZE = 100;

@Injectable()
export class ReconciliationCron {
  private readonly log = new Logger(ReconciliationCron.name);
  private running = false;

  constructor(
    @Inject(PG_POOL) private readonly pool: Pool,
    private readonly repo: DebtsRepository,
    private readonly core: CoreEngineClient,
    private readonly tenantCtx: TenantContext,
  ) {}

  @Cron(CronExpression.EVERY_2_MINUTES, { name: 'debts.reconciliation' })
  async tick(): Promise<void> {
    if (this.running) return;
    this.running = true;
    try {
      const { rows: tenants } = await this.pool.query<{ id: string }>(
        `SELECT id FROM tenants WHERE status = 'active'`,
      );
      for (const t of tenants) {
        await this.tenantCtx.runWithTenant(t.id, () => this.runForTenant(t.id));
      }
    } catch (err) {
      this.log.error(`reconciliation failed: ${(err as Error).message}`, (err as Error).stack);
    } finally {
      this.running = false;
    }
  }

  private async runForTenant(tenantId: string): Promise<void> {
    await this.retryFailedSuspends(tenantId);
    await this.retryFailedReactivates(tenantId);
  }

  private async retryFailedSuspends(tenantId: string): Promise<void> {
    // Process in batches until empty.
    // eslint-disable-next-line no-constant-condition
    while (true) {
      const result = await this.pool.transaction(async (tx) => {
        const failed = await this.repo.claimFailedSuspends(tx, tenantId, MAX_RETRIES, BATCH_SIZE);
        let succeeded = 0;
        for (const d of failed) {
          try {
            await this.core.suspend({
              tenantId,
              userId: d.user_id,
              reason: 'debt_overdue',
              refTable: 'debts',
              refId: d.id,
            });
            await this.core.disconnectSession({
              tenantId,
              userId: d.user_id,
              reason: 'debt_overdue',
              refTable: 'debts',
              refId: d.id,
            });
            await this.repo.clearSuspendFailure(tx, tenantId, d.id);
            succeeded++;
          } catch (err: unknown) {
            const msg = err instanceof Error ? err.message : String(err);
            await tx.query(
              `UPDATE debts
                  SET suspend_failure_reason = $3,
                      suspend_retry_count = suspend_retry_count + 1
                WHERE tenant_id = $1 AND id = $2`,
              [tenantId, d.id, msg.slice(0, 1024)],
            );
            this.log.warn(`retry suspend failed for debt ${d.id}: ${msg}`);
          }
        }
        return { total: failed.length, succeeded };
      });

      if (result.total === 0) break;
      this.log.log(
        `reconcile-suspend: tenant=${tenantId} total=${result.total} ok=${result.succeeded}`,
      );
      if (result.total < BATCH_SIZE) break;
    }
  }

  private async retryFailedReactivates(tenantId: string): Promise<void> {
    // eslint-disable-next-line no-constant-condition
    while (true) {
      const result = await this.pool.transaction(async (tx) => {
        const failed = await this.repo.claimFailedReactivates(tx, tenantId, MAX_RETRIES, BATCH_SIZE);
        let succeeded = 0;
        for (const d of failed) {
          try {
            await this.core.reactivate({
              tenantId,
              userId: d.user_id,
              reason: 'debt_cleared',
              refTable: 'debts',
              refId: d.id,
            });
            await this.repo.clearReactivateFailure(tx, tenantId, d.id);
            succeeded++;
          } catch (err: unknown) {
            const msg = err instanceof Error ? err.message : String(err);
            await tx.query(
              `UPDATE debts
                  SET reactivate_failure_reason = $3,
                      reactivate_retry_count = reactivate_retry_count + 1
                WHERE tenant_id = $1 AND id = $2`,
              [tenantId, d.id, msg.slice(0, 1024)],
            );
            this.log.warn(`retry reactivate failed for debt ${d.id}: ${msg}`);
          }
        }
        return { total: failed.length, succeeded };
      });

      if (result.total === 0) break;
      this.log.log(
        `reconcile-reactivate: tenant=${tenantId} total=${result.total} ok=${result.succeeded}`,
      );
      if (result.total < BATCH_SIZE) break;
    }
  }
}
