<?php
// Synthetic catalog; SQLite verifies query scoping. It does not certify MySQL/PrestaShop integration.
set_error_handler(function ($n,$s,$f,$l) { if (error_reporting() & $n) { throw new ErrorException($s,0,$n,$f,$l); } return true; });
define('_PS_VERSION_','9.0.0'); define('_DB_PREFIX_','synthetic_');
class Module {} class Context {}
class Db
{
    private static $db; public $pdo; public $writes=[];
    public static function getInstance() { return self::$db ??= new self(); }
    public function __construct() { $this->pdo=class_exists('Pdo\\Sqlite')?new \Pdo\Sqlite('sqlite::memory:'):new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $function=method_exists($this->pdo,'createFunction')?'createFunction':'sqliteCreateFunction';$this->pdo->$function('UTC_TIMESTAMP',static function () { return '2026-01-01 00:00:00'; }); }
    public function execute($sql)
    {
        $this->writes[]=$sql;
        if (strpos($sql,'CREATE TABLE IF NOT EXISTS')===0) { $sql=preg_replace('/,\s*KEY approved_product\s*\([^)]*\)/s','',$sql); $sql=preg_replace('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/',')',$sql); }
        $sql=str_replace('ON DUPLICATE KEY UPDATE','ON CONFLICT(id_shop,market,id_lang,id_product,id_product_attribute) DO UPDATE SET',$sql);
        $sql=preg_replace('/VALUES\((\w+)\)/','excluded.$1',$sql);
        return $this->pdo->exec($sql)!==false;
    }
    public function executeS($sql) { return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
    public function getRow($sql) { return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC); }
    public function getValue($sql) { return $this->pdo->query($sql)->fetchColumn(); }
}
function pSQL($s) { return substr(Db::getInstance()->pdo->quote($s),1,-1); }
require __DIR__.'/../classes/JooboxHeurekaStorage.php';
require __DIR__.'/../classes/JooboxHeurekaQuality.php';
require __DIR__.'/../classes/JooboxHeurekaQualityReport.php';
require __DIR__.'/../classes/JooboxHeurekaOverrides.php';
class QualityManifestFailure extends JooboxHeurekaStorage { protected function replace($a,$b) { if (substr($b,-5)==='.json') { throw new RuntimeException('Synthetic publication failure'); } parent::replace($a,$b); } }
$checks=0;
function qcheck($ok,$label) { global $checks; ++$checks; if (!$ok) { throw new RuntimeException($label); } }
function qreject(callable $f,$label) { try { $f(); } catch (RuntimeException $e) { qcheck(true,$label); return; } qcheck(false,$label); }
$q=JooboxHeurekaQuality::defaults();
foreach (['4006381333931','0000000000000','0123456789012'] as $ean) { qcheck(JooboxHeurekaQuality::ean($ean,true)===$ean,'Valid EAN and leading zeros'); }
foreach (['4006381333932','400638133393','40063813339311','ABC',''] as $ean) { qcheck(JooboxHeurekaQuality::ean($ean,true)==='','Invalid EAN omitted'); }
qcheck(JooboxHeurekaQuality::ean('4006381333932',false)==='4006381333932','Legacy checksum policy');
qcheck(JooboxHeurekaQuality::ean('12345678',false)==='','No silent GTIN expansion');
foreach (["  Červený\u{00a0}  šroub,;: "=>'Červený šroub','Brúsny papier P120 2,5 mm'=>'Brúsny papier P120 2,5 mm','Acme s.r.o.'=>'Acme s.r.o','Model A-20.1 3/8"'=>'Model A-20.1 3/8"','Műanyag Łódź Україна'=>'Műanyag Łódź Україна',"Name\x01 test ."=>'Name test'] as $in=>$out) { qcheck(JooboxHeurekaQuality::normalize($in)===$out,'Conservative Unicode normalization'); }
// Only opt-in normalized names lose terminal punctuation; decimal/model punctuation inside stays.
foreach (["Product   "=>'Product','Product...'=>'Product','Product,,,;:: . '=>'Product',"Product.\u{00a0}"=>'Product','10 lit.'=>'10 lit','Acme s.r.o. Model A-20.1 2.5 mm...'=>'Acme s.r.o. Model A-20.1 2.5 mm'] as $in=>$out) {
    qcheck(JooboxHeurekaQuality::normalize($in)===$out,'Requested terminal-character cleanup');
}
$legacyOptions=JooboxHeurekaQuality::defaults();
qcheck(JooboxHeurekaQuality::title('Part.','',[],$legacyOptions,'Part.')==='Part.','Disabled normalization preserves legacy punctuation');
$legacyOptions['normalize']=1;
qcheck(JooboxHeurekaQuality::title('Part.','',[],$legacyOptions,'Part... ; ')==='Part','Enabled normalization trims mixed suffix');
qcheck(JooboxHeurekaQuality::title('','',[],$legacyOptions,str_repeat('x',199).'.tail')===str_repeat('x',199),'Cleanup after 200-character truncation');
$a=[['id_group'=>2,'id_attribute'=>4,'group'=>'Size','value'=>'20 mm'],['id_group'=>1,'id_attribute'=>2,'group'=>'Color','value'=>'Červená'],['id_group'=>3,'id_attribute'=>8,'group'=>'Material','value'=>'Červená']];
qcheck(JooboxHeurekaQuality::title('Part','Acme',$a,$q,'Legacy - Červená, 20 mm')==='Legacy - Červená, 20 mm','Exact legacy default');
$q['policy']='product'; qcheck(JooboxHeurekaQuality::title('Part','Acme',$a,$q,'unused')==='Acme Part','Product-only brand prefix');
$q['policy']='all'; qcheck(JooboxHeurekaQuality::title('Acme Part','Acme',$a,$q,'unused')==='Acme Part - Červená, 20 mm','Deterministic distinct attributes');
qcheck(JooboxHeurekaQuality::title('Červená Part 120 mm','', $a,$q,'unused')==='Červená Part 120 mm - 20 mm','Full-token representation');
$q['policy']='selected';$q['groups']=[2];qcheck(JooboxHeurekaQuality::title('Part','',$a,$q,'unused')==='Part - 20 mm','Selected group IDs');
$q['policy']='approved';qcheck(JooboxHeurekaQuality::title('Part','',$a,$q,'unused','Approved žltý')==='Approved žltý','Approved override');
$q['fallback']='product';qcheck(JooboxHeurekaQuality::title('Part','Acme',$a,$q,'unused')==='Acme Part','Missing override fallback');
qreject(static function () { JooboxHeurekaQuality::validate(['policy'=>'selected']); },'Selected groups required');
qreject(static function () { JooboxHeurekaQuality::validate(['normalize'=>'yes']); },'Strict booleans');
qcheck(JooboxHeurekaQuality::csvCell(" \t=SUM(1,2)")[0]==="'",'CSV formula protection');
qcheck(JooboxHeurekaQuality::csvCell("\u{200b}=1+1")[0]==="'",'CSV invisible-prefix protection');
qcheck(!JooboxHeurekaQuality::validOverride(str_repeat('x',201)) && !JooboxHeurekaQuality::validOverride("bad\x01"),'Override length and XML safety');
$db=Db::getInstance(); qcheck(JooboxHeurekaOverrides::install() && JooboxHeurekaOverrides::install(),'Idempotent module table');
foreach (['product (id_product INTEGER,reference TEXT,ean13 TEXT)','product_shop (id_product INTEGER,id_shop INTEGER)','product_lang (id_product INTEGER,id_shop INTEGER,id_lang INTEGER,name TEXT)','product_attribute (id_product_attribute INTEGER,id_product INTEGER,reference TEXT,ean13 TEXT)','product_attribute_shop (id_product_attribute INTEGER,id_shop INTEGER)'] as $sql) { $db->pdo->exec('CREATE TABLE synthetic_'.$sql); }
$db->pdo->exec("INSERT INTO synthetic_product VALUES (101,'REF-A','0123456789012'),(102,'REF-B','4006381333931'); INSERT INTO synthetic_product_shop VALUES(101,7),(102,7); INSERT INTO synthetic_product_lang VALUES(101,7,1,'Part'),(102,7,1,'Variant'); INSERT INTO synthetic_product_attribute VALUES(301,102,'VAR-A','4006381333931'); INSERT INTO synthetic_product_attribute_shop VALUES(301,7)");
$store=new JooboxHeurekaOverrides(7);$row=['id_product'=>101,'id_product_attribute'=>0,'id_shop'=>7,'id_lang'=>1,'market'=>'sk','override_name'=>'Proposed Part'];
$store->save($row,'sk',1); qcheck($store->product('sk',1,101)[0]['approval_status']==='proposed','Proposals not approved');
$store->save($row,'sk',1,'approved');qcheck($store->product('sk',1,101)[0]['approval_status']==='approved','Explicit approval');
qcheck($store->product('cz',1,101)===[] && (new JooboxHeurekaOverrides(8))->product('sk',1,101)===[],'Market/shop isolation');
qreject(static function () use ($store,$row) { $store->save(array_replace($row,['id_product'=>999]),'sk',1); },'Missing product');
qreject(static function () use ($store,$row) { $store->save(array_replace($row,['id_product_attribute'=>301]),'sk',1); },'Combination belongs to another product');
qreject(static function () use ($store,$row) { $store->save(array_replace($row,['id_shop'=>8]),'sk',1); },'Cross-shop import');
qreject(static function () use ($store,$row) { $store->save(array_replace($row,['ean'=>'wrong']),'sk',1); },'Stale EAN mapping');
$db->pdo->exec("UPDATE synthetic_product SET reference='NEW-REF' WHERE id_product=101");
qreject(static function () use ($store,$row) { $store->save($row,'sk',1,'approved'); },'Approval rejects stale snapshot');
$db->pdo->exec("UPDATE synthetic_product SET reference='REF-A' WHERE id_product=101");
$csv="\xEF\xBB\xBFid_product;id_product_attribute;id_shop;id_lang;market;override_name;approval_status\n101;0;7;1;sk;Imported;approved\n101;0;7;1;sk;Duplicate;approved\n999;0;7;1;sk;Missing;approved\n";
$h=fopen('php://temp','w+b');fwrite($h,$csv);rewind($h);$preview=$store->previewCsv($h,';','sk',1,10,10000);fclose($h);
qcheck($preview[0]['row']['approval_status']==='proposed' && $preview[1]['error']!=='' && $preview[2]['error']!=='','CSV BOM, no auto-approval, duplicate and missing row errors');
foreach ([['bad,header',',',500,10000],[$csv,';',1,10000],[$csv,';',500,10],["id_product,id_product_attribute,id_shop,id_lang,market,override_name\n101,0,7,1,sk,\"Unclosed",',',500,10000]] as $case) {
    $input=fopen('php://temp','w+b');fwrite($input,$case[0]);rewind($input);
    qreject(static function () use ($store,$input,$case) { $store->previewCsv($input,$case[1],'sk',1,$case[2],$case[3]); },'CSV header, limits and malformed quotes');fclose($input);
}
foreach (['=SUM(1,2)',"'=literal",'Žltý "výrobok"'] as $name) {
    $input=fopen('php://temp','w+b');fputcsv($input,['id_product','id_product_attribute','id_shop','id_lang','market','override_name','name_encoding'],',','"','');
    $safe=JooboxHeurekaQuality::csvCell($name);fputcsv($input,[101,0,7,1,'sk',$safe,$safe===$name?'literal':'spreadsheet_safe'],',','"','');rewind($input);
    $roundtrip=$store->previewCsv($input,',','sk',1,500,10000);fclose($input);
    qcheck($roundtrip[0]['row']['override_name']===$name,'Lossless spreadsheet-safe mapping backup');
}
$store->save($preview[0]['row'],'sk',1);$store->save($preview[0]['row'],'sk',1);qcheck(count($store->rows('sk',1))===1,'Repeated import uses unique identity');
$store->save($row,'sk',1,'disabled');qcheck($store->product('sk',1,101)[0]['approval_status']==='disabled','Disable override');$store->remove('sk',1,101,0);qcheck($store->product('sk',1,101)===[],'Delete and revert');
foreach ($db->writes as $sql) { qcheck(!preg_match('/(?:UPDATE|INSERT INTO|DELETE FROM)\s+`?synthetic_(?:product|stock|specific_price)(?:`|\s)/i',$sql),'No native writes'); }
$dir=sys_get_temp_dir().'/hq-report-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try {
    $report=new JooboxHeurekaQualityReport($dir,['shop'=>7,'market'=>'sk','language'=>1],true);
    $before=memory_get_usage(true);
    for ($i=0;$i<35001;++$i) {
        $item=['id'=>(string) ($i+1),'title'=>'Name '.($i%101)];
        $report->observe($item,['id_product'=>$i+1,'id_product_attribute'=>0,'ean'=>'','reference'=>'=unsafe','combination_reference'=>''],[['id_group'=>1,'value'=>'Unique '.($i%3)]],$i===0?['invalid_ean','stale_override']:[]);
    }
    $result=$report->finish();qcheck($result['counts']['duplicate_items']===35001 && $result['counts']['duplicate_groups']===101,'External multi-pass duplicate detection');
    qcheck($result['counts']['invalid_ean']===1 && $result['counts']['ignored_overrides']===1,'Report counters');
    qcheck(memory_get_peak_usage(true)-$before<32*1024*1024,'Bounded 35,001-item report memory');
    $h=fopen($result['path'],'rb');fgetcsv($h,0,',','"','');$line=fgetcsv($h,0,',','"','');qcheck($line[6]==="'=unsafe",'Diagnostic CSV formula safety');fclose($h);
    unset($report);qcheck(count(glob($dir.'/.quality-*'))===0,'Private workspace cleanup');
    $storage=new JooboxHeurekaStorage($dir,7);$settings=['EXPORT_DIR'=>'feed'];$private=$storage->prepare($settings);
    $writer=static function ($h) { JooboxHeurekaStorage::write($h,'<SHOP><SHOPITEM><ITEM_ID>1</ITEM_ID></SHOPITEM></SHOP>');return 1; };
    $report=new JooboxHeurekaQualityReport($private,['shop'=>7,'market'=>'sk','language'=>1],false);
    $report->observe(['id'=>'1','title'=>'Part'],['id_product'=>1,'id_product_attribute'=>0],[],['invalid_ean']);
    $meta=$storage->publish($settings,'sk','first',$writer,static function () use ($report) { return $report->finish(); });unset($report);
    qcheck($meta['quality']['counts']['invalid_ean']===1,'Report summary in atomic XML manifest');
    $handle=$storage->report($settings,'sk');qcheck(strpos(stream_get_contents($handle),'invalid_ean')!==false,'Private report integrity');fclose($handle);
    $beforeMeta=$storage->info($settings,'sk');
    $report=new JooboxHeurekaQualityReport($private,['shop'=>7,'market'=>'sk','language'=>1],false);
    qreject(static function () use ($dir,$settings,$writer,$report) { (new QualityManifestFailure($dir,7))->publish($settings,'sk','second',$writer,static function () use ($report) { return $report->finish(); }); },'Manifest failure retains report/feed association');unset($report);
    qcheck($storage->info($settings,'sk')===$beforeMeta,'Failed publication leaves old metadata');
    $manifest=$private.'/shop-7-heureka-sk.json';$original=file_get_contents($manifest);$bad=json_decode($original,true);$bad['quality']['file']='../outside.csv';file_put_contents($manifest,json_encode($bad));
    qreject(static function () use ($storage,$settings) { $storage->report($settings,'sk'); },'Report path traversal refused');file_put_contents($manifest,$original);
    file_put_contents($private.'/'.$meta['quality']['file'],'tampered');
    qreject(static function () use ($storage,$settings) { $storage->report($settings,'sk'); },'Tampered report rejected');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
} finally { foreach (glob($dir.'/.quality-*') as $p) { unlink($p); } rmdir($dir); }
// Content editor validates real shop ownership and detects changed identities between preview and import.
require __DIR__.'/../classes/JooboxHeurekaContentAdmin.php';
$context=(object) ['shop'=>(object) ['id'=>7]];
$admin=new JooboxHeurekaContentAdmin(null,$context,null);
$validate=new ReflectionMethod($admin,'validated');if (PHP_VERSION_ID<80100) { $validate->setAccessible(true); }
$input=['scope'=>'product','id'=>'101','id_product_attribute'=>'0','field'=>'ean','value'=>'4006381333931','id_lang'=>'1'];
$verified=$validate->invoke($admin,$input,'sk',1);
qcheck(isset($verified['_snapshot']),'Content preview captures native identity');
qreject(static function () use ($admin,$validate,$input) { $bad=$input;$bad['id_lang']='2';$validate->invoke($admin,$bad,'sk',1); },'Cross-language content import rejected');
qreject(static function () use ($admin,$validate,$input) { $bad=$input;$bad['value']='4006381333932';$validate->invoke($admin,$bad,'sk',1); },'Invalid EAN content rejected');
$db->pdo->exec("UPDATE synthetic_product SET reference='CHANGED' WHERE id_product=101");
qreject(static function () use ($admin,$validate,$verified) { $validate->invoke($admin,$verified,'sk',1); },'Catalog changed after content preview');
$db->pdo->exec("UPDATE synthetic_product SET reference='REF-A' WHERE id_product=101");
$dir=sys_get_temp_dir().'/hq-excluded-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try {
 $storage=new JooboxHeurekaStorage($dir,7);$settings=['EXPORT_DIR'=>'feed'];$private=$storage->prepare($settings);
 $report=new JooboxHeurekaQualityReport($private,['shop'=>7,'market'=>'sk','language'=>1],false);
 $report->exclude(['item_id'=>'777-3','id_product'=>777,'id_product_attribute'=>3,'productname'=>'Synthetic excluded'],'missing_valid_ean');
 foreach ([1,2] as $id) { $report->observe(['id'=>(string) $id,'title'=>'Part '.$id,'ean'=>'4006381333931'],['id_product'=>$id,'id_product_attribute'=>0,'ean'=>'4006381333931'],[]); }
 $writer=static function ($h) { JooboxHeurekaStorage::write($h,'<SHOP/>');return 0; };
 $meta=$storage->publish($settings,'sk','content',$writer,static function () use ($report) { return $report->finish(); });unset($report);
 qcheck($meta['quality']['counts']['excluded_items']===1 && $meta['quality']['counts']['duplicate_ean_items']===2,'Exclusion and actual EAN duplicate counts');
 $h=$storage->report($settings,'sk','excluded');$csv=stream_get_contents($h);fclose($h);qcheck(strpos($csv,'missing_valid_ean')!==false && strpos($csv,'777-3')!==false,'Excluded report downloadable from exact manifest');
 $h=$storage->report($settings,'sk');$csv=stream_get_contents($h);fclose($h);qcheck(substr_count($csv,'duplicate_ean')===2,'Duplicate EAN diagnostics streamed separately');
 $before=$storage->info($settings,'sk');$report=new JooboxHeurekaQualityReport($private,['shop'=>7,'market'=>'sk','language'=>1],false);
 qreject(static function () use ($dir,$settings,$writer,$report) { (new QualityManifestFailure($dir,7))->publish($settings,'sk','failed',$writer,static function () use ($report) { return $report->finish(); }); },'Exclusion manifest failure is atomic');unset($report);
 qcheck($storage->info($settings,'sk')===$before,'Old XML and exclusion association retained');
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach ($iterator as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
} finally { foreach (glob($dir.'/.quality-*') as $file) { unlink($file); }rmdir($dir); }
echo 'PASS '.$checks." product-quality, override/CSV and external-sort assertions\n";
