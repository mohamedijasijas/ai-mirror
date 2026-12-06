# Branch boundaries

A branch belongs to one business. branch_memberships links a branch to an existing business membership. Composite foreign keys enforce that both the branch and membership belong to the same business. Branch IDs are UUIDs; access still requires server-side membership and role checks.

## API (prefix /api/v1)

| Method | Path | Access |
|---|---|---|
| GET | /businesses/{business}/branches | Accessible branch list; q/status filters; 12/page |
| POST | /businesses/{business}/branches | Owner/Admin |
| GET | /businesses/{business}/branches/{branch} | Owner/Admin or assigned active branch member |
| PATCH | /businesses/{business}/branches/{branch} | Owner/Admin; assigned manager has contact/hour fields only |
| GET | /businesses/{business}/branch-candidates | Owner/Admin; active verified manager/staff candidates, 15/page |
| PUT | /businesses/{business}/branches/{branch}/assignments | Owner/Admin, current version, complete user_ids selection |

The central role map adds branches.view, branches.manage and branches.update_assigned. Owner/Admin manage all branches; lower roles also require a matching branch_memberships record and an active branch. Member email addresses are not returned to lower roles through branch endpoints. An Owner in Business A does not obtain branch-management authority in Business B.

All writes use the owning business row lock and re-check actor access within the transaction. Branch version checks guard stale details/assignment edits. Code uniqueness is enforced in validation and by a per-business database unique constraint. Branch creation/update ignore client-supplied business_id and server-controlled IDs.

Workspace role changes/revocation clear that member's branch links inside the same business transaction and increment affected branch versions. A later reactivation requires explicit branch assignment. Branch inactivation is separate: it retains links but blocks lower-role access until reactivation. No deletion endpoint exists.

Weekly hours contain exactly mon/tue/wed/thu/fri/sat/sun, each with a closed flag and nullable opens/closes in H:i format. Closed days normalize to null times. Open days require closing after opening. Overnight, holiday and split-shift schedules are explicitly unsupported for now.

The candidate picker grants no business membership: first establish the verified account's business access under Roles & access. Invitations and staff onboarding remain Module 10. Future inventory, AI jobs, device and media endpoints must enforce this branch boundary themselves; they are not implemented by this module.

Validation is against SQLite plus real local HTTP sessions. Concurrent MySQL lock behavior, deployment and browser/device accessibility still require separate validation.
