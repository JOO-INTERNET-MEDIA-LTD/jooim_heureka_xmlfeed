<?php
if (!defined('_PS_VERSION_')) { exit; }
foreach (['Config', 'Availability', 'Storage', 'FeedService', 'Admin', 'Catalog'] as $component) {
    require_once __DIR__ . '/classes/JooboxHeureka'.$component.'.php';
}
require_once __DIR__ . '/classes/JooboxHeurekaXmlWriter.php';
require_once __DIR__ . '/classes/JooboxHeurekaGenerator.php';
class Jooim_Heureka_Xmlfeed extends Module
{
    const REPOSITORY = 'https://github.com/JOO-INTERNET-MEDIA-LTD/jooim_heureka_xmlfeed';
    public function __construct()
    {
        $this->name = 'jooim_heureka_xmlfeed';
        $this->tab = 'advertising_marketing';
        $this->version = '1.01.00';
        $this->author = 'JOO INTERNET MEDIA LTD';
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        parent::__construct();
        $this->displayName = $this->l('Heureka Product XML Feed');
        $this->description = $this->l('Heureka product feed with shop-specific settings and delivery information.');
    }
    public function install()
    {
        return parent::install() && $this->registerHook('displayFooter') && $this->registerHook('displayProductAdditionalInfo');
    }
    public function uninstall()
    {
        // Keep merchant configuration and snapshots for a possible reinstall.
        return parent::uninstall();
    }
    public function setting($key)
    {
        return Configuration::get('JOOHEUREKA_' . $key, null, (int) $this->context->shop->id_shop_group, (int) $this->context->shop->id);
    }
    private function save($key, $value)
    {
        return Configuration::updateValue('JOOHEUREKA_' . $key, $value, false, (int) $this->context->shop->id_shop_group, (int) $this->context->shop->id);
    }
    public function getContent()
    {
        require_once __DIR__.'/classes/PortfolioAdmin.php';
        if (Shop::getContext() !== Shop::CONTEXT_SHOP) {
            return JooimPortfolioAdmin::render($this, $this->portfolioContent(), $this->context, isset($this->_path) ? $this->_path : '/modules/'.$this->name.'/');
        }
        if (!$this->context->employee || !$this->context->employee->can('edit', 'AdminModulesSf') || !$this->getPermission('configure') || !$this->context->employee->hasAuthOnShop((int) $this->context->shop->id)) {
            return $this->displayError($this->text('Access denied.'));
        }
        if (!JooimPortfolioAdmin::authorize($this, array('saveHeureka','checkHeureka','generateHeureka','rotateHeureka'), $this->context)) {
            return $this->displayError($this->l('Invalid request.'));
        }
        return JooimPortfolioAdmin::render($this, $this->portfolioContent(), $this->context, isset($this->_path) ? $this->_path : '/modules/'.$this->name.'/');
    }

