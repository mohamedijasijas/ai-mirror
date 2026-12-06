# Staff module implementation

The owner creates a business-scoped invitation with a normalized email, non-owner role and optional active branch IDs. Only the SHA-256 hash of a 256-bit random secret is stored. The secret appears in email and the immediate create/resend response, with the frontend URL fragment carrying it; list/history omit it. Frontend keeps it in memory and the URL until acceptance/exit, without localStorage. The API is session based with CSRF and no-store middleware and separate preview/register/management throttles.

Acceptance runs in a transaction, locks the business, re-reads and locks the invitation and issuing membership, checks the invited email and active branches, then creates/reactivates membership and assigns branches. Existing active memberships and owners cannot be overwritten. New staff registration creates a User only, marks the invited email verified and selects the invited business in the regenerated session. It never creates a Business. Existing-user acceptance never modifies their password or other businesses. Acceptance records an invitation_accepted access event. Branch versions increment to invalidate open assignment editors.

Endpoints under /api/v1:
- POST /staff-invitations/preview — secret required, non-consuming
- POST /staff-invitations/register — guest only, token/name/password/confirmation
- POST /staff-invitations/accept — authenticated matching account
- GET/POST /businesses/{business}/staff-invitations — owner only
- POST /businesses/{business}/staff-invitations/{invitation}/resend — current version
- POST /businesses/{business}/staff-invitations/{invitation}/revoke — current version

Admin, branch_manager and sales_staff are the allowed invitation roles. Membership revocation, role editing and team editing remain in Modules 07/09. Bulk invitations, ownership transfers, platform roles and automatic reminder emails are outside this module.
