#!/bin/bash
# Codex 2026-12-12 01:25 CET: staged installation, fresh hosts only.
set -euo pipefail
cd "$(dirname "$0")"
web=/usr/local/ispconfig/interface/web/admin
case "${1:-}" in
backend)
 [[ $2 =~ ^[a-z0-9][a-z0-9.-]+$ && $3 =~ ^/[a-zA-Z0-9/._-]+$ && $4 =~ ^/[a-zA-Z0-9/._-]+$ ]]
 test ! -e /etc/prosody/pre-ispconfig.cfg
 test ! -e /usr/local/lib/isp-prosody
 test ! -e /etc/systemd/system/prosody.service.d/isp.conf
 openssl x509 -in "$3" -checkhost "$2" -noout | grep 'does match'
 cmp <(openssl x509 -in "$3" -pubkey -noout) <(openssl pkey -in "$4" -pubout)
 cp -a /etc/prosody/prosody.cfg.lua /etc/prosody/pre-ispconfig.cfg
 install -d /usr/local/lib/isp-prosody /etc/systemd/system/prosody.service.d
 install -m644 mod_ispaccounts.lua /usr/local/lib/isp-prosody/
 sed "s/@HOST@/$2/" prosody.cfg.lua.in >/etc/prosody/prosody.cfg.lua
 cat >/etc/systemd/system/prosody.service.d/isp.conf <<UNIT
[Service]
LoadCredential=xmpp.crt:$3
LoadCredential=xmpp.key:$4
RuntimeDirectory=isp-prosody
RuntimeDirectoryMode=0710
ExecStartPre=/usr/bin/setfacl -m u:ispconfig:--x,d:u:ispconfig:rw-,d:o::---,d:g::--- /run/isp-prosody
ExecStartPost=/usr/bin/setfacl -m u:ispconfig:rw /run/isp-prosody/accounts.sock
NoNewPrivileges=yes
PrivateTmp=yes
ProtectHome=yes
ProtectSystem=full
UNIT
 systemctl daemon-reload
 ;;
panel)
 test ! -e "$web/lib/admin.conf.php"
 test ! -e "$web/prosody.php"
 test -S /run/isp-prosody/accounts.sock
 php -l prosody.php; php -l admin.conf.php
 install -m644 prosody.php "$web/"
 install -m644 admin.conf.php "$web/lib/"
 ;;
*) exit 2;;
esac
