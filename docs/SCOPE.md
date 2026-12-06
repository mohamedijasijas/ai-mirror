# AI Mirror — scope draft v0.1

## Goal
A subscription-based multi-tenant virtual try-on platform sold to clothing businesses. One business owns its branches, staff, products, devices, subscription and credits. Customers can use guest sessions and download generated looks.

## In scope
- Platform website, Super Admin, shop dashboard, staff workspace, portrait kiosk, customer mobile web.
- Email-verified staff accounts, business membership, branch permissions, device pairing.
- Products, variants, reference images, import/export, manual stock, recommendations.
- Consent, private photos, queued AI, comparison, favourites, branded downloads, expiring QR links, sharing and deletion.
- Reservations with transactional stock holds and expiry; manual purchase confirmations.
- Plans, monthly/annual subscriptions, entitlements, prepaid credits, invoices and spending controls.
- Tamil, Sinhala and English product interfaces; notifications, analytics, support, backup and monitoring.

## Deferred
External shop website widgets/product sync and external POS integrations. Manual inventory and purchase tracking remain in scope.

## Decisions already made
- React + Tailwind web; Laravel 12 API; MySQL production database.
- Responsive web first. A physical mirror requires separately sourced camera/display hardware; this code cannot turn glass into a display.
- Photo-based asynchronous generation first. A live moving AR overlay is not part of this architecture.
- Real provider selection follows measured category validation. Saree support is unconfirmed until tested.
- Customers can download without a mandatory account. Saved looks require opt-in.
- Credit reserve → capture on success, release on failure. Provider spend is separately recorded.
- Photos are private; default result access lasts 24 hours, configurable within platform limits. Saved looks have a separate consent/retention policy.
- Generated previews cannot guarantee exact garment fit, size, drape or identity preservation.

## Release acceptance gates
1. Shop A cannot read/write Shop B records, photos or jobs, including forged identifiers and queued work.
2. Concurrent requests never overspend a credit wallet; duplicate callbacks never double charge.
3. Failed or cancelled work releases reserved credits; timeout reconciliation handles late provider results.
4. Photos require consent, expire, can be deleted, and never appear to the next kiosk user.
5. Reservations do not oversell under concurrent confirmations; cancellation/expiry releases holds once.
6. Payment activation follows verified provider events; returns to a success page alone do not activate a plan.
7. Downloads are not sales. Conversion uses manually confirmed session-linked purchases.
8. Each supported garment category passes documented real-world AI review before it is advertised.
9. Mobile/kiosk flows, keyboard interaction and all three product languages are validated.

## Open decisions before commercial implementation
Working brand name is AI Mirror. Confirm initial garment categories, pilot shops, provider budget/currency, payment gateway merchant eligibility and hardware dimensions. These do not block the local source foundation.
