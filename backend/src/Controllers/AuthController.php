<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Jwt;

final class AuthController {
  public function login(): array {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $username = (string)($input['username'] ?? '');
    $password = (string)($input['password'] ?? '');
    if ($username === 'admin' && $password === 'admin123') {
      $token = Jwt::sign(['sub' => 'admin', 'role' => 'admin']);
      return ['token' => $token, 'role' => 'admin'];
    }
    http_response_code(401);
    return ['error' => 'invalid_credentials'];
  }
}
