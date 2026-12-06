# Module 17 — Credit reservation expiry fix

For the existing AI Mirror Module 17 installation. No frontend changes.

## Why this patch is needed

The original migration declares expires_at as the first non-null TIMESTAMP in credit_reservations. MySQL/MariaDB with legacy implicit timestamp defaults can add DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP. Updating status can then overwrite the deadline with the database server's current time. A different server timezone can make the jump look even larger.

The reported output is consistent with this behavior. Confirm the old column's Extra value with SHOW COLUMNS if you need to establish the exact local server cause.

This migration changes only expires_at to a non-null DATETIME on MySQL/MariaDB. Laravel continues writing explicit deadline values. Other drivers are unchanged. Existing values are retained as seen by the migration connection; old overwritten deadlines cannot be reconstructed reliably and are not guessed. Credits, wallet versions, reservations, and ledger rows are not reset. A completed refunded reservation needs no financial repair.

## 1. Install

Stop the local API server while migrating. Back up ai_mirror through phpMyAdmin, then copy this ZIP's apps folder into:

    C:\Users\ijasi\Desktop\ai-mirror

The two new files go under apps/api/database/migrations and apps/api/tests/Feature/Mirror. Keep all existing files, including the original Module 17 migration.

Run in Command Prompt:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\api
php artisan config:clear
php artisan migrate
php artisan optimize:clear
php artisan test --filter=CreditReservationExpiryTest
php artisan test --filter=CreditWalletTest
php artisan mirror:credits:audit 01a19b65-4071-73f9-80b6-88574d562f12
```

Expect the new migration to run, 3 expiry tests and 35 credit tests to pass. The migration alone should leave your observed wallet at available 50, reserved 0, version 7 (unless other transactions have occurred).

Do NOT run migrate:fresh or reset the database. No Composer/npm update or frontend build is needed.

## 2. Verify your actual MySQL schema

In phpMyAdmin select ai_mirror and run:

```sql
SHOW COLUMNS FROM credit_reservations LIKE 'expires_at';
```

Type should be datetime, Null should be NO, and Extra should not contain on update CURRENT_TIMESTAMP.

## 3. Verify a fresh reservation on Windows/MySQL

Restart your normal API server. Generate a new reservation (this key is for one new test only):

```bat
php artisan mirror:credits:simulate 01a19b65-4071-73f9-80b6-88574d562f12 reserve --amount=3 --key=1f9b14a8-fd1c-4bad-924a-6ce0a49110ca --operator="Mohamed Ijas" --reason="Expiry fix verification"
```

Record the returned reservation.id and expires_at. The reservation ID is NOT the business ID. Within 15 minutes run start with that returned reservation ID, then capture and refund using the same ID, following the Module 17 guide. Each command must succeed before continuing. expires_at must stay exactly equal to the value returned by reserve across all three operations.

Audit again. With no other transactions, expect available 50, reserved 0, version 11 and consistent true. Do not grant additional credits for this test. If you repeat the full test, use a new operation key; reusing a key returns its original reservation.

If a new test reservation expires before start, release it with the Module 17 release-expired command and use a new key. Do not try to capture an expired/released reservation.

## Validation performed for this patch

- 3 new tests / 18 assertions: fixed deadlines across lifecycle/retries; existing data unchanged on SQLite; actual migration compiles to MySQL DATETIME NOT NULL without automatic timestamp modifiers.
- Full Laravel suite: 294 tests / 1728 assertions passed on isolated SQLite.
- Windows/XAMPP MySQL schema conversion and manual lifecycle require the checks above; no live MySQL server was available in the patch test environment.

Rollback converts the column back to an explicitly nullable TIMESTAMP without implicit automatic updates. Forward migration is recommended; it does not repair historical deadlines.
