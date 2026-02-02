<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;

final class PaymobService {
  private function call(string $url, array $payload): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) throw new \RuntimeException('paymob_error');
    $json = json_decode($resp, true);
    if (!is_array($json)) throw new \RuntimeException('invalid_response');
    return $json;
  }
  public function createPaymentToken(int $orderId, int $amountCents, array $billing): string {
    $auth = $this->call('https://accept.paymob.com/api/auth/tokens', [
      'api_key' => Env::paymobApiKey()
    ]);
    $order = $this->call('https://accept.paymob.com/api/ecommerce/orders', [
      'auth_token' => $auth['token'],
      'delivery_needed' => false,
      'amount_cents' => $amountCents,
      'currency' => 'EGP',
      'items' => []
    ]);
    $key = $this->call('https://accept.paymob.com/api/acceptance/payment_keys', [
      'auth_token' => $auth['token'],
      'amount_cents' => $amountCents,
      'expiration' => 3600,
      'order_id' => $order['id'],
      'billing_data' => $billing,
      'currency' => 'EGP',
      'integration_id' => Env::paymobIntegrationId()
    ]);
    return $key['token'];
  }
  public function iframeUrl(string $paymentToken): string {
    return 'https://accept.paymob.com/api/acceptance/iframes/'.Env::paymobIframeId().'?payment_token='.$paymentToken;
  }
}
