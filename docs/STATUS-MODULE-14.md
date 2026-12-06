# Module 14 delivery

Implemented CSV category/product/variant templates, protected exports and filter export, strict UTF-8 parser, validated preview with row errors, atomic apply/replay, optimistic snapshot conflicts, creator-private history, expiration/cleanup, bounded retention and English/Tamil/Sinhala UI. No records are auto-imported or deleted during installation. Staff roles remain read-only and cannot use transfers.

New suite: 33 backend tests / 253 assertions. Full regression: 197 backend tests / 1106 assertions. Frontend: 35 helper tests; actual bulk/image/catalogue/workspace components rendered in three languages. Production build succeeded (translation/application chunk has Vite's >500 kB advisory). Real HTTP cookie/CSRF multipart and download checks passed. The suite includes a full 500-row transaction, malformed/binary CSV, rollback injection, expiration, limits, permissions, stale data, ID/currency validation and no-op roundtrip.

Manual: Windows/MySQL concurrency, Excel UTF-8 roundtrip, visual/mobile and keyboard/browser downloads. Source validation used PHP 8.3/SQLite and Node. No production deployment or provider calls. Next: Module 15 — Branch stock & availability.
