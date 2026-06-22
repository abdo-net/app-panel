# RADIUS-SYS Debt Module — Example Requests

All requests use the existing RADIUS-SYS auth (`Authorization: Bearer …`)
and tenant scoping. Mutating requests MUST send `Idempotency-Key`.

The `Authorization` and `Idempotency-Key` headers are omitted from later
examples for brevity.

---

## 1. Activate a user with `payment_mode = debt` (internal — Activation Module)

```http
POST /internal/v1/activations/8a3f…/debt
Authorization: Bearer <service-account-token>
Idempotency-Key: 5d3a9e10-…
Content-Type: application/json

{
  "service_id": "11111111-1111-1111-1111-111111111111",
  "user_id":   "22222222-2222-2222-2222-222222222222",
  "manager_id":"33333333-3333-3333-3333-333333333333",
  "currency": "ETB",
  "amount":  "1500.00",
  "due_at":  "2026-07-06T23:59:59Z",
  "grace_period_hours": 72,
  "idempotency_key": "5d3a9e10-..."
}
```

**201 Created**

```json
{
  "data": {
    "id": "44444444-4444-4444-4444-444444444444",
    "activation_id": "8a3f…",
    "status": "active_with_debt",
    "original_amount": "1500.00",
    "currency": "ETB",
    "due_at": "2026-07-06T23:59:59Z",
    "grace_until": "2026-07-09T23:59:59Z"
  }
}
```

---

## 2. List a user's debts

```http
GET /v1/users/22222222-…/debts?limit=20
```

**200 OK**

```json
{
  "items": [
    {
      "id": "4444…",
      "activation_id": "8a3f…",
      "status": "active_with_debt",
      "currency": "ETB",
      "original_amount": "1500.00",
      "allocated_amount": "500.00",
      "outstanding_amount": "1000.00",
      "due_at": "2026-07-06T23:59:59Z",
      "grace_until": "2026-07-09T23:59:59Z",
      "enforced_at": null,
      "closed_at": null,
      "written_off_at": null,
      "created_at": "2026-06-22T10:00:00.000Z",
      "updated_at": "2026-06-22T10:00:00.000Z"
    }
  ],
  "next_cursor": null
}
```

---

## 3. Get debt detail (with allocations)

```http
GET /v1/debts/4444…
```

**200 OK** — includes `allocations: [{ id, payment_id, amount, allocated_at }]`.

---

## 4. Get debt status (hot path — Sessions/Quota/UI)

```http
GET /v1/debts/4444…/status
Cache-Control: max-age=30
```

**200 OK**

```json
{
  "data": {
    "debt_id": "4444…",
    "user_id": "2222…",
    "activation_id": "8a3f…",
    "status": "active_with_debt",
    "outstanding_amount": "1000.00",
    "currency": "ETB",
    "due_at": "2026-07-06T23:59:59Z",
    "grace_until": "2026-07-09T23:59:59Z",
    "is_blocking": false,
    "is_suspended": false
  }
}
```

---

## 5. Register a payment (auto-allocates)

```http
POST /v1/payments
Idempotency-Key: aaaaaaaa-bbbb-…
Content-Type: application/json

{
  "user_id":   "22222222-…",
  "manager_id":"33333333-…",
  "currency": "ETB",
  "amount":  "1500.00",
  "method":  "cash",
  "external_ref": "AGT-2026-998877",
  "idempotency_key": "aaaaaaaa-bbbb-…"
}
```

**201 Created** — payment auto-allocated, debt `cleared`, `CoreEngineClient.reactivate` invoked, outbox event `debt.paid` emitted.

```json
{
  "data": {
    "payment": {
      "id": "55555555-…",
      "status": "allocated",
      "amount": "1500.00",
      "remaining_unallocated": "0.0000",
      "currency": "ETB",
      "user_id": "2222…",
      "manager_id": "3333…",
      "method": "cash",
      "external_ref": "AGT-2026-998877",
      "received_at": "2026-06-22T10:00:00.000Z",
      "created_at": "2026-06-22T10:00:00.000Z"
    },
    "allocations": [
      {
        "allocation_id": "66666666-…",
        "debt_id": "4444…",
        "amount": "1500.00",
        "debt_status_after": "cleared"
      }
    ]
  }
}
```

---

## 6. Manual allocation (split-payment override)

```http
POST /v1/payments/55555555-…/allocate
Idempotency-Key: cccccc-…
Content-Type: application/json

{
  "debt_id": "4444…",
  "amount":  "500.00",
  "idempotency_key": "cccc…"
}
```

**200 OK**

```json
{
  "data": {
    "allocation_id": "77777777-…",
    "payment_id": "5555…",
    "debt_id": "4444…",
    "amount": "500.00",
    "payment_remaining_unallocated": "0.0000",
    "debt_outstanding_after": "0.0000",
    "debt_status_after": "cleared"
  }
}
```

---

## 7. Manual enforcement (operator override)

```http
POST /v1/debts/4444…/enforce
Idempotency-Key: dddd-…

{
  "action": "suspend",
  "reason": "operator override: VIP customer dispute, suspending pending review",
  "idempotency_key": "dddd-…"
}
```

**200 OK**

```json
{
  "data": {
    "debt_id": "4444…",
    "previous_status": "overdue",
    "new_status": "suspended",
    "core_engine_called": true,
    "outbox_emitted": ["service.suspended_due_debt"]
  }
}
```

---

## 8. Write-off (terminal, audit-logged)

```http
POST /v1/debts/4444…/writeoff
Idempotency-Key: eeee-…

{
  "reason": "abandoned account, tenant authorized write-off per policy FIN-12",
  "idempotency_key": "eeee-…"
}
```

**200 OK**

```json
{
  "data": {
    "debt_id": "4444…",
    "written_off_at": "2026-06-22T11:00:00.000Z"
  }
}
```

---

## 9. List all debts (operator view)

```http
GET /v1/debts?user_id=2222…&status=overdue&limit=50
```

---

## Error envelope

```json
{
  "error": {
    "code": "debt_already_open",
    "message": "Activation already has an open debt",
    "details": { "debt_id": "4444…" }
  }
}
```

---

## Idempotency replay

Re-sending the same `POST /v1/payments` with the same `Idempotency-Key`
returns the original `201` response with header
`Idempotency-Replayed: true` and no side effects.
