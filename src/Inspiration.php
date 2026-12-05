<?php
// Insight Studio — fixed Creation Inspiration list (Round 37).
// Real TikTok's Inspiration tab shows the same ranked "Trending posts"
// list on every board: it is TikTok's own trending content, not
// per-board data. The six posts below are verbatim from the user's own
// real-TikTok screenshot (2026-12-05): titles, authors and like counts
// exactly as shown there, with the thumbnails + author avatars cropped
// from that same screenshot (public/assets/img/insp/). Nothing here is
// invented — Similar posts / Followers view have no data source, so
// they render honest empty states instead of invented posts.
// Stored per-board inspiration_posts rows are inert after Round 37:
// the view never reads them, and an editor Save must not wipe them
// (the update route only includes the key when the form submits it).
declare(strict_types=1);

final class Inspiration
{
    /**
     * The six fixed trending posts, in rank order. 'likes' is the
     * display string exactly as real TikTok shows it (159.2K / 197.7K
     * keep one decimal — fmt_headline() truncates K values, so the
     * strings are stored verbatim instead of formatted from numbers).
     * Titles are verbatim as shown, including the trailing "…" where
     * real TikTok truncates them; the 2-line CSS clamp keeps the
     * rendering identical.
     */
    public const POSTS = [
        [
            'title' => 'Ep. 701 - Career Ladder 🪜 His job would get him EXPELLED at sch…',
            'author' => 'Max Klymenko',
            'likes' => '1.2M',
            'thumb' => '/assets/img/insp/thumb1.jpg',
            'avatar' => '/assets/img/insp/av1.jpg',
        ],
        [
            'title' => 'Did that silver car just drive into a learner sitting at a red light? 🙄 …',
            'author' => 'UB1UB2',
            'likes' => '159.2K',
            'thumb' => '/assets/img/insp/thumb2.jpg',
            'avatar' => '/assets/img/insp/av2.jpg',
        ],
        [
            'title' => 'This is canon',
            'author' => 'mckenna grace :)',
            'likes' => '4.2M',
            'thumb' => '/assets/img/insp/thumb3.jpg',
            'avatar' => '/assets/img/insp/av3.jpg',
        ],
        [
            'title' => 'Such an incredible lady! Her Husband made it clear that he st…',
            'author' => 'Psychic Medium Dean ®',
            'likes' => '197.7K',
            'thumb' => '/assets/img/insp/thumb4.jpg',
            'avatar' => '/assets/img/insp/av4.jpg',
        ],
        [
            'title' => 'First time flipping a pancake… rate my flip out of 10:',
            'author' => 'Lenny',
            'likes' => '7.3M',
            'thumb' => '/assets/img/insp/thumb5.jpg',
            'avatar' => '/assets/img/insp/av5.jpg',
        ],
        [
            'title' => 'more people need to know | ib: @NATHAN #satire',
            'author' => 'ian lex',
            'likes' => '1.3M',
            'thumb' => '/assets/img/insp/thumb6.jpg',
            'avatar' => '/assets/img/insp/av6.jpg',
        ],
    ];

    /** The fixed list, identical on every board. */
    public static function fixedPosts(): array
    {
        return self::POSTS;
    }

    /** Rank badge class: 1 gold, 2 silver, 3 bronze, 4–6 neutral. */
    public static function rankClass(int $rank): string
    {
        return $rank === 1 ? 'rank-1' : ($rank === 2 ? 'rank-2' : ($rank === 3 ? 'rank-3' : 'rank-rest'));
    }
}
