# Browser API contract

All paths below have prefix /api/v1. JSON Accept headers are required. Mutation requests use the current CSRF token obtained from GET /auth/csrf in the same session; submit it as X-CSRF-TOKEN. Do not disable CSRF or save bearer tokens in localStorage. API routes in this module intentionally use web middleware through routes/mirror.php.

| Method | Path | Access |
|---|---|---|
| GET | /auth/csrf | Guest/session; no-store |
| POST | /auth/register | Guest; owner plus workspace transaction |
| POST | /auth/login | Guest; normalized email, throttled |
| POST | /auth/forgot-password | Guest; generic acknowledgement |
| POST | /auth/reset-password | Guest; broker token + confirmed password |
| GET | /auth/me | Authenticated |
| PATCH | /auth/profile | Authenticated; name only |
| POST | /auth/logout | Authenticated; invalidate session |
| POST | /auth/verification-notification | Authenticated; throttled |
| GET | /auth/verify-email/{id}/{hash} | Authenticated, signed and expiring |
| GET/POST | /businesses | Verified; list own/create owned |
| GET/PATCH | /businesses/{id} | Verified active membership; owner/admin for PATCH |
| POST | /businesses/{id}/select | Verified active membership |
| GET | /workspace | Verified; recheck selected membership |

Foreign, nonexistent or revoked memberships return 404, without disclosing business data. Verified status is enforced server-side. Current workspace selection is stored in the session and is never trusted without rechecking membership. No unscoped business listing or arbitrary owner assignment is accepted. Profile edits cannot alter email, verification or roles.

Reference: https://laravel.com/docs/12.x/authentication ; https://laravel.com/docs/12.x/verification ; https://laravel.com/docs/12.x/passwords
