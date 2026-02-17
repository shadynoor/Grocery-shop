<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use PDO;

final class OrdersController {
  public function adminList(): array {
    if (!Auth::requireAdmin()) return [];
    $pdo = Database::pdo();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 20);
    if ($perPage <= 0) $perPage = 20;
    if ($perPage > 200) $perPage = 200;
    $conditions = [];
    $params = [];
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    $statusFilter = trim((string)($_GET['status'] ?? ''));
    $orderIdFilter = (int)($_GET['order_id'] ?? 0);
    if ($dateFrom !== '') {
      $conditions[] = 'o.created_at >= ?';
      $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
      $conditions[] = 'o.created_at <= ?';
      $params[] = $dateTo . ' 23:59:59';
    }
    if ($statusFilter !== '') {
      $conditions[] = 'o.status = ?';
      $params[] = $statusFilter;
    }
    if ($orderIdFilter > 0) {
      $conditions[] = 'o.id = ?';
      $params[] = $orderIdFilter;
    }
    $whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';
    $countSql = 'SELECT COUNT(*) FROM orders o ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    if ($total === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => 0
        ]
      ];
    }
    $offset = ($page - 1) * $perPage;
    if ($offset >= $total) {
      $page = max(1, (int)ceil($total / $perPage));
      $offset = ($page - 1) * $perPage;
    }
    $sql = 'SELECT o.id, o.status, o.total_amount, o.delivery_name, o.delivery_address, o.delivery_phone, o.delivery_email, o.delivery_location_url, o.created_at, o.estimated_delivery_at, o.assigned_delivery_id FROM orders o ' . $whereSql . ' ORDER BY o.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $orders[] = [
        'id' => (int)$row['id'],
        'status' => $row['status'],
        'total_amount' => (float)$row['total_amount'],
        'customer_name' => $row['delivery_name'],
        'customer_phone' => $row['delivery_phone'],
        'customer_email' => $row['delivery_email'] ?? null,
        'customer_address' => $row['delivery_address'],
        'customer_location_url' => $row['delivery_location_url'],
        'created_at' => $row['created_at'],
        'estimated_delivery_at' => $row['estimated_delivery_at'],
        'assigned_delivery_id' => $row['assigned_delivery_id'] !== null ? (int)$row['assigned_delivery_id'] : null,
      ];
    }
    if (count($orders) === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => $total
        ]
      ];
    }
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemsByOrder = [];
    $q = $pdo->prepare('SELECT oi.order_id, oi.product_id, oi.name_snapshot, oi.price_snapshot, oi.quantity, p.pricing_type, c.name AS category_name FROM order_items oi JOIN products p ON oi.product_id = p.id LEFT JOIN categories c ON p.category_id = c.id WHERE oi.order_id IN (' . $placeholders . ') ORDER BY oi.id');
    $q->execute($ids);
    while ($item = $q->fetch(PDO::FETCH_ASSOC)) {
      $oid = (int)$item['order_id'];
      if (!isset($itemsByOrder[$oid])) $itemsByOrder[$oid] = [];
      $itemsByOrder[$oid][] = $item;
    }
    foreach ($orders as &$o) {
      $oid = (int)$o['id'];
      $items = $itemsByOrder[$oid] ?? [];
      $itemsTotal = 0.0;
      foreach ($items as $it) {
        $factor = ($it['pricing_type'] ?? 'weight') === 'unit' ? 1.0 : 0.25;
        $itemsTotal += (float)$it['price_snapshot'] * (int)$it['quantity'] * $factor;
      }
      $o['items'] = $items;
      $o['delivery_fee'] = max(0.0, (float)$o['total_amount'] - $itemsTotal);
    }
    return [
      'items' => $orders,
      'pagination' => [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total
      ]
    ];
  }

  public function deliveryList(): array {
    $payload = Auth::requireDelivery();
    if (!$payload) return [];
    $deliveryId = (int)($payload['sub'] ?? 0);
    if ($deliveryId <= 0) {
      http_response_code(401);
      return ['error' => 'unauthorized'];
    }
    $pdo = Database::pdo();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 20);
    if ($perPage <= 0) $perPage = 20;
    if ($perPage > 200) $perPage = 200;
    $conditions = ['o.assigned_delivery_id = ?', "o.status <> 'delivered'"];
    $params = [$deliveryId];
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    if ($dateFrom !== '') {
      $conditions[] = 'o.created_at >= ?';
      $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
      $conditions[] = 'o.created_at <= ?';
      $params[] = $dateTo . ' 23:59:59';
    }
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
    $countSql = 'SELECT COUNT(*) FROM orders o ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    if ($total === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => 0,
        ],
      ];
    }
    $offset = ($page - 1) * $perPage;
    if ($offset >= $total) {
      $page = max(1, (int)ceil($total / $perPage));
      $offset = ($page - 1) * $perPage;
    }
    $sql = 'SELECT o.id, o.status, o.total_amount, o.delivery_name, o.delivery_address, o.delivery_phone, o.delivery_email, o.delivery_location_url, o.created_at FROM orders o ' . $whereSql . ' ORDER BY o.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $orders[] = [
        'id' => (int)$row['id'],
        'status' => $row['status'],
        'total_amount' => (float)$row['total_amount'],
        'customer_name' => $row['delivery_name'],
        'customer_phone' => $row['delivery_phone'],
        'customer_email' => $row['delivery_email'] ?? null,
        'customer_address' => $row['delivery_address'],
        'customer_location_url' => $row['delivery_location_url'],
        'created_at' => $row['created_at'],
      ];
    }
    if (count($orders) === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => $total,
        ],
      ];
    }
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemsByOrder = [];
    $q = $pdo->prepare('SELECT oi.order_id, oi.product_id, oi.name_snapshot, oi.price_snapshot, oi.quantity, p.pricing_type, c.name AS category_name FROM order_items oi JOIN products p ON oi.product_id = p.id LEFT JOIN categories c ON p.category_id = c.id WHERE oi.order_id IN (' . $placeholders . ') ORDER BY oi.id');
    $q->execute($ids);
    while ($item = $q->fetch(PDO::FETCH_ASSOC)) {
      $oid = (int)$item['order_id'];
      if (!isset($itemsByOrder[$oid])) $itemsByOrder[$oid] = [];
      $itemsByOrder[$oid][] = $item;
    }
    foreach ($orders as &$o) {
      $oid = (int)$o['id'];
      $items = $itemsByOrder[$oid] ?? [];
      $itemsTotal = 0.0;
      foreach ($items as $it) {
        $factor = ($it['pricing_type'] ?? 'weight') === 'unit' ? 1.0 : 0.25;
        $itemsTotal += (float)$it['price_snapshot'] * (int)$it['quantity'] * $factor;
      }
      $o['items'] = $items;
      $o['delivery_fee'] = max(0.0, (float)$o['total_amount'] - $itemsTotal);
    }
    return [
      'items' => $orders,
      'pagination' => [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total,
      ],
    ];
  }

  public function createCod(): array {
    $pdo = Database::pdo();
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $delivery = $input['delivery'] ?? [];
    $billing = $input['billing'] ?? [];
    $items = $input['items'] ?? [];
    $name = trim((string)($delivery['name'] ?? ''));
    $address = trim((string)($delivery['address'] ?? ''));
    $phone = trim((string)($delivery['phone'] ?? ''));
    $email = trim((string)($delivery['email'] ?? ''));
    $locationUrl = (string)($delivery['locationUrl'] ?? '');
    $locationLat = isset($delivery['locationLat']) ? (float)$delivery['locationLat'] : null;
    $locationLng = isset($delivery['locationLng']) ? (float)$delivery['locationLng'] : null;
    if ($name === '' || $address === '' || $phone === '' || !is_array($items) || count($items) === 0) {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $pdo->beginTransaction();
    try {
      $userId = $this->resolveUserIdForOrder($pdo, $name, $phone, $email);
      $inventory = new InventoryService();
      $stock = $inventory->reserveStockForOrder($pdo, $items);
      if (!($stock['ok'] ?? false)) {
        $pdo->rollBack();
        http_response_code(422);
        return ['error' => $stock['error'] ?? 'stock', 'details' => $stock['details'] ?? []];
      }
      $itemTotal = (float)$stock['total'];

      $deliveryFee = 0.0;
      $settingsStmt = $pdo->query('SELECT store_lat, store_lng, price_per_km, min_fee, free_over_amount FROM delivery_settings WHERE id = 1');
      $settings = $settingsStmt->fetch(PDO::FETCH_ASSOC);

      if ($settings) {
        $minFee = (float)$settings['min_fee'];
        $pricePerKm = (float)$settings['price_per_km'];
        $freeOverAmount = (float)$settings['free_over_amount'];

        if ($itemTotal >= $freeOverAmount) {
          $deliveryFee = 0.0;
        } else {
          $distanceKm = 0.0;
          if ($locationLat !== null && $locationLng !== null) {
            $distanceKm = $this->haversineDistanceKm(
              (float)$settings['store_lat'],
              (float)$settings['store_lng'],
              $locationLat,
              $locationLng
            );
          }
          $rawFee = $distanceKm * $pricePerKm;
          $deliveryFee = max($minFee, $rawFee);
        }
      }

      $total = $itemTotal + $deliveryFee;
      $stmt = $pdo->prepare('INSERT INTO orders (user_id, status, total_amount, payment_method_id, delivery_name, delivery_address, delivery_phone, delivery_email, delivery_location_url, created_at) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, NOW())');
      $stmt->execute([$userId, 'pending', $total, $name, $address, $phone, $email !== '' ? $email : null, $locationUrl]);
      $orderId = (int)$pdo->lastInsertId();
      foreach ($stock['items'] as $it) {
        $pid = (int)$it['product_id'];
        $qty = (int)$it['quantity'];
        $nameSnap = (string)$it['name'];
        $priceSnap = (float)$it['price'];
        $insert = $pdo->prepare('INSERT INTO order_items (order_id, product_id, name_snapshot, price_snapshot, quantity) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$orderId, $pid, $nameSnap, $priceSnap, $qty]);
      }
      if ($userId > 0) {
        $billingName = trim((string)($billing['name'] ?? $name));
        $billingAddress = trim((string)($billing['address'] ?? $address));
        $billingPhone = trim((string)($billing['phone'] ?? $phone));
        $profileStmt = $pdo->prepare('INSERT INTO user_checkout_profiles (user_id, shipping_name, shipping_address, shipping_phone, shipping_email, billing_name, billing_address, billing_phone, preferred_payment_method, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE shipping_name = VALUES(shipping_name), shipping_address = VALUES(shipping_address), shipping_phone = VALUES(shipping_phone), shipping_email = VALUES(shipping_email), billing_name = VALUES(billing_name), billing_address = VALUES(billing_address), billing_phone = VALUES(billing_phone), preferred_payment_method = VALUES(preferred_payment_method), updated_at = NOW()');
        $profileStmt->execute([
          $userId,
          $name,
          $address,
          $phone,
          $email !== '' ? $email : null,
          $billingName,
          $billingAddress,
          $billingPhone,
          'cod',
        ]);
      }
      AuditLogger::log('system', 'create', 'order', $orderId, ['method' => 'cod']);
      $pdo->commit();
      return ['orderId' => $orderId, 'status' => 'pending'];
    } catch (\Throwable $e) {
      $pdo->rollBack();
      http_response_code(500);
      return ['error' => 'order_failed'];
    }
  }

  public function markDelivered($id): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?');
    $stmt->execute(['delivered', (int)$id]);
    if ($stmt->rowCount() === 0) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    $adminId = (string)($payload['sub'] ?? 'admin');
    AuditLogger::log($adminId, 'update_status', 'order', (int)$id, ['status' => 'delivered']);
    $hist = $pdo->prepare('INSERT INTO order_status_history (order_id, stage, note, changed_by) VALUES (?, ?, ?, ?)');
    $hist->execute([(int)$id, 'delivered', null, $adminId]);
    return ['updated' => true, 'status' => 'delivered'];
  }

  public function adminUpdateStatus($id): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $stage = (string)($input['stage'] ?? '');
    $eta = trim((string)($input['estimatedDeliveryAt'] ?? ''));
    if ($stage === '') {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id, status FROM orders WHERE id = ?');
    $stmt->execute([(int)$id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    $statusMap = [
      'ordered' => 'pending',
      'in_progress' => 'processing',
      'packed' => 'processing',
      'on_the_way' => 'shipped',
      'out_for_delivery' => 'shipped',
      'delivered' => 'delivered',
      'cancelled' => 'cancelled',
      'returned' => 'cancelled',
      'partial_delivered' => 'delivered',
    ];
    if (!isset($statusMap[$stage])) {
      http_response_code(422);
      return ['error' => 'invalid_stage'];
    }
    $newStatus = $statusMap[$stage];
    $etaValue = null;
    if ($eta !== '') {
      $etaValue = $eta;
    }
    $upd = $pdo->prepare('UPDATE orders SET status = ?, estimated_delivery_at = COALESCE(?, estimated_delivery_at), updated_at = NOW() WHERE id = ?');
    $upd->execute([$newStatus, $etaValue, (int)$id]);
    $adminId = (string)($payload['sub'] ?? 'admin');
    $hist = $pdo->prepare('INSERT INTO order_status_history (order_id, stage, note, changed_by) VALUES (?, ?, ?, ?)');
    $note = null;
    $hist->execute([(int)$id, $stage, $note, $adminId]);
    AuditLogger::log($adminId, 'update_status', 'order', (int)$id, ['stage' => $stage, 'status' => $newStatus]);
    return ['updated' => true, 'status' => $newStatus, 'stage' => $stage, 'estimated_delivery_at' => $etaValue];
  }

  public function adminBulkUpdateStatus(): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $orderIds = $input['orderIds'] ?? [];
    $stage = (string)($input['stage'] ?? '');
    $eta = trim((string)($input['estimatedDeliveryAt'] ?? ''));
    if (!is_array($orderIds) || count($orderIds) === 0 || $stage === '') {
      http_response_code(422);
      return ['error' => 'validation'];
    }
    $pdo = Database::pdo();
    $statusMap = [
      'ordered' => 'pending',
      'in_progress' => 'processing',
      'packed' => 'processing',
      'on_the_way' => 'shipped',
      'out_for_delivery' => 'shipped',
      'delivered' => 'delivered',
      'cancelled' => 'cancelled',
      'returned' => 'cancelled',
      'partial_delivered' => 'delivered',
    ];
    if (!isset($statusMap[$stage])) {
      http_response_code(422);
      return ['error' => 'invalid_stage'];
    }
    $newStatus = $statusMap[$stage];
    $etaValue = $eta !== '' ? $eta : null;
    $adminId = (string)($payload['sub'] ?? 'admin');
    $pdo->beginTransaction();
    try {
      $upd = $pdo->prepare('UPDATE orders SET status = ?, estimated_delivery_at = COALESCE(?, estimated_delivery_at), updated_at = NOW() WHERE id = ?');
      $hist = $pdo->prepare('INSERT INTO order_status_history (order_id, stage, note, changed_by) VALUES (?, ?, ?, ?)');
      foreach ($orderIds as $rawId) {
        $orderId = (int)$rawId;
        if ($orderId <= 0) continue;
        $upd->execute([$newStatus, $etaValue, $orderId]);
        $hist->execute([$orderId, $stage, null, $adminId]);
        AuditLogger::log($adminId, 'update_status', 'order', $orderId, ['stage' => $stage, 'status' => $newStatus]);
      }
      $pdo->commit();
    } catch (\Throwable $e) {
      $pdo->rollBack();
      http_response_code(500);
      return ['error' => 'bulk_failed'];
    }
    return ['updated' => true];
  }

  public function assignDelivery($id): array {
    $payload = Auth::requireAdmin();
    if (!$payload) return [];
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $raw = $input['deliveryUserId'] ?? null;
    $deliveryUserId = null;
    if ($raw !== null && $raw !== '') {
      if (!is_numeric($raw)) {
        http_response_code(422);
        return ['error' => 'invalid_delivery_user'];
      }
      $deliveryUserId = (int)$raw;
      if ($deliveryUserId <= 0) {
        $deliveryUserId = null;
      }
    }
    $pdo = Database::pdo();
    $assignedId = null;
    if ($deliveryUserId !== null && $deliveryUserId > 0) {
      $u = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = ? AND status = ?');
      $u->execute([$deliveryUserId, 'delivery', 'active']);
      $userId = $u->fetchColumn();
      if (!$userId) {
        http_response_code(422);
        return ['error' => 'invalid_delivery_user'];
      }
      $assignedId = (int)$userId;
    }
    $stmt = $pdo->prepare('UPDATE orders SET assigned_delivery_id = ?, updated_at = NOW() WHERE id = ?');
    $stmt->execute([$assignedId, (int)$id]);
    if ($stmt->rowCount() === 0) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    $adminId = (string)($payload['sub'] ?? 'admin');
    AuditLogger::log($adminId, 'assign_delivery', 'order', (int)$id, [
      'assigned_delivery_id' => $assignedId,
    ]);
    return ['updated' => true, 'assignedDeliveryId' => $assignedId];
  }

  private function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $r = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
      + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
      * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $r * $c;
  }

  public function updateStatusByDelivery($id): array {
    $payload = Auth::requireDelivery();
    if (!$payload) return [];
    $deliveryId = (int)($payload['sub'] ?? 0);
    if ($deliveryId <= 0) {
      http_response_code(401);
      return ['error' => 'unauthorized'];
    }
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $status = (string)($input['status'] ?? '');
    $allowed = ['processing', 'shipped', 'delivered'];
    if (!in_array($status, $allowed, true)) {
      http_response_code(422);
      return ['error' => 'invalid_status'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT assigned_delivery_id FROM orders WHERE id = ?');
    $stmt->execute([(int)$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    $assignedId = (int)($row['assigned_delivery_id'] ?? 0);
    if ($assignedId !== $deliveryId) {
      http_response_code(403);
      return ['error' => 'forbidden'];
    }
    $upd = $pdo->prepare('UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?');
    $upd->execute([$status, (int)$id]);
    $tag = 'delivery#' . $deliveryId;
    AuditLogger::log($tag, 'update_status', 'order', (int)$id, ['status' => $status]);
    $stage = $status === 'processing' ? 'in_progress' : ($status === 'shipped' ? 'on_the_way' : 'delivered');
    $hist = $pdo->prepare('INSERT INTO order_status_history (order_id, stage, note, changed_by) VALUES (?, ?, ?, ?)');
    $hist->execute([(int)$id, $stage, null, $tag]);
    return ['updated' => true, 'status' => $status];
  }

  public function lastDeliveryAddress(): array {
    $payload = Auth::requireUser();
    if (!$payload) return [];
    $userId = (int)($payload['sub'] ?? 0);
    if ($userId <= 0) {
      http_response_code(401);
      return ['error' => 'unauthorized'];
    }
    $pdo = Database::pdo();
    $pstmt = $pdo->prepare('SELECT shipping_name, shipping_address, shipping_phone, shipping_email FROM user_checkout_profiles WHERE user_id = ?');
    $pstmt->execute([$userId]);
    $prow = $pstmt->fetch(PDO::FETCH_ASSOC);
    if ($prow) {
      return [
        'hasAddress' => true,
        'name' => $prow['shipping_name'],
        'address' => $prow['shipping_address'],
        'phone' => $prow['shipping_phone'],
        'email' => $prow['shipping_email'],
        'locationUrl' => null,
      ];
    }
    $stmt = $pdo->prepare('SELECT delivery_name, delivery_address, delivery_phone, delivery_email, delivery_location_url FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      return ['hasAddress' => false];
    }
    return [
      'hasAddress' => true,
      'name' => $row['delivery_name'],
      'address' => $row['delivery_address'],
      'phone' => $row['delivery_phone'],
      'email' => $row['delivery_email'],
      'locationUrl' => $row['delivery_location_url'],
    ];
  }

  public function userList(): array {
    $payload = Auth::requireUser();
    if (!$payload) return [];
    $userId = (int)($payload['sub'] ?? 0);
    if ($userId <= 0) {
      http_response_code(401);
      return ['error' => 'unauthorized'];
    }
    $pdo = Database::pdo();
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 20);
    if ($perPage <= 0) $perPage = 20;
    if ($perPage > 200) $perPage = 200;
    $conditions = ['o.user_id = ?'];
    $params = [$userId];
    $statusFilter = trim((string)($_GET['status'] ?? ''));
    $orderIdFilter = (int)($_GET['order_id'] ?? 0);
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    if ($statusFilter !== '') {
      $conditions[] = 'o.status = ?';
      $params[] = $statusFilter;
    }
    if ($orderIdFilter > 0) {
      $conditions[] = 'o.id = ?';
      $params[] = $orderIdFilter;
    }
    if ($dateFrom !== '') {
      $conditions[] = 'o.created_at >= ?';
      $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
      $conditions[] = 'o.created_at <= ?';
      $params[] = $dateTo . ' 23:59:59';
    }
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
    $countSql = 'SELECT COUNT(*) FROM orders o ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    if ($total === 0) {
      return [
        'items' => [],
        'pagination' => [
          'page' => $page,
          'perPage' => $perPage,
          'total' => 0,
        ],
      ];
    }
    $offset = ($page - 1) * $perPage;
    if ($offset >= $total) {
      $page = max(1, (int)ceil($total / $perPage));
      $offset = ($page - 1) * $perPage;
    }
    $sql = 'SELECT o.id, o.status, o.total_amount, o.delivery_name, o.delivery_address, o.delivery_phone, o.delivery_email, o.delivery_location_url, o.created_at, o.estimated_delivery_at FROM orders o ' . $whereSql . ' ORDER BY o.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $orders[] = [
        'id' => (int)$row['id'],
        'status' => $row['status'],
        'total_amount' => (float)$row['total_amount'],
        'delivery_name' => $row['delivery_name'],
        'delivery_address' => $row['delivery_address'],
        'delivery_phone' => $row['delivery_phone'],
        'delivery_email' => $row['delivery_email'] ?? null,
        'delivery_location_url' => $row['delivery_location_url'],
        'created_at' => $row['created_at'],
        'estimated_delivery_at' => $row['estimated_delivery_at'],
      ];
    }
    return [
      'items' => $orders,
      'pagination' => [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total,
      ],
    ];
  }

  public function tracking($id): array {
    $payload = Auth::requireUser();
    if (!$payload) return [];
    $userId = (int)($payload['sub'] ?? 0);
    if ($userId <= 0) {
      http_response_code(401);
      return ['error' => 'unauthorized'];
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id, user_id, status, total_amount, delivery_name, delivery_address, delivery_phone, delivery_email, delivery_location_url, created_at, estimated_delivery_at FROM orders WHERE id = ?');
    $stmt->execute([(int)$id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
      http_response_code(404);
      return ['error' => 'not_found'];
    }
    if ((int)$order['user_id'] !== $userId) {
      http_response_code(403);
      return ['error' => 'forbidden'];
    }
    $hist = $pdo->prepare('SELECT stage, note, changed_by, created_at FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC');
    $hist->execute([(int)$id]);
    $timeline = [];
    while ($row = $hist->fetch(PDO::FETCH_ASSOC)) {
      $timeline[] = [
        'stage' => $row['stage'],
        'note' => $row['note'],
        'changed_by' => $row['changed_by'],
        'created_at' => $row['created_at'],
      ];
    }
    return [
      'order' => [
        'id' => (int)$order['id'],
        'status' => $order['status'],
        'total_amount' => (float)$order['total_amount'],
        'delivery_name' => $order['delivery_name'],
        'delivery_address' => $order['delivery_address'],
        'delivery_phone' => $order['delivery_phone'],
        'delivery_email' => $order['delivery_email'],
        'delivery_location_url' => $order['delivery_location_url'],
        'created_at' => $order['created_at'],
        'estimated_delivery_at' => $order['estimated_delivery_at'],
      ],
      'timeline' => $timeline,
    ];
  }

  private function resolveUserIdForOrder(PDO $pdo, string $name, string $phone, string $email): int {
    $payload = Auth::optionalUser();
    if ($payload && ($payload['role'] ?? '') === 'user') {
      $id = (int)($payload['sub'] ?? 0);
      if ($id > 0) return $id;
    }
    $normalizedEmail = strtolower(trim($email));
    if ($normalizedEmail === '') {
      $normalizedEmail = 'guest+' . md5($name . '|' . $phone . '|' . microtime(true)) . '@example.com';
    }
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$normalizedEmail]);
    $existing = $stmt->fetchColumn();
    if ($existing) return (int)$existing;
    $ins = $pdo->prepare('INSERT INTO users (email, password_hash, full_name, phone, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
    $ins->execute([$normalizedEmail, '', $name, $phone, 'guest']);
    return (int)$pdo->lastInsertId();
  }
}
