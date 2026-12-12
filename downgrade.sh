#!/bin/bash
# Codex 2026-12-12 02:03 CET. Restore previous panel and daemon files without replacing user data.
set -euo pipefail
cd "$(dirname "$0")"
backup=$(realpath "$1")
test -f "$backup/before.tgz"
(cd "$backup"; sha256sum -c SHA256SUMS)
i=usr/local/ispconfig/interface
for f in etc/prosody/prosody.cfg.lua usr/local/lib/isp-prosody/mod_ispaccounts.lua "$i/web/admin/prosody.php" "$i/web/admin/lib/admin.conf.php"; do
 tar -tzf "$backup/before.tgz" "$f" >/dev/null
done
if [[ ${2:-} == --check ]]; then echo "Rollback archive OK"; exit; fi
[[ ${2:-} == --restore ]] || exit 2
umask 077
dst=$(mktemp -d /var/backups/isp-prosody-downgrade.XXXXXXXX)
systemctl disable --now isp-prosody-sync.timer
while [[ $(systemctl show -p ActiveState --value isp-prosody-sync.service) =~ ^(active|activating)$ ]]; do sleep 2; done
systemctl stop prosody
tar -czf "$dst/latest.tgz" -C / etc/prosody var/lib/prosody var/lib/isp-prosody usr/local/lib/isp-prosody "$i/web/admin/prosody.php" "$i/web/admin/lib/admin.conf.php"
tar -tzf "$dst/latest.tgz" >/dev/null
# Codex 2026-12-12 02:46 CET. Remove the limits hook on downgrade.
for f in "/$i/lib/plugins/isp_prosody_limits.inc.php" /etc/systemd/system/isp-prosody-sync.{timer,service} /usr/local/lib/isp-prosody/sync.py "/$i/web/mail/prosody.php" "/$i/web/mail/lib/menu.d/prosody.menu.php" "/$i/lib/isp-prosody-access.php" "/$i/lib/isp-prosody-domains.php" /var/lib/isp-prosody /etc/prosody/isp-managed; do
 if [[ -e "$f" ]]; then mv "$f" "$dst/"; fi
done
tar -xzf "$backup/before.tgz" -C / etc/prosody/prosody.cfg.lua usr/local/lib/isp-prosody/mod_ispaccounts.lua "$i/web/admin/prosody.php" "$i/web/admin/lib/admin.conf.php"
systemctl daemon-reload
systemctl start prosody
echo "Current backup: $dst"
