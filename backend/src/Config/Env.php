<?php
declare(strict_types=1);

namespace App\Config;

final class Env {
  public static function get(string $key, string $default = ''): string {
    $val = getenv($key);
    return $val !== false ? (string)$val : $default;
  }
  public static function allowedOrigins(): array {
    $raw = self::get('CORS_ALLOWED_ORIGINS', '*');
    return array_filter(array_map('trim', explode(',', $raw)));
  }
  public static function corsOriginForRequest(): string {
    return '*';
  }
  public static function paymobApiKey(): string {
    return self::get('PAYMOB_API_KEY');
  }
  public static function paymobIntegrationId(): string {
    return self::get('PAYMOB_INTEGRATION_ID');
  }
  public static function paymobIframeId(): string {
    return self::get('PAYMOB_IFRAME_ID');
  }
}
