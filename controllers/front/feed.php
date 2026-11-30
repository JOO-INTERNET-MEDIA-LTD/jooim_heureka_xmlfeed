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
        // Machine response: parent::initContent() renders storefront variables and
        // executes displayHeader hooks, which must not run before XML/JSON output.
        // Native controller init/access checks still run through the dispatcher.
        $stream = null;
        try {
            if (Tools::getValue('id_shop', null) !== null) { throw new RuntimeException('Invalid request.'); }
            $stream = (new JooboxHeurekaFeedService($this->module, $this->context))->read(Tools::getValue('market', null));
            $m = $stream['metadata'];
            $etag = '"'.$m['hash'].'"';
            header('Content-Type: application/xml; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=0, must-revalidate');
            header('ETag: '.$etag);
            header('Last-Modified: '.gmdate('D, d M Y H:i:s', $m['generated']).' GMT');
            if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); }
            else {
                header('Content-Length: '.(int) $m['bytes']);
                header('Content-Disposition: inline; filename="heureka-'.$m['market'].'.xml"');
                if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') { fpassthru($stream['handle']); }
            }
        } catch (Throwable $exception) {
            http_response_code($exception->getMessage() === 'Feed is disabled.' ? 404 : 503);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo $this->module->text('Feed temporarily unavailable.');
        } finally { if ($stream !== null && is_resource($stream['handle'])) { fclose($stream['handle']); } }
        exit;
    }
}
