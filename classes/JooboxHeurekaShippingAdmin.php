<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaShipping.php';

class JooboxHeurekaShippingAdmin
{
    private $module;private $context;
    public function __construct($module,$context) { $this->module=$module;$this->context=$context; }
    private function e($v) { return htmlspecialchars((string) $v,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
    private function t($s) { return $this->e($this->module->text($s)); }
    public function settings(array $v)
    {
        $html='<h3>'.$this->t('Shipping prices for Heureka').'</h3><p class="help-block">'.$this->t('Map shop carriers to official Heureka codes. Prices follow native shipping rules for the offer and its minimum order quantity. Save and regenerate. DELIVERY overrides shipping prices in Heureka administration.').'</p>';
        foreach (['sk','cz'] as $market) {
            $p=strtoupper($market);$c=$v[$p.'_SHIPPING'];$id='jhs-'.$market;
            $html.='<div class="jh-card" data-jh-market="'.$market.'"'.(!$v[$p.'_ENABLED']?' hidden':'').'><h4>Heureka.'.$market.' ('.($market==='sk'?'EUR':'CZK').')</h4>';
            $html.=JooimPortfolioAdmin::toggle($p.'_SHIPPING[enabled]',$this->module->text('Export shipping prices'),$c['enabled'],$id.'-enabled');
            $html.='<p class="help-block">'.$this->t('Leave a carrier unmapped to exclude it. Repeated Heureka codes are exported once with the lowest available prepaid and COD totals.').'</p><details'.($c['enabled']?' open':'').'><summary>'.$this->t('Heureka carrier code').'</summary><div class="jh-shipping-rows">';
            $rows=JooboxHeurekaShipping::carriers($this->context->shop->id,$v[$p.'_LANG']);$seen=[];
            // A hidden empty value also allows removing all mappings when no carriers remain.
            $html.='<input type="hidden" name="'.$p.'_SHIPPING[carriers]" value="">';
            foreach ($rows as $r) {
                $reference=(int) $r['id_reference'];if (!$reference || isset($seen[$reference])) { continue; }$seen[$reference]=true;
                $entry=$c['carriers'][$reference]??['code'=>'','cod'=>''];$name=$p.'_SHIPPING[carriers]['.$reference.']';$rowId=$id.'-'.$reference;
                $label=html_entity_decode((string) $r['name'],ENT_QUOTES | ENT_HTML5,'UTF-8');
                $html.='<div class="jh-shipping-row"><strong>'.$this->e($label).' (#'.$reference.')</strong><div class="jh-grid"><div class="form-group"><label for="'.$rowId.'-code">'.$this->t('Heureka carrier code').'</label><select class="form-control" id="'.$rowId.'-code" name="'.$name.'[code]"><option value="">'.$this->t('Do not export this carrier').'</option>';
                foreach (JooboxHeurekaShipping::codes($market) as $code) { $html.='<option value="'.$code.'"'.($entry['code']===$code?' selected':'').'>'.$code.'</option>'; }
                $html.='</select></div><div class="form-group"><label for="'.$rowId.'-cod">'.$this->t('COD surcharge including tax').'</label><input class="form-control" type="text" inputmode="decimal" id="'.$rowId.'-cod" name="'.$name.'[cod]" value="'.$this->e($entry['cod']).'"></div></div></div>';
            }
            $html.='</div></details><p class="help-block">'.$this->t('Leave COD surcharge empty when cash on delivery is unavailable. Zero means COD costs the same as prepaid shipping. Enter only the verified surcharge in the market currency; the module adds shipping to it.').'</p>';
            $html.='<p class="help-block">'.$this->t('Quotes use the market country without a customer address. Address-dependent carrier modules may be unavailable; check diagnostics. Customer coupons and personal discounts are not applied.').'</p></div>';
        }
        return $html;
    }
}
