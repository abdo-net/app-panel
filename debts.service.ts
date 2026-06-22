// =====================================================================
// src/debts/debts.service.ts
// =====================================================================
// Business logic. Every public method follows:
//
//   validate → ACL → mutate → audit → outbox emit
//
// All in a single DB transaction. Outbox is the ONLY way events leave
// the system. CoreEngineClient is the ONLY way network effects fire.
// =====================================================================

import {
  Injectable,
  Logger,
  ConflictException,
  NotFoundException,
  UnprocessableEntityException,
  BadRequestException,
} from '@nestjs/common';
import { Pool, PoolClient } from 'pg';
import { Inject } from '@nestjs/common';
import { PG_POOL } from '../database/database.constants';
import { DebtsRepository } from './debts.repository';
import { DebtStatus, canTransitionTo } from './types/debt-status.enum';
import { PaymentStatus, PaymentMethod } from './types/payment-status.enum';
import {
  DebtRow,
  DebtWithBalance,
  DEBT_OUTBOX_EVENTS,
  DEBT_LEDGER_ENTRY_TYPES,
  LEDGER_ACCOUNTS,
} from './types/debt.types';

// Cross-module services (existing in the system).
import { CoreEngineClient } from '../core-engine/core-engine.client';
import { LedgerService } from '../billing/ledger.service';
import { OutboxService } from '../integration/outbox.service';
import { AuditService } from '../audit/audit.service';
import { IdempotencyService } from '../idempotency/idempotency.service';
import { TenantContext } from '../tenant/tenant.context';
import { AclService } from '../acl/acl.service';

import { CreateDebtDto } from './dto/create-debt.dto';
import { RegisterPaymentDto } from './dto/register-payment.dto';
import { AllocatePaymentDto } from './dto/allocate-payment.dto';
import { EnforceDebtDto, EnforceAction } from './dto/enforce-debt.dto';
import { WriteoffDebtDto } from './dto/writeoff-debt.dto';
import { ListDebtsQueryDto } from './dto/list-debts.query';

import { toDebtResponse, toDebtStatusResponse, toPaymentResponse } from './mappers';

const MAX_CORE_RETRIES = 5;

@Injectable()
export class DebtsService {
  private readonly log = new Logger(DebtsService.name);

  constructor(
    @Inject(PG_POOL) private readonly pool: Pool,
    private readonly repo: DebtsRepository,
    private readonly core: CoreEngineClient,
    private readonly ledger: LedgerService,
    private readonly outbox: OutboxService,
    private readonly audit: AuditService,
    private readonly idem: IdempotencyService,
    private readonly tenantCtx: TenantContext,
    private readonly acl: AclService,
  ) {}

