# CSV import — template and field mapping

Template: [csv-template.csv](csv-template.csv) (also served at
`/docs/csv-template.csv`).

## Columns
| Column | Required | Meaning |
|---|---|---|
| title | yes | Board title |
| description | no | Notes |
| video_url | no | TikTok video URL |
| views, likes, comments, shares, saves | no | Whole numbers ≥ 0, from your own export |
| avg_watch_time_s, video_duration_s | no | Seconds, decimal allowed |
| new_followers | no | Whole number ≥ 0 |
| total_play_time_s | no | Seconds |
| watched_full_pct | no | Percent 0–100 |
| most_stopped_at, most_liked_at | no | `M:SS`, e.g. `0:07` |
| period_start, period_end | no | `YYYY-MM-DD` |
| time_series | no | `label:value;label:value` — views-over-time points from your export |
| gender, age, location, traffic, viewer_type | no | `label:pct;label:pct` — only from your own export |
| top_words | no | `word:count;word:count` |
| retention | no | `seconds:pct;seconds:pct` — retention curve points, e.g. `0:100;7:18;11:10;27:2` (t within video duration, pct 0–100) |
| likes_series, shares_series | no | `seconds:pct;seconds:pct` — likes/shares timing, e.g. `0:82;9:0` |
| search_queries | no | `query:pct;query:pct` — top search queries, e.g. `romantic videos best romance:6.6;love:1.1` |
| location_children | no | `Country>City:pct;Country>City:pct` — city drill-down, e.g. `United States>Austin:8.0;United States>Other:81.0` |
| total_viewers | no | Whole number ≥ 0 — total viewers (Viewers tab) |
| total_viewers_delta | no | Whole number (change vs 1d ago), e.g. `928` |
| eligibility_notice | no | Free text — eligibility notice shown on the board when present |

## Rules
- **This CSV is the ONLY way to get the full detailed fields** (retention,
  traffic sources, demographics, search queries, likes/shares timing). A
  public TikTok link fetch (Apify) returns public fields only — title,
  thumbnail, duration, posted date, views, likes, comments, shares, saves
  — and everything else shows as "Not available from this data source".
  Retention/traffic/demographics need the owner's own TikTok Studio
  export (this CSV) or the official API.
- Header row must include at least `title`.
- A row with an invalid number, date or pair format is rejected with a
  per-row error; valid rows can still be imported.
- Preview is shown before saving; import only happens on Confirm.
- Imported boards are labelled "CSV import — your own TikTok Studio
  export". Audience / time-series columns are stored only when your
  export contains them — they are never auto-generated.
