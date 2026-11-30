<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';
require_once __DIR__.'/JooboxHeurekaContent.php';
require_once __DIR__.'/JooboxHeurekaShipping.php';

/** One atomic configuration document per shop; never accept a request shop ID. */
class JooboxHeurekaConfig
{
    private $shop;
    private $group;
    public function __construct($shop, $group) { $this->shop = (int) $shop; $this->group = (int) $group; }
    public function shopId() { return $this->shop; }
    /** Refresh native in-request values after acquiring the mutation/generation lock. */
    public function refresh()
    {
        if (method_exists('Configuration','loadConfiguration')) { Configuration::loadConfiguration(); }
        return $this->values();
    }
    private function native($key) { return Configuration::get($key, null, $this->group, $this->shop); }
    public function languages() { return Language::getLanguages(true, $this->shop); }
    public function attributeGroups($lang)
    {
        $rows=Db::getInstance()->executeS('SELECT ag.id_attribute_group,agl.name FROM `'._DB_PREFIX_.'attribute_group` ag INNER JOIN `'._DB_PREFIX_.'attribute_group_lang` agl ON agl.id_attribute_group=ag.id_attribute_group AND agl.id_lang='.(int) $lang.' ORDER BY ag.position,ag.id_attribute_group');
        if ($rows===false) { throw new RuntimeException('Quality data is unavailable.'); } return $rows;
    }
    public function currency($market)
    {
        $iso = $market === 'sk' ? 'EUR' : 'CZK';
        foreach (Currency::getCurrencies(false, true) as $row) {
            if ($row['iso_code'] !== $iso) { continue; }
            $currency = new Currency((int) $row['id_currency']);
            if (Validate::isLoadedObject($currency) && $currency->active && !$currency->deleted && $currency->isAssociatedToShop($this->shop)) { return $currency; }
        }
        throw new RuntimeException('Enable the required market currency in this shop.');
    }
    public function values()
    {
        $defaultCurrency = new Currency((int) $this->native('PS_CURRENCY_DEFAULT'));
        $legacyMarket = $defaultCurrency->iso_code === 'CZK' ? 'cz' : 'sk';
        $legacyDays = $this->native('JOOHEUREKA_DAYS');
        $values = [
            'ENABLED' => 1, 'SK_ENABLED' => (int) ($defaultCurrency->iso_code === 'EUR'),
            'CZ_ENABLED' => (int) ($defaultCurrency->iso_code === 'CZK'),
            'SK_LANG' => (int) $this->native('PS_LANG_DEFAULT'), 'CZ_LANG' => (int) $this->native('PS_LANG_DEFAULT'),
            'LEGACY_MARKET' => $legacyMarket, 'ONLY_STOCK' => 1, 'BACKORDER' => 0,
            'IN_STOCK_DAYS' => $legacyDays === false || $legacyDays === null ? '0' : (string) $legacyDays,
            'OUT_STOCK_DAYS' => '7', 'EXPORT_DIR' => 'jooimxml/jooim_heureka_xmlfeed', 'CRON_ENABLED' => 0,
            'CRON_TOKEN' => '', 'STORAGE_ID' => '',
            'SK_QUALITY' => JooboxHeurekaQuality::defaults(), 'CZ_QUALITY' => JooboxHeurekaQuality::defaults(),
            'SK_OVERRIDE_REVISION' => 0, 'CZ_OVERRIDE_REVISION' => 0,
            'SK_CONTENT'=>JooboxHeurekaContent::defaults(),'CZ_CONTENT'=>JooboxHeurekaContent::defaults(),
            'SK_SHIPPING'=>JooboxHeurekaShipping::defaults(),'CZ_SHIPPING'=>JooboxHeurekaShipping::defaults(),
            'QUALITY_CSV_MAX_ROWS' => 500, 'QUALITY_CSV_MAX_BYTES' => 2097152,
        ];
        $raw = $this->native('JOOHEUREKA_CONFIG');
        if ($raw !== false && $raw !== null && $raw !== '') {
            $saved = json_decode((string) $raw, true);
            if (!is_array($saved) || !in_array($saved['schema'] ?? null, [1,2], true) || !isset($saved['shop'])) { throw new RuntimeException('Invalid stored configuration.'); }
            // PrestaShop may fall back to a group/global value. Never inherit another shop's document.
            if ((int) $saved['shop'] === $this->shop) {
                $values = array_replace($values, array_intersect_key($saved, $values));
            }
        }
        foreach (['SK','CZ'] as $prefix) {
            $values[$prefix.'_SHIPPING']=JooboxHeurekaShipping::validate($values[$prefix.'_SHIPPING'],strtolower($prefix));
            $values[$prefix.'_CONTENT']=JooboxHeurekaContent::validate($values[$prefix.'_CONTENT']);
            $quality=$values[$prefix.'_QUALITY'];
            if (!is_array($quality)) { throw new RuntimeException('Invalid stored configuration.'); }
            // Ignore unknown stored extension keys; POST still rejects unknown/invalid input.
            $values[$prefix.'_QUALITY'] = JooboxHeurekaQuality::validate(array_intersect_key($quality,JooboxHeurekaQuality::defaults()));
            if (!is_int($values[$prefix.'_OVERRIDE_REVISION']) || $values[$prefix.'_OVERRIDE_REVISION'] < 0) { throw new RuntimeException('Invalid stored configuration.'); }
        }
        return $values;
    }
    public function persist(array $values)
    {
        $payload = json_encode(array_merge($values, ['schema' => 2, 'shop' => $this->shop]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false || !Configuration::updateValue('JOOHEUREKA_CONFIG', $payload, false, $this->group, $this->shop)) { throw new RuntimeException('Settings could not be saved.'); }
    }
    public function initialize()
    {
        $v = $this->values();
        if ($v['STORAGE_ID'] === '') { $v['STORAGE_ID'] = bin2hex(random_bytes(24)); }
        if ($v['CRON_TOKEN'] === '') { $v['CRON_TOKEN'] = bin2hex(random_bytes(32)); }
        $this->persist($v);
        return $v;
    }
    public static function days($value, $optional = true)
    {
        if (!is_string($value) && !is_int($value)) { throw new RuntimeException('Enter whole delivery days from 0 to 365.'); }
        $value = (string) $value;
        if ($optional && $value === '') { return ''; }
        if (!preg_match('/^(0|[1-9][0-9]{0,2})$/D', $value) || (int) $value > 365) { throw new RuntimeException('Enter whole delivery days from 0 to 365.'); }
        return $value;
    }
    public function saveInput(array $input)
    {
        $v = $this->values();
        foreach (['ENABLED','SK_ENABLED','CZ_ENABLED','ONLY_STOCK','BACKORDER','CRON_ENABLED'] as $key) {
            $value = $input[$key] ?? '0';
            if (!in_array($value, ['0','1',0,1], true)) { throw new RuntimeException('Invalid request.'); }
            $v[$key] = (int) $value;
        }
        foreach (['SK','CZ'] as $prefix) {
            if (array_key_exists($prefix.'_SHIPPING',$input)) {
                $posted=$input[$prefix.'_SHIPPING'];
                if (!is_array($posted)) { throw new RuntimeException('Invalid shipping settings.'); }
                if (($posted['carriers']??null)==='') { $posted['carriers']=[]; }
                $v[$prefix.'_SHIPPING']=JooboxHeurekaShipping::validate($posted,strtolower($prefix));
                $available=array_map('intval',array_column(JooboxHeurekaShipping::carriers($this->shop,(int) ($input[$prefix.'_LANG']??$v[$prefix.'_LANG'])),'id_reference'));
                if (array_diff(array_keys($v[$prefix.'_SHIPPING']['carriers']),$available)) { throw new RuntimeException('Invalid shipping settings.'); }
                if ($v[$prefix.'_SHIPPING']['enabled']) { JooboxHeurekaShipping::country(strtolower($prefix),(int) ($input[$prefix.'_LANG']??$v[$prefix.'_LANG']),$this->shop); }
            }
            if (array_key_exists($prefix.'_CONTENT',$input)) {
                if (!is_array($input[$prefix.'_CONTENT']) || array_intersect(['category_map','product_map'],array_keys($input[$prefix.'_CONTENT']))) { throw new RuntimeException('Invalid request.'); }
                $v[$prefix.'_CONTENT']=JooboxHeurekaContent::validate(array_replace($v[$prefix.'_CONTENT'],$input[$prefix.'_CONTENT']));
            }
            if (array_key_exists($prefix.'_QUALITY', $input)) {
                $v[$prefix.'_QUALITY'] = JooboxHeurekaQuality::validate($input[$prefix.'_QUALITY']);
                $available = array_map('intval', array_column($this->attributeGroups((int) ($input[$prefix.'_LANG'] ?? $v[$prefix.'_LANG'])), 'id_attribute_group'));
                if (array_diff($v[$prefix.'_QUALITY']['groups'], $available)) { throw new RuntimeException('Select valid attribute groups.'); }
            }
        }
        foreach (['QUALITY_CSV_MAX_ROWS'=>[1,5000], 'QUALITY_CSV_MAX_BYTES'=>[1024,10485760]] as $key=>$range) {
            if (!array_key_exists($key,$input)) { continue; }
            if (!is_scalar($input[$key]) || !ctype_digit((string) $input[$key]) || (int) $input[$key]<$range[0] || (int) $input[$key]>$range[1]) { throw new RuntimeException('Invalid request.'); }
            $v[$key]=(int) $input[$key];
        }
        foreach (['SK_LANG','CZ_LANG'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_scalar($value) || !ctype_digit((string) $value)) { throw new RuntimeException('Select an active shop language.'); }
            $v[$key] = (int) $value;
        }
        $v['IN_STOCK_DAYS'] = self::days($input['IN_STOCK_DAYS'] ?? '');
        $v['OUT_STOCK_DAYS'] = self::days($input['OUT_STOCK_DAYS'] ?? '', false);
        if (!$v['ONLY_STOCK'] && $v['BACKORDER'] && (int) $v['OUT_STOCK_DAYS'] === 0) { throw new RuntimeException('Backorder delivery must be at least one day.'); }
        $v['EXPORT_DIR'] = JooboxHeurekaStorage::relative($input['EXPORT_DIR'] ?? '');
        $v['LEGACY_MARKET'] = $input['LEGACY_MARKET'] ?? '';
        if (!in_array($v['LEGACY_MARKET'], ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        if ($v['SK_ENABLED'] !== $v['CZ_ENABLED']) { $v['LEGACY_MARKET'] = $v['SK_ENABLED'] ? 'sk' : 'cz'; }
        foreach (['sk','cz'] as $market) { if ($v[strtoupper($market).'_ENABLED']) { $this->market($market, $v); } }
        if ($v['STORAGE_ID'] === '') { $v['STORAGE_ID'] = bin2hex(random_bytes(24)); }
        if ($v['CRON_TOKEN'] === '') { $v['CRON_TOKEN'] = bin2hex(random_bytes(32)); }
        // The caller validates storage and holds the shop lock before this one write.
        return $v;
    }
    public function market($market, ?array $values = null)
    {
        if (!in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        $v = $values === null ? $this->values() : $values;
        $lang = (int) $v[strtoupper($market).'_LANG'];
        if (!in_array($lang, array_map('intval', array_column($this->languages(), 'id_lang')), true)) { throw new RuntimeException('Select an active shop language.'); }
        $currency = $this->currency($market);
        return ['market' => $market, 'language' => $lang, 'currency' => (int) $currency->id, 'iso' => $currency->iso_code];
    }
    public function signature($market, ?array $v = null)
    {
        $v = $v === null ? $this->values() : $v;
        $m = $this->market($market, $v);
        $parts = [$this->shop, $m, $v['ONLY_STOCK'], $v['BACKORDER'], $v['IN_STOCK_DAYS'], $v['OUT_STOCK_DAYS'], '1.01.00'];
        $q=JooboxHeurekaQuality::options($v,$market); $revision=$v[strtoupper($market).'_OVERRIDE_REVISION'] ?? 0;
        // Preserve legacy snapshots when every new setting is at its compatibility default.
        if ($q !== JooboxHeurekaQuality::defaults() || $revision) { $parts[]=['quality'=>($q['normalize'] ? 2 : 1),'options'=>$q,'override_revision'=>$revision]; }
        $parts[]=['content_rules'=>1,'content'=>JooboxHeurekaContent::options($v,$market)];
        $parts[]=['export_format'=>2,'features'=>1,'product_name_cleanup'=>1];
        $shipping=$v[strtoupper($market).'_SHIPPING'];
        if ($shipping!==JooboxHeurekaShipping::defaults()) { $parts[]=['shipping_rules'=>1,'shipping'=>$shipping]; }
        return hash('sha256', json_encode($parts));
    }
    public function acceptsToken($token)
    {
        $expected = $this->values()['CRON_TOKEN'];
        return is_string($token) && is_string($expected) && strlen($expected) === 64 && strlen($token) === 64 && hash_equals($expected, $token);
    }
}
