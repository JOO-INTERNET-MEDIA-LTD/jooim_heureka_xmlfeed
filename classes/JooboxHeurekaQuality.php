<?php
if (!defined('_PS_VERSION_')) { exit; }

/** Pure policies: catalog values are inputs, never corrected in the database. */
class JooboxHeurekaQuality
{
    public static function defaults()
    {
        return ['policy'=>'legacy', 'fallback'=>'all', 'groups'=>[], 'normalize'=>0, 'ean_checksum'=>0, 'duplicates'=>0, 'product_match'=>0];
    }
    public static function options(array $settings, $market)
    {
        return array_replace(self::defaults(), $settings[strtoupper($market).'_QUALITY'] ?? []);
    }
    public static function validate($input)
    {
        if (!is_array($input) || array_diff(array_keys($input), array_keys(self::defaults()))) { throw new RuntimeException('Invalid request.'); }
        $v = array_replace(self::defaults(), $input);
        if (!in_array($v['policy'], ['legacy','product','all','selected','approved'], true)
            || !in_array($v['fallback'], ['legacy','product','all','selected'], true)) { throw new RuntimeException('Invalid request.'); }
        foreach (['normalize','ean_checksum','duplicates','product_match'] as $key) {
            if (!in_array($v[$key], [0,1,'0','1'], true)) { throw new RuntimeException('Invalid request.'); }
            $v[$key] = (int) $v[$key];
        }
        if (!is_array($v['groups']) || count($v['groups']) > 200) { throw new RuntimeException('Invalid request.'); }
        $groups = [];
        foreach ($v['groups'] as $id) {
            if (!is_scalar($id) || (!preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) || (float) $id>4294967295)) { throw new RuntimeException('Invalid request.'); }
            $groups[] = (int) $id;
        }
        $v['groups'] = array_values(array_unique($groups)); sort($v['groups'], SORT_NUMERIC);
        if (($v['policy'] === 'selected' || ($v['policy'] === 'approved' && $v['fallback'] === 'selected')) && !$v['groups']) { throw new RuntimeException('Select at least one attribute group.'); }
        return $v;
    }
    public static function xmlText($value)
    {
        if (!is_string($value) || !preg_match('//u', $value)) { return ''; }
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
    }
    public static function normalize($value, $terminalPeriods = true)
    {
        $value = trim(preg_replace('/[\p{Z}\s]+/u', ' ', self::xmlText($value)));
        // Remove the complete mixed suffix in one pass; interior punctuation remains untouched.
        if ($terminalPeriods) { return preg_replace('/[\p{Z}\s.,;:]+$/u', '', $value); }
        $value = preg_replace('/[\s,;:]+$/u', '', trim($value));
        return preg_replace('/\s+\.$/u', '', $value);
    }
    public static function ean($value, $checksum)
    {
        $value = (string) $value;
        if (!preg_match('/^[0-9]{13}$/D', $value)) { return ''; }
        if (!$checksum) { return $value; }
        $sum = 0;
        for ($i=0; $i<12; ++$i) { $sum += (int) $value[$i] * ($i % 2 ? 3 : 1); }
        return (10 - $sum % 10) % 10 === (int) $value[12] ? $value : '';
    }
    public static function attributes(array $attributes)
    {
        usort($attributes, static function ($a, $b) {
            return [(int) ($a['id_group'] ?? 0), (int) ($a['id_attribute'] ?? 0), (string) $a['value']]
                <=> [(int) ($b['id_group'] ?? 0), (int) ($b['id_attribute'] ?? 0), (string) $b['value']];
        });
        return $attributes;
    }
    public static function title($name, $brand, array $attributes, array $options, $legacy, $override = null)
    {
        $policy = $options['policy'];
        if ($policy === 'approved' && is_string($override) && self::validOverride($override)) {
            $title = $override;
        } else {
            if ($policy === 'approved') { $policy = $options['fallback']; }
            if ($policy === 'legacy') { $title = $legacy; }
            else {
                $title = ($brand && mb_stripos($name, $brand, 0, 'UTF-8') === false ? $brand.' ' : '').$name;
                $values = []; $seen = [];
                foreach (self::attributes($attributes) as $a) {
                    if ($policy === 'product' || ($policy === 'selected' && !in_array((int) ($a['id_group'] ?? 0), $options['groups'], true))) { continue; }
                    $value = self::normalize((string) $a['value'], (bool) $options['normalize']); $key = mb_strtolower($value, 'UTF-8');
                    // Whole-token boundary avoids dropping 20 mm because 120 mm is in the model name.
                    $represented = $value !== '' && preg_match('/(?<![\pL\pN])'.preg_quote($value, '/').'(?![\pL\pN])/iu', $title);
                    if ($value !== '' && !isset($seen[$key]) && !$represented) { $values[] = $value; $seen[$key] = true; }
                }
                if ($values) { $title = rtrim($title, " \t\n\r\0\x0B,;:"); $title .= (preg_match('/[-–—]$/u',$title) ? ' ' : ' - ').implode(', ', $values); }
            }
        }
        if ($options['normalize']) { $title = self::normalize($title); }
        $title = mb_substr($title, 0, 200, 'UTF-8');
        // Truncation may expose punctuation that was previously inside the name.
        return $options['normalize'] ? self::normalize($title) : $title;
    }
    public static function validOverride($value)
    {
        return is_string($value) && preg_match('//u', $value) && trim($value) !== ''
            && mb_strlen($value, 'UTF-8') <= 200 && self::xmlText($value) === $value;
    }
    public static function csvCell($value)
    {
        $value = (string) $value;
        return preg_match('/^[\p{Z}\p{Cc}\p{Cf}\s]*[=+@\-]/u', $value) || preg_match('/^[\t\r\n]/', $value) ? "'".$value : $value;
    }
}
