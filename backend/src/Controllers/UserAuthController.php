<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Config\Jwt;
use PDO;

final class UserAuthController {
  public function register(): array {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    $fullName = trim((string)($input['fullName'] ?? ''));
    $phone = trim((string)($input['phone'] ?? ''));
    if ($email === '' || $password === '' || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    if (!$this->isStrongPassword($password)) {
      http_response_code(422);
      return ['error' => 'weak_password'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
      http_response_code(422);
      return ['error' => 'email_taken'];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (email, password_hash, full_name, phone, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
    $ins->execute([$email, $hash, $fullName, $phone, 'user']);
    $userId = (int)$pdo->lastInsertId();

    return ['success' => true, 'userId' => $userId];
  }

  public function registerAndLogin(): array {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    $fullName = trim((string)($input['fullName'] ?? ''));
    $phone = trim((string)($input['phone'] ?? ''));
    if ($email === '' || $password === '' || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    if (!$this->isStrongPassword($password)) {
      http_response_code(422);
      return ['error' => 'weak_password'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
      http_response_code(422);
      return ['error' => 'email_taken'];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (email, password_hash, full_name, phone, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
    $ins->execute([$email, $hash, $fullName, $phone, 'user']);
    $userId = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
    $token = Jwt::sign(['sub' => $userId, 'role' => 'user']);
    return ['token' => $token, 'role' => 'user'];
  }

  public function login(): array {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    if ($email === '' || $password === '') {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ? AND (role = ? OR role = ?) AND status = ?');
    $stmt->execute([$email, 'user', 'guest', 'active']);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      http_response_code(401);
      return ['error' => 'invalid_credentials'];
    }
    if (!password_verify($password, (string)$row['password_hash'])) {
      http_response_code(401);
      return ['error' => 'invalid_credentials'];
    }
    $userId = (int)$row['id'];
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
    $token = Jwt::sign(['sub' => $userId, 'role' => 'user']);
    return ['token' => $token, 'role' => 'user'];
  }

  private function isStrongPassword(string $password): bool {
    if (strlen($password) < 8) return false;
    if (!preg_match('/[A-Za-z]/', $password)) return false;
    if (!preg_match('/[0-9]/', $password)) return false;
    return true;
  }
}
