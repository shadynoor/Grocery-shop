<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\PaymobService;

final class PaymentController {
  public function initiate(): array {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $orderId = (int)($input['orderId'] ?? 0);
    $amountCents = (int)($input['amountCents'] ?? 0);
    $billing = $input['billing'] ?? [];
    $service = new PaymobService();
    $token = $service->createPaymentToken($orderId, $amountCents, $billing);
    $iframeUrl = $service->iframeUrl($token);
    return ['iframeUrl' => $iframeUrl];
  }
  public function webhook(): array {
    $payload = file_get_contents('php://input');
    return ['received' => true];
  }
}
