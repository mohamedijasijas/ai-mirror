# Product image implementation

catalogue_images stores tenant/product/optional variant association, private normalized image/thumbnail paths and MIME/dimensions/bytes, immutable gallery/ai_reference purpose, view/description/order, nullable unique cover slot, review state/note/reviewer/time and soft-deletion time. Composite keys enforce business/product and business/product/variant relationships. A nullable unique business/product/cover_slot index allows one explicit cover while leaving non-covers null. Removal clears the cover slot before soft deletion.

GarmentImage checks limits before decoding with GD, applies JPEG EXIF orientation, re-encodes JPEG/PNG/WebP and returns normalized bytes only. Images are written to a UUID path on the private local disk, with cleanup after failed database/storage writes. Metadata/comments and uploaded filenames are not retained. PHP GD and EXIF are required; unsupported processing returns an actionable 503.

ProductImageController rechecks management permission and locks the business/product before every write, using the current product version. Review decisions capture the actor/time. Changed approved reference view/variant resets review. Gallery/read/file queries enforce current product/category/variant/membership visibility. AI references and review metadata remain management-only. Cards/gallery use a generated thumbnail (maximum 480px edge); the viewer uses the larger normalized image. Both derivatives share the authorization checks. File responses are no-store/private and nosniff with explicit image MIME types; URLs never expose filesystem paths.

Catalogue detail responses now include images and, for management only, reviewed_reference_count. Product cards receive a cover_image object. Cover selection is batched for the page rather than issuing one query per product. Staff fallback cover selection excludes inactive variants. Product images have their own normalized file; deleting an image does not alter product prices, variants or stock.

Routes under /api/v1/businesses/{business}/catalogue/products/{product}:
- POST /images — multipart image, version, purpose, view_angle, optional variant_id/alt_text
- PATCH /images/{image} — version, nullable variant_id/alt_text, view_angle, make_cover; references additionally review_status/review_note
- PUT /images/order — version, purpose and the complete ordered image_ids for that purpose
- DELETE /images/{image} — version
- GET /images/{image}/file — authenticated bytes; add ?thumbnail=1 for the smaller derivative, with current visibility checks

Gallery/reference limits are 12/6. Uploaded input is at most 5 MB, 256–4096 pixels per side and at most 8 MP; normalized output is at most 8 MB. Reference review requires 512 pixels per side. These are this module's internal limits, not an external provider specification. A separate 30 writes/minute/user rate limiter applies.

The purge command retries pending soft-deleted image and thumbnail byte cleanup. Optional orphan cleanup restricts itself to generated catalogue-images UUID paths, DB-unreferenced files and a 24-hour age threshold. It is not scheduled automatically. The React UI supports preview, variant association, cover, complete-list ordering, a native dialog viewer, review and deletion confirmation, with en/ta/si controls. Catalogue code is lazy loaded and its modal is centered.

Provider processing, automatic garment/face/quality detection, background removal, image editing, branch stock and customer result media remain separate work. Manual Reviewed status does not activate AI generation.
