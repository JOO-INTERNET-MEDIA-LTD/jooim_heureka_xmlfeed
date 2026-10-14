# Heureka XML feed for PrestaShop

Standalone Heureka product feed module by **JOO INTERNET MEDIA LTD**.

- Module name: `jooim_heureka_xmlfeed`
- Version: `1.00.00`
- Target platform: PrestaShop **8.x and 9.x**
- Source language: English
- Multistore: separate configuration and catalog per shop

## Features

- Export active, orderable, visible, in-stock physical products and combinations.
- Include stable item IDs, variant names and URLs, images, VAT-inclusive public prices, manufacturer, category paths, EAN and variant parameters.
- Configure dispatch time separately for each shop.
- Display configured dispatch information on product pages.
- Add Joobox support links and a frontend credit linking to https://joobox.eu/.
- Manually check the latest published GitHub release from module settings.

This module exports the basic Heureka product feed only. Google, Meta, Zboží.cz and the separate Heureka availability feed are not included. Configure shipping in your Heureka merchant account; this version does not export shipping prices or import category taxonomies.

## Installation

1. Download the installation ZIP and its SHA-256 file from the release assets, when a release is published.
2. Verify the checksum and upload the installation ZIP through the PrestaShop module manager.
3. Install the module and open its configuration page.
4. In multistore mode, select one specific shop before configuring it.
5. Copy the generated feed URL to your Heureka merchant account and validate the feed there.

**Do not install GitHub's automatic “Source code ZIP”.** Use the installation ZIP from release assets. Its root directory must be `jooim_heureka_xmlfeed/`.

The feed endpoint is `/module/jooim_heureka_xmlfeed/feed`. Use the URL displayed in the configuration page so that the correct shop domain, language and URL routing are included. Products use the selected shop context; request parameters cannot select another shop.

Use EUR and Slovak product content for Heureka SK, or CZK and Czech product content for Heureka CZ. The module does not translate your catalog or change the shop's base currency.

## Dispatch time and DELIVERY_DATE

Leave **Delivery days** empty to omit `DELIVERY_DATE`. This is the default.

- `0`: in stock.
- `1–365`: number of days until dispatch.

When configured, the same value is shown for in-stock products through the `displayProductAdditionalInfo` hook. Heureka's delivery field describes dispatch time, rather than the courier's transit time. Product-page information must be accurate and consistent with the feed, as required by the [official Heureka specification](https://sluzby.heureka.cz/napoveda/xml-feed/).

Verify the product hook in your theme, including AJAX combination changes. If your theme does not display the hook, keep the setting empty until product availability is displayed correctly. Out-of-stock products are excluded from this version's feed.

## Multistore

Settings are stored using explicit shop and shop-group context. Configuration in all-shops or group context is disabled. Each shop's feed uses its own catalog, stock and default currency. Product prices use the public customer context, with customer-specific prices disabled.

The feed is generated on demand. It does not require cron or a token. There is no feed cache or streaming implementation; measure execution time and memory on staging for large catalogs.

## Languages

Translation catalogs cover all interface texts in English, French, German, Polish, Czech, Slovak, Spanish, Italian, Portuguese, Dutch, Luxembourgish, Danish, Swedish, Norwegian/Bokmål, Finnish, Ukrainian, Bulgarian, Croatian, Estonian, Greek, Hungarian, Irish, Latvian, Lithuanian, Maltese, Romanian and Slovenian.

Belgian users use the appropriate French, Dutch or German catalog; Canadian users use English or French. Install the corresponding language in PrestaShop. Interface translations do not translate product content. Native-language review of the translations remains pending.

## Support and updates

This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.

- [Get Joobox support](https://joobox.eu/)
- [GitHub repository](https://github.com/JOO-INTERNET-MEDIA-LTD/jooim_heureka_xmlfeed)

Update checks are manual and display the installed version, last successfully retrieved release version and last attempt time in UTC. If no published release is available, the module reports that state. It never installs updates automatically.

## Development and validation

Run the standalone contract tests from the repository root:

```sh
php tests/feed.php
php tests/module.php
php tests/catalog.php
```

Local checks passed on PHP 8.4: PHP syntax, XML structure and escaping, dispatch values, configuration isolation, catalog API arguments, translation coverage, ZIP layout and SHA-256.

**PrestaShop 8/9 integration tests, real database and theme tests, Heureka merchant validation and PHPStan have not been run.** The required environment was unavailable. The module declares compatibility with these PrestaShop versions; staging acceptance is required before production use.

Develop changes on feature branches and submit pull requests into `main`.

## Local artifacts

`docs/` contains detailed local project documentation and `dist/` contains installation ZIPs and SHA-256 files. Both directories are excluded by `.gitignore` and are not part of the GitHub source tree. This README is the public repository overview.
