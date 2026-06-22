// =====================================================================
// src/debts/cron/enforcement.cron.ts
// =====================================================================
// Runs every minute. Transitions overdue -> suspended.
// Calls CoreEngineClient.suspend + disconnectSession. Failures are
// recorded on the row and retried by reconciliation.cron.
// =====================================================================

import { Injectable, Logger } from '@nestjs/common';
import { Cron, CronExpression } from '@nestjs/schedule';
import { Pool } from 'pg';
import { Inject } from '@nestjs/common';
import { PG_POOL } from '../../database/database.constants';
import { DebtsRepository } from '../debts.repository';
import { OutboxService } from '../../integration/outbox.service';
import { AuditService } from '../../audit/audit.service';
import { CoreEngineClient } from '../../core-engine/core-engine.client';
import { TenantContext } from '../../tenant/tenant.context';
import { DEBT_OUTBOX_EVENTS } from '../types/debt.types';

const BATCH_SIZE = 200;

@Injectable()
export class EnforcementCron {
  private readonly log = new Logger(EnforcementCron.name);
  private running = false;

  constructor(
    @Inject(PG_POOL) private readonly pool: Pool,
    private readonly repo: DebtsRepository,
    private readonly outbox: OutboxService,
    private readonly audit: AuditService,
    private readonly core: CoreEngineClient,
    private readonly tenantCtx: TenantContext,
  ) {}

  @Cron(CronExpression.EVERY_MINUTE, { name: 'debts.enforcement-sweep' })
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
      this.log.error(`enforcement-sweep failed: ${(err as Error).message}`, (err as Error).stack);
    } finally {
      this.running = false;
    }
  }

  private async runForTenant(tenantId: string): Promise<void> {
    // Process in batches until empty.
    // eslint-disable-next-line no-constant-condition
    while (true) {
      const debts = await this.pool.transaction(async (tx) => {
        const claimed = await this.repo.claimEnforcementBatch(tx, tenantId, BATCH_SIZE);
        for (const d of claimed) {
          await this.audit.log(tx, {
            tenantId,
            actor: 'system:enforcement-cron',
            actorId: '00000000-0000-0000-0000-000000000000',
            action: 'debt.suspended',
            target: `debt:${d.id}`,
            payload: { grace_until: d.grace_until },
          });

          // CoreEngineClient.suspend — failure recorded, NOT rolled back.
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
            // Outbox event consumed by Notifications + Quota + Sessions
            const bal = await this.repo.getDebtWithBalance(tx, tenantId, d.id);
            await this.outbox.emit(tx, {
              tenantId,
              event: DEBT_OUTBOX_EVENTS.ServiceSuspendedDueDebt,
              payload: {
                debt_id: d.id,
                user_id: d.user_id,
                activation_id: d.activation_id,
                outstanding_amount: bal?.outstanding_amount ?? d.original_amount,
                currency: d.currency,
              },
            });
          } catch (err: unknown) {
            const msg = err instanceof Error ? err.message : String(err);
            this.log.error(`core.suspend failed for debt ${d.id}: ${msg}`);
            await tx.query(
              `UPDATE debts
                  SET suspend_failed_at = now(),
                      suspend_failure_reason = $3,
                      suspend_retry_count = suspend_retry_count + 1
                WHERE tenant_id = $1 AND id = $2`,
              [tenantId, d.id, msg.slice(0, 1024)],
            );
            // Still emit outbox so Sessions and Notifications can react.
            await this.outbox.emit(tx, {
              tenantId,
              event: DEBT_OUTBOX_EVENTS.ServiceSuspendedDueDebt,
              payload: {
                debt_id: d.id,
                user_id: d.user_id,
                activation_id: d.activation_id,
                outstanding_amount: d.original_amount,
                currency: d.currency,
                core_engine_failed: true,
              },
            });
          }
        }
        return claimed;
      });

      if (debts.length === 0) break;
      this.log.log(`enforced: tenant=${tenantId} suspended=${debts.length}`);
      if (debts.length < BATCH_SIZE) break;
    }
  }
}
