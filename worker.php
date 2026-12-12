<?php
// Codex 2026-12-12 01:29 CET: CLI fixture, never install in web root.
if (PHP_SAPI!=='cli') exit;
$app=(object)['db'=>null,'auth'=>new class {
    function check_module_permissions($m){if ($m!=='admin') exit(1);}
    function is_superadmin(){return true;}
}];
[$_SESSION,$_POST]=json_decode(stream_get_contents(STDIN),true);
$_SERVER['REQUEST_METHOD']='POST';
require __DIR__.'/prosody.php';
