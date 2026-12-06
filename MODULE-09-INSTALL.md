# Module 09 — Branches Management

Requires the working Module 08 source. This patch adds real branches within a business. It does not convert or delete your existing workspaces.

## 1. Copy the patch
Stop the API and Vite servers with Ctrl+C. Extract the ZIP to a temporary folder, then copy `apps` and `docs` into:

`C:\Users\ijasi\Desktop\ai-mirror`

Merge folders and allow replacing matching source files. This patch updates WorkspaceAccess, WorkspaceAccessController, MirrorServiceProvider, routes/mirror.php, BusinessWorkspace.jsx, WorkspaceAccessPanel.jsx, main.jsx, roadmap.json and the existing WorkspacePermissionsTest. New branch model/support/controller, migration, tests and UI files are additive. The existing permissions test now expects the added branch permissions; it retains its member-privacy checks.

Keep any separate custom source edits from a backup. No .env changes, package installation or setup script is needed. Do not rerun setup:api or composer create-project. Do not run migrate:fresh.

## 2. Backend commands

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
php artisan test --filter=BranchManagementTest
php artisan test --filter=BusinessBrandingTest
php artisan test --filter=WorkspacePermissionsTest
php artisan test --filter=AuthenticationTest
php artisan test --filter=TenantIsolationTest
php artisan test --filter=HealthTest
php artisan serve
```

The migration creates branches and branch_memberships with tenant-aware composite foreign keys. Existing users, business memberships, branding and workspaces remain. No branch is automatically seeded.

Expected new test suite: **22 passed / 97 assertions**. All suites above together: **80 passed / 368 assertions**. Tests use the isolated SQLite test database from Module 05–06, not your development MySQL data. The migration command applies to your configured ai_mirror database.

## 3. Frontend commands
In another terminal:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node --test src/features/account/branch-hours.test.mjs
npm run build
npm run dev
```

Expected schedule helper result: 3 passed. No npm install is required. Open http://127.0.0.1:5173 and press Ctrl+F5.

## 4. Create actual DarlzzMart branches
1. On the **DarlzzMart** business card click **Branches**.
2. Click New branch.
3. Example: name `Colombo Store`, code `CMB-01`, address, optional phone/email and timezone `Asia/Colombo`.
4. Set weekly hours and click Create branch.
5. Add another location under the same DarlzzMart business, for example `Kandy Store` / `KDY-01`.
6. Close/reopen or refresh and confirm both locations persist under DarlzzMart.

Your existing workspace named `DarlzzMart - Branch 2` remains a **separate business**. It is not automatically connected or converted. Use DarlzzMart → Branches for actual locations inside DarlzzMart.

Codes are unique within each business, uppercase, at most 24 characters, using letters/numbers/hyphens/underscores. Different businesses can reuse the same code. Active/inactive is a branch availability flag, not an automatic open-now calculation.

## 5. Assign managers and staff
1. Under DarlzzMart → Roles & access, grant/reactivate the test account with the **Branch Manager** or **Sales Staff** role. The account must be verified and active in this business.
2. Open Branches → the location → **Manage team**.
3. Search the member by name/email, select the checkbox and click **Save branch assignments**.
4. Selection is preserved across candidate search/pages. Save applies the complete selected set. Removing a selected chip and saving removes that branch assignment.
5. A branch may have multiple managers and staff. This release allows up to 200 selected members per branch.

Owners/Admins already access all branches and do not need individual assignment, so they are not shown in the picker. Invitations are still part of the upcoming Staff Management module; this picker uses existing verified business members.

## 6. Permission rules

| Action | Owner/Admin | Assigned Branch Manager | Assigned Sales Staff |
|---|---|---|---|
| List/view branches | All, including inactive | Assigned active only | Assigned active only |
| Create branch | Yes | No | No |
| Edit branch name/code/status | Yes | No | No |
| Edit address/phone/email/timezone/hours | Yes | Yes, assigned active only | No |
| Change team assignments | Yes | No | No |
| See eligible member emails | Yes | No | No |
| See assigned team names | Yes | Assigned branch only | Manager names/count only |

Changing a member's workspace role or revoking workspace access clears their branch assignments. Reactivation does not silently restore assignments: explicitly select branches again. The affected branch versions increase so open assignment forms cannot silently restore a removed assignment.

Deactivating a branch hides it from assigned managers/staff immediately on the next request. It retains assignments for later reactivation. There is no hard-delete branch endpoint.

## 7. Browser checks
- Owner: create/edit two branches and assign the test user only to the first one.
- Branch Manager profile: refresh; verify only the assigned active branch appears. Update its phone or hours; name/code/status/team management must remain unavailable.
- Sales Staff profile: only assigned active branches should appear with read-only details.
- Owner: remove the assignment and save. The member should lose that branch after its next request/refresh.
- Owner: deactivate a branch; manager/staff should lose access. Reactivate it and confirm retained assignments apply again.
- Change a global business role under Roles & access, then confirm branch assignments were cleared and reassign deliberately.

## 8. Hours and editing limits
Each of the seven weekdays must be configured as Closed or one daytime opening/closing interval. Closing must be later than opening. Overnight hours, split shifts, public holidays and special-date overrides are not implemented yet. Hours use the branch timezone; no scheduling or open-now calculation is implemented by this module.

Details and assignment edits use a branch version. HTTP 409 means another change occurred; click Reload saved, review the latest details and reapply your intended changes. Reload discards the current unsaved branch editor. Unchanged detail saves and unchanged assignments do not increment the version.

Branches are distinct from products, inventory, kiosk devices and customer sessions; those modules will consume this scoped branch structure when implemented. Branch creation does not activate billing or AI.

## Verification performed
80 backend tests / 368 assertions passed on PHP 8.3.6 + Laravel 12.70.2 + SQLite. Three schedule helper tests and the Vite production build passed. Real HTTP checks covered CSRF protection, creation, unassigned denial, manager assignment/edit, restricted status change, inactive denial/reactivation and assignment removal on an existing cookie session.

Windows/MySQL execution, concurrent MySQL row-lock behavior, actual browser/modal/keyboard tests and physical device QA remain local checks. No production deployment was made.
