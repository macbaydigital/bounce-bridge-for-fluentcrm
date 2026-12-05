#!/usr/bin/env bash
# End-to-end tests: real WordPress + FluentCRM in Docker, signed webhooks over HTTP.
# Usage: tests/run.sh   (first run installs WordPress and FluentCRM; needs Docker)
cd "$(dirname "$0")"
RUN=$(date +%s)
X="r$RUN.example.com"
w(){ docker compose -f compose.yml run --rm -T cli "$@" 2>/dev/null; }
PASS=0; FAIL=0
chk(){ if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "ok   $1"; else FAIL=$((FAIL+1)); echo "FAIL $1  (expected '$3' got '$2')"; fi; }
SECRET="whsec_testsecret123"
TOKEN=$(w option get bbfc_token)
URL="http://localhost:8089/wp-json/bounce-bridge/v1/webhook/emailit/$TOKEN"
post(){ local body="$1" sec="${2:-$SECRET}" ts=$(( $(date +%s) + ${3:-0} ))
  local sig=$(printf '%s' "$ts.$body" | openssl dgst -sha256 -hmac "$sec" | awk '{print $NF}')
  curl -s -o /dev/null -w '%{http_code}' -X POST "$URL" -H "Content-Type: application/json" -H "X-Emailit-Timestamp: $ts" -H "X-Emailit-Signature: $sig" --data-binary "$body"; }
status(){ w eval "\$s=FluentCrm\\App\\Models\\Subscriber::where('email','$1')->first(); echo \$s?\$s->status:'none';"; }
mk(){ w eval "FluentCrmApi('contacts')->createOrUpdate(['email'=>'$1','status'=>'${2:-subscribed}']);" >/dev/null; }
logcount(){ w eval 'global $wpdb; echo $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".BBFC_Log::table()." WHERE sender=%s","'$1'"));'; }
ev(){ echo "{\"event_id\":\"$RUN-$1\",\"type\":\"$2\",\"object\":{\"from\":\"$3\",\"to\":\"$4\"},\"data\":{\"object\":{\"from\":\"$3\",\"to\":\"$4\"}}}"; }

