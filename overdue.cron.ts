// =====================================================================
// src/debts/cron/overdue.cron.ts
// =====================================================================
// Runs every minute. Transitions active_with_debt -> overdue.
// Emits outbox event 'debt.overdue' per affected debt.
// =====================================================================

import { Injectable, Logger } from '@nestjs/common';
import { Cron, CronExpression } from '@nestjs/schedule';
import { Pool } from 'pg';
import { Inject } from '@nestjs/common';
import { PG_POOL } from '../../database/database.constants';
import { DebtsRepository } from '../debts.repository';
import { OutboxService } from '../../integration/outbox.service';
import { AuditService } from '../../audit/audit.service';
import { TenantContext } from '../../tenant/tenant.context';
import { DEBT_OUTBOX_EVENTS } from '../types/debt.types';

const BATCH_SIZE = 500;
const TENANT_PAGESIZE = 200;

@Injectable()
export class OverdueCron {
  private readonly log = new Logger(OverdueCron.name);
  private running = false;

  constructor(
    @Inject(PG_POOL) private readonly pool: Pool,
    private readonly repo: DebtsRepository,
    private readonly outbox: OutboxService,
    private readonly audit: AuditService,
    private readonly tenantCtx: TenantContext,
  ) {}

  @Cron(CronExpression.EVERY_MINUTE, { name: 'debts.overdue-sweep' })
  async tick(): Promise<void> {
    if (this.running) return; // single-flight
    this.running = true;
    try {
      await this.runForAllTenants();
    } catch (err) {
      this.log.error(`overdue-sweep failed: ${(err as Error).message}`, (err as Error).stack);
    } finally {
      this.running = false;
    }
  }

  private async runForAllTenants(): Promise<void> {
    // Find active tenants — small lookup, cached.
    const { rows: tenants } = await this.pool.query<{ id: string }>(
      `SELECT id FROM tenants WHERE status = 'active'`,
    );

    for (const t of tenants) {
      await this.runForTenant(t.id);
    }
  }

  private async runForTenant(tenantId: string): Promise<void> {
    await this.tenantCtx.runWithTenant(tenantId, async () => {
      // Process in batches until empty.
      // eslint-disable-next-line no-constant-condition
      while (true) {
        const debts = await this.pool.transaction(async (tx) => {
          const claimed = await this.repo.claimOverdueBatch(tx, tenantId, BATCH_SIZE);
          for (const d of claimed) {
            await this.audit.log(tx, {
              tenantId,
              actor: 'system:overdue-cron',
              actorId: '00000000-0000-0000-0000-000000000000',
              action: 'debt.overdue',
              target: `debt:${d.id}`,
              payload: { due_at: d.due_at, grace_until: d.grace_until },
            });
            const bal = await this.repo.getDebtWithBalance(tx, tenantId, d.id);
            await this.outbox.emit(tx, {
              tenantId,
              event: DEBT_OUTBOX_EVENTS.DebtOverdue,
              payload: {
                user_id: d.user_id,
                debt_id: d.id,
                activation_id: d.activation_id,
                outstanding_amount: bal?.outstanding_amount ?? d.original_amount,
                currency: d.currency,
                days_overdue: Math.max(
                  0,
                  Math.floor((Date.now() - d.due_at.getTime()) / 86_400_000),
                ),
              },
            });
          }
          return claimed;
        });
        if (debts.length === 0) break;
        this.log.log(`overdue: tenant=${tenantId} moved=${debts.length}`);
        if (debts.length < BATCH_SIZE) break;
      }
    });
  }
}
