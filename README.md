# Heureka Product XML Feed

Exports in-stock products and variants as the basic Heureka product XML feed and optionally shows configured dispatch days on product pages.

| | |
| --- | --- |
| Module | `jooim_heureka_xmlfeed` |
| Source version | `1.00.00` |
| Target platforms | PrestaShop 8.x and 9.x; staging validation required |
| Author | JOO INTERNET MEDIA LTD |

## Features and scope

The feed controller reads current shop catalog through JooboxHeurekaCatalog and generates SHOP/SHOPITEM XML through XmlWriter/Generator. Public prices, default shop currency, product language, variant identifiers and stock come from native APIs. No feed cache or streaming pipeline is present.

## Requirements and compatibility

Use a PHP version supported by your selected PrestaShop release. The full PHP/core version matrix has not been certified. No token or API credentials are needed to generate XML. Register the displayed feed URL in the corresponding Heureka merchant account.

## Installation

1. Back up shop files/database and use staging first.
2. Download an approved installation ZIP and its SHA256 from the release assets.
3. Verify the checksum and upload the ZIP through Module Manager.
4. Install and select the intended shop before configuration.
5. Test the module’s actual workflow and theme hooks before production.

Do not install GitHub’s automatic **Source code ZIP**. The archive must contain one `jooim_heureka_xmlfeed/` root with its module entry point.

## Configuration and usage

JOOHEUREKA_DAYS is empty by default, which omits DELIVERY_DATE. Explicit values are integer 0–365; zero means in stock. JOOHEUREKA_LATEST and CHECKED store update metadata. Configuration uses explicit shop/group context; all-shops/group writes are rejected. Feed URL is public and tokenless. Product display is omitted for no stock or empty delivery setting.

## Languages

English source uses the module’s existing PrestaShop translation mechanism. Bundled language coverage varies by module and installed shop languages. Belgian locales use French/Dutch/German variants; Canadian locales use English/French variants. New wording may use English fallback where a locale is incomplete. Native-speaker review is not claimed.

## Troubleshooting and known limitations

Memory/runtime grow with catalog size. Market-compatible currency and language, VAT/public prices, XML merchant validation and theme combination updates require staging. No shipping-price configuration or availability feed is implemented.

Check the selected shop, configured credentials/options, assigned hooks, PHP extensions and PrestaShop cache first. Redact access URLs, secrets and customer data before sharing diagnostic output.

## Updates, uninstall and recovery

Apply reviewed installation packages on staging, retain a backup and recheck hooks/translations afterward. Source versions and existing releases are independent for each module. No automatic release or remote installation is performed.

Deletes DAYS/LATEST/CHECKED configuration; no custom feed database tables are created.

For rollback, restore matching module files and the corresponding configuration/database backup when necessary.

## License and support

See [LICENSE](LICENSE) for the actual terms. This is Joobox Module License 1.0, a custom MIT-derived license with mandatory frontend attribution, not the standard MIT License.

This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.

[Get Joobox support](https://support.joobox.eu) · [GitHub repository](https://github.com/JOO-INTERNET-MEDIA-LTD/jooim_heureka_xmlfeed)
