<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';

/** Read-only, bounded Features loading; variant attributes win name conflicts. */
class JooboxHeurekaParameters
{
    const BATCH_SIZE=200;
    public static function products($ids,$shop,$language)
    {
        $batch=[];
        foreach ($ids as $id) {
            $batch[]=(int) $id;
            if (count($batch)===self::BATCH_SIZE) { yield from self::batch($batch,$shop,$language);$batch=[]; }
        }
        if ($batch) { yield from self::batch($batch,$shop,$language); }
    }
    private static function batch(array $ids,$shop,$language)
    {
        $features=self::load($ids,$shop,$language);
        foreach ($ids as $id) { yield [$id,$features[$id]??[]]; }
    }
    public static function load(array $ids,$shop,$language)
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static function ($id) { return $id>0; })));
        if (!$ids) { return []; }
        if (count($ids)>self::BATCH_SIZE) { throw new RuntimeException('Catalog query failed.'); }
        $rows=Db::getInstance()->executeS('SELECT fp.id_product,fl.name AS `group`,fvl.value
            FROM `'._DB_PREFIX_.'feature_product` fp
            INNER JOIN `'._DB_PREFIX_.'product_shop` ps ON ps.id_product=fp.id_product AND ps.id_shop='.(int) $shop.'
            INNER JOIN `'._DB_PREFIX_.'feature` f ON f.id_feature=fp.id_feature
            INNER JOIN `'._DB_PREFIX_.'feature_shop` fs ON fs.id_feature=f.id_feature AND fs.id_shop='.(int) $shop.'
            INNER JOIN `'._DB_PREFIX_.'feature_lang` fl ON fl.id_feature=f.id_feature AND fl.id_lang='.(int) $language.'
            INNER JOIN `'._DB_PREFIX_.'feature_value` fv ON fv.id_feature_value=fp.id_feature_value AND fv.id_feature=fp.id_feature
            INNER JOIN `'._DB_PREFIX_.'feature_value_lang` fvl ON fvl.id_feature_value=fv.id_feature_value AND fvl.id_lang='.(int) $language.'
            WHERE fp.id_product IN ('.implode(',',$ids).') ORDER BY fp.id_product,f.position,f.id_feature,fv.id_feature_value',true,false);
        if ($rows===false) { throw new RuntimeException('Catalog query failed.'); }
        $out=[];
        foreach ($rows as $row) { $out[(int) $row['id_product']][]=['group'=>(string) $row['group'],'value'=>(string) $row['value']]; }
        return $out;
    }
    private static function text($value)
    {
        return trim(preg_replace('/[\p{Z}\s]+/u',' ',JooboxHeurekaQuality::xmlText((string) $value)));
    }
    public static function merge(array $variant,array $features)
    {
        $result=[];$seen=[];$variantNames=[];
        foreach ([$variant,$features] as $index=>$parameters) {
            foreach ($parameters as $parameter) {
                $name=self::text($parameter['group']??'');$value=self::text($parameter['value']??'');
                if ($name==='' || $value==='') { continue; }
                $nameKey=mb_strtolower($name,'UTF-8');
                if ($index===1 && isset($variantNames[$nameKey])) { continue; }
                if ($index===0) { $variantNames[$nameKey]=true; }
                $pair=json_encode([$name,$value],JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (!isset($seen[$pair])) { $result[]=['group'=>$name,'value'=>$value];$seen[$pair]=true; }
            }
        }
        return $result;
    }
}
