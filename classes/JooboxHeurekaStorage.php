<?php
if (!defined('_PS_VERSION_')) { exit; }

/** Private snapshots + one atomic manifest; public clients only use the controller. */
class JooboxHeurekaStorage
{
    private $root;
    private $shop;
    public function __construct($root, $shop)
    {
        $resolved = realpath($root);
        if ($resolved === false || !is_dir($resolved) || (int) $shop < 1) { throw new RuntimeException('Storage is unavailable.'); }
        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
        $this->shop = (int) $shop;
    }
    public static function relative($value)
    {
        if (!is_string($value) || strlen($value) > 180 || !preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+){0,4}$#D', $value)) { throw new RuntimeException('Invalid export directory.'); }
        $first = strtolower(explode('/', $value)[0]);
        if (in_array($first, ['config','app','classes','controllers','modules','vendor','var','cache','img','download','upload','translations','themes','src','bin','override','overrides','localization','mails','tools','webservice','install','install-dev'], true) || strpos($first, 'admin') === 0) { throw new RuntimeException('Invalid export directory.'); }
        return $value;
    }
    private function directory($relative, $create)
    {
        $path = $this->root;
        foreach (explode('/', $relative) as $part) {
            if ($part === '' || $part === '.' || $part === '..') { throw new RuntimeException('Invalid export directory.'); }
            $path .= DIRECTORY_SEPARATOR.$part;
            clearstatcache(true, $path);
            if (is_link($path)) { throw new RuntimeException('Unsafe storage path.'); }
            if (!file_exists($path) && $create && !@mkdir($path, 0700) && !is_dir($path)) { throw new RuntimeException('Storage is not writable.'); }
            if (!is_dir($path)) { throw new RuntimeException('Storage is unavailable.'); }
            $real = realpath($path);
            if ($real === false || strpos($real.DIRECTORY_SEPARATOR, $this->root.DIRECTORY_SEPARATOR) !== 0) { throw new RuntimeException('Unsafe storage path.'); }
        }
        return $path;
    }
    public function resolved(array $v)
    {
        $relative = self::relative($v['EXPORT_DIR']);
        if (!is_string($v['STORAGE_ID']) || !preg_match('/^[a-f0-9]{48}$/D', $v['STORAGE_ID'])) { throw new RuntimeException('Generate a feed to initialize storage.'); }
        return $this->root.'/'.$relative.'/shop-'.$this->shop.'-joobox-heureka/'.$v['STORAGE_ID'];
    }
    public function prepare(array $v, $create = true)
    {
        $path = $this->resolved($v);
        $dir = $this->directory(substr($path, strlen($this->root) + 1), $create);
        if ($create) {
            if (!is_writable($dir)) { throw new RuntimeException('Storage is not writable.'); }
            $this->guard(dirname($dir));
            $this->guard($dir);
        }
        return $dir;
    }
    private function guard($dir)
    {
        foreach (['index.php' => '<?php http_response_code(404); exit;', '.htaccess' => "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"] as $name => $body) {
            $path = $dir.'/'.$name;
            if (is_link($path)) { throw new RuntimeException('Unsafe storage path.'); }
            if (!file_exists($path)) {
                $handle = @fopen($path, 'x+b');
                if ($handle === false) { throw new RuntimeException('Storage is not writable.'); }
                try { self::write($handle, $body); } finally { fclose($handle); }
                @chmod($path, 0600);
            }
        }
    }
    public function lock()
    {
        // Stable across export-directory changes. No confidential data in this file.
        $dir = $this->directory('var/jooim-heureka-locks', true);
        $path = $dir.'/shop-'.$this->shop.'.lock';
        if (is_link($path) || (file_exists($path) && !is_file($path))) { throw new RuntimeException('Unsafe storage path.'); }
        $handle = @fopen($path, 'c+b');
        if (!$handle) { throw new RuntimeException('Storage is not writable.'); }
        @chmod($path, 0600);
        if (!flock($handle, LOCK_EX | LOCK_NB)) { fclose($handle); throw new RuntimeException('Generation is already running.'); }
        return $handle;
    }
    public static function unlock($handle) { flock($handle, LOCK_UN); fclose($handle); }
    public function running()
    {
        $path = $this->root.'/var/jooim-heureka-locks/shop-'.$this->shop.'.lock';
        if (!is_file($path) || is_link($path)) { return false; }
        $h = @fopen($path, 'rb');
        if (!$h) { return false; }
        $available = flock($h, LOCK_EX | LOCK_NB);
        if ($available) { flock($h, LOCK_UN); }
        fclose($h);
        return !$available;
    }
    public static function write($handle, $text)
    {
        $offset = 0; $length = strlen($text);
        while ($offset < $length) {
            $written = @fwrite($handle, substr($text, $offset));
            if ($written === false || $written === 0) { throw new RuntimeException('Storage is not writable.'); }
            $offset += $written;
        }
    }
    private function temporary($dir)
    {
        $path = $dir.'/.tmp-'.bin2hex(random_bytes(16));
        $h = @fopen($path, 'x+b');
        if (!$h) { throw new RuntimeException('Storage is not writable.'); }
        if (!@chmod($path, 0600)) { fclose($h); @unlink($path); throw new RuntimeException('Storage is not writable.'); }
        return [$path, $h];
    }
    protected function replace($source, $target)
    {
        if (is_link($target) || (file_exists($target) && !is_file($target))) { throw new RuntimeException('Unsafe storage path.'); }
        if (!@rename($source, $target)) { throw new RuntimeException('Storage is not writable.'); }
    }
    public function publish(array $v, $market, $signature, callable $writer)
    {
        if (!in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        $dir = $this->prepare($v);
        list($tmp, $h) = $this->temporary($dir);
        $manifestTmp = null;
        try {
            $count = $writer($h);
            if (!fflush($h) || (function_exists('fsync') && !fsync($h))) { throw new RuntimeException('Storage is not writable.'); }
            fclose($h); $h = null;
            $actual = $this->validateXml($tmp);
            if ($actual !== $count) { throw new RuntimeException('Generated XML is invalid.'); }
            $hash = hash_file('sha256', $tmp);
            $file = 'heureka-'.$market.'-'.$hash.'.xml';
            $metadata = ['shop' => $this->shop, 'market' => $market, 'file' => $file, 'hash' => $hash, 'signature' => $signature, 'count' => $count, 'bytes' => filesize($tmp), 'generated' => time()];
            $this->replace($tmp, $dir.'/'.$file);
            list($manifestTmp, $mh) = $this->temporary($dir);
            try {
                self::write($mh, json_encode($metadata, JSON_UNESCAPED_SLASHES));
                if (!fflush($mh) || (function_exists('fsync') && !fsync($mh))) { throw new RuntimeException('Storage is not writable.'); }
            } finally { fclose($mh); }
            $this->replace($manifestTmp, $dir.'/heureka-'.$market.'.json');
            // Old snapshots have a one-day grace period for in-flight readers and recovery.
            foreach (glob($dir.'/heureka-'.$market.'-*.xml') ?: [] as $old) {
                if (basename($old) !== $file && !is_link($old) && filemtime($old) < time() - 86400) { @unlink($old); }
            }
            return $metadata;
        } finally {
            if (is_resource($h)) { fclose($h); }
            if (is_file($tmp)) { @unlink($tmp); }
            if ($manifestTmp !== null && is_file($manifestTmp)) { @unlink($manifestTmp); }
        }
    }
    public function validateXml($path)
    {
        $old = libxml_use_internal_errors(true);
        $reader = new XMLReader(); $count = 0; $root = false;
        try {
            if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) { throw new RuntimeException('Generated XML is invalid.'); }
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) { throw new RuntimeException('Generated XML is invalid.'); }
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 0) { $root = $reader->name === 'SHOP'; }
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'SHOPITEM') { ++$count; }
            }
            if (!$root || libxml_get_errors()) { throw new RuntimeException('Generated XML is invalid.'); }
        } finally { $reader->close(); libxml_clear_errors(); libxml_use_internal_errors($old); }
        return $count;
    }
    public function snapshot(array $v, $market, $signature)
    {
        $m = $this->info($v, $market);
        if (($m['signature'] ?? null) !== $signature) { throw new RuntimeException('Generate this feed first.'); }
        $dir = $this->prepare($v, false);
        $file = $dir.'/'.$m['file'];
        if (is_link($file) || !is_file($file)) { throw new RuntimeException('Feed temporarily unavailable.'); }
        $h = @fopen($file, 'rb');
        if (!$h) { throw new RuntimeException('Feed temporarily unavailable.'); }
        try {
            $stat = fstat($h); $hash = hash_init('sha256'); hash_update_stream($hash, $h);
            if ($stat['size'] !== ($m['bytes'] ?? null) || !hash_equals($m['hash'], hash_final($hash))) { throw new RuntimeException('Feed temporarily unavailable.'); }
            rewind($h);
            return ['handle' => $h, 'metadata' => $m];
        } catch (Throwable $e) { fclose($h); throw $e; }
    }
    public function info(array $v, $market)
    {
        if (!in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        $dir = $this->prepare($v, false); $path = $dir.'/heureka-'.$market.'.json';
        if (is_link($path) || !is_file($path) || filesize($path) > 16384) { throw new RuntimeException('Generate this feed first.'); }
        $m = json_decode((string) @file_get_contents($path), true);
        if (!is_array($m) || ($m['shop'] ?? null) !== $this->shop || ($m['market'] ?? null) !== $market
            || !is_string($m['file'] ?? null) || !is_string($m['hash'] ?? null)
            || !is_int($m['bytes'] ?? null) || $m['bytes'] < 1 || !is_int($m['count'] ?? null) || $m['count'] < 0 || !is_int($m['generated'] ?? null)
            || !preg_match('/^heureka-'.preg_quote($market, '/').'-[a-f0-9]{64}\.xml$/D', $m['file'] ?? '') || !preg_match('/^[a-f0-9]{64}$/D', $m['hash'] ?? '')) { throw new RuntimeException('Generate this feed first.'); }
        return $m;
    }
}
