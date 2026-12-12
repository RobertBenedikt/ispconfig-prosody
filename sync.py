#!/usr/bin/python3 -I
# Codex 2026-12-12 02:00 CET. Root-only certificate discovery and atomic host rollout.
import os, re, json, socket, subprocess, tempfile, shutil, fcntl, hashlib, datetime, ipaddress
from pathlib import Path
from cryptography import x509
from cryptography.hazmat.primitives import serialization as ser
BASE=Path('/var/lib/isp-prosody')
ROOT=Path('/etc/prosody/isp-managed')
LIVE=ROOT/'current'
def run(*cmd):
    return subprocess.check_output(cmd,stdin=subprocess.DEVNULL,timeout=35,stderr=subprocess.DEVNULL).decode().strip()
def valid(d):
    return len(d)<=253 and re.fullmatch(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}',d)
def local(d,ips):
    try:
        addresses={ipaddress.ip_address(x[4][0]) for x in socket.getaddrinfo(d,5222,0,socket.SOCK_STREAM)}
        return bool(addresses) and addresses<=ips
    except OSError:
        return False
def pair(d,crt,key):
    for folder in set(crt.parents)|set(key.parents):
        if folder.is_symlink() or folder.stat().st_uid or folder.stat().st_mode & 0o022: raise ValueError()
    if key.stat().st_mode & 0o007: raise ValueError()
    for p in (crt,key):
        if p.is_symlink() or p.stat().st_uid or p.stat().st_mode & 0o022 or not p.is_file(): raise ValueError()
    cert=x509.load_pem_x509_certificate(crt.read_bytes())
    private=ser.load_pem_private_key(key.read_bytes(),None)
    fmt=(ser.Encoding.DER,ser.PublicFormat.SubjectPublicKeyInfo)
    if private.public_key().public_bytes(*fmt)!=cert.public_key().public_bytes(*fmt): raise ValueError()
    run('openssl','verify','-purpose','sslserver','-verify_hostname',d,'-untrusted',str(crt),str(crt))
    expiry=cert.not_valid_after_utc.date() if hasattr(cert,'not_valid_after_utc') else cert.not_valid_after.date()
    return expiry,crt,key
def find(d,sources):
    good=[]
    for c,k in sources:
        try: good.append(pair(d,c,k))
        except (OSError,ValueError,subprocess.CalledProcessError): pass
    return max(good,key=lambda item:item[0],default=None)
def digest(folder):
    h=hashlib.sha256()
    for p in sorted(folder.iterdir()):
        h.update(p.name.encode()); h.update(p.read_bytes())
    return h.digest()
def check(host):
    run('timeout','8','openssl','s_client','-connect','127.0.0.1:5222','-servername',host,
        '-starttls','xmpp','-xmpphost',host,'-verify_hostname',host,'-verify_return_error','-brief')
def live_cert(host):
    try:
        pem=run('timeout','8','openssl','s_client','-connect','127.0.0.1:5222','-servername',host,
                '-starttls','xmpp','-xmpphost',host,'-verify_hostname',host,'-verify_return_error','-showcerts')
        cert=x509.load_pem_x509_certificate(pem[pem.index('-----BEGIN CERTIFICATE-----'):].encode())
        return (cert.not_valid_after_utc.date() if hasattr(cert,'not_valid_after_utc') else cert.not_valid_after.date(),)
    except (ValueError,subprocess.CalledProcessError): return None
def link(target):
    temp=ROOT/'next'
    temp.unlink(missing_ok=True)
    temp.symlink_to(target)
    os.replace(temp,LIVE)