  // =====================================================================
  // 4.1  CREATE DEBT (internal — called by Activation Module)
  // =====================================================================
  //
  // MUST run inside the caller's DB transaction so activation rolls
  // back if debt creation fails.
  // =====================================================================
  async createDebtForActivation(
    activationId: string,
    dto: CreateDebtDto,
    actorId: string,
    client?: PoolClient,
  ): Promise<DebtRow> {
    const tenantId = this.tenantCtx.requireTenantId();

    // 1) Validate (already done by class-validator; defense-in-depth here)
    const amount = BigInt(dto.amount.replace('.', '').padEnd(dto.amount.length + 4, '0'));
    if (amount <= 0n) {
      throw new UnprocessableEntityException('amount must be > 0');
    }

    // 2) ACL: caller must be Activation service account
    this.acl.requireRole('service:activation');

    const run = async (tx: PoolClient) => {
      // Guard against double-debt at the same activation
      const existing = await this.repo.findOpenDebtByActivation(tx, tenantId, activationId);
      if (existing) {
        throw new ConflictException({
          code: 'debt_already_open',
          message: 'Activation already has an open debt',
          debt_id: existing.id,
        });
      }

      const dueAt = new Date(dto.due_at);
      const graceUntil = new Date(dueAt.getTime() + dto.grace_period_hours * 3600_000);

      const debt = await this.repo.insertDebt(tx, {
        tenantId,
        activationId,
        userId: dto.user_id,
        serviceId: dto.service_id,
        managerId: dto.manager_id,
        currency: dto.currency,
        originalAmount: dto.amount,
        dueAt,
        graceUntil,
        createdBy: actorId,
      });

      // Ledger: debt.opened — AR / Deferred Revenue
      await this.ledger.post(tx, {
        tenantId,
        entryType: DEBT_LEDGER_ENTRY_TYPES.DebtOpened,
        amount: dto.amount,
        currency: dto.currency,
        debitAccount: LEDGER_ACCOUNTS.AR,
        creditAccount: LEDGER_ACCOUNTS.DeferredRevenue,
        refTable: 'debts',
        refId: debt.id,
        actorId,
      });

      // Audit
      await this.audit.log(tx, {
        tenantId,
        actor: `service:activation`,
        actorId,
        action: 'create',
        target: `debt:${debt.id}`,
        payload: { activation_id: activationId, amount: dto.amount, due_at: dto.due_at },
      });

      // Outbox
      await this.outbox.emit(tx, {
        tenantId,
        event: DEBT_OUTBOX_EVENTS.DebtCreated,
        payload: {
          user_id: debt.user_id,
          activation_id: debt.activation_id,
          debt_id: debt.id,
          original_amount: debt.original_amount,
          currency: debt.currency,
          due_at: debt.due_at.toISOString(),
          grace_until: debt.grace_until.toISOString(),
        },
      });

      return debt;
    };

    if (client) {
      // Caller owns the transaction (Activation Module).
      return run(client);
    }
    return this.pool.transaction(run);
  }

  // =====================================================================
  // 4.2  LIST DEBTS FOR USER
  // =====================================================================
  async listDebts(query: ListDebtsQueryDto): Promise<{
    items: ReturnType<typeof toDebtResponse>[];
    next_cursor: string | null;
  }> {
    const tenantId = this.tenantCtx.requireTenantId();
    const userId = query.user_id;
    if (!userId) throw new BadRequestException('user_id required');

    // ACL: caller must have user in scope
    await this.acl.requireUserInScope(userId);

    const statuses = Array.isArray(query.status)
      ? query.status
      : query.status
        ? [query.status]
        : undefined;

    const { items, nextCursor } = await this.repo.listDebtsWithBalance(this.pool, tenantId, {
      userId,
      statuses,
      cursor: query.cursor,
      limit: query.limit ?? 50,
    });

    return {
      items: items.map(toDebtResponse),
      next_cursor: nextCursor,
    };
  }

  // =====================================================================
  // 4.3  GET DEBT BY ID
  // =====================================================================
  async getDebtById(debtId: string): Promise<ReturnType<typeof toDebtResponse> & {
    allocations: { id: string; payment_id: string; amount: string; allocated_at: string }[];
  }> {
    const tenantId = this.tenantCtx.requireTenantId();

    return this.pool.transaction(async (tx) => {
      const debt = await this.repo.getDebtWithBalance(tx, tenantId, debtId);
      if (!debt) throw new NotFoundException({ code: 'debt_not_found' });
      await this.acl.requireManagerInScope(debt.manager_id);

      const allocations = await this.repo.listAllocationsByDebt(tx, tenantId, debtId);

      return {
        ...toDebtResponse(debt),
        allocations: allocations.map((a) => ({
          id: a.id,
          payment_id: a.payment_id,
          amount: a.amount,
          allocated_at: a.allocated_at.toISOString(),
        })),
      };
    });
  }

  // =====================================================================
  // 4.4  GET DEBT STATUS (hot path — used by Sessions, Quota, UI)
  // =====================================================================
  async getDebtStatus(debtId: string): Promise<ReturnType<typeof toDebtStatusResponse>> {
    const tenantId = this.tenantCtx.requireTenantId();

    const row = await this.repo.getDebtStatusFast(this.pool, tenantId, debtId);
    if (!row) throw new NotFoundException({ code: 'debt_not_found' });
    await this.acl.requireUserInScope(row.user_id);

    return toDebtStatusResponse({
      debt_id: row.debt_id,
      user_id: row.user_id,
      activation_id: row.activation_id,
      status: row.status,
      outstanding_amount: row.outstanding_amount,
      currency: row.currency,
      due_at: row.due_at,
      grace_until: row.grace_until,
    });
  }

