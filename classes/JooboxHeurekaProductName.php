<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';

/** PRODUCT-only cleanup. Never called when choosing or approving PRODUCTNAME. */
class JooboxHeurekaProductName
{
    public static function normalizeProductNameForHeureka(string $name,string $fallback=''): string
    {
        return self::audit($name,$fallback)['normalized'];
    }
    public static function audit(string $name,string $fallback=''): array
    {
        $rules=[];$review=[];
        if (!preg_match('//u',$name)) { $rules[]='invalid_utf8';$review[]='invalid_utf8'; }
        $value=mb_scrub($name,'UTF-8');
        // Every changing pass reduces the text; repeat to a fixed point for encoded/nested markup.
        do {
            $before=$value;
            $next=html_entity_decode($value,ENT_QUOTES | ENT_HTML5,'UTF-8');
            if ($next!==$value) { $rules[]='html_entities'; }$value=$next;
            $next=preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is',' ',$value);
            $next=preg_replace('#</?(?:p|div|br|li|ul|ol|h[1-6]|table|tr|td|th|section)\b[^>]*>#i',' ',$next);
            $next=preg_replace('#</?(?:b|strong|em|i|u|s|span|font|small|a|sup|sub)\b[^>]*>#i','',$next);
            if ($next!==$value) { $rules[]='html_tags'; }$value=$next;
            $next=JooboxHeurekaQuality::xmlText($value);
            if ($next!==$value) { $rules[]='xml_controls'; }$value=$next;
            $next=trim(preg_replace('/[\p{Z}\s]+/u',' ',$value));
            if ($next!==$value) { $rules[]='whitespace'; }$value=$next;
            // Repeated edge decoration is unambiguous; single attached model symbols survive.
            $next=preg_replace('/^(?:[*!★☆✦✧❖]{2,}|[★☆✦✧❖]+)\s*|\s*(?:[*!★☆✦✧❖]{2,}|[★☆✦✧❖]+)$/u','',$value);
            if ($next!==$value) { $rules[]='edge_decoration'; }$value=$next;
            $next=preg_replace('/(?<!\S)(?:!+|\*{2,})(?!\S)/u',' ',$value);
            if ($next!==$value) { $rules[]='standalone_decoration'; }$value=$next;
            $next=preg_replace_callback('/(?<!\S)([-–—|,;:])(?:\s*[-–—|,;:])+(?!\S)/u',static function ($m) { return $m[1]; },$value);
            if ($next!==$value) { $rules[]='repeated_separators'; }$value=$next;
        } while ($value!==$before);
        if ($value==='') {
            // Keep an existing source name instead of manufacturing a replacement.
            $value=trim(JooboxHeurekaQuality::xmlText(mb_scrub($name,'UTF-8')));
            if ($value==='') { $value=trim(JooboxHeurekaQuality::xmlText(mb_scrub($fallback,'UTF-8'))); }
            if ($value!=='') { $rules[]='empty_result_fallback'; }
            $review[]='empty_result';
        }
        if (strpos($value,'*')!==false) { $review[]='ambiguous_asterisk'; }
        if (strpos($value,'!')!==false) { $review[]='ambiguous_exclamation'; }
        if (preg_match('/(?<!\S)\+(?!\S)/u',$value)) { $review[]='ambiguous_plus'; }
        if (preg_match('/<[^>]+>/u',$value)) { $review[]='ambiguous_markup'; }
        if (preg_match('/[-–—|,;:]{2,}/u',$value)) { $review[]='ambiguous_separators'; }
        return ['original'=>$name,'normalized'=>$value,'rules'=>array_values(array_unique($rules)),
            'changed'=>$value!==$name,'review'=>array_values(array_unique($review))];
    }
}
