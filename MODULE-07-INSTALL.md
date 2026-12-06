# Module 07 — Workspace Roles & Permissions

Apply this patch only after Module 05–06 is working. Your existing accounts, workspaces and selections are preserved.

## 1. Copy the patch
Stop the Laravel and Vite servers. Extract this ZIP to a temporary folder, then copy the included `apps` and `docs` folders into:

`C:\Users\ijasi\Desktop\ai-mirror`

Merge folders and allow replacement of matching source files. This patch replaces the existing User and Business models, BusinessController, MirrorServiceProvider, routes/mirror.php, main.jsx, roadmap.json and BusinessWorkspace.jsx. These files are based on the working Module 05–06 starter; preserve any separate custom edits from a backup. The new support class, controller, migration, tests, dialog and CSS are additive.

Do not rerun apply-auth-module, setup:api or composer create-project. Do not run migrate:fresh. No .env change or new dependency is needed.

## 2. Update the backend

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
php artisan test --filter=WorkspacePermissionsTest
php artisan test --filter=AuthenticationTest
php artisan test --filter=TenantIsolationTest
php artisan test --filter=HealthTest
php artisan serve
```

The migration adds a version column to memberships and a workspace_access_events table. Existing memberships start at version 1. It does not delete or reset users/workspaces.

Expected new test result: 18 passed / 77 assertions. Including the previous tests: 41 passed / 162 assertions. Tests use the inherited isolated SQLite test database; the actual migrate command applies to your configured ai_mirror database.

## 3. Start the frontend
In another Command Prompt:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
npm run dev
```

Open http://127.0.0.1:5173 and press Ctrl+F5. Each business card now has a **Roles & access** button.

## 4. Role rules in this module

| Capability | Owner | Admin | Branch Manager | Sales Staff |
|---|---|---|---|---|
| View/select own workspace | Yes | Yes | Yes | Yes |
| Edit business settings | Yes | Yes | No | No |
| View member names/emails | Yes | Yes | No | No |
| Grant/change/revoke access | Yes | No | No | No |
| View access history | Yes | No | No | No |

Branch Manager and Sales Staff operational permissions will expand with their corresponding feature modules. Branch-specific assignments come with Branches/Staff Management. Platform Owner/Support roles belong to the future Super Admin module and cannot be granted through shop member endpoints.

Owner role cannot be assigned, demoted or revoked here. Ownership transfer is not implemented. Roles are specific to a business: a user can own their own workspace while being Sales Staff in another.

## 5. Test with a second account
1. Stay signed in as your existing owner in your normal browser profile.
2. Open another browser profile or Incognito. Register a different test account and verify its email using the link in laravel.log in that same profile.
3. Back in the owner profile, open DarlzzMart → Roles & access.
4. Enter the second account's exact verified email and grant Sales Staff access. This grants immediately. It does not send an invitation or create a new user.
5. Refresh the second profile. It should see its personal workspace plus DarlzzMart. Open DarlzzMart → Roles & access. It should see only its own permissions, without the other members' names/emails or edit controls.
6. As owner, edit the test member to Admin. Reload the member's view; member listing and business settings access should become available. Member management remains denied.
7. As owner, edit that member to Revoked. On its next API request/refresh, DarlzzMart access must be denied, while the account's other workspace remains available.
8. Reactivate access as owner and inspect the access history.

Email invitations, staff onboarding and branch assignment are later modules. This existing-account grant is included so role enforcement can be used and tested now.

## 6. Safety of changes
- Server checks active membership and role on every workspace/access request.
- Owner-only mutations re-check authority inside a database transaction after acquiring the business row lock.
- Member updates require the version returned by the latest list. A stale form gets HTTP 409; click Reload list and reapply the intended change.
- Access edits and their audit entry commit together. Unchanged forms do not create extra history.
- Revocation affects that business, not the entire user account or other business memberships. UI controls may remain visible until the next request, but backend access is rechecked.
- Unknown roles fail closed. Guest and unverified-user protections remain active.
- Local AI validation measurements remain browser-local developer data. Server role revocation does not erase pre-existing browser data; production customer media is a later module.

## Verification limits
Backend tests and HTTP checks were executed using Laravel 12.70.2 / PHP 8.3.6 / SQLite. The production frontend build passed. Windows/MySQL migration execution, true concurrent MySQL row-lock behavior, browser dialog rendering and physical device QA still need local verification. These checks do not validate future products, media, billing or branch APIs.
