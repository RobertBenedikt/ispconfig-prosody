#!/bin/bash
# Codex 2026-12-12 02:06 CET. Preserve the single-host version before upgrading.
set -euo pipefail
umask 077
dst=$(mktemp -d /var/backups/isp-prosody-030.XXXXXXXX)
cd "$dst"
web=usr/local/ispconfig/interface/web/admin
tar -czf before.tgz -C / etc/prosody var/lib/prosody usr/local/lib/isp-prosody etc/systemd/system/prosody.service.d etc/cron.daily/isp-prosody "$web/prosody.php" "$web/lib/admin.conf.php"
tar -tzf before.tgz >/dev/null
sha256sum before.tgz > SHA256SUMS
sha256sum -c SHA256SUMS
echo "$dst"
