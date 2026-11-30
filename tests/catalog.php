<?php
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
define('_PS_VERSION_', '9.0.0');
define('_DB_PREFIX_', 'ps_');
function pSQL($value) { return addslashes($value); }
class Context { public $shop; public $language; public $link; public $customer; public $cart; public $currency; public $country; }
class Customer { public $id_default_group; }
class Cart { public $id_currency; public $id_shop; public $id_lang; }
class Currency { public $id; public $iso_code; public function __construct($id) { $this->id = $id; $this->iso_code = $id === 2 ? 'CZK' : 'EUR'; } }
class Language { public $id; public function __construct($id) { $this->id = $id; } }
class Country { public function __construct($id, $lang) {} }
class Configuration { public static function get($key, ...$args) { return 1; } }
class Db
{
    public static $queries = []; public static $overrides = []; public static $features = [];
    public static function getInstance() { return new self(); }
    public function executeS($query) {
        self::$queries[]=$query;
        if (strpos($query,'feature_product')!==false) { return self::$features; }
        if (strpos($query,'jooim_hq_name_override')!==false) { return strpos($query,'id_product=10')!==false ? self::$overrides : []; }
        if (strpos($query,'product_attribute_combination')!==false) {
            if (strpos($query,'pa.id_product=20')!==false) { return []; }
            return [
              ['id_product_attribute'=>5,'id_group'=>1,'id_attribute'=>11,'position'=>1,'group'=>'Colour','value'=>'Blue'],
              ['id_product_attribute'=>5,'id_group'=>1,'id_attribute'=>12,'position'=>1,'group'=>'Colour','value'=>'Gloss'],
              ['id_product_attribute'=>5,'id_group'=>2,'id_attribute'=>21,'position'=>2,'group'=>'Size','value'=>'Large']
            ];
        }
        return [['id_product'=>10],['id_product'=>20]];
    }
}
class Product
{
    public $id; public $show_price = true; public $is_virtual = false; public $condition = 'new'; public $minimal_quantity = 1;
    public $name = 'Drill'; public $description_short = '<p>Description &amp; details</p>'; public $description = ''; public $link_rewrite = 'drill';
    public $id_manufacturer = 1; public $id_category_default = 2; public $ean13 = '1234567890123';
    public static $prices = []; public static $noImages = false; public static $noDescription = false; public static $failPrice = false;
    public static function isAvailableWhenOutOfStock($value) { return (bool) $value; }
    public function __construct($id, $full, $lang, $shop) { $this->id = $id; if (self::$noDescription) { $this->description_short = ''; } check($shop === 7 && $lang === 2, 'Shop/language load'); }
    public function getAttributeCombinations($lang) { return $this->id === 10 ? [['id_product_attribute' => 5, 'ean13' => '1234567890123', 'group_name' => 'Colour', 'attribute_name' => 'Blue'], ['id_product_attribute' => 6, 'ean13' => '', 'group_name' => 'Colour', 'attribute_name' => 'Red']] : []; }
    public function getCombinationImages($lang) { return self::$noImages ? [] : [5 => [['id_image' => 51]]]; }
    public static function getCover($id) { return self::$noImages ? [] : ['id_image' => 1]; }
    public static function getPriceStatic(...$args) { self::$prices[] = $args; check($args[15]->customer instanceof Customer && $args[15]->cart instanceof Cart, 'Anonymous public pricing context'); if (self::$failPrice) { throw new RuntimeException('Injected pricing failure'); } return $args[15]->currency->id === 2 ? 750 : 29.95; }
}
class StockAvailable { public static function outOfStock(...$args) { return 1; } public static function getQuantityAvailableByProduct($product, $attribute, $shop) { check($shop === 7, 'Shop stock'); return $attribute === 6 ? 0 : 2; } }
class Manufacturer { public static $name='Brand'; public static function getNameById($id) { return self::$name; } }
class Category { public $id_parent = 1; public $is_root_category = false; public $name = 'Tools'; public function __construct($id, $lang, $shop) { $this->is_root_category = $id === 1; } }
class Validate { public static function isLoadedObject($object) { return true; } }
class ImageType { public static function getFormattedName($name) { return $name . '_default'; } }
class Tools { public static function substr($value, $offset, $length) { return mb_substr($value, $offset, $length); } }
class CatalogLink { public function getProductLink($product, $a, $b, $c, $lang, $shop, $attribute) { return 'https://shop.test/' . $product->id . '#' . ($attribute ?: 0); } public function getImageLink(...$args) { return 'https://shop.test/' . $args[1] . '.jpg'; } }
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
require __DIR__ . '/../classes/JooboxHeurekaAvailability.php';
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
check($context->customer->id === 999, 'Customer context restored');
check(Product::$prices[0][15]->customer === $context->customer, 'Context reference restored after pricing');
check(str_contains(Db::$queries[0], 'ps.id_shop = 7'), 'Shop-filtered query');
check(Product::$prices[0][1] === true && Product::$prices[0][16] === false, 'VAT and customer price exclusion');
$items = $catalog->items(''); check($items[0]['delivery_days'] === null, 'Empty means omitted');
echo "PASS: catalog shop scope, stock, variants, public pricing arguments, images, categories and dispatch settings.\n";

