# Comparison Shopping Product Feed

Generate separate product XML feeds for Heureka.sk and Heureka.cz with category mapping and scheduled updates.

Persistent product XML feeds for **Heureka.sk and Heureka.cz**, with independent market languages, stock and backorder controls, delivery estimates and secure scheduled generation.

| Module | Details |
| --- | --- |
| Technical name | `jooim_heureka_xmlfeed` |
| Version | `1.01.00` |
| Platforms | PrestaShop 8.x and 9.x; verify your exact core/PHP/theme combination on staging |
| Publisher | JOO INTERNET MEDIA LTD |
| Dependencies | Native PrestaShop APIs, PHP XMLReader/libxml; no external feed service or tracking module required |

## Feed content controls

Configure SK/CZ independently: missing-brand fallback (default **OEM**), export with/without valid EAN, native short/full/smart descriptions, official category mapping and optional exclusions. OEM is a configurable placeholder, not a verified manufacturer. Category names never become brands. All changes affect XML only.

In **Export and storage**, download the snapshot-specific **excluded products CSV** with item IDs and reasons, independently of quality diagnostics. Search official SK/CZ category paths or manage verified feed-only category/description/EAN/brand values with previewed CSV import/export. Custom names are optional, collapsed and described step by step in **Manual**. New settings and detailed explanations are translated into all 28 supported languages. Save settings and regenerate after changes.

## Optional product data quality

Legacy names and 13-digit EAN formatting remain the default. Configure SK/CZ independently in **Products and availability**: legacy, product-only, all-attribute, selected-group or approved custom names; optional Unicode normalization, EAN-13 check digits and duplicate-name diagnostics. No native products, stock or prices are changed. No supplier feed is needed. With the default EAN-optional policy, invalid EAN is omitted without excluding the product; duplicate names are reported without fake suffixes or suppression. Checksum validity does not prove a code belongs to a product, and incorrect EAN cannot be reliably repaired from its checksum.

Name policies select **PRODUCTNAME**. **PRODUCT** starts from the legacy source unless **Use optimized name in PRODUCT** selects the optimized source; mandatory PRODUCT-only cleanup then removes clear decoration, HTML/entities, excess whitespace and XML controls. PRODUCTNAME and stored approvals remain unchanged. Uncertain technical symbols are retained for review. Check diagnostics if cleanup prevents exact PRODUCTNAME containment. **PARAM** merges native Features and combination attributes independently of name policies. Unknown product characteristics are never invented.

In **Export and storage**, manage module-owned name mappings, propose/edit/approve/disable/remove names and download mappings or snapshot-specific private diagnostics. Mappings are bound to shop, market, language, product and combination (zero for simple products). Changes to source references, EAN, name or actual attributes invalidate an approval. Editing and imports create proposals and never automatically approve them. Save settings first; regenerate after changing quality policies or mappings.

Universal CSV required columns: `id_product,id_product_attribute,id_shop,id_lang,market,override_name`. Optional columns: `reference,combination_reference,ean,approval_status,name_encoding`. Choose comma, semicolon or tab explicitly. UTF-8 BOM is accepted. Preview all rows before importing; missing/cross-shop identities, invalid names and duplicate keys are rejected. Defaults: 500 rows and 2 MiB, configurable within 1–5000 rows and 1 KiB–10 MiB, subject to server upload limits. Signed previews expire after 15 minutes and mapping revisions invalidate old previews. Exports neutralize spreadsheet formulas; preserve `name_encoding` to restore names exactly. Imported rows always need approval again.

Quality reports belong to the last successful XML snapshot and contain invalid EAN, duplicate items/groups and ignored/stale mappings, with identities, references, final names, attributes and technical reason codes. They are generated only during authorized generation, never on public downloads. Downloads require module-edit permission, POST/CSRF and selected-shop binding. Existing server deny rules for the export directory remain required. Reports are pruned after a one-day grace period on later successful generation; failed publication preserves the previous valid manifest.

Upgrades create only the module mapping table and schema-2 JSON defaults, preserve settings/tokens/snapshots and are idempotent. Uninstall retains module data. Mapping mutations require InnoDB for both module mappings and the native configuration table. Back up code, shop JSON, mappings and protected snapshot files; rolling back older code requires restoring its matching configuration and snapshots because schema 2 is not readable by old code. Validate installation, generation and provider acceptance on your exact staging environment before production.

## Product Features and safe PRODUCT cleanup

Assigned PrestaShop Features now export automatically as PARAM alongside combination attributes. Values use the export market language and selected-shop associations. Empty or untranslated names/values are omitted; multiple distinct values are preserved and identical pairs deduplicated. A combination's nonempty value wins a conflict with a product Feature of the same name. Feature reads are batched by200 products and add no query per variant.

