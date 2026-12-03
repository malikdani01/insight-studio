#!/bin/bash
# Local render verification for the dark board rebuild.
# Boots the app on a throwaway DB, seeds the demo 1.4M board + a
# fetched-style 248-view board with a long hashtag title, then checks
# the rendered HTML section order against the reference screenshots.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
cp -r "$ROOT" "$TMP/app"
cd "$TMP/app" || exit 1
cat > .env <<EOF
APP_URL=http://localhost:8124
DB_PATH=$TMP/app.sqlite
EOF
php bin/migrate.php >/dev/null
php -S localhost:8124 -t public public/index.php >/tmp/insight-verify.log 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
sleep 1
JAR="$TMP/jar.txt"
B=http://localhost:8124
curl -s -b "$JAR" -c "$JAR" -o /dev/null "$B/setup"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/setup" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&name=Verify&email=v@example.com&key_mode=random" "$B/setup"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
# Fetched-style board: long hashtag title (the overflow complaint), 248 views.
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST --data-urlencode "csrf=$CSRF" \
  --data-urlencode "title=#gymgirls #girltrending #workoutfromhome #item_song #fyp" \
  --data-urlencode "views=248" --data-urlencode "likes=40" --data-urlencode "comments=3" \
  --data-urlencode "shares=2" --data-urlencode "saves=1" --data-urlencode "video_duration_s=25.7" \
  --data-urlencode "generate=exact" "$B/boards"
# Demo boards (board 4 = the 1.4M reference video).
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF" "$B/boards/demo"
# Phone fix round: give the fetched-style board a real posted TIME, the
# way the Apify fetch now stores createTime (date + time, app timezone).
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET period_start='2026-12-03 07:49:00' WHERE id=1;"
mkdir -p /tmp/insight-verify
curl -s -b "$JAR" "$B/boards/4?tab=overview" -o /tmp/insight-verify/demo-overview.html
curl -s -b "$JAR" "$B/boards/4?tab=viewers" -o /tmp/insight-verify/demo-viewers.html
curl -s -b "$JAR" "$B/boards/4?tab=engagement" -o /tmp/insight-verify/demo-engagement.html
curl -s -b "$JAR" "$B/boards/1?tab=overview" -o /tmp/insight-verify/min-overview.html
curl -s -b "$JAR" "$B/boards/1?mode=edit" -o /tmp/insight-verify/min-editor.html
echo "saved to /tmp/insight-verify/"
cp "$TMP/app/public/assets/css/app.css" /tmp/app-css-check.css
python3 - "$@" <<'PY'
import re, sys
def load(p):
    with open(p) as f: return f.read()
def idx(h, s):
    i = h.find(s)
    return i if i >= 0 else 999999
def in_order(h, items):
    # sequential search: each item must appear after the previous one
    pos = 0
    for s in items:
        i = h.find(s, pos)
        if i < 0:
            return False
        pos = i + len(s)
    return True
def check(name, ok):
    print(('PASS ' if ok else 'FAIL ') + name)
    return ok
fails = 0
ov = load('/tmp/insight-verify/demo-overview.html')
# Reference order on Overview
order = ['Video analysis', 'bp-thumb', 'Posted on Aug 4, 2026', 'bp-counts', 'bp-tabs',
         'bp-notice', 'Key metrics', 'Video views', '2107h:42m', 'chart-grid',
         'Chart shows the data trend', 'Retention rate', 'On average, viewers watched',
         'Traffic sources', 'Search queries', 'Want more traffic?', 'View data for other posts']
