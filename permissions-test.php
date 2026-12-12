<?php
// Codex 2026-12-12 02:02 CET. Fail closed on missing grants, ownership changes, quota and module removal.
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/access.php';
$db=new class {
    public $id=8, $limit=4, $active=true, $mail=8;
    function queryOneRecord($sql,$uid) {return $uid===7&&$this->active?['client_id'=>$this->id,'limit_xmpp_user'=>$this->limit]:false;}
    function queryAllRecords($sql) {
        return [['domain'=>'a.test','domain_id'=>3,'client_id'=>str_contains($sql,'mail_domain')?$this->mail:8,'active'=>'y'],
                ['domain'=>'b.test','domain_id'=>5,'client_id'=>9,'active'=>'y']];
    }
};
$inventory=['primary'=>'control.test','domains'=>array_fill_keys(['control.test','a.test','b.test'],['live'=>true])];
$session=['typ'=>'user','userid'=>7];
$policy=[];
function allowedDomains(){
    global $db,$session,$inventory,$policy;
    return array_keys(xpScope($db,$session,$inventory,$policy,false)[0]);
}
assert(allowedDomains()===[]);
foreach(xpOwners($db) as $d=>$owner) $policy[$d]=['enabled'=>true,'delegate'=>$owner['binding']];
assert(allowedDomains()===['a.test']);
$db->id=9; assert(allowedDomains()===['b.test']);
$db->id=8; $db->limit=0; assert(allowedDomains()===[]);
$db->limit=-1; $db->mail=9; assert(allowedDomains()===[]);
$db->mail=8; $db->active=false; assert(allowedDomains()===[]);
$db->active=true; $policy['a.test']['enabled']=false; assert(allowedDomains()===[]);
$policy['a.test']=['enabled'=>true,'delegate'=>'8/obsolete']; assert(allowedDomains()===[]);
assert(count(xpScope($db,$session,$inventory,$policy,true)[0])===3);
echo "Permissions OK\n";
