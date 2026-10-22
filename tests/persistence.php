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
    $dir = $storage->prepare($v); check(is_file($dir.'/.htaccess') && is_file($dir.'/index.php'), 'Private guards');
    check((fileperms($dir) & 0777) === 0700, 'Directory permissions');
    $writer = function ($h) { JooboxHeurekaStorage::write($h, '<?xml version="1.0"?><SHOP><SHOPITEM><ITEM_ID>1</ITEM_ID></SHOPITEM></SHOP>'); return 1; };
    $m = $storage->publish($v, 'sk', 'signature', $writer); $first = file_get_contents($dir.'/heureka-sk.json');
    check($m['count'] === 1 && $m['bytes'] > 0, 'Metadata');
    check((fileperms($dir.'/'.$m['file']) & 0777) === 0600, 'File permissions');
    $snapshot = $storage->snapshot($v, 'sk', 'signature'); check(strpos(stream_get_contents($snapshot['handle']), '<ITEM_ID>1</ITEM_ID>') !== false, 'Read snapshot'); fclose($snapshot['handle']);
    rejects(function () use ($storage, $v) { $storage->snapshot($v, 'sk', 'changed'); }, 'Outdated configuration accepted');
    foreach ([function ($h) { JooboxHeurekaStorage::write($h, '<SHOP>'); return 0; }, function ($h) { JooboxHeurekaStorage::write($h, '<SHOP/>'); return 2; }, function ($h) { JooboxHeurekaStorage::write($h, '<SHOP/>'); throw new RuntimeException('Interrupted'); }, function ($h) { JooboxHeurekaStorage::write($h, '<!DOCTYPE SHOP [<!ENTITY x SYSTEM "file:///etc/passwd">]><SHOP/>'); return 0; }] as $badWriter) {
        rejects(function () use ($storage, $v, $badWriter) { $storage->publish($v, 'sk', 'signature', $badWriter); }, 'Invalid generation succeeded');
        check(file_get_contents($dir.'/heureka-sk.json') === $first, 'Failed generation replaced manifest');
        check(!glob($dir.'/.tmp-*'), 'Temporary artifacts cleaned');
    }
    rejects(function () use ($root, $v, $writer) { (new FailedManifest($root, 1))->publish($v, 'sk', 'signature', function ($h) { JooboxHeurekaStorage::write($h, '<SHOP><SHOPITEM><ITEM_ID>2</ITEM_ID></SHOPITEM></SHOP>'); return 1; }); }, 'Failed rename succeeded');
    check(file_get_contents($dir.'/heureka-sk.json') === $first, 'Atomic manifest retained');
    $lock = $storage->lock(); check($storage->running(), 'Running state');
    rejects(function () use ($storage) { $storage->lock(); }, 'Overlapping generation accepted');
    $other = new JooboxHeurekaStorage($root, 2); $otherLock = $other->lock(); JooboxHeurekaStorage::unlock($otherLock);
    JooboxHeurekaStorage::unlock($lock); check(!$storage->running(), 'Lock released');
    rejects(function () use ($other, $v) { $other->snapshot($v, 'sk', 'signature'); }, 'Cross-shop snapshot accepted');
    mkdir($root.'/collision'); file_put_contents($root.'/collision/file', 'x');
    rejects(function () use ($storage, $v) { $v['EXPORT_DIR'] = 'collision/file'; $storage->prepare($v); }, 'File collision accepted');
    symlink(sys_get_temp_dir(), $root.'/escape');
    rejects(function () use ($storage, $v) { $v['EXPORT_DIR'] = 'escape'; $storage->prepare($v); }, 'Symlink escape accepted');
    chmod($dir, 0500);
    if (!is_writable($dir)) { rejects(function () use ($storage, $v) { $storage->prepare($v); }, 'Permission denial ignored'); }
    chmod($dir, 0700);
    $generator = new JooboxHeurekaGenerator(new Module(), new Context());
    $empty = $storage->publish($v, 'cz', 'signature', function ($h) use ($generator) { return $generator->writeStream([], $h); });
    check($empty['count'] === 0, 'Empty catalog');
    $before = memory_get_peak_usage(true);
    $large = $storage->publish($v, 'sk', 'signature', function ($h) use ($generator) {
        $items = (function () { for ($i = 1; $i <= 25000; ++$i) { yield ['id' => (string) $i, 'title' => 'Žltý & test', 'description' => 'Description', 'url' => 'https://example.test/p/'.$i, 'image' => 'https://example.test/i.jpg', 'price' => 9.95]; } })();
        return $generator->writeStream($items, $h);
    });
    check($large['count'] === 25000, 'Large catalog count'); check(memory_get_peak_usage(true) - $before < 16 * 1024 * 1024, 'Unbounded generator memory');
    echo "PASS: paths, permissions, symlinks, real locks, shop isolation, atomic failures, interrupted/invalid XML, empty and 25,000-item streams.\n";
} finally { removeTree($root); }
