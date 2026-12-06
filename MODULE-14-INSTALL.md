# Module 14 — Bulk Import & Export

Requires your working Modules 01–13. Adds UTF-8 CSV category/product/variant templates, protected exports, import preview with row errors, explicit atomic apply, private import history, and English/Tamil/Sinhala controls. Owner/Admin only. No Composer/npm package is added. Native .xlsx workbooks are not supported; use Excel's **CSV UTF-8 (Comma delimited)** format.

## 1. Copy the patch

Stop Laravel and Vite with Ctrl+C. Back up custom source changes and your development database. Extract this ZIP to a temporary folder, then merge `apps` and `docs` into:

`C:\Users\ijasi\Desktop\ai-mirror`

Allow replacing matching source files. Keep `.env`, databases, vendor, node_modules, images and existing migrations. No setup/apply script or npm install is needed. Do not run migrate:fresh, migration rollback, setup:api or composer create-project.

New backend files: CatalogueImport model, CatalogueCsv parser/encoder, CatalogueTransfer planner, transfer controller, purge command, migration and tests. Replacements: routes/mirror.php, MirrorServiceProvider, Tamil/Sinhala catalogs and validation labels. New frontend files: BulkCatalogue UI/styles/helpers/tests. Replacements: CataloguePanel, shared API timeout handling, translation catalog/component-check fixture, main milestone and roadmap. Previous module source remains required.

## 2. Backend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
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

New suite: **33 tests / 253 assertions**. Full regression: **197 tests / 1106 assertions**. Tests use isolated in-memory SQLite. The migration creates `catalogue_imports` on your configured development database; it does not import, seed, rename or delete any catalogue records. Keep Module 13's GD/EXIF prerequisites enabled for its existing tests.

