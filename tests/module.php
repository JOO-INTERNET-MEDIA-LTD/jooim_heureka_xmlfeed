<?php
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
// Test configuration boundaries and rendering with minimal PrestaShop doubles.
define('_PS_VERSION_', '9.0.0');
#[AllowDynamicProperties]
class Module
{
    public $context;
    public function __construct() { $this->context = Context::getContext(); }
    public function getPermission($action) { return true; }
    public function l($text) { return $text; }
    public function displayError($text) { return 'ERROR:' . $text; }
    public function displayWarning($text) { return 'WARNING:' . $text; }
    public function displayConfirmation($text) { return 'OK:' . $text; }
    public function display($file, $template) { return $template; }
}
class Context
{
    private static $context;
    public $shop;
    public $link;
    public $smarty;
    public $employee;
    public static function getContext() { return self::$context ??= new self(); }
}
class Shop { const CONTEXT_SHOP = 1; public static $scope = 1; public static function getContext() { return self::$scope; } }
class Configuration
{
    public static $values = [];
    public static function get($key, $lang = null, $group = null, $shop = null) { return self::$values[$shop][$key] ?? false; }
    public static function updateValue($key, $value, $html = false, $group = null, $shop = null) { self::$values[$shop][$key] = $value; return true; }
}
class Tools
{
    public static $input = [];
    public static function getAdminTokenLite($name) { return 'fixture-csrf'; }
    public static function isSubmit($key) { return isset(self::$input[$key]); }
    public static function getValue($key, $default = false) { return self::$input[$key] ?? $default; }
}
class TestLink
{
    public function getAdminLink(...$args) { return 'https://example.test/admin?token=placeholder&configure=module'; }
    public function getModuleLink(...$args) { return 'https://example.test/module/jooim_heureka_xmlfeed/feed'; }
}
class TestSmarty { public $assigned = []; public function assign($values, $value = null) { if (is_array($values)) { $this->assigned = array_merge($this->assigned, $values); } else { $this->assigned[$values] = $value; } } }
require __DIR__ . '/../jooim_heureka_xmlfeed.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$context = Context::getContext();
$context->shop = (object) ['id' => 1, 'id_shop_group' => 1];
$context->link = new TestLink();
$context->smarty = new TestSmarty();
$context->employee = new class { public function can($action, $controller) { return true; } public function hasAuthOnShop($id) { return in_array($id, [1,2], true); } };
$_SERVER['REQUEST_METHOD'] = 'POST';
$module = new Jooim_Heureka_Xmlfeed();
check($module->version === '1.00.00', 'Version');
check(str_contains($module->getContent(), 'No successful update check yet.'), 'Honest initial update state');
foreach (['-1', '366', '1.5', '<script>', '1e2'] as $invalid) {
    Tools::$input = ['token' => 'fixture-csrf', 'jooim_portfolio_shop' => (string) $context->shop->id, 'saveHeureka' => 1, 'delivery_days' => $invalid];
    check(str_contains($module->getContent(), 'ERROR:'), 'Invalid days rejected');
    check($module->setting('DAYS') === false, 'Invalid days not saved');
}
Tools::$input = ['token' => 'fixture-csrf', 'jooim_portfolio_shop' => (string) $context->shop->id, 'saveHeureka' => 1, 'delivery_days' => '3'];
$module->getContent();
check($module->setting('DAYS') === '3', 'Shop one saved');
$context->shop->id = 2;
check($module->setting('DAYS') === false, 'No shop leakage');
Tools::$input = ['token' => 'fixture-csrf', 'jooim_portfolio_shop' => (string) $context->shop->id, 'saveHeureka' => 1, 'delivery_days' => '0'];
$module->getContent();
check($module->setting('DAYS') === '0', 'Zero retained');
check($module->hookDisplayProductAdditionalInfo(['product' => ['quantity' => 5]]) !== '', 'Delivery visible');
check($context->smarty->assigned['joobox_delivery_label'] === 'In stock', 'Zero means in stock');
check($module->hookDisplayProductAdditionalInfo(['product' => ['quantity' => 0]]) === '', 'Unavailable product omitted');
$context->shop->id = 1;
check($module->setting('DAYS') === '3', 'Shop one intact');
check($module->hookDisplayProductAdditionalInfo(['product' => ['quantity' => 5]]) !== '', 'Three days displayed');
check($context->smarty->assigned['joobox_delivery_days'] === 3, 'Product days match feed settings');
Shop::$scope = 2;
Tools::$input = ['token' => 'fixture-csrf', 'jooim_portfolio_shop' => (string) $context->shop->id, 'saveHeureka' => 1, 'delivery_days' => '99'];
check(str_contains($module->getContent(), 'WARNING:'), 'Group context rejected');
check($module->setting('DAYS') === '3', 'Group context cannot write');
Shop::$scope = 1;
Tools::$input = ['token' => 'fixture-csrf', 'jooim_portfolio_shop' => (string) $context->shop->id, 'saveHeureka' => 1, 'delivery_days' => ''];
$module->getContent();
check($module->hookDisplayProductAdditionalInfo(['product' => ['quantity' => 5]]) === '', 'Empty setting hides delivery');
check($module->hookDisplayFooter([]) === 'views/templates/hook/footer.tpl', 'Footer hook');
echo "PASS: version, settings validation, shop isolation, group context, delivery display, footer and initial update status.\n";
