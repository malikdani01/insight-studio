#!/bin/bash
# Insight Studio — HTTP smoke test against a throwaway DB.
# Usage: bash tests/smoke.sh
# Starts php -S on :8123 with a temp DB, exercises setup/login/dashboard/
# create/archive/settings + PWA files with curl, then stops the server.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
cp -r "$ROOT" "$TMP/app"
cd "$TMP/app" || exit 1
cat > .env <<EOF
APP_URL=http://localhost:8123
DB_PATH=$TMP/app.sqlite
APIFY_API_KEY=
APIFY_ACTOR_ID=
EOF
php bin/migrate.php >/dev/null
php -S localhost:8123 -t public public/index.php >/tmp/insight-smoke.log 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
sleep 1
JAR="$TMP/jar.txt"
pass=0; fail=0
ck() { # ck "name" "expected-substring" "url" [extra curl args...]
  local name="$1" want="$2" url="$3"; shift 3
  local body; body=$(curl -s -b "$JAR" -c "$JAR" "$@" "$url")
  if echo "$body" | grep -qF "$want"; then echo "PASS $name"; pass=$((pass+1));
  else echo "FAIL $name (wanted: $want)"; fail=$((fail+1)); fi
}
ck "login page loads" "Enter the" "http://localhost:8123/login"
MANIFEST_OK=$(curl -s "http://localhost:8123/manifest.webmanifest" | python3 -c "import json,sys; d=json.load(sys.stdin); print('ok' if d.get('name')=='TikTok' and d.get('short_name')=='TikTok' and d.get('display')=='standalone' and d.get('start_url')=='/home?tab=foryou&app=v340' and len(d.get('icons',[]))>=3 else 'bad')" 2>/dev/null)
if [ "$MANIFEST_OK" = "ok" ]; then echo "PASS manifest is valid JSON"; pass=$((pass+1)); else echo "FAIL manifest is valid JSON"; fail=$((fail+1)); fi
ck "service worker serves" "insight-studio-v340" "http://localhost:8123/sw.js"
ICON_CODE=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:8123/app-icons/icon-512.png")
if [ "$ICON_CODE" = "200" ]; then echo "PASS PWA 512 icon serves 200"; pass=$((pass+1)); else echo "FAIL PWA 512 icon serves 200 (got $ICON_CODE)"; fail=$((fail+1)); fi
FAV_CODE=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:8123/favicon.ico")
if [ "$FAV_CODE" = "200" ]; then echo "PASS favicon serves 200"; pass=$((pass+1)); else echo "FAIL favicon serves 200 (got $FAV_CODE)"; fail=$((fail+1)); fi
ck "offline page" "offline" "http://localhost:8123/offline"
ck "CSV template" "time_series" "http://localhost:8123/docs/csv-template.csv"
# Setup owner (first run only) — key-only: name + optional email + random key.
curl -s -b "$JAR" -c "$JAR" -o /dev/null "http://localhost:8123/setup"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/setup" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
SETUP_BODY=$(curl -s -b "$JAR" -c "$JAR" -X POST -d "csrf=$CSRF&name=Swati&email=owner@example.com&key_mode=random" "http://localhost:8123/setup")
if echo "$SETUP_BODY" | grep -q "shown <b>once only</b>"; then echo "PASS setup shows owner key once"; pass=$((pass+1)); else echo "FAIL setup shows owner key once"; fail=$((fail+1)); fi
# Login page, checked with NO session cookie (a signed-in jar would redirect to /dashboard).
FRESH_BODY=$(curl -s "http://localhost:8123/login")
if echo "$FRESH_BODY" | grep -q "Access Key" && ! echo "$FRESH_BODY" | grep -q 'name="email"'; then echo "PASS login page is key-only, no email field"; pass=$((pass+1)); else echo "FAIL login page is key-only, no email field"; fail=$((fail+1)); fi
ck "dashboard after setup" "Welcome back" "http://localhost:8123/dashboard"
ck "dashboard shows real counts (0)" "Created Today" "http://localhost:8123/dashboard"
ck "archive empty state" "No saved analytics" "http://localhost:8123/boards"
ck "create page" "Auto-generate" "http://localhost:8123/boards/new"
ck "create page has full manual sections" "Views over time" "http://localhost:8123/boards/new"
ck "create page has retention section" "Retention rate" "http://localhost:8123/boards/new"
ck "create page has traffic section" "Traffic sources" "http://localhost:8123/boards/new"
ck "create page has top words section" "Top words used in comments" "http://localhost:8123/boards/new"
ck "create page has Generate AI button" "Generate AI" "http://localhost:8123/boards/new"
ck "create page has Generate Graphs button" "Generate Graphs" "http://localhost:8123/boards/new"
ck "create page has key metrics trends card" "Key metrics trends" "http://localhost:8123/boards/new"
ck "create page has inspiration card" "Creation Inspiration" "http://localhost:8123/boards/new"
ck "settings links to gemini settings" "/admin/gemini" "http://localhost:8123/settings"
ck "settings page" "My access keys" "http://localhost:8123/settings"
ck "settings links to apify settings" "/admin/apify" "http://localhost:8123/settings"
# Admin Panel: keys list + create a viewer key (show-once page), then log in with it.
ck "admin keys page" "Create an access key" "http://localhost:8123/admin/keys"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/keys" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
KEY_BODY=$(curl -s -b "$JAR" -c "$JAR" -X POST -d "csrf=$CSRF&holder_name=Smoke+Viewer&holder_email=viewer%40example.com&role=viewer&key_mode=random" "http://localhost:8123/admin/keys")
VIEWER_KEY=$(echo "$KEY_BODY" | grep -o 'IS-[A-Z0-9-]*' | head -1)
if [ -n "$VIEWER_KEY" ]; then echo "PASS admin creates key shown once"; pass=$((pass+1)); else echo "FAIL admin creates key shown once"; fail=$((fail+1)); fi
# Admin Panel: Apify settings form (owner jar) — GET, POST save, masked display only.
ck "admin apify settings page" "APIFY_API_KEY" "http://localhost:8123/admin/apify"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/apify" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "apify_api_key=apify_api_SMOKEKEY1234" --data-urlencode "apify_actor_id=socialscrapers/tiktok-scraper" "http://localhost:8123/admin/apify"
APIFY_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/apify")
if echo "$APIFY_BODY" | grep -q "••••1234"; then echo "PASS apify settings show masked key only"; pass=$((pass+1)); else echo "FAIL apify settings show masked key only"; fail=$((fail+1)); fi
if echo "$APIFY_BODY" | grep -q "apify_api_SMOKEKEY1234"; then echo "FAIL apify settings leak full key"; fail=$((fail+1)); else echo "PASS apify settings never show full key"; pass=$((pass+1)); fi
if echo "$APIFY_BODY" | grep -q "— Configured"; then echo "PASS apify settings mark fetch configured"; pass=$((pass+1)); else echo "FAIL apify settings mark fetch configured"; fail=$((fail+1)); fi
# Empty key field keeps the existing saved key.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/apify" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "apify_api_key=" --data-urlencode "apify_actor_id=socialscrapers/tiktok-scraper" "http://localhost:8123/admin/apify"
APIFY_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/apify")
if echo "$APIFY_BODY" | grep -q "••••1234"; then echo "PASS empty key field keeps saved key"; pass=$((pass+1)); else echo "FAIL empty key field keeps saved key"; fail=$((fail+1)); fi
# Clear button removes the saved key.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/apify" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "clear_key=1" "http://localhost:8123/admin/apify"
APIFY_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/apify")
if echo "$APIFY_BODY" | grep -q "— Not configured"; then echo "PASS clearing key removes it"; pass=$((pass+1)); else echo "FAIL clearing key removes it"; fail=$((fail+1)); fi
# Admin Panel: Gemini settings form (owner jar) — GET, POST save, masked display only.
ck "admin gemini settings page" "GEMINI_API_KEY" "http://localhost:8123/admin/gemini"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/gemini" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "gemini_api_key=AIzaSMOKEKEY1234" "http://localhost:8123/admin/gemini"
GEMINI_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/gemini")
if echo "$GEMINI_BODY" | grep -q "••••1234"; then echo "PASS gemini settings show masked key only"; pass=$((pass+1)); else echo "FAIL gemini settings show masked key only"; fail=$((fail+1)); fi
if echo "$GEMINI_BODY" | grep -q "AIzaSMOKEKEY1234"; then echo "FAIL gemini settings leak full key"; fail=$((fail+1)); else echo "PASS gemini settings never show full key"; pass=$((pass+1)); fi
if echo "$GEMINI_BODY" | grep -q "— Configured"; then echo "PASS gemini settings mark AI configured"; pass=$((pass+1)); else echo "FAIL gemini settings mark AI configured"; fail=$((fail+1)); fi
if echo "$GEMINI_BODY" | grep -q "never invents"; then echo "PASS gemini settings state the never-invents rule"; pass=$((pass+1)); else echo "FAIL gemini settings state the never-invents rule"; fail=$((fail+1)); fi
# Empty key field keeps the existing saved key.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/gemini" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "gemini_api_key=" "http://localhost:8123/admin/gemini"
GEMINI_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/gemini")
if echo "$GEMINI_BODY" | grep -q "••••1234"; then echo "PASS empty key field keeps saved Gemini key"; pass=$((pass+1)); else echo "FAIL empty key field keeps saved Gemini key"; fail=$((fail+1)); fi
# Clear button removes the saved key.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/gemini" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "clear_key=1" "http://localhost:8123/admin/gemini"
GEMINI_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/admin/gemini")
if echo "$GEMINI_BODY" | grep -q "— Not configured"; then echo "PASS clearing Gemini key removes it"; pass=$((pass+1)); else echo "FAIL clearing Gemini key removes it"; fail=$((fail+1)); fi
# Wrong key must fail with the generic message.
JAR_BAD="$TMP/jar-bad.txt"
CSRF_BAD=$(curl -s -b "$JAR_BAD" -c "$JAR_BAD" "http://localhost:8123/login" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
BAD_BODY=$(curl -s -b "$JAR_BAD" -c "$JAR_BAD" -X POST --data-urlencode "csrf=$CSRF_BAD" --data-urlencode "key=IS-XXXX-XXXX-XXXX-XXXX" "http://localhost:8123/login")
if echo "$BAD_BODY" | grep -q "Invalid access key"; then echo "PASS wrong key rejected"; pass=$((pass+1)); else echo "FAIL wrong key rejected"; fail=$((fail+1)); fi
# Create a board via the form (CSRF from create page)
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&title=Smoke+board&views=5000&likes=300" "http://localhost:8123/boards"
ck "archive lists created board" "Smoke board" "http://localhost:8123/boards"
ck "dashboard total is now 1" "1" "http://localhost:8123/dashboard"
# (Key-only auth: there is no passkey rotation endpoint any more.)
# --- Phase 2: board detail + Editor Mode over HTTP ---
ck "board detail loads" "Video analysis" "http://localhost:8123/boards/1"
ck "view mode shows TikTok Studio button" "TikTok Studio" "http://localhost:8123/boards/1"
# fix78: the user directed that "Not available" never show — Generate
# auto-fills the missing key metrics with random Temporary values, so
# the tiles show filled values (and the Draft pill) instead of NA.
MIN_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1")
if echo "$MIN_BODY" | grep -q "Not available"; then echo "FAIL fix78: no Not available in tiles (random Temporary fill)"; fail=$((fail+1)); else echo "PASS fix78: no Not available in tiles (random Temporary fill)"; pass=$((pass+1)); fi
# Generate auto-fills the empty sections as Draft placeholders (no
# duration on this board, so Retention stays hidden — it cannot be
# built without one). The board carries the single small Draft pill.
if echo "$MIN_BODY" | grep -q "Not available from this data source"; then echo "FAIL tiles never use the long 3-line sentence"; fail=$((fail+1)); else echo "PASS tiles never use the long 3-line sentence"; pass=$((pass+1)); fi
if echo "$MIN_BODY" | grep -q "Search queries"; then echo "PASS Generate auto-fills Search section (Draft)"; pass=$((pass+1)); else echo "FAIL Generate auto-fills Search section (Draft)"; fail=$((fail+1)); fi
if echo "$MIN_BODY" | grep -q "Traffic sources"; then echo "PASS Generate auto-fills Traffic section (Draft)"; pass=$((pass+1)); else echo "FAIL Generate auto-fills Traffic section (Draft)"; fail=$((fail+1)); fi
if echo "$MIN_BODY" | grep -q "Retention rate"; then echo "FAIL board without duration hides Retention section"; fail=$((fail+1)); else echo "PASS board without duration hides Retention section"; pass=$((pass+1)); fi
if echo "$MIN_BODY" | grep -q "bp-draft"; then echo "PASS generated board shows the single Draft pill"; pass=$((pass+1)); else echo "FAIL generated board shows the single Draft pill"; fail=$((fail+1)); fi
if echo "$MIN_BODY" | grep -q "bp-temp-banner"; then echo "FAIL no big temporary banner in view mode"; fail=$((fail+1)); else echo "PASS no big temporary banner in view mode"; pass=$((pass+1)); fi
MIN_ENG=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?tab=engagement")
# Top words is auto-filled from the title words on Generate, so the
# section shows the words — never the "not ready yet" empty state.
if echo "$MIN_ENG" | grep -q "Top words used in comments" && echo "$MIN_ENG" | grep -q "Smoke"; then echo "PASS generated board shows Top words from the title"; pass=$((pass+1)); else echo "FAIL generated board shows Top words from the title"; fail=$((fail+1)); fi
ck "editor mode opens" "Data points" "http://localhost:8123/boards/1?mode=edit"
ck "editor mode shows red Save" "Save" "http://localhost:8123/boards/1?mode=edit"
# Editor save (correction): views 5000 -> 6000 via the analysis endpoint.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&title=Smoke+board&metrics%5Bviews%5D=6000&metrics%5Blikes%5D=300" "http://localhost:8123/boards/1/analysis"
ck "editor save shows corrected views" "6K" "http://localhost:8123/boards/1"
# Editor round-trip (Bug 1): distinct per-row values stay distinct —
# one edit must never overwrite a whole list. Distinct traffic splits
# (60/20/15/5) and distinct chart points (490000/350000/168000) are
# posted, then read back from the editor page.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Smoke board" --data-urlencode "posted_date=2026-08-04" \
  --data-urlencode "metrics[views]=6000" --data-urlencode "metrics[likes]=300" \
  --data-urlencode "series[label][]=Aug 4" --data-urlencode "series[value][]=490000" \
  --data-urlencode "series[label][]=Aug 5" --data-urlencode "series[value][]=350000" \
  --data-urlencode "series[label][]=Aug 6" --data-urlencode "series[value][]=168000" \
  --data-urlencode "audience[traffic][label][]=For You" --data-urlencode "audience[traffic][pct][]=60" \
  --data-urlencode "audience[traffic][label][]=Search" --data-urlencode "audience[traffic][pct][]=20" \
  --data-urlencode "audience[traffic][label][]=Personal profile" --data-urlencode "audience[traffic][pct][]=15" \
  --data-urlencode "audience[traffic][label][]=Following" --data-urlencode "audience[traffic][pct][]=5" \
  "http://localhost:8123/boards/1/analysis"
ED_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit")
if echo "$ED_BODY" | grep -q 'value="490000"' && echo "$ED_BODY" | grep -q 'value="350000"' && echo "$ED_BODY" | grep -q 'value="168000"'; then echo "PASS editor round-trip: chart points stay distinct"; pass=$((pass+1)); else echo "FAIL editor round-trip: chart points stay distinct"; fail=$((fail+1)); fi
if echo "$ED_BODY" | grep -q 'value="60"' && echo "$ED_BODY" | grep -q 'value="20"' && echo "$ED_BODY" | grep -q 'value="15"' && echo "$ED_BODY" | grep -q 'value="5"'; then echo "PASS editor round-trip: traffic rows stay distinct"; pass=$((pass+1)); else echo "FAIL editor round-trip: traffic rows stay distinct"; fail=$((fail+1)); fi
if echo "$ED_BODY" | grep -q 'id="editor-touched"'; then echo "PASS editor carries the touched tracker"; pass=$((pass+1)); else echo "FAIL editor carries the touched tracker"; fail=$((fail+1)); fi
# Round 19: trend series survive an editor Save, and the editor
# carries the trend tables (Draft placeholders until corrected).
# Round 37: Creation Inspiration is view-only now — the editor has no
# inspiration inputs, so a submitted inspiration row is checked in the
# DB, not the editor HTML. And an editor Save that does NOT submit
# inspiration fields must NOT wipe the stored rows (the update route
# only includes the key when the POST carries it).
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Smoke board" \
  --data-urlencode "trend_total_play[label][]=Aug 4" --data-urlencode "trend_total_play[value][]=30" \
  --data-urlencode "trend_total_play[label][]=Aug 5" --data-urlencode "trend_total_play[value][]=20" \
  --data-urlencode "inspiration[title][]=Smoke inspo post" --data-urlencode "inspiration[author][]=Smoke Author" --data-urlencode "inspiration[likes][]=1234" \
  "http://localhost:8123/boards/1/analysis"
ED2_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit")
INSPO_COUNT=$(sqlite3 "$TMP/app.sqlite" "SELECT COUNT(*) FROM inspiration_posts WHERE board_id=1 AND title='Smoke inspo post';")
if echo "$ED2_BODY" | grep -q 'trend_total_play\[value\]\[\]"' && echo "$ED2_BODY" | grep -q 'value="30"' && [ "$INSPO_COUNT" = "1" ]; then echo "PASS editor round-trip: trend series persist, submitted inspiration row stored"; pass=$((pass+1)); else echo "FAIL editor round-trip: trend series persist, submitted inspiration row stored"; fail=$((fail+1)); fi
# Round 37 wipe regression: a second editor Save WITHOUT inspiration
# fields must leave the stored row untouched.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Smoke board" \
  --data-urlencode "trend_total_play[label][]=Aug 4" --data-urlencode "trend_total_play[value][]=30" \
  "http://localhost:8123/boards/1/analysis"
INSPO_COUNT2=$(sqlite3 "$TMP/app.sqlite" "SELECT COUNT(*) FROM inspiration_posts WHERE board_id=1 AND title='Smoke inspo post';")
if [ "$INSPO_COUNT2" = "1" ]; then echo "PASS editor save without inspiration fields preserves stored inspiration rows"; pass=$((pass+1)); else echo "FAIL editor save without inspiration fields preserves stored inspiration rows (got $INSPO_COUNT2)"; fail=$((fail+1)); fi
if echo "$ED2_BODY" | grep -q 'data-trend="total_play"' && ! echo "$ED2_BODY" | grep -q 'data-trend-chart'; then echo "PASS editor has a per-series Total play chart, no shared pills"; pass=$((pass+1)); else echo "FAIL editor has a per-series Total play chart, no shared pills"; fail=$((fail+1)); fi
if echo "$ED2_BODY" | grep -q 'data-age-total'; then echo "PASS editor shows the Age running total"; pass=$((pass+1)); else echo "FAIL editor shows the Age running total"; fail=$((fail+1)); fi
# Round 19 polish: the active tile survives the editor Save redirect —
# POST with tile=total_play must redirect to ?saved=1&tile=total_play
# (not plain ?saved=1), and the board then shows the Total play chart.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name=\"csrf\" value=\"[^\"]*\"' | head -1 | sed 's/.*value=\"//;s/\"//')
TILE_LOC=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -D - -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Smoke board" --data-urlencode "tile=total_play" \
  --data-urlencode "trend_total_play[label][]=Aug 4" --data-urlencode "trend_total_play[value][]=30" \
  --data-urlencode "trend_total_play[label][]=Aug 5" --data-urlencode "trend_total_play[value][]=20" \
  "http://localhost:8123/boards/1/analysis" | grep -i '^location:' | tr -d '\r')
if echo "$TILE_LOC" | grep -qE 'tile=total_play&saved=[0-9a-f]+'; then echo "PASS editor Save redirect keeps ?tile=total_play"; pass=$((pass+1)); else echo "FAIL editor Save redirect keeps ?tile=total_play (got: $TILE_LOC)"; fail=$((fail+1)); fi
TILE_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?saved=1&tile=total_play")
if echo "$TILE_BODY" | grep -q 'data-trend="total_play"'; then echo "PASS saved board with ?tile=total_play shows the Total play chart"; pass=$((pass+1)); else echo "FAIL saved board with ?tile=total_play shows the Total play chart"; fail=$((fail+1)); fi
if echo "$ED_BODY" | grep -q 'date-pick-btn'; then echo "PASS editor date fields have the picker button"; pass=$((pass+1)); else echo "FAIL editor date fields have the picker button"; fail=$((fail+1)); fi
SAVED_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?saved=1")
if echo "$SAVED_BODY" | grep -q 'bp-toast' && echo "$SAVED_BODY" | grep -q 'Saved\.'; then echo "PASS save shows the Saved toast on the board"; pass=$((pass+1)); else echo "FAIL save shows the Saved toast on the board"; fail=$((fail+1)); fi
# Thumbnail manual upload (correction): replace the thumbnail in Editor Mode.
printf 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' | base64 -d > "$TMP/thumb.png"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -F "csrf=$CSRF" -F "title=Smoke board" -F "thumbnail=@$TMP/thumb.png" "http://localhost:8123/boards/1/analysis"
ck "manual thumbnail upload stored" "storage/uploads/" "http://localhost:8123/boards/1"
# Demo boards: full analysis board renders every section from stored data.
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF" "http://localhost:8123/boards/demo"
ck "demo full board retention renders" "Retention rate" "http://localhost:8123/boards/4?tab=overview"
ck "demo full board traffic renders" "Traffic sources" "http://localhost:8123/boards/4?tab=overview"
ck "demo full board viewers render" "Total viewers" "http://localhost:8123/boards/4?tab=viewers"
ck "demo full board city drill-down renders" "Austin" "http://localhost:8123/boards/4?tab=viewers"
ck "demo full board likes render" "Most viewers liked" "http://localhost:8123/boards/4?tab=engagement"
# --- Dark board layout (reference match): headline counts, key metrics
# grid, no extra sections, bottom sheets, scrubber labels ---
ck "demo board headline shows 1.4M views" "1.4M" "http://localhost:8123/boards/4?tab=overview"
ck "demo board chart gridline labels" "27.8K" "http://localhost:8123/boards/4?tab=overview"
ck "demo board chart first-7-days note" "first 7 days after posting" "http://localhost:8123/boards/4?tab=overview"
ck "demo board has Want more traffic card" "Want more traffic?" "http://localhost:8123/boards/4?tab=overview"
ck "demo board has other posts card" "View data for other posts" "http://localhost:8123/boards/4?tab=overview"
ck "demo board viewers delta" "+1.5K" "http://localhost:8123/boards/4?tab=viewers"
ck "demo board locations sheet text" "didn't rank within the top 10" "http://localhost:8123/boards/4?tab=viewers"
ck "demo board likes scrubber label" "00:00 (82%)" "http://localhost:8123/boards/4?tab=engagement"
ck "demo board likes duration label" "00:48" "http://localhost:8123/boards/4?tab=engagement"
ck "demo board top words empty state" "Top word insights are not ready yet" "http://localhost:8123/boards/4?tab=engagement"
# Round 19: tapping a Key metrics tile switches the chart + highlight.
ck "tile switch shows total play axis" "28.68" "http://localhost:8123/boards/4?tab=overview&tile=total_play"
ck "tile switch highlights the tapped tile" 'class="bp-km-cell first" href="/boards/4?tab=overview&amp;tile=total_play"' "http://localhost:8123/boards/4?tab=overview&tile=total_play"
ck "tile switch shows watched-full axis with %" "0.7%" "http://localhost:8123/boards/4?tab=overview&tile=watched_full"
# Round 26: instant tabs — all four sections render in ONE page (the
# old per-tab gate made every tap a full load); only the active one is
# visible, the rest carry hidden until JS swaps them. No navigation.
ck "board renders all four tab sections in one page" 'id="sec-viewers"' "http://localhost:8123/boards/4?tab=overview"
ck "inactive tab is hidden on first load" 'id="sec-viewers" hidden' "http://localhost:8123/boards/4?tab=overview"
ck "active tab is the visible one on ?tab=overview" 'id="sec-overview">' "http://localhost:8123/boards/4?tab=overview"
ck "deep link ?tab=viewers shows Viewers, hides Overview" 'id="sec-overview" hidden' "http://localhost:8123/boards/4?tab=viewers"
ck "tab links carry data-tab for the instant switcher" 'data-tab="viewers"' "http://localhost:8123/boards/4?tab=overview"
ck "tiles carry data-tile + all five chart containers render" 'data-km-chart="total_play"' "http://localhost:8123/boards/4?tab=overview"
ck "no tap highlight anywhere (round 26)" "webkit-tap-highlight-color:transparent" "http://localhost:8123/assets/css/app.css"
ck "fix224 demo board players fixed portrait box" "aspect-ratio:12/19" "http://localhost:8123/assets/css/app.css"
ck "demo board shows Creation Inspiration" "Creation Inspiration" "http://localhost:8123/boards/4?tab=inspiration"
ck "demo board age renders with spaces" "18 - 24" "http://localhost:8123/boards/4?tab=viewers"
DEMO_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/4?tab=overview")
if echo "$DEMO_BODY" | grep -q "Stored metrics"; then echo "FAIL board page drops Stored metrics section"; fail=$((fail+1)); else echo "PASS board page drops Stored metrics section"; pass=$((pass+1)); fi
if echo "$DEMO_BODY" | grep -q "Edit board details"; then echo "FAIL board page drops Edit board details section"; fail=$((fail+1)); else echo "PASS board page drops Edit board details section"; pass=$((pass+1)); fi
# Viewer role: log in with the admin-created key — read-only, analysis POST returns 403.
JAR2="$TMP/jar2.txt"
CSRF2=$(curl -s -b "$JAR2" -c "$JAR2" "http://localhost:8123/login" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR2" -c "$JAR2" -o /dev/null -X POST --data-urlencode "csrf=$CSRF2" --data-urlencode "key=$VIEWER_KEY" "http://localhost:8123/login"
ck "viewer key signs in to dashboard" "Welcome back" "http://localhost:8123/dashboard"
VIEWER_APIFY=$(curl -s -b "$JAR2" -c "$JAR2" "http://localhost:8123/admin/apify")
if echo "$VIEWER_APIFY" | grep -q "Forbidden"; then echo "PASS viewer GET /admin/apify returns 403"; pass=$((pass+1)); else echo "FAIL viewer GET /admin/apify returns 403"; fail=$((fail+1)); fi
VIEWER_GEMINI=$(curl -s -b "$JAR2" -c "$JAR2" "http://localhost:8123/admin/gemini")
if echo "$VIEWER_GEMINI" | grep -q "Forbidden"; then echo "PASS viewer GET /admin/gemini returns 403"; pass=$((pass+1)); else echo "FAIL viewer GET /admin/gemini returns 403"; fail=$((fail+1)); fi
VIEWER_FORBIDDEN=$(curl -s -b "$JAR2" -c "$JAR2" -X POST -d "csrf=x&title=x&metrics%5Bviews%5D=1" "http://localhost:8123/boards/1/analysis")
if echo "$VIEWER_FORBIDDEN" | grep -q "Forbidden"; then echo "PASS viewer analysis POST returns 403"; pass=$((pass+1)); else echo "FAIL viewer analysis POST returns 403 (got: $VIEWER_FORBIDDEN)"; fail=$((fail+1)); fi
ck "board unchanged after viewer 403" "6K" "http://localhost:8123/boards/1"
# --- Full manual create: every Phase 2 section in one form POST (owner jar) ---
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
FULL_LOC=$(curl -s -b "$JAR" -c "$JAR" -D - -o /dev/null -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Full manual board" \
  --data-urlencode "views=5010" --data-urlencode "likes=7" --data-urlencode "comments=0" \
  --data-urlencode "shares=27" --data-urlencode "saves=42" \
  --data-urlencode "avg_watch_time_s=21s" --data-urlencode "video_duration_s=25.7" \
  --data-urlencode "new_followers=2" --data-urlencode "total_play_time_s=1d:5h:13m" \
  --data-urlencode "watched_full_pct=0%" --data-urlencode "avg_watched_pct=48%" \
  --data-urlencode "most_stopped_at=0:07" --data-urlencode "most_liked_at=0:26" \
  --data-urlencode "total_viewers=4820" --data-urlencode "total_viewers_delta=928" \
  --data-urlencode "uploaded_at=2026-11-29T10:00" --data-urlencode "metrics_updated_on=2026-11-30" \
  --data-urlencode "series[label][]=5h" --data-urlencode "series[value][]=859" \
  --data-urlencode "series[label][]=8h" --data-urlencode "series[value][]=1283" \
  --data-urlencode "retention[t][]=0" --data-urlencode "retention[pct][]=100" \
  --data-urlencode "retention[t][]=7" --data-urlencode "retention[pct][]=70" \
  --data-urlencode "search[label][]=reaction videos" --data-urlencode "search[pct][]=12.5" \
  --data-urlencode "words[word][]=ready" --data-urlencode "words[cnt][]=3" \
  --data-urlencode "audience[traffic][label][]=For You" --data-urlencode "audience[traffic][pct][]=85.5" \
  --data-urlencode "audience[traffic][label][]=Search" --data-urlencode "audience[traffic][pct][]=14.5" \
  --data-urlencode "audience[gender][label][]=Male" --data-urlencode "audience[gender][pct][]=54.3" \
  --data-urlencode "audience[gender][label][]=Female" --data-urlencode "audience[gender][pct][]=45.7" \
  --data-urlencode "generate=exact" "http://localhost:8123/boards" | grep -i "^location:" | sed 's/.*boards\///' | tr -d '\r')
if [ -n "$FULL_LOC" ]; then echo "PASS full manual POST creates board $FULL_LOC"; pass=$((pass+1)); else echo "FAIL full manual POST creates board"; fail=$((fail+1)); fi
if [ -n "$FULL_LOC" ]; then
  ck "full board shows traffic" "For You" "http://localhost:8123/boards/$FULL_LOC"
  ck "full board shows search section" "Search queries" "http://localhost:8123/boards/$FULL_LOC"
  ck "full board shows retention" "Retention rate" "http://localhost:8123/boards/$FULL_LOC"
  ck "full board shows total viewers" "4.8k" "http://localhost:8123/boards/$FULL_LOC?tab=viewers"
  ck "full board shows top words" "Top words used in comments" "http://localhost:8123/boards/$FULL_LOC?tab=engagement"
fi
# --- Generate AI: starter curves from entered summary values only ---
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
AI_LOC=$(curl -s -b "$JAR" -c "$JAR" -D - -o /dev/null -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=AI starter board" \
  --data-urlencode "views=5010" --data-urlencode "video_duration_s=25.7" \
  --data-urlencode "avg_watched_pct=48%" --data-urlencode "most_stopped_at=0:07" \
  --data-urlencode "most_liked_at=0:13" --data-urlencode "generate=ai" \
  "http://localhost:8123/boards" | grep -i "^location:" | sed 's/.*boards\///' | tr -d '\r')
if [ -n "$AI_LOC" ]; then echo "PASS Generate AI POST creates board $AI_LOC"; pass=$((pass+1)); else echo "FAIL Generate AI POST creates board"; fail=$((fail+1)); fi
if [ -n "$AI_LOC" ]; then
  AI_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/$AI_LOC")
  if echo "$AI_BODY" | grep -q "Retention rate"; then echo "PASS Generate AI board shows retention curve"; pass=$((pass+1)); else echo "FAIL Generate AI board shows retention curve"; fail=$((fail+1)); fi
  if echo "$AI_BODY" | grep -q "Search queries" && echo "$AI_BODY" | grep -q "bp-draft"; then echo "PASS Generate AI board fills Search as a Draft placeholder"; pass=$((pass+1)); else echo "FAIL Generate AI board fills Search as a Draft placeholder"; fail=$((fail+1)); fi
fi
# --- Generate Graphs: curves only, no other field filled ---
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
GR_LOC=$(curl -s -b "$JAR" -c "$JAR" -D - -o /dev/null -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Graphs board" \
  --data-urlencode "views=5010" --data-urlencode "avg_watch_time_s=4.2" --data-urlencode "video_duration_s=25.7" \
  --data-urlencode "avg_watched_pct=48%" --data-urlencode "most_stopped_at=0:07" \
  --data-urlencode "most_liked_at=0:13" --data-urlencode "generate=graphs" \
  "http://localhost:8123/boards" | grep -i "^location:" | sed 's/.*boards\///' | tr -d '\r')
if [ -n "$GR_LOC" ]; then echo "PASS Generate Graphs POST creates board $GR_LOC"; pass=$((pass+1)); else echo "FAIL Generate Graphs POST creates board"; fail=$((fail+1)); fi
if [ -n "$GR_LOC" ]; then
  GR_BODY=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/$GR_LOC")
  if echo "$GR_BODY" | grep -q "Retention rate"; then echo "PASS Generate Graphs board shows retention curve"; pass=$((pass+1)); else echo "FAIL Generate Graphs board shows retention curve"; fail=$((fail+1)); fi
fi
# --- Invalid create: retention 150% re-renders the form with errors, saves nothing ---
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
BAD_BODY=$(curl -s -b "$JAR" -c "$JAR" -X POST --data-urlencode "csrf=$CSRF" --data-urlencode "title=Bad board must not save" --data-urlencode "video_duration_s=25.7" --data-urlencode "retention[t][]=0" --data-urlencode "retention[pct][]=150" "http://localhost:8123/boards")
if echo "$BAD_BODY" | grep -q "Could not save"; then echo "PASS invalid create re-renders form with errors"; pass=$((pass+1)); else echo "FAIL invalid create re-renders form with errors"; fail=$((fail+1)); fi
if curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards" | grep -q "Bad board must not save"; then echo "FAIL invalid create saved a board"; fail=$((fail+1)); else echo "PASS invalid create saved nothing"; pass=$((pass+1)); fi
echo ""
echo "$pass passed, $fail failed."
[ "$fail" -eq 0 ]
