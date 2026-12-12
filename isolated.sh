#!/bin/bash
# Codex 2026-12-12 01:59 CET. Test real virtual hosts with disposable data and loopback TLS.
set -euo pipefail
cd "$(dirname "$0")"
dir=$(mktemp -d /run/xpqa-XXXXXXXX)
chmod 750 "$dir"
chgrp prosody "$dir"
install -d -o prosody -m700 "$dir/data"
trap 'if [[ -n ${pid:-} ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" || true; fi; rm -rf -- "$dir"' EXIT
sed "s|/run/isp-prosody/accounts.sock|$dir/data/accounts.sock|" mod_ispaccounts.lua > "$dir/mod_ispaccounts.lua"
for name in one.test two.test; do
 openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 1 -subj "/CN=$name" -addext "subjectAltName=DNS:$name" -keyout "$dir/$name.key" -out "$dir/$name.crt" 2>/dev/null
 chgrp prosody "$dir/$name.key"; chmod 640 "$dir/$name.key"
done
sed -e "s|/usr/local/lib/isp-prosody|$dir|" -e "s|/run/prosody/prosody.pid|$dir/data/pid|" -e 's/5222/25222/' -e "s|/run/credentials/prosody.service/xmpp|$dir/one.test|g" -e 's/@HOST@/one.test/' prosody.cfg.lua.in > "$dir/server.cfg.lua"
echo "data_path = \"$dir/data\"" | cat - "$dir/server.cfg.lua" > "$dir/main.cfg.lua"
printf 'VirtualHost "two.test"\nssl = { key = "%s/two.test.key"; certificate = "%s/two.test.crt"; protocol = "tlsv1_2+"; }\n' "$dir" "$dir" > "$dir/hosts.cfg.lua"
echo "Include \"$dir/hosts.cfg.lua\"" >> "$dir/main.cfg.lua"
chmod 644 "$dir"/*.lua "$dir"/*.crt
runuser -u prosody -- prosody -F --config "$dir/main.cfg.lua" > "$dir/log" 2>&1 &
pid=$!
sleep 2
test -S "$dir/data/accounts.sock" || { tail "$dir/log"; exit 1; }
python3 - "$dir" <<'PY'
import sys,socket,json,secrets,subprocess
root=sys.argv[1]
def rpc(host,action):
 with socket.socket(socket.AF_UNIX) as s:
  s.settimeout(4); s.connect(root+'/data/accounts.sock')
  s.sendall(json.dumps(dict(host=host,action=action,user='demo',password=secrets.token_urlsafe(24))).encode()+b'\n')
  return json.loads(s.makefile('rb').readline())
assert rpc('absent.test','list')=='invalid'
for host in ('one.test','two.test'):
 assert rpc(host,'list')==dict(host=host,users={}) or not rpc(host,'list')['users']
 assert rpc(host,'create')=='ok'
 assert rpc(host,'list')['users'][0]['name']=='demo'
 subprocess.run(['openssl','s_client','-starttls','xmpp','-connect','127.0.0.1:25222','-servername',host,'-xmpphost',host,'-verify_hostname',host,'-verify_return_error','-CAfile',root+'/'+host+'.crt','-brief'],input=b'',check=True,timeout=6)
assert rpc('one.test','disable')=='ok'
assert not rpc('one.test','list')['users'][0]['enabled']
assert rpc('two.test','list')['users'][0]['enabled']
print('Two hosts, separate keys, same local part, independent disable OK')
PY
