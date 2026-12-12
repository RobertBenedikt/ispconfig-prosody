#!/bin/bash
# Codex 2026-12-12 02:02 CET. Staged upgrade from the installed single-host release.
set -euo pipefail
cd "$(dirname "$0")"
base=/var/lib/isp-prosody
root=/etc/prosody/isp-managed
i=/usr/local/ispconfig/interface
case "$1" in
prepare)
 test "$(mysql -N dbispconfig -e 'SELECT GROUP_CONCAT(server_id) FROM server')" = 1
 for path in "$i/lib/plugins/isp_prosody_limits.inc.php" "$base" "$root" "$i/web/mail/prosody.php" "$i/web/mail/lib/menu.d/prosody.menu.php" "$i/lib/isp-prosody-access.php" "$i/lib/isp-prosody-domains.php" /etc/systemd/system/isp-prosody-sync.{timer,service} /usr/local/lib/isp-prosody/sync.py; do test ! -e "$path"; done
 install -d -m750 -g ispconfig "$base"
 install -d -m700 -o ispconfig "$base/requests"
 echo '{}' | install -o ispconfig -m600 /dev/stdin "$base/requests/policy.json"
 install -d -m750 -g prosody "$root" "$root/initial"
 install -m640 -g prosody /dev/null "$root/initial/hosts.cfg.lua"
 ln -s initial "$root/current"
 install -m700 sync.py /usr/local/lib/isp-prosody/
 /usr/local/lib/isp-prosody/sync.py
 ;;
backend)
 test -s "$base/inventory.json"
 cfg=/etc/prosody/prosody.cfg.lua
 ! grep -q 'isp-managed' "$cfg" || exit 1
 cp -a "$cfg" "$root/pre030.cfg"
 cp -a /usr/local/lib/isp-prosody/mod_ispaccounts.lua "$root/pre030.lua"
 install -m644 mod_ispaccounts.lua /usr/local/lib/isp-prosody/
 echo 'Include "/etc/prosody/isp-managed/current/hosts.cfg.lua"' >>"$cfg"
 if ! systemctl restart prosody || ! runuser -u ispconfig -- python3 -S - "$(hostname -f)" < smoke.py; then
    cp -a "$root/pre030.cfg" "$cfg"
    cp -a "$root/pre030.lua" /usr/local/lib/isp-prosody/mod_ispaccounts.lua
    systemctl restart prosody; exit 1
 fi
 ;;
panel)
 test -s "$root/pre030.cfg"
 # Codex 2026-12-12 02:46 CET. Register the client limits explanation.
 install -m644 isp_prosody_limits.inc.php "$i/lib/plugins/"
 install -m644 access.php "$i/lib/isp-prosody-access.php"
 install -m644 domains.php "$i/lib/isp-prosody-domains.php"
 install -m644 prosody.php "$i/web/admin/prosody.php"
 install -m644 admin.conf.php "$i/web/admin/lib/admin.conf.php"
 install -m644 mail.php "$i/web/mail/prosody.php"
 install -m644 prosody.menu.php "$i/web/mail/lib/menu.d/"
 install -m644 isp-prosody-sync.{timer,service} /etc/systemd/system/
 systemctl daemon-reload
 systemctl enable --now isp-prosody-sync.timer
 systemctl start isp-prosody-sync.service
 ;;
*) exit 2;;
esac