  // =====================================================================
  // 4.5  REGISTER PAYMENT
  // =====================================================================
  //
  // Auto-allocates to oldest open debt. May trigger reactivation.
  // =====================================================================
  async registerPayment(dto: RegisterPaymentDto, actorId: string): Promise<{
    payment: ReturnType<typeof toPaymentResponse>;
    allocations: {
      allocation_id: string;
      debt_id: string;
      amount: string;
      debt_status_after: DebtStatus;
    }[];
  }> {
    const tenantId = this.tenantCtx.requireTenantId();

    return this.idem.wrap(
      tenantId,
      'POST /v1/payments',
      dto.idempotency_key,
      async () => this.pool.transaction(async (tx) => {
        // ACL
        await this.acl.requireUserInScope(dto.user_id);

        // Insert payment
        const payment = await this.repo.insertPayment(tx, {
          tenantId,
          userId: dto.user_id,
          managerId: dto.manager_id,
          currency: dto.currency,
          amount: dto.amount,
          method: dto.method,
          externalRef: dto.external_ref ?? null,
          receivedAt: dto.received_at ? new Date(dto.received_at) : new Date(),
          createdBy: actorId,
        });

        // Ledger: payment.received — Cash / Unallocated Payments
        await this.ledger.post(tx, {
          tenantId,
          entryType: DEBT_LEDGER_ENTRY_TYPES.PaymentReceived,
          amount: dto.amount,
          currency: dto.currency,
          debitAccount: LEDGER_ACCOUNTS.Cash,
          creditAccount: LEDGER_ACCOUNTS.UnallocatedPayments,
          refTable: 'payments',
          refId: payment.id,
          actorId,
        });

        await this.audit.log(tx, {
          tenantId,
          actor: actorId,
          actorId,
          action: 'payment.received',
          target: `payment:${payment.id}`,
          payload: { amount: dto.amount, method: dto.method },
        });

        await this.outbox.emit(tx, {
          tenantId,
          event: DEBT_OUTBOX_EVENTS.PaymentReceived,
          payload: {
            payment_id: payment.id,
            user_id: dto.user_id,
            amount: dto.amount,
            currency: dto.currency,
            method: dto.method,
          },
        });

        // Auto-allocate
        const allocations = await this.autoAllocate(tx, payment.id, actorId);

        return {
          payment: toPaymentResponse({
            ...payment,
            remaining_unallocated: await this.repo.getPaymentRemainingUnallocated(
              tx,
              tenantId,
              payment.id,
            ),
          }),
          allocations,
        };
      }),
    );
  }

