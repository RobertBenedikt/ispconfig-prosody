<?php
// Codex 2026-12-12 02:45 CET. Explain single-server Prosody without changing native service flags or form data.
class isp_prosody_limits {
    public function onLoad() {
        global $app;
        $app->plugin->registerEvent('client:client:on_after_onShowEnd', __CLASS__, 'render');
    }

    public function render($event, $page) {
        global $app;
        if (!$app->auth->is_superadmin()) return;
        $path = '/var/lib/isp-prosody/inventory.json';
        $inventory = json_decode(@file_get_contents($path) ?: 'null', true);
        $host = $inventory['primary'] ?? '';
        if (!is_string($host) || !isset($inventory['domains'][$host])) return;
        $options = trim((string)$app->tpl->getVar('xmpp_servers'));
        if ($options !== '') return;
        $cz = in_array($_SESSION['s']['user']['language'] ?? 'en', ['cz', 'cs'], true);
        $title = $cz ? 'Server XMPP' : 'XMPP server';
        $pathText = $cz ? 'Systém → XMPP → Domény XMPP' : 'System → XMPP → XMPP domains';
        $note = $cz
            ? 'Správu klientem povolíte pro každou doménu zvlášť v části'
            : 'Grant client access separately for each domain under';
        $limit = $cz
            ? 'Prosody používá pouze limit počtu účtů. Hodnota 0 zakáže správu klientem, −1 znamená bez omezení.'
            : 'Prosody uses only the account limit. Set 0 to deny client access or −1 for unlimited accounts.';
        $safe = htmlspecialchars($host, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $app->tpl->setVar('limit_xmpp_user_txt', $cz ? 'Maximální počet účtů XMPP' : 'Maximum XMPP accounts');
        $app->tpl->setVar('xmpp_servers_txt', <<<HTML
<style>
#collapseXMPP label[for="xmpp_servers"]{width:100%;text-align:left;cursor:default}
#collapseXMPP label[for="xmpp_servers"] + div{display:none!important}
#collapseXMPP .xp-note{display:block;font-weight:normal;line-height:1.55;overflow-wrap:anywhere}
</style>
<span class="xp-note"><strong>$title · $safe (Prosody)</strong><br>$note <strong>$pathText</strong>.<br>$limit</span>
HTML);
    }
}
