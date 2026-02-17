<?php
declare(strict_types=1);

namespace App\Http;

use App\Config\Jwt;

final class Auth {
  public static function bearerPayload(): ?array {
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($hdr === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
      $hdr = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if ($hdr === '' && function_exists('getallheaders')) {
      $headers = getallheaders();
      $hdr = $headers['Authorization'] ?? ($headers['authorization'] ?? '');
    }
    if ($hdr === '' && function_exists('apache_request_headers')) {
      $headers = apache_request_headers();
      $hdr = $headers['Authorization'] ?? ($headers['authorization'] ?? '');
    }
    if (!$hdr || stripos($hdr, 'Bearer ') !== 0) return null;
    $token = substr($hdr, 7);
    return Jwt::verify($token);
  }
  public static function requireAdmin(): ?array {
    $payload = self::bearerPayload();
    if (!$payload || ($payload['role'] ?? '') !== 'admin') {
      http_response_code(401);
      echo json_encode(['error' => 'unauthorized']);
      return null;
    }
    return $payload;
  }

  public static function requireUser(): ?array {
    $payload = self::bearerPayload();
    if (!$payload || ($payload['role'] ?? '') !== 'user') {
      http_response_code(401);
      echo json_encode(['error' => 'unauthorized']);
      return null;
    }
    return $payload;
  }

  public static function requireDelivery(): ?array {
    $payload = self::bearerPayload();
    if (!$payload || ($payload['role'] ?? '') !== 'delivery') {
      http_response_code(401);
      echo json_encode(['error' => 'unauthorized']);
      return null;
    }
    return $payload;
  }

  public static function optionalUser(): ?array {
    return self::bearerPayload();
  }
}
