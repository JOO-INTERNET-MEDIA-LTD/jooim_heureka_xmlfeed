<?php
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
// Standalone XML contract tests; not a substitute for PrestaShop integration tests.
define('_PS_VERSION_', '9.0.0');
class Module {}
class Context {}
require __DIR__ . '/../classes/JooboxHeurekaXmlWriter.php';
require __DIR__ . '/../classes/JooboxHeurekaGenerator.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$generator = new JooboxHeurekaGenerator(new Module(), new Context());
$item = ['id' => '1-2', 'title' => 'A & B ]]> variant', 'description' => 'Žltý <výrobok>', 'url' => 'https://example.test/product?a=1&b=2', 'image' => 'https://example.test/image.jpg', 'additional_images' => [], 'price' => 19.95, 'brand' => 'Brand', 'category_external_path' => 'Tools | Drills', 'ean' => '1234567890123', 'item_group_id' => '1', 'delivery_days' => null, 'shipping' => [], 'params' => [['group' => 'Colour', 'value' => 'Red & blue']], 'accessories' => ['2-3']];
foreach ([null, 0, 3, 365] as $days) {
    $item['delivery_days'] = $days;
    $xml = $generator->generate([$item]);
    $doc = new DOMDocument();
    check($doc->loadXML($xml), 'Malformed XML');
    $xpath = new DOMXPath($doc);
    check($xpath->evaluate('string(/SHOP/SHOPITEM/PRODUCTNAME)') === $item['title'], 'CDATA round trip');
    check($xpath->evaluate('string(/SHOP/SHOPITEM/URL)') === $item['url'], 'Escaping');
    check($xpath->evaluate('string(/SHOP/SHOPITEM/PRICE_VAT)') === '19.95', 'Price format');
    check($xpath->evaluate('count(/SHOP/SHOPITEM/DELIVERY_DATE)') === ($days === null ? 0.0 : 1.0), 'Delivery omission');
    if ($days !== null) { check($xpath->evaluate('string(/SHOP/SHOPITEM/DELIVERY_DATE)') === (string) $days, 'Delivery value'); }
    check(!str_contains($xml, '<DELIVERE_DATE>'), 'Misspelled tag');
    check($xpath->evaluate('string(/SHOP/SHOPITEM/ACCESSORY)') === '2-3' && !str_contains($xml, '<ACCESSORIES>'), 'Heureka accessory tag');
}
$item['title'] = "Invalid\x01 character";
$doc = new DOMDocument();
check($doc->loadXML($generator->generate([$item])), 'Control characters cleaned');
check((new DOMDocument())->loadXML($generator->generate([])), 'Empty catalog XML');
echo "PASS: XML structure, encoding, CDATA, prices, delivery omission/0/3/365, empty catalog.\n";

$item['title']='Optimized name';$item['product_title']='Legacy name';
$doc=new DOMDocument();$doc->loadXML($generator->generate([$item]));$xp=new DOMXPath($doc);
check($xp->evaluate('string(/SHOP/SHOPITEM/PRODUCTNAME)')==='Optimized name','Independent PRODUCTNAME');
check($xp->evaluate('string(/SHOP/SHOPITEM/PRODUCT)')==='Legacy name','PRODUCT does not change implicitly');
check($xp->evaluate('string(/SHOP/SHOPITEM/PARAM/VAL)')==='Red & blue','PARAM unchanged');
$item['ean']='';$doc->loadXML($generator->generate([$item]));check((new DOMXPath($doc))->evaluate('count(/SHOP/SHOPITEM/EAN)')===0.0,'Rejected EAN node omitted');

$item['shipping']=[['id'=>'DPD','price'=>2.99],['id'=>'GLS','price'=>0,'price_cod'=>0],['id'=>'SPS','price'=>3.5,'price_cod'=>4.5]];
$doc->loadXML($generator->generate([$item]));$xp=new DOMXPath($doc);
check($xp->evaluate('count(/SHOP/SHOPITEM/DELIVERY)')===3.0,'One DELIVERY node per shipping service');
check($xp->evaluate('string(/SHOP/SHOPITEM/DELIVERY[DELIVERY_ID="DPD"]/DELIVERY_PRICE)')==='2.99','Prepaid total shipping price');
check($xp->evaluate('count(/SHOP/SHOPITEM/DELIVERY[DELIVERY_ID="DPD"]/DELIVERY_PRICE_COD)')===0.0,'Unavailable COD is omitted');
check($xp->evaluate('string(/SHOP/SHOPITEM/DELIVERY[DELIVERY_ID="GLS"]/DELIVERY_PRICE_COD)')==='0.00','Explicit free COD is preserved');
check($xp->evaluate('string(/SHOP/SHOPITEM/DELIVERY[DELIVERY_ID="SPS"]/DELIVERY_PRICE_COD)')==='4.50','COD includes shipping and surcharge');
echo "PASS: DELIVERY price formatting, unavailable COD omission and explicit zero COD.\n";

require_once __DIR__.'/../classes/JooboxHeurekaProductName.php';
$item['title']='*** Tool &amp;amp; kit !!!';$item['product_title']=JooboxHeurekaProductName::normalizeProductNameForHeureka($item['title']);
$doc->loadXML($generator->generate([$item]));$xp=new DOMXPath($doc);
check($xp->evaluate('string(/SHOP/SHOPITEM/PRODUCT)')==='Tool & kit','PRODUCT normalization and serialization do not double-escape entities');
check($xp->evaluate('string(/SHOP/SHOPITEM/PRODUCTNAME)')===$item['title'],'PRODUCTNAME remains byte-identical through PRODUCT cleanup');
echo "PASS: PRODUCT-only normalized XML and unchanged PRODUCTNAME.\n";
