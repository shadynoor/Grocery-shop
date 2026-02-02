<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use PDO;

final class OrdersController {
  public function adminList(): array {
    if (!Auth::requireAdmin()) return [];
    $pdo = Database::pdo();
    $orders = [];
    $stmt = $pdo->query('SELECT o.id, o.user_id, o.status, o.total_amount, o.delivery_name, o.delivery_address, o.delivery_phone, o.delivery_location_url, o.created_at, u.email AS user_email, u.full_name AS user_full_name, u.phone AS user_phone FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC');
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $orders[] = $row;
    }
    if (count($orders) === 0) return ['items' => []];
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemsByOrder = [];
    $q = $pdo->prepare('SELECT order_id, product_id, name_snapshot, price_snapshot, quantity FROM order_items WHERE order_id IN (' . $placeholders . ') ORDER BY id');
    $q->execute($ids);
    while ($item = $q->fetch(PDO::FETCH_ASSOC)) {
      $oid = (int)$item['order_id'];
      if (!isset($itemsByOrder[$oid])) $itemsByOrder[$oid] = [];
      $itemsByOrder[$oid][] = $item;
    }
    foreach ($orders as &$o) {
      $oid = (int)$o['id'];
      $o['items'] = $itemsByOrder[$oid] ?? [];
    }
    return ['items' => $orders];
  }
  public function createCod(): array {
    $pdo = Database::pdo();
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $delivery = $input['delivery'] ?? [];
    $items = $input['items'] ?? [];
    $name = trim((string)($delivery['name'] ?? ''));
    $address = trim((string)($delivery['address'] ?? ''));
    $phone = trim((string)($delivery['phone'] ?? ''));
    $locationUrl = (string)($delivery['locationUrl'] ?? '');
    if ($name === '' || $address === '' || $phone === '' || !is_array($items) || count($items) === 0) {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $pdo->beginTransaction();
    try {
      $guestId = $this->ensureGuestUser($pdo, $name, $phone);
      $total = 0.0;
      // compute total using authoritative product prices
      foreach ($items as $it) {
        $pid = (int)($it['id'] ?? 0);
        $qty = max(1, (int)($it['quantity'] ?? 1));
        if ($pid <= 0) continue;
        $stmt = $pdo->prepare('SELECT name, price FROM products WHERE id = ?');
        $stmt->execute([$pid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) continue;
        $price = (float)$row['price'];
        $total += $price * $qty;
      }
      $stmt = $pdo->prepare('INSERT INTO orders (user_id, status, total_amount, payment_method_id, delivery_name, delivery_address, delivery_phone, delivery_location_url, created_at) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, NOW())');
      $stmt->execute([$guestId, 'pending', $total, $name, $address, $phone, $locationUrl]);
      $orderId = (int)$pdo->lastInsertId();
      foreach ($items as $it) {
        $pid = (int)($it['id'] ?? 0);
        $qty = max(1, (int)($it['quantity'] ?? 1));
        if ($pid <= 0) continue;
        $stmt = $pdo->prepare('SELECT name, price FROM products WHERE id = ?');
        $stmt->execute([$pid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) continue;
        $nameSnap = (string)$row['name'];
        $priceSnap = (float)$row['price'];
        $insert = $pdo->prepare('INSERT INTO order_items (order_id, product_id, name_snapshot, price_snapshot, quantity) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$orderId, $pid, $nameSnap, $priceSnap, $qty]);
      }
      $pdo->commit();
      return ['orderId' => $orderId, 'status' => 'pending'];
    } catch (\Throwable $e) {
      $pdo->rollBack();
      http_response_code(500);
      return ['error' => 'order_failed'];
    }
  }

  private function ensureGuestUser(PDO $pdo, string $name, string $phone): int {
    $email = 'guest@white-cubes.com';
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $id = $stmt->fetchColumn();
    if ($id) return (int)$id;
    $ins = $pdo->prepare('INSERT INTO users (email, password_hash, full_name, phone, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
    $ins->execute([$email, '', $name, $phone, 'user']);
    return (int)$pdo->lastInsertId();
  }
}
