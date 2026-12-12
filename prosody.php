<?php
// Codex 2026-12-12 01:24 CET: scoped, authenticated ISPConfig interface.
require_once __DIR__.'/../../lib/config.inc.php';
require_once __DIR__.'/../../lib/app.inc.php';
$app->auth->check_module_permissions('admin');
if (!$app->auth->is_superadmin()) { http_response_code(403); exit; }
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
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['xp_action'])) {
    if (!is_string($_POST['xp_token']??null) || !hash_equals($token,$_POST['xp_token'])) {
        http_response_code(403); exit;
    }
    $token=$_SESSION['xmpp_csrf']=bin2hex(random_bytes(32));
    $q=[];
    foreach(['action','user','password','confirm'] as $k) {
        $v=$_POST['xp_'.$k]??'';
        if (!is_string($v) || strlen($v)>255) exit;
        $q[$k]=$v;
    }
    $result=xmppCall($q);
    echo $result==='ok' ? '<div class="alert alert-success">'.$t('Hotovo','Done').'</div>' :
        '<div class="alert alert-danger">'.$t('Akce se nezdařila. Zkontrolujte údaje a stav účtu.','Action failed. Check input and account status.').'</div>';
}
$data=xmppCall(['action'=>'list']);
if (!is_array($data) || !isset($data['host'],$data['users'])) { echo 'Prosody unavailable'; return; }
?>
<h2>Prosody · <?=$esc($data['host'])?></h2>
<table class="table table-striped"><thead><tr><th>Jabber ID</th><th><?=$t('Stav','Status')?></th></tr></thead><tbody>
<?php foreach($data['users'] as $row): ?>
<tr><td><?=$esc($row['name'].'@'.$data['host'])?></td><td><?=$row['enabled']?($row['online']?'Online':'Offline'):$t('Blokován','Disabled')?></td></tr>
<?php endforeach; ?>
</tbody></table>
<input type="hidden" name="xp_token" value="<?=$token?>">
<label for="xp_action"><?=$t('Akce','Action')?></label>
<select id="xp_action" name="xp_action" class="form-control">
<?php foreach(['create'=>$t('Nový účet','Create account'),'password'=>$t('Změnit heslo','Change password'),'disable'=>$t('Zablokovat','Disable'),'enable'=>$t('Povolit','Enable'),'delete'=>$t('Trvale smazat','Delete permanently')] as $k=>$label): ?>
<option value="<?=$k?>"><?=$label?></option>
<?php endforeach; ?></select>
<label for="xp_user"><?=$t('Uživatel bez domény','Username without domain')?> · a–z 0–9 . _ -</label>
<input id="xp_user" class="form-control" name="xp_user" maxlength="48" autocomplete="off">
<label for="xp_password"><?=$t('Nové heslo, 16–128 tisknutelných ASCII znaků bez mezer','New password, 16–128 printable ASCII characters without spaces')?></label>
<input id="xp_password" class="form-control" name="xp_password" type="password" maxlength="128" autocomplete="new-password">
<label for="xp_confirm"><?=$t('Pouze pro smazání zablokovaného účtu zadejte celé Jabber ID','Only for deletion of a disabled account, enter the full Jabber ID')?></label>
<input id="xp_confirm" class="form-control" name="xp_confirm" autocomplete="off">
<br><button type="button" class="btn btn-primary" onclick="ISPConfig.submitForm('pageForm','admin/prosody.php');"><?=$t('Provést','Apply')?></button>
