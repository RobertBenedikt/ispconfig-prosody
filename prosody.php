<?php
// Codex 2026-12-12 01:24 CET: scoped, authenticated ISPConfig interface.
require_once __DIR__.'/../../lib/config.inc.php';
require_once __DIR__.'/../../lib/app.inc.php';
// Codex 2026-12-12 01:57 CET. Authorize every host, scope CSRF and quota checks, generate passwords locally.
$admin=$app->auth->is_superadmin();
$app->auth->check_module_permissions($admin?'admin':'mail');
require_once __DIR__.'/../../lib/isp-prosody-access.php';
function xpFail($code=403) { http_response_code($code); exit; }
$base=$admin?'admin/prosody.php':'mail/prosody.php';
header('Cache-Control: no-store');
function xmppCall(array $q) {
    $s = @stream_socket_client('unix:///run/isp-prosody/accounts.sock',$errno,$error,2);
    if (!$s) return null;
    stream_set_timeout($s,4);
    fwrite($s,json_encode($q)."\n");
    $reply=fgets($s,1048576);
    fclose($s);
    return json_decode($reply ?: 'null',true);
}
$cs=in_array($_SESSION['s']['user']['language']??'en',['cz','cs'],true);
$t=fn($cz,$en)=>$cs?$cz:$en;
$esc=fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$token=$_SESSION['xmpp_csrf']??=bin2hex(random_bytes(32));
$post=$_SERVER['REQUEST_METHOD']==='POST';
$lock=fopen('/var/lib/isp-prosody/requests/panel.lock','c');
if (!$lock || !flock($lock,$post?LOCK_EX:LOCK_SH)) xpFail(503);
$inventory=xpRead('inventory.json');
$policy=xpRead('requests/policy.json');
if (!isset($inventory['domains']) || $policy===null) xpFail(503);
[$domains,$limit]=xpScope($app->db,$_SESSION['s']['user'],$inventory,$policy,$admin);
if (!$domains) xpFail();
if ($post) {
    if (!is_string($_POST['xp_token']??null) || !hash_equals($token,$_POST['xp_token'])) {
        http_response_code(403); exit;
    }
    $token=$_SESSION['xmpp_csrf']=bin2hex(random_bytes(32));
}
if (isset($_GET['domains'])) {
    if (!$admin) xpFail();
    require __DIR__.'/../../lib/isp-prosody-domains.php';
    return;
}
if (!$post) { flock($lock,LOCK_UN); fclose($lock); }
$domains=array_filter($domains,fn($i)=>$i['live']);
$domain=$post?($_POST['xp_domain']??null):($_GET['xp_domain']??array_key_first($domains));
if (!is_string($domain)||!isset($domains[$domain])) xpFail();
$link=$base.'?xp_domain='.rawurlencode($domain);
if ($post) {
    $q=['host'=>$domain];
    foreach(['action','user','password','confirm'] as $k) {
        $v=$_POST['xp_'.$k]??'';
        if (!is_string($v) || strlen($v)>255) exit;
        $q[$k]=$v;
    }
    if (!in_array($q['action'],['create','disable','enable','delete','password'],true)) xpFail();
    if (in_array($q['action'],['create','password'],true) && $q['password']!==($_POST['xp_repeat']??null)) $result='mismatch';
    elseif ($limit>=0 && $q['action']==='create') {
        $count=0;
        foreach ($domains as $d=>$_) {
            $list=xmppCall(['action'=>'list','host'=>$d]);
            if (($list['host']??null)!==$d || !is_array($list['users']??null)) xpFail(503);
            $count+=count($list['users']);
        }
        $result=$count>=$limit?'quota':xmppCall($q);
    } else $result=xmppCall($q);
}
// Codex 2026-12-12 01:33 CET: native ISPConfig account list and focused action forms.
$data=xmppCall(['action'=>'list','host'=>$domain]);
if (!isset($data['host'],$data['users']) || $data['host']!==$domain) {
    echo '<div class="alert alert-danger">'.$t('Prosody není dostupné.','Prosody is unavailable.').'</div>';
    return;
}
if ($post) { flock($lock,LOCK_UN); fclose($lock); }
$domain=$data['host'];
$accounts=array_column($data['users'],null,'name');
$labels=['create'=>$t('Nový účet','New account'),'password'=>$t('Změnit heslo','Change password'),
         'disable'=>$t('Zablokovat','Disable'),'enable'=>$t('Povolit','Enable'),'delete'=>$t('Smazat','Delete')];
