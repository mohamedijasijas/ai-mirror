# Module 13 — Product Images & AI References

Requires your working Module 12 source. Adds private product galleries, catalogue covers, variant-linked photos, image ordering/viewer, and a separate Owner/Admin AI reference review workflow. It does not call an AI provider or generate try-on results.

## 1. PHP prerequisites (Windows / XAMPP)
Before running the new image tests, check the PHP used by your terminal:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php --ini
php -r "echo 'GD: '.(extension_loaded('gd')?'yes':'no').PHP_EOL; echo 'EXIF: '.(extension_loaded('exif')?'yes':'no').PHP_EOL;"
```

Both must print yes. If either is no, open the **Loaded Configuration File** reported by `php --ini` (usually C:\xampp\php\php.ini). Uncomment the existing extension lines by removing their leading semicolon:

```ini
extension=gd
extension=exif
```

Keep mbstring enabled. Do not duplicate an already enabled extension. In the same file, allow these limits (keep existing higher values):

```ini
upload_max_filesize=8M
post_max_size=12M
memory_limit=256M
```

Stop/restart `php artisan serve` after editing php.ini. Restart Apache too if you use Apache to serve PHP. Check the extension command again. PHP GD must support JPEG/PNG/WebP; standard XAMPP builds normally provide these codecs. No Composer image package is added.

## 2. Copy the patch
Stop Laravel and Vite with Ctrl+C. Back up custom source changes. Extract this ZIP to a temporary folder, then merge its `apps` and `docs` folders into:

`C:\Users\ijasi\Desktop\ai-mirror`

Allow replacing matching source files. Keep .env, databases, vendor and node_modules. No npm install or setup/apply script is required. Do not run setup:api, composer create-project, migrate:fresh or migration rollback.

Backend replacements: Catalogue support/controller, MirrorServiceProvider, routes/mirror.php, Tamil/Sinhala catalogs and validation labels. New image model, normalization/access support, controller, migration, cleanup command and tests are additive. Frontend replacements: CataloguePanel, BusinessWorkspace, main.jsx, roadmap.json, catalog.json and component-check fixture. New image UI/styles/helpers/tests are additive. The catalogue loads as a separate chunk, and its dialog is centered explicitly.

## 3. Backend commands
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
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

New suite: **27 tests / 181 assertions**. All suites together: **164 tests / 853 assertions**. Tests use the isolated SQLite test database and fake image storage. The migration command applies to your configured development database. It creates catalogue_images and a composite variant index; no product, variant or category is seeded or deleted.

## 4. Frontend commands
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/catalogue/product-images.test.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev
```

Expected: 5 new image helper tests pass; actual image/gallery/catalogue/picker/workspace/profile/error components render in en/ta/si; Vite build passes. Full frontend regression:

```bat
node --test src/features/catalogue/product-images.test.mjs src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
```

Expected **31 passed**. Open http://127.0.0.1:5173 and Ctrl+F5.

## 5. Upload your first product photos
1. DarlzzMart → Product catalogue → Manage product on Classic Cotton T-Shirt.
2. Save or reload any unsaved product details. Finish/cancel an open variant editor before managing images.
3. Scroll past Variants to **Images & AI references → Gallery**.
4. Choose a garment photo. A local preview appears; nothing is saved until Upload image.
5. Leave Variant as All product variants for a shared product photo, or select an Active variant SKU for a size/colour-specific photo.
6. Set Front/Back/Side/Detail/Other, optionally add an image description, then upload.
7. The first gallery image becomes the cover. Upload a second photo, use Make cover, and check the catalogue card.
8. Use arrow buttons to change gallery order; click a photo for the large viewer. Left/right arrow keys and Previous/Next navigate the viewer; Escape closes it.
9. Reload/refresh and confirm images remain. Test Tamil/Sinhala labels inside the catalogue.

Use clear garment-only photographs you have permission to use. Gallery is limited to **12 images per product**. Inputs accept JPG/PNG/WebP up to **5 MB**, each side **256–4096 pixels**, at most **8 megapixels**. The normalized result must be at most 8 MB. SVG, GIF, corrupt files and unsupported extensions are rejected. WebP/PNG are stored as re-encoded PNG; JPEG stays JPEG. Phone EXIF orientation is applied, metadata/comments/trailing bytes are stripped, and transparency is preserved for PNG/WebP. Original upload files and filenames are not retained on the server. A private thumbnail with a maximum 480px edge is generated for cards/gallery; the viewer uses the larger normalized image. Both versions have the same access checks.

