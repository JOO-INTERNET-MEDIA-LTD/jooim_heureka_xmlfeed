<?php
if (!defined('_PS_VERSION_')) { exit; }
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
    public function items($days)
    {
        $shop = (int) $this->context->shop->id;
        $lang = (int) $this->context->language->id;
        // Public feeds must not inherit customer-specific prices/currency.
        $this->context->customer = new Customer();
        $this->context->customer->id_default_group = (int) Configuration::get('PS_UNIDENTIFIED_GROUP', null, null, $shop);
        $this->context->cart = new Cart();
        $this->context->cart->id_shop = $shop;
        $this->context->cart->id_lang = $lang;
        $this->context->cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, $shop);
        $this->context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT', null, null, $shop));
        $this->context->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT', null, null, $shop), $lang);
        $rows = Db::getInstance()->executeS('SELECT ps.id_product FROM `' . _DB_PREFIX_ . 'product_shop` ps WHERE ps.id_shop = ' . $shop . ' AND ps.active = 1 AND ps.available_for_order = 1 AND ps.visibility IN (\'both\', \'catalog\') ORDER BY ps.id_product');
        if ($rows === false) { throw new RuntimeException('Catalog query failed.'); }
        if (!in_array($this->context->currency->iso_code, ['EUR', 'CZK'], true)) { throw new RuntimeException('Heureka requires EUR or CZK shop currency.'); }
        $items = [];
        foreach ($rows as $row) {
            $product = new Product((int) $row['id_product'], false, $lang, $shop);
            if (!Validate::isLoadedObject($product) || !$product->show_price || $product->is_virtual || $product->condition !== 'new') { continue; }
            $variants = $product->getAttributeCombinations($lang);
            $combinations = [];
            foreach ($variants as $variant) {
                $id = (int) $variant['id_product_attribute'];
                if (!isset($combinations[$id])) { $combinations[$id] = ['ean' => $variant['ean13'], 'params' => [], 'names' => [], 'minimum' => (int) ($variant['minimal_quantity'] ?? $product->minimal_quantity)]; }
                $combinations[$id]['params'][] = ['group' => $variant['group_name'], 'value' => $variant['attribute_name']];
                $combinations[$id]['names'][] = $variant['attribute_name'];
            }
            if (!$combinations) { $combinations[0] = ['ean' => $product->ean13, 'params' => [], 'names' => [], 'minimum' => (int) $product->minimal_quantity]; }
            $images = $product->getCombinationImages($lang);
            $cover = Product::getCover((int) $product->id);
            foreach ($combinations as $attribute => $variant) {
                if (StockAvailable::getQuantityAvailableByProduct((int) $product->id, $attribute, $shop) < max(1, (int) ($variant['minimum'] ?? $product->minimal_quantity))) { continue; }
                $specificPrice = null;
                $price = Product::getPriceStatic((int) $product->id, true, $attribute ?: null, 6, null, false, true, 1, false, null, null, null, $specificPrice, true, true, $this->context, false);
                if ($price <= 0) { continue; }
                $image = $images[$attribute][0]['id_image'] ?? ($cover['id_image'] ?? 0);
                if (!$image) { continue; }
                $brand = Manufacturer::getNameById((int) $product->id_manufacturer);
                $name = ($brand && stripos($product->name, $brand) === false ? $brand . ' ' : '') . $product->name;
                $title = trim($name . ($variant['names'] ? ' - ' . implode(', ', $variant['names']) : ''));
                $items[] = [
                    'id' => (string) $product->id . ($attribute ? '-' . $attribute : ''),
                    'title' => Tools::substr($title, 0, 200),
                    'description' => trim(html_entity_decode(strip_tags($product->description_short ?: $product->description), ENT_QUOTES, 'UTF-8')),
                    'url' => $this->context->link->getProductLink($product, null, null, null, $lang, $shop, $attribute ?: null),
                    'image' => $this->context->link->getImageLink($product->link_rewrite, $product->id . '-' . $image, ImageType::getFormattedName('large')),
                    'additional_images' => [], 'price' => $price,
                    'brand' => $brand,
                    // Own full category paths are permitted by Heureka; verify catalog matching.
                    'category_external_path' => $this->categoryPath((int) $product->id_category_default, $lang, $shop), 'ean' => preg_match('/^[0-9]{13}$/', (string) $variant['ean']) ? $variant['ean'] : '',
                    'item_group_id' => (string) $product->id,
                    'delivery_days' => ($days === false || $days === '') ? null : (int) $days,
                    'shipping' => [], 'params' => $variant['params'], 'accessories' => [],
                ];
            }
        }
        return $items;
    }
}
