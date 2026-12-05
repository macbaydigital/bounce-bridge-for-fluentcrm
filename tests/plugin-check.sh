#!/usr/bin/env bash
# Runs WordPress.org's Plugin Check against the WordPress.org build, in the Docker test site.
cd "$(dirname "$0")"
w(){ docker compose -f compose.yml run --rm -T cli "$@"; }
VERSION=$(grep -m1 '^ \* Version:' ../bounce-bridge-for-fluentcrm.php | awk '{print $3}')
../bin/build-zip.sh --wporg >/dev/null
w plugin is-installed plugin-check 2>/dev/null || w plugin install plugin-check --activate
w plugin install "/dist/bounce-bridge-for-fluentcrm-$VERSION-wporg.zip" --force --activate >/dev/null 2>&1
w plugin check bounce-bridge-for-fluentcrm --format=table
