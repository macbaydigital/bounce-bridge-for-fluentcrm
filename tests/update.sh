#!/usr/bin/env bash
# Updater tests: a mock GitHub release API is served from inside the test WordPress.
cd "$(dirname "$0")"
w(){ docker compose -f compose.yml run --rm -T cli "$@" 2>/dev/null; }
wx(){ docker compose -f compose.yml exec -T wordpress "$@"; }
PASS=0; FAIL=0
chk(){ if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "ok   $1"; else FAIL=$((FAIL+1)); echo "FAIL $1  (expected '$3' got '$2')"; fi; }
ROOT=$(cd .. && pwd); TMP="$ROOT/tests/.tmp"; rm -rf "$TMP"; mkdir -p "$TMP"
CUR=$(grep -m1 '^ \* Version:' ../bounce-bridge-for-fluentcrm.php | awk '{print $3}')
MOCK=http://wordpress/mock

# Build fake newer releases from the current source: folder = top-level directory name inside the zip.
mkzip(){ # version folder outfile
  local d="$TMP/stage-$1-$2"; rm -rf "$d"; mkdir -p "$d/$2"
  (cd "$ROOT" && cp -R bounce-bridge-for-fluentcrm.php uninstall.php LICENSE includes "$d/$2/")
  perl -pi -e "s/Version:(\s+)\Q$CUR\E/Version:\${1}$1/; s/'BBFC_VERSION', '\Q$CUR\E'/'BBFC_VERSION', '$1'/" "$d/$2/bounce-bridge-for-fluentcrm.php"
  (cd "$d" && zip -qr "$3" "$2")
}
mkzip 9.9.9 bounce-bridge-for-fluentcrm "$TMP/bounce-bridge-for-fluentcrm-9.9.9.zip"
mkzip 9.9.8 bounce-bridge-for-fluentcrm-main "$TMP/zipball-9.9.8.zip"

cat > "$TMP/bbfc-mock.php" <<PHP
<?php
add_filter('bbfc_update_api_url', function(){ return '$MOCK/releases-latest.json'; });
add_filter('http_request_host_is_external', '__return_true');
add_filter('http_request_args', function(\$a){ \$a['reject_unsafe_urls'] = false; return \$a; });
PHP
wx mkdir -p /var/www/html/mock /var/www/html/wp-content/mu-plugins
docker compose -f compose.yml cp "$TMP/bbfc-mock.php" wordpress:/var/www/html/wp-content/mu-plugins/bbfc-mock.php 2>/dev/null
docker compose -f compose.yml cp "$TMP/bounce-bridge-for-fluentcrm-9.9.9.zip" wordpress:/var/www/html/mock/bounce-bridge-for-fluentcrm-9.9.9.zip >/dev/null 2>&1
docker compose -f compose.yml cp "$TMP/zipball-9.9.8.zip" wordpress:/var/www/html/mock/zipball-9.9.8.zip >/dev/null 2>&1
wx chmod -R a+rX /var/www/html/mock

setjson(){ printf '%s' "$1" > "$TMP/r.json"; docker compose -f compose.yml cp "$TMP/r.json" wordpress:/var/www/html/mock/releases-latest.json >/dev/null 2>&1; wx chmod a+r /var/www/html/mock/releases-latest.json; }
offered(){ w eval 'delete_site_transient("update_plugins"); BBFC_Updater::clear_cache(); wp_update_plugins(); $t=get_site_transient("update_plugins"); $f=BBFC_Updater::plugin_file(); echo isset($t->response[$f]) ? $t->response[$f]->new_version." ".$t->response[$f]->package : "none";'; }
OKJSON='{"tag_name":"v9.9.9","html_url":"https://github.com/macbaydigital/bounce-bridge-for-fluentcrm/releases/tag/v9.9.9","published_at":"2026-10-14T00:00:00Z","body":"Mock changelog line","assets":[{"name":"bounce-bridge-for-fluentcrm-9.9.9.zip","browser_download_url":"'$MOCK'/bounce-bridge-for-fluentcrm-9.9.9.zip"}]}'

chk "installed version is current" "$(w plugin get bounce-bridge-for-fluentcrm --field=version)" "$CUR"

setjson "$OKJSON"
chk "newer release offered" "$(offered)" "9.9.9 $MOCK/bounce-bridge-for-fluentcrm-9.9.9.zip"
chk "details popup uses release notes" "$(w eval 'require_once ABSPATH."wp-admin/includes/plugin-install.php"; $r=plugins_api("plugin_information",["slug"=>"bounce-bridge-for-fluentcrm"]); echo $r->version," ",strpos($r->sections["changelog"],"Mock changelog")!==false?"notes":"nonotes";')" "9.9.9 notes"
chk "details popup ignores other slugs" "$(w eval '$r=apply_filters("plugins_api",false,"plugin_information",(object)["slug"=>"akismet"]); echo $r===false?"untouched":"hijacked";')" "untouched"

