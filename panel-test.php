<?php
// Codex 2026-12-12 01:27 CET: run against staging socket using isolated application fixtures.
if (PHP_SAPI !== 'cli') exit;
class TestAuth {
    public function check_module_permissions($m) { if($m!=='admin') throw new Exception; }
    public function is_superadmin(){return true;}
}
$app=(object)['db'=>null,'auth'=>new TestAuth];
define('ISPC_WEB_PATH',__DIR__);
$_SESSION['s']['user']=['typ'=>'admin','userid'=>1];
require __DIR__.'/admin.conf.php';
assert($options[0]['items'][0]['link']==='admin/prosody.php');
$_SESSION=['s'=>['user'=>['language'=>'cz']]];
$_SERVER['REQUEST_METHOD']='GET';
ob_start();
require __DIR__.'/prosody.php';
$page=ob_get_clean();
assert(str_contains($page,'Nový účet'));
assert(str_contains($page,'xp_token'));
echo "Menu and rendering OK\n";
assert($cs===true);
$testUser='qa'.bin2hex(random_bytes(8));
$testHost=$data['host'];
foreach (['create','disable','delete'] as $action) {
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['xp_token'=>$_SESSION['xmpp_csrf'],'xp_user'=>$testUser,'xp_action'=>$action,
           'xp_password'=>bin2hex(random_bytes(18)),'xp_confirm'=>$testUser.'@'.$testHost];
    $_POST['xp_domain']=$testHost; $_POST['xp_repeat']=$_POST['xp_password'];
    $before=$_POST['xp_token'];
    // PHP declares named functions unconditionally. Repeat requests using a fresh worker.
    $proc=proc_open([PHP_BINARY,__DIR__.'/worker.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode([$_SESSION,$_POST]));
    fclose($pipes[0]);
    $reply=stream_get_contents($pipes[1]);
    fclose($pipes[1]); fclose($pipes[2]);
    assert(proc_close($proc)===0);
    assert(str_contains($reply,'alert-success'));
    assert(str_contains($reply,$testUser)===($action!=='delete'));
    assert(!str_contains($reply,$before));
}
echo "POST create, block, delete, token rotation OK\n";