$settings = ['ONLY_STOCK' => 0, 'BACKORDER' => 1, 'IN_STOCK_DAYS' => '0', 'OUT_STOCK_DAYS' => '7'];
$items = iterator_to_array($catalog->stream($settings, ['language' => 2, 'currency' => 1]));
check(count($items) === 3 && $items[1]['delivery_days'] === 7, 'Eligible backorder included');
check($items[0]['item_group_id'] === '', 'No misleading fashion grouping');

Product::$noDescription = true;
$items = $catalog->items('0'); check($items[0]['description'] === $items[0]['title'], 'Missing description fallback');
Product::$noImages = true; check($catalog->items('0') === [], 'Missing image excludes offer'); Product::$noImages = false;
$items = iterator_to_array($catalog->stream($settings, ['language'=>2,'currency'=>2]));
check($items[0]['price'] === 750, 'Market currency reaches native price context');
Product::$failPrice = true;
try { $catalog->items('0'); } catch (RuntimeException $e) {}
check($context->customer->id === 999 && $context->language->id === 2, 'Context restored on failure');
echo "PASS: missing images/descriptions, market price context and exception restoration.\n";

Product::$failPrice=false; Product::$noDescription=false;
$q=JooboxHeurekaQuality::defaults();$q['policy']='all';$q['ean_checksum']=1;
$settings['SK_QUALITY']=$q;$m=['market'=>'sk','language'=>2,'currency'=>1];
$items=iterator_to_array($catalog->stream($settings,$m));
check($items[0]['title']==='Brand Drill - Blue, Gloss, Large','All actual relationship values, including same group');
check($items[0]['product_title']==='Brand Drill - Blue','PRODUCT remains legacy unless separately enabled');
check($items[0]['ean']==='' && count($items)===3,'Invalid checksum omits EAN without dropping product');
Product::$noDescription=true;$withoutDescription=iterator_to_array($catalog->stream($settings,$m));check($withoutDescription[0]['description']==='Brand Drill - Blue','DESCRIPTION fallback does not change with name policy');Product::$noDescription=false;
$q['policy']='selected';$q['groups']=[2];$settings['SK_QUALITY']=$q;
$items=iterator_to_array($catalog->stream($settings,$m));check($items[0]['title']==='Brand Drill - Large','Selected native group IDs');
$q['product_match']=1;$settings['SK_QUALITY']=$q;
$items=iterator_to_array($catalog->stream($settings,$m));check($items[0]['product_title']===$items[0]['title'],'PRODUCT follows only explicit switch');
$q['policy']='approved';$q['fallback']='all';$q['product_match']=0;$settings['SK_QUALITY']=$q;
$attrs=(new Db())->executeS('product_attribute_combination pa.id_product=10');
$snapshot=JooboxHeurekaOverrides::snapshot(JooboxHeurekaOverrides::identity(7,'sk',2,10,5,'','','1234567890123','Drill',$attrs));
Db::$overrides=[['id_product_attribute'=>5,'identity_snapshot'=>$snapshot,'approval_status'=>'approved','override_name'=>'Approved synthetic drill']];
$items=iterator_to_array($catalog->stream($settings,$m));check($items[0]['title']==='Approved synthetic drill','Approved mapping integrated in real catalog pipeline');
Db::$overrides[0]['approval_status']='proposed';
$items=iterator_to_array($catalog->stream($settings,$m));check($items[0]['title']==='Brand Drill - Blue, Gloss, Large','Proposal ignored with fallback');
Db::$overrides[0]['approval_status']='approved';Db::$overrides[0]['identity_snapshot']=str_repeat('a',64);
$items=iterator_to_array($catalog->stream($settings,$m));check($items[0]['title']==='Brand Drill - Blue, Gloss, Large','Stale mapping ignored');
echo "PASS: market naming/real attributes, explicit PRODUCT switch, EAN omission and approved/stale override integration.\n";

