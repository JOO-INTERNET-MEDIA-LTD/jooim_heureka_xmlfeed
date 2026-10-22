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
