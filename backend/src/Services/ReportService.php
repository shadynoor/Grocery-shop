<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class ReportService {
  public function summary(PDO $pdo, ?string $dateFrom, ?string $dateTo): array {
    $conditions = ["o.status <> 'cancelled'"];
    $params = [];
    if ($dateFrom !== null && $dateFrom !== '') {
      $conditions[] = 'o.created_at >= ?';
      $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== null && $dateTo !== '') {
      $conditions[] = 'o.created_at <= ?';
      $params[] = $dateTo . ' 23:59:59';
    }
    $whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

    $stmt = $pdo->prepare('SELECT COUNT(*) AS orders_count, COALESCE(SUM(o.total_amount), 0) AS total_revenue FROM orders o ' . $whereSql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['orders_count' => 0, 'total_revenue' => 0];
    $ordersCount = (int)$row['orders_count'];
    $totalRevenue = (float)$row['total_revenue'];

    $avgOrderValue = $ordersCount > 0 ? $totalRevenue / $ordersCount : 0.0;

    $dailyStmt = $pdo->prepare('SELECT DATE(o.created_at) AS day, COUNT(*) AS orders_count, COALESCE(SUM(o.total_amount),0) AS revenue FROM orders o ' . $whereSql . ' GROUP BY DATE(o.created_at) ORDER BY day');
    $dailyStmt->execute($params);
    $revenueByDay = [];
    while ($d = $dailyStmt->fetch(PDO::FETCH_ASSOC)) {
      $revenueByDay[] = [
        'day' => $d['day'],
        'orders' => (int)$d['orders_count'],
        'revenue' => (float)$d['revenue'],
      ];
    }

    $unitWeightKg = 0.25;
    $productSql = 'SELECT oi.product_id, oi.name_snapshot AS name, COALESCE(SUM(oi.quantity),0) AS units, COALESCE(SUM(oi.price_snapshot * oi.quantity * ' . $unitWeightKg . '),0) AS revenue 
      FROM order_items oi 
      JOIN orders o ON oi.order_id = o.id ' . $whereSql . ' 
      GROUP BY oi.product_id, oi.name_snapshot 
      ORDER BY revenue DESC 
      LIMIT 20';
    $productStmt = $pdo->prepare($productSql);
    $productStmt->execute($params);
    $products = [];
    $totalWeightKg = 0.0;
    while ($p = $productStmt->fetch(PDO::FETCH_ASSOC)) {
      $units = (int)$p['units'];
      $weightKg = $units * $unitWeightKg;
      $totalWeightKg += $weightKg;
      $products[] = [
        'product_id' => (int)$p['product_id'],
        'name' => $p['name'],
        'units' => $units,
        'weightKg' => $weightKg,
        'revenue' => (float)$p['revenue'],
      ];
    }

    return [
      'summary' => [
        'ordersCount' => $ordersCount,
        'totalRevenue' => $totalRevenue,
        'averageOrderValue' => $avgOrderValue,
        'totalWeightKg' => $totalWeightKg,
      ],
      'revenueByDay' => $revenueByDay,
      'topProducts' => $products,
    ];
  }
}

