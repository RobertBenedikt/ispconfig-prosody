#!/bin/bash
# Codex 2026-12-12 01:28 CET: explicit separate activation after loopback testing.
set -euo pipefail
cd "$(dirname "$0")"
test ! -e /etc/isp-prosody-tls
test ! -e /etc/cron.daily/isp-prosody
test ! -e /etc/apt/apt.conf.d/55isp-prosody
cfg=/etc/prosody/prosody.cfg.lua
unit=/etc/systemd/system/prosody.service.d/isp.conf
host=$(awk -F '"' '/^VirtualHost /{print $2}' "$cfg")
[[ $host =~ ^[a-z0-9][a-z0-9.-]+$ ]]
cert=$(sed -n 's/^LoadCredential=xmpp.crt://p' "$unit")
key=$(sed -n 's/^LoadCredential=xmpp.key://p' "$unit")
printf 'HOST=%q\nCERT=%q\nKEY=%q\n' "$host" "$cert" "$key" > /etc/isp-prosody-tls
install -m755 renew /etc/cron.daily/isp-prosody
/etc/cron.daily/isp-prosody
echo 'Unattended-Upgrade::Origins-Pattern { "origin=Prosody,site=packages.prosody.im,codename=noble"; };' >/etc/apt/apt.conf.d/55isp-prosody
cp -a "$cfg" /etc/prosody/loopback.cfg
sed -i 's/^interfaces = .*/interfaces = { "0.0.0.0"; "::" }/' "$cfg"
systemctl enable prosody
systemctl restart prosody
