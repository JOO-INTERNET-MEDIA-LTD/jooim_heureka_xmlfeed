<?php
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
// Test configuration boundaries and rendering with minimal PrestaShop doubles.
define('_PS_VERSION_', '9.0.0');
define('_DB_PREFIX_', 'ps_');
define('_PS_ROOT_DIR_', sys_get_temp_dir().'/heureka-module-'.bin2hex(random_bytes(8)));
mkdir(_PS_ROOT_DIR_, 0700);
#[AllowDynamicProperties]
class Module
{
    public $context; public $active = true;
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
    public $employee; public $customer; public $cart; public $currency; public $country; public $language;
    public static function getContext() { return self::$context ??= new self(); }
}
class Shop { public $id; public $id_shop_group = 1; public function __construct($id) { $this->id = $id; } public static function getShops(...$args) { return [1,2]; } const CONTEXT_SHOP = 1; public static $scope = 1; public static function getContext() { return self::$scope; } }
class Configuration
{
    public static $values = []; public static $pending = [];
    public static function loadConfiguration() { foreach (self::$pending as $shop=>$keys) { self::$values[$shop]=array_replace(self::$values[$shop],$keys); } self::$pending=[]; }
    public static function get($key, $lang = null, $group = null, $shop = null) { return self::$values[$shop][$key] ?? false; }
    public static function updateValue($key, $value, $html = false, $group = null, $shop = null) { self::$values[$shop][$key] = $value; return true; }
}
class Currency { public $id; public $iso_code; public $active = true; public $deleted = false; public function __construct($id) { $this->id = $id; $this->iso_code = $id === 2 ? 'CZK' : 'EUR'; } public function isAssociatedToShop($id) { return true; } public static function getCurrencies(...$args) { return [['id_currency' => 1, 'iso_code' => 'EUR'], ['id_currency' => 2, 'iso_code' => 'CZK']]; } }
class Language { public $id; public function __construct($id) { $this->id = $id; } public static function getLanguages(...$args) { return [['id_lang' => 1, 'name' => 'Slovak'], ['id_lang' => 2, 'name' => 'Czech']]; } }
class Validate { public static function isLoadedObject($object) { return true; } }
class Customer { public $id_default_group; }
class Cart { public $id_shop; public $id_lang; public $id_currency; }
class Country { public function __construct(...$args) {} }
class Db { public static function getInstance() { return new self(); } public function executeS($query) { return strpos($query,'carrier_shop')!==false ? [['id_carrier'=>11,'id_reference'=>101,'name'=>'Test &amp; carrier']] : []; } public function execute($query) { return true; } }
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
    public function getModuleLink(...$args) { return 'https://example.test/module/jooim_heureka_xmlfeed/feed'.(isset($args[2]['market']) ? '?market='.$args[2]['market'] : ''); }
}
class TestSmarty { public $assigned = []; public function assign($values, $value = null) { if (is_array($values)) { $this->assigned = array_merge($this->assigned, $values); } else { $this->assigned[$values] = $value; } } }
require __DIR__ . '/../jooim_heureka_xmlfeed.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$context = Context::getContext();
$context->shop = (object) ['id' => 1, 'id_shop_group' => 1];
$context->link = new TestLink();
$context->smarty = new TestSmarty();
$context->employee = new class { public $allow = true; public function can($action, $controller) { return $this->allow; } public function hasAuthOnShop($id) { return in_array($id, [1,2], true); } };
$_SERVER['REQUEST_METHOD'] = 'POST';
$module = new Jooim_Heureka_Xmlfeed();
function cleanup($path) { foreach (new FilesystemIterator($path) as $f) { if ($f->isDir()) { cleanup($f->getPathname()); } else { unlink($f->getPathname()); } } rmdir($path); }
try {
foreach ([1,2] as $shop) { Configuration::$values[$shop] = ['PS_CURRENCY_DEFAULT' => 1, 'PS_LANG_DEFAULT' => 1, 'PS_STOCK_MANAGEMENT' => 1]; }
check($module->version === '1.01.01', 'Version');
$policy = ['ONLY_STOCK'=>1,'BACKORDER'=>0,'IN_STOCK_DAYS'=>'0','OUT_STOCK_DAYS'=>'7'];
check(JooboxHeurekaAvailability::delivery(1,2,true,true,$policy) === null, 'Minimum order quantity respected');
check(JooboxHeurekaAvailability::delivery(0,1,false,false,$policy) === '0', 'Disabled stock management');
$policy['ONLY_STOCK'] = 0; $policy['BACKORDER'] = 1;
check(JooboxHeurekaAvailability::delivery(0,1,true,false,$policy) === null, 'Native ordering denial respected');
check(JooboxHeurekaAvailability::delivery(0,1,true,true,$policy) === '7', 'Orderable backorder delivery');
$policy['IN_STOCK_DAYS'] = '';
check(JooboxHeurekaAvailability::delivery(2,1,true,true,$policy) === '', 'Empty estimate differs from zero');

$html = $module->getContent();
if (in_array('--preview', $argv, true)) {
    $preview = str_replace('/modules/'.$module->name.'/', 'file://'.realpath(__DIR__.'/..').'/', $html);
    file_put_contents(__DIR__.'/../docs/admin-preview.html','<!doctype html><meta charset="utf-8"><style>body{font-family:Arial,sans-serif;margin:24px;background:#f3f5f7}.form-group{margin:0 0 20px}a{color:#087f9e}</style>'.$preview);
}

check(str_contains($html, 'No successful update check yet.'), 'Honest initial update state');
check(str_contains($html, 'name="CRON_ENABLED"'), 'Cron switch visible');
check(str_contains($html, 'generateHeureka'), 'Generation controls');
check($module->setting('CONFIG') === false, 'GET does not create credentials');
foreach (['general','products','export','cron'] as $tab) {
    Tools::$input = ['active_tab'=>$tab]; $tabHtml = $module->getContent();
    $dom = new DOMDocument(); $previousXmlErrors = libxml_use_internal_errors(true);
    try { $dom->loadHTML($tabHtml); } finally { libxml_clear_errors(); libxml_use_internal_errors($previousXmlErrors); }
    $xpath = new DOMXPath($dom);
    check($xpath->query('//a[@role="tab"]')->length === 4, 'Real tab links, not action buttons');
    check($xpath->query('//section[@role="tabpanel" and not(@hidden)]')->length === 1, 'One server-selected panel without JavaScript');
    check($xpath->query('//section[@id="jh-panel-'.$tab.'" and not(@hidden)]')->length === 1, 'GET tab deep link works');
}
Tools::$input = [];
check(str_contains($html,'admin-feed.js?v='.substr(hash_file('sha256',dirname(__DIR__).'/views/js/admin-feed.js'),0,16)), 'JS content revision prevents same-version stale cache');
check(str_contains($html,'admin-feed.css?v='.substr(hash_file('sha256',dirname(__DIR__).'/views/css/admin-feed.css'),0,16)), 'CSS content revision prevents same-version stale cache');

$config = new JooboxHeurekaConfig(1, 1);
check($config->values()['IN_STOCK_DAYS'] === '0', 'Fresh default');
foreach ([[1,0],[0,1],[0,0],[1,1]] as [$sk,$cz]) {
    $renderer = new JooboxHeurekaAdmin($module,$context,new JooboxHeurekaFeedService($module,$context));
    $marketHtml = $renderer->render(['SK_ENABLED'=>$sk,'CZ_ENABLED'=>$cz]);
    $dom = new DOMDocument(); $previousXmlErrors = libxml_use_internal_errors(true);
    try { $dom->loadHTML($marketHtml); } finally { libxml_clear_errors(); libxml_use_internal_errors($previousXmlErrors); }
    $xpath = new DOMXPath($dom);
    foreach (['sk'=>$sk,'cz'=>$cz] as $market=>$enabled) {
        check($xpath->query('//*[@data-jh-market="'.$market.'"'.($enabled ? ' and @hidden' : ' and not(@hidden)').']')->length === 0, 'Server market visibility');
        check($xpath->query('//input[@id="jh-feed-'.$market.'" and contains(@value,"?market='.$market.'")]')->length === 1, 'Full market-specific feed URL');
    }
}

Configuration::$values[1]['JOOHEUREKA_DAYS'] = '';
check($config->values()['IN_STOCK_DAYS'] === '', 'Legacy empty preserved');
Configuration::$values[1]['JOOHEUREKA_DAYS'] = '3';
check($config->values()['IN_STOCK_DAYS'] === '3', 'Legacy delivery preserved');
$input = ['ENABLED'=>'1','SK_ENABLED'=>'1','CZ_ENABLED'=>'1','SK_LANG'=>'1','CZ_LANG'=>'2','LEGACY_MARKET'=>'sk','ONLY_STOCK'=>'1','BACKORDER'=>'0','IN_STOCK_DAYS'=>'3','OUT_STOCK_DAYS'=>'7','EXPORT_DIR'=>'heureka-feed','CRON_ENABLED'=>'0'];
foreach (['sk','cz'] as $market) {
    $single = $input; $single['SK_ENABLED'] = $market === 'sk' ? '1' : '0'; $single['CZ_ENABLED'] = $market === 'cz' ? '1' : '0';
    $single['LEGACY_MARKET'] = $market === 'sk' ? 'cz' : 'sk';
    check($config->saveInput($single)['LEGACY_MARKET'] === $market, 'Single-market alias normalized server-side');
}

foreach (['-1','366','1.5','<script>','1e2', ['bad'], '01'] as $bad) {
    Tools::$input = $input + ['token'=>'fixture-csrf','jooim_portfolio_shop'=>'1','saveHeureka'=>1]; Tools::$input['IN_STOCK_DAYS'] = $bad;
    check(str_contains($module->getContent(), 'ERROR:'), 'Invalid days rejected');
    check($module->setting('CONFIG') === false, 'Invalid settings not saved');
}
Tools::$input = $input + ['token'=>'wrong','jooim_portfolio_shop'=>'1','saveHeureka'=>1];
check(str_contains($module->getContent(), 'ERROR:'), 'CSRF rejection');
Tools::$input['token'] = 'fixture-csrf'; Tools::$input['jooim_portfolio_shop'] = '2';
check(str_contains($module->getContent(), 'ERROR:'), 'Stale shop rejection');
Tools::$input['jooim_portfolio_shop'] = '1';
check(str_contains($module->getContent(), 'OK:Settings saved.'), 'Valid settings saved');
check($config->market('sk')['iso'] === 'EUR' && $config->market('cz')['iso'] === 'CZK' && $config->market('cz')['language'] === 2, 'Market contexts differ');
check(!$config->acceptsToken([]) && !$config->acceptsToken('invalid'), 'Invalid tokens rejected');
check($module->hookDisplayProductAdditionalInfo(['product'=>['quantity'=>5]]) !== '', 'Delivery displayed');
check($context->smarty->assigned['joobox_delivery_days'] === 3, 'Product estimate matches feed');
check($module->hookDisplayProductAdditionalInfo(['product'=>['quantity'=>0]]) === '', 'Out of stock hidden');
$context->shop->id = 2;
check($module->setting('CONFIG') === false, 'Shop two separate');
$other = new JooboxHeurekaConfig(2, 1);
Configuration::$values[2]['JOOHEUREKA_CONFIG'] = Configuration::$values[1]['JOOHEUREKA_CONFIG'];
check($other->values()['CRON_TOKEN'] === '', 'Inherited document cannot leak token');
unset(Configuration::$values[2]['JOOHEUREKA_CONFIG']);
$context->shop->id = 1; Tools::$input = [];
$service = new JooboxHeurekaFeedService($module, $context);
$failed = false; try { $service->run(null, true, 'invalid'); } catch (RuntimeException $e) { $failed = true; }
check($failed && !is_file(_PS_ROOT_DIR_.'/heureka-feed/heureka-sk.xml'), 'Unauthorized cron cannot generate');
$result = $service->run(); check(count($result) === 2 && $result['sk']['status'] === 'Ready', 'Manual generation completes');
$snapshot = $service->read(); check($snapshot['metadata']['count'] === 0, 'Public alias reads snapshot');$manualHash=$snapshot['metadata']['hash'];fclose($snapshot['handle']);
$v = $config->values(); $v['CRON_ENABLED'] = 1; $config->persist($v);
check($service->run(null, true, $v['CRON_TOKEN'])['cz']['status'] === 'Ready', 'Authorized cron completes');
$cronSnapshot=$service->read();check($cronSnapshot['metadata']['hash']===$manualHash,'Manual and cron publish identical XML for identical catalog input');fclose($cronSnapshot['handle']);
// Public availability follows the published snapshot, not current export settings.
$availabilityConfig=$service->config()->values();
$oldSk=$service->read('sk');$oldMetadata=$oldSk['metadata'];$oldXml=stream_get_contents($oldSk['handle']);fclose($oldSk['handle']);
$changedAvailability=$availabilityConfig;$changedAvailability['IN_STOCK_DAYS']='11';$service->config()->persist($changedAvailability);
$oldSk=$service->read('sk');check(stream_get_contents($oldSk['handle'])===$oldXml&&$oldSk['metadata']===$oldMetadata,'Changed fingerprint serves exact previous snapshot metadata and XML');fclose($oldSk['handle']);
check($service->config()->signature('sk')!==$oldMetadata['signature'],'Test actually changes current generation fingerprint');
$generationLock=$service->storage()->lock();
try{$during=$service->read('sk');check($during['metadata']['hash']===$oldMetadata['hash'],'Public read is available while generation lock is held');fclose($during['handle']);}finally{JooboxHeurekaStorage::unlock($generationLock);}
class UnpublishableHeurekaStorage extends JooboxHeurekaStorage {
    public function publish(array $v,$market,$signature,callable $writer,?callable $quality=null){throw new RuntimeException('Storage is not writable.');}
}
$failedService=new JooboxHeurekaFeedService($module,$context,new UnpublishableHeurekaStorage(_PS_ROOT_DIR_,1));
check($failedService->run('sk')['sk']['status']==='Failed','Failed regeneration reported');
$afterFailure=$service->read('sk');check($afterFailure['metadata']===$oldMetadata,'Failed regeneration preserves public snapshot');fclose($afterFailure['handle']);
$changedAvailability['SK_LANG']=999;$service->config()->persist($changedAvailability);
$oldSk=$service->read('sk');check($oldSk['metadata']['hash']===$oldMetadata['hash'],'New generation language requirements cannot block existing public XML');fclose($oldSk['handle']);
$changedAvailability['SK_ENABLED']=0;$service->config()->persist($changedAvailability);
$blocked=false;try{$service->read('sk');}catch(RuntimeException $e){$blocked=$e->getMessage()==='Feed is disabled.';}
check($blocked,'Disabled market retains explicit disabled response');
$enabledCz=$service->read('cz');check($enabledCz['metadata']['market']==='cz','Disabling SK leaves CZ available');fclose($enabledCz['handle']);
$service->config()->persist($availabilityConfig);
$oldToken = $v['CRON_TOKEN'];
Tools::$input = ['token'=>'fixture-csrf','jooim_portfolio_shop'=>'1','rotateHeureka'=>1]; $module->getContent();
check(!$config->acceptsToken($oldToken), 'Token rotation invalidates old URL');
$v = $config->values(); $v['ENABLED'] = 0; $config->persist($v);
foreach ([function () use ($service) { $service->read(); }, function () use ($service) { $service->run(); }] as $f) { $blocked = false; try { $f(); } catch (RuntimeException $e) { $blocked = true; } check($blocked, 'Disabled feed unavailable'); }
check($module->hookDisplayProductAdditionalInfo(['product'=>['quantity'=>5]]) !== '', 'Feed disable keeps delivery hook');
Shop::$scope = 2;
check(str_contains($module->getContent(), 'WARNING:'), 'Group context is read only');
check($module->hookDisplayFooter([]) === 'views/templates/hook/footer.tpl', 'Footer preserved');
Shop::$scope = 1; $context->employee->allow = false;
check(str_contains($module->getContent(), 'Access denied.'), 'Unauthorized employee cannot access secret or actions');
$context->employee->allow = true;
require __DIR__.'/../upgrade/upgrade-1.01.00.php';
$before = $config->values();
check(upgrade_module_1_01_00($module), 'Native upgrade succeeds');
check($config->values() === $before, 'Upgrade preserves existing merchant configuration');
check($other->values()['IN_STOCK_DAYS'] === '0' && strlen($other->values()['CRON_TOKEN']) === 64, 'Upgrade initializes separate shop');
check(upgrade_module_1_01_00($module) && $config->values() === $before, 'Upgrade is idempotent');
// Quality metadata is compatible with old JSON and scoped by market.
$context->shop->id=1; Shop::$scope=1; Tools::$input=[];
$v=$config->values(); $v['ENABLED']=1; $config->persist($v);
$raw=json_decode(Configuration::$values[1]['JOOHEUREKA_CONFIG'],true);$raw['schema']=1;
unset($raw['SK_QUALITY'],$raw['CZ_QUALITY'],$raw['SK_OVERRIDE_REVISION'],$raw['CZ_OVERRIDE_REVISION']);
Configuration::$values[1]['JOOHEUREKA_CONFIG']=json_encode($raw);
$base=$config->values();check($base['SK_QUALITY']===JooboxHeurekaQuality::defaults(),'Schema 1 receives safe defaults');
$sk=$config->signature('sk');$cz=$config->signature('cz');
$priorFormat=[$config->shopId(),$config->market('sk',$base),$base['ONLY_STOCK'],$base['BACKORDER'],$base['IN_STOCK_DAYS'],$base['OUT_STOCK_DAYS'],'1.01.00',['content_rules'=>1,'content'=>JooboxHeurekaContent::options($base,'sk')]];
check($sk!==hash('sha256',json_encode($priorFormat)),'Features and mandatory PRODUCT cleanup invalidate old export fingerprints');
$changed=$base;$changed['SK_QUALITY']['normalize']=1;
check($config->signature('sk',$changed)!==$sk && $config->signature('cz',$changed)===$cz,'Market quality fingerprint isolation');
$normalizing=$base;$normalizing['SK_QUALITY']['normalize']=1;
$market=$config->market('sk',$normalizing);
$oldParts=[$config->shopId(),$market,$normalizing['ONLY_STOCK'],$normalizing['BACKORDER'],$normalizing['IN_STOCK_DAYS'],$normalizing['OUT_STOCK_DAYS'],'1.01.00',['quality'=>1,'options'=>$normalizing['SK_QUALITY'],'override_revision'=>0]];
$oldParts[]=['content_rules'=>1,'content'=>JooboxHeurekaContent::options($normalizing,'sk')];
check($config->signature('sk',$normalizing)!==hash('sha256',json_encode($oldParts)),'Terminal-cleanup policy invalidates previously normalized snapshots');
$changed=$base;$changed['SK_CONTENT']['fallback_brand']='Verified fallback';
check($config->signature('sk',$changed)!==$sk && $config->signature('cz',$changed)===$cz,'Content policy fingerprint isolated by market');
$blocked=false;try { $config->saveInput(['SK_CONTENT'=>['product_map'=>[]]]); } catch (RuntimeException $e) { $blocked=true; }
check($blocked,'Settings POST cannot inject verified content mappings');
$changed=$base;$changed['SK_SHIPPING']=['enabled'=>0,'carriers'=>[101=>['code'=>'DPD','cod'=>'']]];
check($config->signature('sk',$changed)!==$sk && $config->signature('cz',$changed)===$cz,'Shipping fingerprint isolated by market');
$badShipping=false;try { $config->saveInput(['SK_SHIPPING'=>['enabled'=>0,'carriers'=>[999=>['code'=>'DPD','cod'=>'']]]]); } catch (RuntimeException $e) { $badShipping=true; }
check($badShipping,'Shipping mappings must reference current shop carriers');
$changed=$base;$changed['SK_OVERRIDE_REVISION']=1;
check($config->signature('sk',$changed)!==$sk && $config->signature('cz',$changed)===$cz,'Override revision fingerprint isolation');
$changed=$base;$changed['SK_QUALITY']['duplicates']=1;$config->persist($changed);
check($service->run('sk')['sk']['status']==='Ready','Generation publishes a quality report');
$report=$service->storage()->report($changed,'sk');check(strpos(stream_get_contents($report),'productname')!==false,'Private diagnostic CSV');fclose($report);
$config->persist($base);
foreach ([['qualityAction'=>'report','quality_market'=>'sk'],['qualityAction'=>'export','quality_market'=>'sk','token'=>'bad','jooim_portfolio_shop'=>'1'],['qualityAction'=>'save','quality_market'=>'sk','token'=>'fixture-csrf','jooim_portfolio_shop'=>'2']] as $input) {
 Tools::$input=$input;check(str_contains($module->getContent(),'Invalid request.'),'Quality actions require CSRF and shop binding');
}
Tools::$input=[];
require_once __DIR__.'/../upgrade/upgrade-1.01.00.php';$before=$config->values();
check(upgrade_module_1_01_00($module) && upgrade_module_1_01_00($module),'Quality upgrade idempotent');
check($config->values()===$before,'Quality upgrade retains tokens, configuration and revisions');
$v=$config->values();$v['ENABLED']=1;$config->persist($v);
$new=$v;$new['ENABLED']=0;Configuration::$pending=[1=>['JOOHEUREKA_CONFIG'=>json_encode(array_merge($new,['schema'=>2,'shop'=>1]))]];
$blocked=false;try { $service->run('sk'); } catch (RuntimeException $e) { $blocked=true; }
check($blocked && !$config->values()['ENABLED'],'Refresh under shop lock observes a competing configuration change');
$config->persist($v);
echo "PASS: version, configuration/migration, UI, CSRF, shop binding, markets, public snapshot, cron authorization/rotation, enablement and delivery.\n";
} finally { cleanup(_PS_ROOT_DIR_); }
