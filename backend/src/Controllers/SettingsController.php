<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use PDO;

final class SettingsController {
  public function getDelivery(): array {
    $pdo = Database::pdo();
    $stmt = $pdo->query('SELECT store_lat, store_lng, price_per_km, min_fee, free_over_amount FROM delivery_settings WHERE id = 1');
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      http_response_code(404);
      return ['error' => 'not_configured'];
    }
    return [
      'storeLat' => (float)$row['store_lat'],
      'storeLng' => (float)$row['store_lng'],
      'pricePerKm' => (float)$row['price_per_km'],
      'minFee' => (float)$row['min_fee'],
      'freeOverAmount' => (float)$row['free_over_amount'],
    ];
  }

  public function getDeliveryAdmin(): array {
    if (!Auth::requireAdmin()) return [];
    return $this->getDelivery();
  }

  public function updateDelivery(): array {
    if (!Auth::requireAdmin()) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $storeLat = (float)($input['storeLat'] ?? 0);
    $storeLng = (float)($input['storeLng'] ?? 0);
    $pricePerKm = max(0, (float)($input['pricePerKm'] ?? 0));
    $minFee = max(0, (float)($input['minFee'] ?? 0));
    $freeOverAmount = max(0, (float)($input['freeOverAmount'] ?? 0));

    $pdo = Database::pdo();
    $stmt = $pdo->prepare(
      'INSERT INTO delivery_settings (id, store_lat, store_lng, price_per_km, min_fee, free_over_amount, updated_at)
       VALUES (1, ?, ?, ?, ?, ?, NOW())
       ON DUPLICATE KEY UPDATE
         store_lat = VALUES(store_lat),
         store_lng = VALUES(store_lng),
         price_per_km = VALUES(price_per_km),
         min_fee = VALUES(min_fee),
         free_over_amount = VALUES(free_over_amount),
         updated_at = NOW()'
    );
    $stmt->execute([$storeLat, $storeLng, $pricePerKm, $minFee, $freeOverAmount]);
    return ['updated' => true];
  }
}