    private function portfolioContent()
    {
        if (Shop::getContext() !== Shop::CONTEXT_SHOP) {
            return $this->displayWarning($this->l('Select a single shop to configure this module.'));
        }
        $message = ''; $pending = [];
        $service = new JooboxHeurekaFeedService($this, $this->context);
        try {
            if (Tools::isSubmit('saveHeureka') || Tools::isSubmit('rotateHeureka')) {
                $lock = $service->storage()->lock();
                try {
                    if (Tools::isSubmit('saveHeureka')) {
                        foreach (['ENABLED','SK_ENABLED','CZ_ENABLED','SK_LANG','CZ_LANG','LEGACY_MARKET','ONLY_STOCK','BACKORDER','IN_STOCK_DAYS','OUT_STOCK_DAYS','EXPORT_DIR','CRON_ENABLED'] as $key) { $pending[$key] = Tools::getValue($key, ''); }
                        $v = $service->config()->saveInput($pending);
                        $service->storage()->prepare($v);
                    } else {
                        $v = $service->config()->values();
                        if ($v['STORAGE_ID'] === '') { $v['STORAGE_ID'] = bin2hex(random_bytes(24)); }
                        $v['CRON_TOKEN'] = bin2hex(random_bytes(32));
                    }
                    $service->config()->persist($v); $pending = [];
                    $message = $this->displayConfirmation($this->text('Settings saved.'));
                } finally { JooboxHeurekaStorage::unlock($lock); }
            }
            if (Tools::isSubmit('generateHeureka')) {
                $market = Tools::getValue('generateHeureka');
                if (!in_array($market, ['sk','cz','all'], true)) { throw new RuntimeException('Invalid market.'); }
                $result = $service->run($market === 'all' ? null : $market);
                $failed = in_array('Failed', array_column($result, 'status'), true);
                $message = $failed ? $this->displayError($this->text('Generation failed.')) : $this->displayConfirmation($this->text('Feed generation completed.'));
            }
        } catch (RuntimeException $e) {
            $message = $this->displayError($this->text($e->getMessage()));
        } catch (Throwable $e) {
            $message = $this->displayError($this->text('The operation could not be completed.'));
        }
        if (Tools::isSubmit('checkHeureka')) { $message .= $this->checkUpdate(); }
        $action = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
        try { $settings = (new JooboxHeurekaAdmin($this, $this->context, $service))->render($pending); }
        catch (Throwable $e) { $settings = '<!--jooim-settings-->'.$this->displayError($this->text('Configuration is unavailable.')); }
        $latest = $this->setting('LATEST');
        $status = !$latest ? $this->l('No successful update check yet.') : (version_compare($latest, $this->version, '>') ? $this->l('A new module version is available.') : $this->l('The module is up to date.'));
        return $message . '<div class="panel jooim-support"><h3>' . $this->e($this->l('Joobox support for this module')) . '</h3><p>' . $this->e($this->l('This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.')) . '</p><a class="btn btn-primary" href="https://support.joobox.eu" target="_blank" rel="noopener noreferrer">' . $this->e($this->l('Get Joobox support')) . '</a> <a class="btn btn-default" href="' . self::REPOSITORY . '" target="_blank" rel="noopener noreferrer">GitHub</a></div>'
            . '<div class="panel jooim-updates"><h3>' . $this->e($this->l('Update check')) . '</h3><p>' . $this->e($this->l('Current module version')) . ': ' . $this->version . '</p><p>' . $this->e($this->l('Latest version on GitHub')) . ': ' . $this->e($latest ?: $this->l('Unknown')) . '</p><p>' . $this->e($this->l('Last checked')) . ': ' . $this->e($this->setting('CHECKED') ?: $this->l('Never')) . ' UTC</p><strong>' . $this->e($this->l('Update status')) . ': ' . $this->e($status) . '</strong><p>' . $this->e($this->l('For PrestaShop installation, do not use GitHub automatic Source code ZIP. Use only the installation ZIP file from the release assets.')) . '</p><form method="post" action="' . $this->e($action) . '"><button class="btn btn-default" name="checkHeureka" value="1">' . $this->e($this->l('Check now')) . '</button></form></div>'
            . $settings . '<link rel="stylesheet" href="'.$this->e((isset($this->_path) ? $this->_path : '/modules/'.$this->name.'/').'views/css/admin-feed.css?v='.$this->version).'"><script defer src="'.$this->e((isset($this->_path) ? $this->_path : '/modules/'.$this->name.'/').'views/js/admin-feed.js?v='.$this->version).'"></script>';
    }
    private function checkUpdate()
    {
        if (!function_exists('curl_init')) { return $this->displayError($this->l('Update check unavailable.')); }
        $curl = curl_init('https://api.github.com/repos/JOO-INTERNET-MEDIA-LTD/jooim_heureka_xmlfeed/releases/latest');
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'Joobox-Heureka/' . $this->version, CURLOPT_SSL_VERIFYPEER => true]);
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $this->save('CHECKED', gmdate('Y-m-d H:i:s'));
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($code !== 200 || !is_array($data) || !preg_match('/^v?(\d+\.\d+\.\d+)$/', $data['tag_name'] ?? '', $match)) {
            return $this->displayWarning($this->l('GitHub could not provide a published release. Previous successful result is retained.'));
        }
        $this->save('LATEST', $match[1]);
        return $this->displayConfirmation($this->l('Update check completed.'));
    }
    public function hookDisplayFooter($params)
    {
        $this->context->smarty->assign('joobox_credit', $this->l('PrestaShop module by'));
        return $this->display(__FILE__, 'views/templates/hook/footer.tpl');
    }
    public function hookDisplayProductAdditionalInfo($params)
    {
        $product = $params['product'] ?? [];
        try {
            $v = (new JooboxHeurekaConfig($this->context->shop->id, $this->context->shop->id_shop_group))->values();
            $id = (int) ($product['id_product'] ?? $product['id'] ?? 0);
            $attribute = (int) ($product['id_product_attribute'] ?? 0);
            $quantity = $id ? StockAvailable::getQuantityAvailableByProduct($id, $attribute, (int) $this->context->shop->id) : (int) ($product['quantity'] ?? 0);
            $orderable = $id && Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock($id, (int) $this->context->shop->id));
            $managed = (bool) Configuration::get('PS_STOCK_MANAGEMENT', null, (int) $this->context->shop->id_shop_group, (int) $this->context->shop->id);
            $days = JooboxHeurekaAvailability::delivery($quantity, $product['minimal_quantity'] ?? 1, $managed, $orderable, $v);
            if ($days === null || $days === '' || (isset($product['available_for_order']) && !$product['available_for_order'])) { return ''; }
            $this->context->smarty->assign(['joobox_delivery_label' => ((int) $days === 0 ? $this->text('In stock') : $this->text('Dispatch within %s days')), 'joobox_delivery_days' => (int) $days]);
            return $this->display(__FILE__, 'views/templates/hook/delivery.tpl');
        } catch (Throwable $e) { return ''; }
    }
    /** Stable legacy translation domain shared by renderers and front controllers. */
    public function text($source)
    {
        switch ($source) {
            case 'A new module version is available.': return $this->l('A new module version is available.', 'jooim_heureka_xmlfeed');
            case 'Access denied.': return $this->l('Access denied.', 'jooim_heureka_xmlfeed');
            case 'Backorder delivery must be at least one day.': return $this->l('Backorder delivery must be at least one day.', 'jooim_heureka_xmlfeed');
            case 'Backorders require stock-only export to be off, native ordering permission and a positive delivery estimate.': return $this->l('Backorders require stock-only export to be off, native ordering permission and a positive delivery estimate.', 'jooim_heureka_xmlfeed');
            case 'Catalog query failed.': return $this->l('Catalog query failed.', 'jooim_heureka_xmlfeed');
            case 'Check now': return $this->l('Check now', 'jooim_heureka_xmlfeed');
            case 'Configuration is unavailable.': return $this->l('Configuration is unavailable.', 'jooim_heureka_xmlfeed');
            case 'Copied.': return $this->l('Copied.', 'jooim_heureka_xmlfeed');
            case 'Copy cron URL': return $this->l('Copy cron URL', 'jooim_heureka_xmlfeed');
            case 'Cron URL': return $this->l('Cron URL', 'jooim_heureka_xmlfeed');
            case 'Cron and security': return $this->l('Cron and security', 'jooim_heureka_xmlfeed');
            case 'Cron request could not be completed.': return $this->l('Cron request could not be completed.', 'jooim_heureka_xmlfeed');
            case 'Current module version': return $this->l('Current module version', 'jooim_heureka_xmlfeed');
            case 'Delivery': return $this->l('Delivery', 'jooim_heureka_xmlfeed');
            case 'Delivery days - Backorder': return $this->l('Delivery days - Backorder', 'jooim_heureka_xmlfeed');
            case 'Delivery days - In stock': return $this->l('Delivery days - In stock', 'jooim_heureka_xmlfeed');
            case 'Diagnostics': return $this->l('Diagnostics', 'jooim_heureka_xmlfeed');
            case 'Disabling publication preserves settings and files. It does not disable storefront delivery information.': return $this->l('Disabling publication preserves settings and files. It does not disable storefront delivery information.', 'jooim_heureka_xmlfeed');
            case 'Dispatch within %s days': return $this->l('Dispatch within %s days', 'jooim_heureka_xmlfeed');
            case 'Duration (seconds)': return $this->l('Duration (seconds)', 'jooim_heureka_xmlfeed');
            case 'Enable Heureka XML Feed': return $this->l('Enable Heureka XML Feed', 'jooim_heureka_xmlfeed');
            case 'Enable Heureka.cz': return $this->l('Enable Heureka.cz', 'jooim_heureka_xmlfeed');
            case 'Enable Heureka.sk': return $this->l('Enable Heureka.sk', 'jooim_heureka_xmlfeed');
            case 'Enable scheduled generation': return $this->l('Enable scheduled generation', 'jooim_heureka_xmlfeed');
            case 'Enable scheduled generation in the general settings form, save, then configure the URL in your hosting scheduler. Keep this URL private.': return $this->l('Enable scheduled generation in the general settings form, save, then configure the URL in your hosting scheduler. Keep this URL private.', 'jooim_heureka_xmlfeed');
            case 'Enable the required market currency in this shop.': return $this->l('Enable the required market currency in this shop.', 'jooim_heureka_xmlfeed');
            case 'Enter whole delivery days from 0 to 365.': return $this->l('Enter whole delivery days from 0 to 365.', 'jooim_heureka_xmlfeed');
            case 'Export and storage': return $this->l('Export and storage', 'jooim_heureka_xmlfeed');
            case 'Export only products in stock': return $this->l('Export only products in stock', 'jooim_heureka_xmlfeed');
            case 'Exported items': return $this->l('Exported items', 'jooim_heureka_xmlfeed');
            case 'Failed': return $this->l('Failed', 'jooim_heureka_xmlfeed');
            case 'Feed generation': return $this->l('Feed generation', 'jooim_heureka_xmlfeed');
            case 'Feed generation completed.': return $this->l('Feed generation completed.', 'jooim_heureka_xmlfeed');
            case 'Feed is disabled.': return $this->l('Feed is disabled.', 'jooim_heureka_xmlfeed');
            case 'Feed temporarily unavailable.': return $this->l('Feed temporarily unavailable.', 'jooim_heureka_xmlfeed');
            case 'File size (bytes)': return $this->l('File size (bytes)', 'jooim_heureka_xmlfeed');
            case 'For PrestaShop installation, do not use GitHub automatic Source code ZIP. Use only the installation ZIP file from the release assets.': return $this->l('For PrestaShop installation, do not use GitHub automatic Source code ZIP. Use only the installation ZIP file from the release assets.', 'jooim_heureka_xmlfeed');
            case 'General settings': return $this->l('General settings', 'jooim_heureka_xmlfeed');
            case 'Generate Heureka.cz feed': return $this->l('Generate Heureka.cz feed', 'jooim_heureka_xmlfeed');
            case 'Generate Heureka.sk feed': return $this->l('Generate Heureka.sk feed', 'jooim_heureka_xmlfeed');
            case 'Generate a feed to initialize storage.': return $this->l('Generate a feed to initialize storage.', 'jooim_heureka_xmlfeed');
            case 'Generate all enabled feeds': return $this->l('Generate all enabled feeds', 'jooim_heureka_xmlfeed');
            case 'Generate this feed first.': return $this->l('Generate this feed first.', 'jooim_heureka_xmlfeed');
            case 'Generated XML is invalid.': return $this->l('Generated XML is invalid.', 'jooim_heureka_xmlfeed');
            case 'Generated filename': return $this->l('Generated filename', 'jooim_heureka_xmlfeed');
            case 'Generation failed.': return $this->l('Generation failed.', 'jooim_heureka_xmlfeed');
            case 'Generation is already running.': return $this->l('Generation is already running.', 'jooim_heureka_xmlfeed');
            case 'Generation running': return $this->l('Generation running', 'jooim_heureka_xmlfeed');
            case 'Generation runs synchronously. For large catalogs use hosting cron. A failed run retains the last valid feed.': return $this->l('Generation runs synchronously. For large catalogs use hosting cron. A failed run retains the last valid feed.', 'jooim_heureka_xmlfeed');
            case 'Generation status could not be saved.': return $this->l('Generation status could not be saved.', 'jooim_heureka_xmlfeed');
            case 'Get Joobox support': return $this->l('Get Joobox support', 'jooim_heureka_xmlfeed');
            case 'GitHub could not provide a published release. Previous successful result is retained.': return $this->l('GitHub could not provide a published release. Previous successful result is retained.', 'jooim_heureka_xmlfeed');
            case 'Heureka Product XML Feed': return $this->l('Heureka Product XML Feed', 'jooim_heureka_xmlfeed');
            case 'Heureka product feed with shop-specific settings and delivery information.': return $this->l('Heureka product feed with shop-specific settings and delivery information.', 'jooim_heureka_xmlfeed');
            case 'Heureka requires EUR or CZK shop currency.': return $this->l('Heureka requires EUR or CZK shop currency.', 'jooim_heureka_xmlfeed');
            case 'Heureka.cz language': return $this->l('Heureka.cz language', 'jooim_heureka_xmlfeed');
            case 'Heureka.sk language': return $this->l('Heureka.sk language', 'jooim_heureka_xmlfeed');
            case 'Heureka.sk requires EUR and Heureka.cz requires CZK. Activate the currency for this shop in PrestaShop.': return $this->l('Heureka.sk requires EUR and Heureka.cz requires CZK. Activate the currency for this shop in PrestaShop.', 'jooim_heureka_xmlfeed');
            case 'In stock': return $this->l('In stock', 'jooim_heureka_xmlfeed');
            case 'Include products available for backorder': return $this->l('Include products available for backorder', 'jooim_heureka_xmlfeed');
            case 'Invalid export directory.': return $this->l('Invalid export directory.', 'jooim_heureka_xmlfeed');
            case 'Invalid market.': return $this->l('Invalid market.', 'jooim_heureka_xmlfeed');
            case 'Invalid request.': return $this->l('Invalid request.', 'jooim_heureka_xmlfeed');
            case 'Invalid stored configuration.': return $this->l('Invalid stored configuration.', 'jooim_heureka_xmlfeed');
            case 'Joobox support for this module': return $this->l('Joobox support for this module', 'jooim_heureka_xmlfeed');
            case 'Last checked': return $this->l('Last checked', 'jooim_heureka_xmlfeed');
            case 'Last error': return $this->l('Last error', 'jooim_heureka_xmlfeed');
            case 'Last successful generation': return $this->l('Last successful generation', 'jooim_heureka_xmlfeed');
            case 'Latest version on GitHub': return $this->l('Latest version on GitHub', 'jooim_heureka_xmlfeed');
            case 'Market for the original feed URL': return $this->l('Market for the original feed URL', 'jooim_heureka_xmlfeed');
            case 'Module sections': return $this->l('Module sections', 'jooim_heureka_xmlfeed');
            case 'Never': return $this->l('Never', 'jooim_heureka_xmlfeed');
            case 'No': return $this->l('No', 'jooim_heureka_xmlfeed');
            case 'No market is enabled.': return $this->l('No market is enabled.', 'jooim_heureka_xmlfeed');
            case 'No successful update check yet.': return $this->l('No successful update check yet.', 'jooim_heureka_xmlfeed');
            case 'PrestaShop module by': return $this->l('PrestaShop module by', 'jooim_heureka_xmlfeed');
            case 'Product identifiers': return $this->l('Product identifiers', 'jooim_heureka_xmlfeed');
            case 'Products and availability': return $this->l('Products and availability', 'jooim_heureka_xmlfeed');
            case 'Public feed URL': return $this->l('Public feed URL', 'jooim_heureka_xmlfeed');
            case 'Ready': return $this->l('Ready', 'jooim_heureka_xmlfeed');
            case 'Regenerate cron token': return $this->l('Regenerate cron token', 'jooim_heureka_xmlfeed');
            case 'Resolved storage directory': return $this->l('Resolved storage directory', 'jooim_heureka_xmlfeed');
            case 'Save': return $this->l('Save', 'jooim_heureka_xmlfeed');
            case 'Save settings or regenerate the token to initialize cron.': return $this->l('Save settings or regenerate the token to initialize cron.', 'jooim_heureka_xmlfeed');
            case 'Select a single shop to configure this module.': return $this->l('Select a single shop to configure this module.', 'jooim_heureka_xmlfeed');
            case 'Select an active shop language.': return $this->l('Select an active shop language.', 'jooim_heureka_xmlfeed');
            case 'Select and copy the URL.': return $this->l('Select and copy the URL.', 'jooim_heureka_xmlfeed');
            case 'Settings could not be saved.': return $this->l('Settings could not be saved.', 'jooim_heureka_xmlfeed');
            case 'Settings saved.': return $this->l('Settings saved.', 'jooim_heureka_xmlfeed');
            case 'Status': return $this->l('Status', 'jooim_heureka_xmlfeed');
            case 'Storage is not writable.': return $this->l('Storage is not writable.', 'jooim_heureka_xmlfeed');
            case 'Storage is unavailable.': return $this->l('Storage is unavailable.', 'jooim_heureka_xmlfeed');
            case 'The module is up to date.': return $this->l('The module is up to date.', 'jooim_heureka_xmlfeed');
            case 'The operation could not be completed.': return $this->l('The operation could not be completed.', 'jooim_heureka_xmlfeed');
            case 'This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.': return $this->l('This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.', 'jooim_heureka_xmlfeed');
            case 'Unauthorized cron request.': return $this->l('Unauthorized cron request.', 'jooim_heureka_xmlfeed');
            case 'Unknown': return $this->l('Unknown', 'jooim_heureka_xmlfeed');
            case 'Unsafe storage path.': return $this->l('Unsafe storage path.', 'jooim_heureka_xmlfeed');
            case 'Update check': return $this->l('Update check', 'jooim_heureka_xmlfeed');
            case 'Update check completed.': return $this->l('Update check completed.', 'jooim_heureka_xmlfeed');
            case 'Update check unavailable.': return $this->l('Update check unavailable.', 'jooim_heureka_xmlfeed');
            case 'Update status': return $this->l('Update status', 'jooim_heureka_xmlfeed');
            case 'Use a relative directory such as heureka-feed. Direct web access to storage must be denied on Apache, Nginx or IIS.': return $this->l('Use a relative directory such as heureka-feed. Direct web access to storage must be denied on Apache, Nginx or IIS.', 'jooim_heureka_xmlfeed');
            case 'XML export directory': return $this->l('XML export directory', 'jooim_heureka_xmlfeed');
            case 'Yes': return $this->l('Yes', 'jooim_heureka_xmlfeed');
            case 'Zero means in stock. An empty in-stock value omits DELIVERY_DATE. Unknown or non-orderable backorders are excluded.': return $this->l('Zero means in stock. An empty in-stock value omits DELIVERY_DATE. Unknown or non-orderable backorders are excluded.', 'jooim_heureka_xmlfeed');
        }
        return $this->l($source, 'jooim_heureka_xmlfeed');
    }
    private function e($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}
