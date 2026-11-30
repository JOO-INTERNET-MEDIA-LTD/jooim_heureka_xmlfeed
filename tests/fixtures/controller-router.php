<?php
// HTTP boundary doubles, exclusively used by tests/controllers.py on loopback.
define('_PS_VERSION_', '9.0.0');
class Tools { public static function getValue($key, $default = false) { return $_POST[$key] ?? $_GET[$key] ?? $default; } }
class ModuleFrontController { public $module; public $context; public function initContent() {
    // Native FrontController::initContent executes storefront displayHeader hooks.
    // A feed/cron endpoint must work even if theme-only initialization would fail.
    throw new RuntimeException('Storefront header hook must not run for machine responses.');
} }
class JooboxHeurekaFeedService
{
    public function __construct($module, $context) {}
    public function read($market)
    {
        if ($market === 'disabled') { throw new RuntimeException('Feed is disabled.'); }
        if ($market !== null && !in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Private SQL /private/path'); }
        $root=getenv('HEUREKA_CONTROLLER_TEST_ROOT');
        if ($root) {
            require_once dirname(__DIR__,2).'/classes/JooboxHeurekaStorage.php';
            return (new JooboxHeurekaStorage($root,1))->snapshot(['EXPORT_DIR'=>'feeds'],$market??'sk');
        }
        $xml = '<?xml version="1.0"?><SHOP/>'; $h = fopen('php://temp', 'r+'); fwrite($h, $xml); rewind($h);
        return ['handle'=>$h, 'metadata'=>['hash'=>hash('sha256', $xml), 'generated'=>1700000000, 'bytes'=>strlen($xml), 'market'=>$market ?? 'sk']];
    }
    public function run($market, $cron, $token)
    {
        if ($token === 'overlap-fixture') { throw new RuntimeException('Generation is already running.'); }
        if ($token !== 'authorized-fixture') { throw new RuntimeException('Secret /private/path'); }
        return ['sk'=>['status'=>'Ready','error'=>'','duration'=>0.01]];
    }
}
$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/cron' ? 'cron' : 'feed';
require dirname(__DIR__,2).'/controllers/front/'.$route.'.php';
$class = 'Jooim_Heureka_Xmlfeed'.ucfirst($route).'ModuleFrontController';
$controller = new $class(); $controller->context = new stdClass(); $controller->module = new class { public function text($text) { return $text; } };
$controller->initContent();
