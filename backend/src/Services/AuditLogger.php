<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use PDO;

final class AuditLogger {
  public static function log(string $adminUser, string $action, string $entityType, int $entityId, array $changes = []): void {
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('INSERT INTO audit_logs (admin_user, action, entity_type, entity_id, changes) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$adminUser, $action, $entityType, $entityId, json_encode($changes)]);
  }
}