setjson '{"tag_name":"v9.9.9","assets":[{"name":"bounce-bridge-for-fluentcrm-9.9.9.zip","browser_download_url":"https://evil.example.net/x.zip"}]}'
chk "package on a different host rejected" "$(offered)" "none"
setjson '{"tag_name":"v'$CUR'","assets":[{"name":"bounce-bridge-for-fluentcrm-'$CUR'.zip","browser_download_url":"'$MOCK'/x.zip"}]}'
chk "same version not offered" "$(offered)" "none"
setjson '{"tag_name":"v0.0.1","assets":[{"name":"bounce-bridge-for-fluentcrm-0.0.1.zip","browser_download_url":"'$MOCK'/x.zip"}]}'
chk "older version not offered" "$(offered)" "none"
setjson '{"tag_name":"nightly-build","assets":[]}'
chk "non-version tag ignored" "$(offered)" "none"
setjson 'not json'
chk "garbage response ignored" "$(offered)" "none"
wx rm -f /var/www/html/mock/releases-latest.json
chk "missing release (404) ignored" "$(offered)" "none"
chk "failure is cached briefly" "$(w eval '$c=get_transient("bbfc_latest_release"); echo !empty($c["error"])?"cached":"not";')" "cached"

# A stale stored entry for the installed version is hidden when read; a genuinely newer one is not.
stale(){ w eval '$o=new stdClass; $o->last_checked=time(); $o->response=[plugin_basename(BBFC_FILE)=>(object)["slug"=>"bounce-bridge-for-fluentcrm","new_version"=>"'$1'"]]; update_option("_site_transient_update_plugins",$o,false); $t=get_site_transient("update_plugins"); echo isset($t->response[plugin_basename(BBFC_FILE)])?"shown":"hidden";'; }
chk "stored entry for installed version hidden on read" "$(stale "$CUR")" "hidden"
chk "stored entry for older version hidden on read" "$(stale 0.0.1)" "hidden"
chk "stored entry for newer version still shown" "$(stale 9.9.9)" "shown"
setjson "$OKJSON"
w eval '$s=get_option("bbfc_settings"); $s["updates"]=false; update_option("bbfc_settings",$s);' >/dev/null
chk "updates setting off -> nothing offered" "$(offered)" "none"
w eval '$s=get_option("bbfc_settings"); $s["updates"]=true; update_option("bbfc_settings",$s);' >/dev/null
chk "updates setting on again" "$(offered | cut -d' ' -f1)" "9.9.9"

# Real update through WP's upgrader, as an admin would via the Plugins screen.
w eval 'update_option("bbfc_settings", array_merge(get_option("bbfc_settings",[]), ["secrets"=>["emailit"=>"whsec_keepme"]]));' >/dev/null
w plugin update bounce-bridge-for-fluentcrm >/dev/null
chk "update installed new version" "$(w plugin get bounce-bridge-for-fluentcrm --field=version)" "9.9.9"
chk "  ...no stale update entry left behind" "$(w eval '$t=get_site_transient("update_plugins"); echo isset($t->response[plugin_basename(BBFC_FILE)]) ? "stale ".$t->response[plugin_basename(BBFC_FILE)]->new_version : "clean";')" "clean"
chk "  ...still active" "$(w plugin get bounce-bridge-for-fluentcrm --field=status)" "active"
chk "  ...settings preserved" "$(w eval 'echo BBFC_Settings::get_secret("emailit");')" "whsec_keepme"
chk "  ...log table intact" "$(w eval 'global $wpdb; echo $wpdb->get_var("SHOW TABLES LIKE \"{$wpdb->prefix}bbfc_log\"");')" "wp_bbfc_log"

# Source archive with a wrongly named top folder must still replace the installed plugin.
w plugin install "/dist/bounce-bridge-for-fluentcrm-$CUR.zip" --force --activate >/dev/null
setjson '{"tag_name":"v9.9.8","zipball_url":"'$MOCK'/zipball-9.9.8.zip","assets":[]}'
chk "zipball-only release offered" "$(offered | cut -d' ' -f1)" "9.9.8"
w plugin update bounce-bridge-for-fluentcrm >/dev/null
chk "wrong-folder archive installed" "$(w plugin get bounce-bridge-for-fluentcrm --field=version)" "9.9.8"
chk "  ...no duplicate plugin folder" "$(wx sh -c 'ls /var/www/html/wp-content/plugins | grep -c "^bounce-bridge"')" "1"
chk "  ...still active" "$(w plugin get bounce-bridge-for-fluentcrm --field=status)" "active"

# Admin screen shows the controls.
rm -f "$TMP/cj"
curl -s -c "$TMP/cj" -b "$TMP/cj" -o /dev/null -d "log=admin&pwd=admin&wp-submit=Log+In&testcookie=1" -H "Cookie: wordpress_test_cookie=WP%20Cookie%20check" http://localhost:8089/wp-login.php
curl -s -b "$TMP/cj" -o "$TMP/s.html" "http://localhost:8089/wp-admin/options-general.php?page=bounce-bridge&tab=settings&checked=1"
chk "settings shows Check for updates button" "$(grep -c 'Check for updates now' "$TMP/s.html")" "1"
chk "settings shows updates checkbox" "$(grep -c 'Check for new versions and show them' "$TMP/s.html")" "1"
chk "no PHP notices on page" "$(grep -ci 'Warning:\|Fatal error\|Notice:' "$TMP/s.html")" "0"

# Cleanup: remove mocks, restore the real build.
wx rm -rf /var/www/html/mock /var/www/html/wp-content/mu-plugins/bbfc-mock.php
w plugin install "/dist/bounce-bridge-for-fluentcrm-$CUR.zip" --force --activate >/dev/null
w eval 'delete_site_transient("update_plugins"); BBFC_Updater::clear_cache();' >/dev/null
rm -rf "$TMP"
echo "updater: passed=$PASS failed=$FAIL"
[ "$FAIL" = 0 ]
