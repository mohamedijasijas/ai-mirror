# Module 10 — Staff Management & Invitations

Requires the working Module 09 source. This is an additive source patch, not a complete fresh Laravel installation.

## 1. Copy
Stop API and Vite (Ctrl+C). Back up custom source edits. Extract this ZIP to a temporary folder, then merge its `apps` and `docs` folders into:

`C:\Users\ijasi\Desktop\ai-mirror`

Allow replacing matching source files. No package installation or apply script is required. Do not rerun setup:api, composer create-project or migrate:fresh. Keep your existing .env files.

Replaced source: API routes/mirror.php and MirrorServiceProvider; web AccountShell, BusinessWorkspace, WorkspaceAccessPanel, main.jsx and roadmap.json. All other module files are additive. Existing account, permission, branding and branch controllers remain.

## 2. Backend
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
composer dump-autoload
php artisan migrate
php artisan optimize:clear
php artisan test --filter=StaffInvitationTest
php artisan test --filter=BranchManagementTest
php artisan test --filter=BusinessBrandingTest
php artisan test --filter=WorkspacePermissionsTest
php artisan test --filter=AuthenticationTest
php artisan test --filter=TenantIsolationTest
php artisan test --filter=HealthTest
php artisan serve
```

New suite: **23 tests / 131 assertions**. Combined suites: **103 tests / 499 assertions**. Tests use the isolated SQLite testing database; migration applies to your configured development database. The migration adds staff_invitations and staff_invitation_branches. It does not seed accounts, change existing roles or convert workspaces.

## 3. Frontend
```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
npm run build
npm run dev
```
Open http://127.0.0.1:5173 and Ctrl+F5. API .env `FRONTEND_URL` must match this frontend address; use one host consistently in each browser (127.0.0.1 or localhost). Clear config after changing .env.

## 4. Local invitation test — no staff shop creation
1. Sign in as Mohamed Ijas (owner). On **DarlzzMart**, click **Invite staff**.
2. Enter a new test email, choose Sales Staff or Branch Manager, select Batticaloa and create the invitation. Admins automatically access all branches and cannot receive individual branch assignments.
3. Open the invitation link in a separate Incognito browser. Use the complete link, including `#token=...`.
4. Select **New staff account**, enter name and a password of at least 12 characters with letters and numbers. No business name is requested.
5. Click **Create staff account & join**. The account joins DarlzzMart with the chosen role and branches. Refresh; branch access persists. No separate staff-owned business is created.
6. Review accepted status on the owner's invitation list. Future role/revocation changes use **Roles & access**; branch changes use **Branches → Manage team**.

A staff account can independently own another business later. Roles belong to each business, not globally to the login.

## 5. Email and existing accounts
With local `MAIL_MAILER=log`, no email is sent externally. Find the invitation in `apps/api/storage/logs/laravel.log`, or use the private link shown immediately after create/resend. The owner's link is shown only at that moment, not in list/history. Treat the link like a temporary credential; do not share logs or screenshots containing it.

Configured SMTP can send the notification. “Email requested” means submitted to the mail transport, not proof of inbox delivery. A mail failure leaves a pending invitation with failed status and no membership; fix mail settings and resend. No queue worker is required for this notification.

For an existing account: open its invitation, select **I have an account**, sign in with the invited email, then click **Accept invitation & join**. Existing password and owned businesses remain. If signed in with a different email, sign out using the invitation screen. Reset forgotten passwords in the separate tab, then return to the invitation.

The emailed secret link proves control of its bound email. Successful acceptance marks that email verified, including an existing unverified account. Opening/previewing a link alone does not accept it. Owners can manually pass the displayed secret link for local testing, so only share it with its intended recipient.

## 6. Lifecycle and checks
- Invitations expire after seven days. Resend rotates the secret and starts a new seven-day period; the old link immediately becomes invalid.
- Revoke blocks an unused invitation. Accepted invitations cannot be reused, resent or revoked; revoke actual membership under Roles & access.
- Only owners manage invitations. Staff cannot choose their email, role, business or branches during signup. Foreign business/branch IDs are rejected.
- Branches must still be active when the invite is accepted. If one is inactive, revoke the invitation and issue another with current branches.
- If a member already has active access, an invitation will not overwrite it. Review their membership instead. An explicit new invite can reactivate revoked staff access.
- Lists/search are paginated; role/branch choices are fixed after creation. Revoke and recreate to change them. At most 200 branches per invitation.
- Reload after a stale-version conflict. Pending invitations also become unusable if their issuing owner loses access-management authority.

Your separate workspace `DarlzzMart - Branch 2` remains an independent business. Use DarlzzMart → Branches for Batticaloa/Kandy locations.

## Validation limits
Validated locally with PHP 8.3, SQLite, 103 backend tests, a production Vite build and real HTTP cookie/CSRF flows. HTTP checks covered new signup without business creation, assigned branch scope, one-time acceptance and preservation of an existing account's owned business. Mail used log transport. Windows PHP 8.2/MySQL installation, simultaneous MySQL requests, real SMTP delivery and visual browser interaction still require verification in your environment.
