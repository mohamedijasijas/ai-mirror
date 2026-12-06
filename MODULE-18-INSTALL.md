# Module 18 — Private Media & Consent

Requires the existing Modules 05–17 and Module 17 expiry fix. Laravel API + React/Vite. This ZIP is an incremental source patch, not a replacement project.

## Included

- Private customer photo sessions inside a business and branch.
- Separate English/Tamil/Sinhala customer notices; interface and customer notice languages are independent.
- Three unchecked confirmations: adult customer, agreement to the displayed notice, and staff attestation with customer present.
- Server-owned notice snapshot/version/hash, recorder account, consent time, and fixed 24-hour deadline.
- One normalized JPG/PNG/WebP photo per consent; original names, EXIF, comments and trailing metadata are not retained.
- Authenticated viewing, withdrawal, deletion, expiry access blocking, retryable physical cleanup, and optional old-orphan cleanup.
- Role matrix updates, tests, responsive UI, and a scheduler event.

This is staff-attested consent, not a customer digital signature or independent age verification. No customer name, email, phone or identity document is requested. The notice authorizes private storage/viewing only, not transfer to an external AI provider. Provider-specific notice/consent and actual processing belong to the AI engine stage. No credits are reserved or charged here; no payment, generation, public sharing or customer download link is created.

## 1. Copy files

Back up your local project/database. Stop the API and Vite dev servers. Extract the ZIP and merge its apps folder into:

    C:\Users\ijasi\Desktop\ai-mirror

Keep all existing project files. Accept replacement of the matching updated source files. The patch contains current routes, service provider, role permissions, language files, workspace UI and regression fixtures; merge any personal custom edits into those matching files if you have made additional changes since Module 17.

There is one new migration: 2026_11_03_000200_create_private_media_sessions. It adds a new table and does not alter wallet balances, plan assignments or catalogue records. The previous credit expiry fix stays installed.

## 2. API install and tests

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
php artisan test --filter=PrivateMediaTest
php artisan test
php artisan schedule:list
```

Expect 30 PrivateMediaTest tests. The full suite includes the previously installed expiry tests. Do NOT run migrate:fresh.

PHP GD + EXIF are required (same requirements as product images). File uploads must permit 5 MB files: for example upload_max_filesize=6M, post_max_size=8M, memory_limit=256M. Restart PHP after php.ini edits. Server request limits must also permit this size.

Start your usual API server:

```bat
php artisan serve --host=127.0.0.1 --port=8000
```

## 3. Frontend checks

Open a second Command Prompt:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/media/media.test.mjs src/features/credits/credits.test.mjs src/features/plans/plans.test.mjs src/features/inventory/inventory.test.mjs src/features/catalogue/bulk-catalogue.test.mjs src/features/catalogue/product-images.test.mjs src/features/catalogue/catalogue.test.mjs src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
node scripts/check-workspace-dev.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev -- --force
```

No new npm/Composer package is required. The dev check uses port 5198; leave it free. The production build can show the existing index chunk-size advisory (>500 kB); it still builds successfully.

## 4. Manual UI walkthrough

1. Sign in as DarlzzMart Owner/Admin. My workspace → Private photos & consent → choose Batticaloa or another branch.
2. Choose + Record consent. Select the customer's notice language (English/Tamil/Sinhala). Show/read the exact notice. For a local test, use your own or a synthetic image and consent; do not submit another person's photo without their agreement.
3. Check each confirmation separately only when true. Choose Record consent. An anonymous session code appears. No upload occurs before consent.
4. Upload one JPG/PNG/WebP photo, <=5 MB, 256–4096 pixels per side and <=8 megapixels. Select View private photo to view it. The expiry deadline remains the original consent deadline, not 24 hours after upload.
5. Reload/refresh; the record should persist. A replacement photo requires deleting this photo and recording new consent; uploads cannot overwrite an existing photo.
6. Choose Withdraw consent & delete. Review Confirm removal. Access must block immediately and Stored photo bytes removed should appear if cleanup succeeds. The previous photo URL must now be inaccessible. A failure shows cleanup pending; it does not restore access.
7. Test Delete photo separately if desired. It also ends this photo session and cannot be reversed. Consent audit metadata remains, without the original photo bytes or filename.
8. In another browser/incognito session, sign in as an assigned Sales Staff/Branch Manager. They can create/manage only their own records in active assigned branches, and cannot view another staff member's photo even with its ID/URL. Owner/Admin can manage all recorders in accessible branches. Removing assignment or revoking membership blocks future requests.
9. Test English/Tamil/Sinhala interfaces and narrow/mobile width. Changing dashboard language must not rewrite an already recorded consent notice.

Inactive branches: Owner/Admin may review/delete existing records but cannot record new consent or upload. Staff lose branch access. Paused/expired plans block new consent/uploads but do not prevent authorized withdrawal/deletion or cleanup. A default development plan is suitable for local testing. Unknown roles fail closed.

