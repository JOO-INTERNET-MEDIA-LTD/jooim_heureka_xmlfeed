<?php
if (!defined('_PS_VERSION_')) { exit; }

/** Explicit Heureka mapping; all monetary shipping rules are evaluated by the native Cart. */
class JooboxHeurekaShipping
{
    private $context;private $market;private $options;private $country;private $carriers=[];
    public static function defaults() { return ['enabled'=>0,'carriers'=>[]]; }
    public static function codes($market)
    {
        static $data=[];
        if (!in_array($market,['sk','cz'],true)) { throw new RuntimeException('Invalid market.'); }
        if (!isset($data[$market])) { $data[$market]=json_decode(file_get_contents(__DIR__.'/../views/data/heureka-carriers-'.$market.'.json'),true,16,JSON_THROW_ON_ERROR)['codes']; }
        return $data[$market];
    }
    public static function validate($input,$market)
    {
        if (!is_array($input) || array_diff(array_keys($input),['enabled','carriers'])) { throw new RuntimeException('Invalid shipping settings.'); }
        $v=array_replace(self::defaults(),$input);
        if (!in_array($v['enabled'],[0,1,'0','1'],true) || !is_array($v['carriers'])) { throw new RuntimeException('Invalid shipping settings.'); }
        $v['enabled']=(int) $v['enabled'];$rows=[];
        foreach ($v['carriers'] as $reference=>$r) {
            if (!ctype_digit((string) $reference) || (int) $reference<1 || (float) $reference>4294967295 || !is_array($r) || array_diff(array_keys($r),['code','cod'])) { throw new RuntimeException('Invalid shipping settings.'); }
            $code=$r['code']??'';$cod=$r['cod']??'';
            if (!is_string($code) || !is_string($cod)) { throw new RuntimeException('Invalid shipping settings.'); }
            if ($code==='') { continue; }
            $cod=str_replace(',','.',trim($cod));
            if (!in_array($code,self::codes($market),true) || ($cod!=='' && (!preg_match('/^(0|[1-9][0-9]{0,5})(\.[0-9]{1,2})?$/D',$cod)))) { throw new RuntimeException('Invalid shipping settings.'); }
            $rows[(int) $reference]=['code'=>$code,'cod'=>$cod];
        }
        ksort($rows,SORT_NUMERIC);$v['carriers']=$rows;
        if (count($rows)>100) { throw new RuntimeException('Invalid shipping settings.'); }
        if ($v['enabled'] && !$rows) { throw new RuntimeException('Select at least one mapped carrier.'); }
        return $v;
    }
    public static function carriers($shop,$language,$zone=null,$group=null)
    {
        $sql='SELECT DISTINCT c.* FROM `'._DB_PREFIX_.'carrier` c INNER JOIN `'._DB_PREFIX_.'carrier_shop` cs ON cs.id_carrier=c.id_carrier AND cs.id_shop='.(int) $shop;
        if ($zone!==null) { $sql.=' INNER JOIN `'._DB_PREFIX_.'carrier_zone` cz ON cz.id_carrier=c.id_carrier AND cz.id_zone='.(int) $zone.' INNER JOIN `'._DB_PREFIX_.'zone` z ON z.id_zone=cz.id_zone AND z.active=1'; }
        if ($group!==null) { $sql.=' INNER JOIN `'._DB_PREFIX_.'carrier_group` cg ON cg.id_carrier=c.id_carrier AND cg.id_group='.(int) $group; }
        $rows=Db::getInstance()->executeS($sql.' WHERE c.active=1 AND c.deleted=0 ORDER BY c.id_carrier',true,false);
        if ($rows===false) { throw new RuntimeException('Catalog query failed.'); }return $rows;
    }
    public static function country($market,$language,$shop)
    {
        $id=(int) Country::getByIso(strtoupper($market));$country=new Country($id,(int) $language);
        if (!$id || !Validate::isLoadedObject($country) || !$country->active || !$country->id_zone) { throw new RuntimeException('Activate the shipping destination country.'); }
        $associated=Db::getInstance()->executeS('SELECT id_country FROM `'._DB_PREFIX_.'country_shop` WHERE id_shop='.(int) $shop.' AND id_country='.$id,true,false);
        if ($associated===false) { throw new RuntimeException('Catalog query failed.'); }
        if (!$associated) { throw new RuntimeException('Activate the shipping destination country.'); }
        return $country;
    }
    public function __construct($context,array $settings,array $market)
    {
        $this->context=$context;$this->market=$market;$this->options=self::validate($settings[strtoupper($market['market']).'_SHIPPING']??self::defaults(),$market['market']);
        if (!$this->options['enabled']) { return; }
        require_once __DIR__.'/JooboxHeurekaQuoteCart.php';
        $this->country=self::country($market['market'],$market['language'],$context->shop->id);
        $group=(int) Configuration::get('PS_UNIDENTIFIED_GROUP',null,null,(int) $context->shop->id);
        foreach (self::carriers($context->shop->id,$market['language'],$this->country->id_zone,$group) as $row) {
            if (isset($this->options['carriers'][$row['id_reference']])) { $this->carriers[$row['id_reference']]=$row; }
        }
    }
    public function quote($product,$attribute,$minimum,$weightImpact,array &$issues)
    {
        if (!$this->options['enabled']) { return []; }
        $shop=(int) $this->context->shop->id;$productId=(int) $product->id;
        $restrictions=Db::getInstance()->executeS('SELECT id_carrier_reference FROM `'._DB_PREFIX_.'product_carrier` WHERE id_shop='.$shop.' AND id_product='.$productId,true,false);
        if ($restrictions===false) { throw new RuntimeException('Catalog query failed.'); }
        $allowed=array_map('intval',array_column($restrictions,'id_carrier_reference'));$out=[];
        $oldCart=$this->context->cart;$oldCountry=$this->context->country;
        try {
            $this->context->country=$this->country;
            $cart=new JooboxHeurekaQuoteCart();$cart->id_shop=$shop;$cart->id_shop_group=(int) ($this->context->shop->id_shop_group??0);$cart->id_lang=(int) $this->market['language'];$cart->id_currency=(int) $this->market['currency'];$cart->id_customer=0;$cart->id_guest=0;$cart->id_address_delivery=0;$cart->id_address_invoice=0;
            $this->context->cart=$cart;$specific=null;
            $taxed=Product::getPriceStatic($productId,true,$attribute?:null,6,null,false,true,$minimum,false,null,null,null,$specific,true,true,$this->context,false);
            $untaxed=Product::getPriceStatic($productId,false,$attribute?:null,6,null,false,true,$minimum,false,null,null,null,$specific,true,true,$this->context,false);
            $weight=max(0,(float) $product->weight+(float) $weightImpact);
            $row=['id_product'=>$productId,'id_product_attribute'=>(int) $attribute,'id_address_delivery'=>0,'is_virtual'=>0,'cart_quantity'=>(int) $minimum,'quantity'=>(int) $minimum,'weight'=>$weight,'weight_attribute'=>$weight,'additional_shipping_cost'=>(float) $product->additional_shipping_cost,'price'=>(float) $untaxed,'price_wt'=>(float) $taxed,'total'=>(float) $untaxed*$minimum,'total_wt'=>(float) $taxed*$minimum];
            if (!is_finite($row['total']) || !is_finite($row['total_wt']) || $row['total']<0 || $row['total_wt']<=0) { throw new RuntimeException('Shipping quote unavailable.'); }
            $cart->setQuoteProducts([$row]);
            foreach ($this->options['carriers'] as $reference=>$mapping) {
                if (!isset($this->carriers[$reference]) || ($allowed && !in_array((int) $reference,$allowed,true))) { continue; }
                $native=$this->carriers[$reference];$carrier=new Carrier((int) $native['id_carrier'],(int) $this->market['language']);
                if (!Validate::isLoadedObject($carrier) || !$this->fits($carrier,$product,$cart->getTotalWeight()) || !$cart->isCarrierInRange($carrier->id,$this->country->id_zone)) { continue; }
                try {
                    // Core's cache key lacks currency/quantity. Isolate every market/offer quote.
                    Cache::clean('getPackageShippingCost_'.(int) $cart->id.'_0_'.(int) $carrier->id.'_*');
                    $cart->id_carrier=(int) $carrier->id;
                    $module=null;$restoreModuleCarrier=false;
                    if ($carrier->shipping_external) {
                        $module=Module::getInstanceByName($carrier->external_module_name);
                        $restoreModuleCarrier=is_object($module) && property_exists($module,'id_carrier');
                        $moduleCarrier=$restoreModuleCarrier?$module->id_carrier:null;
                    }
                    try { $net=$cart->getPackageShippingCost($carrier->id,false,$this->country,[$row],$this->country->id_zone); }
                    finally { if ($restoreModuleCarrier) { $module->id_carrier=$moduleCarrier; } }
                    if ($net===false || !is_numeric($net) || !is_finite((float) $net) || (float) $net<0) { throw new RuntimeException('Shipping quote unavailable.'); }
                    $address=new Address();$address->id_country=(int) $this->country->id;$address->id_state=0;$address->postcode='';
                    $rate=Tax::excludeTaxeOption()?0:(Configuration::get('PS_ATCP_SHIPWRAP',null,null,$shop)?$cart->getAverageProductsTaxRate()*100:$carrier->getTaxesRate($address));
                    $price=round((float) $net*(1+(float) $rate/100),2);
                    if (!is_finite($price) || $price<0) { throw new RuntimeException('Shipping quote unavailable.'); }
                    $code=$mapping['code'];
                    if (!isset($out[$code])) { $out[$code]=['id'=>$code,'price'=>$price,'price_cod'=>null]; }
                    else { $out[$code]['price']=min($out[$code]['price'],$price); }
                    if ($mapping['cod']!=='') { $cod=round($price+(float) $mapping['cod'],2);$out[$code]['price_cod']=$out[$code]['price_cod']===null?$cod:min($out[$code]['price_cod'],$cod); }
                } catch (Throwable $e) { $issues[]='shipping_quote_unavailable'; }
            }
        } catch (Throwable $e) { $issues[]='shipping_quote_unavailable'; }
        finally { $this->context->cart=$oldCart;$this->context->country=$oldCountry; }
        if (!$out) { $issues[]='missing_delivery'; }return array_values($out);
    }
    private function fits($carrier,$product,$weight)
    {
        foreach (['width','height','depth'] as $dimension) { $limit=(float) $carrier->{'max_'.$dimension};if ($limit>0 && (float) $product->$dimension>$limit) { return false; } }
        return (float) $carrier->max_weight<=0 || $weight<=(float) $carrier->max_weight;
    }
}
