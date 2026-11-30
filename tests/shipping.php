<?php
// Synthetic native API doubles verify quote delegation and isolation, not a replacement for core staging.
set_error_handler(static function ($n,$s,$f,$l) { if (error_reporting() & $n) { throw new ErrorException($s,0,$n,$f,$l); } return true; });
define('_PS_VERSION_','9.0.0');define('_DB_PREFIX_','ps_');
class CartRule { const FILTER_ACTION_ALL=3; }
class Cart {
 const BOTH=3,ONLY_PRODUCTS=1,BOTH_WITHOUT_SHIPPING=4,ONLY_DISCOUNTS=2;
 public $id=null,$id_shop,$id_shop_group,$id_guest,$id_lang,$id_currency,$id_customer,$id_address_delivery,$id_address_invoice,$id_carrier;
 public static $calls=[],$quotes=[11=>2.5,12=>2,13=>false],$fail=false;
 public function isCarrierInRange($carrier,$zone) { return $carrier!==14; }
 public function getPackageShippingCost($carrier=null,$tax=true,?Country $country=null,$products=null,$zone=null,bool $keep=false) {
  if (self::$fail) { throw new RuntimeException('Synthetic provider error'); }
  self::$calls[]=[$carrier,$tax,$country->id,$products,$zone,$this->getTotalWeight(),$this->getOrderTotal(),$this->id_currency,Context::$instance->cart===$this];
  return self::$quotes[$carrier]??1;
 }
}
class Context { public static $instance; public $shop,$cart,$country; }
class Country { public $id,$id_zone=4,$active=true; public static $inactive=false;public function __construct($id,$language) { $this->id=$id;$this->active=!self::$inactive; }public static function getByIso($iso) { return $iso==='SK'?1:2; } }
class Address { public $id_country,$id_state,$postcode; }
class Configuration { public static $atcp=false;public static function get($key,...$args) { return $key==='PS_UNIDENTIFIED_GROUP'?1:($key==='PS_ATCP_SHIPWRAP'?self::$atcp:0); } }
class Validate { public static function isLoadedObject($o) { return (bool) $o->id; } }
class Cache { public static $cleaned=[];public static function clean($key) { self::$cleaned[]=$key; } }
class Tax { public static $excluded=false;public static function excludeTaxeOption() { return self::$excluded; } }
class Carrier {
 public $id,$max_width=0,$max_height=0,$max_depth=0,$max_weight=0,$shipping_external=false;
 public static $heavy=false;
 public function __construct($id,$lang) { $this->id=$id;if (self::$heavy) { $this->max_weight=1; } }
 public function getTaxesRate($a) { return $a->id_country===1?20:10; }
}
class Db {
 public static $rows=[],$restrictions=[],$queries=[],$countryAssociated=true;
 public static function getInstance() { return new self(); }
 public function executeS($q,...$args) { self::$queries[]=$q;if(strpos($q,'country_shop')!==false && !self::$countryAssociated){return [];}return strpos($q,'product_carrier')!==false?self::$restrictions:self::$rows; }
}
class Product {
 public $id=501,$weight=2,$additional_shipping_cost=1,$width=10,$height=20,$depth=30;
 public static function getPriceStatic(...$args) { return $args[1]?24:20; }
}
require __DIR__.'/../classes/JooboxHeurekaShipping.php';
$n=0;function verify($ok,$label) { global $n;++$n;if (!$ok) { throw new RuntimeException($label); } }
function rejects($fn) { try { $fn(); } catch (RuntimeException $e) { return true; }return false; }
$c=JooboxHeurekaShipping::defaults();verify($c===['enabled'=>0,'carriers'=>[]],'Shipping defaults off with no guessed mappings');
foreach (['sk','cz'] as $m) { verify(count(JooboxHeurekaShipping::codes($m))>20,'Official market codes'); }
verify(!in_array('SLOVENSKA_POSTA',JooboxHeurekaShipping::codes('cz'),true),'No SK carrier leaked to CZ');
foreach ([['enabled'=>1],['enabled'=>'yes'],['carriers'=>[1=>['code'=>'MADE_UP']]],['carriers'=>[1=>['code'=>'DPD','cod'=>'-1']]],['carriers'=>[1=>['code'=>'DPD','cod'=>'2.999']]],['carriers'=>[1=>['code'=>'DPD','cod'=>[]]]],['carriers'=>[0=>['code'=>'DPD']]]] as $bad) { verify(rejects(static function () use ($bad) { JooboxHeurekaShipping::validate($bad,'sk'); }),'Invalid mapping rejected'); }
verify(JooboxHeurekaShipping::validate(['carriers'=>[1=>['code'=>'','cod'=>'1']]],'sk')['carriers']===[],'Unmapping also removes an old COD surcharge');
$v=JooboxHeurekaShipping::validate(['enabled'=>'1','carriers'=>[101=>['code'=>'DPD','cod'=>'0,50'],102=>['code'=>'','cod'=>'']]],'sk');verify($v['carriers'][101]['cod']==='0.50' && count($v['carriers'])===1,'Decimal comma and unmapped row');
$context=new Context();$context->shop=(object) ['id'=>7];$context->cart=(object) ['marker'=>'original'];$context->country=(object) ['id'=>99];Context::$instance=$context;$previousCart=$context->cart;$previousCountry=$context->country;
foreach ([11,12,13,14] as $id) { Db::$rows[]=['id_carrier'=>$id,'id_reference'=>$id+90,'name'=>'Carrier']; }
$settings=['SK_SHIPPING'=>['enabled'=>1,'carriers'=>[101=>['code'=>'DPD','cod'=>''],102=>['code'=>'DPD','cod'=>'1'],103=>['code'=>'GLS','cod'=>''],104=>['code'=>'SPS','cod'=>'']]]];
$market=['market'=>'sk','language'=>1,'currency'=>1];$issues=[];$shipping=new JooboxHeurekaShipping($context,$settings,$market);$out=$shipping->quote(new Product(),8,2,0.5,$issues);
verify(count($out)===1 && $out[0]['id']==='DPD','Duplicate Heureka service emitted once and false/out-of-range quotes omitted');
verify($out[0]['price']===2.4 && $out[0]['price_cod']===3.4,'Cheapest prepaid and COD total include destination tax');
verify(Cart::$calls[0][1]===false && Cart::$calls[0][3][0]['additional_shipping_cost']===1.0,'Native net quote receives product shipping surcharge');
verify(Cart::$calls[0][5]===5.0 && Cart::$calls[0][6]===48.0,'Variant weight and minimum quantity reach native thresholds');
verify(Cart::$calls[0][8] && $context->cart===$previousCart && $context->country===$previousCountry,'Temporary cart context and restoration');
verify(in_array('shipping_quote_unavailable',$issues,true),'Failed provider quote is diagnosed');
verify(strpos(implode(' ',Db::$queries),'cs.id_shop=7')!==false && strpos(implode(' ',Db::$queries),'cg.id_group=1')!==false && strpos(implode(' ',Db::$queries),'cz.id_zone=4')!==false,'Carriers filtered by explicit shop/group/zone');
verify(count(Cache::$cleaned)===3,'Native quote cache cleared for every eligible carrier');
Db::$restrictions=[['id_carrier_reference'=>101]];$issues=[];$out=$shipping->quote(new Product(),8,1,0,$issues);verify(count($out)===1 && $out[0]['price_cod']===null,'Native product restriction and unavailable COD');Db::$restrictions=[];
Cart::$quotes[11]=0;Cart::$quotes[12]=0;$issues=[];$out=$shipping->quote(new Product(),8,1,0,$issues);verify($out[0]['price']===0.0,'Native free shipping zero retained');
Carrier::$heavy=true;$issues=[];$out=$shipping->quote(new Product(),8,1,0,$issues);verify($out===[] && in_array('missing_delivery',$issues,true),'Carrier weight limits do not become free shipping');Carrier::$heavy=false;
Cart::$fail=true;$issues=[];verify($shipping->quote(new Product(),8,1,0,$issues)===[] && $context->cart===$previousCart && $context->country===$previousCountry,'Context restored after provider exceptions');Cart::$fail=false;
Db::$countryAssociated=false;verify(rejects(static function () use ($context,$settings,$market) { new JooboxHeurekaShipping($context,$settings,$market); }),'Destination must belong to the selected shop');Db::$countryAssociated=true;
Country::$inactive=true;verify(rejects(static function () use ($context,$settings,$market) { new JooboxHeurekaShipping($context,$settings,$market); }),'Inactive destination fails closed');Country::$inactive=false;
$settings['CZ_SHIPPING']=$settings['SK_SHIPPING'];unset($settings['CZ_SHIPPING']['carriers'][104]);$cz=new JooboxHeurekaShipping($context,$settings,['market'=>'cz','language'=>1,'currency'=>2]);Cart::$quotes[11]=2.5;Cart::$quotes[12]=2;$issues=[];$out=$cz->quote(new Product(),8,1,0,$issues);verify($out[0]['price']===2.2 && end(Cart::$calls)[7]===2,'CZ destination tax and market currency isolated');
Configuration::$atcp=true;$issues=[];$out=$shipping->quote(new Product(),8,1,0,$issues);verify($out[0]['price']===2.4,'Native proportional shipping tax mode');Configuration::$atcp=false;
Tax::$excluded=true;$issues=[];$out=$shipping->quote(new Product(),8,1,0,$issues);verify($out[0]['price']===2.0,'Native tax-exempt option');
$cart=new JooboxHeurekaQuoteCart();verify(rejects(static function () use ($cart) { $cart->add(); }) && rejects(static function () use ($cart) { $cart->update(); }) && rejects(static function () use ($cart) { $cart->delete(); }),'Quote cart cannot be saved, updated or deleted');
echo "PASS $n shipping mapping/native delegation/isolation assertions\n";
