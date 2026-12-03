<?php
declare(strict_types=1);
// Tiny view renderer: views/*.php templates, shared layout in views/layout.php.
final class View {
    public static function render(string $template, array $data = [], string $title = ''): void {
        extract($data, EXTR_SKIP);
        $user = Auth::user();
        $role = Auth::role();
        $active = $data['active'] ?? '';
        $theme = app_theme(); // Light by default; Settings → Appearance
        // switches it (workspace setting + cookie) and every page —
        // including the chrome-free board pages — follows it.
        $content = APP_ROOT . '/views/' . $template . '.php';
        if (!is_file($content)) { http_response_code(500); echo 'Missing view: ' . e($template); exit; }
        // Drain the flashes FIRST, then release the session lock BEFORE
        // the slow HTML is generated (REMAINING 2): PHP's file session
        // handler takes an exclusive flock at session open — even a
        // read_and_close request blocks 4.5s behind a request holding
        // the lock (proven by experiment), so the thumbnail request
        // queued behind the page request and the header painted blank.
        // flashes() is idempotent, so the layout's later call returns
        // the same drained list. After the lock is released the page
        // and its thumbnail load in parallel, and repeat loads come
        // from the browser cache (storage route: immutable 1-year).
        flashes();
        // The CSRF token must exist BEFORE the lock is released:
        // Csrf::field() creates it lazily, and a token created after
        // session_write_close() would never be persisted — every form
        // POST from that page would then fail with 419.
        Csrf::token();
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        ob_start();
        include $content;
        $body = ob_get_clean();
        include APP_ROOT . '/views/layout.php';
    }
    /** Render a view fragment without the layout (unused by default). */
    public static function partial(string $template, array $data = []): string {
        extract($data, EXTR_SKIP);
        ob_start();
        include APP_ROOT . '/views/' . $template . '.php';
        return (string)ob_get_clean();
    }
}
