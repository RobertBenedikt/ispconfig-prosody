#!/bin/bash
# Codex 2026-12-12 01:30 CET: revert only this add-on, retain accounts and backups.
# Codex 2026-12-12 02:06 CET. Prevent partial removal while managed domains exist.
if [[ -d /etc/prosody/isp-managed ]]; then echo "Use downgrade.sh before removing the single-host installation"; exit 1; fi
set -euo pipefail
cd "$(dirname "$0")"
web=/usr/local/ispconfig/interface/web/admin
test -f /etc/prosody/pre-ispconfig.cfg
test -f /etc/systemd/system/prosody.service.d/isp.conf
for pair in "admin.conf.php:$web/lib/admin.conf.php" "prosody.php:$web/prosody.php" "mod_ispaccounts.lua:/usr/local/lib/isp-prosody/mod_ispaccounts.lua" "renew:/etc/cron.daily/isp-prosody"; do
 dst=${pair#*:}
 if test -e "$dst"; then cmp "${pair%:*}" "$dst"; fi
done
if [[ ${1:-} == --check ]]; then echo "Plugin files match"; exit; fi
[[ ${1:-} == --restore ]] || exit 2
umask 077
backup=$(mktemp -d /var/backups/isp-prosody-restore.XXXXXXXX)
systemctl disable --now prosody
tar -czf "$backup/snapshot.tgz" -C / etc/prosody var/lib/prosody etc/systemd/system/prosody.service.d
tar -tzf "$backup/snapshot.tgz" >/dev/null
for f in "$web/lib/admin.conf.php" "$web/prosody.php" /usr/local/lib/isp-prosody/mod_ispaccounts.lua /etc/cron.daily/isp-prosody /etc/isp-prosody-tls /etc/apt/apt.conf.d/55isp-prosody /etc/systemd/system/prosody.service.d/isp.conf; do
 if test -e "$f"; then mv "$f" "$backup/"; fi
done
mv /etc/prosody/pre-ispconfig.cfg /etc/prosody/prosody.cfg.lua
systemctl daemon-reload
echo "Stopped. Data retained. Saved to $backup"
