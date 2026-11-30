<?php
if (!defined('_PS_VERSION_')) { exit; }
require_once __DIR__.'/JooboxHeurekaShippingAdmin.php';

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
    private function form($id = '') { return '<form id="'.$this->e($id).'" method="post" action="'.$this->e($this->action).'"><input type="hidden" name="token" value="'.$this->e(Tools::getAdminTokenLite('AdminModules')).'"><input type="hidden" name="active_tab" value="'.$this->e($this->activeTab()).'">'; }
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
    private function activeTab()
    {
        $tab = Tools::getValue('active_tab', 'general');
        return in_array($tab, ['general','products','export','cron'], true) ? $tab : 'general';
    }
    private function panel($id) { return '<section class="jh-tab-panel" role="tabpanel" id="jh-panel-'.$id.'" aria-labelledby="jh-tab-'.$id.'" data-jh-panel="'.$id.'"'.($id !== $this->activeTab() ? ' hidden' : '').'>'; }
    private function marketBlock($market, array $values)
    {
        return '<div data-jh-market="'.$market.'"'.(!$values[strtoupper($market).'_ENABLED'] ? ' hidden' : '').'>';
    }
    public function render(array $pending = [])
    {
        $config = $this->service->config(); $saved = $config->values(); $v = $saved;
        $quality=new JooboxHeurekaQualityAdmin($this->module,$this->context,$this->service);
        foreach (array_intersect_key($pending, $v) as $key => $value) { if (is_scalar($value)) { $v[$key] = $value; } }
        $tabs = ['general'=>'General settings','products'=>'Products and availability','export'=>'Export and storage','cron'=>'Cron and security'];
        $html = '<!--jooim-settings--><div class="jooim-heureka-settings" data-jh-settings data-active-tab="'.$this->e($this->activeTab()).'">';
        $html .= '<div class="jh-tabs" role="tablist" aria-label="'.$this->t('Module sections').'">';
        foreach ($tabs as $id=>$label) {
            $selected = $id === $this->activeTab();
            $url = $this->action . (strpos($this->action, '?') === false ? '?' : '&') . 'active_tab=' . rawurlencode($id);
            $html .= '<a role="tab" id="jh-tab-'.$id.'" data-jh-tab="'.$id.'" aria-controls="jh-panel-'.$id.'" aria-selected="'.($selected ? 'true' : 'false').'" tabindex="0" href="'.$this->e($url).'">'.$this->t($label).'</a>';
        }
        $html .= '</div>'.$this->form('jh-settings-form').$this->panel('general');
        $html .= $this->heading('general','General settings').$this->toggle('ENABLED','Enable Heureka XML Feed',$v);
        $html .= $this->help('Disabling publication preserves settings and files. It does not disable storefront delivery information.');
        $languages = []; foreach ($config->languages() as $language) { $languages[$language['id_lang']] = $language['name']; }
        $html .= '<div class="jh-grid">';
        foreach (['sk'=>'Enable Heureka.sk','cz'=>'Enable Heureka.cz'] as $market=>$label) {
            $key = strtoupper($market);
            $html .= '<div class="jh-card"><h4>Heureka.'.$market.'</h4>'.$this->toggle($key.'_ENABLED',$label,$v);
            $html .= $this->marketBlock($market,$v).$this->field($key.'_LANG',$market === 'sk' ? 'Heureka.sk language' : 'Heureka.cz language',$v[$key.'_LANG'],'select',$languages).'</div></div>';
        }
        $html .= '</div>'.$this->help('Heureka.sk requires EUR and Heureka.cz requires CZK. Activate the currency for this shop in PrestaShop.');
        $html .= '<div data-jh-legacy'.((int) $v['SK_ENABLED'] + (int) $v['CZ_ENABLED'] < 2 ? ' hidden' : '').'>'.$this->field('LEGACY_MARKET','Market for the original feed URL',$v['LEGACY_MARKET'],'select',['sk'=>'Heureka.sk','cz'=>'Heureka.cz']).'</div></section>';
        $html .= $this->panel('products').$this->heading('products','Products and availability');
        $html .= $this->toggle('ONLY_STOCK','Export only products in stock',$v).$this->toggle('BACKORDER','Include products available for backorder',$v);
        $html .= $this->help('Backorders require stock-only export to be off, native ordering permission and a positive delivery estimate.');
        $html .= '<div class="jh-card"><h4>'.$this->t('Delivery').'</h4><div class="jh-grid">';
        $html .= $this->field('IN_STOCK_DAYS','Delivery days - In stock',$v['IN_STOCK_DAYS'],'number').$this->field('OUT_STOCK_DAYS','Delivery days - Backorder',$v['OUT_STOCK_DAYS'],'number');
        $html .= '</div>'.$this->help('Zero means in stock. An empty in-stock value omits DELIVERY_DATE. Unknown or non-orderable backorders are excluded.').'</div>'.(new JooboxHeurekaShippingAdmin($this->module,$this->context))->settings($v).$quality->settings($v).'</section>';
        $html .= $this->panel('export').$this->heading('storage','Export and storage');
        $html .= $this->field('EXPORT_DIR','XML export directory',$v['EXPORT_DIR']);
        $html .= $this->help('Use a relative directory such as jooimxml/jooim_heureka_xmlfeed. Direct web access to storage must be denied on Apache, Nginx or IIS.');
        $html .= '<dl class="jooim-diagnostics">';
        try { $directory = $this->service->storage()->resolved($saved); } catch (Throwable $e) { $directory = $this->module->text('Generate a feed to initialize storage.'); }
        $html .= $this->row('Resolved storage directory',$directory).$this->row('Generation running',$this->module->text($this->service->storage()->running() ? 'Yes' : 'No')).'</dl>';
        $html .= $this->heading('generation','Feed generation').$this->help('Generation runs synchronously. For large catalogs use hosting cron. A failed run retains the last valid feed.');
        $html .= '<div class="jh-generation-actions">';
        foreach (['sk'=>'Generate Heureka.sk feed','cz'=>'Generate Heureka.cz feed','all'=>'Generate all enabled feeds'] as $market=>$label) {
            $disabled = !$this->module->active || !$saved['ENABLED'] || ($market !== 'all' && !$saved[strtoupper($market).'_ENABLED']);
            $html .= ($market !== 'all' ? $this->marketBlock($market,$v) : '').'<button type="submit" form="jh-generate-form" class="btn btn-default" name="generateHeureka" value="'.$market.'"'.($disabled ? ' disabled' : '').'>'.$this->t($label).'</button>'.($market !== 'all' ? '</div>' : '');
        }
        $html .= '</div><div class="jh-market-results">';
        foreach (['sk','cz'] as $market) {
            $status = $this->service->status($market); $meta = [];
            try { $meta = $this->service->storage()->info($saved,$market); } catch (Throwable $e) { }
            $url = $this->context->link->getModuleLink($this->module->name,'feed',['market'=>$market],true,(int) $saved[strtoupper($market).'_LANG'],(int) $this->context->shop->id);
            $html .= $this->marketBlock($market,$v).'<div class="jh-card"><h4>Heureka.'.$market.'</h4><div class="jh-public-url"><label for="jh-feed-'.$market.'">'.$this->t('Public feed URL').'</label><div class="jh-url-control"><input class="form-control" type="text" readonly id="jh-feed-'.$market.'" value="'.$this->e($url).'"><button type="button" class="btn btn-default" data-jh-copy="jh-feed-'.$market.'" aria-label="'.$this->t('Public feed URL').'" title="'.$this->t('Public feed URL').'" data-success="'.$this->t('Copied.').'" data-error="'.$this->t('Select and copy the URL.').'"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><rect x="8" y="8" width="12" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg></button></div><span data-jh-copy-status role="status"></span></div><dl class="jooim-diagnostics">';
            $html .= $this->row('Status',$this->module->text($status['status']));
            $html .= $this->row('Last successful generation',isset($meta['generated']) ? gmdate('Y-m-d H:i:s',$meta['generated']).' UTC' : $this->module->text('Never'));
            $html .= $this->row('Exported items',$meta['count'] ?? '—').$this->row('Generated filename',$meta['file'] ?? '—').$this->row('File size (bytes)',$meta['bytes'] ?? '—');
            $html .= $this->row('Duration (seconds)',$status['duration']).$this->row('Last error',$status['error'] ? $this->module->text($status['error']) : '—');
            $html .= $quality->summary($meta);
            $html.='</dl><div class="jh-generation-actions"><button class="btn btn-default" type="submit" form="jh-quality-form" name="qualityAction" value="excluded:'.$market.'">'.$this->t('Download excluded products CSV').'</button><button class="btn btn-default" type="submit" form="jh-quality-form" name="qualityAction" value="report:'.$market.'">'.$this->t('Export diagnostic CSV').'</button></div><dl>';
            $html .= '</dl></div></div>';
        }
        $html .= '</div><dl class="jooim-diagnostics">'.$this->row('Product identifiers','product_id / product_id-combination_id').'</dl>'.$quality->management($v).'</section>';
        $html .= $this->panel('cron').$this->heading('cron','Cron and security').$this->toggle('CRON_ENABLED','Enable scheduled generation',$v);
        $html .= $this->help('Enable scheduled generation, save, then configure the URL in your hosting scheduler. Keep this URL private.');
        if ($saved['CRON_TOKEN'] !== '') {
            $url = $this->context->link->getModuleLink($this->module->name,'cron',['token'=>$saved['CRON_TOKEN']],true,null,(int) $this->context->shop->id);
            $html .= '<label for="jh-cron-url">'.$this->t('Cron URL').'</label><input class="form-control" id="jh-cron-url" type="password" readonly autocomplete="off" value="'.$this->e($url).'">';
            $html .= '<button class="btn btn-default" type="button" data-jh-copy="jh-cron-url" data-success="'.$this->t('Copied.').'" data-error="'.$this->t('Select and copy the URL.').'">'.$this->t('Copy cron URL').'</button><span data-jh-copy-status role="status"></span>';
        } else { $html .= $this->help('Save settings or regenerate the token to initialize cron.'); }
        $html .= '<div class="jh-generation-actions"><button type="submit" form="jh-rotate-form" class="btn btn-default" name="rotateHeureka" value="1">'.$this->t('Regenerate cron token').'</button></div></section>';
        $html .= '<div class="jooim-actions"><button class="btn btn-primary" type="submit" name="saveHeureka" value="1">'.$this->t('Save').'</button></div></form>';
        $qualityForm=str_replace('method="post"','method="post" enctype="multipart/form-data"',$this->form('jh-quality-form'));
        return $html.$this->form('jh-generate-form').'</form>'.$this->form('jh-rotate-form').'</form>'.$qualityForm.'</form>'.str_replace('method="post"','method="post" enctype="multipart/form-data"',$this->form('jh-content-form')).'</form></div>';
    }
}
