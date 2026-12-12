# Codex 2026-12-12 02:05 CET. Verify real request routing with dummy sessions, policy, DB and socket.
import json, tempfile, subprocess
from pathlib import Path
src=Path(__file__).resolve().parent
with tempfile.TemporaryDirectory() as tmp:
    root=Path(tmp)
    lib=root/'lib'
    web=root/'web/admin'
    req=root/'requests'
    for f in [lib,web,req]: f.mkdir(parents=True)
    (lib/'config.inc.php').touch()
    (lib/'app.inc.php').write_text("""<?php
    session_id('test');
    $_SESSION=['s'=>['user'=>['typ'=>'user','userid'=>7]],'xmpp_csrf'=>'fixture'];
    $_GET=[]; $_POST=[]; $_SERVER['REQUEST_METHOD']='GET';
    if ($argv[1]==='post') {
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=['xp_domain'=>$argv[2],'xp_action'=>'disable','xp_token'=>$argv[3],'xp_user'=>'demo'];
    } elseif ($argv[1]==='domains') $_GET['domains']=1;
    else $_GET['xp_domain']=$argv[2];
    register_shutdown_function(function(){echo 'STATUS '.(http_response_code()?:200);});
    $app=(object)['auth'=>new class {
        function is_superadmin(){return false;}
        function check_module_permissions($m){if ($m!=='mail') exit(2);}
    },'db'=>new class {
        function queryOneRecord($sql,$uid){return ['client_id'=>8,'limit_xmpp_user'=>4];}
        function queryAllRecords($sql){return [
        ['domain'=>'own.test','domain_id'=>3,'client_id'=>8,'active'=>'y'],
        ['domain'=>'other.test','domain_id'=>5,'client_id'=>9,'active'=>'y']];}
    }];
    """)
    inv={'primary':'admin.test','domains':{d:{'live':True} for d in ['admin.test','own.test','other.test']}}
    (root/'inventory.json').write_text(json.dumps(inv))
    policy=req/'policy.json'
    policy.write_text(json.dumps({'own.test':{'enabled':True,'delegate':'8/mail_domain:3,web_domain:3'},
                                  'other.test':{'enabled':True,'delegate':'9/mail_domain:5,web_domain:5'}}))
    def paths(n): return (src/n).read_text().replace('/var/lib/isp-prosody',tmp)
    (lib/'isp-prosody-access.php').write_text(paths('access.php'))
    page=paths('prosody.php')
    page=page[:page.index('    $s = @stream')] + """
        if ($q['host']!=='own.test') exit(3);
        if ($q['action']!=='list') {echo 'WRITE'; return 'ok';}
        return ['host'=>'own.test','users'=>[]];
    }
    """ + page[page.index('$cs=in_array'):]
    entry=web/'prosody.php'
    entry.write_text(page)
    def request(op,host,token='fixture'):
        return subprocess.check_output(['php',str(entry),op,host,token]).decode()
    assert 'own.test' in request('get','own.test')
    assert 'WRITE' in request('post','own.test')
    for d in ('other.test','admin.test','missing.test'):
        for op in ('get','post'): assert request(op,d)=='STATUS 403'
    assert request('domains','own.test')=='STATUS 403'
    assert request('post','own.test','wrong')=='STATUS 403'
    policy.write_text('{}')
    assert request('post','own.test')=='STATUS 403'
    print('Request isolation, admin guard, CSRF, revocation OK')
