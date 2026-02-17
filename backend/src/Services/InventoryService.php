<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\AuditLogger;

final class InventoryService {
  public function reserveStockForOrder(PDO $pdo, array $items): array {
    $aggregated = [];
    foreach ($items as $it) {
      $pid = (int)($it['id'] ?? 0);
      $qty = max(1, (int)($it['quantity'] ?? 1));
      if ($pid <= 0 || $qty <= 0) {
        continue;
      }
      if (!isset($aggregated[$pid])) {
        $aggregated[$pid] = 0;
      }
      $aggregated[$pid] += $qty;
    }
    if (!$aggregated) {
      return [
        'ok' => false,
        'error' => 'validation',
        'details' => [],
      ];
    }
    $productIds = array_keys($aggregated);
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $pdo->prepare('SELECT id, name, price, available_qty, stock_status FROM products WHERE id IN (' . $placeholders . ') FOR UPDATE');
    $stmt->execute($productIds);
    $rows = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $rows[(int)$row['id']] = $row;
    }
    $problems = [];
    foreach ($aggregated as $pid => $qty) {
      if (!isset($rows[$pid])) {
        $problems[] = [
          'productId' => $pid,
          'available' => 0,
          'requested' => $qty,
        ];
        continue;
      }
      $available = (int)$rows[$pid]['available_qty'];
      $status = (string)$rows[$pid]['stock_status'];
      if ($available < $qty || $status === 'out_of_stock') {
        $problems[] = [
          'productId' => $pid,
          'available' => $available,
          'requested' => $qty,
        ];
      }
    }
    if ($problems) {
      return [
        'ok' => false,
        'error' => 'out_of_stock',
        'details' => $problems,
      ];
    }
    $normalized = [];
    $total = 0.0;
    $unitWeightKg = 0.25;
    foreach ($aggregated as $pid => $qty) {
      $row = $rows[$pid];
      $price = (float)$row['price'];
      $name = (string)$row['name'];
      $total += $price * $qty * $unitWeightKg;
      $newQty = (int)$row['available_qty'] - $qty;
      $newStatus = $newQty > 0 ? 'in_stock' : 'out_of_stock';
      $update = $pdo->prepare('UPDATE products SET available_qty = ?, stock_status = ?, updated_at = NOW() WHERE id = ?');
      $update->execute([$newQty, $newStatus, $pid]);
      AuditLogger::log('system', 'stock_decrement', 'product', $pid, [
        'old_qty' => (int)$row['available_qty'],
        'new_qty' => $newQty,
        'change' => -$qty,
      ]);
      $normalized[] = [
        'product_id' => $pid,
        'name' => $name,
        'price' => $price,
        'quantity' => $qty,
      ];
    }
    return [
      'ok' => true,
      'items' => $normalized,
      'total' => $total,
    ];
  }
}