## 3. Frontend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/catalogue/bulk-catalogue.test.mjs src/features/catalogue/product-images.test.mjs src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev
```

Expected **35 frontend tests passed**, actual bulk/image/gallery/catalogue/picker/workspace/profile/error component rendering in all three languages, and a successful production build. The current combined translation/application chunk triggers Vite's advisory warning above 500 kB; this does not fail the build. Open http://127.0.0.1:5173 and Ctrl+F5.

## 4. First import

1. Sign in as the DarlzzMart Owner or Admin. Open **Product catalogue**. Close an open product/category editor, then choose **Import & export**.
2. Select **Categories** → **Download template**. The template contains a sample DEMO-TOPS row. Replace its name/code/description with your own values or intentionally retain the demo for a test. Keep headers and csv_encoding. Leave category_id/category_version blank for new categories.
3. Save as CSV UTF-8. Select the CSV → **Preview CSV**. Check the proposed create/update/no-change counts and sample rows. No catalogue changes are saved yet.
4. Click **Apply import** only after reviewing. All rows save together. Invalid rows prevent the entire batch from being applied. Check the category in the catalogue.
5. Select **Products & variants** → **Download template**. Replace demo fields. Its two rows demonstrate one product with M/L variants. Set category_code to the category you just imported. Use one product_key for all rows belonging to that new product; use different keys for different new products. Product details must match across the group's rows.
6. Set unique SKU/barcode values, size, colour and decimal prices. Leave product_id/product_version/variant_id blank for new records. Use your workspace currency (DarlzzMart: LKR). Use machine values such as top, unisex, draft and active exactly as in the template.
7. Preview and review, then Apply. Check the product, variants and prices. Refresh to verify persistence.

Templates are downloadable examples, not automatic setup. Saving an unedited template and applying it creates those demo records. Prefer testing with a separate test business if you do not want demo products in DarlzzMart.

## 5. Update existing products safely

Use **Export all** for all records of the selected type, or **Export current filters** to use the parent catalogue's current search/status/category filters. IDs and versions are included. The export covers all matching pages; it includes inactive variants of matching products.

- Keep the IDs/versions when updating. Change the desired fields and preview the CSV. Existing products have blank product_key. Existing variant_id updates that variant; blank variant_id adds a new variant.
- Keep repeated product details/version identical across that product's rows. All its changed variants and metadata increment the product version once per batch.
- Omitted records/variants remain. Nothing is hard-deleted. Set statuses deliberately to archive/deactivate records.
- A metadata-only row for an existing product may leave all variant fields blank. New products require at least one valid variant.
- No upsert by product name or SKU. If you remove an existing variant ID and reuse its SKU, preview rejects it instead of silently overwriting.
- Duplicate codes/SKUs/barcodes remain reserved even while inactive. Identifier swaps or reuse of another row's currently occupied identifier require separate, reviewed operations.
- Currency is a check, not a conversion. Prices must be plain decimals without separators/symbols/exponents, from 0 through 999999999.99.
- Active products need an Active category and at least one Active variant. Maximum 50 variants per product, including inactive variants. Deactivating a category hides its products from staff, as in Module 12.

Any catalogue/category/product/variant/media-version or currency change in the business after preview causes **409** on apply. Preview again against current data; if exported versions are now stale, export current records and reconcile your changes first. This intentionally rejects even changes to an unrelated product. Permissions and membership are checked again when applying.

## 6. Limits, Excel and recovery

- Import: up to **500 data records**, **1 MiB**, valid UTF-8 with optional BOM, comma separator and proper CSV quotes. Error row numbers count logical CSV records, header = row 1, including when a quoted description spans multiple physical lines.
- Export: up to **5000 data records**. Narrow search/status/category filters if larger. Split exports into imports of at most 500 records, keeping each product's rows together. Preview/apply batches sequentially; don't prepare all previews in advance.
- Keep all canonical English column headers; unknown, duplicate or missing columns fail. Header order may change. UI language does not translate machine values or business content.
- Exports/templates use `mirror-safe-v1`. Identifier cells (IDs, codes, SKUs, barcodes) and formula-like text are prefixed with an apostrophe; existing literal apostrophes are escaped for roundtrip. These cells may visibly retain the apostrophe in Excel. Keep csv_encoding and the prefixes; the importer removes the module's protection once. Format identifiers as Text to preserve leading zeros. For externally prepared unprotected CSV use csv_encoding=plain on each row. Do not mix encoding conventions on a row.
- Excel can change dates/large numbers/leading zeros if columns are interpreted automatically. Check the saved CSV with a text editor before uploading. Renaming an .xlsx extension to .csv does not convert a workbook.
- Previews last **15 minutes**, belong to the account and business that created them, and store only a validated canonical plan. The latest five unexpired previews per account/business remain usable. **Your recent imports** shows the latest ten metadata entries and can reopen a preview.
- Apply is transactional and replay-safe. If the connection fails during Apply, use the same preview's Apply button or reopen it from recent imports. A repeated successful apply returns its previous result without inserting again. The UI allows 90 seconds for bulk requests. Do not create a new import just because you lost the response.
- Preview file selection remains on errors. Fix the source CSV, reselect it and Preview again. Invalid previews store no plan; up to 200 row errors display, with the total count. Only the first 30 preview samples display; counts cover the complete file.

Original uploaded CSVs/filenames are not retained. Applied plans are immediately cleared, with account/business/count/time metadata retained as an audit record. Expired payloads can be cleared with:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan mirror:purge-catalogue-imports
```

This only clears expired preview payloads. It does not delete catalogue records or applied-import audit metadata. No scheduler is installed automatically.

## 7. Manual acceptance

- Create a category, import one product with two variants, refresh and check both prices/SKUs.
- Export, update one price, Preview → Apply; check only one parent version increment. Reimport the unchanged export and verify no version bump.
- Preview duplicate SKU, unknown category, wrong currency and malformed price rows; verify errors and no partial saves.
- Two owner tabs: Preview in one, edit a product/category/image in the other, then Apply the old preview. Expect conflict and no overwrite.
- Retry a successful Apply from history and confirm no duplicates. Wait 15 minutes and verify old previews cannot apply.
- Staff/Branch Manager Incognito: no Import & export button; copied transfer/import API routes must deny access. Another Owner/Admin account cannot read/apply your private preview.
- Check desktop/mobile modal sizing, keyboard focus/Escape, downloads, file selection, long names, and Tamil/Sinhala labels.

Validation here: PHP 8.3 + SQLite backend tests, Node helper tests, three-language component SSR, production build, and real HTTP cookie/session/CSRF multipart preview/apply/export checks with synthetic catalogue data. The HTTP checks covered grouping, leading zeros, replay, staff/foreign-workspace denial, stale conflicts and Tamil errors. A 500-row/500-variant transaction is covered by the backend suite. Browser interaction/visual checks, Excel roundtrip on your PC, Windows/MySQL concurrency and production deployment remain manual. No real customer data or AI provider calls were used.

Next module: **15 — Branch stock & availability**. Images, branch inventory and try-on generation are excluded from this CSV format.
