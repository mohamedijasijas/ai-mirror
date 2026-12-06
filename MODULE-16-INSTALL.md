# Module 16 — Plans & Entitlements

Requires working Modules 01–15. Adds Plans & usage, tier configuration, stored-branch/product quotas, reserved staff seats, feature gates, finite trials/periods, trusted operator assignment and plan audit history. This is entitlement infrastructure: it does not collect payments, verify subscriptions with a gateway, renew automatically or grant AI credits.

## 1. Copy the patch

Stop Laravel and Vite with Ctrl+C. Back up custom source changes and your development database. Extract this ZIP to a temporary folder and merge its `apps` and `docs` folders into:

`C:\Users\ijasi\Desktop\ai-mirror`

Allow replacement of matching source files. Keep .env, databases, private media, vendor and node_modules. No Composer/npm package or setup script is added. Do not run migrate:fresh, migration rollback, setup:api or composer create-project.

New backend: plans.php configuration, BusinessPlan/BusinessPlanEvent models, Entitlements support, PlanController, operator show/assign commands, migration and tests. Replacements integrate checks into Business initialization, branch/catalogue/member/invitation/media/CSV/inventory writers, routes/provider and language catalogs. New frontend PlansPanel/styles/helpers/tests; replacements include workspace lazy loading, inventory plan notice, translations/component fixture, dev check, milestone and roadmap. The inventory modal header height correction is included.

## 2. Backend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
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

Expected new suite: **29 tests / 154 assertions**. Full regression: **254 tests / 1501 assertions**. Tests use isolated SQLite. Existing GD/EXIF prerequisites remain necessary for image tests.

The migration creates `business_plans` and `business_plan_events`. Each existing business receives version 1 **Development access** and a migration audit entry. It does not seed/remove branches/products/stock or alter prices, credits or memberships. New workspaces receive their configured default assignment inside the existing workspace-registration transaction.

## 3. Frontend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/plans/plans.test.mjs src/features/inventory/inventory.test.mjs src/features/catalogue/bulk-catalogue.test.mjs src/features/catalogue/product-images.test.mjs src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
node scripts/check-workspace-dev.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev -- --force
```

Expected **47 frontend tests**, Vite development import-order check and three-language component rendering pass. Production build succeeds; Vite retains its >500 kB translation/application chunk advisory. Plans, inventory and catalogue UI load as separate chunks. Open http://127.0.0.1:5173 and Ctrl+F5.

## 4. Open Plans & usage

DarlzzMart → **Plans & usage**. Owner/Admin can see current plan/status/version/period, three usage counters and feature eligibility. Staff/Branch Managers cannot read plan/usage/history endpoints. Refresh usage after changing resources or an operator changing the plan; the page is a snapshot, not a live subscription clock.

Your existing local business stays on Development access. This preserves normal work while building, within the documented development caps. It is not a paid subscription. It is effective only when Laravel APP_ENV is exactly local or testing. Do not set APP_ENV=local on a production server to activate it.

Default tier definitions in `apps/api/config/plans.php`:

| Plan | Stored branches | Stored products | Staff seats | CSV import/export | Inventory changes | AI reference uploads |
| --- | ---: | ---: | ---: | --- | --- | --- |
| Development access (local/testing only) | 100 | 10,000 | 100 | Yes | Yes | Yes |
| Starter | 1 | 250 | 3 | No | No | No |
| Growth | 5 | 2,500 | 15 | Yes | Yes | Yes |
| Scale | 25 | 25,000 | 100 | Yes | Yes | Yes |

These are editable implementation defaults, with no prices or billing promises. Review the tier design before commercial launch. Changing a definition changes every assignment using that plan on the next request/config reload; per-business assignment events do not audit edits to the configuration file. Back up/review configuration changes separately. Keep every defined limit a nonnegative integer and every feature flag a real boolean; malformed or unknown definitions fail closed. Existing technical limits (50 variants/product, 12 gallery and 6 reference images/product, CSV limits) still apply independently.

## 5. Test plan assignment on a separate workspace

Plan changes require trusted Artisan access. There is no HTTP endpoint that an Owner/Admin can call to select a paid tier or claim payment. The local developer acts as platform operator. Hosting without CLI will need the later authenticated platform-administration UI for this operation.

1. Create a separate **Plan Test** workspace through My workspace → New workspace. Keep DarlzzMart on Development access while testing limitations.
2. Find Plan Test's business UUID in phpMyAdmin → businesses → id, matching its name. Do not use a branch UUID.
3. Replace `YOUR_TEST_BUSINESS_UUID` below with that exact ID. Read current version first:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan mirror:plans:show YOUR_TEST_BUSINESS_UUID
```

