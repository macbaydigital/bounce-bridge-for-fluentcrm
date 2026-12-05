#!/usr/bin/env bash
# Starts the Docker test site (if needed), installs WordPress + FluentCRM, then runs e2e.sh.
set -euo pipefail
cd "$(dirname "$0")"
docker compose -f compose.yml up -d db wordpress
until curl -s -o /dev/null http://localhost:8089/; do sleep 2; done
until docker compose -f compose.yml exec -T db mariadb-admin ping -uroot -proot --silent 2>/dev/null; do sleep 2; done
w(){ docker compose -f compose.yml run --rm -T cli "$@"; }
if ! w core is-installed 2>/dev/null; then
  w core install --url=http://localhost:8089 --title=Test --admin_user=admin --admin_password=admin --admin_email=a@example.com --skip-email
  w rewrite structure '/%postname%/' --hard
  w plugin install fluent-crm --activate
fi
# Install the real built zip, exactly what users get.
../bin/build-zip.sh >/dev/null
VERSION=$(grep -m1 '^ \* Version:' ../bounce-bridge-for-fluentcrm.php | awk '{print $3}')
w plugin install "/dist/bounce-bridge-for-fluentcrm-$VERSION.zip" --force --activate
./e2e.sh
./update.sh
./wporg.sh
