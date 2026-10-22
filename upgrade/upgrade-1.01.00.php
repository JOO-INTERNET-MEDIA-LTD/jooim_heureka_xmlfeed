<?php
if (!defined('_PS_VERSION_')) { exit; }
/** Idempotent native module upgrade. Files are generated explicitly afterwards. */
function upgrade_module_1_01_00($module)
{
    require_once dirname(__DIR__).'/classes/JooboxHeurekaConfig.php';
    try {
        foreach (Shop::getShops(false, null, true) as $id) {
            $shop = new Shop((int) $id);
            (new JooboxHeurekaConfig((int) $shop->id, (int) $shop->id_shop_group))->initialize();
        }
        return true;
    } catch (Throwable $e) { return false; }
}
