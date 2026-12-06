# Module 15 — Branch Inventory

Requires Modules 01–14, including Product Images' composite variant index. Includes the React initialization fix, so BusinessWorkspace initializes React before lazy catalogue/inventory declarations. Adds per-branch variant counts, reasoned adjustments, low-stock views, availability, immutable API history and three-language UI. No Composer/npm dependency is added.

## 1. Copy the patch

Stop Laravel and Vite with Ctrl+C. Back up custom source changes and your development database. Extract this ZIP to a temporary folder, then merge `apps` and `docs` into:

`C:\Users\ijasi\Desktop\ai-mirror`

Allow replacing matching source files. Keep .env, databases, private images, vendor and node_modules. No setup/apply script is needed. Do not run migrate:fresh, migration rollback, setup:api or composer create-project.

New backend files: BranchInventory/InventoryEvent models, Inventory support/controller, migration and BranchInventoryTest. Replacements: WorkspaceAccess grants, WorkspacePermissionsTest's expected grants, routes/mirror.php, MirrorServiceProvider and Tamil/Sinhala catalogs/validation labels. New frontend: inventory component/styles/helpers/tests; replacements: BusinessWorkspace, main milestone, roadmap, translation catalog, component-check fixture and Vite development check.

## 2. Backend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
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

Expected new suite: **28 tests / 241 assertions**. Full regression: **225 tests / 1347 assertions**. Tests use isolated in-memory SQLite. Migration creates `branch_inventory` and `inventory_events` in your configured development database, with scoped foreign keys and a unique branch/variant count. It does not initialize any quantities or alter existing products, images, prices, branches or memberships. Module 13 tests still need GD/EXIF enabled.

