#!/usr/bin/env bash
# The WordPress.org build has no updater: it must still work fully.
cd "$(dirname "$0")"
w(){ docker compose -f compose.yml run --rm -T cli "$@" 2>/dev/null; }
PASS=0; FAIL=0
chk(){ if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "ok   $1"; else FAIL=$((FAIL+1)); echo "FAIL $1  (expected '$3' got '$2')"; fi; }
VERSION=$(grep -m1 '^ \* Version:' ../bounce-bridge-for-fluentcrm.php | awk '{print $3}')
../bin/build-zip.sh --wporg >/dev/null
ZIP="../dist/bounce-bridge-for-fluentcrm-$VERSION-wporg.zip"

chk "wporg zip has no updater file" "$(unzip -l "$ZIP" | grep -c class-updater)" "0"
chk "wporg zip has readme.txt" "$(unzip -l "$ZIP" | grep -c 'bounce-bridge-for-fluentcrm/readme.txt')" "1"
chk "readme.txt stable tag matches version" "$(unzip -p "$ZIP" bounce-bridge-for-fluentcrm/readme.txt | grep -m1 '^Stable tag:' | awk '{print $3}')" "$VERSION"
chk "no forgejo update code in zip" "$(unzip -p "$ZIP" 'bounce-bridge-for-fluentcrm/includes/*' | grep -c 'api/v1/repos')" "0"

w plugin install "/dist/bounce-bridge-for-fluentcrm-$VERSION-wporg.zip" --force --activate >/dev/null
chk "wporg build activates" "$(w plugin get bounce-bridge-for-fluentcrm --field=status)" "active"
chk "updater class absent" "$(w eval 'echo class_exists("BBFC_Updater")?"present":"absent";')" "absent"
chk "plugin still boots (settings class)" "$(w eval 'echo class_exists("BBFC_Settings")?"ok":"missing";')" "ok"

rm -f cj.txt
curl -s -c cj.txt -b cj.txt -o /dev/null -d "log=admin&pwd=admin&wp-submit=Log+In&testcookie=1" -H "Cookie: wordpress_test_cookie=WP%20Cookie%20check" http://localhost:8089/wp-login.php
curl -s -b cj.txt -o s.html "http://localhost:8089/wp-admin/options-general.php?page=bounce-bridge&tab=settings"
chk "settings page renders" "$(grep -c 'Watched sending domains' s.html)" "1"
chk "  ...no updater controls" "$(grep -c 'Check for updates now\|Plugin updates' s.html)" "0"
chk "  ...no PHP notices" "$(grep -ci 'Warning:\|Fatal error\|Notice:' s.html)" "0"
rm -f cj.txt s.html

echo "-- full webhook suite against the wporg build --"
./e2e.sh | grep -i "fail\|passed"

w plugin install "/dist/bounce-bridge-for-fluentcrm-$VERSION.zip" --force --activate >/dev/null
echo "wporg: passed=$PASS failed=$FAIL"
[ "$FAIL" = 0 ]
