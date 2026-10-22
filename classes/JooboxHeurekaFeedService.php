<?php
if (!defined('_PS_VERSION_')) { exit; }
class JooboxHeurekaFeedService
{
    private $module;
    private $context;
    private $config;
    private $storage;
    public function __construct($module, $context, ?JooboxHeurekaStorage $storage = null)
    {
        $this->module = $module; $this->context = $context;
        $this->config = new JooboxHeurekaConfig($context->shop->id, $context->shop->id_shop_group);
        $this->storage = $storage ?: new JooboxHeurekaStorage(_PS_ROOT_DIR_, $context->shop->id);
    }
    public function config() { return $this->config; }
    public function storage() { return $this->storage; }
    private function allowed(array $v, $cron, $token)
    {
        if (!$this->module->active || !$v['ENABLED']) { throw new RuntimeException('Feed is disabled.'); }
        if ($cron && (!$v['CRON_ENABLED'] || !$this->config->acceptsToken($token))) { throw new RuntimeException('Unauthorized cron request.'); }
    }
    public function run($market = null, $cron = false, $token = null)
    {
        $this->allowed($this->config->values(), $cron, $token);
        if ($market !== null && !in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        $lock = $this->storage->lock();
        try {
            $this->allowed($this->config->values(), $cron, $token);
            $v = $this->config->initialize(); $result = [];
            foreach ($market === null ? ['sk','cz'] : [$market] as $name) {
                if (!$v[strtoupper($name).'_ENABLED']) {
                    if ($market !== null) { throw new RuntimeException('Feed is disabled.'); }
                    continue;
                }
                $started = microtime(true);
                try {
                    $settings = $this->config->market($name, $v);
                    $catalog = new JooboxHeurekaCatalog($this->context);
                    $generator = new JooboxHeurekaGenerator($this->module, $this->context);
                    $signature = $this->config->signature($name, $v);
                    $metadata = $this->storage->publish($v, $name, $signature, function ($handle) use ($catalog, $generator, $v, $settings) {
                        return $generator->writeStream($catalog->stream($v, $settings), $handle);
                    });
                    $status = ['status' => 'Ready', 'error' => '', 'items' => $metadata['count'], 'duration' => round(microtime(true) - $started, 3), 'time' => time()];
                } catch (Throwable $e) {
                    // Only known, translated operational reasons; never SQL, paths or token values.
                    $safe = ['Enable the required market currency in this shop.', 'Select an active shop language.', 'Catalog query failed.', 'Storage is not writable.', 'Storage is unavailable.', 'Unsafe storage path.', 'Generated XML is invalid.'];
                    $status = ['status' => 'Failed', 'error' => in_array($e->getMessage(), $safe, true) ? $e->getMessage() : 'Generation failed.', 'duration' => round(microtime(true) - $started, 3), 'time' => time()];
                }
                $this->saveStatus($name, $status);
                $result[$name] = $status;
            }
            if (!$result) { throw new RuntimeException('No market is enabled.'); }
            return $result;
        } finally { JooboxHeurekaStorage::unlock($lock); }
    }
    private function saveStatus($market, array $status)
    {
        $status['shop'] = (int) $this->context->shop->id;
        if (!Configuration::updateValue('JOOHEUREKA_STATUS_'.strtoupper($market), json_encode($status), false, (int) $this->context->shop->id_shop_group, (int) $this->context->shop->id)) { throw new RuntimeException('Generation status could not be saved.'); }
    }
    public function status($market)
    {
        if (!in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        $raw = Configuration::get('JOOHEUREKA_STATUS_'.strtoupper($market), null, (int) $this->context->shop->id_shop_group, (int) $this->context->shop->id);
        $status = json_decode((string) $raw, true);
        return is_array($status) && ($status['shop'] ?? null) === (int) $this->context->shop->id && in_array($status['status'] ?? '', ['Ready','Failed'], true) && isset($status['duration'], $status['error']) ? $status : ['status' => 'Never', 'error' => '', 'duration' => 0, 'time' => 0];
    }
    public function read($market = null)
    {
        $v = $this->config->values(); $this->allowed($v, false, null);
        $market = $market === null ? $v['LEGACY_MARKET'] : $market;
        if (!in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        if (!$v[strtoupper($market).'_ENABLED']) { throw new RuntimeException('Feed is disabled.'); }
        return $this->storage->snapshot($v, $market, $this->config->signature($market, $v));
    }
}
