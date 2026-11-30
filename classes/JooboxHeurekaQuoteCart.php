<?php
if (!defined('_PS_VERSION_')) { exit; }

/** In-memory, anonymous, single-offer quote. Never saved to the native cart tables. */
class JooboxHeurekaQuoteCart extends Cart
{
    private $quoteProducts = [];
    public function setQuoteProducts(array $products) { $this->quoteProducts=$products; }
    public function getProducts($refresh=false,$id_product=false,$id_country=null,$fullInfos=true,bool $keepOrderPrices=false)
    {
        return $id_product ? array_values(array_filter($this->quoteProducts,static function ($p) use ($id_product) { return (int) $p['id_product']===(int) $id_product; })) : $this->quoteProducts;
    }
    public function isVirtualCart() { return false; }
    public function getCartRules($filter=CartRule::FILTER_ACTION_ALL,$autoAdd=true,$useOrderPrices=false) { return []; }
    public function getTotalWeight($products=null)
    {
        $weight=0;foreach ($products??$this->quoteProducts as $p) { $weight+=$p['weight']*$p['cart_quantity']; }return $weight;
    }
    public function getOrderTotal($withTaxes=true,$type=Cart::BOTH,$products=null,$id_carrier=null,$use_cache=false,bool $keepOrderPrices=false)
    {
        if ($type===Cart::ONLY_DISCOUNTS) { return 0; }
        if (!in_array($type,[Cart::ONLY_PRODUCTS,Cart::BOTH_WITHOUT_SHIPPING,Cart::BOTH],true)) { throw new RuntimeException('Shipping quote unavailable.'); }
        return array_sum(array_column($products??$this->quoteProducts,$withTaxes?'total_wt':'total'));
    }
    public function getAverageProductsTaxRate(&$cartAmountTaxExcluded=null,&$cartAmountTaxIncluded=null)
    {
        $cartAmountTaxExcluded=$this->getOrderTotal(false);$cartAmountTaxIncluded=$this->getOrderTotal(true);
        return $cartAmountTaxExcluded>0 ? $cartAmountTaxIncluded/$cartAmountTaxExcluded-1 : 0;
    }
    public function add($autoDate=true,$nullValues=false) { throw new RuntimeException('Shipping quote unavailable.'); }
    public function update($nullValues=false) { throw new RuntimeException('Shipping quote unavailable.'); }
    public function delete() { throw new RuntimeException('Shipping quote unavailable.'); }
}
