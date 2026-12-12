<?php
// Codex 2026-12-12 01:55 CET. Expose Mail navigation only for explicitly delegated clients.
if (!defined('ISPC_WEB_PATH') || ($_SESSION['s']['user']['typ']??'')!=='user') return;
require_once ISPC_WEB_PATH.'/../lib/isp-prosody-access.php';
$xpInventory=xpRead('inventory.json');
if (isset($xpInventory['domains']) && xpScope($app->db,$_SESSION['s']['user'],$xpInventory,xpRead('requests/policy.json')??[],false)[0]) {
    $module['nav'][]=['title'=>'XMPP','open'=>1,'items'=>[['title'=>'Prosody','target'=>'content','link'=>'mail/prosody.php','html_id'=>'xp_mail_accounts']]];
}
