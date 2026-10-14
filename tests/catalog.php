<?php
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
define('_PS_VERSION_', '9.0.0');
define('_DB_PREFIX_', 'ps_');
class Context { public $shop; public $language; public $link; public $customer; public $cart; public $currency; public $country; }
class Customer { public $id_default_group; }
class Cart { public $id_currency; public $id_shop; public $id_lang; }
class Currency { public $iso_code = 'EUR'; public function __construct($id) {} }
class Country { public function __construct($id, $lang) {} }
class Configuration { public static function get($key, ...$args) { return 1; } }
class Db
{
    public static $queries = [];
    public static function getInstance() { return new self(); }
    public function executeS($query) { self::$queries[] = $query; return [['id_product' => 10], ['id_product' => 20]]; }
}
class Product
{
    public $id; public $show_price = true; public $is_virtual = false; public $condition = 'new'; public $minimal_quantity = 1;
    public $name = 'Drill'; public $description_short = '<p>Description &amp; details</p>'; public $description = ''; public $link_rewrite = 'drill';
    public $id_manufacturer = 1; public $id_category_default = 2; public $ean13 = '1234567890123';
    public static $prices = [];
    public function __construct($id, $full, $lang, $shop) { $this->id = $id; check($shop === 7 && $lang === 2, 'Shop/language load'); }
    public function getAttributeCombinations($lang) { return $this->id === 10 ? [['id_product_attribute' => 5, 'ean13' => '1234567890123', 'group_name' => 'Colour', 'attribute_name' => 'Blue'], ['id_product_attribute' => 6, 'ean13' => '', 'group_name' => 'Colour', 'attribute_name' => 'Red']] : []; }
    public function getCombinationImages($lang) { return [5 => [['id_image' => 51]]]; }
    public static function getCover($id) { return ['id_image' => 1]; }
    public static function getPriceStatic(...$args) { self::$prices[] = $args; return 29.95; }
}
class StockAvailable { public static function getQuantityAvailableByProduct($product, $attribute, $shop) { check($shop === 7, 'Shop stock'); return $attribute === 6 ? 0 : 2; } }
class Manufacturer { public static function getNameById($id) { return 'Brand'; } }
class Category { public $id_parent = 1; public $is_root_category = false; public $name = 'Tools'; public function __construct($id, $lang, $shop) { $this->is_root_category = $id === 1; } }
class Validate { public static function isLoadedObject($object) { return true; } }
class ImageType { public static function getFormattedName($name) { return $name . '_default'; } }
class Tools { public static function substr($value, $offset, $length) { return mb_substr($value, $offset, $length); } }
class CatalogLink { public function getProductLink($product, $a, $b, $c, $lang, $shop, $attribute) { return 'https://shop.test/' . $product->id . '#' . ($attribute ?: 0); } public function getImageLink(...$args) { return 'https://shop.test/' . $args[1] . '.jpg'; } }
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
require __DIR__ . '/../classes/JooboxHeurekaCatalog.php';
$context = new Context(); $context->shop = (object) ['id' => 7]; $context->language = (object) ['id' => 2]; $context->link = new CatalogLink(); $context->customer = (object) ['id' => 999];
$catalog = new JooboxHeurekaCatalog($context);
$items = $catalog->items('3');
check(count($items) === 2, 'Unavailable combination excluded');
check($items[0]['id'] === '10-5' && $items[1]['id'] === '20', 'Stable identifiers');
check($items[0]['title'] === 'Brand Drill - Blue', 'Manufacturer and variant title');
check($items[0]['delivery_days'] === 3, 'Configured dispatch days');
check($items[0]['category_external_path'] === 'Tools', 'Full category path');
check(str_contains($items[0]['image'], '10-51.jpg'), 'Combination image');
check($context->customer instanceof Customer, 'Public customer');
check(str_contains(Db::$queries[0], 'ps.id_shop = 7'), 'Shop-filtered query');
check(Product::$prices[0][1] === true && Product::$prices[0][16] === false, 'VAT and customer price exclusion');
$items = $catalog->items(''); check($items[0]['delivery_days'] === null, 'Empty means omitted');
echo "PASS: catalog shop scope, stock, variants, public pricing arguments, images, categories and dispatch settings.\n";