  /**
   * Allocates a payment to the user's open debts in due_at ASC order.
   * Each allocation runs in the SAME transaction.
   */
  private async autoAllocate(
    tx: PoolClient,
    paymentId: string,
    actorId: string,
  ): Promise<
    {
      allocation_id: string;
      debt_id: string;
      amount: string;
      debt_status_after: DebtStatus;
    }[]
  > {
    const tenantId = this.tenantCtx.requireTenantId();

    const payment = await this.repo.findPaymentById(tx, tenantId, paymentId);
    if (!payment) throw new NotFoundException({ code: 'payment_not_found' });

    const allocations: {
      allocation_id: string;
      debt_id: string;
      amount: string;
      debt_status_after: DebtStatus;
    }[] = [];

    let remaining = BigInt(
      (await this.repo.getPaymentRemainingUnallocated(tx, tenantId, paymentId)).replace('.', '').padEnd(1, '0'),
    );

    while (remaining > 0n) {
      const nextDebt = await this.repo.pickNextDebtForAllocation(
        tx,
        tenantId,
        payment.user_id,
        null,
      );
      if (!nextDebt) break;

      const debtRow = await this.repo.getDebtWithBalance(tx, tenantId, nextDebt.id);
      if (!debtRow) break;

      const outstandingRaw = debtRow.outstanding_amount;
      // decimal string -> bigint (4 decimal places)
      const outstandingBig = toBigInt4(outstandingRaw);
      if (outstandingBig <= 0n) break;

      const allocate = outstandingBig < remaining ? outstandingBig : remaining;
      const allocateStr = fromBigInt4(allocate);

      const allocation = await this.repo.insertAllocation(tx, {
        tenantId,
        paymentId,
        debtId: debtRow.id,
        amount: allocateStr,
        allocatedBy: actorId,
      });

      await this.ledger.post(tx, {
        tenantId,
        entryType: DEBT_LEDGER_ENTRY_TYPES.PaymentAllocated,
        amount: allocateStr,
        currency: debtRow.currency,
        debitAccount: LEDGER_ACCOUNTS.UnallocatedPayments,
        creditAccount: LEDGER_ACCOUNTS.AR,
        refTable: 'payment_allocations',
        refId: allocation.id,
        actorId,
      });

      await this.outbox.emit(tx, {
        tenantId,
        event: DEBT_OUTBOX_EVENTS.PaymentAllocated,
        payload: {
          allocation_id: allocation.id,
          payment_id: paymentId,
          debt_id: debtRow.id,
          amount: allocateStr,
        },
      });

      // Recompute outstanding after allocation
      const newOutstanding = outstandingBig - allocate;
      let debtStatusAfter: DebtStatus = debtRow.status;

      if (newOutstanding === 0n && debtRow.status !== DebtStatus.Cleared) {
        // Reactivation path
        const wasSuspended = debtRow.status === DebtStatus.Suspended;

        const updated = await this.repo.updateDebtStatus(
          tx,
          tenantId,
          debtRow.id,
          debtRow.status,
          DebtStatus.Cleared,
          {
            closed_at: new Date(),
            // Clear any prior failure markers before reactivate attempt
            reactivate_failed_at: null,
            reactivate_failure_reason: null,
          },
        );

        if (!updated) {
          throw new ConflictException({
            code: 'debt_state_changed',
            message: `debt ${debtRow.id} state changed during allocation`,
          });
        }

        await this.ledger.post(tx, {
          tenantId,
          entryType: DEBT_LEDGER_ENTRY_TYPES.DebtClosed,
          amount: debtRow.original_amount,
          currency: debtRow.currency,
          debitAccount: LEDGER_ACCOUNTS.DeferredRevenue,
          creditAccount: LEDGER_ACCOUNTS.Revenue,
          refTable: 'debts',
          refId: debtRow.id,
          actorId,
        });

        await this.audit.log(tx, {
          tenantId,
          actor: actorId,
          actorId,
          action: 'debt.closed',
          target: `debt:${debtRow.id}`,
          payload: { via: 'auto-allocate', payment_id: paymentId },
        });

        await this.outbox.emit(tx, {
          tenantId,
          event: DEBT_OUTBOX_EVENTS.DebtClosed,
          payload: { debt_id: debtRow.id, user_id: debtRow.user_id, via: 'auto-allocate' },
        });

        await this.outbox.emit(tx, {
          tenantId,
          event: DEBT_OUTBOX_EVENTS.DebtPaid,
          payload: {
            debt_id: debtRow.id,
            user_id: debtRow.user_id,
            paid_amount: allocateStr,
            currency: debtRow.currency,
            was_suspended: wasSuspended,
          },
        });

        debtStatusAfter = DebtStatus.Cleared;

        // If was suspended, attempt reactivate. Failure is recorded but
        // does NOT roll back the financial transaction.
        if (wasSuspended) {
          await this.attemptReactivate(tx, updated);
        }
      }

      allocations.push({
        allocation_id: allocation.id,
        debt_id: debtRow.id,
        amount: allocateStr,
        debt_status_after: debtStatusAfter,
      });

      remaining -= allocate;
    }

    // Mark payment as fully allocated if remaining == 0
    if (remaining <= 0n) {
      await this.repo.markPaymentAllocated(tx, tenantId, paymentId);
    }

    return allocations;
  }

