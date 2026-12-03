<?php
declare(strict_types=1);
// Provider architecture (Master Prompt §8): platform-neutral contract so a
// future Instagram module can be added without rewriting the core app.
// Phase 1 implements TikTok only, via the Apify placeholder above.
// Instagram is NOT built and is NOT shown as supported anywhere in the UI.
interface AnalyticsProvider {
    public function platform(): string;
    /** Fetch public fields for a post URL. Returns ApifyClient-style result. */
    public function fetchPost(string $url): array;
}

final class TikTokApifyProvider implements AnalyticsProvider {
    public function platform(): string { return 'tiktok'; }
    public function fetchPost(string $url): array { return ApifyClient::fetchVideo($url); }
}

/** Extension point only — no implementation, no UI, no claims of support. */
final class InstagramProviderPlaceholder implements AnalyticsProvider {
    public function platform(): string { return 'instagram'; }
    public function fetchPost(string $url): array {
        return ['ok' => false, 'error' => 'not_implemented'];
    }
}
