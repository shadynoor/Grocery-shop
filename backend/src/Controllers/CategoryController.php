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
    $stmt = $pdo->prepare('INSERT INTO categories (name) VALUES (?)');
    $stmt->execute([$name]);
    $id = (int)$pdo->lastInsertId();
    AuditLogger::log($payload['sub'] ?? 'admin', 'create', 'category', $id, $input);
    return ['id' => $id];
  }
}
