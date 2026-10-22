<?php
if (!defined('_PS_VERSION_')) { exit; }
/** Null means exclude; an empty string means omit DELIVERY_DATE, never zero. */
class JooboxHeurekaAvailability
{
    public static function delivery($quantity, $minimum, $stockManaged, $orderable, array $config)
    {
        $inStock = !$stockManaged || (int) $quantity >= max(1, (int) $minimum);
        if ($inStock) { return (string) $config['IN_STOCK_DAYS']; }
        if ($config['ONLY_STOCK'] || !$config['BACKORDER'] || !$orderable || (int) $config['OUT_STOCK_DAYS'] < 1) { return null; }
        return (string) $config['OUT_STOCK_DAYS'];
    }
}
