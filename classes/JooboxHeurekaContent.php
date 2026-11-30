<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';

/** Feed-only content rules. All saved data remains bound to shop/market/language. */
class JooboxHeurekaContent
{
    public static function defaults()
    {
        return ['fallback_brand'=>'OEM','include_without_ean'=>1,'description_source'=>'smart','description_min'=>40,
            'category_mode'=>'legacy','exclude_missing_category'=>0,'exclude_bad_description'=>0,'exclude_missing_brand'=>0,
            'category_map'=>[],'product_map'=>[]];
    }
    public static function options(array $settings,$market)
    {
        return array_replace(self::defaults(),$settings[strtoupper($market).'_CONTENT']??[]);
    }
    public static function validate($input)
    {
        if (!is_array($input) || array_diff(array_keys($input),array_keys(self::defaults()))) { throw new RuntimeException('Invalid request.'); }
        $v=array_replace(self::defaults(),$input);
        if (!is_string($v['fallback_brand']) || mb_strlen($v['fallback_brand'],'UTF-8')>100 || JooboxHeurekaQuality::xmlText($v['fallback_brand'])!==$v['fallback_brand']) { throw new RuntimeException('Invalid request.'); }
        $v['fallback_brand']=trim($v['fallback_brand']);
        foreach (['include_without_ean','exclude_missing_category','exclude_bad_description','exclude_missing_brand'] as $key) {
            if (!in_array($v[$key],[0,1,'0','1'],true)) { throw new RuntimeException('Invalid request.'); } $v[$key]=(int) $v[$key];
        }
        if (!in_array($v['description_source'],['short','full','smart'],true) || !in_array($v['category_mode'],['legacy','mapped'],true)
            || !is_scalar($v['description_min']) || !ctype_digit((string) $v['description_min']) || (int) $v['description_min']>1000) { throw new RuntimeException('Invalid request.'); }
        $v['description_min']=(int) $v['description_min'];
        foreach (['category_map','product_map'] as $key) {
            if (!is_array($v[$key]) || count($v[$key])>1000) { throw new RuntimeException('Content mapping limit exceeded.'); }
            foreach ($v[$key] as $id=>$row) {
                if (!preg_match($key==='category_map'?'/^[1-9][0-9]{0,9}$/D':'/^[1-9][0-9]{0,9}-[0-9]{1,10}$/D',(string) $id) || !is_array($row) || !isset($row['language']) || !ctype_digit((string) $row['language']) || (int) $row['language']<1) { throw new RuntimeException('Invalid mapping identity.'); }
                foreach (explode('-',(string) $id) as $part) { if ((float) $part>4294967295) { throw new RuntimeException('Invalid mapping identity.'); } }
                if ((float) $row['language']>4294967295) { throw new RuntimeException('Invalid mapping identity.'); }
                $allowed=$key==='category_map'?['language','category']:['language','category','description','ean','brand','snapshot'];
                if (array_diff(array_keys($row),$allowed)) { throw new RuntimeException('Invalid request.'); }
                foreach ($row as $field=>$value) {
                    if ($field==='language') { continue; }
                    if ($field==='snapshot') { if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/D',$value)) { throw new RuntimeException('Invalid mapping identity.'); } continue; }
                    if (!is_string($value) || JooboxHeurekaQuality::xmlText($value)!==$value || mb_strlen($value,'UTF-8')>($field==='description'?8000:($field==='category'?1000:100))) { throw new RuntimeException('Invalid request.'); }
                    if ($field==='ean' && $value!=='' && JooboxHeurekaQuality::ean($value,true)==='') { throw new RuntimeException('Invalid EAN values'); }
                }
            }
            ksort($v[$key],SORT_NATURAL);
        }
        if (strlen(json_encode($v,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))>1048576) { throw new RuntimeException('Content mapping limit exceeded.'); }
        return $v;
    }
    public static function text($html)
    {
        $html=preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is',' ',(string) $html);
        $html=preg_replace('#</?(?:p|div|li|ul|ol|br|h[1-6]|table|tr|td|th|section)\b[^>]*>#i',' ',$html);
        $text=html_entity_decode(strip_tags($html),ENT_QUOTES | ENT_HTML5,'UTF-8');
        return trim(preg_replace('/[\p{Z}\s]+/u',' ',JooboxHeurekaQuality::xmlText($text)));
    }
    public static function description($short,$full,$name,array $v)
    {
        $short=self::text($short); $full=self::text($full);
        if ($v['description_source']==='short') { $chosen=$short!==''?$short:$full; }
        elseif ($v['description_source']==='full') { $chosen=$full!==''?$full:$short; }
        else { $chosen=self::badDescription($short,$name,$v['description_min']) && $full!=='' ? $full : $short; }
        return $chosen!=='' ? $chosen : self::text($name);
    }
    public static function badDescription($text,$name,$minimum)
    {
        return $text==='' || mb_strlen($text,'UTF-8')<(int) $minimum || mb_strtolower(trim($text),'UTF-8')===mb_strtolower(trim(self::text($name)),'UTF-8');
    }
    public static function override(array $v,$product,$attribute,$language,$snapshot=null)
    {
        $out=[];
        foreach ([(int) $product.'-0',(int) $product.'-'.(int) $attribute] as $key) {
            $row=$v['product_map'][$key]??[];
            if ((int) ($row['language']??0)===(int) $language && is_string($snapshot) && isset($row['snapshot']) && hash_equals($row['snapshot'],$snapshot)) { foreach ($row as $field=>$value) { if (!in_array($field,['language','snapshot'],true) && $value!=='') { $out[$field]=$value; } } }
        }
        return $out;
    }
    public static function category(array $v,$default,array $assigned,$language,$legacy,$override=null)
    {
        if (is_string($override) && $override!=='') { return [$override,[]]; }
        if ($v['category_mode']==='mapped') {
            $pick=static function ($id) use ($v,$language) { $r=$v['category_map'][(int) $id]??[]; return (int) ($r['language']??0)===(int) $language ? ($r['category']??'') : ''; };
            if ($path=$pick($default)) { return [$path,[]]; }
            $paths=[]; foreach ($assigned as $id) { if ($path=$pick($id)) { $paths[$path]=true; } }
            if (count($paths)===1) { return [key($paths),[]]; }
            if (count($paths)>1) { return [$legacy,['ambiguous_category']]; }
        }
        return [$legacy,$legacy===''?['missing_category']:(strpos($legacy,'|')===false?['single_level_category']:[])];
    }
    public static function taxonomy($market)
    {
        if (!in_array($market,['sk','cz'],true)) { throw new RuntimeException('Invalid market.'); }
        static $cache=[];
        if (!isset($cache[$market])) {
            $data=json_decode(file_get_contents(__DIR__.'/../views/data/heureka-categories-'.$market.'.json'),true,16,JSON_THROW_ON_ERROR);
            $cache[$market]=$data['categories'];
        }
        return $cache[$market];
    }
}
