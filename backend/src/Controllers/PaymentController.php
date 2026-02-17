<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Database;
use App\Http\Auth;
use App\Services\PaymobService;

final class PaymentController {
  public function initiate(): array {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $orderId = (int)($input['orderId'] ?? 0);
    $amountCents = (int)($input['amountCents'] ?? 0);
    $billing = $input['billing'] ?? [];
    $shipping = $input['shipping'] ?? [];
    $payload = Auth::optionalUser();
    $userId = (int)($payload['sub'] ?? 0);
    if ($userId > 0) {
      $pdo = Database::pdo();
      $shippingName = trim((string)($shipping['name'] ?? ''));
      $shippingAddress = trim((string)($shipping['address'] ?? ''));
      $shippingPhone = trim((string)($shipping['phone'] ?? ''));
      $shippingEmail = trim((string)($shipping['email'] ?? ''));
      if ($shippingName !== '' && $shippingAddress !== '' && $shippingPhone !== '') {
        $billingName = trim((string)($billing['name'] ?? $shippingName));
        $billingAddress = trim((string)($billing['address'] ?? $shippingAddress));
        $billingPhone = trim((string)($billing['phone'] ?? $shippingPhone));
        $profileStmt = $pdo->prepare('INSERT INTO user_checkout_profiles (user_id, shipping_name, shipping_address, shipping_phone, shipping_email, billing_name, billing_address, billing_phone, preferred_payment_method, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE shipping_name = VALUES(shipping_name), shipping_address = VALUES(shipping_address), shipping_phone = VALUES(shipping_phone), shipping_email = VALUES(shipping_email), billing_name = VALUES(billing_name), billing_address = VALUES(billing_address), billing_phone = VALUES(billing_phone), preferred_payment_method = VALUES(preferred_payment_method), updated_at = NOW()');
        $profileStmt->execute([
          $userId,
          $shippingName,
          $shippingAddress,
          $shippingPhone,
          $shippingEmail !== '' ? $shippingEmail : null,
          $billingName,
          $billingAddress,
          $billingPhone,
          'online',
        ]);
      }
    }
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
