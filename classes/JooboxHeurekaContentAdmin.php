<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaContent.php';
require_once __DIR__.'/JooboxHeurekaOverrides.php';

/** Authorized by the existing qualityAction POST/employee/shop/CSRF gate. */
class JooboxHeurekaContentAdmin
{
    private $module; private $context; private $service;
    public function __construct($module,$context,$service) { $this->module=$module;$this->context=$context;$this->service=$service; }
    private function e($s) { return htmlspecialchars((string) $s,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
    private function t($s) { return $this->e($this->module->text($s)); }
    private function field($name,$label,$value,$type='text',array $choices=[],$external=false)
    {
        $attr=$external?' form="jh-content-form"':''; $id='jhc-'.preg_replace('/[^a-z0-9_-]/i','-',$name);
        $html='<div class="form-group"><label for="'.$id.'">'.$this->t($label).'</label>';
        if ($choices) {
            $html.='<select class="form-control" id="'.$id.'" name="'.$this->e($name).'"'.$attr.'>';
            foreach ($choices as $key=>$text) { $html.='<option value="'.$this->e($key).'"'.((string) $key===(string) $value?' selected':'').'>'.$this->t($text).'</option>'; } $html.='</select>';
        } elseif ($type==='textarea') { $html.='<textarea class="form-control" rows="3" id="'.$id.'" name="'.$this->e($name).'"'.$attr.'>'.$this->e($value).'</textarea>'; }
        else { $html.='<input class="form-control" type="'.$type.'" id="'.$id.'" name="'.$this->e($name).'" value="'.$this->e($value).'"'.$attr.'>'; }
        return $html.'</div>';
    }
    public function settings(array $v)
    {
        $html='<h3>'.$this->t('Feed content and exclusions').'</h3>';
        foreach (['sk','cz'] as $market) {
            $p=strtoupper($market);$c=$v[$p.'_CONTENT'];
            $html.='<div class="jh-card" data-jh-market="'.$market.'"'.(!$v[$p.'_ENABLED']?' hidden':'').'><h4>Heureka.'.$market.'</h4>';
            $html.=$this->field($p.'_CONTENT[fallback_brand]','Brand when missing in catalog',$c['fallback_brand']);
            $html.='<p class="help-block">'.$this->t('OEM is a configurable feed placeholder, not a verified manufacturer. Empty preserves a missing brand. Category names never become brands.').'</p>';
            foreach (['include_without_ean'=>'Export products without a valid EAN','exclude_missing_category'=>'Exclude products without a category','exclude_bad_description'=>'Exclude products with an insufficient description','exclude_missing_brand'=>'Exclude products without a brand'] as $key=>$label) {
                $html.=JooimPortfolioAdmin::toggle($p.'_CONTENT['.$key.']',$this->module->text($label),$c[$key],'jhc-'.$p.'-'.$key);
            }
            $html.=$this->field($p.'_CONTENT[description_source]','Description source',$c['description_source'],'select',['short'=>'Short description first','full'=>'Full description first','smart'=>'Use full description when short text is insufficient']);
            $html.=$this->field($p.'_CONTENT[description_min]','Minimum description length for diagnostics',$c['description_min']);
            $html.=$this->field($p.'_CONTENT[category_mode]','Category source',$c['category_mode'],'select',['legacy'=>'Shop category path','mapped'=>'Heureka category mapping']);
            $html.='<p class="help-block">'.$this->t('Exclusions affect only the feed, never product activity in the shop. Save and regenerate; download excluded items in Export and storage.').'</p></div>';
        }
        return $html;
    }
    private function categories($language)
    {
        $rows=Db::getInstance()->executeS('SELECT cs.id_category,cl.name FROM `'._DB_PREFIX_.'category_shop` cs INNER JOIN `'._DB_PREFIX_.'category_lang` cl ON cl.id_category=cs.id_category AND cl.id_shop=cs.id_shop AND cl.id_lang='.(int) $language.' WHERE cs.id_shop='.(int) $this->context->shop->id.' ORDER BY cl.name,cs.id_category',true,false);
        if ($rows===false) { throw new RuntimeException('Catalog query failed.'); }return $rows;
    }
    public function management(array $v)
    {
        $html='<details class="jh-card"><summary>'.$this->t('Categories and verified feed data').'</summary><p class="help-block">'.$this->t('These overrides change only XML. Choose the market and save a verified category, description, EAN or brand. Native catalog data stays unchanged.').'</p>';
        foreach (['sk','cz'] as $market) {
            $p=strtoupper($market);$lang=$v[$p.'_LANG'];$c=$v[$p.'_CONTENT'];
            $html.='<div data-jh-market="'.$market.'"'.(!$v[$p.'_ENABLED']?' hidden':'').'><h4>Heureka.'.$market.'</h4>';
            if (!$v[$p.'_ENABLED']) { $html.='</div>';continue; }
            $html.='<label>'.$this->t('Shop category').'<select class="form-control" name="content_category_'.$market.'" form="jh-content-form"><option value="0">—</option>';
            foreach ($this->categories($lang) as $row) { $html.='<option value="'.(int) $row['id_category'].'">'.$this->e($row['name']).' (#'.(int) $row['id_category'].')</option>'; }
            $html.='</select></label><label>'.$this->t('Heureka category path').'<input class="form-control" name="content_path_'.$market.'" form="jh-content-form" list="jhc-tree-'.$market.'"></label><datalist id="jhc-tree-'.$market.'">';
            foreach (JooboxHeurekaContent::taxonomy($market) as $id=>$path) { $html.='<option value="'.$this->e($path).'">#'.(int) $id.'</option>'; }
            $html.='</datalist><p class="help-block">'.$this->t('Official category snapshot: 2026-11-11. Search by typing a category name; select its complete path.').'</p>';
            foreach (['category_save'=>'Save category mapping','category_remove'=>'Remove category mapping'] as $action=>$label) { $html.='<button class="btn btn-default" type="submit" form="jh-content-form" name="qualityAction" value="content:'.$market.':'.$action.'">'.$this->t($label).'</button> '; }
            $html.='<details><summary>'.$this->t('Saved category mappings').': '.count($c['category_map']).'</summary><dl>';
            foreach ($c['category_map'] as $id=>$row) { $html.='<dt>#'.(int) $id.'</dt><dd>'.$this->e($row['category']).'</dd>'; } $html.='</dl></details></div>';
        }
        $html.='<hr>'.$this->field('content_market','Market','sk','select',['sk'=>'Heureka.sk','cz'=>'Heureka.cz'],true);
        $html.='<div class="jh-grid">'.$this->field('content_product','Product ID','','text',[],true).$this->field('content_attribute','Combination ID (zero for a simple product)','0','text',[],true).'</div>';
        $html.=$this->field('content_field','Feed field','category','select',['category'=>'CATEGORYTEXT','description'=>'DESCRIPTION','ean'=>'EAN','brand'=>'MANUFACTURER'],true);
        $html.='<div class="form-group"><label for="jhc-value-short" data-content-value-label>'.$this->t('Verified value').'</label><input class="form-control" id="jhc-value-short" name="content_value" form="jh-content-form" data-content-short><textarea class="form-control" rows="3" id="jhc-value-long" name="content_value" form="jh-content-form" data-content-long hidden disabled></textarea></div>';
        foreach (['product_save'=>'Save verified value','product_remove'=>'Remove verified value','list'=>'Show verified values','export'=>'Export content mappings CSV','import_preview'=>'Preview content CSV import'] as $action=>$label) { $html.='<button class="btn btn-default" type="submit" form="jh-content-form" name="qualityAction" value="content:chosen:'.$action.'">'.$this->t($label).'</button> '; }
        $html.='<p class="help-block">'.$this->t('CSV columns: scope,id,id_product_attribute,field,value,id_lang. Scope is category or product. UTF-8, comma delimiter; preview before import. Limits match the mapping import settings.').'</p><input type="file" name="content_csv" accept=".csv,text/csv" form="jh-content-form">';
        return $html.'</details>';
    }
    private function number($v,$zero=false)
    {
        if (!is_scalar($v) || !preg_match($zero?'/^(0|[1-9][0-9]{0,9})$/D':'/^[1-9][0-9]{0,9}$/D',(string) $v) || (float) $v>4294967295) { throw new RuntimeException('Invalid mapping identity.'); } return (int) $v;
    }
    private function validated(array $row,$market,$language)
    {
        $expectedSnapshot=$row['_snapshot']??null;unset($row['_snapshot']);
        if (array_keys($row)!==['scope','id','id_product_attribute','field','value','id_lang'] || !in_array($row['scope'],['category','product'],true) || !in_array($row['field'],['category','description','ean','brand'],true) || $this->number($row['id_lang'])!==(int) $language) { throw new RuntimeException('Invalid CSV row.'); }
        $row['id']=$this->number($row['id']);$row['id_product_attribute']=$this->number($row['id_product_attribute'],true);
        if (!is_string($row['value']) || trim($row['value'])==='' || JooboxHeurekaQuality::xmlText($row['value'])!==$row['value']) { throw new RuntimeException('Invalid CSV row.'); }
        if ($row['scope']==='category') {
            if ($row['field']!=='category' || $row['id_product_attribute']!==0 || !in_array($row['id'],array_map('intval',array_column($this->categories($language),'id_category')),true)) { throw new RuntimeException('Invalid mapping identity.'); }
        } else {
            $native=(new JooboxHeurekaOverrides($this->context->shop->id))->validate(['id_shop'=>(int) $this->context->shop->id,'market'=>$market,'id_lang'=>$language,'id_product'=>$row['id'],'id_product_attribute'=>$row['id_product_attribute'],'override_name'=>'Content validation'],$market,$language);
            if ($expectedSnapshot!==null && !hash_equals($native['identity_snapshot'],$expectedSnapshot)) { throw new RuntimeException('Mapping identity no longer matches the catalog.'); }
            $row['_snapshot']=$native['identity_snapshot'];
        }
        if ($row['field']==='category' && !in_array($row['value'],JooboxHeurekaContent::taxonomy($market),true)) { throw new RuntimeException('Select an official Heureka category.'); }
        $c=JooboxHeurekaContent::defaults();$this->apply($c,$row);JooboxHeurekaContent::validate($c); return $row;
    }
    private function apply(array &$c,array $r)
    {
        if ($r['scope']==='category') { $c['category_map'][$r['id']]=['language'=>(int) $r['id_lang'],'category'=>$r['value']]; }
        else { $key=$r['id'].'-'.$r['id_product_attribute'];
            if (($c['product_map'][$key]['language']??null)!==(int) $r['id_lang'] || ($c['product_map'][$key]['snapshot']??null)!==($r['_snapshot']??null)) { $c['product_map'][$key]=[]; }
            $c['product_map'][$key]['snapshot']=$r['_snapshot']??'';
            $c['product_map'][$key]['language']=(int) $r['id_lang'];$c['product_map'][$key][$r['field']]=$r['value']; }
    }
    public function handle($market,$action)
    {
        if ($market==='chosen') { $market=Tools::getValue('content_market'); }
        $v=$this->service->config()->values();
        if (!in_array($market,['sk','cz'],true) || !$v[strtoupper($market).'_ENABLED']) { throw new RuntimeException('Invalid market.'); }
        $lang=(int) $v[strtoupper($market).'_LANG'];$shop=(int) $this->context->shop->id;$key=strtoupper($market).'_CONTENT';
        if ($action==='list') {
            $html='<div class="jh-card jh-quality-result"><h4>'.$this->t('Verified feed values').'</h4><dl>';
            foreach ($v[$key]['product_map'] as $id=>$row) { foreach ($row as $field=>$value) { if (!in_array($field,['language','snapshot'],true)) { $html.='<dt>'.$this->e($id.' / '.$field).'</dt><dd>'.$this->e($value).'</dd>'; } } } return $html.'</dl></div>';
        }
        if ($action==='export') {
            $h=fopen('php://temp','w+b');$header=['scope','id','id_product_attribute','field','value','id_lang','value_encoding'];fputcsv($h,$header,',','"','');
            foreach ($v[$key]['category_map'] as $id=>$row) { fputcsv($h,array_map(['JooboxHeurekaQuality','csvCell'],['category',$id,0,'category',$row['category'],$row['language'],'literal']),',','"',''); }
            foreach ($v[$key]['product_map'] as $id=>$row) { list($product,$attribute)=explode('-',$id);foreach ($row as $field=>$value) { if (!in_array($field,['language','snapshot'],true)) { fputcsv($h,array_map(['JooboxHeurekaQuality','csvCell'],['product',$product,$attribute,$field,$value,$row['language'],JooboxHeurekaQuality::csvCell($value)===$value?'literal':'spreadsheet_safe']),',','"',''); } } }
            rewind($h);header('Content-Type: text/csv; charset=UTF-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');header('Content-Disposition: attachment; filename="heureka-'.$market.'-content.csv"');fpassthru($h);fclose($h);exit;
        }
        if ($action==='import_preview') {
            $file=$_FILES['content_csv']??[];
            if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'')) { throw new RuntimeException('Invalid CSV upload.'); }
            $bytes=filesize($file['tmp_name']);if ($bytes===false || $bytes>$v['QUALITY_CSV_MAX_BYTES']) { throw new RuntimeException('CSV size limit exceeded.'); }
            $h=fopen($file['tmp_name'],'rb');$rows=[];$line=1;$seen=[];$valid=true;
            try {
                JooboxHeurekaOverrides::csvSyntax($h,',');rewind($h);
                $header=fgetcsv($h,0,',','"','');if ($header) { $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]); }
                $base=['scope','id','id_product_attribute','field','value','id_lang'];
                if ($header!==$base && $header!==array_merge($base,['value_encoding'])) { throw new RuntimeException('Invalid CSV header.'); }
                while (($cells=fgetcsv($h,0,',','"',''))!==false) {
                    if (count($rows)>=$v['QUALITY_CSV_MAX_ROWS']) { throw new RuntimeException('CSV row limit exceeded.'); }
                    ++$line;$error='';$row=[];
                    try {
                        if (count($cells)!==count($header)) { throw new RuntimeException('Invalid CSV row.'); }
                        foreach ($cells as $cell) { if (!preg_match('//u',$cell) || strpos($cell,"\0")!==false) { throw new RuntimeException('CSV must use UTF-8.'); } }
                        $raw=array_combine($header,$cells);$encoding=$raw['value_encoding']??'literal';unset($raw['value_encoding']);
                        if (!in_array($encoding,['literal','spreadsheet_safe'],true)) { throw new RuntimeException('Invalid CSV row.'); }
                        if ($encoding==='spreadsheet_safe') { if (substr($raw['value'],0,1)!=="'") { throw new RuntimeException('Invalid CSV row.'); }$raw['value']=substr($raw['value'],1); }
                        $row=$this->validated($raw,$market,$lang);
                        $identity=$row['scope'].'-'.$row['id'].'-'.$row['id_product_attribute'].'-'.$row['field'];if (isset($seen[$identity])) { throw new RuntimeException('Duplicate CSV mapping.'); }$seen[$identity]=true;
                    } catch (RuntimeException $e) { $error=$e->getMessage();$valid=false; }
                    $rows[]=['line'=>$line,'row'=>$row,'error'=>$error];
                }
            } finally { fclose($h); }
            $payload=base64_encode(json_encode(['shop'=>$shop,'market'=>$market,'language'=>$lang,'expires'=>time()+900,'signature'=>$this->service->config()->signature($market,$v),'rows'=>$rows],JSON_THROW_ON_ERROR));
            $sig=hash_hmac('sha256',$payload,Tools::getAdminTokenLite('AdminModules'));$html='<div class="jh-card jh-quality-result"><h4>'.$this->t('CSV import preview').'</h4><table class="table">';
            foreach ($rows as $entry) { $html.='<tr><td>'.(int) $entry['line'].'</td><td>'.$this->e($entry['row']['value']??'').'</td><td>'.$this->t($entry['error']?:'Verified').'</td></tr>'; }
            $html.='</table><input type="hidden" form="jh-content-form" name="content_preview" value="'.$this->e($payload).'"><input type="hidden" form="jh-content-form" name="content_signature" value="'.$sig.'">';
            if ($valid && $rows) { $html.='<button class="btn btn-primary" form="jh-content-form" name="qualityAction" value="content:'.$market.':import_commit">'.$this->t('Import verified values').'</button>'; } return $html.'</div>';
        }
        $lock=$this->service->storage()->lock();
        try {
            $v=$this->service->config()->refresh();if (!$v[strtoupper($market).'_ENABLED'] || (int) $v[strtoupper($market).'_LANG']!==$lang) { throw new RuntimeException('Invalid market.'); }$c=$v[$key];
            if ($action==='import_commit') {
                $payload=Tools::getValue('content_preview','');$sig=Tools::getValue('content_signature','');
                if (!is_string($payload) || strlen($payload)>4*$v['QUALITY_CSV_MAX_BYTES'] || !is_string($sig) || !hash_equals(hash_hmac('sha256',$payload,Tools::getAdminTokenLite('AdminModules')),$sig)) { throw new RuntimeException('Invalid CSV preview.'); }
                $data=json_decode((string) base64_decode($payload,true),true,32,JSON_THROW_ON_ERROR);
                if (!is_array($data) || ($data['shop']??null)!==$shop || ($data['market']??null)!==$market || ($data['language']??null)!==$lang || ($data['expires']??0)<time() || ($data['signature']??null)!==$this->service->config()->signature($market,$v) || !is_array($data['rows']??null) || count($data['rows'])>$v['QUALITY_CSV_MAX_ROWS']) { throw new RuntimeException('Invalid CSV preview.'); }
                foreach ($data['rows'] as $entry) { if ($entry['error']!=='') { throw new RuntimeException('Invalid CSV preview.'); } $this->apply($c,$this->validated($entry['row'],$market,$lang)); }
            } elseif (in_array($action,['category_save','category_remove'],true)) {
                $id=$this->number(Tools::getValue('content_category_'.$market));
                if ($action==='category_remove') { unset($c['category_map'][$id]); }
                else { $this->apply($c,$this->validated(['scope'=>'category','id'=>$id,'id_product_attribute'=>0,'field'=>'category','value'=>Tools::getValue('content_path_'.$market,''),'id_lang'=>$lang],$market,$lang)); }
            } elseif (in_array($action,['product_save','product_remove'],true)) {
                $r=['scope'=>'product','id'=>$this->number(Tools::getValue('content_product')),'id_product_attribute'=>$this->number(Tools::getValue('content_attribute'),true),'field'=>Tools::getValue('content_field'),'value'=>Tools::getValue('content_value',''),'id_lang'=>$lang];
                if (!in_array($r['field'],['category','description','ean','brand'],true)) { throw new RuntimeException('Invalid request.'); }
                if ($action==='product_remove') { unset($c['product_map'][$r['id'].'-'.$r['id_product_attribute']][$r['field']]); }
                else { $this->apply($c,$this->validated($r,$market,$lang)); }
            } else { throw new RuntimeException('Invalid request.'); }
            $v[$key]=JooboxHeurekaContent::validate($c);$this->service->config()->persist($v);
            return '<p>'.$this->t('Feed values saved. Regenerate the feed.').'</p>';
        } finally { JooboxHeurekaStorage::unlock($lock); }
    }
}
