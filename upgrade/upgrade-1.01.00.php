<?php
if (!defined('_PS_VERSION_')) { exit; }
/** Retain native catalog, cron identities, configuration and previous feed snapshots. */
function upgrade_module_1_01_00($module)
{
    require_once dirname(__DIR__).'/classes/JooboxHeurekaOverrides.php';
    require_once dirname(__DIR__).'/classes/JooboxHeurekaConfig.php';
    require_once dirname(__DIR__).'/classes/JooboxHeurekaStorage.php';
    try {
        if (!JooboxHeurekaOverrides::install()) { return false; }
        foreach (Shop::getShops(false,null,true) as $id) {
            $shop=new Shop((int) $id); $storage=new JooboxHeurekaStorage(_PS_ROOT_DIR_,(int) $id); $lock=$storage->lock();
            try { $config=new JooboxHeurekaConfig((int) $shop->id,(int) $shop->id_shop_group); $config->refresh(); $config->initialize(); }
            finally { JooboxHeurekaStorage::unlock($lock); }
        }
        return true;
    } catch (Throwable $e) { return false; }
}