## 6. AI reference review
1. Open the same product → AI references → Add AI reference.
2. Upload a clean garment photo with its view and optional variant association. References start **Pending review**; uploading cannot pre-approve one.
3. Click Edit & review. Inspect the photo, garment coverage, lighting/background and view/variant selection.
4. Set Reviewed or Rejected, add optional review notes, then save. Reviewed references require at least **512 pixels on both sides**.
5. Reviewer account ID/time are recorded for reviewed/rejected decisions and remain private to management. The UI shows the review time.
6. Changing the variant or view of a previously reviewed reference returns it to Pending and clears review attribution. Review it again after checking the change.

Limit: **6 reference images per product**. Reviewed count includes only product-wide references or references linked to currently Active variants. Manual review is an editorial decision, not AI quality evaluation, provider compatibility, generation activation or entitlement approval. Actual provider processing is a later module.

AI references and review notes/attribution are visible only to Owner/Admin. Staff cannot retrieve their bytes even with a copied reference URL. AI references cannot be catalogue covers. Purpose is fixed after upload; re-upload to the other purpose if needed.

## 7. Access, versions and removal
Photos use the private local disk, typically `apps/api/storage/app/private/catalogue-images/...`, and authenticated `/api/v1/.../images/{id}/file` routes. **Do not run storage:link for these photos or copy this directory into public storage.** Vite forwards these /api image requests just like existing authenticated API calls.

Owner/Admin can manage/read this business's photos. Staff can read gallery photos only when the product and category are Active and any linked variant is Active. Draft/archived products, inactive category/variant photos, deleted photos, other businesses and revoked memberships are denied. Variant-specific photos do not represent branch stock availability.

Image changes share the product version with product/variant edits. A stale save returns 409; reload the product before retrying. The selected upload file remains in the image form when the same product is reloaded; closing the editor/dialog clears local selection. Use product Reload saved to discard unsaved product fields. Reordering changes gallery order; the explicitly chosen cover remains the cover. Staff get the first eligible gallery image as a fallback if the chosen cover's variant becomes inactive.

Remove image has a second inline confirmation. Removing it immediately denies file access and updates/replaces its cover. Its normalized image and thumbnail bytes are deleted after the database transaction; a soft-deleted metadata record remains for cleanup. Deletion cannot be undone through the UI; upload the source photo again if needed. Other products, variants and their prices remain.

If file deletion fails because of storage permissions, fix the directory permission issue and retry cleanup:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan mirror:purge-product-images
```

Optional maintenance `php artisan mirror:purge-product-images --orphans` also permanently removes unreferenced normalized files under the module's generated path pattern that are older than 24 hours. Current DB-referenced files and recent in-flight uploads are preserved. Run this only when you intend to perform that cleanup. No scheduler/cron is installed automatically.

## 8. Manual acceptance checks
- Upload front/back photos and a variant-specific photo; change cover/order, refresh, use the viewer and remove a photo.
- Inspect an AI reference as owner, mark Reviewed, change its view and confirm it returns to Pending.
- Staff Incognito: gallery visible, no upload/edit/remove/review actions. A copied AI reference URL must fail.
- Inactivate a linked variant, product or category; refresh staff gallery and verify its photos/cover eligibility change.
- Two owner tabs: save an image in one and try saving the old product/image form in the other; expect a stale conflict.
- Check mobile/desktop layout, keyboard viewer navigation, long image descriptions and Tamil/Sinhala text.

## Validation limits
Locally validated with PHP 8.3 + GD/EXIF and SQLite: 164 backend tests, 31 frontend tests, actual component rendering in three languages and a production build. Real HTTP checks covered multipart/cookie/CSRF upload (including missing-CSRF rejection), normalized PNG byte download/headers/trailer stripping, gallery access, AI reference denial/review, cover replacement, deletion and stale conflicts. Unit tests also covered JPEG orientation/metadata stripping, PNG transparency, WebP conversion, limits, storage/DB failure cleanup and purge retries. Test account mail used log transport.

Windows/MySQL concurrency, interactive browser viewer/upload behavior, visual layout and production deployment still need the checks above. PHP prerequisites must be enabled on your computer. No provider requests or customer photos were used in validation.
