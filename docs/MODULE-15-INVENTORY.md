# Branch inventory API contract

Prefix: `/api/v1/businesses/{business}/branches/{branch}`. All requests need session authentication and verified email. Mutations also need CSRF. Locale negotiation: en/ta/si; private/no-store. Stock/history enforce business membership, permissions, branch assignments/status and catalogue visibility.

| Method | Path | Result |
| --- | --- | --- |
| GET | `/inventory` | 20 variants/page, including virtual Untracked rows; q and stock_status filters |
| GET | `/inventory/{variant}` | Current branch variant/count/version; scoped 404 when inaccessible |
| POST | `/inventory/{variant}/adjustments` | Versioned, reasoned, transactional count/threshold update with retry receipt |
| GET | `/inventory-events` | 20 events/page; optional scoped variant_id; management/assigned-manager only |

Filters: q (100 characters; product/brand/SKU/barcode), stock_status = all, in_stock, low_stock, out_of_stock, untracked, unavailable. low_stock intentionally includes zero-count records. Filters affect the paginated total. Owner/Admin see inactive catalogue records; lower roles see Active catalogue only, in assigned Active branches.

Initial count example:

```json
{
  "request_id": "c9e01f00-6aaa-4a70-936b-8754f96e0111",
  "version": 0,
  "operation": "set",
  "quantity": 12,
  "low_stock_threshold": 3,
  "reason": "Opening physical count"
}
```

The client must generate a fresh UUID for a new intended request and retain it for exact retries. version=0 means no persisted stock row, not a recorded zero count. Missing rows support only set. Persisted versions begin at 1.

| Operation | Required fields, in addition to request_id/version/reason |
| --- | --- |
| set | quantity (absolute), low_stock_threshold |
| increase | quantity (positive amount); threshold prohibited |
| decrease | quantity (positive amount); threshold prohibited |
| threshold | low_stock_threshold; quantity prohibited |

Whole-unit bounds: quantity/threshold 0–1,000,000; add/remove >=1. Result must stay in bounds. Reason 3–500 characters. Only validated fields are assigned. New stock is 201 with event/replayed=false; an exact replay is 200 with the original event/replayed=true. Receipt keys are unique per account/business, bound by payload hash to branch, variant, expected version, operation, quantity, threshold and reason. Same key/different payload returns 409. Current access is still required for a replay. A receipt reports the original result, not necessarily current counts; refetch the item/list afterward.

The event contains before/after quantities and thresholds, delta, resulting stock version, actor ID, operation, reason and product/SKU snapshots. request_id/hash are hidden. History adds current actor name without email. No event update/delete endpoints exist. No-change requests create a zero-delta receipt without changing stock version. Failed/invalid/stale requests write neither stock nor history.

Writes lock business first, recheck access, then lock the stock row and compare versions. This serializes concurrent first writes as well as existing-row adjustments, including with branch/role/catalogue changes made through the supplied modules. Stock and event commit in the same DB transaction. Unique branch/variant index and scoped composite foreign keys protect tenant links. A receipt/audit failure rolls back count/version. HTTP write limiter: 30 per account per minute. Wrong role 403; inaccessible IDs 404; invalid/inactive-branch mutation 422; stale version or mismatched receipt 409; rate limit 429.

New permission keys: inventory.view (all four known roles), inventory.manage (Owner/Admin), inventory.adjust_assigned (Branch Manager). Role capability alone does not grant branch access. Sales Staff cannot mutate or read audit reasons/actors. Manager history excludes currently hidden catalogue variants, including on unfiltered event lists. Platform roles remain separate.

Untracked rows expose quantity/threshold=null, tracked=false, version=0. Tracked rows expose integers. stock_status is derived from Active branch/product/category/variant eligibility first, then tracking, zero, threshold. available requires eligibility, tracked=true and positive count. Thus inactive records can retain positive counts while unavailable. Catalogue versions are independent of inventory versions. No stock copies or default zeros are created by migration/catalogue imports.

Counts/history are retained when branches/items are deactivated. Foreign keys restrict physical branch/variant deletion; existing application workflows use deactivation/archival. No untracking/delete/reset API, scheduler, stock import/export, reservation, automated sale deduction, transfer or notification delivery is added.
