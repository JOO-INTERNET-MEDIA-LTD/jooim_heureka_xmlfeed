<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';

/** Module-owned mappings only. Never update native catalog/stock/price tables. */
class JooboxHeurekaOverrides
{
    private $shop;
    public function __construct($shop) { $this->shop=(int) $shop; }
    private static function table() { return _DB_PREFIX_.'jooim_hq_name_override'; }
    private static function readRows($sql) { return Db::getInstance()->executeS($sql,true,false); }
    private static function readRow($sql) { return Db::getInstance()->getRow($sql,false); }
    private static function readValue($sql) { return Db::getInstance()->getValue($sql,false); }
    public static function transactional()
    {
        $rows=self::readRows('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (\''.pSQL(self::table()).'\',\''.pSQL(_DB_PREFIX_.'configuration').'\')');
        return is_array($rows) && count($rows)===2 && count(array_filter($rows,static function ($row) { return strtoupper($row['ENGINE'])==='INNODB'; }))===2;
    }
    public static function install()
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `'.self::table().'` (
            id_shop INT UNSIGNED NOT NULL, market VARCHAR(2) NOT NULL, id_lang INT UNSIGNED NOT NULL,
            id_product INT UNSIGNED NOT NULL, id_product_attribute INT UNSIGNED NOT NULL DEFAULT 0,
            override_name VARCHAR(800) NOT NULL, approval_status VARCHAR(12) NOT NULL DEFAULT \'proposed\',
            identity_snapshot CHAR(64) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY (id_shop,market,id_lang,id_product,id_product_attribute),
            KEY approved_product (id_shop,market,id_lang,approval_status,id_product)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
    public static function snapshot(array $identity)
    {
        return hash('sha256',json_encode(array_map('strval',array_values($identity)),JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
    public static function identity($shop,$market,$lang,$product,$attribute,$reference,$combinationReference,$ean,$name,array $attributes=[])
    {
        $values=[];
        foreach (JooboxHeurekaQuality::attributes($attributes) as $a) { $values[]=[(int) $a['id_group'],(int) $a['id_attribute'],(string) $a['value']]; }
        return [$shop,$market,$lang,$product,$attribute,$reference,$combinationReference,$ean,$name,json_encode($values,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
    }
    private function scope($market,$lang)
    {
        if (!in_array($market,['sk','cz'],true) || (int) $lang<1 || $this->shop<1) { throw new RuntimeException('Invalid request.'); }
        return 'id_shop='.$this->shop.' AND market=\''.pSQL($market).'\' AND id_lang='.(int) $lang;
    }
    public function product($market,$lang,$id)
    {
        $rows=self::readRows('SELECT * FROM `'.self::table().'` WHERE '.$this->scope($market,$lang).' AND id_product='.(int) $id);
        if ($rows===false) { throw new RuntimeException('Quality data is unavailable.'); }
        $result=[]; foreach ($rows as $row) { $result[(int) $row['id_product_attribute']]=$row; } return $result;
    }
    public function rows($market,$lang,$afterProduct=0,$afterAttribute=0,$limit=100)
    {
        $rows=self::readRows('SELECT * FROM `'.self::table().'` WHERE '.$this->scope($market,$lang)
            .' AND (id_product>'.(int) $afterProduct.' OR (id_product='.(int) $afterProduct.' AND id_product_attribute>'.(int) $afterAttribute.'))'
            .' ORDER BY id_product,id_product_attribute LIMIT '.min(500,max(1,(int) $limit)));
        if ($rows===false) { throw new RuntimeException('Quality data is unavailable.'); } return $rows;
    }
    public function orphaned($market,$lang)
    {
        $this->scope($market,$lang);
        $product=0; $attribute=0;
        do {
            $rows=self::readRows('SELECT o.* FROM `'.self::table().'` o LEFT JOIN `'._DB_PREFIX_.'product_shop` ps ON ps.id_product=o.id_product AND ps.id_shop=o.id_shop LEFT JOIN `'._DB_PREFIX_.'product_lang` pl ON pl.id_product=o.id_product AND pl.id_shop=o.id_shop AND pl.id_lang=o.id_lang LEFT JOIN `'._DB_PREFIX_.'product_attribute` pa ON pa.id_product_attribute=o.id_product_attribute AND pa.id_product=o.id_product LEFT JOIN `'._DB_PREFIX_.'product_attribute_shop` pas ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_shop=o.id_shop WHERE o.id_shop='.$this->shop.' AND o.market=\''.pSQL($market).'\' AND o.id_lang='.(int) $lang.' AND (o.id_product>'.$product.' OR (o.id_product='.$product.' AND o.id_product_attribute>'.$attribute.')) AND (ps.id_product IS NULL OR pl.id_product IS NULL OR (o.id_product_attribute>0 AND (pa.id_product_attribute IS NULL OR pas.id_product_attribute IS NULL))) ORDER BY o.id_product,o.id_product_attribute LIMIT 500');
            if ($rows===false) { throw new RuntimeException('Quality data is unavailable.'); }
            foreach ($rows as $row) { $product=(int) $row['id_product']; $attribute=(int) $row['id_product_attribute']; yield $row; }
        } while (count($rows)===500);
    }
    public function validate(array $row, $market, $lang)
    {
        foreach (['id_product','id_product_attribute','id_shop','id_lang'] as $key) {
            if (!isset($row[$key]) || !is_scalar($row[$key]) || (!preg_match('/^(0|[1-9][0-9]{0,9})$/D',(string) $row[$key]) || (float) $row[$key]>4294967295)) { throw new RuntimeException('Invalid mapping identity.'); }
        }
        if ((int) $row['id_product']<1 || (int) $row['id_shop']!==$this->shop || (int) $row['id_lang']!==(int) $lang || ($row['market']??null)!==$market) { throw new RuntimeException('Invalid mapping identity.'); }
        if (!JooboxHeurekaQuality::validOverride($row['override_name']??null)) { throw new RuntimeException('Enter a valid name of at most 200 characters.'); }
        $id=(int) $row['id_product']; $attribute=(int) $row['id_product_attribute'];
        $native=self::readRow('SELECT p.reference,p.ean13,pl.name FROM `'._DB_PREFIX_.'product` p
            INNER JOIN `'._DB_PREFIX_.'product_shop` ps ON ps.id_product=p.id_product AND ps.id_shop='.$this->shop.'
            INNER JOIN `'._DB_PREFIX_.'product_lang` pl ON pl.id_product=p.id_product AND pl.id_shop='.$this->shop.' AND pl.id_lang='.(int) $lang.' WHERE p.id_product='.$id);
        if (!$native) { throw new RuntimeException('Product does not belong to this shop and language.'); }
        $cr=''; $ean=(string) $native['ean13']; $attributes=[];
        if ($attribute) {
            $a=self::readRow('SELECT pa.reference,pa.ean13 FROM `'._DB_PREFIX_.'product_attribute` pa INNER JOIN `'._DB_PREFIX_.'product_attribute_shop` pas ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_shop='.$this->shop.' WHERE pa.id_product='.$id.' AND pa.id_product_attribute='.$attribute);
            if (!$a) { throw new RuntimeException('Combination does not belong to this product and shop.'); }
            $cr=(string) $a['reference']; $ean=(string) $a['ean13'];
            $attributes=self::readRows('SELECT a.id_attribute_group AS id_group,a.id_attribute,al.name AS value FROM `'._DB_PREFIX_.'product_attribute_combination` pac INNER JOIN `'._DB_PREFIX_.'attribute` a ON a.id_attribute=pac.id_attribute INNER JOIN `'._DB_PREFIX_.'attribute_lang` al ON al.id_attribute=a.id_attribute AND al.id_lang='.(int) $lang.' WHERE pac.id_product_attribute='.$attribute);
            if ($attributes===false) { throw new RuntimeException('Quality data is unavailable.'); }
        } elseif (self::readValue('SELECT pa.id_product_attribute FROM `'._DB_PREFIX_.'product_attribute` pa INNER JOIN `'._DB_PREFIX_.'product_attribute_shop` pas ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_shop='.$this->shop.' WHERE pa.id_product='.$id)) {
            throw new RuntimeException('Select a combination for this product.');
        }
        foreach (['reference'=>(string) $native['reference'],'combination_reference'=>$cr,'ean'=>$ean] as $key=>$value) {
            if (isset($row[$key]) && $row[$key]!=='' && (string) $row[$key]!==$value) { throw new RuntimeException('Mapping identity no longer matches the catalog.'); }
            $row[$key]=$value;
        }
        $row['identity_snapshot']=self::snapshot(self::identity($this->shop,$market,$lang,$id,$attribute,(string) $native['reference'],$cr,$ean,(string) $native['name'],$attributes));
        return $row;
    }
    /** Caller holds the stable shop lock and a transaction including the config revision. */
    public function save(array $row,$market,$lang,$status='proposed')
    {
        if (!in_array($status,['proposed','approved','disabled'],true)) { throw new RuntimeException('Invalid request.'); }
        $row=$this->validate($row,$market,$lang);
        $where=$this->scope($market,$lang).' AND id_product='.(int) $row['id_product'].' AND id_product_attribute='.(int) $row['id_product_attribute'];
        $old=self::readRow('SELECT identity_snapshot FROM `'.self::table().'` WHERE '.$where);
        if ($status==='approved' && $old && $old['identity_snapshot']!==$row['identity_snapshot']) { throw new RuntimeException('Mapping identity no longer matches the catalog.'); }
        $sql='INSERT INTO `'.self::table().'` (id_shop,market,id_lang,id_product,id_product_attribute,override_name,approval_status,identity_snapshot,created_at,updated_at) VALUES ('
            .$this->shop.',\''.pSQL($market).'\','.(int) $lang.','.(int) $row['id_product'].','.(int) $row['id_product_attribute'].',\''.pSQL($row['override_name'],true).'\',\''.pSQL($status).'\',\''.pSQL($row['identity_snapshot']).'\',UTC_TIMESTAMP(),UTC_TIMESTAMP())'
            .' ON DUPLICATE KEY UPDATE override_name=VALUES(override_name),approval_status=VALUES(approval_status),identity_snapshot=VALUES(identity_snapshot),updated_at=UTC_TIMESTAMP()';
        if (!Db::getInstance()->execute($sql)) { throw new RuntimeException('Quality data is unavailable.'); }
    }
    public function remove($market,$lang,$product,$attribute)
    {
        if (!Db::getInstance()->execute('DELETE FROM `'.self::table().'` WHERE '.$this->scope($market,$lang).' AND id_product='.(int) $product.' AND id_product_attribute='.(int) $attribute)) { throw new RuntimeException('Quality data is unavailable.'); }
    }
    public function previewCsv($handle,$delimiter,$market,$lang,$maxRows,$maxBytes)
    {
        if (!in_array($delimiter,[',',';',"\t"],true)) { throw new RuntimeException('Invalid CSV delimiter.'); }
        $stat=fstat($handle);
        if (!$stat || $stat['size']>$maxBytes) { throw new RuntimeException('CSV size limit exceeded.'); }
        $this->csvSyntax($handle,$delimiter);
        $header=fgetcsv($handle,0,$delimiter,'"','');
        if (!$header) { throw new RuntimeException('Invalid CSV header.'); }
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
        $required=['id_product','id_product_attribute','id_shop','id_lang','market','override_name'];
        if (count($header)!==count(array_unique($header)) || array_diff($required,$header) || array_diff($header,array_merge($required,['reference','combination_reference','ean','approval_status','name_encoding']))) { throw new RuntimeException('Invalid CSV header.'); }
        $result=[]; $seen=[]; $number=1;
        while (($cells=fgetcsv($handle,0,$delimiter,'"',''))!==false) {
            ++$number; if ($number-1>$maxRows) { throw new RuntimeException('CSV row limit exceeded.'); }
            $entry=['line'=>$number,'error'=>''];
            try {
                if (count($cells)!==count($header)) { throw new RuntimeException('Invalid CSV row.'); }
                $row=array_combine($header,$cells);
                foreach ($row as $value) { if (!preg_match('//u',$value) || strpos($value,"\0")!==false) { throw new RuntimeException('CSV must use UTF-8.'); } }
                if (($row['name_encoding']??'literal')==='spreadsheet_safe') {
                    if (substr($row['override_name'],0,1)!=="'") { throw new RuntimeException('Invalid CSV row.'); }
                    $row['override_name']=substr($row['override_name'],1);
                } elseif (($row['name_encoding']??'literal')!=='literal') { throw new RuntimeException('Invalid CSV row.'); }
                $row=$this->validate($row,$market,$lang); $key=$row['id_product'].':'.$row['id_product_attribute'];
                if (isset($seen[$key])) { throw new RuntimeException('Duplicate CSV mapping.'); } $seen[$key]=true;
                $row['approval_status']='proposed'; $entry['row']=$row;
            } catch (RuntimeException $e) { $entry['error']=$e->getMessage(); }
            $result[]=$entry;
        }
        return $result;
    }
    public static function csvSyntax($handle,$delimiter)
    {
        rewind($handle); if (fread($handle,3)!=="\xEF\xBB\xBF") { rewind($handle); }
        $state=0; // field start, quoted, unquoted, just closed quote
        while (($char=fgetc($handle))!==false) {
            if ($state===1) { if ($char==='"') { $state=3; } continue; }
            if ($state===3) {
                if ($char==='"') { $state=1; continue; }
                if ($char===$delimiter || $char==="\r" || $char==="\n") { $state=0; continue; }
                throw new RuntimeException('Invalid CSV row.');
            }
            if ($char==='"') { if ($state!==0) { throw new RuntimeException('Invalid CSV row.'); } $state=1; }
            elseif ($char===$delimiter || $char==="\r" || $char==="\n") { $state=0; }
            else { $state=2; }
        }
        if ($state===1 || !feof($handle)) { throw new RuntimeException('Invalid CSV row.'); }
        rewind($handle);
    }
}