## 5. Physical cleanup must be running

At the exact deadline every file request is denied even if the cleanup process is stopped. Physical bytes are removed by cleanup. A fifteen-minute scheduler event is registered, but the hosting environment must actually run Laravel's scheduler.

Manual local cleanup:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan mirror:purge-private-media --limit=500
```

JSON reports purged and failed; a nonzero failed count makes the command exit with failure. Repeat to retry and drain larger backlogs. No active photo is purged.

For automatic local testing, keep this running in a separate prompt:

```bat
php artisan schedule:work
```

On a server with a scheduler, run php artisan schedule:run every minute. If your host only permits 15-minute cron jobs, run the purge command directly every 15 minutes, using the host's PHP binary and absolute apps/api/artisan path. Use one scheduling approach and monitor failures. This guide does not install or verify your hosting cron.

Occasional cleanup of unreferenced normalized files left after a failed database write:

```bat
php artisan mirror:purge-private-media --limit=500 --orphans
```

Orphan mode only removes correctly shaped private-media paths older than 24 hours that no session references. It scans the private disk; use it separately from the normal frequent cleanup on large installations. It does not scan product images or arbitrary files.

## Storage and data handling

Disk mirror_private_media is registered by the provider at storage/app/private/customer-media, with private visibility and no automatic file-serving route. Do not expose this directory via public/storage, a web alias or a storage symlink. Do not change it to a public disk. It requires ordinary Laravel storage write permissions. This module does not add application-level encryption at rest; server/disk/backups must be managed separately.

Storage paths/hashes/request keys are never returned to the UI. File requests recheck current membership, branch scope, record ownership, consent state and exact deadline. Responses use private/no-store and nosniff headers. The client hides the displayed image at expiry; server enforcement is authoritative. Data already viewed/saved by a browser cannot be recalled, and copies in operator backups are outside this deletion command.

The consent snapshot, timestamps, recorder account ID, deletion actor/reason, image dimensions and removal status are kept as minimal audit metadata; no photo or original filename is retained after successful purge. This module does not automatically delete audit metadata. Do not promise deletion of every historical backup copy. Original expired deadlines are not extended by retry or upload. Policy/config drift from the advertised 24-hour retention fails closed.

Global safety limits: <=500 active consent sessions per business, one photo per session, <=10 consent/upload requests per minute and <=100 per day per account, <=5 MB uploaded / <=8 MB normalized, lists 20/page. These are separate from paid-plan resource limits. Read/list/remove and cleanup do not consume credits.

## API reference

All routes below are under /api/v1 and require an authenticated, verified session. Mutations require CSRF. No bearer-style public photo token is issued.

| Method | Route suffix | Purpose |
| --- | --- | --- |
| GET | /businesses/{business}/private-media-policy?locale=ta | Server notice/version |
| GET, POST | /businesses/{business}/branches/{branch}/private-media | List / record consent |
| GET | /businesses/{business}/branches/{branch}/private-media/{session} | Detail / original notice |
| POST | .../{session}/photo | Multipart image + version |
| GET | .../{session}/file | Authenticated photo bytes |
| POST | .../{session}/remove | version + action: withdraw or delete |

List filters: status=all|active|unavailable, page=N. Create requires UUID request_id, current policy_version, consent_locale=en|ta|si, customer_agreed=true, adult_confirmed=true, recorder_confirmed=true. Retry the same create payload/key after a connection error. Changed payload with a reused key returns 409; an exact retry never creates or reactivates consent. Upload/remove use current version. Reload after a 409; a successful upload response lost in transit cannot be overwritten by retry.

| Role | Private photo scope |
| --- | --- |
| Owner/Admin | All recorders in this business's accessible branches |
| Branch Manager/Sales Staff | Own records only in active assigned branches |
| Unknown/revoked/unverified/guest | No access |

## Verification performed

- PrivateMediaTest: 30 tests / 210 assertions passed; consent confirmation/snapshot/locales, anti-forgery, retry/stale versions, private normalized files, peer/tenant/role/assignment isolation, exact expiry, plan recovery, quota/pagination, transactional file cleanup, deletion failure/retry, orphan cleanup, rate limits and scheduler registration.
- Full backend regression suite: 324 tests / 1,938 assertions passed on isolated SQLite; MySQL concurrency and migration must be verified on Windows/XAMPP.
- 56 frontend tests, en/ta/si SSR checks using actual components, actual Vite dev transform check, and production build.
- Real local HTTP smoke: session login, missing-CSRF rejection, Tamil consent, multipart normalization, guest/peer denial, Owner/Admin management, withdrawal and physical purge.
- No real customer data, external AI call, production deployment or browser visual test was used. Perform the manual UI checks above before progressing.

Do not roll back/drop the new table while it contains photos: that can leave unreferenced files. Use the privacy cleanup flow and a planned data migration instead.
