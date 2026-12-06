# Plans & entitlements contract

GET `/api/v1/businesses/{business}/plan`: verified Owner/Admin via settings.update; returns assignment code/status/start/end/version/source, effective_status, writable, usage limits/remaining/over_limit, feature included/enabled values and valid Starter/Growth/Scale definitions. No prices, payment status or credit balance. GET `/plan-events`: same access, 15 events/page, before/after snapshots with trusted operator/reason/time. No HTTP assignment/update/delete route. Foreign businesses 404, unauthorized roles 403; session/locale/no-store protections apply.

Effective states: active, trialing, paused, cancelled, scheduled, expired, setup_required. Only active/trialing within the configured period grant new-resource/feature writes. Development is usable only in local/testing. Non-development and trial access require a finite end; end <= now expires. Unknown/malformed plan/status/config/missing assignment fails closed. Role and entitlement checks intersect; plans never grant roles or branch assignments.

`config/plans.php` defines branches/products/staff_seats integer caps and boolean flags bulk_import, bulk_export, inventory_changes, ai_reference_uploads. Unknown feature keys deny access. Limits apply to retained branch/product records; seats are the distinct normalized-email union of active members and currently usable Owner-issued pending invitations. Count recomputation releases expired/revoked reservations without a worker. Existing records are not deleted on downgrade/expiry.

All resource writers check under the existing business row lock. New product batches are checked both at CSV Preview and Apply; no partial batch if plan/capacity changes. Seat checks cover direct grants/reactivation, invite create/resend/accept/register; invitation acceptance shares its reservation. Failed account creation/attachment rolls back the whole staff-registration transaction. Stock mutation checks intersect existing assignment/visibility and expose changes_plan_enabled/can_adjust; retained inventory reads/history still use role scope. Image upload checks eligibility before expensive normalization and again after obtaining the business lock. Existing image removal/review/order remains a recovery/edit operation.

Trusted commands:

```text
mirror:plans:show BUSINESS_UUID
mirror:plans:assign BUSINESS_UUID PLAN --status=active --days=30 --expected-version=N --reason="..." --operator="..."
```

`--expected-version` avoids Symfony's reserved --version option. Assign supports development/starter/growth/scale; active/trialing/paused/cancelled; 0–3660 days, with finite positive days mandatory for non-development plans and trials. Each assignment resets starts_at to now and ends_at to now+days (0 -> null for non-trial development only). Operator/reason are trimmed, bounded and reject control characters. Business + assignment rows are locked, expected version compared and plan/audit committed together. Missing assignment/business and invalid/stale input return nonzero exit. No payment/credit effect or external messaging occurs. Assignment requires trusted host CLI access, not a shop account.

Business-created hook initializes the configured default plan and system audit entry within existing registration/workspace transactions. Migration adds development assignments/system events for existing businesses. Production/staging must replace those with explicit finite grants; changing the default only affects future businesses. Configuration edits apply across existing code assignments and are not themselves per-business audit events.

Read/recovery access remains available under original authentication/role/branch/catalogue rules. New creates and feature operations reject 403 when ineligible/full; no automatic deletion/demotion. A consumed CSV import can return its old receipt after plan expiry without new writes; new CSV application still rechecks. Resource counts and plan eligibility are not embedded in client tokens and are not trusted from request bodies. No scheduled billing, subscription checkout, payment webhook, trial abuse policy across separate businesses, storage-byte quotas or AI processing is added here.
