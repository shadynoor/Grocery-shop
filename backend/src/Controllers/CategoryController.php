<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use App\Services\AuditLogger;
use PDO;

final class CategoryController {
  public function list(): array {
    $pdo = Database::pdo();
    $stmt = $pdo->query('SELECT id, name FROM categories ORDER BY name');
    return ['items' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
  }
  public function create(): array {
    $payload = Auth::requireAdmin(); if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = trim((string)($input['name'] ?? ''));
    if ($name === '') { http_response_code(422); return ['error' => 'validation']; }
    $pdo = Database::pdo();
    $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
    if ($base === '') {
      $base = 'category';
    }
    $slug = $base;
    $check = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE slug = ?');
    $i = 1;
    while (true) {
      $check->execute([$slug]);
      if ((int)$check->fetchColumn() === 0) {
        break;
      }
      $slug = $base . '-' . $i;
      $i++;
    }
    $stmt = $pdo->prepare('INSERT INTO categories (name, slug) VALUES (?, ?)');
    $stmt->execute([$name, $slug]);
    $id = (int)$pdo->lastInsertId();
    AuditLogger::log($payload['sub'] ?? 'admin', 'create', 'category', $id, $input);
    return ['id' => $id];
  }
  public function delete($id): array {
    $payload = Auth::requireAdmin(); if (!$payload) return [];
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
    $stmt->execute([(int)$id]);
    AuditLogger::log($payload['sub'] ?? 'admin', 'delete', 'category', (int)$id, []);
    return ['deleted' => true];
  }
}
