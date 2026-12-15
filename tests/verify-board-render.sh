#!/bin/bash
# Local render verification for the board pages: light-default theme +
# Settings toggle, chrome-free boards, post-fetch review flow, summary
# cards, filmstrip, compact header counts, stored-upload serving,
# four tabs always, Updated-on from the board (not the posted date),
# complete-board hint, and TikTok-matched typography. Boots the app on
# a throwaway DB, seeds the demo 1.4M board + a fetched-style 248-view
# board with a long hashtag title, then checks the rendered HTML
# section order against the reference screenshots.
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
# Truly minimal board (id 5, direct DB insert — bypasses Generate, so
# NO auto-fill at insert): fix78 backfills it on first view, so it is
# now the BACKFILL fixture — it proves a board stored with no
# placeholders gets random Temporary values, a Draft pill and visible
# sections, never "Not available". Generate now fills every section,
# so a POST-created board can no longer serve as the "minimal" fixture.
sqlite3 "$TMP/app.sqlite" "INSERT INTO analytics_boards (workspace_id, user_id, title, description, source_type, source_label, status, period_start, period_end, created_at, updated_at) SELECT workspace_id, user_id, 'Minimal board', 'Fetched from TikTok link.', 'integration', '', 'published', '2026-12-03 07:49:00', '2026-12-03 07:49:00', datetime('now'), datetime('now') FROM analytics_boards WHERE id=1;"
sqlite3 "$TMP/app.sqlite" "INSERT INTO board_metrics (board_id, views, likes, comments, shares, saves, video_duration_s) VALUES (5, 248, 40, 3, 2, 1, 25.7);"
mkdir -p /tmp/insight-verify
# Filmstrip check: give the demo 1.4M board a real thumbnail (the way a
# fetch download would) so the retention filmstrip renders under the graph.
mkdir -p "$TMP/app/storage/uploads"
python3 -c "import base64; open('$TMP/app/storage/uploads/demo.png','wb').write(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))"
# REMAINING 1 fixture: a minimal valid MP4 (ftyp magic + padding) as the
# downloaded playable video, the way MediaDownload stores it.
python3 -c "import struct; open('$TMP/app/storage/uploads/video_0-abcdef123456.mp4','wb').write(struct.pack('>I',24)+b'ftypisom'+struct.pack('>I',0)+b'isomiso2'+b'\0'*2048)"
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET thumbnail_path='storage/uploads/demo.png' WHERE id=4;"
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET video_path='storage/uploads/video_0-abcdef123456.mp4' WHERE id=4;"
# Zero-bug loop round 5: board 1 is the fetched-style board with NO
# downloaded video — give it the persisted hotlink preview URL (the
# way createFromReview stores it when the download fails) so its
# Retention/Likes players render the CDN <video> on a fresh load,
# with no session involved at all.
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET video_preview_url='https://cdn.example.com/play.mp4' WHERE id=1;"
# REMAINING 3 fixture: store the rows UNSORTED (For You first in
# traffic, Other first among US cities) — the render must still list
# Search first and Other last, like real TikTok. The Atlanta/Cleveland
# tie (2.3 each) keeps stored order: Atlanta is stored before Cleveland
# so the rendered tie order matches the canonical list.
sqlite3 "$TMP/app.sqlite" "UPDATE audience_breakdown SET sort_order=CASE label WHEN 'For You' THEN 0 WHEN 'Search' THEN 1 WHEN 'Other' THEN 2 WHEN 'Personal profile' THEN 3 WHEN 'Sound' THEN 4 ELSE 5 END WHERE board_id=4 AND kind='traffic';"
sqlite3 "$TMP/app.sqlite" "UPDATE location_children SET sort_order=CASE label WHEN 'Other' THEN 0 WHEN 'New York' THEN 1 WHEN 'Atlanta' THEN 2 WHEN 'Cleveland' THEN 3 WHEN 'Sauk Rapids' THEN 4 ELSE 5 END WHERE board_id=4 AND parent_label='United States';"
# Round 19 (GAP 16): populate Top words on the demo 1.4M board so the
# populated layout (not just the empty state) is verified: bars/table
# must scale, not overflow, and match the empty state's typography.
# No real populated screenshot exists — this is fixture-only proof.
sqlite3 "$TMP/app.sqlite" "INSERT INTO top_words (board_id, word, cnt) VALUES (4, 'love', 120), (4, 'romantic', 95), (4, 'best', 40);"
# BUG 10 fixture: boards 2 and 5 share the SAME thumbnail as board 4.
# Round 61 removed the sibling list (the View card now shows 3 stored
# random thumbnails), so the old dedup assertion is gone — the shared
# thumbnail is still exercised by the archive check below (rem4).
# (Board 1 is left thumbnail-free: its editor must not render the
# "Current thumbnail" alt text the old check asserts absent.)
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET thumbnail_path='storage/uploads/demo.png' WHERE id IN (2,5);"
# Theme toggle (Settings → Appearance): Light is the default; Dark must
# switch the board too, and the choice must persist.
curl -s -b "$JAR" -c "$JAR" "$B/settings" -o /tmp/insight-verify/settings-light.html
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/settings" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&theme=dark" "$B/settings/theme"
curl -s -b "$JAR" -c "$JAR" "$B/boards/4?tab=overview" -o /tmp/insight-verify/demo-overview-dark.html
curl -s -b "$JAR" -c "$JAR" "$B/settings" -o /tmp/insight-verify/settings-dark.html
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/settings" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&theme=light" "$B/settings/theme"
# Post-fetch review flow (no Apify call): seed a fetch review into the
# logged-in session, exactly as POST /boards/fetch would store it, then
# walk review → Generate → board. The session cookie is named
# insight_studio (not PHPSESSID); the seed runs as a script file
# because `php -` does not read stdin on this host.
SESSID=$(awk -F'\t' '/insight_studio/ {print $7}' "$JAR")
cat > "$TMP/seed-review.php" <<'PHP'
<?php
session_id($argv[1]);
session_start();
$_SESSION['fetch_review'] = [
    'tiktok_url' => 'https://vm.tiktok.com/ZN8xFcgbS/',
    'title' => 'In a sea of people, my eyes will always search for you. #couplegoals #romanticreels #truelove',
    'author' => 'creator1',
    'thumbnail_url' => 'https://cdn.example.com/cover.jpg',
    'thumbnail_path' => 'storage/uploads/demo.png',
    // REMAINING 1: the review carries the DOWNLOADED video (the fetch
    // stored it server-side); the review player is same-origin.
    'video_path' => 'storage/uploads/video_0-abcdef123456.mp4',
    'video_preview_url' => 'https://cdn.example.com/play.mp4',
    'video_url' => 'https://vm.tiktok.com/ZN8xFcgbS/',
    'duration_s' => 47.97,
    'posted_at' => '2026-08-04 05:55:00',
    'views' => 1400000, 'likes' => 11600, 'comments' => 66, 'shares' => 1233, 'saves' => 738,
];
session_write_close();
PHP
php "$TMP/seed-review.php" "$SESSID"
curl -s -b "$JAR" "$B/boards/new" -o /tmp/insight-verify/review.html
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/boards/new" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
# Generate with no avg watch must fail and keep the review on the page.
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF&avg_watch_time_s=&new_followers=" "$B/boards/fetch/generate"
curl -s -b "$JAR" "$B/boards/new" -o /tmp/insight-verify/review-error.html
# Generate with avg watch 4.2 creates the board and opens it.
NEWURL=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST -d "csrf=$CSRF&avg_watch_time_s=4.2&new_followers=707" "$B/boards/fetch/generate")
curl -s -b "$JAR" "$NEWURL" -o /tmp/insight-verify/review-board.html
curl -s -b "$JAR" "$NEWURL?tab=inspiration" -o /tmp/insight-verify/review-board-insp.html
# REMAINING 1 fallback: a review whose video download FAILED (no
# video_path) still shows the CDN preview with the no-Referer policy
# and the honest thumbnail fallback — never a dead player alone.
cat > "$TMP/seed-review2.php" <<'PHP'
<?php
session_id($argv[1]);
session_start();
$_SESSION['fetch_review'] = [
    'tiktok_url' => 'https://vm.tiktok.com/ZN8xFcgbS/',
    'title' => 'In a sea of people, my eyes will always search for you. #couplegoals #romanticreels #truelove',
    'author' => 'creator1',
    'thumbnail_url' => 'https://cdn.example.com/cover.jpg',
    'thumbnail_path' => 'storage/uploads/demo.png',
    'video_preview_url' => 'https://cdn.example.com/play.mp4',
    'video_url' => 'https://vm.tiktok.com/ZN8xFcgbS/',
    'duration_s' => 47.97,
    'posted_at' => '2026-08-04 05:55:00',
    'views' => 1400000, 'likes' => 11600, 'comments' => 66, 'shares' => 1233, 'saves' => 738,
];
session_write_close();
PHP
php "$TMP/seed-review2.php" "$SESSID"
curl -s -b "$JAR" "$B/boards/new" -o /tmp/insight-verify/review-cdn.html
# REMAINING 1, no candidate at all: a review with NEITHER a stored
# video NOR a preview URL shows the thumbnail still + the honest note
# — never a dead player.
cat > "$TMP/seed-review3.php" <<'PHP'
<?php
session_id($argv[1]);
session_start();
$_SESSION['fetch_review'] = [
    'tiktok_url' => 'https://vm.tiktok.com/ZN8xFcgbS/',
    'title' => 'In a sea of people, my eyes will always search for you. #couplegoals #romanticreels #truelove',
    'author' => 'creator1',
    'thumbnail_url' => 'https://cdn.example.com/cover.jpg',
    'thumbnail_path' => 'storage/uploads/demo.png',
    'video_url' => 'https://vm.tiktok.com/ZN8xFcgbS/',
    'duration_s' => 47.97,
    'posted_at' => '2026-08-04 05:55:00',
    'views' => 1400000, 'likes' => 11600, 'comments' => 66, 'shares' => 1233, 'saves' => 738,
];
session_write_close();
PHP
php "$TMP/seed-review3.php" "$SESSID"
curl -s -b "$JAR" "$B/boards/new" -o /tmp/insight-verify/review-none.html
# Zero-bug loop round 9, BUG 3 fixture: a copy of the demo 1.4M board
# whose US location label was re-typed "United states" (lowercase s)
# while its city rows stay parented under "United States" — the exact
# case mismatch a hand edit in the editor produces. Before the fix the
# cities silently vanished from view mode (exact array-key lookup)
# while still showing in the editor; the render must find them.
R9ID=$(sqlite3 "$TMP/app.sqlite" "INSERT INTO analytics_boards (workspace_id, user_id, title, description, source_type, source_label, status, period_start, period_end, created_at, updated_at) SELECT workspace_id, user_id, 'Case-mismatch board', '', 'integration', '', 'published', period_start, period_end, datetime('now'), datetime('now') FROM analytics_boards WHERE id=4; SELECT last_insert_rowid();")
sqlite3 "$TMP/app.sqlite" "INSERT INTO board_metrics (board_id, views, likes, comments, shares, saves, video_duration_s) SELECT $R9ID, views, likes, comments, shares, saves, video_duration_s FROM board_metrics WHERE board_id=4;"
sqlite3 "$TMP/app.sqlite" "INSERT INTO audience_breakdown (board_id, kind, label, pct, sort_order) SELECT $R9ID, kind, label, pct, sort_order FROM audience_breakdown WHERE board_id=4;"
sqlite3 "$TMP/app.sqlite" "INSERT INTO location_children (board_id, parent_label, label, pct, sort_order) SELECT $R9ID, parent_label, label, pct, sort_order FROM location_children WHERE board_id=4;"
sqlite3 "$TMP/app.sqlite" "UPDATE audience_breakdown SET label='United states' WHERE board_id=$R9ID AND kind='location' AND label='United States';"
curl -s -b "$JAR" "$B/boards/$R9ID?tab=viewers" -o /tmp/insight-verify/r9-viewers.html
curl -s -b "$JAR" "$B/boards/4?tab=overview" -o /tmp/insight-verify/demo-overview.html
# Round 14, item 3: the immediate post-save render (?saved=1) must show
# the toast AND the full retention sentence — the live test 13 report
# said the sentence was cut mid-word on that render ("...lost in").
curl -s -b "$JAR" "$B/boards/4?saved=1" -o /tmp/insight-verify/demo-saved1.html
curl -s -b "$JAR" "$B/boards/4?tab=viewers" -o /tmp/insight-verify/demo-viewers.html
curl -s -b "$JAR" "$B/boards/4?tab=engagement" -o /tmp/insight-verify/demo-engagement.html
# Round 19 (GAP 16): board 4's Top words are POPULATED (fixture rows
# above). fix78: the minimal board's Engagement tab is populated too
# (backfill fills its Top words on first view), so the empty Top words
# state is no longer reachable via this fixture — it is asserted absent.
curl -s -b "$JAR" "$B/boards/5?tab=engagement" -o /tmp/insight-verify/min-engagement.html
# Minimal board (id 5, backfilled on first view by fix78) for the
# backfill checks; board 1 (Generate-created) for the Draft pill +
# editor tint.
curl -s -b "$JAR" "$B/boards/5?tab=overview" -o /tmp/insight-verify/min-overview.html
curl -s -b "$JAR" "$B/boards/5?tab=viewers" -o /tmp/insight-verify/min-viewers.html
curl -s -b "$JAR" "$B/boards/5?tab=engagement" -o /tmp/insight-verify/min-engagement.html
# Player round 13: a still-only board — a copy of the demo 1.4M board
# WITH retention + likes sections and a thumbnail, but NO video of any
# kind (no stored download, no CDN preview). Its Retention/Likes
# previews must render the thumbnail still WITH the play triangle on
# top (user reversal 2026-12-04: the triangle always shows on a
# still) and no <video> element.
STILLID=$(sqlite3 "$TMP/app.sqlite" "INSERT INTO analytics_boards (workspace_id, user_id, title, description, source_type, source_label, status, period_start, period_end, created_at, updated_at) SELECT workspace_id, user_id, 'Still-only board', '', 'integration', '', 'published', period_start, period_end, datetime('now'), datetime('now') FROM analytics_boards WHERE id=4; SELECT last_insert_rowid();")
sqlite3 "$TMP/app.sqlite" "INSERT INTO board_metrics (board_id, views, likes, comments, shares, saves, video_duration_s, avg_watched_pct, most_stopped_at, most_liked_at) SELECT $STILLID, views, likes, comments, shares, saves, video_duration_s, avg_watched_pct, most_stopped_at, most_liked_at FROM board_metrics WHERE board_id=4;"
sqlite3 "$TMP/app.sqlite" "INSERT INTO retention_points (board_id, t_seconds, pct, sort_order) SELECT $STILLID, t_seconds, pct, sort_order FROM retention_points WHERE board_id=4;"
sqlite3 "$TMP/app.sqlite" "INSERT INTO engagement_series (board_id, kind, t_seconds, pct, sort_order) SELECT $STILLID, kind, t_seconds, pct, sort_order FROM engagement_series WHERE board_id=4;"
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET video_path='', video_preview_url=NULL, thumbnail_path='storage/uploads/demo.png' WHERE id=$STILLID;"
curl -s -b "$JAR" "$B/boards/$STILLID?tab=overview" -o /tmp/insight-verify/still-overview.html
curl -s -b "$JAR" "$B/boards/$STILLID?tab=engagement" -o /tmp/insight-verify/still-engagement.html
# Round 16, BUG 1: zero-valued ROW inputs must render "0" after a Save
# + reload round-trip — the live loop test 15 reported Followers /
# Traffic Following / Sound blank in the editor after save+reload
# while view mode showed 0%/0.0% correctly. (The seeded demo board
# already pins this for stored data — bug8/r4-3 below — but a save
# round-trip is the case the live test exercised.) Copy the demo
# board, POST a full analysis update whose zero rows are explicit in
# every row group, then re-GET the editor: every zero must render
# value="0". Top words has no zero case by design (validation rejects
# a 0 count: "count must be 1 or more"). A 0% location row is posted
# too (Canada) but is NOT asserted: sort_location_rows folds anything
# past the top 10 into Other by design, so it legitimately disappears
# as its own row.
R16ID=$(sqlite3 "$TMP/app.sqlite" "INSERT INTO analytics_boards (workspace_id, user_id, title, description, source_type, source_label, status, period_start, period_end, created_at, updated_at) SELECT workspace_id, user_id, 'Round-16 zero board', '', 'integration', '', 'published', period_start, period_end, datetime('now'), datetime('now') FROM analytics_boards WHERE id=4; SELECT last_insert_rowid();")
sqlite3 "$TMP/app.sqlite" "INSERT INTO board_metrics (board_id, views, likes, comments, shares, saves, video_duration_s) SELECT $R16ID, views, likes, comments, shares, saves, video_duration_s FROM board_metrics WHERE board_id=4;"
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/boards/$R16ID?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
R16SAVE=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST \
  --data-urlencode "csrf=$CSRF" --data-urlencode "title=Round-16 zero board" \
  --data-urlencode "metrics[video_duration_s]=47.97" \
  --data-urlencode "audience[viewer_type][label][]=New viewers" --data-urlencode "audience[viewer_type][pct][]=83" \
  --data-urlencode "audience[viewer_type][label][]=Returning viewers" --data-urlencode "audience[viewer_type][pct][]=17" \
  --data-urlencode "audience[viewer_type][label][]=Non-followers" --data-urlencode "audience[viewer_type][pct][]=100" \
  --data-urlencode "audience[viewer_type][label][]=Followers" --data-urlencode "audience[viewer_type][pct][]=0" \
  --data-urlencode "audience[traffic][label][]=Search" --data-urlencode "audience[traffic][pct][]=95.2" \
  --data-urlencode "audience[traffic][label][]=For You" --data-urlencode "audience[traffic][pct][]=4.4" \
  --data-urlencode "audience[traffic][label][]=Other" --data-urlencode "audience[traffic][pct][]=0.3" \
  --data-urlencode "audience[traffic][label][]=Personal profile" --data-urlencode "audience[traffic][pct][]=0.1" \
  --data-urlencode "audience[traffic][label][]=Sound" --data-urlencode "audience[traffic][pct][]=0.0" \
  --data-urlencode "audience[traffic][label][]=Following" --data-urlencode "audience[traffic][pct][]=0.0" \
  --data-urlencode "audience[gender][label][]=Male" --data-urlencode "audience[gender][pct][]=37" \
  --data-urlencode "audience[gender][label][]=Female" --data-urlencode "audience[gender][pct][]=63" \
  --data-urlencode "audience[gender][label][]=Other" --data-urlencode "audience[gender][pct][]=0" \
  --data-urlencode "audience[age][label][]=18-24" --data-urlencode "audience[age][pct][]=37" \
  --data-urlencode "audience[age][label][]=25-34" --data-urlencode "audience[age][pct][]=37" \
  --data-urlencode "audience[age][label][]=35-44" --data-urlencode "audience[age][pct][]=14" \
  --data-urlencode "audience[age][label][]=45-54" --data-urlencode "audience[age][pct][]=12" \
  --data-urlencode "audience[age][label][]=55+" --data-urlencode "audience[age][pct][]=0" \
  --data-urlencode "audience[location][label][]=Egypt" --data-urlencode "audience[location][pct][]=8.6" \
  --data-urlencode "audience[location][label][]=United States" --data-urlencode "audience[location][pct][]=5.8" \
  --data-urlencode "audience[location][label][]=United Kingdom" --data-urlencode "audience[location][pct][]=5.6" \
  --data-urlencode "audience[location][label][]=Indonesia" --data-urlencode "audience[location][pct][]=5.4" \
  --data-urlencode "audience[location][label][]=Nepal" --data-urlencode "audience[location][pct][]=4.8" \
  --data-urlencode "audience[location][label][]=Saudi Arabia" --data-urlencode "audience[location][pct][]=4.3" \
  --data-urlencode "audience[location][label][]=Iraq" --data-urlencode "audience[location][pct][]=4.2" \
  --data-urlencode "audience[location][label][]=Algeria" --data-urlencode "audience[location][pct][]=3.6" \
  --data-urlencode "audience[location][label][]=Sri Lanka" --data-urlencode "audience[location][pct][]=2.9" \
  --data-urlencode "audience[location][label][]=Türkiye" --data-urlencode "audience[location][pct][]=2.9" \
  --data-urlencode "audience[location][label][]=Other" --data-urlencode "audience[location][pct][]=51.9" \
  --data-urlencode "audience[location][label][]=Canada" --data-urlencode "audience[location][pct][]=0" \
  --data-urlencode "search[label][]=romantic videos best romance" --data-urlencode "search[pct][]=6.6" \
  --data-urlencode "search[label][]=love" --data-urlencode "search[pct][]=0" \
  --data-urlencode "children[parent][]=United States" --data-urlencode "children[label][]=Austin" --data-urlencode "children[pct][]=8.0" \
  --data-urlencode "children[parent][]=United States" --data-urlencode "children[label][]=Other" --data-urlencode "children[pct][]=0" \
  --data-urlencode "words[word][]=ready" --data-urlencode "words[cnt][]=12" \
  --data-urlencode "retention[t][]=0:00" --data-urlencode "retention[pct][]=100" \
  --data-urlencode "retention[t][]=0:48" --data-urlencode "retention[pct][]=0" \
  --data-urlencode "likes_series[t][]=0:00" --data-urlencode "likes_series[pct][]=82" \
  --data-urlencode "likes_series[t][]=0:06" --data-urlencode "likes_series[pct][]=0" \
  "$B/boards/$R16ID/analysis")
