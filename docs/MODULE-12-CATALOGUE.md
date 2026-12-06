# Catalogue implementation

Three business-scoped tables: catalogue_categories, catalogue_products and catalogue_variants. UUID IDs, business-qualified category/product foreign keys, decimal(12,2) prices, unique business/category-code and business/SKU/barcode indexes. Blank barcode is null. Variant rows retain stable identifiers and are deactivated rather than deleted. Product status is draft/active/archived; category/variant status is active/inactive.

New catalogue.view permission goes to the four existing workspace roles. catalogue.manage goes only to Owner/Admin. WorkspaceAccess continues to scope the business and enforce current membership. Staff product queries include product status/category status constraints and active-variant-only searches. Hidden product IDs return 404. Read views never claim branch stock availability.

All catalogue writes serialize on the business row and recheck permissions inside the transaction. Category/product version checks prevent stale edits. Variant writes increment the product version and enforce active-product invariants. Invalid initial variants roll back the product transaction. Validated field allowlists keep tenant, owner, model IDs and unsupported fields out of mass assignment. Schema-level composite keys also reject cross-business associations.

API prefix /api/v1/businesses/{business}/catalogue:
- GET/POST /categories
- PATCH /categories/{category}
- GET/POST /products
- GET/PATCH /products/{product}
- POST /products/{product}/variants
- PATCH /products/{product}/variants/{variant}

Product creation accepts name, category_id, description, brand, garment_type, audience, status and one initial variant object. Product updates accept the product fields and version. Variant creates/updates accept sku, barcode, size, colour, price, status and the current parent product version. Category updates require its own version. Category/product lists support q/status/page; product lists also support category_id.

The React catalogue dialog provides searchable/paginated category selection, product/category editors, a separate variant form, prices formatted in the selected locale and the business currency, version conflict recovery, three-language interface text and preserved business content. Updates use the current business card's permissions. The existing owner role badge is now translated explicitly.

Images/AI reference media (13), import/export (14), branch stock (15), entitlements (16), AI processing and checkout/billing remain separate modules. No new third-party packages, demo records or media are installed.
