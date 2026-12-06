# Module 17 — Credit Wallet & Ledger

Requires working Modules 01–16. Adds a business-wide usage-credit wallet, ledger, reservations, dispatch/start phase, charge/release/refund settlement, safe pending-hold expiry and reconciliation. Includes English/Tamil/Sinhala read-only wallet UI. No payment collection or AI provider integration is added. Credits are integer internal usage units, not currency.

## 1. Copy the patch

Stop Laravel and Vite with Ctrl+C. Back up custom source changes and the development database. Extract this ZIP to a temporary folder, then merge `apps` and `docs` into:

`C:\Users\ijasi\Desktop\ai-mirror`

Allow replacing matching files. Keep .env, databases, private images, vendor and node_modules. No new Composer/npm package or setup/apply script is needed. Do not run migrate:fresh, migration rollback, setup:api or composer create-project.

New backend: CreditAccount/CreditReservation/CreditEntry models, CreditWallet/CreditAudit services, read-only controller, four operator/maintenance commands, migration and tests. Replacements: Business-created initialization, provider, routes and language catalogs. New frontend: credit wallet/balance/reservation components, styles/helpers/tests. Replacements: BusinessWorkspace, translations/component fixture, lazy-loading dev check, milestone and roadmap.

## 2. Backend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
php artisan test --filter=CreditWalletTest
php artisan test --filter=PlanEntitlementsTest
php artisan test --filter=BranchInventoryTest
php artisan test --filter=CatalogueTransferTest
php artisan test --filter=ProductImagesTest
php artisan test --filter=CatalogueTest
php artisan test --filter=LanguageSupportTest
php artisan test --filter=StaffInvitationTest
php artisan test --filter=BranchManagementTest
php artisan test --filter=BusinessBrandingTest
php artisan test --filter=WorkspacePermissionsTest
php artisan test --filter=AuthenticationTest
php artisan test --filter=TenantIsolationTest
php artisan test --filter=HealthTest
php artisan serve
```

Expected new suite **35 tests / 207 assertions**. Full regression **289 tests / 1708 assertions**. Tests use isolated in-memory SQLite. Existing image suites still need GD/EXIF.

Migration creates `credit_wallets`, `credit_reservations` and `credit_ledger`. Existing businesses receive zero available/held credits and wallet version 0; no credit transaction is invented. New workspaces also start at zero. Plans do not automatically grant credits. Existing products, branch stock, memberships, plans and images are preserved.

## 3. Frontend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/credits/credits.test.mjs src/features/plans/plans.test.mjs src/features/inventory/inventory.test.mjs src/features/catalogue/bulk-catalogue.test.mjs src/features/catalogue/product-images.test.mjs src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
node scripts/check-workspace-dev.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev -- --force
```

Expected **52 frontend tests**, actual three-language component rendering, Vite development import-order check and production build pass. Vite's existing >500 kB application/translation advisory remains; wallet, plans, inventory and catalogue load separately. Open http://127.0.0.1:5173 and Ctrl+F5.

## 4. Open your wallet

DarlzzMart → **Credit wallet** (Owner/Admin only). Initially Available = 0, Held = 0, Wallet total = 0, version = 0. Zero is expected; Development access or a plan assignment is not a credit purchase.

- **Available**: credits that can be reserved for new work.
- **Held**: credits already removed from Available and reserved for pending/processing work.
- **Wallet total**: Available + Held, excluding already-charged credits.
- **Credit ledger**: ordered, paginated events with signed available/held changes, resulting balances, reason, operator and optional adjustment reference.
- **Reservations**: pending/processing/terminal records; View reservation shows its amount, status and phase timestamps.

Refresh wallet after CLI changes. Displayed values are snapshots. No Add credits, Charge, Release or Refund HTTP action is available to shop accounts. Funding uses trusted operator commands; processing lifecycle methods are for the backend service. Hosting without CLI will need the later authenticated platform-administration flow for manual credit operations.

## 5. Add 50 local test credits

