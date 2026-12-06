# Credit wallet API/service contract

Authenticated verified Owner/Admin (settings.update), business-scoped read-only routes:

| Method | Path after `/api/v1/businesses/{business}/credit-wallet` | Result |
| --- | --- | --- |
| GET | empty | wallet available/reserved/total/version, hold counts, plan_writable |
| GET | `/ledger` | 20 entries/page; optional kind=all/grant/revoke/reserve/start/capture/release/expire/refund |
| GET | `/reservations` | 20 reservations/page; optional status=all/reserved/processing/captured/released/expired/refunded |
| GET | `/reservations/{id}` | Own business reservation only |

Locale en/ta/si and private/no-store apply. Wrong role 403, inaccessible business/reservation 404, invalid filters 422. No HTTP credit mutation or ledger edit/delete route. Ledger responses hide adjustment request IDs/hashes; references/operator/reason remain visible to management. Reservation operation_key is an opaque job UUID and grants no access by itself.

A zero-initialized wallet has version 0 and no artificial opening entry. Every ledger event increments version once and stores signed available_delta/reserved_delta plus both after balances. Total is available+reserved, not lifetime grants or a cash balance. Credits are integers; operation max 1,000,000; current wallet total max 1,000,000,000.

| Action | Allowed prior state | Available delta | Reserved delta | Next state |
| --- | --- | ---: | ---: | --- |
| grant | Operator adjustment | +N | 0 | none |
| revoke | Operator adjustment, available >= N | -N | 0 | none |
| reserve | New processing key, active plan, available >= N | -N | +N | reserved |
| start | reserved, live deadline, active plan | 0 | 0 | processing |
| capture | processing, confirmed success | 0 | -N | captured |
| release | reserved/processing, confirmed failure/cancellation | +N | -N | released |
| expire | reserved only, deadline <= now | +N | -N | expired |
| refund | captured only, confirmed refund | +N | 0 | refunded |

Service methods: `CreditWallet::adjust(...)`, `reserve(...)`, `settle(...)`, `summary(...)`; `CreditAudit::inspect(...)` reconciles the account. Caller authentication, pricing and provider/consent/feature authorization belong to the trusted integration; there is no browser route to these mutations. reserve accepts purpose try_on/local_test and an integer TTL 1–1440 minutes (default 15). Same business/operation key must retain amount/purpose and returns its original reservation/deadline; use a new key for a genuinely new attempt.

All mutations lock Business then CreditAccount, followed by the scoped reservation when relevant. The latest ledger version/balances and sum of open reserved/processing holds must match before a write. Wallet, reservation and event change in one DB transaction. Unique indexes enforce ledger version, adjustment request ID/reference and per-reservation action; composite foreign keys prohibit cross-business ledger/hold links. Available/reserved cannot go negative or exceed the total cap.

Operator grant/revoke uses a UUID request ID plus uppercase unique business reference. Exact canonical request retries return the original receipt before stale-version checks; changed values conflict. A new request needs the current expected version. A reference cannot be reused under a new key. Receipt hashes include amount, kind, expected version, reference, reason/operator. reserve/start/capture/release/refund/expiry are idempotent by reservation key/action; a replay returns the original entry and current reservation state without a second mutation. A refunded reservation cannot be charged again by replaying capture. Incompatible new transitions return 409.

Plan access is required for new reserve/start only. Grant/revoke and settlement of already-started work remain possible after plan expiry. Cleanup releases expired undispatched reserved holds only; processing holds do not auto-refund. An expired reserved hold still contributes to Held until a verified cleanup/release commits, and is flagged awaiting_expiry in read responses. Failed cleanup is retryable and leaves credits held.

Commands:

```text
mirror:credits:adjust BUSINESS grant|revoke AMOUNT --expected-version=N --request-id=UUID --reference=UNIQUE --operator="..." --reason="..."
mirror:credits:simulate BUSINESS reserve --amount=N --key=UUID --operator="..." --reason="..."
mirror:credits:simulate BUSINESS start|capture|release|refund --reservation=UUID --operator="..." --reason="..."
mirror:credits:release-expired [--business=UUID] [--limit=500]
mirror:credits:audit BUSINESS
```

Simulator is local/testing-only and can settle only local_test reservations. Expiry batches are bounded to 1–5000. Audit locks a consistent business/wallet snapshot and checks every historical running balance/lifecycle without repairing anything; nonzero exit indicates inconsistency. No scheduler, external messaging, provider call or payment action is installed.

Schema: credit_wallets (one/business, available, reserved, version); credit_reservations (scoped operation key, fixed purpose/credits, lifecycle and timestamps); credit_ledger (immutable application event data, deltas/after-balances/version, attribution and optional adjustment receipt). Current UI is read-only and loads separately. Privileged direct DB edits are outside application immutability; keep backups. No partial charge/refund, purchase flow, subscription-period free credits, automatic renewal or actual AI processing is included.