  // =====================================================================
  // 4.6  MANUAL ALLOCATION
  // =====================================================================
  async allocatePayment(
    paymentId: string,
    dto: AllocatePaymentDto,
    actorId: string,
  ): Promise<{
    allocation_id: string;
    payment_id: string;
    debt_id: string;
    amount: string;
    payment_remaining_unallocated: string;
    debt_outstanding_after: string;
    debt_status_after: DebtStatus;
  }> {
    const tenantId = this.tenantCtx.requireTenantId();

    return this.idem.wrap(
      tenantId,
      'POST /v1/payments/:id/allocate',
      dto.idempotency_key,
      () => this.pool.transaction(async (tx) => {
        const payment = await this.repo.findPaymentById(tx, tenantId, paymentId, true);
        if (!payment) throw new NotFoundException({ code: 'payment_not_found' });
        if (payment.status === PaymentStatus.Reversed) {
          throw new ConflictException({ code: 'payment_reversed' });
        }
        if (payment.status === PaymentStatus.Allocated) {
          throw new ConflictException({ code: 'payment_fully_allocated' });
        }

        const debt = await this.repo.findDebtById(tx, tenantId, dto.debt_id, true);
        if (!debt) throw new NotFoundException({ code: 'debt_not_found' });
        if (debt.status === DebtStatus.Cleared) {
          throw new ConflictException({ code: 'debt_already_cleared' });
        }

        // ACL
        await this.acl.requireUserInScope(debt.user_id);

        const remaining = BigInt(
          (await this.repo.getPaymentRemainingUnallocated(tx, tenantId, paymentId)).replace('.', '').padEnd(1, '0'),
        );
        const allocate = toBigInt4(dto.amount);
        if (allocate <= 0n) {
          throw new UnprocessableEntityException('amount must be > 0');
        }
        if (allocate > remaining) {
          throw new UnprocessableEntityException({
            code: 'amount_exceeds_payment_remaining',
            remaining: fromBigInt4(remaining),
          });
        }

        const debtBalance = await this.repo.getDebtWithBalance(tx, tenantId, dto.debt_id);
        const outstanding = toBigInt4(debtBalance!.outstanding_amount);
        if (allocate > outstanding) {
          throw new UnprocessableEntityException({
            code: 'amount_exceeds_debt_outstanding',
            outstanding: fromBigInt4(outstanding),
          });
        }

        const allocation = await this.repo.insertAllocation(tx, {
          tenantId,
          paymentId,
          debtId: dto.debt_id,
          amount: dto.amount,
          allocatedBy: actorId,
        });

        await this.ledger.post(tx, {
          tenantId,
          entryType: DEBT_LEDGER_ENTRY_TYPES.PaymentAllocated,
          amount: dto.amount,
          currency: debt.currency,
          debitAccount: LEDGER_ACCOUNTS.UnallocatedPayments,
          creditAccount: LEDGER_ACCOUNTS.AR,
          refTable: 'payment_allocations',
          refId: allocation.id,
          actorId,
        });

        await this.audit.log(tx, {
          tenantId,
          actor: actorId,
          actorId,
          action: 'payment.allocated',
          target: `allocation:${allocation.id}`,
          payload: { payment_id: paymentId, debt_id: dto.debt_id, amount: dto.amount },
        });

        await this.outbox.emit(tx, {
          tenantId,
          event: DEBT_OUTBOX_EVENTS.PaymentAllocated,
          payload: {
            allocation_id: allocation.id,
            payment_id: paymentId,
            debt_id: dto.debt_id,
            amount: dto.amount,
          },
        });

        // Mark payment allocated if exhausted
        const newRemaining = remaining - allocate;
        if (newRemaining <= 0n) {
          await this.repo.markPaymentAllocated(tx, tenantId, paymentId);
        }

        // Reactivation path if debt is now fully paid
        let debtStatusAfter: DebtStatus = debt.status;
        if (outstanding - allocate === 0n && debt.status !== DebtStatus.Cleared) {
          const wasSuspended = debt.status === DebtStatus.Suspended;

          const updated = await this.repo.updateDebtStatus(
            tx,
            tenantId,
            debt.id,
            debt.status,
            DebtStatus.Cleared,
            {
              closed_at: new Date(),
              reactivate_failed_at: null,
              reactivate_failure_reason: null,
            },
          );

          if (!updated) {
            throw new ConflictException({ code: 'debt_state_changed' });
          }

          await this.ledger.post(tx, {
            tenantId,
            entryType: DEBT_LEDGER_ENTRY_TYPES.DebtClosed,
            amount: debt.original_amount,
            currency: debt.currency,
            debitAccount: LEDGER_ACCOUNTS.DeferredRevenue,
            creditAccount: LEDGER_ACCOUNTS.Revenue,
            refTable: 'debts',
            refId: debt.id,
            actorId,
          });

          await this.outbox.emit(tx, {
            tenantId,
            event: DEBT_OUTBOX_EVENTS.DebtPaid,
            payload: {
              debt_id: debt.id,
              user_id: debt.user_id,
              paid_amount: dto.amount,
              currency: debt.currency,
              was_suspended: wasSuspended,
            },
          });

          await this.outbox.emit(tx, {
            tenantId,
            event: DEBT_OUTBOX_EVENTS.DebtClosed,
            payload: { debt_id: debt.id, user_id: debt.user_id, via: 'manual-allocate' },
          });

          debtStatusAfter = DebtStatus.Cleared;

          if (wasSuspended) {
            await this.attemptReactivate(tx, updated);
          }
        }

        const finalDebt = await this.repo.getDebtWithBalance(tx, tenantId, dto.debt_id);

        return {
          allocation_id: allocation.id,
          payment_id: paymentId,
          debt_id: dto.debt_id,
          amount: dto.amount,
          payment_remaining_unallocated: fromBigInt4(newRemaining),
          debt_outstanding_after: finalDebt!.outstanding_amount,
          debt_status_after: debtStatusAfter,
        };
      }),
    );
  }

