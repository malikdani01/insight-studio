<?php
declare(strict_types=1);
// CSRF tokens — one per session, rotated on login.
final class Csrf {
    public static function token(): string {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }
    public static function field(): string {
        return '<input type="hidden" name="csrf" value="' . e(self::token()) . '">';
    }
    public static function check(?string $token): bool {
        return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
    }
    public static function requireValid(): void {
        if (!self::check($_POST['csrf'] ?? null)) {
            http_response_code(419);
            echo 'Invalid or expired form token. Please go back and try again.';
            exit;
        }
    }
}