4. If version is 1, assign Starter for 30 days:

```bat
php artisan mirror:plans:assign YOUR_TEST_BUSINESS_UUID starter --status=active --days=30 --expected-version=1 --reason="Starter entitlement test" --operator="Mohamed Ijas"
```

5. Refresh Plans & usage. It should show Starter / Active / version 2. Create one branch; a second branch must fail with the plan-limit message. Inventory counts remain readable, but its change actions are unavailable. CSV transfer and new AI reference uploads are blocked. Gallery uploads remain available while the period is active.
6. Upgrade the test workspace using its current version:

```bat
php artisan mirror:plans:assign YOUR_TEST_BUSINESS_UUID growth --status=active --days=30 --expected-version=2 --reason="Growth entitlement test" --operator="Mohamed Ijas"
```

7. Refresh usage; version is now 3. Branch capacity is 5; inventory changes, CSV transfers and AI reference uploads become eligible. Their normal role/branch/image/credit-independent validations still apply.
8. Test a pause:

```bat
php artisan mirror:plans:assign YOUR_TEST_BUSINESS_UUID growth --status=paused --days=30 --expected-version=3 --reason="Pause entitlement test" --operator="Mohamed Ijas"
```

The plan is immediately read-only for new-resource creation and gated feature operations. Existing records/history and direct recovery edits remain. To restore Growth, read the latest version and assign active again with that version.

Each command requires an operator label, reason and current expected version. A stale version fails without overwriting. Status values: active, trialing, paused, cancelled. Days must be 1–3660 for non-development plans and all trials. Days defines a new period starting **now**, not additional days appended to the old expiry. Cancellation/pause take effect immediately; this module has no scheduled end-of-billing cancellation. Dates are stored in UTC and shown in the browser's local time.

For local/testing only, restore perpetual Development access using the CURRENT version:

```bat
php artisan mirror:plans:assign YOUR_TEST_BUSINESS_UUID development --status=active --days=0 --expected-version=4 --reason="Return to local development" --operator="Mohamed Ijas"
```

Use the actual current version; 4 is only the result of the three example changes above. The command prints the new assignment and creates an audit entry atomically. Assignment does not record a payment, send an email, charge money, renew itself or issue credits.

## 6. Default trial configuration

No .env edit is needed for your existing local workflow. Before a production/staging deployment, choose a real default such as Starter:

```dotenv
MIRROR_DEFAULT_PLAN=starter
```

New workspaces then receive a Starter trial, using `trial_days=14` in config/plans.php. The trial is checked against the current server time on every relevant request; no cron is needed for expiry. Existing assignments are not changed by MIRROR_DEFAULT_PLAN. Existing Development assignments outside local/testing remain Setup required until the operator assigns a valid finite plan. A missing/unknown assignment, unknown status, invalid config, future start or non-development plan without expiry cannot grant write access.

After configuration edits, run `php artisan config:clear` (and use your normal configuration-cache deployment process if applicable), then restart the development server. No automatic renewal/payment integration exists yet. Keep server time accurate. Limits and status checks use current configuration, not browser claims.

## 7. Usage and limit rules

