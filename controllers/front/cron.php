<?php
if (!defined('_PS_VERSION_')) { exit; }
class Jooim_Heureka_XmlfeedCronModuleFrontController extends ModuleFrontController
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
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        try {
            if (Tools::getValue('id_shop', null) !== null) { throw new RuntimeException('Invalid request.'); }
            $result = (new JooboxHeurekaFeedService($this->module, $this->context))->run(null, true, Tools::getValue('token', null));
            if (array_filter($result, static function ($s) { return $s['status'] !== 'Ready'; })) { http_response_code(503); }
            foreach ($result as &$status) { $status['status'] = $this->module->text($status['status']); $status['error'] = $status['error'] ? $this->module->text($status['error']) : ''; }
            unset($status);
            echo json_encode(['feeds' => $result]);
        } catch (Throwable $e) {
            http_response_code($e->getMessage() === 'Generation is already running.' ? 409 : 403);
            echo json_encode(['error' => $this->module->text('Cron request could not be completed.')]);
        }
        exit;
    }
}
