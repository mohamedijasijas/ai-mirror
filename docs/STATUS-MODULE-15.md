# Module 15 delivery

Implemented per-branch variant stock, explicit Untracked state, initial counts, absolute/increase/decrease/threshold operations, reasons, before/after review, low-stock view and availability. Adds stock versions, retry receipts, audit snapshots/history, role/branch controls and en/ta/si UI. Workspace React initialization fix is included. Inventory loads separately from the catalogue.

New suite: 28 backend tests / 241 assertions. Full regression: 225 backend tests / 1347 assertions. Frontend: 42 helper tests. Actual inventory/bulk/catalogue/workspace components rendered in three languages; Vite dev import-order check and production build passed. The main translation/application chunk retains Vite's >500 kB advisory. Real cookie/session/CSRF HTTP checks passed with synthetic data and log mail.

Manual: Windows/MySQL concurrency, interactive browser/mobile/keyboard and visual checks, production deployment. On-screen low-stock alerts only; no email/push/worker. No stock is seeded automatically. Existing catalogue, media and CSV workflows retain their own data/version semantics.

Next Module 16: Plans & entitlements.
