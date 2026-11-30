<?php
if (!defined('_PS_VERSION_')) { exit; }

class JooboxHeurekaGenerator extends JooboxHeurekaXmlWriter
{
    public function generate(array $items, array $options = [])
    {
        return implode('', iterator_to_array($this->chunks($items), false));
    }
    public function writeStream($items, $handle)
    {
        $count = 0;
        foreach ($this->chunks($items) as $chunk) {
            JooboxHeurekaStorage::write($handle, $chunk);
            if (strpos($chunk, '<SHOPITEM>') !== false) { ++$count; }
        }
        return $count;
    }
    private function chunks($items)
    {
        yield '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $this->openTagLn('SHOP', 0);

        foreach ($items as $item) {
            $item += ['additional_images' => [], 'brand' => '', 'category_external_path' => '', 'ean' => '', 'item_group_id' => '', 'delivery_days' => null, 'shipping' => [], 'accessories' => []];
            $xml = $this->openTagLn('SHOPITEM', 1);
            $xml .= $this->xmlNodeLn('ITEM_ID', $item['id'], 2);
            $xml .= $this->xmlCdataNodeLn('PRODUCTNAME', $item['title'], 2);
            $xml .= $this->xmlCdataNodeLn('PRODUCT', $item['product_title'] ?? $item['title'], 2);
            $xml .= $this->xmlCdataNodeLn('DESCRIPTION', $item['description'], 2);
            $xml .= $this->xmlNodeLn('URL', $item['url'], 2);
            $xml .= $this->xmlNodeLn('IMGURL', $item['image'], 2);
            foreach (array_slice((array) $item['additional_images'], 0, 5) as $additionalImage) {
                $xml .= $this->xmlNodeLn('IMGURL_ALTERNATIVE', $additionalImage, 2);
            }
            $xml .= $this->xmlNodeLn('PRICE_VAT', number_format((float) $item['price'], 2, '.', ''), 2);
            $xml .= $this->xmlNodeLn('MANUFACTURER', $item['brand'], 2);
            $xml .= $this->xmlNodeLn('CATEGORYTEXT', $item['category_external_path'], 2);
            $xml .= $this->xmlNodeLn('EAN', $item['ean'], 2);
            $xml .= $this->xmlNodeLn('ITEMGROUP_ID', $item['item_group_id'], 2);
            $xml .= $this->xmlNodeLn('DELIVERY_DATE', (string) $item['delivery_days'], 2);

            foreach ((array) $item['shipping'] as $shipping) {
                $xml .= $this->openTagLn('DELIVERY', 2);
                $xml .= $this->xmlNodeLn('DELIVERY_ID', $shipping['id'], 3);
                $xml .= $this->xmlNodeLn('DELIVERY_PRICE', number_format((float) $shipping['price'], 2, '.', ''), 3);
                if (isset($shipping['price_cod']) && $shipping['price_cod'] !== '') {
                    $xml .= $this->xmlNodeLn('DELIVERY_PRICE_COD', number_format((float) $shipping['price_cod'], 2, '.', ''), 3);
                }
                $xml .= $this->closeTagLn('DELIVERY', 2);
            }

            foreach ((array) ($item['params'] ?? []) as $attribute) {
                $xml .= $this->openTagLn('PARAM', 2);
                $xml .= $this->xmlCdataNodeLn('PARAM_NAME', $attribute['group'], 3);
                $xml .= $this->xmlCdataNodeLn('VAL', $attribute['value'], 3);
                $xml .= $this->closeTagLn('PARAM', 2);
            }

            foreach ((array) $item['accessories'] as $accessory) {
                $xml .= $this->xmlNodeLn('ACCESSORY', $accessory, 2);
            }

            $xml .= $this->closeTagLn('SHOPITEM', 1);
            yield $xml;
        }

        yield $this->closeTagLn('SHOP', 0);
    }
}
