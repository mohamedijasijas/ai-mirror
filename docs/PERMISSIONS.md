# Workspace access model

Implemented permissions are workspace.view, settings.update, members.view, members.manage and access_audit.view. App/Support/WorkspaceAccess.php is the authoritative role map. Owner receives all five; Admin receives workspace.view/settings.update/members.view; Branch Manager and Sales Staff receive workspace.view until feature-specific operations are implemented.

Every role lookup is scoped to an active membership for the requested business. A user is not globally an Admin merely because they have an admin membership elsewhere. Unknown role strings receive no permissions and are omitted from the workspace list.

## API additions (all under /api/v1)

| Method | Path | Required permission |
|---|---|---|
| GET | /businesses/{business}/access | workspace.view; other member data requires members.view |
| POST | /businesses/{business}/members | members.manage |
| PATCH | /businesses/{business}/members/{user} | members.manage |
| GET | /businesses/{business}/access-events | access_audit.view |

POST accepts an exact existing verified email and admin/branch_manager/sales_staff role. PATCH accepts one of those roles, active/inactive status and the current version. Owner memberships cannot be modified. Target lookup is business-scoped; foreign and revoked memberships never gain access through another business ID. CSRF, verified email, session authentication and no-store response handling are inherited from Module 05–06.

GET access returns a paginated member list to authorized viewers (15 per page). Lower roles receive members=null and their own current permissions. Access history is separately paginated, read-only and owner-only. No password, reset token or session credential is logged in access history.

## Transactions and concurrency

All member mutation paths serialize on the owning business row using lockForUpdate inside a transaction. Settings updates use the same lock before re-checking permission so they serialize with revocation. An optimistic membership version also prevents a stale form from silently overwriting a newer role/status update. SQLite regression tests validate the sequential behavior; real concurrent row-lock behavior requires MySQL integration testing.

Ownership transfer, assigning more owners, email invitations, platform roles, granular custom roles and branch assignments are not implemented by this patch. Upcoming domains must enforce and test their own permissions and tenant boundaries; this map does not grant access to unimplemented APIs.

References: https://laravel.com/docs/12.x/authorization and https://laravel.com/docs/12.x/queries
