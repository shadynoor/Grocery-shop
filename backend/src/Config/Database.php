<?php
declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;

final class Database {
  private static ?PDO $pdo = null;
  public static function pdo(): PDO {
    if (self::$pdo) return self::$pdo;
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
      Env::get('DB_HOST', 'localhost'),
      Env::get('DB_PORT', '3306'),
      Env::get('DB_NAME', 'grocery'));
    try {
      self::$pdo = new PDO($dsn, Env::get('DB_USER', 'root'), Env::get('DB_PASS', ''));
      self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
      http_response_code(500);
      echo json_encode(['error' => 'db_connection_failed']);
      exit;
    }
    return self::$pdo;
  }
}
