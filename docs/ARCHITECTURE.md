# Architecture

## Repository
- apps/web: React + Tailwind developer workspace. Roadmap, manual AI trial log, API connection check.
- apps/api-overlay: additive Laravel files copied to apps/api by setup script. Not a complete Laravel installation.
- apps/api: generated Laravel 12 application after local setup. Preserve this directory; do not rerun setup over it.
- docs: requirements, AI validation and status.
- infra: future worker/scheduler deployment notes.

## Planned production domains
Identity, Tenancy, Catalogue, Inventory, Devices, TryOn, Media, Reservations, Sales, Billing, Credits, Recommendations, Analytics, Support.

Every business-owned entity requires business_id. Branch-specific entities also require branch_id. Tenant context comes from authenticated membership or a scoped device/guest capability, never solely from a request field. Enforce ownership through policies, scoped queries, composite ownership constraints where appropriate and explicit job context. Global scopes alone are insufficient.

## Job lifecycle
Validate consent and ownership → atomically reserve credits → commit durable job/outbox → worker submits idempotent provider request → verify callback or reconcile provider status → store private output → atomically capture reservation or release on definitive failure. A network timeout is an unknown outcome until reconciled; do not blindly resubmit a potentially billable generation.

## Current implemented boundary
The health endpoint and browser authentication/workspace API are implemented. Browser auth uses Laravel web middleware, HTTP-only session cookies, CSRF tokens, signed verification URLs and password-broker reset tokens. No Sanctum package is needed yet. All business settings queries start from the authenticated user's active membership. Account/workspace responses are no-store. The session's selected workspace is rechecked on each access.

The React interface includes register/login/reset/verify screens, workspace creation/selection/settings and display-name editing, alongside the development roadmap and manual validation log. Local measurements are scoped by account and selected workspace. They are not uploaded to the API and do not prove AI support.

Remaining domains—products, media, AI jobs, branches, staff management, credits and billing—are not implemented yet. Those domains must receive explicit tenant isolation tests when added. No production deployment is included.

## Production target
MySQL transactions, Redis queue/cache, dedicated queue workers and per-minute scheduler, private object storage, HTTPS and monitoring. The prior shared host with a 15-minute cron and no persistent workers is unsuitable for the planned interactive queue workload. Deployment is deferred until the implementation reaches its release gates.

## Secrets
Never put provider credentials in VITE_* variables. Only Laravel receives provider/payment secrets. Keep .env and customer media out of Git and source archives. The versioned health endpoint intentionally exposes no environment or credentials.