- Branches count **all stored branch records**, including Inactive. Products count **all stored products**, including Draft/Archived. Deactivation/archiving does not free those two quotas; no automatic hard-delete is added.
- Staff seats count distinct normalized emails across active memberships (including Owner/Admin) and valid, unaccepted/unrevoked/unexpired invitations from an active authorized Owner. Acceptance does not count a reserved email twice. Granting access to an already-reserved email also uses the existing reservation.
- Expired/revoked invitations stop reserving seats. Resending an expired invite must fit capacity again. Revoking membership may leave its email reserved if a separate live invitation still exists; revoke that invite too if you intend to release the reservation.
- Seat checks apply to direct member grants, membership reactivation, invitations, resends and invitation acceptance/registration. An expired/ineligible plan blocks acceptance; a failed staff registration rolls back the new account. Existing role-only edits/revocation remain possible.
- Product creation checks capacity inside the business lock. CSV preview checks all newly created products as one batch; Apply rechecks capacity and plan eligibility. A downgrade after Preview cannot bypass the new limits. Existing successfully applied CSV receipts remain replay-readable without new writes.
- Branch/product/seat limit failure is 403 and saves no partial new records. Quota checks and operator changes share the business lock with resource writes.

Downgrades never delete/hide existing branch/catalogue/stock records merely because of the plan. Usage may display Over limit. Additional creates/grants are blocked until capacity fits a suitable plan; existing single-record edits, deactivation, revocation and image removal remain. Reads still enforce the original role, branch and catalogue-visibility rules.

## 8. Feature gates and expiry

| Operation | Check |
| --- | --- |
| New branches/products/categories/variants/gallery uploads | Active/trialing eligible period; branch/product quotas where relevant |
| Direct member grant/reactivation, invitation create/resend/accept/register | Eligible period + seat capacity/reservation |
| CSV preview/apply/template | bulk_import feature + eligible period; new-product capacity for preview/apply |
| CSV export | bulk_export feature + eligible period |
| Inventory initial/set/add/remove/threshold changes | inventory_changes feature + eligible period + role/branch checks |
| New AI reference uploads | ai_reference_uploads feature + eligible period + existing image rules |
| Existing catalogue/gallery/reference reads, existing stock/history reads | Original role/visibility checks; retained for access/recovery |
| Existing record edits, image removal/order/review, member revocation | Original authorization/version rules; no new-resource entitlement grant |

Manual AI reference review does not call a provider and remains an existing-record operation. No plan enables try-on generation by itself; generation/credits/provider gates are separate later modules. No storage-byte quota is added here; existing per-file/per-product image bounds remain.

Gates are enforced server-side, including copied/direct API requests. UI capability labels are advisory. If the plan expires while a dialog is open, a new write can fail even if the old UI looked enabled; refresh Plans & usage and reload the relevant form.

## 9. Manual acceptance

- Open Development plan on your existing business; verify counts match all stored branches/products and active/reserved seats.
- Use the separate Plan Test workspace for Starter/Growth/pause commands; verify version and audit history.
- Fill the three Starter seats with owner + two invitations/members. A fourth distinct email must fail. Revoke/expire an invite and retry; accepting a reserved email must not double-count it.
- Two operator terminals: use the same expected version; the second assignment must fail.
- Preview a Growth CSV, pause/downgrade the plan, then Apply. Expect denial and no partial writes. Review current versions before retrying.
- Paused/expired plan: new variants/images/categories should fail; existing record reads, profile editing and access revocation should still work.
- Staff Incognito: no Plans & usage button, and copied plan/history routes deny access.
- Refresh usage after changes. Check Tamil/Sinhala, keyboard/Escape, long business names and mobile layout.

Validated with PHP 8.3/SQLite, 254 backend tests, 47 Node tests, actual plan/usage/inventory/catalogue component SSR in all three languages, Vite dev transformation and production build. Real HTTP/cookie/CSRF checks covered default assignment, operator CLI versioning, no public upgrade, branch/reserved-seat limits, staff denial, CSV/inventory gates, Tamil denial, Growth activation and paused-plan retained reads. Synthetic test data and log mail only.

Windows/MySQL concurrency, interactive browser/mobile visuals and production deployment remain manual. No payments/provider requests/customer data were used. Next: **Module 17 — Credit Wallet & Ledger**.