  // =====================================================================
  // 4.7  MANUAL ENFORCE
  // =====================================================================
  async enforceDebt(
    debtId: string,
    dto: EnforceDebtDto,
    actorId: string,
  ): Promise<{
    debt_id: string;
    previous_status: DebtStatus;
    new_status: DebtStatus;
    core_engine_called: boolean;
    outbox_emitted: string[];
  }> {
    const tenantId = this.tenantCtx.requireTenantId();

    return this.idem.wrap(
      tenantId,
      'POST /v1/debts/:id/enforce',
      dto.idempotency_key,
      () => this.pool.transaction(async (tx) => {
        const debt = await this.repo.findDebtById(tx, tenantId, debtId, true);
        if (!debt) throw new NotFoundException({ code: 'debt_not_found' });

        await this.acl.requireRole('operator:debt:enforce');
        await this.acl.requireManagerInScope(debt.manager_id);

        const previous = debt.status;
        const outbox: string[] = [];

        if (dto.action === 'suspend') {
          if (![DebtStatus.ActiveWithDebt, DebtStatus.Overdue].includes(previous)) {
            throw new ConflictException({
              code: 'invalid_transition',
              from: previous,
              to: 'suspended',
            });
          }
          const updated = await this.repo.updateDebtStatus(
            tx,
            tenantId,
            debtId,
            previous,
            DebtStatus.Suspended,
            {
              enforced_at: new Date(),
              suspend_failed_at: null,
              suspend_failure_reason: null,
            },
          );
          if (!updated) throw new ConflictException({ code: 'debt_state_changed' });

          await this.audit.log(tx, {
            tenantId,
            actor: actorId,
            actorId,
            action: 'debt.enforce.suspend',
            target: `debt:${debtId}`,
            payload: { reason: dto.reason, from: previous, manual: true },
          });

          // Core engine call — failure recorded, NOT a tx rollback.
          await this.callCoreSuspend(tx, updated, dto.reason);
          outbox.push(DEBT_OUTBOX_EVENTS.ServiceSuspendedDueDebt);
        } else if (dto.action === 'reinstate') {
          if (previous !== DebtStatus.Suspended) {
            throw new ConflictException({
              code: 'invalid_transition',
              from: previous,
              to: 'reinstate',
            });
          }
          // Verify outstanding == 0 first
          const bal = await this.repo.getDebtWithBalance(tx, tenantId, debtId);
          if (toBigInt4(bal!.outstanding_amount) !== 0n) {
            throw new ConflictException({
              code: 'debt_not_paid',
              outstanding: bal!.outstanding_amount,
            });
          }

          const updated = await this.repo.updateDebtStatus(
            tx,
            tenantId,
            debtId,
            previous,
            DebtStatus.Cleared,
            {
              closed_at: new Date(),
              reactivate_failed_at: null,
              reactivate_failure_reason: null,
            },
          );
          if (!updated) throw new ConflictException({ code: 'debt_state_changed' });

          await this.ledger.post(tx, {
            tenantId,
            entryType: DEBT_LEDGER_ENTRY_TYPES.DebtClosed,
            amount: updated.original_amount,
            currency: updated.currency,
            debitAccount: LEDGER_ACCOUNTS.DeferredRevenue,
            creditAccount: LEDGER_ACCOUNTS.Revenue,
            refTable: 'debts',
            refId: updated.id,
            actorId,
          });

          await this.audit.log(tx, {
            tenantId,
            actor: actorId,
            actorId,
            action: 'debt.enforce.reinstate',
            target: `debt:${debtId}`,
            payload: { reason: dto.reason, manual: true },
          });

          await this.outbox.emit(tx, {
            tenantId,
            event: DEBT_OUTBOX_EVENTS.DebtPaid,
            payload: {
              debt_id: debtId,
              user_id: updated.user_id,
              paid_amount: updated.original_amount,
              currency: updated.currency,
              was_suspended: true,
              manual: true,
            },
          });

          await this.attemptReactivate(tx, updated);
          outbox.push(DEBT_OUTBOX_EVENTS.DebtPaid);
        }

        return {
          debt_id: debtId,
          previous_status: previous,
          new_status:
            dto.action === 'suspend' ? DebtStatus.Suspended : DebtStatus.Cleared,
          core_engine_called: true,
          outbox_emitted: outbox,
        };
      }),
    );
  }

