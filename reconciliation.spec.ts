// =====================================================================
// test/debts/reconciliation.spec.ts
// =====================================================================
// Targeted test for the reconciliation cron — verifies that a row with
// suspend_failed_at IS NOT NULL gets retried until success, then the
// failure marker is cleared.
// =====================================================================

import { ReconciliationCron } from '../../src/debts/cron/reconciliation.cron';
import { DebtsRepository } from '../../src/debts/debts.repository';
import { CoreEngineClient } from '../../src/core-engine/core-engine.client';
import { TenantContext } from '../../src/tenant/tenant.context';
import { PG_POOL } from '../../src/database/database.constants';

describe('ReconciliationCron', () => {
  it('retries failed suspends and clears the failure marker on success', async () => {
    const debts: any[] = [
      {
        id: 'd1',
        tenant_id: 'tenant-1',
        user_id: 'u1',
        status: 'suspended',
        suspend_failed_at: new Date(Date.now() - 60_000),
        suspend_failure_reason: 'NAS unreachable',
        suspend_retry_count: 2,
        reactivate_failed_at: null,
      },
    ];

    const pool = {
      query: jest.fn().mockImplementation((sql: string) => {
        if (sql.startsWith('SELECT id FROM tenants')) {
          return Promise.resolve({ rows: [{ id: 'tenant-1' }] });
        }
        return Promise.resolve({ rows: [] });
      }),
      transaction: async (fn: (c: any) => Promise<unknown>) =>
        fn({
          query: jest.fn().mockResolvedValue({ rows: [] }),
        }),
    };

    const repo = {
      claimFailedSuspends: jest.fn().mockImplementation(async (_tx: any, _t: string, _m: number, _b: number) =>
        debts.filter((d) => d.suspend_failed_at !== null && d.status === 'suspended'),
      ),
      claimFailedReactivates: jest.fn().mockResolvedValue([]),
      clearSuspendFailure: jest.fn().mockImplementation(async (_tx: any, _t: string, id: string) => {
        const d = debts.find((x) => x.id === id);
        if (d) {
          d.suspend_failed_at = null;
          d.suspend_failure_reason = null;
        }
      }),
      clearReactivateFailure: jest.fn(),
    } as unknown as DebtsRepository;

    const core = {
      suspend: jest.fn().mockResolvedValue(undefined),
      disconnectSession: jest.fn().mockResolvedValue(undefined),
      reactivate: jest.fn(),
    } as unknown as CoreEngineClient;

    const tenant = {
      runWithTenant: async (_t: string, fn: () => Promise<unknown>) => fn(),
    } as unknown as TenantContext;

    const cron = new ReconciliationCron(pool as any, repo, core, tenant);

    // @ts-expect-error access private
    await cron.runForTenant('tenant-1');

    expect(core.suspend).toHaveBeenCalledWith(
      expect.objectContaining({ userId: 'u1', reason: 'debt_overdue' }),
    );
    expect(repo.clearSuspendFailure).toHaveBeenCalledWith(expect.anything(), 'tenant-1', 'd1');
  });

  it('does NOT retry past MAX_RETRIES', async () => {
    const debts: any[] = [
      {
        id: 'd1',
        tenant_id: 'tenant-1',
        user_id: 'u1',
        status: 'suspended',
        suspend_failed_at: new Date(Date.now() - 60_000),
        suspend_retry_count: 99, // > MAX_RETRIES
      },
    ];

    const repo = {
      claimFailedSuspends: jest.fn().mockImplementation(
        async (_tx: any, _t: string, maxRetries: number) =>
          debts.filter((d) => d.suspend_retry_count < maxRetries),
      ),
      claimFailedReactivates: jest.fn().mockResolvedValue([]),
      clearSuspendFailure: jest.fn(),
      clearReactivateFailure: jest.fn(),
    } as unknown as DebtsRepository;

    const pool = {
      query: jest.fn().mockResolvedValue({ rows: [{ id: 'tenant-1' }] }),
      transaction: async (fn: (c: any) => Promise<unknown>) =>
        fn({ query: jest.fn().mockResolvedValue({ rows: [] }) }),
    };

    const core = {
      suspend: jest.fn(),
      disconnectSession: jest.fn(),
      reactivate: jest.fn(),
    } as unknown as CoreEngineClient;

    const tenant = {
      runWithTenant: async (_t: string, fn: () => Promise<unknown>) => fn(),
    } as unknown as TenantContext;

    const cron = new ReconciliationCron(pool as any, repo, core, tenant);

    // @ts-expect-error access private
    await cron.runForTenant('tenant-1');

    expect(core.suspend).not.toHaveBeenCalled();
  });
});
