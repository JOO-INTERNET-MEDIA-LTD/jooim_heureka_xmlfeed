<?php
set_error_handler(static function ($n,$s,$f,$l) { if (error_reporting() & $n) { throw new ErrorException($s,0,$n,$f,$l); }return true; });
define('_PS_VERSION_','9.0.0');
require __DIR__.'/../classes/JooboxHeurekaProductName.php';
$n=0;function pnCheck($ok,$label) { global $n;++$n;if (!$ok) { throw new RuntimeException($label); } }
$cases=[
 ['*** AKU vŕtačka FESTA ***','AKU vŕtačka FESTA'],['Kladivo 700 g !!!','Kladivo 700 g'],['!!! VÝPREDAJ !!! Skrutkovač','VÝPREDAJ Skrutkovač'],['Záhradná hadica     20 m','Záhradná hadica 20 m'],['** Rebrík AL 3x7 **','Rebrík AL 3x7'],
 ['Skrutka M8×40','Skrutka M8×40'],['Vrták 6,5 mm HSS-Co','Vrták 6,5 mm HSS-Co'],['Hadica 1/2"','Hadica 1/2"'],['Kľúč 10–13 mm','Kľúč 10–13 mm'],['Skrutkovač PH2/PZ2','Skrutkovač PH2/PZ2'],['Rebrík 3x7','Rebrík 3x7'],['Batéria 18 V Li-Ion','Batéria 18 V Li-Ion'],['Sada 4*4','Sada 4*4'],['Vrták SDS+ 45° Ø6 mm','Vrták SDS+ 45° Ø6 mm'],['Model A!B','Model A!B'],['Model*','Model*'],['Napätie ±5 V ≤12 V','Napätie ±5 V ≤12 V'],
 ['<b>Žltý</b> &amp;amp; <i>modrý</i>','Žltý & modrý'],['&lt;b&gt;Náradie&lt;/b&gt;','Náradie'],['<script>unsafe()</script><p>Tool</p><p>kit</p>','Tool kit'],['Tool - | - set','Tool - set'],["A\tB\nC\u{00a0}D",'A B C D'],["Name\x01 tool",'Name tool'],['Jack &am<b></b>p; Jill','Jack & Jill'],['★ Kladivo ☆','Kladivo'],['Model <M8>','Model <M8>'],['***','***'],['&amp;lt;b&amp;gt;Tool&amp;lt;/b&amp;gt;','Tool']
];
foreach ($cases as [$input,$expected]) {
 $r=JooboxHeurekaProductName::audit($input);
 pnCheck($r['normalized']===$expected,'Expected PRODUCT: '.$input);
 pnCheck(JooboxHeurekaProductName::normalizeProductNameForHeureka($r['normalized'])===$r['normalized'],'Idempotent PRODUCT: '.$input);
 pnCheck(preg_match('//u',$r['normalized'])===1 && JooboxHeurekaQuality::xmlText($r['normalized'])===$r['normalized'],'UTF-8/XML safe');
 pnCheck($r['changed']===($input!==$expected),'Accurate changed flag');
}
pnCheck(in_array('ambiguous_asterisk',JooboxHeurekaProductName::audit('Sada 4*4')['review'],true),'Ambiguous star reviewed');
pnCheck(in_array('ambiguous_exclamation',JooboxHeurekaProductName::audit('Model A!B')['review'],true),'Ambiguous exclamation reviewed');
pnCheck(JooboxHeurekaProductName::audit('Vrták SDS+ Ø6 mm')['review']===[],'Technical symbols preserved without inventing fixes');
pnCheck(in_array('ambiguous_plus',JooboxHeurekaProductName::audit('Píla + listy')['review'],true),'Bundle plus retained for review');
pnCheck(JooboxHeurekaProductName::audit('***')['normalized']==='***' && in_array('empty_result',JooboxHeurekaProductName::audit('***')['review'],true),'Empty cleanup keeps source and reports manual review');
pnCheck(JooboxHeurekaProductName::audit("\x01",'Existing safe title')['normalized']==='Existing safe title','Existing fallback used');
pnCheck(JooboxHeurekaProductName::audit("\xff tool")['review']!==[],'Invalid UTF-8 is marked for review');
// Composed cleanup cases expose entity and separator boundaries after earlier transformations.
foreach (['***','!!!','<b>','&amp;amp;',' - | - ',"\x01",'  '] as $a) {
 foreach (['4*4','Hadica 1/2"','Tool','***','&lt;i&gt;Náradie&lt;/i&gt;'] as $b) {
  $value=JooboxHeurekaProductName::normalizeProductNameForHeureka($a.$b.$a);
  pnCheck(JooboxHeurekaProductName::normalizeProductNameForHeureka($value)===$value,'Composed idempotence');
 }
}
echo "PASS $n PRODUCT cleanup/idempotence/technical-symbol assertions\n";
