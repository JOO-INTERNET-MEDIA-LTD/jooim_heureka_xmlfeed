<?php
// Pure synthetic content-policy tests. No shop bootstrap or network.
set_error_handler(static function ($n,$s,$f,$l) { if (error_reporting() & $n) { throw new ErrorException($s,0,$n,$f,$l); } return true; });
define('_PS_VERSION_','9.0.0');
require __DIR__.'/../classes/JooboxHeurekaContent.php';
$checks=0;
function assertContent($ok,$label) { global $checks; ++$checks;if (!$ok) { throw new RuntimeException($label); } }
function rejectContent(callable $f) { try { $f(); } catch (RuntimeException $e) { assertContent(true,'Rejected invalid content');return; } assertContent(false,'Expected invalid content rejection'); }
$c=JooboxHeurekaContent::defaults();
assertContent($c['fallback_brand']==='OEM' && $c['include_without_ean']===1,'Approved defaults');
foreach (['sk','cz'] as $market) {
 $tree=JooboxHeurekaContent::taxonomy($market);
 assertContent(count($tree)>3000,'Official tree populated');
 foreach ($tree as $id=>$path) { assertContent(ctype_digit((string) $id) && strpos($path,'Heureka.'.$market.' | ')===0,'Market tree isolation'); }
}
assertContent(JooboxHeurekaContent::text('<p>One</p><p>Two<br>Three</p>')==='One Two Three','Block boundaries not concatenated');
assertContent(JooboxHeurekaContent::text('<style>bad</style><script>bad</script><p>Safe &amp; clean</p>')==='Safe & clean','No script/style text');
assertContent(JooboxHeurekaContent::description('Brief','A complete factual product description.','Product',$c)==='A complete factual product description.','Smart falls back to full');
$c['description_source']='short';assertContent(JooboxHeurekaContent::description('Brief','Full description','Product',$c)==='Brief','Short source');
$c['description_source']='full';assertContent(JooboxHeurekaContent::description('Brief','Full description','Product',$c)==='Full description','Full source');
assertContent(JooboxHeurekaContent::description('','','Product',$c)==='Product','Honest name fallback');
assertContent(JooboxHeurekaContent::badDescription('Product','Product',0),'Identical name always warned');
foreach ([['include_without_ean'=>'yes'],['description_min'=>-1],['description_min'=>1001],['description_source'=>'ai'],['fallback_brand'=>str_repeat('a',101)],['product_map'=>['4294967296-0'=>['language'=>1]]]] as $bad) { rejectContent(static function () use ($bad) { JooboxHeurekaContent::validate($bad); }); }
$c=JooboxHeurekaContent::defaults();$c['category_mode']='mapped';$c['category_map']=[11=>['language'=>1,'category'=>'Heureka.sk | A | B'],12=>['language'=>1,'category'=>'Heureka.sk | A | C']];
assertContent(JooboxHeurekaContent::category($c,11,[12],1,'SALE')[0]==='Heureka.sk | A | B','Default mapping wins');
assertContent(JooboxHeurekaContent::category($c,99,[11],1,'SALE')[0]==='Heureka.sk | A | B','One assigned mapping');
$ambiguous=JooboxHeurekaContent::category($c,99,[11,12],1,'SALE');assertContent($ambiguous===['SALE',['ambiguous_category']],'Never choose arbitrary assigned category');
assertContent(JooboxHeurekaContent::category($c,11,[],2,'Local')[0]==='Local','Language mismatch ignored');
assertContent(JooboxHeurekaContent::category($c,11,[],1,'Local','Verified product category')[0]==='Verified product category','Product exception wins');
assertContent(JooboxHeurekaContent::category($c,99,[],1,'')[1]===['missing_category'],'Missing category reason');
$hash=hash('sha256','synthetic identity');$c['product_map']=['101-3'=>['language'=>1,'snapshot'=>$hash,'brand'=>'Real manufacturer','ean'=>'4006381333931']];
assertContent(JooboxHeurekaContent::override($c,101,3,1,$hash)['brand']==='Real manufacturer','Verified field override');
assertContent(JooboxHeurekaContent::override($c,101,3,2,$hash)===[],'No language leakage');
assertContent(JooboxHeurekaContent::override($c,101,3,1,hash('sha256','changed'))===[],'Changed source invalidates content override');
assertContent(JooboxHeurekaContent::override($c,101,4,1,$hash)===[],'No sibling EAN inheritance');
assertContent(JooboxHeurekaContent::validate($c)===$c,'Valid scoped settings');
$c['product_map']['101-3']['ean']='4006381333932';rejectContent(static function () use ($c) { JooboxHeurekaContent::validate($c); });
echo 'PASS '.$checks." content/taxonomy/description/override assertions\n";
