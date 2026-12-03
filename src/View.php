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
