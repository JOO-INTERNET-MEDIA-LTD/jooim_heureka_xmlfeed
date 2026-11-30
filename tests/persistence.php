<?php
// Real filesystem contract tests; no PrestaShop installation or production data.
set_error_handler(function ($n, $s, $f, $l) { if (error_reporting() & $n) { throw new ErrorException($s, 0, $n, $f, $l); } return true; });
define('_PS_VERSION_', '9.0.0');
class Module {}
class Context {}
require __DIR__.'/../classes/JooboxHeurekaStorage.php';
require __DIR__.'/../classes/JooboxHeurekaXmlWriter.php';
require __DIR__.'/../classes/JooboxHeurekaGenerator.php';
function check($ok, $label) { if (!$ok) { throw new RuntimeException($label); } }
function rejects(callable $f, $label) { try { $f(); } catch (RuntimeException $e) { return; } throw new RuntimeException($label); }
function removeTree($path) { if (is_link($path) || is_file($path)) { unlink($path); } elseif (is_dir($path)) { foreach (new FilesystemIterator($path) as $f) { removeTree($f->getPathname()); } rmdir($path); } }
class FailedManifest extends JooboxHeurekaStorage { protected function replace($a, $b) { if (substr($b, -5) === '.json') { throw new RuntimeException('Injected rename failure'); } parent::replace($a, $b); } }
$root = sys_get_temp_dir().'/heureka-tests-'.bin2hex(random_bytes(8)); mkdir($root, 0700);
try {
    $storage = new JooboxHeurekaStorage($root, 1); $v = ['EXPORT_DIR' => 'heureka-feed', 'STORAGE_ID' => str_repeat('a', 48)];
    foreach (['', '/', '/tmp/feed', '../feed', 'a/../b', 'a\\b', 'a//b', 'feed/', 'a%2fb', 'a b', 'modules/feed', 'var/feed', 'admin123/feed', 'src/feed', 'override/feed', 'webservice/feed'] as $bad) { rejects(function () use ($bad) { JooboxHeurekaStorage::relative($bad); }, 'Unsafe directory accepted'); }
    $dir = $storage->prepare($v); check($dir === realpath($root).'/heureka-feed', 'No generated subdirectories'); check(is_file($dir.'/.htaccess') && is_file($dir.'/index.php'), 'Private guards');
    check((fileperms($dir) & 0777) === 0700, 'Directory permissions');
    $writer = function ($h) { JooboxHeurekaStorage::write($h, '<?xml version="1.0"?><SHOP><SHOPITEM><ITEM_ID>1</ITEM_ID></SHOPITEM></SHOP>'); return 1; };
    $m = $storage->publish($v, 'sk', 'signature', $writer); $first = file_get_contents($dir.'/shop-1-heureka-sk.json');
    check($m['count'] === 1 && $m['bytes'] > 0, 'Metadata');
    check((fileperms($dir.'/'.$m['file']) & 0777) === 0600, 'File permissions');
    $snapshot = $storage->snapshot($v, 'sk', 'signature'); check(strpos(stream_get_contents($snapshot['handle']), '<ITEM_ID>1</ITEM_ID>') !== false, 'Read snapshot'); fclose($snapshot['handle']);
    $stale = $storage->snapshot($v, 'sk', 'changed');
    check($stale['metadata']['signature'] === 'signature' && stream_get_contents($stale['handle']) === file_get_contents($dir.'/'.$m['file']), 'Changed fingerprint retains last published XML and its original fingerprint'); fclose($stale['handle']);
    foreach ([function ($h) { JooboxHeurekaStorage::write($h, '<SHOP>'); return 0; }, function ($h) { JooboxHeurekaStorage::write($h, '<SHOP/>'); return 2; }, function ($h) { JooboxHeurekaStorage::write($h, '<SHOP/>'); throw new RuntimeException('Interrupted'); }, function ($h) { JooboxHeurekaStorage::write($h, '<!DOCTYPE SHOP [<!ENTITY x SYSTEM "file:///etc/passwd">]><SHOP/>'); return 0; }] as $badWriter) {
        rejects(function () use ($storage, $v, $badWriter) { $storage->publish($v, 'sk', 'signature', $badWriter); }, 'Invalid generation succeeded');
        check(file_get_contents($dir.'/shop-1-heureka-sk.json') === $first, 'Failed generation replaced manifest');
        $read = $storage->snapshot($v, 'sk', 'future-fingerprint');check(strpos(stream_get_contents($read['handle']), '<ITEM_ID>1</ITEM_ID>') !== false, 'Failed generation keeps old XML downloadable');fclose($read['handle']);
        check(!glob($dir.'/.tmp-*'), 'Temporary artifacts cleaned');
    }
    rejects(function () use ($root, $v, $writer) { (new FailedManifest($root, 1))->publish($v, 'sk', 'signature', function ($h) { JooboxHeurekaStorage::write($h, '<SHOP><SHOPITEM><ITEM_ID>2</ITEM_ID></SHOPITEM></SHOP>'); return 1; }); }, 'Failed rename succeeded');
    check(file_get_contents($dir.'/shop-1-heureka-sk.json') === $first, 'Atomic manifest retained');
    $lock = $storage->lock(); check($storage->running(), 'Running state');
    rejects(function () use ($storage) { $storage->lock(); }, 'Overlapping generation accepted');
    $other = new JooboxHeurekaStorage($root, 2); $otherLock = $other->lock(); JooboxHeurekaStorage::unlock($otherLock);
    JooboxHeurekaStorage::unlock($lock); check(!$storage->running(), 'Lock released');
    rejects(function () use ($other, $v) { $other->snapshot($v, 'sk', 'signature'); }, 'Cross-shop snapshot accepted');
    $m2 = $other->publish($v, 'sk', 'signature', $writer);
    check($m2['file'] !== $m['file'] && is_file($dir.'/shop-2-heureka-sk.json'), 'Flat multishop filenames isolated');
    $legacyV = ['EXPORT_DIR'=>'legacy-feed','STORAGE_ID'=>str_repeat('b',48)];
    $legacyDir = $root.'/legacy-feed/shop-1-joobox-heureka/'.$legacyV['STORAGE_ID']; mkdir($legacyDir,0700,true);
    $legacyMeta = $m; $legacyMeta['file'] = substr($m['file'],7);
    copy($dir.'/'.$m['file'],$legacyDir.'/'.$legacyMeta['file']); file_put_contents($legacyDir.'/heureka-sk.json',json_encode($legacyMeta));
    $legacyRead = $storage->snapshot($legacyV,'sk','signature'); fclose($legacyRead['handle']);
    $storage->publish($legacyV,'sk','signature',$writer);
    check(is_file($root.'/legacy-feed/shop-1-heureka-sk.json'), 'Legacy read then flat publication');
    mkdir($root.'/collision'); file_put_contents($root.'/collision/file', 'x');
    rejects(function () use ($storage, $v) { $v['EXPORT_DIR'] = 'collision/file'; $storage->prepare($v); }, 'File collision accepted');
    symlink(sys_get_temp_dir(), $root.'/escape');
    rejects(function () use ($storage, $v) { $v['EXPORT_DIR'] = 'escape'; $storage->prepare($v); }, 'Symlink escape accepted');
    chmod($dir, 0500);
    if (!is_writable($dir)) { rejects(function () use ($storage, $v) { $storage->prepare($v); }, 'Permission denial ignored'); }
    chmod($dir, 0700);
    // Last published SK/CZ stay independent while a replacement is only partially written.
    $oldSk = file_get_contents($dir.'/'.$m['file']);
    $cz = $storage->publish($v, 'cz', 'cz-old', $writer);
    $oldCz = file_get_contents($dir.'/'.$cz['file']);
    $lock = $storage->lock();
    try {
        $next = $storage->publish($v, 'sk', 'new-fingerprint', function ($h) use ($storage,$v,$oldSk,$oldCz) {
            JooboxHeurekaStorage::write($h, '<SHOP><SHOPITEM>');
            foreach (['sk'=>$oldSk,'cz'=>$oldCz] as $market=>$expected) {
                $s=$storage->snapshot($v,$market,'different-current-settings');
                check(stream_get_contents($s['handle'])===$expected,'Partial generation must still serve last published '.$market);fclose($s['handle']);
            }
            JooboxHeurekaStorage::write($h, '<ITEM_ID>new-sk</ITEM_ID></SHOPITEM></SHOP>');return 1;
        });
    } finally { JooboxHeurekaStorage::unlock($lock); }
    $new=$storage->snapshot($v,'sk');check($new['metadata']['signature']==='new-fingerprint'&&strpos(stream_get_contents($new['handle']),'new-sk')!==false,'Successful publication switches to new SK content/fingerprint');fclose($new['handle']);
    $stillCz=$storage->snapshot($v,'cz');check(stream_get_contents($stillCz['handle'])===$oldCz,'SK publication leaves CZ unchanged');fclose($stillCz['handle']);
    $savedManifest=file_get_contents($dir.'/shop-1-heureka-sk.json');
    rejects(function() use($root,$v,$writer){(new FailedManifest($root,1))->publish($v,'sk','unpublished',$writer);},'Injected publication failure accepted');
    check(file_get_contents($dir.'/shop-1-heureka-sk.json')===$savedManifest,'Failed publication keeps manifest unchanged');
    $retained=$storage->snapshot($v,'sk');check($retained['metadata']['hash']===$next['hash'],'Failed publication keeps latest good SK readable');fclose($retained['handle']);
    // Simulate exactly the manifest-load/open/prune race, using real atomic publication.
    class PublishDuringOpen extends JooboxHeurekaStorage {
        public $beforeOpen;
        protected function openSnapshotFile($path) { if($this->beforeOpen){$f=$this->beforeOpen;$this->beforeOpen=null;$f();}return parent::openSnapshotFile($path); }
    }
    touch($dir.'/'.$next['file'],time()-90000);
    $racing=new PublishDuringOpen($root,1);
    $racing->beforeOpen=function() use($storage,$v){$storage->publish($v,'sk','after-race',function($h){JooboxHeurekaStorage::write($h,'<SHOP><SHOPITEM><ITEM_ID>after-race</ITEM_ID></SHOPITEM></SHOP>');return 1;});};
    $read=$racing->snapshot($v,'sk');check(strpos(stream_get_contents($read['handle']),'after-race')!==false,'Manifest reload recovers from old-file pruning before open');fclose($read['handle']);
    check(!is_file($dir.'/'.$next['file']),'Race actually pruned the previous XML');
    // An already-open reader is pinned to its original inode, including on cleanup.
    $pinned=$storage->snapshot($v,'sk');$oldPinned=$pinned['metadata'];touch($dir.'/'.$oldPinned['file'],time()-90000);
    $storage->publish($v,'sk','after-pin',$writer);
    check(strpos(stream_get_contents($pinned['handle']),'after-race')!==false,'Open old snapshot remains readable after publication/pruning');fclose($pinned['handle']);
    rejects(function()use($storage,$v){$storage->snapshot($v,'cz-missing');},'Invalid market accepted');
    $missing=new JooboxHeurekaStorage($root,3);
    rejects(function()use($missing,$v){$missing->snapshot($v,'sk');},'Never-published market accepted');
    // Integrity, ownership and path validation remain mandatory despite fingerprint mismatch.
    $path=$dir.'/shop-1-heureka-sk.json';$goodManifest=file_get_contents($path);$meta=json_decode($goodManifest,true);
    foreach (['shop'=>2,'market'=>'cz','file'=>'../outside.xml','hash'=>str_repeat('0',64),'bytes'=>$meta['bytes']+1] as $field=>$bad) {
        $badMeta=$meta;$badMeta[$field]=$bad;file_put_contents($path,json_encode($badMeta));
        rejects(function()use($storage,$v){$storage->snapshot($v,'sk','new-settings');},'Corrupt metadata accepted: '.$field);
    }
    file_put_contents($path,$goodManifest);
    $xmlPath=$dir.'/'.$meta['file'];$goodXml=file_get_contents($xmlPath);file_put_contents($xmlPath,str_replace('ITEM_ID>1','ITEM_ID>9',$goodXml));
    rejects(function()use($storage,$v){$storage->snapshot($v,'sk');},'Same-size XML corruption accepted');file_put_contents($xmlPath,$goodXml);
    unlink($xmlPath);rejects(function()use($storage,$v){$storage->snapshot($v,'sk');},'Missing referenced XML accepted');file_put_contents($xmlPath,$goodXml);
    $backup=$dir.'/snapshot-fixture-backup';file_put_contents($backup,$goodXml);unlink($xmlPath);symlink($backup,$xmlPath);
    rejects(function()use($storage,$v){$storage->snapshot($v,'sk');},'Symlink snapshot accepted');unlink($xmlPath);file_put_contents($xmlPath,$goodXml);unlink($backup);
    $generator = new JooboxHeurekaGenerator(new Module(), new Context());
    $empty = $storage->publish($v, 'cz', 'signature', function ($h) use ($generator) { return $generator->writeStream([], $h); });
    check($empty['count'] === 0, 'Empty catalog');
    $before = memory_get_peak_usage(true);
    $large = $storage->publish($v, 'sk', 'signature', function ($h) use ($generator) {
        $items = (function () { for ($i = 1; $i <= 25000; ++$i) { yield ['id' => (string) $i, 'title' => 'Žltý & test', 'description' => 'Description', 'url' => 'https://example.test/p/'.$i, 'image' => 'https://example.test/i.jpg', 'price' => 9.95]; } })();
        return $generator->writeStream($items, $h);
    });
    check($large['count'] === 25000, 'Large catalog count'); check(memory_get_peak_usage(true) - $before < 16 * 1024 * 1024, 'Unbounded generator memory');
    echo "PASS: last published feeds across fingerprint changes, partial/failed generation, atomic failures, publication/pruning race, pinned readers, integrity/path/shop/market isolation, real locks and 25,000-item streams.\n";
} finally { removeTree($root); }
