<?php
declare(strict_types=1);

namespace App\Config;

final class Jwt {
  private static function b64url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
  }
  public static function sign(array $payload, int $ttlSeconds = 900): string {
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $now = time();
    $payload['iat'] = $now;
    $payload['exp'] = $now + $ttlSeconds;
    $h = self::b64url(json_encode($header));
    $p = self::b64url(json_encode($payload));
    $secret = Env::get('JWT_SECRET', 'change_me');
    $sig = self::b64url(hash_hmac('sha256', "$h.$p", $secret, true));
    return "$h.$p.$sig";
  }
  public static function verify(string $jwt): ?array {
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) return null;
    [$h, $p, $s] = $parts;
    $secret = Env::get('JWT_SECRET', 'change_me');
    $calc = self::b64url(hash_hmac('sha256', "$h.$p", $secret, true));
    if (!hash_equals($calc, $s)) return null;
    $payload = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
    if (!is_array($payload)) return null;
    if (($payload['exp'] ?? 0) < time()) return null;
    return $payload;
  }
}
