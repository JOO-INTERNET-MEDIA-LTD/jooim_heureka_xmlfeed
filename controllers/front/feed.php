<?php
if (!defined('_PS_VERSION_')) { exit; }
class Jooim_Heureka_XmlfeedFeedModuleFrontController extends ModuleFrontController
{
    public $display_header = false;
    public $display_footer = false;
    public $ajax = true;
    public $auth = false;
    public $ssl = true;
    public function initContent()
    {
        parent::initContent();
        try {
            $catalog = new JooboxHeurekaCatalog($this->context);
            $generator = new JooboxHeurekaGenerator($this->module, $this->context);
            $xml = $generator->generate($catalog->items($this->module->setting('DAYS')));
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: no-store');
            echo $xml;
        } catch (Throwable $exception) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Feed temporarily unavailable.';
        }
        exit;
    }
}
