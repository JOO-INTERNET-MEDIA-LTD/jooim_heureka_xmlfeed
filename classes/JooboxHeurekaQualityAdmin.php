<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaOverrides.php';
require_once __DIR__.'/JooboxHeurekaContentAdmin.php';

/** Render within existing panels; every action uses the existing POST/CSRF/shop gate. */
class JooboxHeurekaQualityAdmin
{
    private $module; private $context; private $service;
    public function __construct($module,$context,$service) { $this->module=$module; $this->context=$context; $this->service=$service; }
    private function e($v) { return htmlspecialchars((string) $v,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
    private function t($v) { return $this->e($this->module->text($v)); }
    private function input($name,$label,$value='',$type='text',$external=false)
    {
        return '<div class="form-group"><label for="qh-'.$this->e($name).'">'.$this->t($label).'</label><input class="form-control" id="qh-'.$this->e($name).'" name="'.$this->e($name).'" type="'.$type.'" value="'.$this->e($value).'"'.($external?' form="jh-quality-form"':'').'></div>';
    }
    private function policies($name,$selected,$approved=true)
    {
        $labels=['legacy'=>'Existing behavior','product'=>'Product name only','all'=>'Product name and all attributes','selected'=>'Product name and selected attribute groups'];
        if ($approved) { $labels['approved']='Use my approved feed names'; }
        $html='<select class="form-control" name="'.$this->e($name).'">';
        foreach ($labels as $id=>$label) { $html.='<option value="'.$id.'"'.($selected===$id?' selected':'').'>'.$this->t($label).'</option>'; }
        return $html.'</select>';
    }
    public function settings(array $v)
    {
        $html='<h3>'.$this->t('Product data quality').'</h3><p class="help-block">'.$this->t('Name policies affect PRODUCTNAME. PRODUCT changes only with its separate switch; PARAM stays unchanged. Regenerate after saving.').'</p>';
        foreach (['sk','cz'] as $market) {
            $p=strtoupper($market); $q=$v[$p.'_QUALITY'];
            $html.='<div class="jh-card jh-quality-settings" data-jh-market="'.$market.'"'.(!$v[$p.'_ENABLED']?' hidden':'').'><h4>Heureka.'.$market.'</h4>';
            $html.='<label>'.$this->t('Product name optimization').$this->policies($p.'_QUALITY[policy]',$q['policy']).'</label>';
            $html.='<label>'.$this->t('Fallback name policy').$this->policies($p.'_QUALITY[fallback]',$q['fallback'],false).'</label>';
            $html.='<div class="form-group"><label>'.$this->t('Selected attribute groups').'<select multiple class="form-control" name="'.$p.'_QUALITY[groups][]">';
            foreach ($this->service->config()->attributeGroups($v[$p.'_LANG']) as $group) {
                $id=(int) $group['id_attribute_group'];
                $html.='<option value="'.$id.'"'.(in_array($id,$q['groups'],true)?' selected':'').'>'.$this->e($group['name']).' (#'.$id.')</option>';
            }
            $html.='</select></label></div>';
            foreach (['normalize'=>'Normalize product names in XML','ean_checksum'=>'Validate EAN-13 check digits','duplicates'=>'Detect duplicate product names','product_match'=>'Use optimized name in PRODUCT'] as $key=>$label) {
                $html.=JooimPortfolioAdmin::toggle($p.'_QUALITY['.$key.']',$this->module->text($label),$q[$key],'qh-'.$p.'-'.$key);
            }
            $html.='<p class="help-block">'.$this->t('Omitting attributes may produce duplicate names. No missing specifications or EAN digits are invented.').'</p></div>';
        }
        return $html.(new JooboxHeurekaContentAdmin($this->module,$this->context,$this->service))->settings($v);
    }
    public function management(array $v)
    {
        $html='<details class="jh-card"><summary>'.$this->t('Custom product names in the feed').'</summary><p class="help-block">'.$this->t('Optional: use a different name only in XML. The shop name stays unchanged. Save a draft, preview it, then approve it and choose the custom-name policy. You can skip this section.').'</p>';
        $html.='<label>'.$this->t('Market').'<select class="form-control" name="quality_market" form="jh-quality-form">';
        foreach (['sk','cz'] as $market) { if ($v[strtoupper($market).'_ENABLED']) { $html.='<option value="'.$market.'"'.(Tools::getValue('quality_market','sk')===$market?' selected':'').'>Heureka.'.$market.'</option>'; } }
        $html.='</select></label><div class="jh-grid">';
        $html.=$this->input('quality_product','Product ID','','text',true).$this->input('quality_attribute','Combination ID (zero for a simple product)','0','text',true).'</div>';
        $html.=$this->input('quality_name','Name used only in the feed','','text',true);
        $html.='<div class="jh-generation-actions">';
        foreach (['preview'=>'Preview product names','save'=>'Save name draft','list'=>'Show saved feed names','export'=>'Export mappings CSV','report'=>'Export diagnostic CSV'] as $action=>$label) {
            $html.='<button class="btn btn-default" type="submit" form="jh-quality-form" name="qualityAction" value="'.$action.'">'.$this->t($label).'</button> ';
        }
        $html.='</div><h4>'.$this->t('Import mappings with preview').'</h4><label>'.$this->t('CSV delimiter').'<select class="form-control" name="quality_delimiter" form="jh-quality-form"><option value=",">,</option><option value=";">;</option><option value="tab">TAB</option></select></label>';
        $html.='<input type="file" name="quality_csv" accept=".csv,text/csv" form="jh-quality-form"><button class="btn btn-default" type="submit" form="jh-quality-form" name="qualityAction" value="import_preview">'.$this->t('Preview CSV import').'</button>';
        $html.=$this->input('QUALITY_CSV_MAX_ROWS','CSV maximum rows',$v['QUALITY_CSV_MAX_ROWS']).$this->input('QUALITY_CSV_MAX_BYTES','CSV maximum bytes',$v['QUALITY_CSV_MAX_BYTES']);
        return $html.'</details>'.(new JooboxHeurekaContentAdmin($this->module,$this->context,$this->service))->management($v);
    }
    public function summary(array $meta)
    {
        $counts=$meta['quality']['counts']??[]; $html='';
        foreach (['excluded_items'=>'Excluded products','invalid_ean'=>'Invalid EAN values','duplicate_items'=>'Items with duplicate names','duplicate_groups'=>'Duplicate name groups','ignored_overrides'=>'Ignored or stale overrides'] as $key=>$label) {
            $check=$key==='invalid_ean'?'ean':($key==='ignored_overrides'?'overrides':'duplicates');
            $html.='<dt>'.$this->t($label).'</dt><dd>'.$this->e(($key==='excluded_items' || !empty($meta['quality']['checks'][$check]))?($counts[$key]??'—'):'—').'</dd>';
        }
        return $html;
    }
    private function number($name,$zero=false)
    {
        $v=Tools::getValue($name,'');
        if (!is_string($v) || !preg_match($zero?'/^(0|[1-9][0-9]{0,9})$/D':'/^[1-9][0-9]{0,9}$/D',$v) || (float) $v>4294967295) { throw new RuntimeException('Invalid mapping identity.'); }
        return (int) $v;
    }
    private function row($market,$lang)
    {
        return ['id_product'=>$this->number('quality_product'),'id_product_attribute'=>$this->number('quality_attribute',true),'id_shop'=>(int) $this->context->shop->id,'id_lang'=>$lang,'market'=>$market,'override_name'=>Tools::getValue('quality_name','')];
    }
    private function outputCsv($handle,$filename)
    {
        header('Content-Type: text/csv; charset=UTF-8'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="'.$filename.'"'); fpassthru($handle); fclose($handle); exit;
    }
    private function export($store,$market,$lang)
    {
        $h=fopen('php://temp/maxmemory:1048576','w+b');
        $header=['id_product','id_product_attribute','id_shop','id_lang','market','override_name','approval_status','name_encoding'];
        fputcsv($h,$header,',','"',''); $product=0; $attribute=0;
        do {
            $rows=$store->rows($market,$lang,$product,$attribute,500);
            foreach ($rows as $row) {
                $row['name_encoding']=JooboxHeurekaQuality::csvCell($row['override_name'])===$row['override_name']?'literal':'spreadsheet_safe';
                $values=[]; foreach ($header as $key) { $values[]=JooboxHeurekaQuality::csvCell($row[$key]); }
                fputcsv($h,$values,',','"',''); $product=(int) $row['id_product']; $attribute=(int) $row['id_product_attribute'];
            }
        } while (count($rows)===500);
        rewind($h); return $h;
    }
    public function handle()
    {
        $action=Tools::getValue('qualityAction');
        if (is_string($action) && preg_match('/^content:(sk|cz|chosen):([a-z_]+)$/D',$action,$contentAction)) { return (new JooboxHeurekaContentAdmin($this->module,$this->context,$this->service))->handle($contentAction[1],$contentAction[2]); }
        $v=$this->service->config()->values(); $market=Tools::getValue('quality_market');
        $parts=is_string($action)?explode(':',$action):[];
        if (count($parts)===2 && in_array($parts[0],['excluded','report'],true)) { list($action,$market)=$parts; }
        if (count($parts)===4) { list($action,$market,$product,$attribute)=$parts; }
        if (!in_array($market,['sk','cz'],true) || !$v[strtoupper($market).'_ENABLED']) { throw new RuntimeException('Invalid market.'); }
        $lang=$this->service->config()->market($market,$v)['language']; $shop=(int) $this->context->shop->id; $store=new JooboxHeurekaOverrides($shop);
        if ($action==='excluded') { $this->outputCsv($this->service->storage()->report($v,$market,'excluded'),'heureka-'.$market.'-excluded.csv'); }
        if ($action==='report') { $this->outputCsv($this->service->storage()->report($v,$market),'heureka-'.$market.'-quality.csv'); }
        if ($action==='export') {
            $lock=$this->service->storage()->lock();
            try {
                $fresh=$this->service->config()->refresh();
                if (!$fresh[strtoupper($market).'_ENABLED'] || (int) $fresh[strtoupper($market).'_LANG']!==$lang) { throw new RuntimeException('Invalid market.'); }
                $h=$this->export($store,$market,$lang);
            } finally { JooboxHeurekaStorage::unlock($lock); }
            $this->outputCsv($h,'heureka-'.$market.'-name-mappings.csv');
        }
        if ($action==='list') {
            $html='<div class="jh-card jh-quality-result"><h4>'.$this->t('Custom product names in the feed').'</h4><p>'.$this->t('Showing up to 100 mappings. Use CSV export for a complete backup.').'</p><table class="table"><thead><tr><th>ITEM_ID</th><th>'.$this->t('Name used only in the feed').'</th><th>'.$this->t('Status').'</th><th>'.$this->t('Actions').'</th></tr></thead><tbody>';
            foreach ($store->rows($market,$lang) as $row) {
                $html.='<tr><td>'.(int) $row['id_product'].'-'.(int) $row['id_product_attribute'].'</td><td>'.$this->e($row['override_name']).'</td><td>'.$this->t(ucfirst($row['approval_status'])).'</td><td>';
                foreach (['approve'=>'Approve','disable'=>'Disable','delete'=>'Remove mapping'] as $op=>$label) { $html.='<button class="btn btn-default" form="jh-quality-form" name="qualityAction" value="'.$op.':'.$market.':'.(int) $row['id_product'].':'.(int) $row['id_product_attribute'].'">'.$this->t($label).'</button> '; }
                $html.='</td></tr>';
            }
            return $html.'</tbody></table></div>';
        }
        if ($action==='preview') {
            $id=$this->number('quality_product'); $a=$this->number('quality_attribute',true);
            // Native membership check before the catalog preview, without requiring a proposed name.
            $native=$store->validate(array_replace($this->row($market,$lang),['override_name'=>'Preview']),$market,$lang);
            $html='<div class="jh-card jh-quality-result"><h4>'.$this->t('Preview product names').'</h4>';
            $names=[]; $target=null;
            foreach ((new JooboxHeurekaCatalog($this->context))->stream($v,$this->service->config()->market($market,$v),null,$id) as $item) {
                $nameKey=hash('sha256',$item['title']); $names[$nameKey]=($names[$nameKey]??0)+1;
                if ($item['id']!==(string) $id.($a?'-'.$a:'')) { continue; }
                $target=$item['title'];
                $html.='<dl><dt>PRODUCTNAME</dt><dd>'.$this->e($item['title']).'</dd><dt>PRODUCT</dt><dd>'.$this->e($item['product_title']).'</dd></dl>';
                $html.='<dl><dt>EAN</dt><dd>'.$this->e($native['ean']).' → '.$this->e($item['ean']!==''?$item['ean']:'—').'</dd><dt>PARAM</dt><dd>';
                foreach ($item['params'] as $param) { $html.=$this->e($param['group']).': '.$this->e($param['value']).'<br>'; }
                $html.='</dd></dl>';
            }
            if ($target!==null && ($names[hash('sha256',$target)]??0)>1) { $html.='<p>'.$this->t('Items with duplicate names').': '.(int) $names[hash('sha256',$target)].'</p>'; }
            $candidate=Tools::getValue('quality_name','');
            if ($candidate!=='') { if (!JooboxHeurekaQuality::validOverride($candidate)) { throw new RuntimeException('Enter a valid name of at most 200 characters.'); } $html.='<p>'.$this->t('Proposed').': '.$this->e($candidate).'</p>'; }
            return $html.'</div>';
        }
        if ($action==='import_preview') {
            $file=$_FILES['quality_csv']??[];
            if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'')) { throw new RuntimeException('Invalid CSV upload.'); }
            $h=fopen($file['tmp_name'],'rb'); if (!$h) { throw new RuntimeException('Invalid CSV upload.'); }
            $delimiter=Tools::getValue('quality_delimiter',','); if ($delimiter==='tab') { $delimiter="\t"; }
            try { $rows=$store->previewCsv($h,$delimiter,$market,$lang,$v['QUALITY_CSV_MAX_ROWS'],$v['QUALITY_CSV_MAX_BYTES']); } finally { fclose($h); }
            $payload=base64_encode(json_encode(['shop'=>$shop,'market'=>$market,'language'=>$lang,'expires'=>time()+900,'revision'=>$v[strtoupper($market).'_OVERRIDE_REVISION'],'rows'=>$rows],JSON_THROW_ON_ERROR));
            $signature=hash_hmac('sha256',$payload,Tools::getAdminTokenLite('AdminModules'));
            $html='<div class="jh-card jh-quality-result"><h4>'.$this->t('CSV import preview').'</h4><table class="table"><thead><tr><th>'.$this->t('CSV row').'</th><th>'.$this->t('Name used only in the feed').'</th><th>'.$this->t('Status').'</th></tr></thead><tbody>'; $valid=true;
            foreach ($rows as $entry) { $valid=$valid && $entry['error']===''; $html.='<tr><td>'.(int) $entry['line'].'</td><td>'.$this->e($entry['row']['override_name']??'').'</td><td>'.$this->t($entry['error']?:'Proposed').'</td></tr>'; }
            $html.='</tbody></table><input type="hidden" form="jh-quality-form" name="quality_preview" value="'.$this->e($payload).'"><input type="hidden" form="jh-quality-form" name="quality_signature" value="'.$signature.'">';
            if ($valid && $rows) { $html.='<button class="btn btn-primary" form="jh-quality-form" name="qualityAction" value="import_commit">'.$this->t('Import proposals').'</button>'; }
            return $html.'</div>';
        }
        $lock=$this->service->storage()->lock(); $transaction=false;
        $previousRaw=null;
        try {
            $v=$this->service->config()->refresh();
            $previousRaw=Configuration::get('JOOHEUREKA_CONFIG',null,(int) $this->context->shop->id_shop_group,$shop);
            if ((int) $v[strtoupper($market).'_LANG']!==$lang || !$v[strtoupper($market).'_ENABLED']) { throw new RuntimeException('Invalid market.'); }
            if (!JooboxHeurekaOverrides::transactional()) { throw new RuntimeException('Quality data is unavailable.'); }
            if (!Db::getInstance()->execute('START TRANSACTION')) { throw new RuntimeException('Quality data is unavailable.'); } $transaction=true;
            if ($action==='save') { $store->save($this->row($market,$lang),$market,$lang); }
            elseif (in_array($action,['approve','disable','delete'],true) && count($parts)===4 && ctype_digit($product) && ctype_digit($attribute)) {
                if ($action==='delete') { $store->remove($market,$lang,$product,$attribute); }
                else {
                    $rows=$store->product($market,$lang,$product); $row=$rows[(int) $attribute]??null;
                    if (!$row) { throw new RuntimeException('Invalid mapping identity.'); }
                    $store->save($row,$market,$lang,$action==='approve'?'approved':'disabled');
                }
            } elseif ($action==='import_commit') {
                $payload=Tools::getValue('quality_preview',''); $signature=Tools::getValue('quality_signature','');
                if (!is_string($payload) || strlen($payload)>4*$v['QUALITY_CSV_MAX_BYTES'] || !is_string($signature) || !hash_equals(hash_hmac('sha256',$payload,Tools::getAdminTokenLite('AdminModules')),$signature)) { throw new RuntimeException('Invalid CSV preview.'); }
                $data=json_decode((string) base64_decode($payload,true),true,32,JSON_THROW_ON_ERROR);
                if (!is_array($data) || ($data['shop']??null)!==$shop || ($data['market']??null)!==$market || ($data['language']??null)!==$lang || ($data['expires']??0)<time() || ($data['revision']??null)!==$v[strtoupper($market).'_OVERRIDE_REVISION'] || !is_array($data['rows']) || count($data['rows'])>$v['QUALITY_CSV_MAX_ROWS']) { throw new RuntimeException('Invalid CSV preview.'); }
                foreach ($data['rows'] as $entry) { if ($entry['error']!=='') { throw new RuntimeException('Invalid CSV preview.'); } $row=$store->validate($entry['row'],$market,$lang); if ($row['identity_snapshot']!==$entry['row']['identity_snapshot']) { throw new RuntimeException('Mapping identity no longer matches the catalog.'); } $store->save($row,$market,$lang); }
            } else { throw new RuntimeException('Invalid request.'); }
            ++$v[strtoupper($market).'_OVERRIDE_REVISION']; $this->service->config()->persist($v);
            if (!Db::getInstance()->execute('COMMIT')) { throw new RuntimeException('Quality data is unavailable.'); } $transaction=false;
            return '<p>'.$this->t('Mappings saved. Regenerate the feed.').'</p>';
        } finally {
            try {
                if ($transaction) {
                    Db::getInstance()->execute('ROLLBACK');
                    if (method_exists('Configuration','set')) { Configuration::set('JOOHEUREKA_CONFIG',$previousRaw,(int) $this->context->shop->id_shop_group,$shop); }
                }
            } finally { JooboxHeurekaStorage::unlock($lock); }
        }
    }
}
