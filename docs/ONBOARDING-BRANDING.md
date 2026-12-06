# Business onboarding and branding

## Current behavior
The businesses table contains contact details, brand colours, customer language preference, a private logo reference, a version counter, brand review time and business setup confirmation time. Existing businesses are preserved. Read routes require an active valid workspace membership; writes require settings.update (Owner/Admin), with authority rechecked after a business row lock.

## API (prefix /api/v1)

| Method | Path | Behavior |
|---|---|---|
| GET | /businesses/{business}/branding | Setup fields, country options, permissions and computed progress |
| PATCH | /businesses/{business}/branding | Validate/save contact and brand preferences; requires version |
| POST | /businesses/{business}/branding/complete | Confirm valid business setup; requires version |
| GET | /businesses/{business}/branding/logo | Membership-protected image response, no-store/nosniff |
| POST | /businesses/{business}/branding/logo | Multipart logo plus version |
| DELETE | /businesses/{business}/branding/logo | Remove logo; requires version |

All mutations retain web session/CSRF protection and no-store response handling. The multipart helper lets the browser generate its own Content-Type boundary. No storage path is accepted from client input. Raster content type, extension, dimensions and size are checked; filenames are generated on the server. Raw storage paths are hidden. Logos remain on the local private disk and are never served through a public symlink.

## Setup checklist
Three equally weighted checks: complete required business contact fields; saved/reviewed branding preferences; explicit setup confirmation. Logo, address and website are optional. Confirmation does not create a subscription, activate AI or claim the entire shop is launch-ready. Actual detail/logo changes clear confirmation; unchanged detail saves preserve it. Logo uploads preserve the current form in the UI and use the new server version for subsequent saves.

## Conflict handling
Every setup mutation validates the expected version under a transaction and business row lock. A stale form returns 409 before overwriting data or storing a logo. The legacy business settings endpoint increments the same version for actual changes, so it also invalidates stale branding forms. Member mutations use the same owning business lock and their own membership version counter.

Logo uploads create a new private object, commit its path in the database and then remove the old object. Failed database writes attempt to clean the new object. A process crash or filesystem failure can leave an unreferenced file; future operations cleanup should reconcile such objects. No public customer media pipeline is implemented by this logo module.

## Presentation
Saved logo/primary colour appear on workspace cards. The setup dialog previews primary/accent colours with dynamically chosen black/white foreground text. This helper is tested; a complete accessibility audit has not been performed. User-selected branding does not override the platform shell. Preferred language is stored, with actual translations deferred to Module 11.

Country data is generated from pycountry ISO 3166-1 entries and stored as static configuration; no Python or pycountry installation is required on the user's machine. No business contact-email verification is implied: account verification and a business contact address are separate concepts.

References: https://laravel.com/docs/12.x/validation and https://laravel.com/docs/12.x/filesystem