w eval 'BBFC_Log::clear();' >/dev/null   # counts below must not depend on earlier runs
w option update bbfc_settings '{"secrets":{"emailit":"'$SECRET'"},"watched_senders":"acme.com\n*.mail.acme.com\nbad entry!"}' --format=json >/dev/null
chk "secret saved"  "$(w eval 'echo BBFC_Settings::get_secret("emailit");')" "$SECRET"
chk "senders normalised" "$(w eval 'echo implode("|",BBFC_Settings::watched_senders());')" "acme.com|*.mail.acme.com"
# Settings saved by older versions may still hold a mapping for the removed event.
w eval 'update_option("bbfc_settings", array_merge(get_option("bbfc_settings", []), ["actions"=>["unsubscribed"=>"unsubscribed"]]));' >/dev/null
w eval 'update_option("bbfc_settings", get_option("bbfc_settings"));' >/dev/null   # a normal save runs the sanitiser
chk "old mapping for the removed event is dropped on save" "$(w eval 'echo array_key_exists("unsubscribed", (array) (get_option("bbfc_settings")["actions"] ?? [])) ? "kept" : "dropped";')" "dropped"
for e in hard@$X soft@$X spam@$X other@$X up@$X; do mk $e; done
mk unsubd@$X unsubscribed
chk "contact created" "$(status hard@$X)" "subscribed"
chk "bounce -> 200" "$(post "$(ev e1 email.bounced hello@acme.com hard@$X)")" "200"
chk "bounce applied" "$(status hard@$X)" "bounced"
chk "reason meta stored" "$(w eval '$s=FluentCrm\App\Models\Subscriber::where("email","hard@'"$X"'")->first(); echo substr(fluentcrm_get_subscriber_meta($s->id,"reason",""),0,38);')" "Set by Bounce Bridge from Emailit webh"
chk "other site's domain ignored" "$(post "$(ev e2 email.bounced hello@other-site.com other@$X)")" "200"
chk "  ...contact untouched" "$(status other@$X)" "subscribed"
chk "subdomain wildcard" "$(post "$(ev e3 email.bounced news@x.mail.acme.com up@$X)")" "200"
chk "  ...applied" "$(status up@$X)" "bounced"
chk "complaint" "$(post "$(ev e4 email.complained hello@acme.com spam@$X)")" "200"
chk "  ...complained" "$(status spam@$X)" "complained"
chk "bounce after complaint" "$(post "$(ev e5 email.bounced hello@acme.com spam@$X)")" "200"
chk "  ...still complained" "$(status spam@$X)" "complained"
chk "bounce after unsubscribe" "$(post "$(ev e6 email.bounced hello@acme.com unsubd@$X)")" "200"
chk "  ...still unsubscribed" "$(status unsubd@$X)" "unsubscribed"
chk "failed -> soft bounce" "$(post "$(ev e8 email.failed hello@acme.com soft@$X)")" "200"
chk "  ...still subscribed" "$(status soft@$X)" "subscribed"
for i in 9 10 11 12; do post "$(ev e$i email.failed hello@acme.com soft@$X)" >/dev/null; done
chk "  ...count is 5" "$(w eval '$s=FluentCrm\App\Models\Subscriber::where("email","soft@'"$X"'")->first(); echo (int)fluentcrm_get_subscriber_meta($s->id,"_soft_bounce_count",0);')" "5"
chk "  ...subscribed at limit" "$(status soft@$X)" "subscribed"
post "$(ev e13 email.failed hello@acme.com soft@$X)" >/dev/null
chk "  ...bounced after limit" "$(status soft@$X)" "bounced"
mk dup@$X
D=$(ev e20 email.bounced hello@acme.com dup@$X)
post "$D" >/dev/null; w eval 'FluentCrm\App\Models\Subscriber::where("email","dup@'"$X"'")->first()->updateStatus("subscribed");' >/dev/null
post "$D" >/dev/null
chk "duplicate event_id skipped" "$(status dup@$X)" "subscribed"
mk arr@$X; mk arr2@$X
A="[$(ev e30 email.bounced hello@acme.com arr@$X),$(ev e31 email.bounced hello@acme.com arr2@$X),{\"event_id\":\"e32\",\"type\":\"email.delivered\"}]"
chk "array payload" "$(post "$A")" "200"
chk "  ...first" "$(status arr@$X)" "bounced"
chk "  ...second" "$(status arr2@$X)" "bounced"
chk "unknown contact" "$(post "$(ev e40 email.bounced hello@acme.com nobody@$X)")" "200"
chk "  ...not created" "$(status nobody@$X)" "none"
# Events for senders that are not on the watched list must leave no trace in the log.
chk "other site's event not logged" "$(logcount hello@other-site.com)" "0"
w eval '$s=get_option("bbfc_settings"); $s["actions"]["complained"]="none"; update_option("bbfc_settings",$s);' >/dev/null
post "$(ev e70 email.complained hello@other-site.com someone@$X)" >/dev/null
post "$(ev e70 email.complained hello@other-site.com someone@$X)" >/dev/null
chk "other site + 'Do nothing' event not logged" "$(logcount hello@other-site.com)" "0"
post "$(ev e71 email.complained hello@acme.com someone@$X)" >/dev/null
chk "own sender + 'Do nothing' event is logged" "$(w eval 'global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".BBFC_Log::table()." WHERE sender=\"hello@acme.com\" AND message LIKE \"%Do nothing%\"");')" "1"
w eval '$s=get_option("bbfc_settings"); $s["actions"]["complained"]="complained"; update_option("bbfc_settings",$s);' >/dev/null
chk "Test tool still explains an unlisted sender" "$(w eval '$o=BBFC_Event_Processor::evaluate(["id"=>"","type"=>"bounced","raw_type"=>"t","from"=>"x@other-site.com","recipients"=>["a@b.com"]],true); echo strpos($o[0]["message"],"watched list")!==false?"explained":"silent";')" "explained"
# One-time cleanup of rows written by versions before 0.3.4.
w eval 'global $wpdb; $t=BBFC_Log::table(); update_option("bbfc_db_version","1"); foreach([["ignored","Sender is not in the watched list (probably belongs to another site)."],["ignored","No contact with this email on this site."],["applied","Status changed."]] as $r){ $wpdb->insert($t,["created_at"=>gmdate("Y-m-d H:i:s"),"provider"=>"emailit","event_type"=>"mig","sender"=>"mig@old.test","result"=>$r[0],"message"=>$r[1]]); } BBFC_Log::maybe_upgrade();' >/dev/null
chk "upgrade removed old unrelated-sender rows" "$(logcount mig@old.test)" "2"
chk "  ...db version updated" "$(w option get bbfc_db_version)" "2"
chk "wrong secret 401" "$(post "$(ev e50 email.bounced hello@acme.com x@$X)" whsec_wrong)" "401"
chk "stale timestamp 401" "$(post "$(ev e51 email.bounced hello@acme.com x@$X)" "$SECRET" -4000)" "401"
chk "bad token 404" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "${URL%/*}/nottheoken" -d '{}')" "404"
chk "unknown provider 404" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://localhost:8089/wp-json/bounce-bridge/v1/webhook/nope/$TOKEN" -d '{}')" "404"
chk "GET rejected" "$(curl -s -o /dev/null -w '%{http_code}' "$URL")" "404"
w option update bbfc_settings '{"watched_senders":""}' --format=json >/dev/null; mk ns@$X
post "$(ev e60 email.bounced hello@acme.com ns@$X)" >/dev/null
chk "no senders -> ignored" "$(status ns@$X)" "subscribed"
echo; echo "--- php errors ---"
docker compose -f compose.yml exec -T wordpress sh -c 'grep -i "bbfc\|bounce-bridge" /var/www/html/wp-content/debug.log 2>/dev/null | head'
echo "passed=$PASS failed=$FAIL"