PRODUCT-only cleanup preserves technical values such as M8×40, 1/2", PH2/PZ2, SDS+, 3x7 and 4*4. Ambiguous symbols remain for manual review rather than losing product meaning. Use the read-only developer audit `php tools/audit-product-names.php --input=local-feed.xml --output=new-audit.csv` for before/after evidence. It does not modify a database. Products without native Features or combination attributes can still legitimately lack PARAM.

**Regenerate all enabled feeds after installing this candidate:** the XML fingerprint changes even though the module remains1.01.00. Feed URLs, cron URLs and tokens stay valid. Regenerate to publish the new export format; the last valid published snapshot stays downloadable until its replacement is published.

## Features

- Separate Heureka.sk and Heureka.cz exports: active shop language per market, EUR for Slovakia and CZK for Czechia.
- Stock-only exports by default; optional backorders follow native ordering permission and an explicit delivery estimate.
- Individual combinations, stable product identifiers, public native prices and shop tax rules.
- Streamed XML generation, bounded product queries, shop locks and atomic publication. Failed generation preserves the previous valid snapshot.
- Manual generation per market or for all enabled markets; authenticated hosting cron with token rotation.
- Public, tokenless feed downloads with ETag and HEAD support. Downloads never generate the catalog. A changed export fingerprint requests regeneration but does not block the last published snapshot. Missing or damaged snapshots return503; disabled feeds/markets return404.
- Shop-specific configuration, storage, credentials and diagnostics; native multilingual administration.
- Existing product-page delivery information, Joobox support, manual GitHub update checks and shared footer attribution.

## Installation and upgrade

1. Back up the shop and test on staging.
2. Download the **installation ZIP** and `.zip.sha256` from approved release assets. Verify with `shasum -a 256 -c jooim_heureka_xmlfeed-1.01.00.zip.sha256`.
3. Upload the installation ZIP through PrestaShop Module Manager. It must contain one `jooim_heureka_xmlfeed/` root.
4. Install or run the native module upgrade, then select a **single shop** in Back Office.
5. Configure and save the markets; protect the storage directory as described below; explicitly generate the feeds before submitting their URLs to Heureka.

Do not install GitHub’s automatic **Source code ZIP**. Version 1.01.00 does not overwrite the existing v1.00.00 tag or release.

The previous `JOOHEUREKA_DAYS` value migrates to the in-stock delivery setting, including an explicit zero or an intentionally empty value. Other feed settings default conservatively: stock-only on, backorders off and cron off. The old URL remains available as a selected-market alias, but **must have a completed export after upgrading**; requests no longer generate XML dynamically. Uninstalling preserves settings and generated files for deliberate recovery or manual cleanup.

## Configuration

Administration follows Support → Updates → Settings. The module heading contains its icon, name and version; four accessible tabs show only their associated settings.

| Section | What to configure |
| --- | --- |
| General settings | Publication, SK/CZ market switches and languages, original URL market |
| Products and availability | Stock-only and backorders, with both delivery estimates side by side |
| Export and storage | Directory, manual generation, public URLs and per-market diagnostics |
| Cron and security | Scheduled generation switch, private URL, copy and token rotation |

One Save button persists settings across all tabs. Generation and token rotation use separate authorized forms. Tabs support arrow keys, Home/End and retain the selected tab after submission. Assets use content-based revisions so same-version updates request fresh CSS/JavaScript; initialization supports DOM-ready and AJAX insertion. If JavaScript is unavailable, each tab link reloads the selected section through its server URL.

**Enable Heureka XML Feed** controls generation and publication independently of the native PrestaShop module status. When off, public downloads, manual generation and cron are blocked; configuration and files remain. Native module deactivation also blocks generation/publication. The feed switch leaves the separate product-page delivery hook active.

Activate the required currency for each shop in PrestaShop. Exchange rates and taxes remain controlled by PrestaShop; this module does not update rates. Public pricing uses an anonymous customer/cart, the selected market currency/language and the shop’s default country/tax rules. It restores the previous context after generation. Verify prices against your shop’s public offers, especially with custom pricing or tax modules.

### Availability and delivery

Only active, shop-associated, orderable, catalog-visible, new physical products with a positive price and an image qualify. Combinations are checked individually. Missing descriptions fall back to the product title; missing images exclude the offer.

With stock management enabled, stock must meet the product/combination minimum order quantity. With stock management disabled, native availability is treated as available. Backorders are included only when **stock-only is off**, **backorders are on**, native PrestaShop permits ordering and the configured backorder estimate is positive. Unknown/non-orderable offers are excluded.

