<?php
// Codex 2026-12-12 01:56 CET. Explicit domain activation and revocable owner permissions.
if (!defined('ISPC_WEB_PATH') || !$admin) exit;
// Codex 2026-12-12 02:14 CET. Localize certificate dates only at display time.
$expiryText = static function ($iso) use ($t) {
    if (!$iso) return $t('Chybí','Missing');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
    return $date && $date->format('Y-m-d') === $iso ? $t($date->format('d.m.Y'), $iso) : $iso;
};
$owners=xpOwners($app->db);
$primary=$inventory['primary'];
if ($post) {
    $id=$_POST['xp_target']??'';
    if (!is_string($id) || !isset($domains[$id]) || $id===$primary) xpFail();
    $change=$_POST['xp_change']??'';
    $entry=$policy[$id]??[];
    if ($change==='start' && $domains[$id]['ready']) $entry=['enabled'=>true];
    elseif ($change==='stop' || $change==='cancel') $entry=['enabled'=>false];
    elseif ($change==='grant' && $domains[$id]['live'] && !empty($entry['enabled']) && isset($owners[$id])
        && ($_POST['xp_binding']??'')===$owners[$id]['binding']) $entry['delegate']=$owners[$id]['binding'];
    elseif ($change==='revoke') unset($entry['delegate']);
    else xpFail();
    $policy[$id]=$entry;
    $dest='/var/lib/isp-prosody/requests/policy.json';
    $temp=$dest.'.'.bin2hex(random_bytes(6));
    $json=json_encode($policy,JSON_THROW_ON_ERROR);
    if (file_put_contents($temp,$json)!==strlen($json) || !rename($temp,$dest)) xpFail(503);
    echo '<div class="alert alert-success">'.$t('Nastavení uloženo.','Settings saved.').'</div>';
}
?>
<div class="page-header"><h1><?=$t('Domény XMPP','XMPP domains')?></h1></div>
<p><?=$t('Aktivace a vypnutí proběhnou během několika minut. Restart Prosody krátce odpojí klienty. Účty zůstanou uložené.','Changes take a few minutes. Restarting Prosody briefly disconnects clients. Accounts are retained.')?></p>
<p><?=$t('Správa vlastníkem umožní zákazníkovi měnit i mazat všechny účty dané domény. Platí také zákaznický limit XMPP.','Delegation lets the owner edit and delete all accounts on that domain. The client XMPP limit also applies.')?></p>
<input type="hidden" name="xp_token" value="<?=$token?>">
<input type="hidden" id="xp_target" name="xp_target">
<input type="hidden" id="xp_binding" name="xp_binding">
<input type="hidden" id="xp_change" name="xp_change">
<button type="button" class="btn btn-default formbutton-default" data-load-content="admin/prosody.php?domains=1"><?=$t('Obnovit','Refresh')?></button>
<button type="button" class="btn btn-default formbutton-default" data-load-content="admin/prosody.php"><?=$t('Účty','Accounts')?></button>
<style>@media(max-width:767px){#xp-domains td[data-label]::before{content:attr(data-label) " · ";font-weight:bold}}</style><div id="xp-domains" class="table-wrapper marginTop15" style="overflow-x:auto"><table class="table"><thead class="dark form-group-sm"><tr>
<th><?=$t('Doména','Domain')?></th><th>DNS</th><th>TLS</th><th>XMPP</th><th><?=$t('Správa zákazníkem','Client access')?></th></tr></thead><tbody>
<?php foreach ($domains as $d=>$info):
$live=$info['live']; $want=$d===$primary||!empty($policy[$d]['enabled']);
$grant=$policy[$d]['delegate']??'';
$owner=$owners[$d]??null;
$button=function($action,$label) use ($esc,$d,$owner) { ?>
<button type="button" data-domain="<?=$esc($d)?>" data-binding="<?=$esc($owner['binding']??'')?>" data-change="<?=$action?>" class="btn btn-default formbutton-default formbutton-narrow"
onclick="for(const k of ['target','binding','change'])document.getElementById('xp_'+k).value=this.dataset[k==='target'?'domain':k];ISPConfig.submitForm('pageForm','admin/prosody.php?domains=1')"><?=$label?></button>
<?php }; ?>
<tr><td><strong><?=$esc($d)?></strong><br><small><?=$esc($info['source'])?></small></td>
<td data-label="DNS"><?=$info['dns']?'OK':$t('Prověřit','Check')?></td>
<td data-label="TLS" class="<?=$info['warn']?'text-danger':''?>"><?=$esc($expiryText($info['expiry']))?><?=$info['warn']?' ⚠':''?></td>
<td data-label="XMPP"><?=$live?$t('Aktivní','Active'):$t('Neaktivní','Inactive')?><br>
<?php if ($d===$primary) echo $t('Hlavní','Primary');
elseif ($want!==$live) { echo $t('Čeká na změnu','Pending'); if ($want) $button('cancel',$t('Zrušit','Cancel')); }
elseif ($live) $button('stop',$t('Vypnout','Disable'));
elseif ($info['ready']) $button('start',$t('Zapnout','Enable')); ?></td>
<td data-label="<?=$t('Správa','Access')?>"><?php if ($d!==$primary && $live && $want && $owner): ?>
<?=$t('Zákazník','Client')?> #<?=$owner['id']?><br>
<?php if ($grant===$owner['binding']) $button('revoke',$t('Odebrat přístup','Revoke'));
// Codex 2026-12-12 02:40 CET. Name the client in both delegation labels.
else $button('grant',$t('Povolit správu klientem','Allow client management'));
elseif ($grant): $button('revoke',$t('Odebrat přístup','Revoke'));
else: ?>—<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
