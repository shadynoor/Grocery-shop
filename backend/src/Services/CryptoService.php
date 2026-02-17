<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;

final class CryptoService {
  private string $key;
  private string $iv;

  public function __construct() {
    $this->key = substr(hash('sha256', Env::get('ENCRYPTION_KEY', 'change_me'), true), 0, 32);
    $this->iv = substr(hash('sha256', Env::get('ENCRYPTION_IV', 'iv_change_me'), true), 0, 16);
  }

  public function encrypt(array $data): string {
    $plain = json_encode($data);
    $cipher = openssl_encrypt($plain, 'AES-256-CBC', $this->key, OPENSSL_RAW_DATA, $this->iv);
    if ($cipher === false) {
      throw new \RuntimeException('encrypt_failed');
    }
    return base64_encode($cipher);
  }

  public function decrypt(string $cipherText): array {
    $raw = base64_decode($cipherText, true);
    if ($raw === false) return [];
    $plain = openssl_decrypt($raw, 'AES-256-CBC', $this->key, OPENSSL_RAW_DATA, $this->iv);
    if (!is_string($plain)) return [];
    $data = json_decode($plain, true);
    return is_array($data) ? $data : [];
  }
}