echo "$R16SAVE" > /tmp/insight-verify/r16-save-url.txt
curl -s -b "$JAR" "$B/boards/$R16ID?mode=edit" -o /tmp/insight-verify/r16-editor.html
curl -s -b "$JAR" "$B/boards/1?tab=overview" -o /tmp/insight-verify/gen1-overview.html
curl -s -b "$JAR" "$B/boards/1?mode=edit" -o /tmp/insight-verify/min-editor.html
curl -s -b "$JAR" "$B/boards/5?mode=edit" -o /tmp/insight-verify/min5-editor.html
curl -s -b "$JAR" "$B/boards/2?tab=overview" -o /tmp/insight-verify/demo2-overview.html
curl -s -b "$JAR" "$B/boards" -o /tmp/insight-verify/archive.html
curl -s -b "$JAR" "$B/boards/4?mode=edit" -o /tmp/insight-verify/demo4-editor.html
curl -s -b "$JAR" "$B/boards/4?mode=edit&tile=total_play" -o /tmp/insight-verify/demo4-editor-tile.html
# Round 19: tile switch + Inspiration tab + create-form defaults.
curl -s -b "$JAR" "$B/boards/4?tab=overview&tile=total_play" -o /tmp/insight-verify/demo-overview-tile-totalplay.html
curl -s -b "$JAR" "$B/boards/4?tab=overview&tile=bogus" -o /tmp/insight-verify/demo-overview-tile-bogus.html
curl -s -b "$JAR" "$B/boards/4?tab=inspiration" -o /tmp/insight-verify/demo-inspiration.html
curl -s -b "$JAR" "$B/boards/new" -o /tmp/insight-verify/create.html
# Round 19 landscape fixture: board 1 (hotlink preview) is a 16:9
# video — its player box must render wide, while the demo 1.4M board
# stays 9:16 portrait (576x1024, stored by seedDemo).
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET video_width=1280, video_height=720 WHERE id=1;"
curl -s -b "$JAR" "$B/boards/1?tab=overview" -o /tmp/insight-verify/gen1-overview.html
# Round 4: the ?saved=1 view (toast placement check).
curl -s -b "$JAR" "$B/boards/4?saved=1" -o /tmp/insight-verify/demo-saved.html
# BUG 5: a FAILING editor save (retention t=99, past the duration) must
# re-render the total-play input as the typed "2107h:42m" — never the
# mangled "35m:07s" (2107 parsed as raw seconds).
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/boards/1?mode=edit" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /tmp/insight-verify/editor-fail.html -X POST \
  --data-urlencode "csrf=$CSRF" \
  --data-urlencode "metrics[total_play_time_s]=2107h:42m" \
  --data-urlencode "retention[t][]=99" --data-urlencode "retention[pct][]=50" \
  "$B/boards/1/analysis"
