# Module 17 delivery

Implemented zero-initialized business credit wallets, append-only application ledger, available/held accounting, idempotent operator grants/removals, reservation/start/charge/release/refund lifecycle, pending-only expiry cleanup and read-only reconciliation. Owner/Admin read UI and all labels support en/ta/si. Shop accounts have no credit mutation route; local simulator cannot run in production or settle real try_on holds.

New suite: 35 tests / 207 assertions. Full backend regression: 289 tests / 1708 assertions. Frontend 52 helper tests; actual wallet/balance/reservation and prior components rendered in three languages. Vite dev-order check and production build passed; application/translation bundle retains its >500 kB advisory. HTTP/CLI smoke checks covered persisted balances, retries, read scope, absent mutation routes, Tamil errors, reconciliation and revocation. Synthetic units and log mail; no AI/payment calls.

Manual: Windows/MySQL concurrency, browser/mobile/keyboard/visual behavior and production deployment. Processing holds require confirmed outcomes and never auto-release solely by time. Plans and credits remain independent. No real payments, automatic allotment or AI generation. Next Module 18: Private media & consent.
