<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';

/** External merge sorting: bounded rows and at most 32 open input runs. */
class JooboxHeurekaQualityReport
{
    private $dir; private $files = []; private $rows = []; private $runs = []; private $csv; private $path;
    private $duplicates; private $context; private $excluded; private $excludedPath; private $eanRows=[]; private $eanRuns=[];
    private $counts = ['excluded_items'=>0,'invalid_ean'=>0,'duplicate_items'=>0,'duplicate_groups'=>0,'ignored_overrides'=>0];
    const HEADER = ['shop','market','language','id_product','id_product_attribute','item_id','reference','combination_reference','ean','productname','attributes','reason'];
    public function __construct($dir, array $context, $duplicates)
    {
        $this->dir = $dir; $this->context = $context; $this->duplicates = $duplicates;
        list($this->path, $this->csv) = $this->temp();
        list($this->excludedPath,$this->excluded)=$this->temp();
        if (fputcsv($this->excluded,self::HEADER,',','"','')===false) { throw new RuntimeException('Storage is not writable.'); }
        $this->csv(self::HEADER);
    }
    private function temp()
    {
        $path = $this->dir.'/.quality-'.bin2hex(random_bytes(16)); $h = fopen($path, 'x+b');
        if (!$h) { throw new RuntimeException('Storage is not writable.'); }
        $this->files[] = $path;
        if (!chmod($path, 0600)) { fclose($h); throw new RuntimeException('Storage is not writable.'); }
        return [$path, $h];
    }
    private function csv(array $cells)
    {
        if (fputcsv($this->csv, array_map(['JooboxHeurekaQuality','csvCell'], $cells), ',', '"', '') === false) { throw new RuntimeException('Storage is not writable.'); }
    }
    public function exclude(array $identity,$reason)
    {
        $row=array_merge($this->context,$identity,['reason'=>$reason]); $cells=[];
        foreach (self::HEADER as $key) { $cells[]=JooboxHeurekaQuality::csvCell($row[$key]??''); }
        if (fputcsv($this->excluded,$cells,',','"','')===false) { throw new RuntimeException('Storage is not writable.'); }
        $this->counts['excluded_items']=($this->counts['excluded_items']??0)+1;
    }
    public function observe(array $item, array $identity, array $attributes, array $issues = [])
    {
        $details=[];
        foreach ($attributes as $a) { $details[]=array_intersect_key($a,array_flip(['id_group','id_attribute','group','value','selected'])); }
        $row = array_merge($this->context, $identity, ['item_id'=>$item['id'],'productname'=>JooboxHeurekaQuality::xmlText($item['title']), 'attributes'=>json_encode($details, JSON_UNESCAPED_UNICODE)]);
        foreach ($issues as $reason) {
            if ($reason === 'invalid_ean') { ++$this->counts['invalid_ean']; }
            if (in_array($reason,['stale_override','unapproved_override','orphan_override'],true)) { ++$this->counts['ignored_overrides']; }
            $this->issue($row, $reason);
        }
        if (!empty($item['ean'])) {
            $eanRow=$row;$eanRow['ean']=$item['ean'];$eanRow['_key']=hash('sha256',$item['ean']);$eanRow['_index_value']=$item['ean'];
            $this->eanRows[]=$eanRow;
            if (count($this->eanRows)>=1000) { $this->eanIndex(function () { $this->spill(); }); }
        }
        if ($this->duplicates && !in_array('orphan_override',$issues,true)) {
            $row['_key'] = hash('sha256', $row['productname']);
            $this->rows[] = $row;
            if (count($this->rows) >= 1000) { $this->spill(); }
        }
    }
    private function issue(array $row, $reason)
    {
        $row['reason'] = $reason; $cells = [];
        foreach (self::HEADER as $key) { $cells[] = $row[$key] ?? ''; }
        $this->csv($cells);
    }
    private static function compare(array $a, array $b) { return strcmp($a['_key'], $b['_key']) ?: strcmp($a['_index_value']??$a['productname'], $b['_index_value']??$b['productname']); }
    private function eanIndex(callable $work)
    {
        $rows=$this->rows;$runs=$this->runs;$this->rows=$this->eanRows;$this->runs=$this->eanRuns;
        try { $work(); } finally { $this->eanRows=$this->rows;$this->eanRuns=$this->runs;$this->rows=$rows;$this->runs=$runs; }
    }
    private function finishEan()
    {
        $this->spill();
        while (count($this->runs)>1) {
            $next=[];foreach (array_chunk($this->runs,32) as $runs) { $next[]=count($runs)===1?$runs[0]:$this->merge($runs); }$this->runs=$next;
        }
        if (!$this->runs) { return; }$h=fopen($this->runs[0],'rb');
        try {
            while (true) {
                $start=ftell($h);$first=$this->read($h);if ($first===null) { break; }$count=1;
                while (true) { $end=ftell($h);$row=$this->read($h);if ($row===null || self::compare($first,$row)!==0) { break; }++$count; }
                if ($count>1) {
                    $this->counts['duplicate_ean_items']=($this->counts['duplicate_ean_items']??0)+$count;
                    fseek($h,$start);for ($i=0;$i<$count;++$i) { $this->issue($this->read($h),'duplicate_ean'); }
                }
                fseek($h,$end);
            }
        } finally { fclose($h); }
    }
    private function spill()
    {
        if (!$this->rows) { return; }
        usort($this->rows, [self::class,'compare']);
        list($path,$h) = $this->temp();
        try { foreach ($this->rows as $row) { JooboxHeurekaStorage::write($h, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n"); } }
        finally { fclose($h); }
        $this->rows = []; $this->runs[] = $path;
    }
    private function read($handle)
    {
        $line = fgets($handle);
        if ($line === false && !feof($handle)) { throw new RuntimeException('Storage is unavailable.'); }
        return $line === false ? null : json_decode($line, true, 32, JSON_THROW_ON_ERROR);
    }
    private function merge(array $runs)
    {
        list($path,$out) = $this->temp(); $inputs = []; $heads = [];
        try {
            foreach ($runs as $i=>$run) { $inputs[$i] = fopen($run,'rb'); if (!$inputs[$i]) { throw new RuntimeException('Storage is unavailable.'); } $heads[$i]=$this->read($inputs[$i]); }
            while (true) {
                $least = null;
                foreach ($heads as $i=>$row) { if ($row !== null && ($least === null || self::compare($row,$heads[$least]) < 0)) { $least=$i; } }
                if ($least === null) { break; }
                JooboxHeurekaStorage::write($out,json_encode($heads[$least], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
                $heads[$least]=$this->read($inputs[$least]);
            }
        } finally { foreach ($inputs as $h) { if (is_resource($h)) { fclose($h); } } fclose($out); }
        foreach ($runs as $run) { unlink($run); }
        return $path;
    }
    public function finish()
    {
        if ($this->duplicates) {
            $this->spill();
            while (count($this->runs)>1) {
                $next=[]; foreach (array_chunk($this->runs,32) as $runs) { $next[]=count($runs)===1 ? $runs[0] : $this->merge($runs); } $this->runs=$next;
            }
            if ($this->runs) {
                $h=fopen($this->runs[0],'rb');
                try {
                    while (true) {
                        $start=ftell($h); $first=$this->read($h); if ($first===null) { break; }
                        $count=1; $cross=false; $sameAttributes=true;
                        while (true) {
                            $end=ftell($h); $row=$this->read($h);
                            if ($row===null || self::compare($first,$row)!==0) { break; }
                            ++$count; $cross=$cross || $row['id_product']!==$first['id_product'];
                            $sameAttributes=$sameAttributes && $row['attributes']===$first['attributes'] && ($row['source_name']??'')===($first['source_name']??'');
                        }
                        if ($count>1) {
                            ++$this->counts['duplicate_groups']; $this->counts['duplicate_items']+=$count;
                            fseek($h,$start);
                            for ($i=0;$i<$count;++$i) {
                                $row=$this->read($h); $this->issue($row,$cross ? 'duplicate_products' : 'duplicate_combinations');
                                $this->issue($row,$sameAttributes ? 'indistinguishable_source' : 'insufficient_name_attributes');
                            }
                        }
                        fseek($h,$end);
                    }
                } finally { fclose($h); }
            }
        }
        $this->eanIndex(function () { $this->finishEan(); });
        if (!fflush($this->csv) || (function_exists('fsync') && !fsync($this->csv))) { throw new RuntimeException('Storage is not writable.'); }
        fclose($this->csv); $this->csv=null;
        if (!fflush($this->excluded) || (function_exists('fsync') && !fsync($this->excluded))) { throw new RuntimeException('Storage is not writable.'); }
        fclose($this->excluded);$this->excluded=null;
        return ['path'=>$this->path,'hash'=>hash_file('sha256',$this->path),'bytes'=>filesize($this->path),'counts'=>$this->counts,
            'excluded'=>['path'=>$this->excludedPath,'hash'=>hash_file('sha256',$this->excludedPath),'bytes'=>filesize($this->excludedPath)],
            'checks'=>['duplicates'=>(bool) $this->duplicates,'ean'=>(bool) ($this->context['ean_checked']??false),'overrides'=>(bool) ($this->context['overrides_checked']??false)]];
    }
    public function __destruct()
    {
        if (is_resource($this->csv)) { fclose($this->csv); }
        if (is_resource($this->excluded)) { fclose($this->excluded); }
        foreach ($this->files as $file) { if (is_file($file) && !is_link($file)) { @unlink($file); } }
    }
}