$q['normalize']=1;$q['product_match']=1;$settings['SK_QUALITY']=$q;
Db::$overrides[0]['identity_snapshot']=$snapshot;
Db::$overrides[0]['override_name']='Acme A-20.1 s.r.o. - 10 lit... ; : ';
$cleaned=iterator_to_array($catalog->stream($settings,$m));
check($cleaned[0]['title']==='Acme A-20.1 s.r.o. - 10 lit' && $cleaned[0]['product_title']===$cleaned[0]['title'],'Normalized approved name and PRODUCT remove only terminal punctuation');
echo "PASS: terminal name cleanup in catalog pipeline.\n";

$settings['SK_QUALITY']=JooboxHeurekaQuality::defaults();
Manufacturer::$name='';
$items=iterator_to_array($catalog->stream($settings,$m));
check($items[0]['brand']==='OEM' && strpos($items[0]['title'],'OEM ')===0,'Missing native brand defaults to OEM');
$settings['SK_CONTENT']=JooboxHeurekaContent::defaults();$settings['SK_CONTENT']['fallback_brand']='';
$items=iterator_to_array($catalog->stream($settings,$m));check($items[0]['brand']==='','Empty fallback omits manufacturer');
$settings['SK_CONTENT']['include_without_ean']=0;
$items=iterator_to_array($catalog->stream($settings,$m));check($items===[],'EAN-required policy excludes missing and invalid-checksum codes');
$settings['SK_CONTENT']['include_without_ean']=1;Manufacturer::$name='Brand';
$items=iterator_to_array($catalog->stream($settings,$m));check(count($items)===3,'EAN-optional policy keeps products');
echo "PASS: OEM fallback, optional empty brand and explicit EAN inclusion policy in catalog pipeline.\n";

// Features enrich PARAM after name policy selection; never enter approval identity snapshots.
Db::$features=[['id_product'=>10,'group'=>'Colour','value'=>'Black'],['id_product'=>10,'group'=>'Material','value'=>'Steel'],['id_product'=>20,'group'=>'Material','value'=>'Steel']];
$withFeatures=iterator_to_array($catalog->stream($settings,$m));
check($withFeatures[0]['params']===[['group'=>'Colour','value'=>'Blue'],['group'=>'Material','value'=>'Steel']],'Combination overrides conflicting Feature and retains other Features');
check($withFeatures[2]['params']===[['group'=>'Material','value'=>'Steel']],'Simple product receives Features');
foreach ($items as $i=>$before) { $after=$withFeatures[$i];unset($before['params'],$after['params']);check($before===$after,'Features do not alter other offer fields'); }
$q=JooboxHeurekaQuality::defaults();$q['policy']='approved';$q['product_match']=1;$settings['SK_QUALITY']=$q;
Db::$overrides=[['id_product_attribute'=>5,'identity_snapshot'=>$snapshot,'approval_status'=>'approved','override_name'=>'*** Approved drill !!!']];
$approved=iterator_to_array($catalog->stream($settings,$m));
check($approved[0]['title']==='*** Approved drill !!!' && $approved[0]['product_title']==='Approved drill','Only PRODUCT is cleaned after approved-name selection');
check(Db::$overrides[0]['override_name']==='*** Approved drill !!!' && Db::$overrides[0]['identity_snapshot']===$snapshot,'Approval value and source identity untouched');
echo "PASS: Features PARAM integration, unchanged other offer fields, approved PRODUCTNAME isolation.\n";

class Module {}
require __DIR__.'/../classes/JooboxHeurekaXmlWriter.php';require __DIR__.'/../classes/JooboxHeurekaGenerator.php';require __DIR__.'/../classes/JooboxHeurekaStorage.php';
$writer=new JooboxHeurekaGenerator(new Module(),$context);$xml=$writer->generate(iterator_to_array($catalog->stream($settings,$m)));$handle=fopen('php://temp','w+b');$writer->writeStream($catalog->stream($settings,$m),$handle);rewind($handle);
check(stream_get_contents($handle)===$xml,'Same Features/naming input produces identical streaming and in-memory XML');fclose($handle);
$doc=new DOMDocument();check($doc->loadXML($xml),'Features and normalized PRODUCT serialize as valid XML');
echo "PASS: deterministic complete XML with Features and normalized PRODUCT.\n";
