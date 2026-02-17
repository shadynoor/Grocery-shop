<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use App\Services\AuditLogger;
use PDO;

final class UsersAdminController {
  public function list(): array {
    if (!Auth::requireAdmin()) return [];
    $pdo = Database::pdo();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 20);
    if ($perPage <= 0) $perPage = 20;
    if ($perPage > 200) $perPage = 200;
    $search = trim((string)($_GET['search'] ?? ''));
    $conds = [];
    $params = [];
    if ($search !== '') {
      $like = '%' . $search . '%';
      $conds[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
      $params[] = $like;
      $params[] = $like;
      $params[] = $like;
    }
    $where = $conds ? ('WHERE ' . implode(' AND ', $conds)) : '';
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users u ' . $where);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    if ($total === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => 0,
        ],
      ];
    }
    $offset = ($page - 1) * $perPage;
    if ($offset >= $total) {
      $page = max(1, (int)ceil($total / $perPage));
      $offset = ($page - 1) * $perPage;
    }
    $sql = 'SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status, u.last_login_at, u.created_at, u.avatar_url
            FROM users u ' . $where . ' ORDER BY u.created_at DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = [
        'id' => (int)$row['id'],
        'fullName' => $row['full_name'],
        'email' => $row['email'],
        'phone' => $row['phone'],
        'role' => $row['role'],
        'status' => $row['status'] ?? 'active',
        'lastLoginAt' => $row['last_login_at'],
        'createdAt' => $row['created_at'],
        'avatarUrl' => $row['avatar_url'],
      ];
    }
    return [
      'items' => $items,
      'pagination' => [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total,
      ],
    ];
  }

  public function deliveryUsers(): array {
    if (!Auth::requireAdmin()) return [];
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id, full_name, email, phone FROM users WHERE role = ? AND status = ? ORDER BY full_name');
    $stmt->execute(['delivery', 'active']);
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = [
        'id' => (int)$row['id'],
        'fullName' => $row['full_name'],
        'email' => $row['email'],
        'phone' => $row['phone'],
      ];
    }
    return ['items' => $items];
  }

  public function create(): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $fullName = trim((string)($input['fullName'] ?? ''));
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $phone = trim((string)($input['phone'] ?? ''));
    $role = (string)($input['role'] ?? 'user');
    $status = (string)($input['status'] ?? 'active');
    $password = (string)($input['password'] ?? '');
    if ($fullName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    if (!in_array($role, ['user', 'admin', 'delivery'], true)) {
      http_response_code(422);
      return ['error' => 'invalid_role'];
    }
    if (!in_array($status, ['active', 'inactive'], true)) {
      http_response_code(422);
      return ['error' => 'invalid_status'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
      http_response_code(422);
      return ['error' => 'email_taken'];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (email, password_hash, full_name, phone, role, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
    $ins->execute([$email, $hash, $fullName, $phone, $role, $status]);
    $id = (int)$pdo->lastInsertId();
    AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'create', 'user', $id, [
      'email' => $email,
      'role' => $role,
      'status' => $status,
    ]);
    return ['id' => $id];
  }

  public function update($id): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $fullName = isset($input['fullName']) ? trim((string)$input['fullName']) : null;
    $phone = isset($input['phone']) ? trim((string)$input['phone']) : null;
    $role = isset($input['role']) ? (string)$input['role'] : null;
    $status = isset($input['status']) ? (string)$input['status'] : null;
    $pdo = Database::pdo();
    $fields = [];
    $vals = [];
    if ($fullName !== null) {
      if ($fullName === '') {
        http_response_code(422);
        return ['error' => 'validation'];
      }
      $fields[] = 'full_name = ?';
      $vals[] = $fullName;
    }
    if ($phone !== null) {
      $fields[] = 'phone = ?';
      $vals[] = $phone;
    }
    if ($role !== null) {
      if (!in_array($role, ['user', 'admin', 'delivery'], true)) {
        http_response_code(422);
        return ['error' => 'invalid_role'];
      }
      $fields[] = 'role = ?';
      $vals[] = $role;
    }
    if ($status !== null) {
      if (!in_array($status, ['active', 'inactive'], true)) {
        http_response_code(422);
        return ['error' => 'invalid_status'];
      }
      $fields[] = 'status = ?';
      $vals[] = $status;
    }
    if (!$fields) {
      return ['updated' => false];
    }
    $fields[] = 'last_login_at = last_login_at';
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $vals[] = (int)$id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($vals);
    if ($stmt->rowCount() === 0) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'update', 'user', (int)$id, $input);
    return ['updated' => true];
  }

  public function bulk(): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $ids = isset($input['ids']) && is_array($input['ids']) ? $input['ids'] : [];
    $action = (string)($input['action'] ?? '');
    if (!$ids || !$action) {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $pdo = Database::pdo();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    if ($action === 'delete') {
      $stmt = $pdo->prepare('DELETE FROM users WHERE id IN (' . $placeholders . ')');
      $stmt->execute($ids);
      AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'bulk_delete', 'user', 0, ['ids' => $ids]);
      return ['updated' => true];
    }
    if ($action === 'activate' || $action === 'deactivate') {
      $status = $action === 'activate' ? 'active' : 'inactive';
      $vals = array_merge([$status], $ids);
      $stmt = $pdo->prepare('UPDATE users SET status = ? WHERE id IN (' . $placeholders . ')');
      $stmt->execute($vals);
      AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'bulk_status', 'user', 0, [
        'ids' => $ids,
        'status' => $status,
      ]);
      return ['updated' => true];
    }
    if ($action === 'role') {
      $role = (string)($input['role'] ?? '');
      if (!in_array($role, ['user', 'admin', 'delivery'], true)) {
        http_response_code(422);
        return ['error' => 'invalid_role'];
      }
      $vals = array_merge([$role], $ids);
      $stmt = $pdo->prepare('UPDATE users SET role = ? WHERE id IN (' . $placeholders . ')');
      $stmt->execute($vals);
      AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'bulk_role', 'user', 0, [
        'ids' => $ids,
        'role' => $role,
      ]);
      return ['updated' => true];
    }
    http_response_code(422);
    return ['error' => 'invalid_action'];
  }

  public function resetPassword($id): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $password = (string)($input['password'] ?? '');
    if ($password === '') {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $stmt->execute([$hash, (int)$id]);
    if ($stmt->rowCount() === 0) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'reset_password', 'user', (int)$id, []);
    return ['updated' => true];
  }

  public function uploadAvatar($id): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    if (!isset($_FILES['avatar'])) {
      http_response_code(400);
      return ['error' => 'no_file'];
    }
    $file = $_FILES['avatar'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
      http_response_code(400);
      return ['error' => 'upload_error'];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
      http_response_code(413);
      return ['error' => 'file_too_large'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed, true)) {
      http_response_code(415);
      return ['error' => 'unsupported_type'];
    }
    $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($docRoot === '') {
      http_response_code(500);
      return ['error' => 'server_config'];
    }
    $dir = $docRoot . '/uploads/users/' . (int)$id;
    if (!is_dir($dir)) {
      mkdir($dir, 0755, true);
    }
    $ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
    $filename = 'avatar.' . $ext;
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
      http_response_code(400);
      return ['error' => 'upload_failed'];
    }
    $url = '/uploads/users/' . (int)$id . '/' . $filename;
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('UPDATE users SET avatar_url = ? WHERE id = ?');
    $stmt->execute([$url, (int)$id]);
    AuditLogger::log((string)($payload['sub'] ?? 'admin'), 'upload_avatar', 'user', (int)$id, []);
    return ['url' => $url];
  }
}