Use a separate test workspace if you prefer to keep DarlzzMart's wallet at zero. Copy the chosen business UUID from phpMyAdmin → businesses → id, matching its name. Replace `YOUR_BUSINESS_UUID` in every example with that ID. Read the wallet version in the UI before adjusting; a new wallet starts at 0.

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan mirror:credits:adjust 01a19b65-4071-73f9-80b6-88574d562f12 grant 50 --expected-version=0 --request-id=8286fbb8-92fb-4fdc-89a4-2a1641d974f0 --reference=DEV-TOPUP-001 --operator="Mohamed Ijas" --reason="Local wallet test credits"
```

Refresh Credit wallet: Available **50**, Held **0**, version **1**. Ledger shows Credit addition. This is a manual test grant, not a recorded payment.

An exact retry of the same complete command returns its original receipt without adding another 50. Keep the same request ID, reference, expected version, amount, operator and reason when retrying an uncertain result. A changed payload with the same request ID is rejected. A reference is unique within the business, even with a new request ID, so the same intended top-up cannot be added again under that reference.

For a genuinely new adjustment, generate a fresh UUID request ID, choose a new reference and use the current wallet version. Reference is normalized uppercase and accepts letters/numbers/dot/underscore/colon/hyphen (1–120 characters). Operator/reason are required, bounded and reject control characters. Credits per operation: 1–1,000,000. Available + Held may not exceed 1,000,000,000.

## 6. Test a reservation and charge without an AI provider

The simulator is enabled only when APP_ENV is local or testing. It creates **Local test** reservations and cannot settle real try_on-purpose reservations. It never uploads photos or calls a provider.

1. Reserve 3 credits using a new processing key:

```bat
php artisan mirror:credits:simulate 01a19b65-4071-73f9-80b6-88574d562f12 reserve --amount=3 --key=c8930f23-9d4a-433f-9a93-4d6e24edfc99 --operator="Mohamed Ijas" --reason="Local reservation test"
```

Output contains `reservation.id`. Copy that exact ID and replace `YOUR_RESERVATION_UUID` below. The same ID is also visible in the Reservations tab.

2. Refresh: Available **47**, Held **3**, total **50**, wallet version **2**. The reservation is Held. No credits have been charged yet.
3. Mark dispatch/start intent:

```bat
php artisan mirror:credits:simulate 01a19b65-4071-73f9-80b6-88574d562f12 start --reservation=01a19b65-4071-73f9-80b6-88574d562f12 --operator="Mohamed Ijas" --reason="Local processing start"
```

Available/Held remain **47 / 3**; state Processing; version **3**. The zero-balance-delta phase is still audited.

4. Confirm simulated success and consume the hold:

```bat
php artisan mirror:credits:simulate 01a19b65-4071-73f9-80b6-88574d562f12 capture --reservation=01a19b65-4071-73f9-80b6-88574d562f12 --operator="Mohamed Ijas" --reason="Local confirmed success"
```

Available **47**, Held **0**, total **47**, state Charged, version **4**. Available does not decrease again during charge because it was already moved into Held during reservation. Retrying capture does not charge twice.

5. Test a confirmed refund of that charged reservation:

```bat
php artisan mirror:credits:simulate 01a19b65-4071-73f9-80b6-88574d562f12 refund --reservation=01a19b65-4071-73f9-80b6-88574d562f12 --operator="Mohamed Ijas" --reason="Local refund test"
```

Available **50**, Held **0**, state Refunded, version **5**. Retry does not refund again. A later retry of the old capture returns its historical receipt/current terminal reservation state and never charges again.

The example versions assume you started from zero and followed only these commands. Wallet version increases for every appended ledger event, including a start phase. This version is independent of plan/product/stock versions.

## 7. Test failure release and expiry

For another attempt use a **new processing UUID key**. A previous key always returns its original reservation, even after release/refund; it never creates a new hold or extends its deadline.

- To simulate confirmed failure/cancellation before or after start, reserve another 3 credits and use `release` on its new reservation ID. Available returns to its pre-reservation value; Released is terminal.
- Capture requires Processing; it cannot charge an undispatched Held reservation. Refund requires an already Charged reservation. Settlement uses the full reserved amount; partial captures/refunds are not added here.
- An undispatched reservation has a 15-minute deadline by default. After that time start is rejected, and the UI reports Awaiting expiry release. Credits stay held until cleanup or an explicit confirmed release.

Release expired **undispatched** holds:

```bat
php artisan mirror:credits:release-expired --business=01a19b65-4071-73f9-80b6-88574d562f12 --limit=500
```

The business option is optional; omitting it scans all businesses. Each run handles at most the specified batch (1–5000). Repeat if more remain. Exact expiry/retry cannot return credits twice. No scheduler is installed automatically.

**Processing holds never auto-release because of elapsed time.** A clock deadline does not prove that a provider failed. They need a confirmed success/failure settlement from the backend service. This prevents an expiry sweep from returning credits for uncertain in-flight work. The module does not perform actual AI processing, so real processing holds are introduced only by later backend integration.

Plan expiry/pause blocks new reservations and new dispatch/start transitions. Existing Processing work can still be charged, released or refunded after plan expiry so recovery remains possible. Historical reservation/action retries never perform a second mutation. Credit funding/removal by the trusted operator is independent of plan eligibility and does not activate the plan.

## 8. Operator removal and audit

Remove only **Available** credits with operation `revoke`, a fresh request ID/reference, current wallet version and a reason. Held credits cannot be revoked. It is a manual usage-credit adjustment, not an automatic payment refund.

```bat
php artisan mirror:credits:adjust 01a19b65-4071-73f9-80b6-88574d562f12 revoke 5 --expected-version=5 --request-id=3c9d0ae9-e661-4f86-badb-c29287bb552c --reference=DEV-REMOVE-001 --operator="Mohamed Ijas" --reason="Remove unused local test credits"
```

Use your actual current version and balance; 5 is only the version after the five-event example above. A refund that would exceed the wallet cap is rejected atomically; review the account with the operator instead of editing balances directly.

Read-only reconciliation:

```bat
php artisan mirror:credits:audit 01a19b65-4071-73f9-80b6-88574d562f12
```

Expect `consistent: true` and exit code 0. The audit checks contiguous wallet versions, signed deltas, running balances, wallet totals, reservation amounts/links and state transitions, plus the total of open holds. Failure returns nonzero with errors and does not repair data. Every normal mutation also checks the latest ledger/wallet agreement and open-held total before writing. Ledger writes and balance/reservation changes commit in one transaction; ledger failure rolls everything back.

Do not directly edit balances, reservation states or historical ledger rows in phpMyAdmin. The application exposes no ledger edit/delete routes. This is an append-only application workflow, not a cryptographic guarantee against a privileged database administrator. Preserve database backups and resolve discrepancies with the underlying cause identified.

## 9. Permissions and backend integration

Owner/Admin can read this business's wallet, ledger and reservations through settings.update. Staff, Branch Managers, unknown roles, revoked memberships and foreign businesses are denied. Credit settlement/funding has no shop-facing HTTP route. The simulator is local/testing-only; production credit grants/revokes/audit/expiry require trusted server CLI access. Reason/operator text is displayed as text, not executed.

The internal `CreditWallet` service is prepared for Module 19 processing integration:

- Calculate the cost on the server; never accept browser-supplied credit amounts/outcomes.
- Check session/role/branch/consent/provider/feature rules before calling it. Wallet reservation checks active plan access, but does not authorize a provider request or turn on generation.
- Reserve with a business-scoped UUID processing key; amount/purpose are immutable for that key. Same key preserves the original deadline.
- Transition to Processing before dispatch. A replayed start is not permission to dispatch the provider again. Later processing code must use durable job/outbox/provider idempotency and only deliver a result after confirmed charging.
- Capture after confirmed success, release after confirmed failure/cancellation, refund only an already charged reservation according to the trusted workflow. Always inspect the returned current state on retries.
- Started-but-uncertain work retains its hold until verified; do not release it merely because a timer expired.

No money collection, payment verification/webhook, exchange rate, automatic plan credit allotment, automatic renewal, credit purchase UI, actual try-on cost promise or customer generation is added. These credits are not branch stock and do not alter catalogue prices or versions.

## 10. Manual acceptance

- Open zero wallet; add 50 with the trusted command; refresh; exact retry must stay at 50.
- Run reserve/start/capture/refund and verify 50/0 → 47/3 → 47/3 → 47/0 → 50/0. Inspect all five ledger events.
- Reserve more than Available: expect failure with no partial hold. Attempt removal of Held credits: expect failure.
- Try the same key with a changed amount or reference under a new request ID: expect conflict.
- Use two operator terminals with one expected wallet version; only the first new adjustment should succeed.
- Run expired-hold cleanup; Processing holds must remain untouched. Run the audit afterward.
- Pause the test business's plan; wallet/history stays readable, new reserve/start fails, existing work can still settle.
- Staff Incognito: no Credit wallet button; copied wallet/ledger/reservation URLs deny access. Revoke Admin membership and confirm the current session loses read access.
- Verify Tamil/Sinhala labels, long reasons, mobile table swipe, keyboard/Escape and refresh persistence.

Validation here: PHP 8.3 + SQLite, 289 backend tests / 1708 assertions, 52 Node tests, actual wallet/balance/reservation plus prior components rendered in three languages, Vite dev check and production build. Real cookie/session HTTP and trusted CLI checks covered zero initialization, roles, no public mutation, exact grant replay, local reservation/start/charge/refund balances, private reservation lookup, Tamil validation, audit and revocation. Synthetic units; log mail only; no provider/payment calls.

Interactive Windows browser/mobile visuals, Windows/MySQL concurrency and production deployment remain manual. Next: **Module 18 — Private Media & Consent**.
