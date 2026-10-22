<?php
if (!defined('_PS_VERSION_')) { exit; }

/** One atomic configuration document per shop; never accept a request shop ID. */
class JooboxHeurekaConfig
{
    private $shop;
    private $group;
    public function __construct($shop, $group) { $this->shop = (int) $shop; $this->group = (int) $group; }
    public function shopId() { return $this->shop; }
    private function native($key) { return Configuration::get($key, null, $this->group, $this->shop); }
    public function languages() { return Language::getLanguages(true, $this->shop); }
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
            'OUT_STOCK_DAYS' => '7', 'EXPORT_DIR' => 'heureka-feed', 'CRON_ENABLED' => 0,
            'CRON_TOKEN' => '', 'STORAGE_ID' => '',
        ];
        $raw = $this->native('JOOHEUREKA_CONFIG');
        if ($raw !== false && $raw !== null && $raw !== '') {
            $saved = json_decode((string) $raw, true);
            if (!is_array($saved) || ($saved['schema'] ?? null) !== 1 || !isset($saved['shop'])) { throw new RuntimeException('Invalid stored configuration.'); }
            // PrestaShop may fall back to a group/global value. Never inherit another shop's document.
            if ((int) $saved['shop'] === $this->shop) {
                $values = array_replace($values, array_intersect_key($saved, $values));
            }
        }
        return $values;
    }
    public function persist(array $values)
    {
        $payload = json_encode(array_merge($values, ['schema' => 1, 'shop' => $this->shop]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
        return hash('sha256', json_encode([$this->shop, $m, $v['ONLY_STOCK'], $v['BACKORDER'], $v['IN_STOCK_DAYS'], $v['OUT_STOCK_DAYS'], '1.01.00']));
    }
    public function acceptsToken($token)
    {
        $expected = $this->values()['CRON_TOKEN'];
        return is_string($token) && is_string($expected) && strlen($expected) === 64 && strlen($token) === 64 && hash_equals($expected, $token);
    }
}