In-stock delivery defaults to **0**, meaning in stock. An intentionally empty in-stock setting omits `DELIVERY_DATE`; it is distinct from zero. Backorder delivery defaults to **7 days** and must be at least one day when enabled. Whole days are limited to 0–365. The module does not invent calendar preorder dates. Product-page estimates use the same availability policy; theme combination updates require staging verification.

### Shipping prices (DELIVERY)

In **Products and availability → Shipping prices for Heureka**, map your active shop carriers to official Heureka codes for SK/CZ, then enable shipping export, save and regenerate. Native PrestaShop shipping rules calculate the eligible offer’s price, including variant weight, minimum order quantity, ranges, free-shipping thresholds, handling, product shipping surcharges, currency and destination tax. Repeated codes produce one entry with the lowest available prepaid and COD totals. DELIVERY takes priority over shipping prices in Heureka administration.

Leave **COD surcharge including tax** empty when COD is unavailable, enter zero when it costs the same as prepaid shipping, or enter the verified surcharge in the market currency. The module adds the native shipping price. Payment-module fees have no universal native API. Quotes use the market country without a customer address; verify postcode/state-dependent rates and external carrier modules against checkout. Failed quotes are omitted and recorded in the private quality CSV. Detailed guidance for every setting is available in **Manual** in all28 supported languages.

### Storage and public URLs

Use a relative path such as `jooimxml/jooim_heureka_xmlfeed` or `exports/heureka`. Absolute paths, traversal, backslashes, empty segments, protected application directories and symlinks are rejected. Files are written directly into the selected directory, with no automatically created child directories. Shop IDs in filenames isolate multishop exports: `shop-1-heureka-sk-{hash}.xml` and `shop-1-heureka-sk.json`. Existing settings are retained; previously generated nested snapshots remain readable until a new flat export is generated. Snapshots have deterministic content-hash names and an atomically replaced per-market manifest; public download filenames remain `heureka-sk.xml` and `heureka-cz.xml`.

In Export and storage, Heureka.sk and Heureka.cz appear in full-width cards, one below the other. Copy each complete public URL using its copy icon. Disabled markets hide their language, generation controls, URLs and diagnostics across all tabs; their enable switches remain available in General. Save market changes before generating. The original-URL selector is shown only when both markets are enabled; saving with one enabled market assigns that market automatically. Copy the exact shop/language/domain URLs from Back Office. Typical routes are:

```text
https://shop.example/module/jooim_heureka_xmlfeed/feed?market=sk
https://shop.example/module/jooim_heureka_xmlfeed/feed?market=cz
https://shop.example/module/jooim_heureka_xmlfeed/feed
```

The last route is the original URL alias. Friendly URLs, virtual shop paths and language prefixes may differ. Do not add `id_shop`; the domain/path resolves the shop. Public feeds do not require the cron token.

A failed export retains and serves the previous valid snapshot **for the same configuration**. Changing language, currency, availability or delivery settings requires regeneration; an incompatible old snapshot is unavailable. Catalog/price/stock changes become public on the next successful generation. Re-enabling the same configuration can reuse its valid file.

### Required web-server protection

Only the module controller should expose XML. The module creates restrictive directories/files, Apache deny rules and an index guard inside the module export directory. **`.htaccess` does not protect Nginx.** Before generation, have the server administrator deny direct access to the configured export root on every shop domain. For the default path, adapt these examples to your actual document root and virtual shop prefix:

```nginx
location ^~ /jooimxml/jooim_heureka_xmlfeed/ { deny all; }
```

For Apache, enable the supplied access rules or set `Require all denied` in the server’s directory configuration. For IIS, configure a request-filtering hidden segment for `jooimxml` (adapt to the actual path). Check that a direct snapshot, manifest, temporary file and directory listing all return 403/404 while the controller returns valid XML. Custom server/proxy configuration is not changed automatically.

## Manual and scheduled generation

Save settings first, then use **Generate Heureka.sk feed**, **Generate Heureka.cz feed** or **Generate all enabled feeds**. Results show the latest attempt status/duration/error and the last successful file’s time, item count, filename and size. Authorized employees need module configuration/edit permission for the selected shop; actions use native CSRF and shop binding.

Generation runs synchronously. For large catalogs use a hosting scheduler with sufficient PHP/web-server execution limits. Streaming bounds catalog collection and XML memory, but native PrestaShop caches and individual products with many combinations still require realistic load tests. No server cron job or background queue is installed automatically; no standalone CLI entry point is supplied.

1. Enable scheduled generation and save.
2. Copy the **private cron URL** in Cron and security.
3. Configure an HTTPS GET request in the hosting scheduler; start with an hourly schedule appropriate to your stock update frequency.
4. Require a successful HTTP response and check the returned market statuses and Back Office diagnostics.

