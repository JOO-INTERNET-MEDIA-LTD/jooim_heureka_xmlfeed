<?php
set_error_handler(static function ($n,$s,$f,$l) { if (error_reporting() & $n) { throw new ErrorException($s,0,$n,$f,$l); }return true; });
define('_PS_VERSION_','9.0.0');define('_DB_PREFIX_','fixture_');
class Db {
 public static $pdo,$queries=[];
 public static function getInstance() { return new self(); }
 public function executeS($query,...$args) {
  if (stripos(ltrim($query),'SELECT ')!==0) { throw new RuntimeException('Native catalog mutation attempted'); }
  self::$queries[]=$query;return self::$pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
 }
}
require __DIR__.'/../classes/JooboxHeurekaParameters.php';
$n=0;function paramCheck($ok,$label) { global $n;++$n;if (!$ok) { throw new RuntimeException($label); } }
Db::$pdo=new PDO('sqlite::memory:');Db::$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
foreach ([
 'product_shop'=>'id_product INTEGER,id_shop INTEGER',
 'feature_product'=>'id_product INTEGER,id_feature INTEGER,id_feature_value INTEGER',
 'feature'=>'id_feature INTEGER,position INTEGER',
 'feature_shop'=>'id_feature INTEGER,id_shop INTEGER',
 'feature_lang'=>'id_feature INTEGER,id_lang INTEGER,name TEXT',
 'feature_value'=>'id_feature_value INTEGER,id_feature INTEGER,custom INTEGER',
 'feature_value_lang'=>'id_feature_value INTEGER,id_lang INTEGER,value TEXT'
] as $table=>$columns) { Db::$pdo->exec('CREATE TABLE fixture_'.$table.' ('.$columns.')'); }
function insertParam($table,array $rows) {
 foreach ($rows as $row) { $s=Db::$pdo->prepare('INSERT INTO fixture_'.$table.' VALUES ('.implode(',',array_fill(0,count($row),'?')).')');$s->execute($row); }
}
insertParam('product_shop',[[10,7],[10,8],[20,7],[30,8],[40,7]]);
insertParam('feature',[[1,1],[2,2],[3,3],[4,4],[5,5],[6,6]]);
insertParam('feature_shop',[[1,7],[1,8],[2,7],[3,8],[4,7],[5,7],[6,7]]);
insertParam('feature_lang',[[1,2,'Materiál'],[1,3,'Material CZ'],[2,2,'Farba'],[3,2,'Other shop only'],[4,2,''],[5,2,'Missing value translation'],[6,2,'Zero value']]);
insertParam('feature_value',[[101,1,0],[102,1,0],[103,1,1],[104,1,0],[201,2,0],[301,3,0],[401,4,0],[501,5,0],[601,6,0]]);
insertParam('feature_value_lang',[[101,2,'Oceľ'],[101,3,'Ocel CZ'],[102,2,'Drevo'],[103,2,'Pozinkovaná oceľ'],[104,2,'Oceľ'],[201,2,'Čierna'],[301,2,'Secret shop feature'],[401,2,'Blank name skipped'],[501,3,'Only Czech value'],[601,2,'0']]);
insertParam('feature_product',[[10,1,101],[10,1,102],[10,1,103],[10,1,104],[10,2,201],[10,3,301],[10,4,401],[10,5,501],[10,6,601],[30,1,101],[40,1,101]]);
$loaded=JooboxHeurekaParameters::load([10,20,30,40],7,2);
$merged=JooboxHeurekaParameters::merge([],$loaded[10]);
paramCheck($merged===[['group'=>'Materiál','value'=>'Oceľ'],['group'=>'Materiál','value'=>'Drevo'],['group'=>'Materiál','value'=>'Pozinkovaná oceľ'],['group'=>'Farba','value'=>'Čierna'],['group'=>'Zero value','value'=>'0']],'Standard/custom/multiple Features, identical pairs deduplicated, empty and missing translations skipped');
paramCheck(!isset($loaded[20]) && !isset($loaded[30]),'No Features remain empty; other-shop product cannot leak');
paramCheck($loaded[40]===[['group'=>'Materiál','value'=>'Oceľ']],'Single Feature');
paramCheck(strpos(json_encode($merged),'Other shop only')===false,'Feature shop association enforced even for a shared product');
$variant=[['group'=>' farba ','value'=>'Modrá'],['group'=>' farba ','value'=>'Modrá'],['group'=>'Dĺžka','value'=>'250 mm'],['group'=>'Farba','value'=>'Sivá'],['group'=>'','value'=>'missing'],['group'=>'Weight','value'=>'']];
$r=JooboxHeurekaParameters::merge($variant,$loaded[10]);
paramCheck(count($r)===7 && $r[0]===['group'=>'farba','value'=>'Modrá'] && !in_array(['group'=>'Farba','value'=>'Čierna'],$r,true),'All distinct variant values win Feature conflicts by normalized name');
paramCheck(JooboxHeurekaParameters::merge([],[])===[],'No phantom parameters');
$cz=JooboxHeurekaParameters::merge([],JooboxHeurekaParameters::load([10],7,3)[10]);
paramCheck($cz===[['group'=>'Material CZ','value'=>'Ocel CZ']],'Exact market language without cross-language fallback');
paramCheck(JooboxHeurekaParameters::merge([],JooboxHeurekaParameters::load([10],8,2)[10])!==$merged,'Shop feature sets remain separate');
// Each product page has one Features query regardless of its number of variants.
Db::$pdo->beginTransaction();$ps=Db::$pdo->prepare('INSERT INTO fixture_product_shop VALUES (?,7)');$fp=Db::$pdo->prepare('INSERT INTO fixture_feature_product VALUES (?,1,101)');
for ($i=1000;$i<11000;++$i) { $ps->execute([$i]);$fp->execute([$i]); }Db::$pdo->commit();
Db::$queries=[];$start=memory_get_usage(true);$products=0;$variants=0;$peakDelta=0;
$ids=(static function () { for ($i=1000;$i<11000;++$i) { yield $i; } })();
foreach (JooboxHeurekaParameters::products($ids,7,2) as [$id,$features]) {
 ++$products;$peakDelta=max($peakDelta,memory_get_usage(true)-$start);for ($j=0;$j<3;++$j) { $p=JooboxHeurekaParameters::merge([['group'=>'Variant','value'=>(string) $j]],$features);if(count($p)!==2) { throw new RuntimeException('Batch lost features'); }++$variants; }
}
paramCheck($products===10000 && $variants===30000 && count(Db::$queries)===50,'One Features query per 200 products, no per-variant queries');
paramCheck($peakDelta<16*1024*1024,'Bounded streaming memory for 30,000 offers');
// Partial final page and empty input.
Db::$queries=[];$count=iterator_count(JooboxHeurekaParameters::products(range(1000,1400),7,2));
paramCheck($count===401 && count(Db::$queries)===3,'Final partial batch is loaded once');
Db::$queries=[];paramCheck(iterator_count(JooboxHeurekaParameters::products([],7,2))===0 && Db::$queries===[],'Empty input does not query');
class Module {}class Context {}
require __DIR__.'/../classes/JooboxHeurekaXmlWriter.php';require __DIR__.'/../classes/JooboxHeurekaGenerator.php';
$item=['id'=>'10-1','title'=>'Unchanged title','description'=>'Description','url'=>'https://example.test/10#1','image'=>'https://example.test/image.jpg','price'=>12,'params'=>$r];
$doc=new DOMDocument();paramCheck($doc->loadXML((new JooboxHeurekaGenerator(new Module(),new Context()))->generate([$item])),'Merged parameters form valid XML');
paramCheck((new DOMXPath($doc))->evaluate('count(/SHOP/SHOPITEM/PARAM)')===7.0,'Serialized PARAM count matches merged values');
echo "PASS $n SQL/Features/PARAM assertions; 10,000 products/30,000 variants in 50 feature queries; bounded memory\n";
