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
MANIFEST_OK=$(curl -s "http://localhost:8123/manifest.webmanifest" | python3 -c "import json,sys; d=json.load(sys.stdin); print('ok' if d.get('name')=='Insight Studio' and d.get('display')=='standalone' and d.get('start_url')=='/dashboard' and len(d.get('icons',[]))>=4 else 'bad')" 2>/dev/null)
if [ "$MANIFEST_OK" = "ok" ]; then echo "PASS manifest is valid JSON"; pass=$((pass+1)); else echo "FAIL manifest is valid JSON"; fail=$((fail+1)); fi
ck "service worker serves" "insight-studio-v1" "http://localhost:8123/sw.js"
ck "offline page" "offline" "http://localhost:8123/offline"
ck "CSV template" "time_series" "http://localhost:8123/docs/csv-template.csv"
# Setup owner (first run only)
curl -s -b "$JAR" -c "$JAR" -o /dev/null "http://localhost:8123/setup"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/setup" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&name=Swati&email=owner@example.com&password=test-pass-123" "http://localhost:8123/setup"
ck "dashboard after setup" "Welcome back" "http://localhost:8123/dashboard"
ck "dashboard shows real counts (0)" "Created Today" "http://localhost:8123/dashboard"
ck "archive empty state" "No saved analytics" "http://localhost:8123/boards"
ck "create page" "Auto-generate" "http://localhost:8123/boards/new"
ck "settings page" "My passkey" "http://localhost:8123/settings"
# Create a board via the form (CSRF from create page)
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&title=Smoke+board&views=5000&likes=300" "http://localhost:8123/boards"
ck "archive lists created board" "Smoke board" "http://localhost:8123/boards"
ck "dashboard total is now 1" "1" "http://localhost:8123/dashboard"
# Passkey rotation with wrong current passkey must fail
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/settings" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&current=wrong&newpass=new-pass-123" "http://localhost:8123/settings/passkey"
ck "wrong current passkey rejected" "incorrect" "http://localhost:8123/settings"
# --- Phase 2: board detail + Editor Mode over HTTP ---
ck "board detail loads" "Video analysis" "http://localhost:8123/boards/1"
ck "view mode shows TikTok Studio button" "TikTok Studio" "http://localhost:8123/boards/1"
ck "missing detail shows Not available" "Not available from this data source" "http://localhost:8123/boards/1"
ck "editor mode opens" "Data points" "http://localhost:8123/boards/1?mode=edit"
ck "editor mode shows red Save" "Save" "http://localhost:8123/boards/1?mode=edit"
# Editor save (correction): views 5000 -> 6000 via the analysis endpoint.
CSRF=$(curl -s -b "$JAR" -c "$JAR" "http://localhost:8123/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&title=Smoke+board&metrics%5Bviews%5D=6000&metrics%5Blikes%5D=300" "http://localhost:8123/boards/1/analysis"
ck "editor save shows corrected views" "6,000" "http://localhost:8123/boards/1"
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
# Viewer role: read-only — analysis POST returns 403 and changes nothing.
# (config.php reads DB_PATH from $TMP/app/.env, so run from the copied app.)
(cd "$TMP/app" && php -r '
require "config.php"; require "src/Database.php"; require "src/Auth.php";
$uid = Auth::createUser("viewer@example.com", "viewer-pass-1", "Viewer");
Database::pdo()->prepare("INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (1,?,?)")->execute([$uid, "viewer"]);
')
JAR2="$TMP/jar2.txt"
CSRF2=$(curl -s -b "$JAR2" -c "$JAR2" "http://localhost:8123/login" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR2" -c "$JAR2" -o /dev/null -X POST -d "csrf=$CSRF2&email=viewer%40example.com&password=viewer-pass-1" "http://localhost:8123/login"
VIEWER_FORBIDDEN=$(curl -s -b "$JAR2" -c "$JAR2" -X POST -d "csrf=x&title=x&metrics%5Bviews%5D=1" "http://localhost:8123/boards/1/analysis")
if echo "$VIEWER_FORBIDDEN" | grep -q "Forbidden"; then echo "PASS viewer analysis POST returns 403"; pass=$((pass+1)); else echo "FAIL viewer analysis POST returns 403 (got: $VIEWER_FORBIDDEN)"; fail=$((fail+1)); fi
ck "board unchanged after viewer 403" "6,000" "http://localhost:8123/boards/1"
echo ""
echo "$pass passed, $fail failed."
[ "$fail" -eq 0 ]