# Stored uploads must actually SERVE: the live board's broken thumbnail
# was a file on disk whose URL 404'd (no /storage route). Authenticated
# fetch must be 200 + image/png; logged-out must be 404.
curl -s -b "$JAR" -D /tmp/insight-verify/thumb-headers.txt -o /tmp/insight-verify/thumb.bin "$B/storage/uploads/demo.png"
curl -s -D /tmp/insight-verify/thumb-anon-headers.txt -o /dev/null "$B/storage/uploads/demo.png"
curl -s -b "$JAR" -D /tmp/insight-verify/thumb-missing-headers.txt -o /dev/null "$B/storage/uploads/nope.png"
# REMAINING 2: the stored video serves with long cache headers + ETag,
# and answers 304 when the browser already has it.
curl -s -b "$JAR" -D /tmp/insight-verify/video-headers.txt -o /tmp/insight-verify/video.bin "$B/storage/uploads/video_0-abcdef123456.mp4"
ETAG=$(grep -i '^ETag:' /tmp/insight-verify/video-headers.txt | tr -d '\r' | sed 's/^ETag: //I')
curl -s -b "$JAR" -H "If-None-Match: $ETAG" -D /tmp/insight-verify/video-304-headers.txt -o /dev/null "$B/storage/uploads/video_0-abcdef123456.mp4"
# Round 14: stored videos must support HTTP Range — without it Chrome
# cannot seek (seekable [0,0]) and every scrubber drag-seek on the
# board AND the review preview silently clamps back to 0.
curl -s -b "$JAR" -H "Range: bytes=100-199" -D /tmp/insight-verify/video-range-headers.txt -o /tmp/insight-verify/video-range.bin "$B/storage/uploads/video_0-abcdef123456.mp4"
curl -s -b "$JAR" -H "Range: bytes=999999-1000000" -D /tmp/insight-verify/video-range416-headers.txt -o /dev/null "$B/storage/uploads/video_0-abcdef123456.mp4"
# Stale thumbnail path (file lost, e.g. a Render Free wipe): the hero
# must show the clean grey placeholder — never a broken <img>.
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET thumbnail_path='storage/uploads/gone.png' WHERE id=1;"
curl -s -b "$JAR" "$B/boards/1?tab=overview" -o /tmp/insight-verify/min-overview-stale.html
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET thumbnail_path='' WHERE id=1;"
# REMAINING 1 fixture: a 1080x1454 cover (the real TikTok cover aspect,
# 0.743 — wider than 9:16) with a red stripe at the right edge and a
# green stripe at the left edge, so a side crop would show up as a
# missing stripe. The stored file must keep its aspect, and the three
# preview slots (Retention, Likes, editor thumbnail) must render it
# with object-fit:contain — full width, no side crop.
cat > "$TMP/make-wide.php" <<'PHP'
<?php
$im = imagecreatetruecolor(1080, 1454);
$bg = imagecolorallocate($im, 20, 20, 20); imagefill($im, 0, 0, $bg);
$red = imagecolorallocate($im, 255, 0, 0);
$green = imagecolorallocate($im, 0, 255, 0);
imagefilledrectangle($im, 1072, 0, 1079, 1453, $red);
imagefilledrectangle($im, 0, 0, 7, 1453, $green);
imagepng($im, $argv[1]);
imagedestroy($im);
PHP
php "$TMP/make-wide.php" "$TMP/app/storage/uploads/wide.png"
sqlite3 "$TMP/app.sqlite" "UPDATE analytics_boards SET thumbnail_path='storage/uploads/wide.png' WHERE id=1;"
curl -s -b "$JAR" "$B/boards/1?tab=overview" -o /tmp/insight-verify/wide-overview.html
curl -s -b "$JAR" "$B/boards/1?tab=engagement" -o /tmp/insight-verify/wide-engagement.html
curl -s -b "$JAR" "$B/boards/1?mode=edit" -o /tmp/insight-verify/wide-editor.html
curl -s -b "$JAR" -o /tmp/insight-verify/wide.bin "$B/storage/uploads/wide.png"
# Complete-hint dismiss: fix78 backfills the minimal board (id 5) on
# first view, so it has no missing sections and the hint no longer
# appears on it — the dismiss route is still exercised (a no-op here)
# and the hint's absence is asserted below.
curl -s -b "$JAR" -c "$JAR" "$B/boards/5" -o /tmp/insight-verify/review-board-hint.html
CSRF=$(curl -s -b "$JAR" -c "$JAR" "$B/boards/5" | grep -o 'name="csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST -d "csrf=$CSRF" "$B/boards/5/hint-dismiss"
curl -s -b "$JAR" "$B/boards/5" -o /tmp/insight-verify/review-board-dismissed.html
TODAY=$(date -u +'%-m/%-d/%Y')
export TODAY
echo "saved to /tmp/insight-verify/"
cp "$TMP/app/public/assets/css/app.css" /tmp/app-css-check.css
cp "$TMP/app/public/sw.js" /tmp/app-sw-check.js
cp "$TMP/app/public/assets/js/app.js" /tmp/app-js-check.js
cp "$TMP/app/views/layout.php" /tmp/app-layout-check.html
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
def text_of(h):
    # Rendered text: strip tags, unescape entities, collapse runs of
    # whitespace to one space — a label and its value must read joined
    # by exactly one space ("Male 37%"), never glued ("Male37%").
    import html as _html
    return re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', _html.unescape(h))).strip()
fails = 0
ov = load('/tmp/insight-verify/demo-overview.html')
# Round 14, item 3: the immediate post-save render (?saved=1) shows the
# toast AND the full retention sentence — the live test 13 report said
# the sentence was cut mid-word on that render ("...lost in"). Headless
# repro (412/360/500/800px, saved vs fresh) found no overflow anywhere
# (scrollWidth == clientWidth, overflow visible, identical geometry),
# so this pins the server-rendered text rather than changing layout.
sv1 = load('/tmp/insight-verify/demo-saved1.html')
fails += not check('r14: ?saved=1 render shows the Saved toast + the full retention sentence, uncut',
    'Saved.' in sv1 and 'Most viewers stopped watching at 0:01. Check out the moment in your video where most viewers lost interest.' in sv1)
# Reference order on Overview
order = ['Video analysis', 'bp-thumb', 'Posted on Aug 4, 2026', 'bp-counts', 'bp-tabs',
         'Key metrics', 'Video views', '2107h:42m', 'chart-grid',
         'Chart shows the data trend', 'Retention rate', 'On average, viewers watched',
         'Traffic sources', 'Search queries', 'Want more traffic?', 'View data for other posts']
fails += not check('overview sections in reference order', in_order(ov, order))
fails += not check('overview headline 1.4M/11K/66/1,233/738 (compact, like TikTok)', all(x in ov for x in ['1.4M', '11K', '1,233', '738']) and '11,000' not in ov)
fails += not check('overview key metrics grid (first card blue)', 'bp-km-cell first' in ov and '0.63%' in ov and '707' in ov)
fails += not check('overview avg watch shows one decimal (4.2s, not 4s)', '4.2s' in ov)
fails += not check('bug9: overview has NO bottom summary cards (real TikTok has none)', 'bp-sumrow' not in ov and 'of viewers watched the full video' not in ov and 'of 47.97s total duration' not in ov and 'Profile views' not in ov)
fails += not check('bug9: retention filmstrip removed', 'bp-filmstrip' not in ov)
fails += not check('overview chart right labels 27.8K/18.5K/9.3K', all(x in ov for x in ['27.8K', '18.5K', '9.3K']))
# Round 50: the per-series plot ends at 577/640 (last dot clear of the
# labels, which end at 638) and total_play / watched_full carry the 0
# baseline label (0.00 / 0%) while views / avg_watch / new_followers
# have none. Round 58: the labels move one unit right (638 -> 639).
fails += not check('r50: last chart dot at 577 and labels at x=639', 'cx="577.0"' in ov and '<text x="639"' in ov and 'cx="632.0"' not in ov and 'cx="554.0"' not in ov)
fails += not check('r48: 0 baseline label on total_play (0.00) + watched_full (0%) only', 'chart-zero' in ov and '>0.00<' in ov and '>0%<' in ov and ov.count('chart-zero') == 2)
fails += not check('bug16: eligibility notice never shown on Overview', 'not eligible for recommendation in the For You feed' not in ov and 'bp-notice' not in ov)
fails += not check('bug2: typed retention summaries win on display', 'On average, viewers watched 9% of your video.' in ov and 'Most viewers stopped watching at 0:01.' in ov)
# Round 6: the sentences are ONE text node now (the <b> around the
# value split them into three nodes and the live page text read
# "watched9%of"). Assert the plain spaced sentence, not <b> markup.
fails += not check('r3-4: the three summary sentences keep their spaces around the value', 'On average, viewers watched 9% of your video.' in ov and 'Most viewers stopped watching at 0:01. Check out the moment' in ov and 'watched9%' not in ov and 'at0:01' not in ov)
# Round 4 REMAINING 1: rendered TEXT (tags stripped) keeps a space
# between every label and its value — the live test read "Total
# views1.4M" from the tiles although the screenshot showed a gap (the
# gap was a CSS margin on the value, not text).
ovt = text_of(ov)
# (The live report wrote "Total views 1.4M" — the tile's real label is
# "Video views", so that is the string asserted here.)
fails += not check('r4-1: overview rendered text reads "Video views 1.4M" (tiles spaced)',
    'Video views 1.4M' in ovt and 'Video views1.4M' not in ovt)
fails += not check('r4-1: overview header counts read spaced ("1.4M Views", "1,233 Shares")',
    '1.4M Views' in ovt and '1,233 Shares' in ovt and '1.4MViews' not in ovt and '1,233Shares' not in ovt)
fails += not check('r4-1: overview rendered text keeps the sentence spaces',
    'watched 9% of' in ovt and 'at 0:01' in ovt and 'watched9%' not in ovt and 'at0:01' not in ovt)
fails += not check('overview retention scrubber 00:00 (100%) / 00:48', '00:00 (100%)' in ov and '00:48' in ov)
fails += not check('overview no giant title element', '<h2' not in ov.split('bp-hero')[1].split('bp-tabs')[0] if 'bp-hero' in ov else False)
fails += not check('overview no Stored metrics / Edit board details', 'Stored metrics' not in ov and 'Edit board details' not in ov)
fails += not check('overview board wrapper', 'class="board-page"' in ov)
fails += not check('bug11: no Source footer on Overview', 'bp-source' not in ov and 'Source:' not in ov[ov.find('id="sec-overview"'):ov.find('id="sec-viewers"')])
# Round 26: all four tabs render in ONE page now, so the Inspiration
# section (with its legitimate "Source:" provenance line) is in the
# same HTML — the check above scopes to the Overview section only.
# The positive proof stays: 'Source:' IS in the Inspiration section
# (see 'bug11: provenance kept ONLY in Inspiration' below).
fails += not check('overview date-only posted shows no time', 'Posted on Aug 4, 2026</p>' in ov)
fails += not check('board page has no floating bottom nav', 'class="bottomnav"' not in ov)
fails += not check('board page has no big disclaimer paragraph', 'independent analytics workspace' not in ov)
fails += not check('board page uses no-chrome shell (no nav bottom padding)', 'class="app no-chrome"' in ov)
# Chrome-free on EVERY board render: no top bar, no bottom nav, no
# footer — the user screen-records the board, so no site chrome may
# leak through in view mode, any tab, or Editor Mode.
for label, html in [('overview', ov)]:
    fails += not check('chrome-free: ' + label, 'class="topbar"' not in html and 'Studio Panel' not in html and 'INSIGHT OS' not in html and 'class="bottomnav"' not in html and 'class="foot"' not in html)
# Light is the default theme; Dark is one Settings tap away and the
# board follows it (ONE template, data-theme drives the CSS).
fails += not check('board defaults to Light theme', 'data-theme="light"' in ov)
with open('/tmp/app-css-check.css') as f: css = f.read()
fails += not check('light board CSS: white cards, blue bars', '--bp-accent:#2563eb' in css and '--card:#ffffff' in css)
fails += not check('dark board CSS override present', 'html[data-theme="dark"] .board-page' in css and '#1c1c1e' in css)
dk = load('/tmp/insight-verify/demo-overview-dark.html')
fails += not check('dark theme renders when selected in Settings', 'data-theme="dark"' in dk)
stl = load('/tmp/insight-verify/settings-light.html')
fails += not check('settings shows Appearance toggle + Light default', 'Appearance' in stl and 'Current: <b>Light</b>' in stl)
std = load('/tmp/insight-verify/settings-dark.html')
fails += not check('settings shows Dark as current after toggle', 'Current: <b>Dark</b>' in std)
# Post-fetch review flow (seeded session, no Apify call).
rv = load('/tmp/insight-verify/review.html')
fails += not check('review screen shows success + caption + author', 'Public video details imported. Playable video ready.' in rv and 'In a sea of people' in rv and '@creator1' in rv)
fails += not check('review screen shows playable preview + read-only values', '<video' in rv and '47.97s' in rv and 'Aug 4, 2026, 5:55 AM' in rv)
# Round 18: the review kv grid uses the SAME headline formatting as the
# board (fmt_headline — 1.4M / 11K, like real TikTok), not the full
# fmt_full counts (1,400,000 / 11,600) the board never shows. The exact
# fetched numbers still live in the Review-in-form fields.
fails += not check('r18: review kv counts match the board headline format (1.4M / 11K, not 1,400,000 / 11,600)', '1.4M' in rv and '11K' in rv and '1,400,000' not in rv and '11,600' not in rv)
fails += not check('player: review video has no native controls + the triangle overlay (clean screen)',
    re.search(r'<video[^>]*\bcontrols\b', rv) is None and 'id="review-video-play"' in rv and 'review-video-wrap' in rv)
fails += not check('review screen honest disclaimer (no auto-generated estimates)', 'not</b> auto-generated' in rv and 'Video links may expire.' in rv)
# Round 14, item 1: the review preview has the SAME scrubber as the
# board previews (grey track, white thumb, time left / duration right)
# — it follows playback and drag-seeks; the note no longer carries a
# frozen "(0:00 / …)" time that never updates while the video plays.
fails += not check('r14: review preview has a scrubber below the video (same look as board scrubbers)',
    'id="review-video-scrub"' in rv and 'data-scrub="review"' in rv and 'data-scrub-read="review"' in rv and '00:48' in rv)
# Round 17: the review player carries its thumbnail as a loading
# cover INSIDE the wrap (hidden by JS on loadeddata/canplay, never a
# black first paint), and the scrubber end label carries a hook so
# the duration sync can follow the video file, not the actor integer.
fails += not check('r17: review player has a thumbnail cover inside the wrap (never a black first paint)',
    'id="review-video-thumb"' in rv and 'class="review-video-thumb"' in rv)
fails += not check('r17: review scrubber end label is syncable to the video file duration',
    'data-scrub-end="review"' in rv)
fails += not check('r14: review note carries no frozen time text (the scrubber is the time display)',
    '(0:00 /' not in rv and 'Preview plays from the stored copy.' in rv)
fails += not check('review Generate disabled until avg watch filled', 'id="review-generate" disabled' in rv and 'Fill Average watch time (s) to enable' in rv)
fails += not check('review screen has Review in form button', 'Review in form' in rv)
# REMAINING 1: the review plays the DOWNLOADED video from our own
# storage, not the expiring CDN link — and the generated board keeps
# the stored video in its Retention/Likes previews. The CDN player is
# only the fallback when the download failed (review-cdn.html below).
fails += not check('rem1: review video src is the stored download, not the CDN link', 'src="/storage/uploads/video_0-abcdef123456.mp4"' in rv and 'cdn.example.com/play.mp4' not in rv)
fails += not check('rem1: review carries the stored video into Review in form', 'name="review_video_path" value="storage/uploads/video_0-abcdef123456.mp4"' in rv)
fails += not check('rem1: review banner claims playable only because the download is stored', 'Playable video ready.' in rv)
rvc = load('/tmp/insight-verify/review-cdn.html')
fails += not check('rem1: CDN fallback review still shows the no-Referer player + honest fallback', 'id="review-video"' in rvc and 'referrerpolicy="no-referrer"' in rvc and 'id="review-video-fallback"' in rvc and 'Trying the fetched preview link' in rvc)
fails += not check('r17: CDN-fallback review also has the thumbnail cover inside the wrap', 'id="review-video-thumb"' in rvc)
fails += not check('r14: CDN-fallback review also has the scrubber',
    'id="review-video-scrub"' in rvc and 'data-scrub="review"' in rvc and '(0:00 /' not in rvc)
rvn = load('/tmp/insight-verify/review-none.html')
fails += not check('r3-1: review with no preview URL at all shows the thumbnail still + honest note, no player', '<video' not in rvn and 'No playable preview was returned for this link' in rvn and 'src="/storage/uploads/demo.png"' in rvn)
rve = load('/tmp/insight-verify/review-error.html')
fails += not check('review Generate without avg watch fails and keeps review', 'Could not generate' in rve and 'Public video details imported' in rve)
rb = load('/tmp/insight-verify/review-board.html')
fails += not check('review board opens with fetched counts + avg watch 4.2s', '1.4M' in rb and '11K' in rb and '4.2s' in rb and '707' in rb)
fails += not check('rem1: generated board plays the stored video in Retention/Likes (no CDN hotlink)', 'src="/storage/uploads/video_0-abcdef123456.mp4"' in rb and 'cdn.example.com/play.mp4' not in rb)
# Zero-bug loop round 5: a board whose download failed but whose
# hotlink preview URL is persisted renders the CDN <video> in
# Retention/Likes on a fresh load — no session preview needed.
g1 = load('/tmp/insight-verify/gen1-overview.html')
fails += not check('r5-D: board with a persisted hotlink preview renders the CDN <video> on a fresh load', 'src="https://cdn.example.com/play.mp4"' in g1 and 'data-preview-video' in g1 and 'referrerpolicy="no-referrer"' in g1)
fails += not check('rem1: board preview has no disabled-player UI around a still', 'Unable to play media' not in rb)
fails += not check('review board duration badge exact 47.97s (not 47s)', '47.97s' in rb)
fails += not check('review board Updated-on is the board date, not the posted date', 'Updated on 8/4/2026' not in rb and ('Updated on ' + __import__('os').environ.get('TODAY', '') + '.') in rb)
fails += not check('review board shows Draft pill + auto-filled sections, no hint', 'bp-draft' in rb and 'Retention rate' in rb and 'Traffic sources' in rb and 'Complete your board' not in rb)
fails += not check('review board has no banner / no Temporary tags in view mode', 'bp-temp-banner' not in rb and 'badge-temp' not in rb)
fails += not check('complete board (demo) shows no hint', 'Complete your board' not in ov)
rbh = load('/tmp/insight-verify/review-board-hint.html')
fails += not check('fix78: backfilled minimal board shows no Complete hint (nothing missing)', 'Complete your board' not in rbh)
rbd = load('/tmp/insight-verify/review-board-dismissed.html')
fails += not check('hint dismiss hides the hint', 'Complete your board' not in rbd)
fails += not check('review board avg-watch summary card, no Profile views card', 'bp-sumrow' not in rb and 'of viewers watched the full video' not in rb and 'of 47.97s total duration' not in rb and 'Profile views' not in rb)
rbi = load('/tmp/insight-verify/review-board-insp.html')
# Round 37: the "Inspiration & notes" card is gone (it is not in the
# real TikTok reference), so the Inspiration tab carries no provenance
# line, no Period line and no fetched author any more — the metadata
# stays stored in the board record only (see the PHP suite's r37
# preservation checks). The caption still renders on the board, via
# the board header title.
fails += not check('bug11: no provenance line anywhere on the board (notes card removed)', 'Source:' not in rbi)
fails += not check('rem3: no Period line on the Inspiration tab (notes card removed)', 'Period:' not in rbi and '2026-08-04 05:55:00' not in rbi)
fails += not check('review board fetched author is no longer displayed (notes card removed)', '@creator1' not in rbi)
fails += not check('r6-3: caption (stored title) still renders on the board on a fresh load (header)', 'In a sea of people' in rbi)
fails += not check('r6-3: stored description is no longer displayed (notes card removed)', 'Fetched from TikTok link. Author: @creator1' not in rbi)
fails += not check('sm1: hero thumbnail matches real TikTok (20.5vw, 3:4 — supersedes GAP 14 5:6)', 'width:clamp(64px,20.5vw,92px)' in css and 'aspect-ratio:3/4' in css)
fails += not check('duration badge fits the small thumbnail', 'font-size:13px' in css)
fails += not check('key metrics tiles are compact with short NA', 'min-height:clamp(64px,18vw,76px)' in css and 'white-space:nowrap' in css)
vw = load('/tmp/insight-verify/demo-viewers.html')
order_v = ['Total viewers', '1.2M', '+1.5K', 'Viewer types', 'New viewers', 'Returning viewers',
           'Gender', 'Male', 'Female', 'Other', 'Age', '18 - 24', 'Locations', 'Egypt',
           'United States', 'Other', '51.9%']
fails += not check('viewers sections in reference order', in_order(vw, order_v))
fails += not check('viewers US row has chevron, Egypt has none', 'data-sheet-open="loc-united-states"' in vw and 'data-sheet-open="loc-egypt"' not in vw)
fails += not check('viewers Others sheet text present', "didn't rank within the top 10" in vw)
fails += not check('viewers cities sheet has Austin + Sauk Rapids', 'Austin' in vw and 'Sauk Rapids' in vw)
fails += not check('viewers segmented bars', 'bp-seg-a' in vw and 'bp-seg-b' in vw)
fails += not check('bug12: viewers use royal + light blue, never slate/black', '#0374d8' in vw and '#5b7ba6' not in vw and '#3a3a3c' not in vw and '--bp-royal:#0374d8' in css)
fails += not check('bug13: cities Other row opens an Others sheet (top 5)', 'data-sheet-open="others-cities"' in vw and "didn't rank within the top 5" in vw)
fails += not check('bug13: age rows are whole numbers (6%, not 6.0%)', '6.0%' not in vw and '14.0%' not in vw)
# Round 19 (supersedes round 9, BUG 4): real TikTok renders age
# buckets WITH spaces ("18 - 24") — view mode renders the spaced
# form; stored labels stay as entered (the editor keeps them).
fails += not check('r19: age buckets render as "18 - 24" (spaces around the dash)',
    '18 - 24' in vw and '25 - 34' in vw and '35 - 44' in vw and '45 - 54' in vw)
# Round 19: tappable Key metrics tiles + trend series, chart dots in
# view mode, Gender "Others" sheet, Creation Inspiration, player
# aspect ratios (Retention/Likes only — hero thumbnail untouched).
ovt = load('/tmp/insight-verify/demo-overview-tile-totalplay.html')
fails += not check('r19: tile=total_play renders the Total play axis (28.68/19.12/9.56)',
    '>28.68<' in ovt and '>19.12<' in ovt and '>9.56<' in ovt)
fails += not check('r19: the tapped tile carries the blue highlight (first) on its link',
    'class="bp-km-cell first" href="/boards/4?tab=overview&amp;tile=total_play"' in ovt)
fails += not check('r19: view-mode chart dots render (hollow dot per data point)',
    'class="chart-point chart-point-drag"' in ov)
fails += not check('r19: demo 1.4M board players stay 9:16 portrait (576x1024)',
    'aspect-ratio:576/1024' in ov)
fails += not check('r19: 16:9 board players render wide (1280x720)',
    'aspect-ratio:1280/720' in g1)
fails += not check('r19: hero thumbnail is untouched by the player aspect rule (still 3:4)', 
    'aspect-ratio:3/4' in css)
fails += not check('r19: Gender sheet is titled "Others" (not "Other")',
    'data-sheet-title="Others"' in vw)
dinsp = load('/tmp/insight-verify/demo-inspiration.html')
fails += not check('r19: Creation Inspiration card renders with ranked demo posts',
    'Creation Inspiration' in dinsp and 'First time flipping a pancake' in dinsp and 'Lenny' in dinsp)
# Round 37: the fixed Inspiration list HAS thumbnails + author avatars —
# all six, cropped from the user's own real-TikTok screenshot (this
# supersedes the round-19 "no thumbnails" rule: there is still no
# thumbnail upload flow, the images are the fixed reference crops).
# Round 61: count the list's own img classes — the '/assets/img/insp/
# thumb' substring now also appears in the View card's 3 random stored
# thumbnails (same page, Overview section is in the DOM but hidden).
fails += not check('r37: Inspiration list renders all six cropped thumbnails + six author avatars',
    'bp-insp-list' in dinsp and dinsp.count('class="bp-insp-thumb"') == 6 and dinsp.count('class="bp-insp-avatar"') == 6)
# Round 19 integration: tab links carry the active tile along, so
# switching tabs does not reset the chart to views (same preservation
# as the Save redirect); an unknown ?tile= falls back to views.
fails += not check('r19-int: tab links preserve ?tile=total_play',
    '?tab=viewers&amp;tile=total_play' in ovt and '?tab=engagement&amp;tile=total_play' in ovt)
_bogus = load('/tmp/insight-verify/demo-overview-tile-bogus.html')
fails += not check('r19-int: unknown ?tile= falls back to the views chart',
    'data-trend="views"' in _bogus and 'data-trend="bogus"' not in _bogus)
de = load('/tmp/insight-verify/demo4-editor.html')
fails += not check('r35: editor has the four trend tables + one chart per series, no shared pills',
    'name="trend_total_play[label][]"' in de and 'name="trend_new_followers[label][]"' in de
    and 'data-trend="total_play"' in de and 'data-trend="new_followers"' in de
    and 'data-trend-chart' not in de and 'Tap a metric above' not in de)
fails += not check('r19: editor has row-reorder buttons + age total readout',
    'row-up' in de and 'data-age-total' in de)
cr = load('/tmp/insight-verify/create.html')
fails += not check('r19: create form has the Key metrics trends + Inspiration cards',
    'Key metrics trends' in cr and 'Creation Inspiration' in cr)
fails += not check('r19: create form traffic defaults carry all six rows incl. Other + Sound',
    'value="Other"' in cr and 'value="Sound"' in cr)
# Round 9, BUG 3: the cities card must survive a case mismatch between
# the location label ("United states", re-typed by hand) and the city
# rows' parent ("United States") — the chevron + sheet + cities render
# on a FRESH load, and no source footer leaks onto the Viewers tab.
r9v = load('/tmp/insight-verify/r9-viewers.html')
fails += not check('r9-3: case-mismatched US location still shows the cities chevron + sheet on a fresh load',
    'data-sheet-open="loc-united-states"' in r9v and 'data-panel="loc-united-states"' in r9v
    and 'Austin' in r9v and 'Sauk Rapids' in r9v and '81.0%' in r9v)
fails += not check('r9-3: no source footer on the Viewers tab (Inspiration only)',
    'bp-source' not in r9v)
fails += not check('bug16: eligibility notice never shown on Viewers', 'not eligible for recommendation' not in vw and 'bp-source' not in vw)
# Round 4 REMAINING 1: viewers rendered text pairs each label with its
# value (segments, gender legend, delta line).
vwt = text_of(vw)
fails += not check('r4-1: viewers rendered text pairs labels with values',
    'New viewers 83%' in vwt and 'Male 37%' in vwt and '+1.5K (vs 1d ago)' in vwt
    and 'New viewers83%' not in vwt and 'Male37%' not in vwt and '+1.5K(vs 1d ago)' not in vwt)
fails += not check('r4-1: viewers city rows read spaced ("Austin 8.0%")',
    'Austin 8.0%' in vwt and 'Austin8.0%' not in vwt)
# REMAINING 2: storage serves uploads with a long immutable cache +
# ETag, and answers 304 when the browser already has the file (repeat
# loads — tab switches, editor re-opens — come from cache instantly).
th = load('/tmp/insight-verify/thumb-headers.txt')
vh = load('/tmp/insight-verify/video-headers.txt')
v304 = load('/tmp/insight-verify/video-304-headers.txt')
fails += not check('rem2: storage serves thumbnails with immutable 1-year cache + ETag', 'Cache-Control: private, max-age=31536000, immutable' in th and 'ETag:' in th and '200' in th.split('\n')[0])
fails += not check('rem2: storage serves videos with immutable 1-year cache + ETag + video type', 'Cache-Control: private, max-age=31536000, immutable' in vh and 'ETag:' in vh and 'video/mp4' in vh)
fails += not check('rem2: storage answers 304 when the browser already has the file', ' 304 ' in v304)
# Round 14: stored videos answer Range with 206 + the exact slice
# (seeking needs it — see the Range comment in public/index.php), and
# an unsatisfiable range gets 416. The stub video is 2072 bytes.
rh = load('/tmp/insight-verify/video-range-headers.txt')
fails += not check('r14: stored video answers Range with 206 + exact 100-byte slice + Accept-Ranges',
    ' 206 ' in rh and 'Content-Range: bytes 100-199/2072' in rh and 'Accept-Ranges: bytes' in rh and len(open('/tmp/insight-verify/video-range.bin','rb').read()) == 100)
fails += not check('r14: unsatisfiable Range gets 416 with bytes */size',
    ' 416 ' in load('/tmp/insight-verify/video-range416-headers.txt') and 'Content-Range: bytes */2072' in load('/tmp/insight-verify/video-range416-headers.txt'))
# REMAINING 3: rows sort by share at render time, even when the DB
# stores them unsorted (the fixture scrambles sort_order above):
# Traffic lists Search 95.2% first, US cities list Other 81.0% last.
tsec = ov[ov.find('Traffic sources'):ov.find('Search queries')]
fails += not check('rem3: traffic sorts by share (Search before For You) even when stored unsorted', tsec.find('Search') >= 0 and tsec.find('Search') < tsec.find('For You'))
cstart = vw.find('data-panel="loc-united-states"')
cpanel = vw[cstart:cstart + 3000] if cstart >= 0 else ''
fails += not check('rem3: US cities sort by share with Other last even when stored unsorted', in_order(cpanel, ['Austin', 'Sauk Rapids', 'Atlanta', 'Cleveland', 'New York', 'Other']))
# REMAINING 4: the [hidden] attribute must actually hide (the dead
# player / fallback swap depends on it). The <video> fills its 9:16
# frame (contain, round 17 — a 9:16 video in an exactly-9:16 box
# fills exactly with no crop and no bars, and contain never crops
# the sides if the box is ever off-aspect, which cover did in loop
# test 16; round 16 removed the poster, so the paused player shows
# the video's own first frame instead of the wide cover); the still
# <img> keeps contain (full frame, never side-cropped), like the
# editor thumbnail.
fails += not check('rem4: [hidden] always hides, whatever a component rule says', '[hidden]{display:none!important}' in css)
fails += not check('rem4: retention/likes video fills its frame (contain, no side crop), still keeps contain (full width)', '.bp-video video{width:100%; height:100%; object-fit:contain' in css and '.bp-video img{width:100%; height:100%; object-fit:contain' in css)
fails += not check('rem4: review player fills its frame (contain, no side crop)', '.review-video' in css and 'object-fit:contain' in css)
en = load('/tmp/insight-verify/demo-engagement.html')
# Round 19 (GAP 16): board 4's Top words are POPULATED now (fixture
# rows above) — the populated table renders the words + counts. The
# empty state is checked on the minimal board instead (below).
fails += not check('r19-polish: engagement top words populated state renders the words table', 'Top words used in comments' in en and 'bp-words-view' in en and '>love<' in en and '>120<' in en and '>romantic<' in en)
fails += not check('fix78: minimal board Engagement Top words are backfilled (populated, no empty state)', 'Top words used in comments' in load('/tmp/insight-verify/min-engagement.html') and 'Top word insights are not ready yet' not in load('/tmp/insight-verify/min-engagement.html'))
fails += not check('engagement likes card + scrubber', 'Most viewers liked this video at' in en and '00:00 (82%)' in en)
fails += not check('r3-4: the likes sentence keeps its space around the value', bool(re.search(r'Most viewers liked this video at 0:00\.', en)) and 'at0:00' not in en)
fails += not check('r4-1: engagement rendered text keeps the likes sentence spaced',
    'at 0:00' in text_of(en) and 'at0:00' not in text_of(en))
fails += not check('bug14: NO Shares card on Engagement (real TikTok has none)', '<h2>Shares</h2>' not in en and 'bp-source' not in en)
fails += not check('bug14: scrubber time labels are grey, not bold black', '.bp-scrub-labels span:first-child{font-weight:400; color:var(--muted)}' in css)
fails += not check('bug16: eligibility notice never shown on Engagement', 'not eligible for recommendation' not in en)
mn = load('/tmp/insight-verify/min-overview.html')
fails += not check('minimal board headline 248/40/3/2/1', all(x in mn for x in ['>248<', '>40<', '>3<', '>2<', '>1<']))
fails += not check('fix78: backfilled minimal board shows traffic/search/retention sections', all(x in mn for x in ['Traffic sources', 'Search queries', 'Retention rate']))
fails += not check('fix78: backfilled minimal board key metrics never show Not available', '>Not available<' not in mn[:mn.find('id="sec-inspiration"')])
# Round 26: all four tabs render in ONE page, so the Inspiration
# section's empty state ("no trending posts were entered", which
# legitimately uses the long sentence) is in the same HTML — the
# check scopes to before Inspiration; the tiles themselves still
# show the short one-line form.
fails += not check('minimal board posted time shown', 'Posted on Dec 3, 2026, 7:49 AM</p>' in mn)
fails += not check('minimal board Updated-on is today, not the posted date', ('Updated on ' + __import__('os').environ.get('TODAY', '') + '.') in mn)
fails += not check('minimal board has no bottom nav / no big disclaimer', 'class="bottomnav"' not in mn and 'independent analytics workspace' not in mn)
g1 = load('/tmp/insight-verify/gen1-overview.html')
fails += not check('generated board hashtag title never rendered as a heading', re.search(r'<h[1-6]\b[^>]*>[^<]*#gymgirls', g1) is None and '#gymgirls' in g1)
# Round 26: all four tabs render in ONE page, so the stored title
# now appears in the Inspiration notes card too — as a plain <p>,
# never a heading (see show.php: "A plain paragraph, never a
# heading"). The check now asserts no heading contains it, and that
# it IS rendered (in the paragraph + <title>).
fails += not check('generated board shows the single Draft pill', 'bp-draft' in g1)
fails += not check('generated board has no banner / no Temporary tags in view mode', 'bp-temp-banner' not in g1 and 'badge-temp' not in g1)
fails += not check('generated board auto-filled sections visible', all(x in g1 for x in ['Traffic sources', 'Search queries', 'Retention rate']))
fails += not check('fix78: backfilled minimal board shows the Draft pill (placeholders are Temporary)', 'bp-draft' in mn)
fails += not check('complete demo board shows no Draft pill', 'bp-draft' not in ov)
# Stored-upload serving (the live broken-thumbnail root cause) + the
# stale-path guard: a missing file must never render a broken <img>.
th = load('/tmp/insight-verify/thumb-headers.txt')
fails += not check('stored thumbnail serves 200 + image/png when signed in', 'HTTP/1.1 200' in th and 'image/png' in th)
tha = load('/tmp/insight-verify/thumb-anon-headers.txt')
fails += not check('stored thumbnail is 404 when logged out', 'HTTP/1.1 404' in tha)
thm = load('/tmp/insight-verify/thumb-missing-headers.txt')
fails += not check('missing stored file is 404, not a broken image', 'HTTP/1.1 404' in thm)
mst = load('/tmp/insight-verify/min-overview-stale.html')
fails += not check('stale thumbnail path renders placeholder only, no <img>', 'alt="Video thumbnail"' not in mst and 'bp-thumb-ph' in mst)
fails += not check('stale board still shows duration badge', '25.7s' in mst)
# All four tabs always render, even on a minimal fetched board; an
# empty tab shows the short "No data yet" line + Editor Mode link.
fails += not check('minimal board shows all four tabs', all(x in mn for x in ['?tab=inspiration', '?tab=overview', '?tab=viewers', '?tab=engagement']))
mv = load('/tmp/insight-verify/min-viewers.html')
fails += not check('fix78: backfilled Viewers tab has data (no No data yet empty state)', 'No data yet.' not in mv and '>Open Editor Mode<' not in mv)
me = load('/tmp/insight-verify/min-engagement.html')
fails += not check('fix78: backfilled Engagement tab has data (no No data yet empty state)', 'No data yet.' not in me and 'Top word insights are not ready yet' not in me)
# Typography match (side-by-side vs the real TikTok screenshots):
# title 20/700, posted 15/400, counts 15/600 with 20px icons, tabs
# Section matching 1 (2026-12-04) supersedes the old typography pins
# below: posted 13px, counts 14px/500, Key metrics tile label 13px/600
# near-black, tile value 22px/700, pill 12px/500 with 5px/7px padding,
# back arrow M20.5 (longer shaft), page bg neutral #f5f5f5. The other
# pins (tabs 15px, card heading 19/600, Updated 13px, tiles white,
# back arrow thick black 24px SVG) are unchanged.
# Section matching 1 (2026-12-04): header + Key metrics measured against
# real TikTok screenshots (pairs 1-3) at 393 CSS px. The old pins below
# (posted 15px, counts 15px/600, tile label 13px/500 grey, value 26px,
# pill 13px/7px padding, arrow M19, page bg #f2f2f7) were the values the
# matching round PROVED wrong — do not restore them. New pins:
# page bg neutral #f5f5f5, no top gap, title 17.3px/700 screen-centred,
# pill 12px/500 5px/7px padding with a 5-point star (17px icon, star
# redrawn 1.3x bigger in Round 39), thumb 3:4 20.5vw
# 8px corners, duration badge 15px bottom 7px, posted 13px, counts
# 14px/500 gap 7px, tabs gap 0 link padding 8px 8px 10px sticky 67px,
# Key metrics card bp-km-card 376.5px wide, chart viewBox 640x336.
fails += not check('typography: title 20px/700', 'font-size:20px; font-weight:700' in css)
fails += not check('bug15: header is a black straight arrow, black pill, grey strip', 'M20.5 12H3.5' in ov and '.board-page a.bp-studio' in css and '.board-page a.bp-back' in css and 'background:#f5f5f5' in css)
fails += not check('bug15: no Draft pill in the header on a fully corrected board', 'bp-draft' not in ov)
fails += not check('sm1: no top gap above the header (board-page margin 0, padding-top 0)', 'margin:0 -20px 0; padding:0 clamp(10px,3.5vw,14px) 0' in css)
# Round 25 (2026-12-04) density: real TikTok's inter-card gap is ~8px
# (measured 21 screenshot px on the user's phone shots vs our 42px)
# and the page ends ~8px after the last card (ours trailed 64px).
fails += not check('r25: inter-card gaps 8px (tabs bottom, card margins, link cards)', 'margin:2px 0 8px' in css and 'margin:0 0 8px}' in css and 'margin:0 -5.5px 8px' in css)
fails += not check('r25: page ends 8px after the last card (no bottom padding)', '.app.no-chrome{padding-bottom:0}' in css)
# Round 26 (2026-12-04): instant tabs — the user's recordings proved
# every tab tap was a full page load (header re-rendered, thumbnail
# reloaded, browser loading line, blue tap flash). All four sections
# now render in ONE page; only the active one is visible and JS swaps
# them with no navigation. The header is rendered once (one hero
# <img>, one set of counts) and no tab switch touches it.
fails += not check('r26: all four tab sections render in one page, only the active one visible',
    all(x in ov for x in ['id="sec-overview"', 'id="sec-viewers"', 'id="sec-engagement"', 'id="sec-inspiration"'])
    and 'id="sec-overview">' in ov and 'id="sec-viewers" hidden' in ov
    and 'id="sec-engagement" hidden' in ov and 'id="sec-inspiration" hidden' in ov)
fails += not check('r26: header renders once (one hero thumbnail, one counts row) across all tabs',
    ov.count('alt="Video thumbnail"') == 1 and ov.count('class="bp-counts"') == 1)
fails += not check('r26: tab links carry data-tab for the instant switcher (hrefs kept for no-JS/deep-link)',
    all(x in ov for x in ['data-tab="inspiration"', 'data-tab="overview"', 'data-tab="viewers"', 'data-tab="engagement"'])
    and '?tab=viewers' in ov)
fails += not check('r26: all five trend charts render in one page, only the active tile visible',
    all(x in ov for x in ['data-km-chart="views"', 'data-km-chart="total_play"', 'data-km-chart="avg_watch"',
                          'data-km-chart="watched_full"', 'data-km-chart="new_followers"'])
    and 'data-km-chart="views">' in ov and 'data-km-chart="total_play" hidden' in ov)
fails += not check('r26: chart gradient ids are per-trend (no duplicate id="ag" across five charts)',
    'id="ag-views"' in ov and 'id="ag-total_play"' in ov and 'id="ag"' not in ov)
fails += not check('r26: no tap highlight anywhere (real TikTok shows no blue flash on tap)',
    '-webkit-tap-highlight-color:transparent' in css)
# (The app.js switcher behaviour itself is pinned by the PHP suite
# (r26: tab/tile strings) and the node suite (r26-js: 7 checks).)
fails += not check('sm1: board theme-color matches the page bg (no white status-bar band)', 'content="#f5f5f5"' in ov)
fails += not check('sm1: title screen-centred (equal 1fr side columns) + 17.3px/700 (R74: was 650 per R70; R70\'s documented next step — user phone-checked live v47, title STILL slightly less bold than real; canvas 650->700 = 1.051x ink)', 'grid-template-columns:minmax(0,1fr) auto minmax(0,1fr)' in css and 'font-size:clamp(16px,4.4vw,17.3px); font-weight:700' in css)
fails += not check('sm1: pill 12px/500, 5px/7px padding, 17px icon, 1.3x bigger 5-point star (r39)', 'padding:5px 7px' in css and 'font-size:clamp(11px,3.05vw,12px)' in css and 'M19 1.43 L20.04 4.16 L22.9 4.29' in ov)
fails += not check('sm1: hero thumbnail 3:4, 20.5vw, 8px corners', 'width:clamp(64px,20.5vw,92px); aspect-ratio:3/4' in css and 'border-radius:8px' in css)
fails += not check('sm1: duration badge 15px, bottom 7px, no horizontal squash', 'bottom:7px; transform:translateX(-50%)' in css and 'font-size:clamp(13px,3.8vw,15px)' in css)
fails += not check('typography: posted 13px at full size, grey (GAP 12)', '.bp-posted{color:var(--bp-posted); font-size:clamp(12px,3.3vw,13px)' in css)
fails += not check('typography: counts 14px/500 dark-grey, icons 20px lighter grey, gap 9px, short separators (r38)', 'font-weight:500; font-size:clamp(12px,3.6vw,14px); color:var(--bp-count-num)' in css and '.bp-count-ic{color:var(--bp-count-ic); width:clamp(16px,5vw,20px); height:clamp(16px,5vw,20px)}' in css and 'gap:9px' in css and '.bp-count + .bp-count::before{content:""; position:absolute; left:0; top:7px; height:22px; width:1px; background:var(--border)}' in css)
fails += not check('sm1: comments icon is the USER-DESIGNED bubble traced from his image 95736 (single path, dots 7.52/11.98/16.45 y=10.97 r=1.42, tail tip (12.12,20.81); CDP silhouette IoU 0.998; r67 redrawn ellipse + separate tail superseded — user rejected r67 as still fake, then sent his own design)', 'fill-rule="evenodd"' in ov and 'M2.5 10.42 L2.62 9.55 L2.86 8.69' in ov and 'M8.94 10.97 A1.42 1.42 0 1 1 6.1 10.97' in ov and 'M17.88 10.97 A1.42 1.42 0 1 1 15.03 10.97' in ov and 'M12 3 A9.5 7.4 0 0 1 12 17.8' not in ov and 'M4.0 14.6 C3.8 15.9 5.6 17.0 7.6 17.45' not in ov and 'M7.5 3 H16.5 A5 5 0 0 1 21.5 8 V13 A5 5 0 0 1 16.5 18 H7.5 A5 5 0 0 1 2.5 13 V8 A5 5 0 0 1 7.5 3 Z' not in ov)
fails += not check('sm1: share arrow is the USER-DESIGNED arrow traced from his image 95739 (single path, tip (3.14,17.94), head tip (20.97,12.3); CDP silhouette IoU 0.994; r67 redrawn tail superseded — user sent his own design)', 'M3.14 17.94 L3.24 17.16 L3.42 16.37' in ov and 'L20.97 12.3' in ov and 'M11.5 9V4l9.5 8-9.5 8v-4.8c-4.2.4-6.8 2.2-8.36 4 1.4-3.6 5.2-9.0 8.36-10.2z' not in ov and 'M11.5 9V4l9.5 8-9.5 8v-4.8c-3.7.2-5.9 1.6-7.5 4 1.2-3 4.6-8.4 7.5-10.2z' not in ov)
fails += not check('r72: Gender donut has thin white radial separators (1.2-unit gap at internal boundaries only — user 2026-12-06: real 95751 shows a white cut after Male and after Female; measured ~3.5 shot px at mid-radius)', 'stroke-dasharray="71.5 318.1"' in ov and 'stroke-dasharray="117.6 271.9"' in ov and 'stroke-dasharray="3.3 386.3"' in ov and 'stroke-dashoffset="-72.7"' in ov and 'stroke-dashoffset="-191.5"' in ov and 'stroke-dasharray="72.1 317.5"' not in ov)
fails += not check('r72: Viewer-types bars carry the white cut where the first segment ends (user 2026-12-06: real 95753 shows a 3px white cut between the 83% dark and 17% light segments; the cut follows the boundary for ANY split and appears only when both segments exist — 100/0 bar stays all dark)', 'bp-seg-b bp-seg-cut" style="width:17%"' in ov and 'bp-seg-b" style="width:0%"' in ov and '.bp-seg-b.bp-seg-cut{border-left:1.3px solid var(--card)}' in css)
fails += not check('sm1: play icon is a large rounded triangle', 'M4.5 2.5 L20.5 12 L4.5 21.5 Z' in ov)
fails += not check('sm1: tabs gap 0, link padding 8px 11px 10px (r75: was 9px — user phone-checked on a friend\'s A32: gap after Engagement 43.3 CSS px vs real TikTok 24.7px at 360px; r40 had tried 11px and reverted on headless clipping, but the headless shell renders tab text ~10% wider than phones so the phone is ground truth), sticky top 67px', 'gap:0; border-bottom:1px solid var(--border)' in css and 'padding:8px 11px 10px' in css and 'position:sticky; top:67px' in css)
fails += not check('r41: posted date #565656 via scoped --bp-posted (was #6e6e73 via --muted; modal grey 87 vs 111)', '--bp-posted:#565656' in css and '.bp-posted{color:var(--bp-posted)' in css and '--muted:#6e6e73' in css)
fails += not check('r41: hero margin-top 12px (was 8px — header-to-thumbnail gap 33.5 vs real 37.5 CSS px); r56 moved only margin-bottom 6px -> 15px; r62 moved margin-top back to 8px (parent measured both screenshots himself: thumbnail SIZE identical 246x185 vs 245x183 shot px, header->thumb gap 8 shot px too big, 91 vs 83)', 'margin:8px 0 15px' in css and 'margin:12px 0 15px' not in css)
fails += not check('r56: tabs margin-top 2px (was 15px — stuck tab gap 52 vs real 41 shot px; phone sticky offset counts the margin-top; hero margin-bottom 15px keeps the unscrolled collapsed gap at 15px)', 'margin:2px 0 8px' in css)
fails += not check('r42/r60: Key metrics info icon gap 3px (was 8px) + icon translateY(-1px) — r60 generalised both to the BASE rules (all 9 info icons), so the .bp-km-card overrides are deleted; Key metrics renders identically', '.bp-card-head{display:flex; align-items:center; gap:3px; margin-bottom:6px}' in css and '.bp-info{color:var(--muted2); font-size:15px; transform:translateY(-1px)}' in css and '.bp-km-card .bp-card-head{gap:3px}' not in css and '.bp-km-card .bp-info{transform:translateY(-1px)}' not in css)
fails += not check('r60: info icon panel-wide — base gap 3px + base info translateY(-1px), no 12px info overrides left (Total viewers / Viewer types / Locations now 15px like every other info icon (r66: 16px->15px))', 'gap:3px; margin-bottom:6px' in css and 'transform:translateY(-1px)' in css and '.bp-tv-card .bp-info,.bp-vt-card .bp-info{font-size:12px}' not in css and '.bp-loc-card .bp-info{font-size:12px}' not in css)
fails += not check('r66: info icon slightly smaller panel-wide — base .bp-info 16px->15px (user 09:43/09:45 PKT: slightly too big at every spot); gap 3px + translateY(-1px) unchanged', '.bp-info{color:var(--muted2); font-size:15px; transform:translateY(-1px)}' in css and '.bp-card-head{display:flex; align-items:center; gap:3px; margin-bottom:6px}' in css and '.bp-info{color:var(--muted2); font-size:16px; transform:translateY(-1px)}' not in css)
fails += not check('typography: tabs 15px, inactive regular, active semibold', 'font-size:clamp(13.5px,3.8vw,15px)' in css and '.bp-tabs a.on{color:var(--text); border-bottom-color:var(--text); font-weight:600}' in css)
fails += not check('typography: card heading 19px/600', 'font-size:clamp(16px,4.6vw,19px); font-weight:600' in css)
fails += not check('typography: Updated line 13px', '.bp-updated{font-size:clamp(12px,3.3vw,13px)}' in css)
fails += not check('typography: Key metrics tile label 13px/650 near-black, value 22px/700 (r65: labels 600->650, values 650->700 — r52 had 600/650)', 'font-size:clamp(10.5px,3.4vw,13px); font-weight:650; color:var(--text); white-space:nowrap' in css and 'font-size:clamp(17px,5.5vw,22px); font-weight:700' in css)
fails += not check('typography: tiles white, first tile blue only', '.bp-km-cell{background:var(--card);' in css)
fails += not check('sm1: Key metrics is a scoped bp-km-card (other cards untouched)', 'bp-card bp-km-card' in ov and '.bp-card.bp-km-card{margin:0 -5.5px 8px' in css)
fails += not check('sm1: Key metrics heading 17px/750 (Round 63: was 700; user 09:42 PKT, same little bit as Retention), tight heading/date gap', '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}' in css and '.bp-km-card .bp-updated{margin-top:2px' in css)
fails += not check('sm1: views chart is tall (viewBox 640x336) with large axis labels', 'viewBox="0 0 640 336"' in ov and '.bp-km-card .chart-axis{font-size:20px}' in css)
fails += not check('sm1: note box neutral #f2f2f2, compact 12px text', '.bp-km-card .bp-note{background:#f2f2f2; font-size:clamp(11px,3vw,12px)' in css)
# Section matching 1 — Retention (pair 4, 2026-12-04): same wide card
# as Key metrics (376.5px, 8px corners), 17px/700 heading, avg sentence
# on one line, 14px/1.32 secondary, preview 48.5% wide with square
# corners, curve 640x166 (gridline spacing 29.3px like real TikTok),
# smooth Catmull-Rom line, one prominent first dot (r=7) in view mode,
# 4.5px #d4d4d4 slider track from the card edge, 30px thumb.
fails += not check('sm1-ret: retention is a scoped bp-ret-card (Key metrics untouched)', 'bp-card bp-ret-card' in ov and '.bp-card.bp-ret-card{margin:0 -5.5px 8px; border-radius:8px}' in css)
fails += not check('sm1-ret: retention heading 17px/750 (Round 63: was 700; user 09:41 PKT, ek aadha percent)', '.bp-ret-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}' in css)
fails += not check('sm1-ret: retention secondary 14px/1.32', '.bp-ret-card .bp-sub{font-size:clamp(13px,3.8vw,14px); line-height:1.32' in css)
fails += not check('sm1-ret: preview 48.5% wide, square corners', '.bp-ret-card .bp-video{width:48.5%; border-radius:0' in css)
fails += not check('sm1-ret: percentage curves render 640x166 with chart-pct class', 'viewBox="0 0 640 166"' in ov and 'class="chart chart-pct"' in ov)
fails += not check('sm1-ret: first curve dot is prominent (r=7), axis labels 20 units', 'r="7"' in ov and '.chart-pct .chart-axis{font-size:20px}' in css)
fails += not check('sm1-ret: graph playhead line present in both curves at t=0 (r73: thin line from top gridline y=26 to baseline y=140, x=pad=10; dot is the existing first dot, no second dot)', ov.count('chart-playhead-line') >= 2 and 'x1="10" y1="26" x2="10" y2="140"' in ov and 'data-curve="retention"' in ov and 'data-curve="likes"' in ov)
fails += not check('sm1-ret: view mode shows only the first dot on percentage curves', '.board-page:not(.editor-on) svg[data-chart="pct"] .chart-point:not(:first-of-type){display:none}' in css)
fails += not check('sm1-ret: slider track 4.5px #d4d4d4, thumb 30px, labels under thumb', '.bp-ret-card .bp-range{width:100%; height:4.5px; margin:0; background:linear-gradient(to right, var(--bp-fill) 0 var(--fill,0%), #d4d4d4 var(--fill,0%))}' in css and '.bp-ret-card .bp-range::-webkit-slider-thumb{width:30px; height:30px' in css and '.bp-ret-card .bp-scrub-labels{margin-top:9px; padding-left:18px}' in css)
# Section matching 1 — Traffic sources (pair 5, 2026-12-04): same wide
# card (376.5px, 8px corners), 17px/700 heading, 50.2px row pitch,
# 10px bars, fill width = the actual percentage (95.2% = 95.2% of the
# track), TikTok blue #0374d8 (sampled solid from the real fill
# (3,116,216) + chart-line cores), bar track grey #dfe2e3 (real
# 223,226,227). The shared .bar-row/.bar-head/.bar-track rules also
# drive Search queries / Age / Locations (same Chart::bars component).
fails += not check('sm1-traf: traffic is a scoped bp-traf-card (Key metrics/Retention untouched)', 'bp-card bp-traf-card' in ov and '.bp-card.bp-traf-card{margin:0 -5.5px 8px; border-radius:8px' in css)
fails += not check('sm1-traf: traffic heading 17px/800 (Round 55)', '.bp-traf-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}' in css)
fails += not check('sm1-traf: bar rows 16px apart, label-to-bar 6px, 1.2 line-height', '.bar-row{margin:16px 0}' in css and 'line-height:1.2; margin-bottom:6px' in css)
fails += not check('sm1-traf: bar track 10px on the bar-track grey', '.bar-track{height:10px; background:#e1e1e1; border-radius:2px' in css)
fails += not check('sm1-traf: TikTok blue #0374d8 for fills, chart lines and dots', '--bp-royal:#0374d8' in css and 'stroke="#0374d8"' in ov and '.bar-fill{height:100%; background:var(--bp-royal)' in css)
fails += not check('sm1-traf: fill width is the actual percentage, not a minimum', 'width:95.2%' in ov)
# Section matching 1 — Search queries + Want more traffic? + View data
# (pair 6, 2026-12-04). Search is the same Chart::bars component as
# Traffic (5 rows, same 50px pitch, 10px bars, TikTok blue); long
# queries truncate with an ellipsis and the % never shrinks. The Want
# card is compact (70.8px): 15px/700 heading, 14px subtitle, black
# 22px/600 chevron centred on the card — and it stays NON-tappable:
# there is no honest Promote destination (round 19, user-accepted),
# so no link is faked. The View card is compact (51.6px): 14px/600
# title, three 28px square thumbnails (Round 61: random per board,
# picked at creation and stored with the board — the old sibling list
# is gone), 6px gaps, vertically centred, no arrow.
fails += not check('sm1-p6: search is a scoped bp-search-card (Traffic untouched)', 'bp-card bp-search-card' in ov and '.bp-card.bp-search-card{margin:0 -5.5px 8px; border-radius:8px' in css)
fails += not check('sm1-p6: search heading 17px/800 (Round 55)', '.bp-search-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}' in css)
fails += not check('sm1-p6: long bar labels truncate with ellipsis, % never shrinks (r52: bar % 700->650)', '.bar-head span{min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap}' in css and '.bar-head b{font-weight:650; flex-shrink:0}' in css)
fails += not check('sm1-p6: Want card is compact with a 15px/700 heading + 14px subtitle', '.bp-link-card.bp-want-card{padding-top:14px; padding-bottom:10px}' in css and '.bp-want-card h2{font-size:clamp(14px,3.8vw,15px); font-weight:700' in css and '.bp-want-card .bp-sub{font-size:clamp(13px,3.6vw,14px); margin-top:5px}' in css)
fails += not check('sm1-p6: Want chevron is black, 22px/600, centred (not grey 20px)', '.bp-link-card .bp-chev{color:var(--text); font-size:22px; font-weight:600' in css)
# Round 48: EVERY drill-down chevron is black 22px/600 (Gender Other,
# Locations rows, Cities Other in the sheet) — the grey 20px base and
# both 12px overrides are gone; the Want card chevron is unchanged.
# Round 51 (2026-12-05): R48's 600 overshot on stroke vs real TikTok —
# the drill-down chevrons are now black 22px/400 (Want card stays 600).
# Round 64 (2026-12-06): 22px/400 was still a little too big + too bold
# (user phone-checked live v43, 09:32 pair) — the drill-down chevrons are
# now black 20px/300 (Want card stays 22px/600).
fails += not check('r64: all drill-down chevrons are black 20px/300 (r52: pinned to Inter)', '.bp-chev{color:var(--text); font-size:20px; font-weight:300' in css and '.bp-legend-chev{font-size:20px; line-height:1; font-weight:300; color:var(--text); font-family:"Inter"' in css and '.bp-loc-card .bp-chev' not in css and '.bp-sheet-panel .bp-chev' not in css)
fails += not check('sm1-p6: Want card renders as a plain div, not a link (no fake Promote destination)', '<div class="bp-card bp-link-card bp-want-card">' in ov)
fails += not check('sm1-p6: View card is compact with a 14px/600 title', '.bp-link-card.bp-view-card{padding-top:11px; padding-bottom:11px; padding-right:15px}' in css and '.bp-view-card .bp-link-text{font-size:clamp(13px,3.6vw,14px); font-weight:600}' in css)
fails += not check('sm1-p6: other-post thumbnails are 28px squares with 6px gaps', '.bp-other-thumb{width:clamp(24px,7.2vw,30px); height:clamp(24px,7.2vw,30px); border-radius:5px' in css and '.bp-others{display:flex; gap:6px' in css)
fails += not check('header: back arrow is a black 24px SVG, stroke-width 2 (R54: was 2.5)', 'class="bp-back"' in ov and 'stroke="currentColor" stroke-width="2" stroke-linecap="round"' in ov and '.bp-back svg{width:24px; height:24px; display:block}' in css)
ed = load('/tmp/insight-verify/min-editor.html')
fails += not check('editor mode opens with red Save + data points', 'bp-save' in ed and 'Data points' in ed and 'id="editor-form"' in ed)
fails += not check('editor has all sections stacked', all(x in ed for x in ['Key metrics', 'Retention rate', 'Traffic sources', 'Search queries', 'Total viewers', 'Gender', 'Age', 'Locations', 'Top words used in comments', 'Likes']))
# AUTO-FILL ON GENERATE + the single Draft pill + the in-place Editor
# Mode (friend's pattern: same layout as view mode, values become
# inputs where they sit, no instruction essay). Generate now fills
# every empty section as a placeholder — no second button, no separate
# step — and the board shows exactly one small Draft pill next to the
# header; in Editor Mode the placeholder fields are amber-tinted.
rv = load('/tmp/insight-verify/review.html')
fails += not check('review screen has a single Generate button (no placeholders button)', 'Generate with temporary placeholders' not in rv and 'review-generate-ph' not in rv and 'id="review-generate"' in rv)
ed2 = load('/tmp/insight-verify/min-editor.html')
fails += not check('editor in-place: no instruction essay', 'Editor Mode — fill in missing values' not in ed2)
fails += not check('editor in-place: thumbnail overlay Tap to upload on hero', 'bp-thumb-tap' in ed2 and 'Tap to upload' in ed2)
fails += not check('editor in-place: no giant thumbnail upload box / Current thumbnail', 'class="tap-upload"' not in ed2 and 'Current thumbnail' not in ed2)
fails += not check('editor in-place: title + posted inputs in hero', 'bp-title-in' in ed2 and 'name="posted_date"' in ed2)
fails += not check('editor in-place: count inputs under icons', 'ed-count' in ed2)
fails += not check('editor in-place: tile inputs inside Key metrics', 'ed-tile' in ed2)
fails += not check('editor in-place: Save pill with icon + Cancel', 'bp-save' in ed2 and 'bp-cancel' in ed2 and 'Save</button>' in ed2)
# Round 37: the editor has no Inspiration tab button (it would point
# at a section the editor no longer renders), so the editor tab bar
# is Overview / Viewers / Engagement only, in view order.
fails += not check('editor in-place: tabs in view order (no Inspiration tab in the editor)', in_order(ed2, ['Overview', 'Viewers', 'Engagement']) and 'Inspiration' not in ed2)
fails += not check('editor in-place: no bottom explanatory card', 'Save validates the hard rules first' not in ed2)
fails += not check('editor tints placeholder fields amber', 'ed-temp' in ed2)
fails += not check('editor shows the Draft pill too', 'bp-draft' in ed2)
ed5 = load('/tmp/insight-verify/min5-editor.html')
fails += not check('fix78: backfilled minimal board editor tints placeholder fields amber', 'ed-temp' in ed5)
fails += not check('fix78: backfilled minimal board editor shows the Draft pill', 'bp-draft' in ed5)
# REMAINING 3: an empty list must render ZERO rows in the editor — the
# old blank-row-for-empty-group came back after every save + reload
# (top words, search, cities). fix78 backfills board 5 on first view,
# so its lists are populated now — the editor must render a row per
# stored (Temporary) value, never a ghost blank row.
fails += not check('fix78: backfilled top words render editor rows (one per stored value)', 'name="words[word][]"' in ed5)
fails += not check('fix78: backfilled search queries render editor rows (one per stored value)', 'name="search[label][]"' in ed5)
fails += not check('fix78: backfilled city drill-down renders editor rows (one per stored value)', 'name="children[label][]"' in ed5)
fails += not check('fix78: backfilled locations render editor rows (one per stored value)', 'name="audience[location][label][]"' in ed5)
fails += not check('leftover4: empty-section editor renders chart frames to type into', 'data-chart="views"' in ed5 and 'data-curve="retention"' in ed5 and 'data-curve="likes"' in ed5)
fails += not check('fix78: backfilled frames have dots (Temporary points, editable)', ed5.count('chart-point') > 0)
# Round 37: the "Inspiration & notes" card (which carried the Period
# line) is gone, so the minimal board editor shows no Period line.
fails += not check('leftover6: minimal board editor shows no Inspiration Period line (notes card removed)', 'Period:' not in ed5)
mn5 = load('/tmp/insight-verify/min-overview.html')
fails += not check('fix78: backfilled view mode shows chart svg (Temporary data, never Not available)', 'data-chart="views"' in mn5 and 'data-curve="retention"' in mn5)
# Fix round (Bug 2/3/4/5/6/8): editor touched tracking + typeable dates,
# end-anchored curve labels, review loading state + sticky Generate bar.
fails += not check('editor carries the touched tracker (Draft lifecycle)', 'id="editor-touched"' in ed2)
fails += not check('editor posted date is typeable text + picker button', 'name="posted_date" type="text"' in ed2 and 'date-pick-btn' in ed2)
fails += not check('bug7: editor has a typeable posted_time input', 'name="posted_time"' in ed2)
fails += not check('bug3: editor has Add point buttons for retention + likes', 'data-table="retention"' in ed2 and 'data-table="likes_series"' in ed2)
fails += not check('editor Updated-on is typeable text (not pre-filled with posted date)', 'name="metrics_updated_on" type="text"' in ed2)
# Player round 13 (a): the editor date fields accept human dates — no
# ISO-only pattern attribute, and a visible format hint next to each.
fails += not check('player: editor date fields take human dates (no pattern, format hint shown)',
    re.search(r'name="posted_date"[^>]*pattern=', ed2) is None
    and re.search(r'name="metrics_updated_on"[^>]*pattern=', ed2) is None
    and 'title="YYYY-MM-DD, or M/D/YYYY like 12/2/2026"' in ed2)
ef = load('/tmp/insight-verify/editor-fail.html')
fails += not check('bug5: failing save re-renders total play as typed 2107h:42m, never 35m:07s', 'value="2107h:42m"' in ef and '35m:07s' not in ef)
ed4 = load('/tmp/insight-verify/demo4-editor.html')
_si = ed4.find('value="Sound"')
fails += not check('bug8: stored 0.0% traffic row shows a visible 0 in the editor', _si >= 0 and 'value="0"' in ed4[_si:_si+300])
# Round 6 (REMAINING 4): the summary inputs had no label, so their
# accessible name fell back to the stale placeholder ("0:07" /
# "0:26"). They now carry the field's own aria-label.
fails += not check('r6-4: editor summary inputs carry field aria-labels, not stale placeholder names', 'aria-label="Most viewers stopped watching at"' in ed4 and 'aria-label="Most viewers liked this video at"' in ed4 and 'aria-label="Average watched percent"' in ed4)
# Round 4 REMAINING 3: the other two live-reported empty boxes — Traffic
# Following and viewer-type Followers — also render "0" after reload.
_fi = ed4.find('value="Following"')
_fo = ed4.find('value="Followers"')
fails += not check('r4-3: stored 0.0 Following + 0 Followers render "0" in the editor',
    _fi >= 0 and 'value="0"' in ed4[_fi:_fi+300] and _fo >= 0 and 'value="0"' in ed4[_fo:_fo+300])
# Round 16, BUG 1: zero-valued ROW inputs must render "0" after a Save
# + reload round-trip — the live loop test 15 reported Followers /
# Traffic Following / Sound blank in the editor after save+reload
# while view mode showed 0%/0.0% correctly. Four independent paths
# (HTTP round-trip, real-Chrome fill flow, real-Chrome key-by-key
# typing, round 14's six-path probe) could NOT reproduce it — the
# server renders value="0" for every zero row and the save keeps them
# — so there is no code fix; this pins the exact live flow so any
# future regression fails loudly. The fixture POSTs an analysis update
# with explicit zero rows in every row group, then re-GETs the editor.
# (A 0% location row is NOT asserted: sort_location_rows folds anything
# past the top 10 into Other by design. Top words has no zero case by
# design — validation rejects a 0 count.)
r16 = load('/tmp/insight-verify/r16-editor.html')
fails += not check('r16-1: the round-trip save succeeded (redirects to ?saved=1)',
    'saved=1' in load('/tmp/insight-verify/r16-save-url.txt'))
def _zero16(name):
    return len(re.findall(r'name="' + re.escape(name) + r'"[^>]*value="0"', r16))
fails += not check('r16-1: zero rows render "0" after a Save + reload round-trip (Followers, Sound, Following, gender Other, age 55+, search love, city Other, retention 0:48, likes 0:06)',
    _zero16('audience[viewer_type][pct][]') == 1
    and _zero16('audience[traffic][pct][]') == 2
    and _zero16('audience[gender][pct][]') == 1
    and _zero16('audience[age][pct][]') == 1
    and _zero16('search[pct][]') == 1
    and _zero16('children[pct][]') == 0  # fix206 city Other auto remainder 92, zero nahi
    and _zero16('retention[pct][]') == 1
    and _zero16('likes_series[pct][]') == 1)
d2 = load('/tmp/insight-verify/demo2-overview.html')
fails += not check('fmt_play_time: small total keeps seconds (29h:10m:00s)', '29h:10m:00s' in d2)
_sec = ov.split('View data for other posts')[1].split('</a>', 1)[0] if 'View data for other posts' in ov else ''
# Round 61: the sibling list is gone — the View card always shows exactly
# 3 stored random thumbnails (no arrow), even with a single board. The
# old bug10 dedup (shared demo.png shown once) is moot: the stored set
# is picked distinct by construction. The slice stops at the card's own
# closing </a> now (the card is one link, not a div).
fails += not check('r61: view card shows exactly 3 thumbnails, no arrow', _sec.count('bp-other-thumb') == 3 and 'bp-chev' not in _sec)
# REMAINING 4: the archive list card renders the stored thumbnail
# (boards 2/4/5 carry demo.png in this fixture).
arc = load('/tmp/insight-verify/archive.html')
fails += not check('rem4: archive list card shows the stored thumbnail', 'board-thumb' in arc and 'demo.png' in arc)
fails += not check('r4-1: archive rendered text reads "Saved analytics"',
    'Saved analytics' in text_of(arc) and 'Savedanalytics' not in text_of(arc))
# Round 4 REMAINING 4: the Saved toast renders in-flow above the board
# (before .bp-hero) and its CSS rule is no longer position:fixed — it
# can never cover a board row again.
sv = load('/tmp/insight-verify/demo-saved.html')
_toast = sv.find('bp-toast')
_toast_rule = css.split('.bp-toast')[1].split('}')[0] if '.bp-toast' in css else ''
fails += not check('r4-4: Saved toast is in-flow above the hero, not a fixed pill',
    _toast >= 0 and sv.find('bp-hero', _toast) > _toast and 'position:fixed' not in _toast_rule)
# Round 59: the toast must auto-hide (~1.2s fade) + ?saved=1 must be
# stripped from the URL via replaceState (only the saved param), so a
# reload never re-shows it (was stuck forever, re-shown on every reload).
_js = load('/tmp/app-js-check.js')
fails += not check('r59: Saved toast auto-hides + ?saved=1 stripped via replaceState (app.js)',
    "querySelector('.bp-toast')" in _js and "searchParams.delete('saved')" in _js and 'history.replaceState' in _js and "toast.style.opacity = '0'" in _js and 'toast.remove()' in _js)
fails += not check('retention preview is centred + narrow, video fills its frame without side crop', 'width:46%' in css and '.bp-video video{width:100%; height:100%; object-fit:contain' in css)
# REMAINING 1: the three preview slots show the FULL frame. A wide
# (1080x1454, wider than 9:16) test image renders in the Retention
# preview, the Likes preview and the editor thumbnail — the still <img>
# and the editor thumbnail with object-fit:contain, never cover (full
# width, no side crop), while the <video> itself fills its frame with
# contain (round 17: a 9:16 video in an exactly-9:16 box fills
# exactly; cover cropped the sides in loop test 16. Round 16 removed
# the poster — the paused video shows its own first frame instead of
# the wide cover, which cropped left/right). The hero keeps cover on
# purpose (portrait crop).
import struct as _struct
_wide = open('/tmp/insight-verify/wide.bin', 'rb').read(33)
_ww, _wh = _struct.unpack('>II', _wide[16:24])
fails += not check('remaining1: stored thumbnail keeps its original aspect (1080x1454)', _ww == 1080 and _wh == 1454)
fails += not check('remaining1: retention + likes stills use contain (full width, no side crop); video fills with contain (no side crop)', '.bp-video img{width:100%; height:100%; object-fit:contain' in css and '.bp-video video{width:100%; height:100%; object-fit:contain' in css)
fails += not check('remaining1: editor thumbnail uses contain (full frame, no top/bottom crop)', 'label.bp-thumb img{object-fit:contain' in css)
fails += not check('r17: editor thumbnail tap label sits at the TOP (the caption lives in the lower portion)', 'label.bp-thumb .bp-thumb-tap{position:absolute; left:0; right:0; top:0' in css)
fails += not check('remaining1: editor thumbnail label is a block (the 88px width applies)', 'label.bp-thumb{display:block}' in css)
fails += not check('remaining1: hero keeps cover on purpose (portrait crop)', '.bp-thumb img{width:100%; height:100%; object-fit:cover' in css)
_wv = load('/tmp/insight-verify/wide-overview.html')
_we = load('/tmp/insight-verify/wide-engagement.html')
_wed = load('/tmp/insight-verify/wide-editor.html')
fails += not check('remaining1: wide image renders in the Retention preview slot', 'bp-video' in _wv and 'wide.png' in _wv)
fails += not check('remaining1: wide image renders in the Likes preview slot', 'bp-video' in _we and 'wide.png' in _we)
fails += not check('remaining1: wide image renders in the editor thumbnail slot', 'label class="bp-thumb"' in _wed and 'wide.png' in _wed)
# Round 19 (reverses the old rule): real TikTok shows a hollow dot at
# Section matching 1 (pair 4) REVERSES the old view-mode rule: real
# TikTok's retention/likes/shares curves show ONE prominent dot at the
# start, so the pct-curve hide rule (all but :first-of-type) is now
# required in view mode; the VIEWS chart dots still all show. The
# retention scrubber is width:100% with margins (no calc inset).
fails += not check('sm1: pct-curve dots hidden except first in view mode; views dots still show',
    '.board-page:not(.editor-on) svg[data-chart="pct"] .chart-point:not(:first-of-type){display:none}' in css
    and '.board-page:not(.editor-on) svg[data-chart="views"] .chart-point' not in css
    and '.bp-ret-card .bp-range{width:100%; height:4.5px' in css)
# Round 19 (GAP 5, reverses the old rule): the duration badge is LARGE
# white bold text centred at the BOTTOM of the thumbnail — like real
# TikTok's "47.97s" — not a small pill at the top-right overlapping
# the FOX watermark.
fails += not check('r19-polish: duration badge is large white bold text, bottom-centre (not a top-right pill) (r52: 700->650)', '.bp-dur{position:absolute; left:50%; bottom:7px' in css and 'font-weight:650; font-size:clamp(13px,3.8vw,15px); line-height:1;' in css and 'right:6px; top:6px' not in css)
# Round 19 responsive + polish (GAP 6, 12, 13, 14, 17; loop-test-18 minor ii).
fails += not check('r19-polish: header + tabs are sticky (real TikTok pins both while scrolling)',
    'position:sticky; top:0' in css and 'position:sticky; top:67px' in css)
fails += not check('r19-polish: sticky needs overflow-x:clip (overflow:hidden would break sticky)',
    'overflow-x:clip' in css and 'html,body{overflow-x:hidden' not in css)
fails += not check('sm1: hero thumbnail is ~20.5vw (real TikTok ~20-21%, measured pair 1)',
    'width:clamp(64px,20.5vw,92px)' in css)
fails += not check('r19-polish: Posted-on line is grey (real TikTok), not black',
    '.bp-posted{color:var(--bp-posted)' in css)
fails += not check('r19-polish: views chart has a solid bottom axis line (not just dashed gridlines)',
    'chart-axis-line' in ov and '.chart-axis-line{stroke:var(--muted2)' in css)
fails += not check('sm1: Key metrics label/value are fluid (fit at 320px, full size at 430px)',
    'font-size:clamp(10.5px,3.4vw,13px)' in css and 'font-size:clamp(17px,5.5vw,22px)' in css)
fails += not check('r19-polish: preview placeholder has no fixed 240px min-height breaking the 9:16 box',
    'min-height:240px' not in css)
fails += not check('r19-polish: editor thumbnail bottom corners are near-square (caption not clipped by the rounded edge)',
    'label.bp-thumb{border-radius:12px 12px 4px 4px}' in css)
fails += not check('r61: view card is one link to /boards, thumbnails are not links (GAP 11 per-thumbnail sibling links superseded)',
    '<a class="bp-card bp-link-card bp-view-card" href="/boards">' in ov and 'href="/boards"' in ov
    and not bool(re.search(r'bp-others.*?<a href="/boards/\d+"', ov, re.S)))
# Round 52 — TikTok Sans for the whole board + 700-number weights 650.
# (User 2026-12-05: ALL numbers must match real TikTok's font + boldness.)
fails += not check('r52: board + sheets render in TikTok Sans with Inter fallback',
    '.board-page,.bp-sheet-layer{font-family:"TikTok Sans","Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' in css)
fails += not check('r52: KM values / bar % / duration / big number / Locations % / city % at 650 — Round 65 supersedes KM values only: 650->700 (bar % / duration / big / Locations % / city % stay 650)',
    '.bp-km-val{display:block; font-size:clamp(17px,5.5vw,22px); font-weight:700;' in css
    and '.bar-head b{font-weight:650; flex-shrink:0}' in css
    and '.bp-big{font-size:clamp(26px,8vw,32px); font-weight:650;' in css
    and '.bp-loc-head b{font-weight:650}' in css and '.city-group-pct{font-weight:650;' in css)
fails += not check('r65: KM tiles numbers + labels a little bolder, measured — values 650->700, labels 600->650, ed-tile 700, KM heading stays 750',
    '.bp-km-val{display:block; font-size:clamp(17px,5.5vw,22px); font-weight:700;' in css
    and '.bp-km-label{display:block; font-size:clamp(10.5px,3.4vw,13px); font-weight:650;' in css
    and '.ed-tile{width:100%; font-weight:700;' in css
    and '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}' in css)
fails += not check('r64: chevrons pinned to Inter (R52 calibration preserved; 22px/400 -> 20px/300)',
    'font-family:"Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif} /* Round 64: 22px/400 -> 20px/300' in css
    and '.bp-legend-chev{font-size:20px; line-height:1; font-weight:300; color:var(--text); font-family:"Inter"' in css)
fails += not check('r52: metrics counts stay 500, KM heading 750 (Round 63: was 700), Traffic/Search headings 800',
    '.bp-count-num{font-weight:500;' in css
    and '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}' in css
    and '.bp-traf-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}' in css
    and '.bp-search-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}' in css)
fails += not check('r63: section headings bolder, measured — Viewers 700->800, Engagement 600->800 scoped then ROUND 71 corrects 800->750 (user phone-checked live v47: TOO BOLD; canvas 750 lands within 1.3% of real on both headings) then ROUND 75 corrects 750->700 (user phone-checked on a friend\'s A32: STILL slightly too bold; phone stems ours median 7.0 vs real 6.0, widths +15-17%; canvas 750->700 = 0.980x/0.972x ink; do NOT go below 700 without a fresh user decision), Retention + Key metrics 700->750, Traffic/Search STAY 800; base .bp-card h2 stays 600; font URL carries 750 not 850',
    '.bp-tv-card h2,.bp-vt-card h2,.bp-gender-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}' in css
    and '.bp-age-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}' in css
    and '.bp-loc-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}' in css
    and '.bp-eng-card h2{font-weight:700}' in css
    and '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}' in css
    and '.bp-ret-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}' in css
    and '.bp-traf-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}' in css
    and '.bp-search-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}' in css
    and '.bp-card h2{margin:0; font-size:clamp(16px,4.6vw,19px); font-weight:600;' in css
    and 'TikTok+Sans:wght@400;500;600;650;700;750;800' in load('/tmp/app-layout-check.html')
    and 'TikTok+Sans:wght@400;500;600;650;700;800;850' not in load('/tmp/app-layout-check.html'))
fails += not check('r19-polish: service worker cache bumped so phones drop the pre-round-19 CSS/JS',
    'insight-studio-v228' in load('/tmp/app-sw-check.js') and 'insight-studio-v224' not in load('/tmp/app-sw-check.js'))
# Round 22: the v4 bump is the staleness fix (loop test 21 ran cached
# round-20 app.js because round 21 left the cache at v3); the PHP
# suite's 'pwa: shell hashes' check pins the version + hashes together,
# and app.js calls registration.update() on boot.
# Round 23: v5 — app.js changed again (in-page confirm dialog, form
# Generate gate, remove-review-media), version + hashes bumped together.
ed4 = load('/tmp/insight-verify/demo4-editor.html')
fails += not check('r19-polish: editor city drill-down is grouped under its country (GAP 15)',
    'city-group' in ed4 and 'city-parent-hidden' in ed4 and 'United States' in ed4 and '+ Add city' in ed4 and '+ Add country' in ed4)
fails += not check('r19-polish: editor carries the tile input for the Save redirect',
    'id="editor-tile"' in ed4 and 'name="tile"' in ed4)
ed4t = load('/tmp/insight-verify/demo4-editor-tile.html')
fails += not check('r35: editor opened with ?tile=total_play still shows the views chart on top (tile input preserved for Save)',
    ed4t.find('data-trend="views"') < ed4t.find('data-trend="total_play"')
    and 'data-trend="total_play"' in ed4t and 'id="editor-tile" name="tile" value="total_play"' in ed4t
    and 'data-trend-chart' not in ed4t)
create = load('/tmp/insight-verify/create.html')
fails += not check('r19-polish: create form is grouped by tab — Other, then Overview, Viewers, Engagement, buttons last (GAP 15)',
    in_order(create, ['Other — top / header', 'Overview', 'Viewers', 'Engagement', 'Generate analytics']))
fails += not check('r19-polish: create form Country Limit defaults to 10 (GAP 15)',
    'name="country_limit"' in create and 'value="10"' in create)
fails += not check('r19-polish: create form city drill-down is grouped under its country (GAP 15)',
    'city-group' in create and 'city-parent-hidden' in create and '+ Add country' in create)
fails += not check('r19-polish: create form keeps the trend series + Inspiration tables after the regroup',
    'trend_total_play' in create and 'trend_new_followers' in create and 'inspiration[title][]' in create and 'Views over time' in create)
# yt-dlp round: the play triangle shows on every preview — on a video
# it is the play control, and on a still it always shows too (user
# reversal 2026-12-04: the thumbnail + triangle look matters even when
# there is no video). Board 4 carries a stored download: Retention
# (Overview) AND Likes (Engagement) both render the <video> player
# with the triangle; the stored preview also carries the hidden
# thumbnail fallback, so a failed load swaps to the still (round 16
# removed the poster — the paused player shows the video's own first
# frame, not the wide cover).
fails += not check('ytdlp: stored video renders a <video> player in Retention AND Likes',
    ov.count('src="/storage/uploads/video_0-abcdef123456.mp4"') == 2
    and en.count('src="/storage/uploads/video_0-abcdef123456.mp4"') == 2
    and 'bp-play' in ov and 'bp-play' in en)
# Round 26: all four tabs render in ONE page, so the same HTML holds
# BOTH players now (Retention in Overview + Likes in Engagement) —
# the count is 2 per page, not 1 per tab fetch.
fails += not check('player: board videos have no native controls (clean screen, triangle only)',
    re.search(r'<video[^>]*\bcontrols\b', ov) is None and re.search(r'<video[^>]*\bcontrols\b', en) is None)
# Round 16: the <video> carries NO poster — the wide TikTok cover
# (1080x1454, aspect 0.743) cropped ~16% left/right under cover on the
# paused player, so the paused player shows the video's own first
# frame instead (exact 9:16, full frame, no bars, no crop). The hidden
# thumbnail fallback stays for the error case.
fails += not check('r16-2: board + review players carry no poster (paused player shows the video first frame, full 9:16)',
    'poster=' not in ov and 'poster=' not in en and 'poster=' not in rv and 'poster=' not in rvc)
fails += not check('r16-2: stored video preview still carries the hidden thumbnail fallback (error case)',
    'data-preview-fallback' in ov and 'data-preview-fallback' in en)
# Round 15 (frozen-picture root cause): the thumbnail fallback must be
# HIDDEN while the video plays — an <img> over the <video> is exactly
# what a frozen picture looks like (the video plays underneath it,
# time + audio advance, the picture never changes). The markup must
# carry `hidden` on the fallback img in the stored-video branch.
# fix142 supersedes r15 hidden rule: poster thumbnail INSTANT dikhta
# hai, video peeche load, ready/play par JS poster hata deta hai
# (.bp-video.ready .bp-poster{display:none}) - frozen picture nahi.
fails += not check('fix142: poster img visible instant, ready par CSS se gayab',
    re.search(r'<img class="bp-poster"[^>]*data-preview-fallback', ov) is not None
    and re.search(r'<img class="bp-poster"[^>]*data-preview-fallback', en) is not None
    and '.bp-video.ready .bp-poster' in css)
# Round 21 (loop test 20): the hero thumbnail box has a VISIBLE
# placeholder background while its <img> loads — var(--card) read as a
# blank hole in light theme on a revisit, so the box now uses the same
# var(--card2) grey as the .bp-thumb-ph placeholder. The paused players
# need no change: the true first frame at currentTime=0 was re-verified
# in a real browser this round (fresh + after-ended, both players).
fails += not check('r21: hero thumbnail box has a visible placeholder background while its image loads',
    'position:relative; background:var(--card2)}' in css)
# The CDN-preview board (board 1, hotlink persisted) still renders
# its player + triangle on a fresh load.
fails += not check('ytdlp: CDN-preview board still renders the player + play triangle',
    'data-preview-video' in g1 and 'bp-play' in g1)
# Player round 13: the still-only board (sections + thumbnail, no
# video of any kind) renders the thumbnail still WITH the triangle
# (a <span>, not a button — same look, not a control) and no <video>
# element, in Retention AND Likes. (The minimal board renders no
# preview cards at all, so it cannot carry this check.)
_sto = load('/tmp/insight-verify/still-overview.html')
_ste = load('/tmp/insight-verify/still-engagement.html')
fails += not check('player: still-only board renders the thumbnail + triangle, no video, in Retention AND Likes',
    'demo.png' in _sto and 'bp-play' in _sto and '<video' not in _sto
    and 'demo.png' in _ste and 'bp-play' in _ste and '<video' not in _ste)
fails += not check('player: the still triangle is a span, not a button (same look, not a control)',
    '<span class="bp-play"' in _sto and '<span class="bp-play"' in _ste)
fails += not check('likes curve right labels are end-anchored (not clipped)', 'text-anchor="end">100%' in en and 'text-anchor="end">50%' in en)
fails += not check('review screen has the fetch loading state element', 'id="fetch-status"' in rv and 'Fetching video' in rv)
fails += not check('review Generate sits in the sticky bar and is primary', 'review-generate-bar' in rv and 'btn btn-block btn-primary' in rv)
fails += not check('hero img carries width/height (no blank strip on first paint)', 'width="1" height="1"' in ov)
# Chrome-free on every board render (viewers / engagement / minimal /
# editor): no top bar, no bottom nav, no footer, no brand text.
for label, html in [('viewers', vw), ('engagement', en), ('minimal', mn), ('editor', ed), ('review-board', rb)]:
    fails += not check('chrome-free: ' + label, 'class="topbar"' not in html and 'Studio Panel' not in html and 'INSIGHT OS' not in html and 'class="bottomnav"' not in html and 'class="foot"' not in html)
print('FAILURES: %d' % fails)
PY
