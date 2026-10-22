<?php
if (!defined('_PS_VERSION_')) { exit; }

/** Module-specific forms; common PortfolioAdmin CSS/helpers remain unchanged. */
class JooboxHeurekaAdmin
{
    private $module;
    private $context;
    private $service;
    private $action;
    public function __construct($module, $context, $service)
    {
        $this->module = $module; $this->context = $context; $this->service = $service;
        $this->action = $context->link->getAdminLink('AdminModules', true, [], ['configure' => $module->name]);
    }
    private function e($s) { return JooimPortfolioAdmin::escape($s); }
    private function t($s) { return $this->e($this->module->text($s)); }
    private function form() { return '<form method="post" action="'.$this->e($this->action).'"><input type="hidden" name="token" value="'.$this->e(Tools::getAdminTokenLite('AdminModules')).'">'; }
    private function field($name, $label, $value, $type = 'text', array $choices = [])
    {
        $html = '<div class="form-group"><label for="jh-'.$this->e($name).'">'.$this->t($label).'</label>';
        if ($type === 'select') {
            $html .= '<select class="form-control" name="'.$this->e($name).'" id="jh-'.$this->e($name).'">';
            foreach ($choices as $id => $text) { $html .= '<option value="'.$this->e($id).'"'.((string) $id === (string) $value ? ' selected' : '').'>'.$this->e($text).'</option>'; }
            $html .= '</select>';
        } else {
            $html .= '<input class="form-control" type="'.$type.'" id="jh-'.$this->e($name).'" name="'.$this->e($name).'" value="'.$this->e($value).'"'.($type === 'number' ? ' min="0" max="365" step="1"' : '').'>';
        }
        return $html.'</div>';
    }
    private function toggle($name, $label, array $v) { return JooimPortfolioAdmin::toggle($name, $this->module->text($label), $v[$name]); }
    private function heading($id, $label) { return '<h3 id="jh-'.$id.'">'.$this->t($label).'</h3>'; }
    private function help($label) { return '<p class="help-block">'.$this->t($label).'</p>'; }
    private function row($label, $value) { return '<dt>'.$this->t($label).'</dt><dd>'.$this->e($value).'</dd>'; }
    public function render(array $pending = [])
    {
        $config = $this->service->config(); $saved = $config->values(); $v = $saved;
        foreach (array_intersect_key($pending, $v) as $key => $value) { if (is_scalar($value)) { $v[$key] = $value; } }
        $sections = ['general' => 'General settings', 'products' => 'Products and availability', 'delivery' => 'Delivery', 'storage' => 'Export and storage', 'generation' => 'Feed generation', 'cron' => 'Cron and security', 'diagnostics' => 'Diagnostics'];
        $html = '<!--jooim-settings--><div class="jooim-heureka-settings"><nav aria-label="'.$this->t('Module sections').'"><ul class="nav nav-tabs">';
        foreach ($sections as $id => $label) { $html .= '<li><a href="#jh-'.$id.'">'.$this->t($label).'</a></li>'; }
        $html .= '</ul></nav>'.$this->form().$this->heading('general', 'General settings');
        $html .= $this->toggle('ENABLED', 'Enable Heureka XML Feed', $v).$this->help('Disabling publication preserves settings and files. It does not disable storefront delivery information.');
        $languages = []; foreach ($config->languages() as $language) { $languages[$language['id_lang']] = $language['name']; }
        foreach (['sk' => 'Enable Heureka.sk', 'cz' => 'Enable Heureka.cz'] as $market => $label) {
            $key = strtoupper($market); $html .= $this->toggle($key.'_ENABLED', $label, $v);
            $html .= $this->field($key.'_LANG', $market === 'sk' ? 'Heureka.sk language' : 'Heureka.cz language', $v[$key.'_LANG'], 'select', $languages);
        }
        $html .= $this->help('Heureka.sk requires EUR and Heureka.cz requires CZK. Activate the currency for this shop in PrestaShop.');
        $html .= $this->toggle('CRON_ENABLED', 'Enable scheduled generation', $v);
        $html .= $this->field('LEGACY_MARKET', 'Market for the original feed URL', $v['LEGACY_MARKET'], 'select', ['sk' => 'Heureka.sk', 'cz' => 'Heureka.cz']);
        $html .= $this->heading('products', 'Products and availability').$this->toggle('ONLY_STOCK', 'Export only products in stock', $v).$this->toggle('BACKORDER', 'Include products available for backorder', $v);
        $html .= $this->help('Backorders require stock-only export to be off, native ordering permission and a positive delivery estimate.');
        $html .= $this->heading('delivery', 'Delivery').$this->field('IN_STOCK_DAYS', 'Delivery days - In stock', $v['IN_STOCK_DAYS'], 'number').$this->field('OUT_STOCK_DAYS', 'Delivery days - Backorder', $v['OUT_STOCK_DAYS'], 'number');
        $html .= $this->help('Zero means in stock. An empty in-stock value omits DELIVERY_DATE. Unknown or non-orderable backorders are excluded.');
        $html .= $this->heading('storage', 'Export and storage').$this->field('EXPORT_DIR', 'XML export directory', $v['EXPORT_DIR']);
        $html .= $this->help('Use a relative directory such as heureka-feed. Direct web access to storage must be denied on Apache, Nginx or IIS.');
        $html .= '<div class="jooim-actions"><button class="btn btn-primary" name="saveHeureka" value="1">'.$this->t('Save').'</button></div></form>';
        $html .= $this->heading('generation', 'Feed generation').$this->help('Generation runs synchronously. For large catalogs use hosting cron. A failed run retains the last valid feed.');
        $html .= $this->form().'<div class="jooim-actions">';
        foreach (['sk' => 'Generate Heureka.sk feed', 'cz' => 'Generate Heureka.cz feed', 'all' => 'Generate all enabled feeds'] as $market => $label) {
            $disabled = !$this->module->active || !$saved['ENABLED'] || ($market !== 'all' && !$saved[strtoupper($market).'_ENABLED']);
            $html .= '<button class="btn btn-default" name="generateHeureka" value="'.$market.'"'.($disabled ? ' disabled' : '').'>'.$this->t($label).'</button>';
        }
        $html .= '</div></form>';
        foreach (['sk','cz'] as $market) {
            $status = $this->service->status($market); $meta = [];
            try { $meta = $this->service->storage()->info($saved, $market); } catch (Throwable $e) { }
            $url = $this->context->link->getModuleLink($this->module->name, 'feed', ['market' => $market], true, (int) $saved[strtoupper($market).'_LANG'], (int) $this->context->shop->id);
            $html .= '<h4>Heureka.'.$market.'</h4><dl class="jooim-diagnostics">';
            $html .= $this->row('Status', $this->module->text($status['status']));
            $html .= $this->row('Last successful generation', isset($meta['generated']) ? gmdate('Y-m-d H:i:s', $meta['generated']).' UTC' : $this->module->text('Never'));
            $html .= $this->row('Exported items', $meta['count'] ?? '—').$this->row('Generated filename', $meta['file'] ?? '—').$this->row('File size (bytes)', $meta['bytes'] ?? '—');
            $html .= $this->row('Duration (seconds)', $status['duration']).$this->row('Last error', $status['error'] ? $this->module->text($status['error']) : '—');
            $html .= '<dt>'.$this->t('Public feed URL').'</dt><dd><a href="'.$this->e($url).'" target="_blank" rel="noopener noreferrer">'.$this->e($url).'</a></dd></dl>';
        }
        $html .= $this->heading('cron', 'Cron and security');
        // Cron enablement belongs to the settings form, not the token rotation form.
        $html .= $this->help('Enable scheduled generation in the general settings form, save, then configure the URL in your hosting scheduler. Keep this URL private.');
        $html .= $this->form().'<button class="btn btn-default" name="rotateHeureka" value="1">'.$this->t('Regenerate cron token').'</button></form>';
        if ($saved['CRON_TOKEN'] !== '') {
            $url = $this->context->link->getModuleLink($this->module->name, 'cron', ['token' => $saved['CRON_TOKEN']], true, null, (int) $this->context->shop->id);
            $html .= '<label for="jh-cron-url">'.$this->t('Cron URL').'</label><input class="form-control" id="jh-cron-url" type="password" readonly autocomplete="off" value="'.$this->e($url).'">';
            $html .= '<button class="btn btn-default" type="button" data-jh-copy data-success="'.$this->t('Copied.').'" data-error="'.$this->t('Select and copy the URL.').'">'.$this->t('Copy cron URL').'</button><span data-jh-copy-status role="status"></span>';
        } else { $html .= $this->help('Save settings or regenerate the token to initialize cron.'); }
        $html .= $this->heading('diagnostics', 'Diagnostics').'<dl class="jooim-diagnostics">';
        try { $directory = $this->service->storage()->resolved($saved); } catch (Throwable $e) { $directory = $this->module->text('Generate a feed to initialize storage.'); }
        $html .= $this->row('Resolved storage directory', $directory).$this->row('Generation running', $this->module->text($this->service->storage()->running() ? 'Yes' : 'No'));
        $html .= $this->row('Product identifiers', 'product_id / product_id-combination_id').'</dl>';
        return $html.'</div>';
    }
}
