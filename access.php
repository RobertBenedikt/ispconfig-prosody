<?php
// Codex 2026-12-12 01:55 CET. Revalidate domain ownership and explicit delegation on every request.
function xpOwners($db) {
    $owners=[];
    foreach (['web_domain','mail_domain'] as $table) {
        $rows=$db->queryAllRecords("SELECT d.domain,d.domain_id,d.active,g.client_id FROM $table d LEFT JOIN sys_group g ON d.sys_groupid=g.groupid WHERE d.server_id=1");
        if (!is_array($rows) || !$rows) return [];
        foreach ($rows as $r) {
            $d=strtolower($r['domain']);
            $owners[$d]['clients'][(int)$r['client_id']]=true;
            if ($r['active']==='y') $owners[$d]['ids'][]=$table.':'.(int)$r['domain_id'];
        }
    }
    $out=[];
    foreach ($owners as $d=>$owner) {
        if (count($owner['clients'])!==1 || empty($owner['ids'])) continue;
        $id=(int)array_key_first($owner['clients']);
        if ($id<=0) continue;
        sort($owner['ids']);
        $out[$d]=['id'=>$id,'binding'=>$id.'/'.implode(',',$owner['ids'])];
    }
    return $out;
}
function xpScope($db,$session,$inventory,$policy,$admin) {
    $domains=$inventory['domains'];
    if ($admin) return [$domains,-1];
    $uid=(int)($session['userid']??0);
    if (!$uid || ($session['typ']??'')!=='user') return [[],0];
    $client=$db->queryOneRecord("SELECT c.client_id,c.limit_xmpp_user FROM sys_user u JOIN client c ON u.client_id=c.client_id WHERE u.userid=? AND u.active=1 AND u.typ='user' AND FIND_IN_SET('mail',u.modules)>0 AND c.locked='n' AND c.canceled='n'",$uid);
    if (!$client || (int)$client['limit_xmpp_user']===0) return [[],0];
    $owners=xpOwners($db);
    $out=[];
    foreach ($domains as $d=>$info) {
        if ($d===$inventory['primary'] || !$info['live'] || empty($policy[$d]['enabled'])) continue;
        if (isset($owners[$d]) && $owners[$d]['id']===(int)$client['client_id']
            && ($policy[$d]['delegate']??null)===$owners[$d]['binding']) $out[$d]=$info;
    }
    return [$out,(int)$client['limit_xmpp_user']];
}
function xpRead($file) {
    $v=json_decode(@file_get_contents('/var/lib/isp-prosody/'.$file)?:'null',true);
    return is_array($v)?$v:null;
}
