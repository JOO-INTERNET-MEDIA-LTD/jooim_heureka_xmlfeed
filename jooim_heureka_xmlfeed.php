<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__ . '/classes/JooboxHeurekaCatalog.php';
require_once __DIR__ . '/classes/JooboxHeurekaXmlWriter.php';
require_once __DIR__ . '/classes/JooboxHeurekaGenerator.php';
class Jooim_Heureka_Xmlfeed extends Module
{
    const REPOSITORY = 'https://github.com/JOO-INTERNET-MEDIA-LTD/jooim_heureka_xmlfeed';
    public function __construct()
    {
        $this->name = 'jooim_heureka_xmlfeed';
        $this->tab = 'advertising_marketing';
        $this->version = '1.00.00';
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
        foreach (['DAYS', 'LATEST', 'CHECKED'] as $key) {
            if (!Configuration::deleteByName('JOOHEUREKA_' . $key)) { return false; }
        }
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
        if (!JooimPortfolioAdmin::authorize($this, array('saveHeureka','checkHeureka'), $this->context)) {
            return $this->displayError($this->l('Invalid request.'));
        }
        return JooimPortfolioAdmin::render($this, $this->portfolioContent(), $this->context, isset($this->_path) ? $this->_path : '/modules/'.$this->name.'/');
    }

    private function portfolioContent()
    {
        if (Shop::getContext() !== Shop::CONTEXT_SHOP) {
            return $this->displayWarning($this->l('Select a single shop to configure this module.'));
        }
        $message = '';
        if (Tools::isSubmit('saveHeureka')) {
            $days = trim((string) Tools::getValue('delivery_days', ''));
            if ($days !== '' && (!ctype_digit($days) || (int) $days > 365)) {
                $message = $this->displayError($this->l('Enter a whole number from 0 to 365 or leave empty.'));
            } elseif ($this->save('DAYS', $days)) {
                $message = $this->displayConfirmation($this->l('Settings saved.'));
            } else { $message = $this->displayError($this->l('Settings could not be saved.')); }
        }
        if (Tools::isSubmit('checkHeureka')) { $message .= $this->checkUpdate(); }
        $action = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
        $url = $this->context->link->getModuleLink($this->name, 'feed', [], true);
        $latest = $this->setting('LATEST');
        $status = !$latest ? $this->l('No successful update check yet.') : (version_compare($latest, $this->version, '>') ? $this->l('A new module version is available.') : $this->l('The module is up to date.'));
        return $message . '<div class="panel jooim-support"><h3>' . $this->e($this->l('Joobox support for this module')) . '</h3><p>' . $this->e($this->l('This free GitHub module is provided without individual technical support. Installation, configuration, production testing, updates and troubleshooting are available to customers of Joobox PrestaShop Cloud or another paid service expressly agreed with JOO INTERNET MEDIA LTD.')) . '</p><a class="btn btn-primary" href="https://support.joobox.eu" target="_blank" rel="noopener noreferrer">' . $this->e($this->l('Get Joobox support')) . '</a> <a class="btn btn-default" href="' . self::REPOSITORY . '" target="_blank" rel="noopener noreferrer">GitHub</a></div>'
            . '<div class="panel jooim-updates"><h3>' . $this->e($this->l('Update check')) . '</h3><p>' . $this->e($this->l('Current module version')) . ': ' . $this->version . '</p><p>' . $this->e($this->l('Latest version on GitHub')) . ': ' . $this->e($latest ?: $this->l('Unknown')) . '</p><p>' . $this->e($this->l('Last checked')) . ': ' . $this->e($this->setting('CHECKED') ?: $this->l('Never')) . ' UTC</p><strong>' . $this->e($this->l('Update status')) . ': ' . $this->e($status) . '</strong><p>' . $this->e($this->l('For PrestaShop installation, do not use GitHub automatic Source code ZIP. Use only the installation ZIP file from the release assets.')) . '</p><form method="post" action="' . $this->e($action) . '"><button class="btn btn-default" name="checkHeureka" value="1">' . $this->e($this->l('Check now')) . '</button></form></div>'
            . '<!--jooim-settings--><div class="panel"><form method="post" action="' . $this->e($action) . '"><label>' . $this->e($this->l('Delivery days')) . '</label><input class="form-control" type="number" min="0" max="365" name="delivery_days" value="' . $this->e($this->setting('DAYS')) . '"><p>' . $this->e($this->l('Leave empty to omit DELIVERY_DATE. A configured value is also displayed on product pages. Products without stock are excluded.')) . '</p><div class="jooim-actions"><button class="btn btn-primary" name="saveHeureka" value="1">' . $this->e($this->l('Save')) . '</button></div></form><p>' . $this->e($this->l('Feed URL')) . ': <a href="' . $this->e($url) . '">' . $this->e($url) . '</a></p></div>';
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
        $days = $this->setting('DAYS');
        $product = $params['product'] ?? [];
        if ($days === false || $days === '' || empty($product['quantity']) || (int) $product['quantity'] <= 0) { return ''; }
        $this->context->smarty->assign(['joobox_delivery_label' => ((int) $days === 0 ? $this->l('In stock') : $this->l('Dispatch within %s days')), 'joobox_delivery_days' => (int) $days]);
        return $this->display(__FILE__, 'views/templates/hook/delivery.tpl');
    }
    private function e($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}