$view=$_GET['xp_view']??'';
$name=$_GET['xp_name']??'';
if (isset($q)) {
    $view=$result==='ok'?'':$q['action'];
    $name=$q['user'];
}
if (!is_string($name)) $name='';
$allowed=fn($r)=>$r['enabled']?['password','disable']:['enable','delete'];
if ($view!=='create' && (!isset($accounts[$name]) || !in_array($view,$allowed($accounts[$name]),true))) $view='';
$url=fn($action,$user)=>$link.'&amp;xp_view='.$action.'&amp;xp_name='.rawurlencode($user);
?>
<style>
#xp-panel .xp-tools{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
#xp-panel .xp-actions{justify-content:flex-end}
#xp-panel .xp-address{overflow-wrap:anywhere;white-space:normal}
#xp-panel .xp-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;background:currentColor}
#xp-panel .xp-empty{text-align:center;padding:26px 8px}
#xp-panel .xp-buttons{margin-top:20px}
@media(max-width:680px){
 #xp-panel .xp-list thead{display:none}
 #xp-panel .xp-list tbody,#xp-panel .xp-list tr,#xp-panel .xp-list td{display:block;width:100%;text-align:left}
 #xp-panel .xp-list td{border:0;padding:5px 10px}
 #xp-panel .xp-list tr{padding:9px 0;border-bottom:1px solid #ddd}
 #xp-panel .xp-list .xp-actions{justify-content:flex-start}
 #xp-panel .input-group,#xp-panel .input-group-addon,#xp-panel .input-group input{display:block;width:100%;float:none}
 #xp-panel .input-group-addon{padding:8px;overflow-wrap:anywhere;white-space:normal;text-align:left}
}
</style>
<div id="xp-panel">
<div class="page-header"><h1><?=$view ? $labels[$view].' · XMPP' : $t('Účty XMPP','XMPP accounts')?></h1></div>
<?php if (!$view || $view==='create'): ?>
<div class="form-group"><label for="xp_domain" class="col-sm-3 control-label"><?=$t('Doména','Domain')?></label>
<div class="col-sm-9"><select id="xp_domain" class="form-control" name="xp_domain" <?php if (!$view): ?>onchange="ISPConfig.loadContent('<?=$base?>?xp_domain='+encodeURIComponent(this.value))"<?php endif; ?>>
<?php foreach ($domains as $d=>$_): ?><option <?=$domain===$d?'selected':''?> value="<?=$esc($d)?>"><?=$esc($d)?></option><?php endforeach; ?>
</select></div></div>
<?php else: ?><input type="hidden" name="xp_domain" value="<?=$esc($domain)?>"><?php endif; ?>
<input type="hidden" name="xp_token" value="<?=$token?>">
<?php if (isset($q)):
$messages=['quota'=>$t('Limit účtů byl vyčerpán.','Account quota reached.'),'mismatch'=>$t('Hesla se neshodují.','Passwords do not match.'),'ok'=>$t('Změna byla uložena.','Changes saved.'),'exists'=>$t('Účet již existuje.','Account already exists.'),
'password'=>$t('Heslo nesplňuje požadavky.','Password requirements were not met.')]; ?>
<div role="status" class="alert alert-<?=$result==='ok'?'success':'danger'?>"><?=$messages[is_string($result)?$result:'']??$t('Změnu se nepodařilo uložit. Zkontrolujte údaje a stav účtu.','Could not save. Check the details and account status.')?></div>
<?php endif; if (!$view): ?>
<div class="xp-tools">
<?php if ($admin): ?><button type="button" class="btn btn-default formbutton-default" data-load-content="admin/prosody.php?domains=1"><?=$t('Domény XMPP','XMPP domains')?></button><?php endif; ?>
<button type="button" class="btn btn-default formbutton-success" data-load-content="<?=$link?>&amp;xp_view=create"><i class="fa fa-plus" aria-hidden="true"></i> <?=$labels['create']?></button>
<button type="button" class="btn btn-default formbutton-default" data-load-content="<?=$link?>"><i class="fa fa-refresh" aria-hidden="true"></i> <?=$t('Obnovit','Refresh')?></button>
</div>
<div class="table-wrapper marginTop15">
<table class="table xp-list">
<thead class="dark form-group-sm"><tr><th>Jabber ID</th><th><?=$t('Stav','Status')?></th><th class="text-right"><?=$t('Akce','Actions')?></th></tr></thead>
<tbody>
<?php if (!$accounts): ?><tr><td class="xp-empty" colspan="3"><?=$t('Zatím tu nejsou žádné účty. První přidáte tlačítkem Nový účet.','No accounts yet. Choose New account to add one.')?></td></tr><?php endif;
foreach ($accounts as $row):
$u=$row['name'];
[$color,$status]=!$row['enabled']?['danger',$t('Blokován','Disabled')]:($row['online']?['success','Online']:['muted','Offline']); ?>
<tr><td class="xp-address"><?=$esc($u.'@'.$domain)?></td>
<td><span class="text-<?=$color?>"><span class="xp-dot"></span><?=$status?></span></td>
<td><div class="xp-tools xp-actions">
<?php foreach ($allowed($row) as $action): ?>
<button type="button" class="btn btn-default formbutton-<?=$action==='delete'?'danger':'default'?> formbutton-narrow" data-load-content="<?=$url($action,$u)?>"><?=$labels[$action]?></button>
<?php endforeach; ?></div></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php else: ?>
<input type="hidden" name="xp_action" value="<?=$view?>">
<div class="form-group">
<label class="col-sm-3 control-label" for="xp_user"><?=$view==='create'?$t('Uživatel bez domény','Username without domain'):'Jabber ID'?></label>
<div class="col-sm-9">
<?php if ($view==='create'): ?>
<div>
<input id="xp_user" class="form-control" name="xp_user" maxlength="48" autocomplete="off" value="<?=$esc($name)?>">
</div>
<span class="help-block"><?=$t('Začněte písmenem nebo číslicí. Povolené znaky','Start with a letter or digit. Allowed characters')?> &nbsp; a–z &nbsp; 0–9 &nbsp; . _ -</span>
<?php else: ?>
<input type="hidden" name="xp_user" value="<?=$esc($name)?>">
<p class="form-control-static xp-address" id="xp_user"><strong><?=$esc($name.'@'.$domain)?></strong></p>
<?php endif; ?></div></div>
<?php if ($view==='password'||$view==='create'): ?>
<div class="form-group"><label class="col-sm-3 control-label" for="xp_password"><?=$t('Nové heslo','New password')?></label>
<div class="col-sm-9"><div class="input-group"><input id="xp_password" class="form-control" name="xp_password" type="password" maxlength="128" autocomplete="new-password">
<span class="input-group-btn">
<button type="button" class="btn btn-default" id="xp_generate" onclick="const a='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_'; const p=Array.from(crypto.getRandomValues(new Uint8Array(24)),b=>a[b%64]).join(''); const f=document.getElementById('xp_password'); f.value=p;document.getElementById('xp_repeat').value=p;f.type='text';f.select()"><i class="fa fa-key"></i> <?=$t('Vygenerovat heslo','Generate password')?></button></span></div><div style="margin-top:6px">
<button type="button" class="btn btn-default formbutton-default" onclick="const f=document.getElementById('xp_password');f.type=f.type==='password'?'text':'password'"><?=$t('Zobrazit / skrýt','Show / hide')?></button></div>
<span class="help-block"><?=$t('16 až 128 tisknutelných znaků ASCII bez mezer.','16 to 128 printable ASCII characters without spaces.')?></span></div></div>
<div class="form-group"><label for="xp_repeat" class="col-sm-3 control-label"><?=$t('Potvrzení hesla','Confirm password')?></label><div class="col-sm-9"><input id="xp_repeat" class="form-control" type="password" maxlength="128" name="xp_repeat" autocomplete="new-password"></div></div>
<?php elseif ($view==='delete'): ?>
<div class="alert alert-danger"><?=$t('Smazání účtu je nevratné. Pro potvrzení opište celé Jabber ID.','Deletion is permanent. Enter the full Jabber ID to confirm.')?></div>
<div class="form-group"><label for="xp_confirm" class="col-sm-3 control-label"><?=$t('Potvrzení','Confirmation')?></label>
<div class="col-sm-9"><input id="xp_confirm" name="xp_confirm" class="form-control" autocomplete="off"></div></div>
<?php else: ?>
<p><?=$view==='disable'?$t('Uživatel bude odpojen a nebude se moci přihlásit.','The user will be disconnected and unable to sign in.'):$t('Uživatel se bude moci znovu přihlásit.','The user will be able to sign in again.')?></p>
<?php endif; ?>
<div class="xp-tools xp-actions xp-buttons">
<button type="button" class="btn btn-default formbutton-<?=in_array($view,['delete','disable'],true)?'danger':'success'?>" data-submit-form="pageForm" data-form-action="<?=$base?>"><?=$view==='create'?$t('Vytvořit účet','Create account'):$labels[$view]?></button>
<button type="button" class="btn btn-default formbutton-default" data-load-content="<?=$link?>"><?=$t('Zrušit','Cancel')?></button>
</div>
<?php endif; ?>
</div>
