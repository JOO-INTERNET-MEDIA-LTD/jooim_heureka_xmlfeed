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
        return $this->root.'/'.$relative;
    }
    private function prefix($market) { return 'shop-'.$this->shop.'-heureka-'.$market; }

    public function prepare(array $v, $create = true)
    {
        $path = $this->resolved($v);
        $dir = $this->directory(substr($path, strlen($this->root) + 1), $create);
        if ($create) {
            if (!is_writable($dir)) { throw new RuntimeException('Storage is not writable.'); }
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
    public function publish(array $v, $market, $signature, callable $writer, ?callable $quality = null)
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
            $file = $this->prefix($market).'-'.$hash.'.xml';
            $metadata = ['shop' => $this->shop, 'market' => $market, 'file' => $file, 'hash' => $hash, 'signature' => $signature, 'count' => $count, 'bytes' => filesize($tmp), 'generated' => time()];
            if ($quality !== null) {
                $report=$quality();
                $reportFile=$this->prefix($market).'-'.$hash.'-'.$report['hash'].'.csv';
                $this->replace($report['path'],$dir.'/'.$reportFile);
                $metadata['quality']=['file'=>$reportFile,'hash'=>$report['hash'],'bytes'=>$report['bytes'],'counts'=>$report['counts'],'checks'=>$report['checks']];
                if (isset($report['excluded'])) {
                    $e=$report['excluded'];$name=$this->prefix($market).'-'.$hash.'-excluded-'.$e['hash'].'.csv';
                    $this->replace($e['path'],$dir.'/'.$name);
                    $metadata['excluded']=['file'=>$name,'hash'=>$e['hash'],'bytes'=>$e['bytes']];
                }
            }
            $this->replace($tmp, $dir.'/'.$file);
            list($manifestTmp, $mh) = $this->temporary($dir);
            try {
                self::write($mh, json_encode($metadata, JSON_UNESCAPED_SLASHES));
                if (!fflush($mh) || (function_exists('fsync') && !fsync($mh))) { throw new RuntimeException('Storage is not writable.'); }
            } finally { fclose($mh); }
            $this->replace($manifestTmp, $dir.'/'.$this->prefix($market).'.json');
            // Old snapshots have a one-day grace period for in-flight readers and recovery.
            foreach (glob($dir.'/'.$this->prefix($market).'-*.xml') ?: [] as $old) {
                if (basename($old) !== $file && !is_link($old) && filemtime($old) < time() - 86400) { @unlink($old); }
            }
            foreach (glob($dir.'/'.$this->prefix($market).'-*.csv') ?: [] as $old) {
                if (basename($old)!==($metadata['quality']['file']??'') && basename($old)!==($metadata['excluded']['file']??'') && !is_link($old) && filemtime($old)<time()-86400) { @unlink($old); }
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
    /** The optional legacy fingerprint argument no longer controls public availability. */
    public function snapshot(array $v, $market, $signature = null)
    {
        // A reader can load the old manifest immediately before publication prunes
        // its old XML. Retry the CURRENT manifest once; never search unreferenced files.
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            try { return $this->openPublishedSnapshot($v, $market); }
            catch (RuntimeException $e) { if ($attempt === 1) { throw $e; } }
        }
        throw new RuntimeException('Feed temporarily unavailable.');
    }
    protected function openSnapshotFile($path) { return @fopen($path, 'rb'); }
    private function openPublishedSnapshot(array $v, $market)
    {
        list($m, $dir) = $this->load($v, $market);
        $file = $dir.'/'.$m['file'];
        clearstatcache(true, $file);
        if (is_link($file) || !is_file($file)) { throw new RuntimeException('Feed temporarily unavailable.'); }
        $h = $this->openSnapshotFile($file);
        if (!$h) { throw new RuntimeException('Feed temporarily unavailable.'); }
        try {
            $stat = fstat($h); $hash = hash_init('sha256'); hash_update_stream($hash, $h);
            if ($stat['size'] !== ($m['bytes'] ?? null) || !hash_equals($m['hash'], hash_final($hash))) { throw new RuntimeException('Feed temporarily unavailable.'); }
            rewind($h);
            return ['handle' => $h, 'metadata' => $m];
        } catch (Throwable $e) { fclose($h); throw $e; }
    }
    public function info(array $v, $market) { return $this->load($v, $market)[0]; }
    /** Admin-only caller; validate report ownership and integrity independently of public XML. */
    public function report(array $v,$market,$kind='quality')
    {
        if (!in_array($kind,['quality','excluded'],true)) { throw new RuntimeException('Invalid request.'); }
        list($m,$dir)=$this->load($v,$market); $r=$m[$kind]??[];
        if (!is_string($r['file']??null) || !preg_match('/^'.preg_quote($this->prefix($market),'/').'-'.$m['hash'].'-'.($kind==='excluded'?'excluded-':'').'[a-f0-9]{64}\.csv$/D',$r['file'])
            || !is_string($r['hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$r['hash']) || !is_int($r['bytes']??null)) { throw new RuntimeException('Generate this feed first.'); }
        $path=$dir.'/'.$r['file'];
        if (is_link($path) || !is_file($path)) { throw new RuntimeException('Storage is unavailable.'); }
        $h=fopen($path,'rb'); if (!$h) { throw new RuntimeException('Storage is unavailable.'); }
        try {
            $hash=hash_init('sha256'); hash_update_stream($hash,$h);
            if (fstat($h)['size']!==$r['bytes'] || !hash_equals($r['hash'],hash_final($hash))) { throw new RuntimeException('Storage is unavailable.'); }
            rewind($h); return $h;
        } catch (Throwable $e) { fclose($h); throw $e; }
    }
    private function load(array $v, $market)
    {
        if (!in_array($market, ['sk','cz'], true)) { throw new RuntimeException('Invalid market.'); }
        $dir = $this->prepare($v, false); $path = $dir.'/'.$this->prefix($market).'.json';
        if (!file_exists($path) && isset($v['STORAGE_ID']) && is_string($v['STORAGE_ID']) && preg_match('/^[a-f0-9]{48}$/D', $v['STORAGE_ID'])) {
            // Read existing 1.01.00 snapshots until an explicit generation publishes the flat layout.
            $legacy = self::relative($v['EXPORT_DIR']).'/shop-'.$this->shop.'-joobox-heureka/'.$v['STORAGE_ID'];
            $dir = $this->directory($legacy, false); $path = $dir.'/heureka-'.$market.'.json';
        }
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path) || filesize($path) > 16384) { throw new RuntimeException('Generate this feed first.'); }
        $m = json_decode((string) @file_get_contents($path), true);
        if (!is_array($m) || ($m['shop'] ?? null) !== $this->shop || ($m['market'] ?? null) !== $market
            || !is_string($m['file'] ?? null) || !is_string($m['hash'] ?? null)
            || !is_int($m['bytes'] ?? null) || $m['bytes'] < 1 || !is_int($m['count'] ?? null) || $m['count'] < 0 || !is_int($m['generated'] ?? null)
            || !preg_match('/^(?:shop-'.$this->shop.'-)?heureka-'.preg_quote($market, '/').'-[a-f0-9]{64}\.xml$/D', $m['file'] ?? '') || !preg_match('/^[a-f0-9]{64}$/D', $m['hash'] ?? '')) { throw new RuntimeException('Generate this feed first.'); }
        return [$m, $dir];
    }
}
