# Changelog

## 1.01.00 — 2026-11-30

Optional per-market product-name policies, conservative Unicode normalization and EAN-13 checksum validation. Add explicitly approved module-owned name overrides, universal previewed CSV proposals and private bounded-memory duplicate diagnostics atomically associated with snapshots. Preserve legacy name-policy defaults, stable IDs, stock/price/delivery, cron, multishop and public read-only feed paths. PRODUCT synchronization requires its separate opt-in switch. No native catalog corrections or automatic EAN repair.

### Earlier unpublished 1.01.00 source work

Persistent SK/CZ feeds, native market contexts, secure storage and scheduled generation. Current working tree also includes newer four-tab/flat-storage/controller/Manual corrections; these are preserved.

### Terminal name cleanup — 1.01.00

The optional name-normalization switch removes any trailing sequence of whitespace, periods, commas, semicolons and colons, including mixed suffixes and final abbreviation periods (lit. → lit). Interior punctuation, decimals and model codes remain unchanged. Cleanup runs again after the 200-character title limit. Disabled normalization retains legacy formatting. The normalized-policy fingerprint is revised, requiring regeneration after this update. PRODUCT follows the cleaned PRODUCTNAME only with its existing synchronization switch. No catalog values or ITEM_ID/URL change.

### Content and exclusions — 1.01.00

Add configurable OEM fallback, explicit valid-EAN inclusion policy, smart/native description choices, official SK/CZ category mapping and source-bound verified feed-only values. Add private snapshot-associated exclusion CSV downloads and duplicate-EAN diagnostics. Simplify custom-name controls, keep four native settings tabs and document all new settings/actions in 28 languages. No native catalog mutations or automatic CPC bids.

### Native shipping prices — 1.01.00

Add shop/market carrier-reference mapping to official Heureka DELIVERY_ID, native anonymous offer quotes, delivery eligibility, destination tax/currency, duplicate-code minimum prices and optional verified COD surcharges. Omit unavailable COD and failed quotes; record private shipping diagnostics. Preserve default shipping-off behavior and existing fingerprints until shipping configuration changes. Extend detailed Manual and administration translations across28 languages.

### PARAM Features and PRODUCT-only cleanup — 1.01.00

Read product Features in200-product batches with explicit shop/market-language associations; merge standard/custom/multiple values with combination attributes, deduplicate exact pairs and prefer variant values on name conflicts. Add deterministic PRODUCT-only decoration/HTML/entity/whitespace/XML cleanup with technical-symbol preservation, empty-result fallback and private review diagnostics. Preserve PRODUCTNAME, approvals, item identities and native catalog data. Add read-only audit CSV tooling and new export fingerprint requiring regeneration. Update the existing detailed Manual purpose in28languages; add no settings or tabs.

### Last published feed availability

Keep each enabled market's last successfully published XML downloadable when the export fingerprint changes, during regeneration and after generation/publication failure. Preserve fingerprint metadata, shop/market/path checks and XML integrity validation. Retry the current manifest once when publication cleanup races with opening the old snapshot. Preserve503 for missing/corrupt snapshots and404 for disabled feeds. Verify changed XML returns200 to an old ETag and304 to its current ETag.
