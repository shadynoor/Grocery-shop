<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use App\Services\ReportService;

final class ReportsController {
  public function summary(): array {
    if (!Auth::requireAdmin()) return [];
    $pdo = Database::pdo();
    $dateFrom = isset($_GET['date_from']) ? trim((string)$_GET['date_from']) : '';
    $dateTo = isset($_GET['date_to']) ? trim((string)$_GET['date_to']) : '';
    $service = new ReportService();
    return $service->summary($pdo, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
  }
}

