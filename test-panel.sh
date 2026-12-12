#!/bin/bash
# Codex 2026-12-12 01:27 CET: isolated panel smoke test.
set -eu
d=$(mktemp -d)
trap 'rm -rf -- "$d"' EXIT
mkdir -p "$d/web/admin" "$d/lib"
touch "$d/lib/config.inc.php" "$d/lib/app.inc.php"
cp access.php "$d/lib/isp-prosody-access.php"
cp worker.php prosody.php admin.conf.php panel-test.php "$d/web/admin/"
php -d zend.assertions=1 -d assert.exception=1 "$d/web/admin/panel-test.php"
