# Module 11 — Tamil / Sinhala / English

Requires your working Module 10 source. This patch adds dashboard language selection across current account, workspace, branding, roles, branches, staff invitations, overview, roadmap and validation/setup screens. It also adds API locale negotiation and translated current validation messages. No database schema or package changes are required.

## 1. Copy
Stop Laravel and Vite with Ctrl+C. Back up any custom source edits. Extract this ZIP into a temporary folder. Merge its `apps` and `docs` folders into:

`C:\Users\ijasi\Desktop\ai-mirror`

Replace matching source files. Keep existing .env, databases, vendor and node_modules. Do not rerun setup:api, apply-auth-module, composer create-project or migrate:fresh.

API changes: MirrorServiceProvider and routes/mirror.php are replaced; MirrorLocale middleware, language catalogs and LanguageSupportTest are new. The provider positions locale middleware before session/auth errors so those responses can use the selected language. Existing auth/tenant/access rules remain.

Web changes: main.jsx, roadmap.json, account JSX components and api.js are replaced. The new i18n directory contains the locale store, translations, fonts and tests. A component-check script is included. Existing CSS and data helpers remain.

## 2. Backend
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan optimize:clear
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

No migration is needed. New language suite: **8 tests / 39 assertions**. Combined suites above: **111 tests / 538 assertions**. Tests use the isolated SQLite test database from earlier modules.

## 3. Frontend
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/i18n/languages.test.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev
```

Expected: 9 language tests pass; workspace/profile/error component checks pass in en/ta/si; Vite build passes. The component script uses esbuild already installed with Vite; no new install is needed. Optional full frontend regression:

```bat
node --test src/i18n/languages.test.mjs src/features/account/branch-hours.test.mjs src/features/account/brand-colours.test.mjs src/validation.test.mjs
```

Expected total: **21 tests pass**. Open http://127.0.0.1:5173 and press Ctrl+F5. Font assets must be copied with the new i18n/fonts directory.

## 4. Language and persistence
Use the Language select in the dashboard header, login/signup page or an open management dialog. Choices are English, தமிழ் and සිංහල. The page language attribute and visible interface update without changing navigation, selected business or form state. Native-language fonts are bundled, with separate size/line-height adjustments for Tamil/Sinhala.

The dashboard choice is stored **in this browser for this origin**, and is shared across its accounts. It persists on refresh and synchronizes other tabs on the same origin. Incognito, another device, or localhost instead of 127.0.0.1 has separate storage and may need a new selection. Clearing browser storage resets English. Blocked storage permits changing language in the current tab, with a notice that it cannot persist. This module does not add a server-side language field to accounts.

The shop's **Preferred customer language** remains a separate business setting. Changing dashboard language does not change that setting or another staff member's device. Changing the shop preference does not override your dashboard language.

## 5. Manual checks on your Windows browser
1. As owner, choose தமிழ். Check navigation, workspace buttons and Account profile. Refresh; the language and active business should remain selected.
2. Type an unsaved profile name, then change to සිංහල. Confirm the typed value remains; cancel or refresh if you do not want to save it.
3. Open Branches, Roles & access, Shop setup & branding and Invite staff. Each has its own language select. Check headings, weekday names, roles, instructions and form labels without losing selections.
4. Enter an invalid email/password and submit. API validation should appear in the request language; field keys and permission checks remain unchanged. Submit again after changing language to refresh any already-issued dynamic validation text.
5. Open a staff invitation in Incognito. Choose a language before signup; its secret URL fragment must remain intact. Register without a business name, or sign in with the existing invited account and accept.
6. As Sales Staff, confirm only the assigned Batticaloa branch appears, with read-only detail access. Language selection must not reveal owner actions or other businesses.
7. Check desktop and mobile widths. Long Tamil/Sinhala text should wrap. Business names, personal names, email, branch codes, timezone identifiers, currency codes and input values must remain as entered.
8. Open a second tab on the same address. Change the language in the first tab; the second should update. Confirm opening hours and form/API option values still save correctly.

## 6. Scope and validation limits
Translations cover the current source UI and common API responses. Unknown/new message keys fall back to English. Existing dynamic server validation text reflects the language when that request was made; resubmitting refreshes it. Country names, developer commands, provider/model identifiers and technical codes remain in their supplied form. Notification email templates remain in their existing English form. Product content translation and future customer/kiosk screens are separate work.

Validated locally with PHP 8.3 and SQLite: 111 backend tests, 21 frontend tests, actual React component rendering in three languages, production build, and a real cookie/CSRF HTTP invitation flow using a Sinhala header (new staff registration without a business, existing account acceptance, branch scope and one-time tokens). HTTP email transport was log only. Chromium could not be installed in this environment, so desktop/mobile visual layout, browser interaction and Windows/MySQL still need the checks above. No production/SMTP deployment is claimed.
