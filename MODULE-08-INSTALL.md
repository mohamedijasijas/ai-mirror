# Module 08 — Shop Onboarding & Branding

Requires the working Module 07 patch. This is an additive upgrade for your existing ai-mirror project; no reinstallation or database reset is needed.

## 1. Copy files
Stop both development servers with Ctrl+C. Extract the ZIP to a temporary folder and copy its `apps` and `docs` folders into:

`C:\Users\ijasi\Desktop\ai-mirror`

Merge folders and replace matching files. The replacements are the Module 07 Business model, BusinessController, MirrorServiceProvider, routes/mirror.php, BusinessWorkspace.jsx, API request helper, main.jsx and roadmap.json. Other controller/support/test/config/migration/branding UI files are new. Preserve any separate custom edits from a backup. This patch includes multipart support in the API helper while retaining JSON requests and CSRF protection.

Do not run setup:api, composer create-project, apply-auth-module or migrate:fresh. Your .env, users, memberships and workspaces are preserved. No new dependency is required.

## 2. Backend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
php artisan test --filter=BusinessBrandingTest
php artisan test --filter=WorkspacePermissionsTest
php artisan test --filter=AuthenticationTest
php artisan test --filter=TenantIsolationTest
php artisan test --filter=HealthTest
php artisan serve
```

The migration adds contact, branding and onboarding columns to businesses. Existing businesses begin with default green/neutral colours, English preference and pending business setup. Existing owners and staff roles remain unchanged.

Expected new suite: **17 tests / 109 assertions**. All backend suites above together: **58 tests / 271 assertions**. Tests use the isolated SQLite database defined in Module 05–06, not your development MySQL records.

## 3. Frontend commands
In a second terminal:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/account/brand-colours.test.mjs
npm run build
npm run dev
```

Expected colour helper tests: 3 passed. No npm install is needed for this patch. Open http://127.0.0.1:5173 and press Ctrl+F5.

## 4. Complete DarlzzMart business setup
1. Open My workspace. Click **Shop setup & branding** on DarlzzMart.
2. Enter business contact email, phone, country, timezone and currency. Address and website are optional.
3. Choose primary/accent colours and the preferred customer language: English, Tamil or Sinhala.
4. Click **Save details & preferences**. The setup checklist should show 67%.
5. Optionally choose a logo file, then click **Upload logo**. Merely choosing a file previews it; upload is required to save it.
6. Click **Confirm business setup**. The checklist should show 100%, and the workspace card should show Business setup complete.
7. Close and refresh. Logo, colours, contact details, language preference and confirmation should persist.

Logo requirements: PNG/JPG/WebP; at most 2 MB; 32–4096 pixels on each side. SVG and other file types are rejected. No logo is required: the business initial provides a fallback.

The selected colours style workspace card marks/borders and the brand preview. The shared platform dashboard retains its own readable design. The preview is a concept, not a live customer AI experience.

Preferred language is stored for future customer interfaces; full translations are implemented in the later Languages module. Currency is a business setting, not an exchange-rate conversion or payment activation.

## 5. Permissions check
- Owner and Admin can edit business details, colours, language, logo and setup confirmation.
- Branch Manager and Sales Staff see **View shop details** with read-only fields.
- Another workspace's users cannot retrieve this setup or logo.
- Revoked members lose private logo/setup access on their next request.

Role changes remain under Roles & access. No new role-management permission is granted by this patch.

## 6. Logo storage
Logos use Laravel's existing private **local** disk. With the starter configuration they live under storage/app/private/branding/{business-id}/ and are served through a membership-protected API route. The raw path is not returned to the browser. You do not need storage:link for these logos.

Ensure storage and bootstrap/cache are writable by PHP. Keep logo files with your application data backups. When a logo is replaced or removed, the superseded file is deleted after the database change commits.

If PHP rejects a legitimate file before Laravel validation, check the active php.ini using `php --ini`. For a 2 MB logo limit, upload_max_filesize should be at least 2M and post_max_size should be larger, for example 8M. Restart the PHP server after changing configuration.

## 7. Common questions
- **409 changed in another tab:** click Reload saved settings, review the latest values and reapply your changes. Reload discards the current unsaved form.
- **Logo selected but not saved:** click Upload logo. Choosing a file only changes the local preview.
- **Confirmation disabled:** save complete required contact fields and brand preferences; upload or clear any selected file first. Unsaved form changes disable confirmation.
- **Setup returned to 67%:** an actual business detail, colour, language or logo change invalidates confirmation. Review and confirm again. Saving unchanged details keeps the confirmation.
- **Business setup complete:** only this module's contact/branding setup is complete. Branches, products, staff invitations, billing, AI validation and activation are separate future stages.
- **Phone validation:** use an optional leading + followed by digits, spaces, parentheses or hyphens, up to 32 characters. Example: +94 77 123 4567.
- **Country/currency options:** country names use ISO 3166-1 data. Supported business currencies currently remain LKR/USD/EUR/GBP/INR/AUD/AED.

## Verification performed
58 backend tests / 271 assertions passed on Laravel 12.70.2 + PHP 8.3.6 + SQLite. The Vite production build and three colour helper tests passed. Real HTTP checks covered settings save, multipart logo upload, authorized binary image response, setup confirmation, stale-update rejection and logo removal. No customer photos, real mail or external AI calls were used.

Windows/MySQL execution, concurrent MySQL row-lock behavior, real browser visual/file-picker tests and physical device QA remain local checks. The source patch is not a production deployment.