The URL contains a shop-specific random 256-bit token. Keep it out of public feeds, analytics, screenshots and access logs. Configure query-string redaction on your scheduler/server where possible. Regenerating the token immediately invalidates the old URL; update the scheduler. Overlapping jobs return a conflict and cannot corrupt the published snapshot. Scheduled requests generate all enabled markets for the resolved shop only.

## Heureka compatibility and integrations

The module emits `SHOP`/`SHOPITEM`, product names/descriptions, URL, image, `PRICE_VAT`, category path, manufacturer, valid-length EAN, parameters and applicable `DELIVERY_DATE`. Category paths come from the shop; matching against Heureka’s catalog remains a merchant validation step. Arbitrary `ITEMGROUP_ID` grouping is omitted because Heureka limits it to suitable fashion size variants. A separate real-time availability feed remains outside this module’s scope.

`ITEM_ID` is the product ID for a simple product (`123`) or product ID plus combination ID separated by a hyphen (`123-456`). Configure the independent `jooim_heureka_conversion` module to use the same convention. The feed module neither requires it nor sends conversion events.

Verify offers against the official [Heureka.sk XML specification](https://sluzby.heureka.sk/napoveda/xml-feed/) and [Heureka.cz XML specification](https://sluzby.heureka.cz/napoveda/xml-feed/), then submit the generated URL in the merchant account. XML well-formedness tests do not certify merchant acceptance.

## Languages

English is the source language. Bundled catalogs cover French, German, Polish, Czech, Slovak, Spanish, Italian, Portuguese, Dutch, Luxembourgish, Danish, Swedish, Norwegian (nb/no), Finnish, Ukrainian, Bulgarian, Croatian, Estonian, Greek, Hungarian, Irish, Latvian, Lithuanian, Maltese, Romanian and Slovenian. Belgian shops use their installed French/Dutch/German language; Canadian shops English/French. All 236 current operational source texts have catalog entries in all 28 bundled catalogs; UTF-8 and placeholders are checked. Native-speaker review is still recommended. Use PrestaShop’s native module translations for merchant wording.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Feed unavailable | Native module/feed/market enabled; generate after saving; correct shop URL; active market currency/language; file permissions |
| Empty feed | Product activity, visibility, purchasing permission, stock minimum, eligible backorder policy, price and images |
| Generation failed | Market diagnostics, storage permissions, PHP limits and XMLReader extension; last valid file is retained |
| Cron rejected | Scheduled generation on, HTTPS URL for the correct shop, current token and no overlapping job |
| Unexpected prices | Market currency and exchange rate, shop default country/VAT, anonymous public pricing and third-party price overrides |
| Old stock/prices | Timestamp of the last successful generation and scheduler results |

Never share private cron URLs or unredacted server diagnostics. The module’s public errors intentionally contain no internal paths or credentials.

## Development and release checks

```sh
php tests/feed.php
php tests/catalog.php
php tests/parameters.php
php tests/product-names.php
python3 tests/product-name-audit.py
php tests/shipping.php
php tests/module.php
php tests/persistence.php
php tests/portfolio-ui.php
python3 tests/controllers.py
python3 tools/build-translations.py --check
python3 tools/build-candidate.py --candidate
```

Tests use doubles and temporary filesystem fixtures, including atomic failure recovery and a 25,000-item stream. Run PHP lint and inspect the package before distribution. Real PrestaShop 8/9, themes, multishop domains, VAT/currencies, server access rules and Heureka acceptance require staging checks. Internal `docs/`, `AGENTS.md` and `dist/` stay local and are excluded from Git and installation ZIPs.

## License and support

See [LICENSE](LICENSE): **Joobox Module License 1.0**, a custom MIT-derived license requiring the shared frontend attribution link to [joobox.eu](https://joobox.eu/). It is not the standard MIT License. Multiple JOObox modules share one attribution link. A generic theme, hosting or PrestaShop link to joobox.eu does not replace the explicit module credit.

This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.

[Get Joobox support](https://support.joobox.eu) · [GitHub repository](https://github.com/JOO-INTERNET-MEDIA-LTD/jooim_heureka_xmlfeed)

### Terminal name cleanup — 1.01.00

The optional name-normalization switch removes any trailing sequence of whitespace, periods, commas, semicolons and colons, including mixed suffixes and final abbreviation periods (lit. → lit). Interior punctuation, decimals and model codes remain unchanged. Cleanup runs again after the 200-character title limit. Disabled normalization retains legacy formatting. The normalized-policy fingerprint is revised, requiring regeneration after this update. PRODUCT follows the cleaned PRODUCTNAME only with its existing synchronization switch. No catalog values or ITEM_ID/URL change.
