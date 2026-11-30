<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaQuality.php';
require_once __DIR__.'/JooboxHeurekaOverrides.php';
require_once __DIR__.'/JooboxHeurekaContent.php';
require_once __DIR__.'/JooboxHeurekaShipping.php';
require_once __DIR__.'/JooboxHeurekaParameters.php';
require_once __DIR__.'/JooboxHeurekaProductName.php';
/** Read the current domain's shop only; never accept shop IDs from request data. */
class JooboxHeurekaCatalog
{
    private $context;
    public function __construct(Context $context) { $this->context = $context; }
    private function categoryPath($id, $lang, $shop)
    {
        $names = [];
        $seen = [];
        while ($id > 0 && !isset($seen[$id])) {
            $seen[$id] = true;
            $category = new Category($id, $lang, $shop);
            if (!Validate::isLoadedObject($category) || $category->is_root_category || (int) $category->id_parent === 0) { break; }
            array_unshift($names, $category->name);
            $id = (int) $category->id_parent;
        }
        return implode(' | ', $names);
    }
    private function excluded($report,$product,$attribute,$reason,$ean='')
    {
        if (!$report) { return; }
        $id=(int) ($product->id??0);
        $report->exclude(['id_product'=>$id,'id_product_attribute'=>(int) $attribute,'item_id'=>(string) $id.($attribute?'-'.$attribute:''),
            'productname'=>(string) ($product->name??''),'reference'=>(string) ($product->reference??''),'ean'=>(string) $ean],$reason);
    }
    public function items($days)
    {
        return iterator_to_array($this->stream(['ONLY_STOCK' => 1, 'BACKORDER' => 0, 'IN_STOCK_DAYS' => $days === false ? '' : (string) $days, 'OUT_STOCK_DAYS' => '7'], [
            'language' => (int) $this->context->language->id,
            'currency' => (int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, (int) $this->context->shop->id),
        ]), false);
    }
    /** Bounded keyset pages; only one product's combinations are held at a time. */
    protected function productIds($shop,$all=false)
    {
        $after = 0;
        do {
            $rows = Db::getInstance()->executeS('SELECT ps.id_product FROM `' . _DB_PREFIX_ . 'product_shop` ps WHERE ps.id_shop = ' . (int) $shop . ' '.($all?'':'AND ps.active = 1 AND ps.available_for_order = 1 AND ps.visibility IN (\'both\', \'catalog\')').' AND ps.id_product > '.(int) $after.' ORDER BY ps.id_product LIMIT 200');
            if ($rows === false) { throw new RuntimeException('Catalog query failed.'); }
            foreach ($rows as $row) {
                $id = (int) $row['id_product'];
                if ($id <= $after) { throw new RuntimeException('Catalog query failed.'); }
                $after = $id;
                yield $id;
            }
        } while (count($rows) === 200);
    }
    public function stream(array $settings, array $market, ?JooboxHeurekaQualityReport $report = null, $onlyProduct = null)
    {
        $shop = (int) $this->context->shop->id;
        $lang = (int) $market['language'];
        $marketName=$market['market'] ?? 'sk';
        $quality=JooboxHeurekaQuality::options($settings,$marketName);
        $content=JooboxHeurekaContent::options($settings,$marketName);
        $shipping=new JooboxHeurekaShipping($this->context,$settings,array_replace($market,['market'=>$marketName]));
        $contentProducts=[];foreach (array_keys($content['product_map']) as $key) { $contentProducts[(int) explode('-', (string) $key)[0]]=true; }
        $previous = [];
        foreach (['customer','cart','currency','country','language'] as $key) { $previous[$key] = $this->context->$key ?? null; }
        try {
            // Public feeds must not inherit customer-specific prices/currency.
            $this->context->customer = new Customer();
            $this->context->customer->id_default_group = (int) Configuration::get('PS_UNIDENTIFIED_GROUP', null, null, $shop);
            $this->context->cart = new Cart();
            $this->context->cart->id_shop = $shop;
            $this->context->cart->id_lang = $lang;
            $this->context->cart->id_currency = (int) $market['currency'];
            $this->context->currency = new Currency((int) $market['currency']);
            $this->context->language = new Language($lang);
            $this->context->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT', null, null, $shop), $lang);
            if (!in_array($this->context->currency->iso_code, ['EUR', 'CZK'], true)) { throw new RuntimeException('Heureka requires EUR or CZK shop currency.'); }
            $ids=$onlyProduct===null?$this->productIds($shop,$report!==null):[(int) $onlyProduct];
            foreach (JooboxHeurekaParameters::products($ids,$shop,$lang) as [$id,$features]) {
                $product = new Product($id, false, $lang, $shop);
                $reason=!Validate::isLoadedObject($product)?'missing_product':((isset($product->active) && !$product->active)?'inactive_product':((isset($product->available_for_order) && !$product->available_for_order)?'not_orderable':((isset($product->visibility) && !in_array($product->visibility,['both','catalog'],true))?'not_catalog_visible':(!$product->show_price?'hidden_price':($product->is_virtual?'virtual_product':($product->condition!=='new'?'used_product':''))))));
                if ($reason!=='') { $this->excluded($report,$product,0,$reason); continue; }
                $assigned=[];
                if ($content['category_mode']==='mapped' && $content['category_map']) {
                    $categories=Db::getInstance()->executeS('SELECT cp.id_category FROM `'._DB_PREFIX_.'category_product` cp INNER JOIN `'._DB_PREFIX_.'category_shop` cs ON cs.id_category=cp.id_category AND cs.id_shop='.$shop.' WHERE cp.id_product='.(int) $product->id,true,false);
                    if ($categories===false) { throw new RuntimeException('Catalog query failed.'); } $assigned=array_column($categories,'id_category');
                }
                $variants = $product->getAttributeCombinations($lang);
                $combinations = [];
                foreach ($variants as $variant) {
                    $id = (int) $variant['id_product_attribute'];
                    if (!isset($combinations[$id])) { $combinations[$id] = ['ean' => $variant['ean13'], 'weight'=>(float) ($variant['weight']??0), 'reference'=>$variant['reference'] ?? '', 'attributes'=>[], 'params' => [], 'names' => [], 'minimum' => (int) ($variant['minimal_quantity'] ?? $product->minimal_quantity)]; }
                    $combinations[$id]['params'][] = ['group' => $variant['group_name'], 'value' => $variant['attribute_name']];
                    $combinations[$id]['names'][] = $variant['attribute_name'];
                    $combinations[$id]['attributes'][] = ['id_group'=>(int) ($variant['id_attribute_group'] ?? 0), 'id_attribute'=>(int) ($variant['id_attribute'] ?? 0), 'position'=>(int) ($variant['group_position'] ?? $variant['id_attribute_group'] ?? 0), 'group'=>$variant['group_name'], 'value'=>$variant['attribute_name']];
                }
                if (!$combinations) { $combinations[0] = ['ean' => $product->ean13, 'reference'=>'', 'attributes'=>[], 'params' => [], 'names' => [], 'minimum' => (int) $product->minimal_quantity]; }
                if ($quality['policy']!=='legacy' || $quality['duplicates'] || isset($contentProducts[$product->id])) {
                    // Actual relationships, not product features or a grouped row that drops values.
                    $rows=Db::getInstance()->executeS('SELECT pa.id_product_attribute,ag.id_attribute_group AS id_group,a.id_attribute,ag.position,agl.name AS `group`,al.name AS value FROM `'._DB_PREFIX_.'product_attribute` pa INNER JOIN `'._DB_PREFIX_.'product_attribute_shop` pas ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_shop='.$shop.' INNER JOIN `'._DB_PREFIX_.'product_attribute_combination` pac ON pac.id_product_attribute=pa.id_product_attribute INNER JOIN `'._DB_PREFIX_.'attribute` a ON a.id_attribute=pac.id_attribute INNER JOIN `'._DB_PREFIX_.'attribute_group` ag ON ag.id_attribute_group=a.id_attribute_group INNER JOIN `'._DB_PREFIX_.'attribute_group_lang` agl ON agl.id_attribute_group=ag.id_attribute_group AND agl.id_lang='.$lang.' INNER JOIN `'._DB_PREFIX_.'attribute_lang` al ON al.id_attribute=a.id_attribute AND al.id_lang='.$lang.' WHERE pa.id_product='.(int) $product->id.' ORDER BY pa.id_product_attribute,ag.position,ag.id_attribute_group,a.position,a.id_attribute',true,false);
                    if ($rows===false) { throw new RuntimeException('Catalog query failed.'); }
                    foreach ($combinations as &$combination) { $combination['attributes']=[]; } unset($combination);
                    foreach ($rows as $row) {
                        $combination=(int) $row['id_product_attribute'];
                        if (isset($combinations[$combination])) { $combinations[$combination]['attributes'][]=$row; }
                    }
                }
                $overrides=$quality['policy']==='approved' ? (new JooboxHeurekaOverrides($shop))->product($marketName,$lang,(int) $product->id) : [];
                $images = $product->getCombinationImages($lang);
                $cover = Product::getCover((int) $product->id);
                foreach ($combinations as $attribute => $variant) {
                    $minimum = max(1, (int) $variant['minimum']);
                    $quantity = StockAvailable::getQuantityAvailableByProduct((int) $product->id, $attribute, $shop);
                    $orderable = Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock((int) $product->id, $shop));
                    $delivery = JooboxHeurekaAvailability::delivery($quantity, $minimum, (bool) Configuration::get('PS_STOCK_MANAGEMENT', null, null, $shop), $orderable, $settings);
                    if ($delivery === null) { $this->excluded($report,$product,$attribute,'stock_or_backorder_policy',$variant['ean']); continue; }
                    $specificPrice = null;
                    $price = Product::getPriceStatic((int) $product->id, true, $attribute ?: null, 6, null, false, true, 1, false, null, null, null, $specificPrice, true, true, $this->context, false);
                    if (!is_finite((float) $price) || $price <= 0) { $this->excluded($report,$product,$attribute,'invalid_price',$variant['ean']); continue; }
                    $image = $images[$attribute][0]['id_image'] ?? ($cover['id_image'] ?? 0);
                    if (!$image) { $this->excluded($report,$product,$attribute,'missing_image',$variant['ean']); continue; }
                    $sourceSnapshot=isset($contentProducts[$product->id]) ? JooboxHeurekaOverrides::snapshot(JooboxHeurekaOverrides::identity($shop,$marketName,$lang,$product->id,$attribute,(string) ($product->reference??''),(string) $variant['reference'],(string) $variant['ean'],$product->name,$variant['attributes'])) : null;
                    $custom=JooboxHeurekaContent::override($content,$product->id,$attribute,$lang,$sourceSnapshot);
                    $nativeBrand=trim((string) Manufacturer::getNameById((int) $product->id_manufacturer));
                    $brand=$custom['brand']??($nativeBrand!==''?$nativeBrand:$content['fallback_brand']);
                    $name = ($brand && stripos($product->name, $brand) === false ? $brand . ' ' : '') . $product->name;
                    $title = trim($name . ($variant['names'] ? ' - ' . implode(', ', $variant['names']) : ''));
                    $legacyDescriptionTitle=$title;
                    $legacyTitle=Tools::substr($title,0,200); $approved=null; $issues=[];
                    $storedContent=$content['product_map'][$product->id.'-'.$attribute]??[];
                    if (count($storedContent)>2 && !$custom) { $issues[]='stale_content_override'; }
                    $identity=['id_product'=>(int) $product->id,'id_product_attribute'=>(int) $attribute,'reference'=>(string) ($product->reference ?? ''),'combination_reference'=>(string) $variant['reference'],'ean'=>(string) $variant['ean'],'source_name'=>$name];
                    if (isset($overrides[$attribute])) {
                        $o=$overrides[$attribute];
                        $snapshot=JooboxHeurekaOverrides::snapshot(JooboxHeurekaOverrides::identity($shop,$marketName,$lang,$product->id,$attribute,$identity['reference'],$identity['combination_reference'],$identity['ean'],$product->name,$variant['attributes']));
                        if (!hash_equals($o['identity_snapshot'],$snapshot)) { $issues[]='stale_override'; }
                        elseif ($o['approval_status']==='approved' && JooboxHeurekaQuality::validOverride($o['override_name'])) { $approved=$o['override_name']; }
                        else { $issues[]='unapproved_override'; }
                    }
                    $title=JooboxHeurekaQuality::title($product->name,$brand,$variant['attributes'],$quality,$legacyTitle,$approved);
                    $rawEan=$custom['ean']??$variant['ean'];
                    $ean=JooboxHeurekaQuality::ean($rawEan,$quality['ean_checksum'] || !$content['include_without_ean']);
                    if ((string) $rawEan!=='' && $ean==='') { $issues[]='invalid_ean'; }
                    elseif ($ean==='') { $issues[]='missing_ean'; }
                    if ($ean==='' && !$content['include_without_ean']) { $this->excluded($report,$product,$attribute,'missing_valid_ean',$rawEan);continue; }
                    if ($nativeBrand==='' && !isset($custom['brand'])) { $issues[]=$brand!==''?'fallback_manufacturer':'missing_manufacturer'; }
                    if ($brand==='' && $content['exclude_missing_brand']) { $this->excluded($report,$product,$attribute,'missing_manufacturer',$rawEan);continue; }
                    $description=isset($custom['description'])?JooboxHeurekaContent::text($custom['description']):JooboxHeurekaContent::description($product->description_short,$product->description,$legacyDescriptionTitle,$content);
                    if (JooboxHeurekaContent::badDescription($description,$legacyDescriptionTitle,$content['description_min'])) {
                        $issues[]='insufficient_description';
                        if ($content['exclude_bad_description']) { $this->excluded($report,$product,$attribute,'insufficient_description',$rawEan);continue; }
                    }
                    list($category,$categoryIssues)=JooboxHeurekaContent::category($content,$product->id_category_default,$assigned,$lang,$this->categoryPath((int) $product->id_category_default,$lang,$shop),$custom['category']??null);
                    $issues=array_merge($issues,$categoryIssues);
                    if ($category==='' && $content['exclude_missing_category']) { $this->excluded($report,$product,$attribute,'missing_category',$rawEan);continue; }
                    if (mb_strlen($title,'UTF-8')<7) { $issues[]='short_product_name'; }
                    if (trim($title) === '') { $this->excluded($report,$product,$attribute,'empty_product_name',$rawEan);continue; }
                    $productName=JooboxHeurekaProductName::audit($quality['product_match']?Tools::substr($title,0,200):$legacyTitle,$title);
                    if ($productName['normalized']==='') { $this->excluded($report,$product,$attribute,'empty_product_name',$rawEan);continue; }
                    if ($productName['changed']) { $issues[]='product_normalized'; }
                    foreach ($productName['review'] as $reason) { $issues[]='product_'.$reason; }
                    if ($productName['changed'] && strpos($productName['normalized'],$title)===false) { $issues[]='product_productname_containment_review'; }
                    $item = [
                        'id' => (string) $product->id . ($attribute ? '-' . $attribute : ''),
                        'title' => Tools::substr($title, 0, 200),
                        'product_title' => $productName['normalized'],
                        'description' => $description !== '' ? $description : $legacyDescriptionTitle,
                        'url' => $this->context->link->getProductLink($product, null, null, null, $lang, $shop, $attribute ?: null),
                        'image' => $this->context->link->getImageLink($product->link_rewrite, $product->id . '-' . $image, ImageType::getFormattedName('large')),
                        'additional_images' => [], 'price' => $price,
                        'brand' => $brand,
                        // Own full category paths are permitted by Heureka; verify catalog matching.
                        'category_external_path' => $category, 'ean' => $ean,
                        // Heureka limits ITEMGROUP_ID to suitable size-only fashion variants.
                        'item_group_id' => '',
                        'delivery_days' => $delivery === '' ? null : (int) $delivery,
                        'shipping' => $shipping->quote($product,$attribute,$minimum,$variant['weight']??0,$issues), 'params' => JooboxHeurekaParameters::merge($variant['params'],$features), 'accessories' => [],
                    ];
                    if ($report) {
                        $policy=$quality['policy']==='approved' ? ($approved===null?$quality['fallback']:'approved') : $quality['policy'];
                        $attributes=JooboxHeurekaQuality::attributes($variant['attributes']);
                        foreach ($attributes as &$a) { $a['selected']=$policy==='legacy' || $policy==='all' || ($policy==='selected' && in_array((int) $a['id_group'],$quality['groups'],true)); } unset($a);
                        $report->observe($item,$identity,$attributes,$issues);
                    }
                    yield $item;
                }
            }
        } finally { foreach ($previous as $key => $value) { $this->context->$key = $value; } }
    }
}
