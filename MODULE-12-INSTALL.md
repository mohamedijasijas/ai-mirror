# Module 12 — Categories & Product Catalogue

Requires the working Module 11 source. Source patch for business-scoped categories, products, variants, SKUs/barcodes and prices. Product images/AI references come in Module 13; branch inventory comes in Module 15. This catalogue does not claim stock availability or perform AI generation.

## 1. Copy
Stop Laravel and Vite with Ctrl+C. Back up any custom source changes. Extract the ZIP into a temporary folder, then merge `apps` and `docs` into:

`C:\Users\ijasi\Desktop\ai-mirror`

Replace matching files. Keep .env, vendor, node_modules and existing database records. No npm package or setup script is needed. Do not rerun setup:api, composer create-project, the auth apply script or migrate:fresh.

Backend replacements: routes/mirror.php, MirrorServiceProvider, WorkspaceAccess, WorkspacePermissionsTest and Tamil/Sinhala language catalogs/validation labels. Frontend replacements: BusinessWorkspace.jsx, main.jsx, roadmap.json, catalog.json and the component-check fixture. New catalogue source files, models, migration, controller/support and tests are additive. Existing roles test now expects catalogue.view for lower roles while retaining its privacy checks.

## 2. Backend
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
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

The new migration creates catalogue_categories, catalogue_products and catalogue_variants with tenant-aware composite foreign keys and business-scoped unique indexes. No categories/products are automatically seeded. Existing users, shops, branches and invitations remain.

New suite: **26 tests / 134 assertions**. All suites above together: **137 tests / 672 assertions**. Tests use isolated SQLite, not your development MySQL records. `php artisan migrate` applies the schema to the configured development database.

## 3. Frontend
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/catalogue/catalogue.test.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev
```
Expected: 5 new helper tests pass; actual catalogue/picker/workspace/profile/error components render in en/ta/si; production build passes. Full frontend regression:

```bat
node --test src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
```
Expected **26 tests pass**. Open http://127.0.0.1:5173 and Ctrl+F5.

## 4. Create your first catalogue
1. On the **DarlzzMart** business card, open **Product catalogue**.
2. Choose Categories → New category. Example name `Dresses`, code `DRESS`, status Active. Save.
3. Return to Products → New product. Enter a name, optional brand/description, category, garment type and audience.
4. Enter the first variant: SKU, optional barcode, size/colour and price. Set product Draft while preparing details, or Active to publish to staff.
5. Save product. The product editor now shows its variants.
6. Add another size/colour using Add variant. Each has its own unique SKU, optional barcode and price. Save product details before editing variants; buttons are disabled while product details are unsaved.
7. Change product status to Active and save when ready. It needs an active category and at least one active variant.

Sample data (demonstration prices only):

| Category | Product | Type / audience | SKU | Size / colour | Barcode | Price LKR |
|---|---|---|---|---|---|---:|
| Dresses / DRESS | Everyday Cotton Dress | dress / women | DRESS-PINK-M | M / Pink | 00100001 | 2500.50 |
| Dresses / DRESS | Same product, second variant | same product | DRESS-PINK-L | L / Pink | 00100002 | 2700.00 |
| Tops / TOPS | Classic Linen Shirt | top / unisex | LINEN-WHITE-M | M / White | 00100003 | 3200.00 |

The second dress row is an additional variant of the first product, not another product record. Barcode values are internal examples; the module stores/searches them and does not generate barcode images, validate EAN checksums or connect scanners.

## 5. Roles and visibility
- Owner/Admin can create/edit categories, products and variants, archive products and deactivate categories/variants.
- Branch Manager/Sales Staff have read-only business catalogue access: only Active products in Active categories, and their Active variants. Draft/archived products and inactive variants are hidden even from direct URLs/search.
- This is a business-wide catalogue. Staff branch assignments still control branch screens; per-branch stock availability is a later module.
- Every API request checks current business membership and role. Revoked access immediately denies catalogue requests.
- No hard-delete UI is provided. Archive products or deactivate categories/variants to preserve identifiers and future references.

## 6. Editing rules
Codes are uppercased. Category codes allow letters/numbers/hyphens/underscores (32 characters); SKUs and barcode values allow letters/numbers/dots/hyphens/underscores (64). Values must begin with a letter or number. Leading barcode zeros are preserved. Blank barcode means no barcode. SKU/barcode uniqueness is per business and includes inactive variants. Different businesses can reuse the same values.

Price accepts plain digits and an optional decimal point with up to two decimal places, from zero through 999999999.99. No thousands separators, negative values or scientific notation. API prices are returned as decimal strings. Currency uses the business setting; changing currency does not convert prices. Taxes, discounts, invoices and payments are not calculated here.

A product supports 50 variants, including inactive ones. Product detail edits and variant edits share the parent product version. Stale saves return 409. Use Reload saved for a product or Reload catalogue to close a stale editor and fetch the latest list. Reload discards that editor's unsaved values. Unchanged forms do not increment versions.

Deactivating a category hides its products from staff without modifying/deleting those products. Re-activating it makes its Active products visible again. An Active product cannot lose its last Active variant; change the product to Draft/Archived first. Draft products can be prepared under inactive categories, but cannot be published until the category is Active.

Category picker is searchable and paginated (30/page), retaining the selected category across search/pages. Product lists have 12/page and can search name, brand, SKU or barcode. Staff search cannot reveal inactive variant codes. Prices on cards show the range of Active variants only. Category names, product names, brands, size/colour values, descriptions and codes remain exactly as business content; interface controls have en/ta/si translations.

The earlier untranslated owner badge is corrected in this patch.

## 7. Manual acceptance checks
- Owner: create category/product, add two variants, refresh, search by SKU/barcode, filter category/status, edit price and archive/unarchive.
- Two owner tabs: edit the same product, save in one, then save in the other; expect a stale conflict. Reload before editing again.
- Staff Incognito: Active products only; no manage/create actions. Owner deactivates the category; refresh staff catalogue and verify products disappear.
- Change Tamil/Sinhala inside the catalogue dialog. Product/SKU values stay unchanged; selection/form values persist. Confirm the owner badge on the second business is translated.
- Test desktop/mobile layout, keyboard navigation, long product names and category search/pagination.
- DarlzzMart - Branch 2 remains a separate business with its own catalogue. Do not confuse it with DarlzzMart → Branches.

## Validation limits
Locally validated using PHP 8.3/SQLite: 137 backend tests, 26 frontend tests, three-language component rendering and Vite build. A real cookie/CSRF HTTP check covered Tamil duplicate-SKU errors, category/product creation, variants, decimal/barcode preservation, stale conflicts, staff restrictions, search/ranges and inactive-category hiding. Mail for test account setup used log transport. Windows/MySQL concurrency, browser visual/interaction checks and production deployment remain to be verified in your environment.
