<?php
declare(strict_types=1);
// Audit trail — every create/update/delete/invite/role change is logged.
final class Audit {
    public static function log(?int $wsId, ?int $userId, string $action, string $entity, ?int $entityId, string $detail = ''): void {
        Database::pdo()->prepare(
            'INSERT INTO audit_logs (workspace_id, user_id, action, entity_type, entity_id, detail)
             VALUES (?,?,?,?,?,?)')->execute([$wsId, $userId, $action, $entity, $entityId, $detail]);
    }
    public static function recent(int $wsId, int $limit = 50): array {
        $st = Database::pdo()->prepare(
            'SELECT a.*, u.display_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id
             WHERE a.workspace_id=? ORDER BY a.created_at DESC, a.id DESC LIMIT ?');
        $st->execute([$wsId, $limit]);
        return $st->fetchAll();
    }
}
