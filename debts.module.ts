// =====================================================================
// src/debts/debts.module.ts
// =====================================================================
// Wires the Debt System into NestJS DI.
//
// Imports: existing services used across the platform
//   (CoreEngineClient, LedgerService, OutboxService, AuditService,
//    IdempotencyService, TenantContext, AclService).
// Exports: DebtsService, DebtsController, cron jobs.
//
// ActivationModule MUST import DebtsModule to get DebtsService.
// =====================================================================

import { Module, forwardRef } from '@nestjs/common';
import { ScheduleModule } from '@nestjs/schedule';
import { DebtsService } from './debts.service';
import { DebtsController } from './debts.controller';
import { DebtsRepository } from './debts.repository';
import { OverdueCron } from './cron/overdue.cron';
import { EnforcementCron } from './cron/enforcement.cron';
import { ReconciliationCron } from './cron/reconciliation.cron';
import { DatabaseModule } from '../database/database.module';
import { CoreEngineModule } from '../core-engine/core-engine.module';
import { BillingModule } from '../billing/billing.module';
import { IntegrationModule } from '../integration/integration.module';
import { AuditModule } from '../audit/audit.module';
import { IdempotencyModule } from '../idempotency/idempotency.module';
import { TenantModule } from '../tenant/tenant.module';
import { AclModule } from '../acl/acl.module';
import { AuthModule } from '../auth/auth.module';
import { ActivationClient } from '../integration/activation.client';

@Module({
  imports: [
    ScheduleModule.forRoot(),
    DatabaseModule,
    forwardRef(() => CoreEngineModule),
    forwardRef(() => BillingModule),
    forwardRef(() => IntegrationModule),
    forwardRef(() => AuditModule),
    forwardRef(() => IdempotencyModule),
    forwardRef(() => TenantModule),
    forwardRef(() => AclModule),
    forwardRef(() => AuthModule),
  ],
  controllers: [DebtsController],
  providers: [
    DebtsService,
    DebtsRepository,
    OverdueCron,
    EnforcementCron,
    ReconciliationCron,
    ActivationClient,
  ],
  exports: [DebtsService, DebtsRepository],
})
export class DebtsModule {}
