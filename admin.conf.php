<?php
// Codex 2026-12-12 01:23 CET: add one menu entry through the ISPConfig admin hook.
if (!defined('ISPC_WEB_PATH')) exit;
if (($_SESSION['s']['user']['typ']??'')!=='admin' || (int)($_SESSION['s']['user']['userid']??0)!==1) return;
// Codex 2026-12-12 01:55 CET. Add virtual host controls to System.
$options[] = ['title'=>'XMPP', 'open'=>1, 'items'=>[[
 'title'=>'Prosody', 'link'=>'admin/prosody.php', 'target'=>'content','html_id'=>'prosody_accounts'
],['title'=>(in_array($_SESSION['s']['user']['language']??'en',['cz','cs'],true)?'Domény XMPP':'XMPP domains'),'link'=>'admin/prosody.php?domains=1','target'=>'content','html_id'=>'xp_domains']]];