  // =====================================================================
  // 4.8  WRITE-OFF (optional, operator action)
  // =====================================================================
  async writeoffDebt(
    debtId: string,
    dto: WriteoffDebtDto,
    actorId: string,
  ): Promise<{ debt_id: string; written_off_at: string }> {
    const tenantId = this.tenantCtx.requireTenantId();

    return this.idem.wrap(
      tenantId,
      'POST /v1/debts/:id/writeoff',
      dto.idempotency_key,
      () => this.pool.transaction(async (tx) => {
        const debt = await this.repo.findDebtById(tx, tenantId, debtId, true);
        if (!debt) throw new NotFoundException({ code: 'debt_not_found' });

        await this.acl.requireRole('operator:debt:writeoff');
        await this.acl.requireManagerInScope(debt.manager_id);

        if (debt.status === DebtStatus.Cleared || debt.written_off_at) {
          throw new ConflictException({ code: 'already_terminal' });
        }

        const bal = await this.repo.getDebtWithBalance(tx, tenantId, debtId);
        const outstanding = toBigInt4(bal!.outstanding_amount);

        const updated = await this.repo.updateDebtStatus(
          tx,
          tenantId,
          debtId,
          debt.status,
          DebtStatus.Cleared,
          {
            closed_at: new Date(),
            written_off_at: new Date(),
          },
        );
        if (!updated) throw new ConflictException({ code: 'debt_state_changed' });

        await this.ledger.post(tx, {
          tenantId,
          entryType: DEBT_LEDGER_ENTRY_TYPES.DebtWrittenOff,
          amount: fromBigInt4(outstanding),
          currency: debt.currency,
          debitAccount: LEDGER_ACCOUNTS.BadDebt,
          creditAccount: LEDGER_ACCOUNTS.AR,
          refTable: 'debts',
          refId: debt.id,
          actorId,
        });

        await this.audit.log(tx, {
          tenantId,
          actor: actorId,
          actorId,
          action: 'debt.writeoff',
          target: `debt:${debtId}`,
          payload: { reason: dto.reason, outstanding: fromBigInt4(outstanding) },
        });

        await this.outbox.emit(tx, {
          tenantId,
          event: DEBT_OUTBOX_EVENTS.DebtWrittenOff,
          payload: {
            debt_id: debtId,
            user_id: debt.user_id,
            outstanding: fromBigInt4(outstanding),
            reason: dto.reason,
          },
        });

        return {
          debt_id: debtId,
          written_off_at: updated.written_off_at!.toISOString(),
        };
      }),
    );
  }

