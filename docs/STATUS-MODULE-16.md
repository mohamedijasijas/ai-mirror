# Module 16 delivery

Implemented configurable Development/Starter/Growth/Scale entitlements, finite trial/period checks, fail-closed effective status, branch/product caps, reserved staff seats, gated CSV/inventory/reference uploads, usage UI and plan audit history. Assign/show are trusted CLI-only; shop accounts have no public upgrade endpoint. Existing data/recovery access is retained. Inventory header height fix included.

New suite 29 tests / 154 assertions. Full backend regression 254 tests / 1501 assertions. Frontend 47 helper tests; actual plan/usage/inventory/catalogue/workspace components rendered in en/ta/si. Vite dev-order check and production build passed; main translation/application chunk retains its >500 kB advisory. Real HTTP/CLI checks covered caps/reservations, gates, language, staff denial, assignment version conflict and retained reads after pause. Data synthetic; mail transport log only.

Manual Windows/MySQL concurrency, interactive browser/mobile/visual checks and production deployment remain. No payment collection, recurring billing, credits or provider processing. Development access is local/testing only. Default limits are editable implementation choices, with no prices. Next Module 17: Credit wallet & ledger.
