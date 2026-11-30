#!/usr/bin/env python3
"""Exercise the reviewed native Cart shipping methods from local public core references.
Usage: python3 tests/native-shipping.py /path/to/8.2.x-Cart.php /path/to/9.0.x-Cart.php
No network or installed shop. Core files are tokenized, never bootstrapped.
"""
from pathlib import Path
import subprocess,sys,tempfile,re
root=Path(__file__).resolve().parents[1]
extract=r'''
$t=token_get_all(file_get_contents($argv[1]));$want=$argv[2];$found=false;$out='';$depth=0;$started=false;
foreach($t as $i=>$token){
 if(!$found && is_array($token) && $token[0]===T_FUNCTION){$j=$i+1;while(isset($t[$j]) && is_array($t[$j]) && $t[$j][0]===T_WHITESPACE)++$j;if(is_array($t[$j]) && $t[$j][1]===$want)$found=true;}
 if(!$found)continue;$out.=is_array($token)?$token[1]:$token;
 if($token==='{'){$started=true;++$depth;}elseif($token==='}' && --$depth===0 && $started){echo $out;exit;}
}exit(1);
'''
harness=r'''
error_reporting(E_ALL & ~E_DEPRECATED);
define('_PS_VERSION_','9.0.0');define('_DB_PREFIX_','ps_');
class CartRule {const FILTER_ACTION_ALL=3;}
class Hook {public static function exec($name,$params){}}
class Context {public static $instance;public $shop,$cart,$country;public static function getContext(){return self::$instance;}public function getComputingPrecision(){return 6;}}
class Country {public $id,$id_zone=4,$active=true;public function __construct($id,$language=1){$this->id=$id;}public static function getByIso($iso){return $iso==='SK'?1:2;}}
class Address {public $id_country,$id_state,$postcode;public static function addressExists($id,$deleted){return false;}}
class Configuration {public static $free=0;public static function get($key,...$args){return $key==='PS_UNIDENTIFIED_GROUP'?1:0;}public static function getMultiple($keys){return ['PS_SHIPPING_FREE_PRICE'=>self::$free,'PS_SHIPPING_HANDLING'=>1,'PS_SHIPPING_FREE_WEIGHT'=>0];}}
class Validate {public static function isLoadedObject($o){return (bool)$o->id;}}
class Cache {public static $data=[];public static function isStored($key){return isset(self::$data[$key]);}public static function retrieve($key){return self::$data[$key];}public static function store($key,$v){self::$data[$key]=$v;}public static function clean($key){self::$data=[];}}
class Tax {public static function excludeTaxeOption(){return false;}}
class Currency {public $id;public function __construct($id){$this->id=$id;}public static function getCurrencyInstance($id){return new self($id);}}
class Tools {public static function convertPrice($amount,$currency){return $amount*($currency->id===2?25:1);}public static function ps_round($amount,$precision){return round($amount,$precision);}}
class Module {public static $provider;public static function getInstanceByName($name){return self::$provider;}}
class ShippingProvider {public $id=1,$id_carrier=99;public static $unavailable=false;public function getPackageShippingCost($cart,$price,$products){return self::$unavailable?false:$price+1;}}
class Carrier {
 const SHIPPING_METHOD_WEIGHT=1,SHIPPING_METHOD_PRICE=2,SHIPPING_METHOD_FREE=3;
 public $id,$max_width=0,$max_height=0,$max_depth=0,$max_weight=0,$shipping_external=false,$active=1,$is_free=0,$range_behavior=1,$shipping_handling=1;
 public static $external=false;public $need_range=1,$external_module_name='synthetic_provider';
 public function __construct($id,$lang=1){$this->id=$id;$this->shipping_external=self::$external;}
 public function getShippingMethod(){return self::SHIPPING_METHOD_WEIGHT;}
 public static function checkDeliveryPriceByWeight($carrier,$weight,$zone){return $weight<=10;}
 public static function checkDeliveryPriceByPrice($carrier,$total,$zone,$currency){return true;}
 public function getDeliveryPriceByWeight($weight,$zone){return $weight>3?6:3;}
 public function getTaxesRate($address){return $address->id_country===1?20:10;}
}
class Db {public static function getInstance(){return new self();}public function executeS($query,...$args){return strpos($query,'product_carrier')!==false?[]:[['id_carrier'=>11,'id_reference'=>101,'name'=>'DPD']];}}
class Product {public $id=501,$weight=2,$additional_shipping_cost=2,$width=1,$height=1,$depth=1;public static function getPriceStatic(...$args){return ($args[1]?24:20)*(Context::$instance->cart->id_currency===2?25:1);}}
'''
checks=r'''
require ROOT.'/classes/JooboxHeurekaShipping.php';
$c=new Context();$c->shop=(object)['id'=>7];$c->cart=(object)['original'=>true];$c->country=(object)['id'=>99];Context::$instance=$c;$original=$c->cart;$originalCountry=$c->country;
$v=['SK_SHIPPING'=>['enabled'=>1,'carriers'=>[101=>['code'=>'DPD','cod'=>'1']]],'CZ_SHIPPING'=>['enabled'=>1,'carriers'=>[101=>['code'=>'DPD','cod'=>'']]]];
$sk=new JooboxHeurekaShipping($c,$v,['market'=>'sk','language'=>1,'currency'=>1]);$issues=[];
function testPrice($actual,$expected,$label){if(abs($actual-$expected)>0.001)throw new RuntimeException($label.': '.$actual.' != '.$expected);}
$out=$sk->quote(new Product(),8,1,0,$issues);testPrice($out[0]['price'],7.2,'Native range + handling + product surcharge + tax');testPrice($out[0]['price_cod'],8.2,'COD total');
$out=$sk->quote(new Product(),8,2,0,$issues);testPrice($out[0]['price'],13.2,'Native variant quantity changes weight band and surcharge');
Configuration::$free=20;$out=$sk->quote(new Product(),8,1,0,$issues);testPrice($out[0]['price'],0,'Native free-shipping price threshold');Configuration::$free=0;
$cz=new JooboxHeurekaShipping($c,$v,['market'=>'cz','language'=>1,'currency'=>2]);$out=$cz->quote(new Product(),8,1,0,$issues);testPrice($out[0]['price'],165,'Native currency conversion and market destination tax');
$out=$sk->quote(new Product(),8,1,0,$issues);testPrice($out[0]['price'],7.2,'Market cache isolation after CZ quote');
Carrier::$external=true;(new ReflectionProperty('Cart','_carriers'))->setValue(null,[]);Module::$provider=new ShippingProvider();$out=$sk->quote(new Product(),8,1,0,$issues);testPrice($out[0]['price'],8.4,'Native external provider quote');
if(Module::$provider->id_carrier!==99)throw new RuntimeException('Carrier module state leaked');
ShippingProvider::$unavailable=true;if($sk->quote(new Product(),8,1,0,$issues)!==[])throw new RuntimeException('Unavailable external quote must be omitted');ShippingProvider::$unavailable=false;Carrier::$external=false;(new ReflectionProperty('Cart','_carriers'))->setValue(null,[]);
if($sk->quote(new Product(),8,6,0,$issues)!==[])throw new RuntimeException('Out of range must not fall back to another carrier');
if($c->cart!==$original || $c->country!==$originalCountry)throw new RuntimeException('Context leaked');
echo "PASS native core: shipping bands, fees, minimum quantity, free threshold, taxes, currency, cache isolation and out-of-range rejection\n";
'''
for arg in sys.argv[1:]:
 p=Path(arg).resolve()
 methods=[]
 names=[('getPackageShippingCost','public'),('getPackageShippingCostFromModule','protected'),('isCarrierInRange','public')]
 if 'function getPackageShippingCostValue(' in p.read_text():names.append(('getPackageShippingCostValue','protected'))
 for name,visibility in names:
  result=subprocess.run(['php','-r',extract,str(p),name],check=True,stdout=subprocess.PIPE,text=True)
  methods.append(visibility+' '+re.sub(r'(?<!\?)Country \$default_country = null','?Country $default_country = null',result.stdout))
 cart='class Cart {const BOTH=3,ONLY_PRODUCTS=1,BOTH_WITHOUT_SHIPPING=4,ONLY_DISCOUNTS=2;public $id=null,$id_shop,$id_shop_group,$id_guest,$id_lang,$id_currency,$id_customer,$id_address_delivery,$id_address_invoice,$id_carrier;protected static $_carriers=[];'+''.join(methods)+'}'
 with tempfile.TemporaryDirectory(prefix='heureka-native-shipping-') as directory:
  target=Path(directory)/'quote.php';target.write_text('<?php\n'+harness+cart+checks.replace('ROOT',repr(str(root))))
  result=subprocess.run(['php',str(target)],stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True)
  print(p.name,result.stdout.strip());assert result.returncode==0
if len(sys.argv)<2:raise SystemExit('Provide local public PrestaShop Cart.php references; no shop or network is used.')