fails += not check('overview sections in reference order', in_order(ov, order))
fails += not check('overview headline 1.4M/11K/66/1,233/738', all(x in ov for x in ['1.4M', '11K', '1,233', '738']))
fails += not check('overview key metrics grid (first card blue)', 'bp-km-cell first' in ov and '0.63%' in ov and '707' in ov)
fails += not check('overview chart right labels 24.3K/16.2K/8.1K', all(x in ov for x in ['24.3K', '16.2K', '8.1K']))
fails += not check('overview notice text', 'not eligible for recommendation in the For You feed' in ov)
fails += not check('overview retention scrubber 00:00 (100%) / 00:48', '00:00 (100%)' in ov and '00:48' in ov)
fails += not check('overview no giant title element', '<h2' not in ov.split('bp-hero')[1].split('bp-tabs')[0] if 'bp-hero' in ov else False)
fails += not check('overview no Stored metrics / Edit board details', 'Stored metrics' not in ov and 'Edit board details' not in ov)
fails += not check('overview dark wrapper', 'class="board-page"' in ov)
fails += not check('overview source line kept', 'Source: DEMO DATA' in ov)
fails += not check('overview date-only posted shows no time', 'Posted on Aug 4, 2026</p>' in ov)
fails += not check('board page has no floating bottom nav', 'class="bottomnav"' not in ov)
fails += not check('board page has no big disclaimer paragraph', 'independent analytics workspace' not in ov)
fails += not check('board page uses no-chrome shell (no nav bottom padding)', 'class="app no-chrome"' in ov)
with open('/tmp/app-css-check.css') as f: css = f.read()
fails += not check('hero thumbnail is reference size (~21% width, 5:6)', 'width:88px' in css and 'max-width:22vw' in css and 'aspect-ratio:5/6' in css)
fails += not check('duration badge fits the small thumbnail', 'font-size:13px' in css)
fails += not check('key metrics tiles are compact with short NA', 'min-height:84px' in css and 'white-space:nowrap' in css)
vw = load('/tmp/insight-verify/demo-viewers.html')
order_v = ['Total viewers', '1.2M', '+1.5K', 'Viewer types', 'New viewers', 'Returning viewers',
           'Gender', 'Male', 'Female', 'Other', 'Age', '18 - 24', 'Locations', 'Egypt',
           'United States', 'Other', '51.9%']
fails += not check('viewers sections in reference order', in_order(vw, order_v))
fails += not check('viewers US row has chevron, Egypt has none', 'data-sheet-open="loc-united-states"' in vw and 'data-sheet-open="loc-egypt"' not in vw)
fails += not check('viewers Others sheet text present', "didn't rank within the top 10" in vw)
fails += not check('viewers cities sheet has Austin + Sauk Rapids', 'Austin' in vw and 'Sauk Rapids' in vw)
fails += not check('viewers segmented bars', 'bp-seg-a' in vw and 'bp-seg-b' in vw)
en = load('/tmp/insight-verify/demo-engagement.html')
fails += not check('engagement top words always shows', 'Top words used in comments' in en and 'Top word insights are not ready yet' in en)
fails += not check('engagement likes card + scrubber', 'Most viewers liked this video at' in en and '00:00 (82%)' in en)
mn = load('/tmp/insight-verify/min-overview.html')
fails += not check('minimal board headline 248/40/3/2/1', all(x in mn for x in ['>248<', '>40<', '>3<', '>2<', '>1<']))
fails += not check('minimal board hides traffic/search/retention', all(x not in mn for x in ['Traffic sources', 'Search queries', 'Retention rate']))
fails += not check('minimal board key metrics show short one-line Not available', '>Not available<' in mn and 'Not available from this data source' not in mn)
fails += not check('minimal board posted time shown', 'Posted on Dec 3, 2026, 7:49 AM</p>' in mn)
fails += not check('minimal board has no bottom nav / no big disclaimer', 'class="bottomnav"' not in mn and 'independent analytics workspace' not in mn)
fails += not check('minimal board hashtag title never rendered as a heading', '#gymgirls' not in re.sub(r'<title>.*?</title>', '', mn, flags=re.S))
ed = load('/tmp/insight-verify/min-editor.html')
fails += not check('editor mode opens with red Save + data points', 'bp-save' in ed and 'Data points' in ed and 'id="editor-form"' in ed)
fails += not check('editor has all sections stacked', all(x in ed for x in ['Key metrics', 'Retention rate', 'Traffic sources', 'Search queries', 'Total viewers', 'Gender', 'Age', 'Locations', 'Top words used in comments', 'Likes']))
print('FAILURES: %d' % fails)
PY