## 3. Frontend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/inventory/inventory.test.mjs src/features/catalogue/bulk-catalogue.test.mjs src/features/catalogue/product-images.test.mjs src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
node scripts/check-workspace-dev.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev -- --force
```

Expected **42 frontend tests**, Vite development import-order check, three-language component rendering and production build pass. The dev check temporarily uses port 5198 and stops its own Vite process. Existing Vite >500 kB application/translation chunk advisory is separate from runtime errors; inventory and catalogue components load as separate chunks.

Open http://127.0.0.1:5173 and Ctrl+F5 to refresh the new permission grants/buttons. Keep the Laravel server running too.

## 4. Record your first branch counts

1. DarlzzMart → **Branch inventory** → select **Darlzzmart - Batticaloa** (or your actual branch name).
2. Search for `DM-EVERYDAY-BLK-M` from the CSV sample, or any existing product/SKU. The list shows product, SKU/barcode, size/colour, on-hand count, low-stock threshold and status.
3. A variant starts **Untracked**, with dashes for quantity/threshold. It is not treated as zero and is not available until counted.
4. Click **Set initial stock**. Enter Counted quantity `12`, Low-stock threshold `3`, Reason `Opening physical count`.
5. Review `Untracked → 12`, verify branch/SKU, then **Save stock change**. The item becomes In stock.
6. Repeat for your other variants. Sample values:

| SKU | Batticaloa count | Low-stock threshold |
| --- | ---: | ---: |
| DM-EVERYDAY-BLK-M | 12 | 3 |
| DM-EVERYDAY-BLK-L | 8 | 3 |
| DM-FLORAL-BLU-M | 4 | 2 |
| DM-FLORAL-BLU-L | 2 | 2 |

7. Switch to Kandy Store. Counts there remain Untracked until you explicitly enter that branch's actual stock. Setting Batticaloa counts never copies stock to another branch.
8. Refresh and reopen inventory to check persistence. Confirm SKU and branch names before each save.

No sample counts are seeded automatically. Only use the table if it matches your intended test data.

## 5. Daily adjustments

Click **Adjust stock**:

- **Set counted quantity** sets the absolute result of a physical count and can update the threshold at the same time. This is not an amount to add.
- **Add stock** increases the recorded count by the entered units, such as a new delivery.
- **Remove stock** decreases the count, such as damage or a manual correction. It is not connected to sales/POS.
- **Change low-stock threshold** changes only the alert threshold.

Every request requires a reason (3–500 characters). Quantities/thresholds use whole units from **0 to 1,000,000**. Add/remove amounts must be at least 1; results cannot be negative or exceed 1,000,000. A stock item's version increments only when its quantity or threshold changes. A deliberate no-change count still records a zero-delta receipt/reason without incrementing the version, so a verified count is auditable.

Review the before/after count before saving. **Stock history** shows branch-scoped, paginated entries with account name, time, reason, operation, before/after quantity and threshold. Product name/SKU are preserved as event snapshots, even if the catalogue is renamed later. Displayed account name is current; a deleted account displays Deleted account. History has no edit/delete API. Correct mistakes with a new reasoned adjustment; don't overwrite history.

A stale stock version returns 409 instead of overwriting another person's work. Click **Reload item and reset form**, review the latest count and enter the intended change again. That action discards the local adjustment form. Reload list also closes an open form.

If an Apply/Save connection response is lost, retry **the same unchanged form**. Its request ID is retained, and the server returns the saved receipt without adjusting twice. The list reloads current counts rather than trusting an old receipt. Changing form values creates a new request ID. After a full page refresh, check stock/history before manually repeating an adjustment.

## 6. Access rules

| Role | Read stock | Change quantities/thresholds | Read history |
| --- | --- | --- | --- |
| Owner / Admin | All this business's branches/catalogue, including inactive records | All Active branches; can correct retained stock for inactive catalogue records | All this business's branches |
| Branch Manager | Assigned Active branches; Active products/categories/variants | Assigned Active branches and visible Active catalogue | Assigned Active branches; currently visible catalogue only |
| Sales Staff | Assigned Active branches; Active products/categories/variants | No | No |

Membership, role, branch assignment and catalogue visibility are checked server-side on every request and again under the business lock before writes. Role changes/revocation clear branch assignments through existing modules. New inventory permissions appear in Roles & access. Unknown roles fail closed.

An inactive branch retains counts/history for management, but changes are blocked until reactivated. Manager/Staff cannot read inactive branches. Inactive/draft/archived catalogue records remain visible to Owner/Admin for count corrections, but are not available. Restricted staff cannot recover hidden product details through inventory history.

## 7. Status and low-stock alerts

| Status | Rule |
| --- | --- |
| Unavailable | Branch, product, category or variant is not Active |
| Untracked | Eligible variant has no recorded branch count |
| Out of stock | Recorded quantity is 0 |
| Low stock | Positive quantity is at or below its threshold |
| In stock | Quantity is above its threshold |

**Low stock alerts** is an on-screen filter that includes Low stock and Out of stock. It excludes Untracked and Unavailable records. Set a threshold deliberately; default 0 alerts only at zero. No email, push notification, cron or background worker is installed.

`available=true` means all four entities are Active and recorded quantity is positive. Low stock can still be available. This is the recorded state at read time, not a reservation or a guarantee of physical stock. Try-on/photo download does not consume stock. Automated sale deduction, transfers, reservations, purchase orders, valuation and POS integrations are outside this module. Module 14 CSV transfers remain catalogue-only. Stock changes do not bump catalogue product versions or invalidate catalogue import previews; stock has its own versions.

## 8. Manual acceptance on Windows

- Record Batticaloa initial counts; refresh; verify Kandy remains Untracked.
- Add stock, remove stock, change threshold and set an absolute count. Check history and reasons.
- Use Low stock alerts; verify zero counts appear and Untracked/inactive records do not.
- Try removing more than on hand: expect validation and no partial change/history event.
- Two tabs: edit the same stock item, save one, then save the other. Expect 409. Reload/reset and review before retrying.
- Retry an unchanged form after a connection issue; verify no duplicate quantity change. Check history after full browser refresh.
- Manager/Staff Incognito: assigned branch only; manager can adjust, sales cannot; sales cannot retrieve copied history routes. Revoke an assignment and verify requests fail.
- Inactivate a branch/product/category/variant; verify availability and restricted access, then reactivate as appropriate.
- Check keyboard/Escape, mobile table swiping, long names, Tamil/Sinhala text and form review messages.

Validated locally: PHP 8.3 + SQLite, full backend regression, Node helpers, actual three-language component SSR, Vite dev transformation and production build. Real HTTP checks covered session/CSRF, initial counts, manager writes, retry receipts, staff restrictions, branch isolation, negative-count rejection, Tamil stale conflicts, low-stock filtering, revocation and independent catalogue versions. Tests use synthetic records and log mail only.

Interactive Windows browser/visual behavior, Windows/MySQL concurrency and production deployment remain manual. No customer files or remote provider requests were used.

Next: **Module 16 — Plans & entitlements**.