  // =====================================================================
  // Core engine helpers — record failure, do NOT rollback.
  // =====================================================================
  private async callCoreSuspend(
    tx: PoolClient,
    debt: DebtRow,
    reason: string,
  ): Promise<void> {
    const tenantId = this.tenantCtx.requireTenantId();
    try {
      await this.core.suspend({
        tenantId,
        userId: debt.user_id,
        reason: reason || 'debt_overdue',
        refTable: 'debts',
        refId: debt.id,
      });
      await this.core.disconnectSession({
        tenantId,
        userId: debt.user_id,
        reason: 'debt_overdue',
        refTable: 'debts',
        refId: debt.id,
      });
      // Quota block: best-effort via outbox pattern (handled by Quota service consumer)
      await this.outbox.emit(tx, {
        tenantId,
        event: DEBT_OUTBOX_EVENTS.ServiceSuspendedDueDebt,
        payload: {
          debt_id: debt.id,
          user_id: debt.user_id,
          outstanding_amount: (await this.repo.getDebtWithBalance(tx, tenantId, debt.id))?.outstanding_amount,
          currency: debt.currency,
          reason: reason || 'debt_overdue',
        },
      });
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : String(err);
      this.log.error(`core.suspend failed for debt ${debt.id}: ${msg}`);
      // Record failure for reconciliation cron. DO NOT rollback.
      await tx.query(
        `UPDATE debts
            SET suspend_failed_at = now(),
                suspend_failure_reason = $3,
                suspend_retry_count = suspend_retry_count + 1
          WHERE tenant_id = $1 AND id = $2`,
        [tenantId, debt.id, msg.slice(0, 1024)],
      );
    }
  }

  private async attemptReactivate(
    tx: PoolClient,
    debt: DebtRow,
  ): Promise<void> {
    const tenantId = this.tenantCtx.requireTenantId();
    try {
      await this.core.reactivate({
        tenantId,
        userId: debt.user_id,
        reason: 'debt_cleared',
        refTable: 'debts',
        refId: debt.id,
      });
      await this.repo.clearReactivateFailure(tx, tenantId, debt.id);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : String(err);
      this.log.error(`core.reactivate failed for debt ${debt.id}: ${msg}`);
      await tx.query(
        `UPDATE debts
            SET reactivate_failed_at = now(),
                reactivate_failure_reason = $3,
                reactivate_retry_count = reactivate_retry_count + 1
          WHERE tenant_id = $1 AND id = $2`,
        [tenantId, debt.id, msg.slice(0, 1024)],
      );
    }
  }
}

// =====================================================================
// Decimal helpers — NUMERIC(18,4) round-trip without floats.
// =====================================================================
function toBigInt4(decimal: string): bigint {
  // "1500.00" -> 15000000n  (4 decimal places)
  const [int, frac = ''] = decimal.split('.');
  const fracPadded = (frac + '0000').slice(0, 4);
  return BigInt(int + fracPadded);
}

function fromBigInt4(n: bigint): string {
  // 15000000n -> "1500.0000"
  const s = n.toString().padStart(5, '0');
  const int = s.slice(0, -4) || '0';
  const frac = s.slice(-4);
  return `${int}.${frac}`;
}

// Helper: pool.transaction wrapper since pg.Pool has no built-in helper.
declare module 'pg' {
  interface Pool {
    transaction<T>(fn: (client: PoolClient) => Promise<T>): Promise<T>;
  }
}
(Pool.prototype as unknown as { transaction: <T>(fn: (c: PoolClient) => Promise<T>) => Promise<T> }).transaction = async function <T>(
  fn: (client: PoolClient) => Promise<T>,
): Promise<T> {
  const client = await this.connect();
  try {
    await client.query('BEGIN');
    const result = await fn(client);
    await client.query('COMMIT');
    return result;
  } catch (err) {
    try {
      await client.query('ROLLBACK');
    } catch {
      /* swallow */
    }
    throw err;
  } finally {
    client.release();
  }
};