def sync():
    os.umask(0o077)
    lock=open(BASE/'sync.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX)
    primary=run('hostname','-f').lower()
    cfg=Path('/etc/prosody/prosody.cfg.lua').read_text()
    if not valid(primary) or 'VirtualHost "'+primary+'"' not in cfg: raise ValueError('Primary host mismatch')
    policy=json.loads(run('runuser','-u','ispconfig','--','head','-c','131073',str(BASE/'requests/policy.json')))
    if policy==[]: policy={}
    if not isinstance(policy,dict): raise ValueError()
    if not all(isinstance(v,dict) and type(v.get('enabled')) is bool for v in policy.values()): raise ValueError()
    domains={primary:['Server']}
    for table,label in [('web_domain','Web'),('mail_domain','Mail')]:
        for d in run('mysql','-NB','dbispconfig','-e',"SELECT LOWER(domain) FROM "+table+" WHERE active='y' AND server_id=1").splitlines():
            if valid(d) and label not in domains.setdefault(d,[]): domains[d].append(label)
    sources=[]
    for p in Path('/root/.acme.sh').glob('*/fullchain.cer'):
        if p.parent.is_symlink() or p.parent.stat().st_uid or p.parent.stat().st_mode & 0o022: continue
        name=p.parent.name.removesuffix('_ecc')
        if valid(name): sources.append((p,p.parent/(name+'.key')))
    for c in Path('/var/www/clients').glob('client[0-9]*/web[0-9]*/ssl/*.crt'):
        if valid(c.stem.removesuffix('-le')):
            sources.append((c,c.with_suffix('.key')))
    custom=Path('/etc/isp-prosody-certs')
    for p in custom.glob('*.crt'):
        if valid(p.stem):
            domains.setdefault(p.stem,['Custom'])
            sources.append((p,p.with_suffix('.key')))
    ips={ipaddress.ip_address(a['local']) for i in json.loads(run('ip','-j','addr')) for a in i['addr_info'] if a['scope']=='global'}
    old={p.stem for p in LIVE.glob('*.crt')}
    for d in old: domains.setdefault(d,[])
    for stale in ROOT.glob("tmp*"):
        if stale.is_dir() and not stale.is_symlink() and stale!=LIVE.resolve(): shutil.rmtree(stale)
    stage=Path(tempfile.mkdtemp(dir=ROOT))
    inventory={'primary':primary,'domains':{}}
    config=[]
    for d,labels in domains.items():
        dns=local(d,ips)
        matches=[(c,k) for c,k in sources if k.stem in (d,d+"-le")]
        best=live_cert(d) if d==primary else find(d,matches)
        ready=bool(best and dns and labels)
        want=policy.get(d,{}).get('enabled',d in old) is True
        live=d==primary or (want and (ready or d in old))
        if live and d!=primary:
            config.append('VirtualHost "'+d+'"\nssl = { protocol = "tlsv1_2+"; certificate = "'+str(LIVE/d)+'.crt"; key = "'+str(LIVE/d)+'.key"; }\n')
            for n,ext in [(1,'.crt'),(2,'.key')]:
                dst=stage/(d+ext)
                shutil.copyfile(best[n] if best and labels else LIVE/dst.name,dst)
                shutil.chown(dst,group='prosody'); dst.chmod(0o640)
            if best and labels: pair(d,stage/(d+'.crt'),stage/(d+'.key'))
        warn=not best or (best[0]-datetime.date.today()).days<21
        if live and (warn or not dns or not labels): print('Check TLS/DNS for',d,flush=True)
        inventory['domains'][d]=dict(dns=dns,source=' + '.join(labels),ready=ready,live=live,warn=warn,
            expiry=str(best[0]) if best else '')
    conf=stage/'hosts.cfg.lua'
    conf.write_text(''.join(sorted(config)))
    shutil.chown(conf,group='prosody'); conf.chmod(0o640)
    shutil.chown(stage,group='prosody'); stage.chmod(0o750)
    if digest(stage)!=digest(LIVE):
        if not inventory['domains'][primary]['expiry']: raise RuntimeError('Primary TLS unavailable')
        previous=LIVE.resolve()
        for f in stage.glob('*.crt'):
            pair(f.stem,f,f.with_suffix('.key'))
        link(stage)
        try:
            run('systemctl','restart','prosody')
            check(primary)
            for d in {p.stem for p in stage.glob('*.crt')}: check(d)
        except Exception:
            link(previous)
            run('systemctl','restart','prosody')
            raise
        if previous.parent==ROOT: shutil.rmtree(previous)
    else: shutil.rmtree(stage)
    f=BASE/'inventory.tmp'
    f.write_text(json.dumps(inventory))
    shutil.chown(f,group='ispconfig'); f.chmod(0o640)
    os.replace(f,BASE/'inventory.json')
if __name__=='__main__': sync()
