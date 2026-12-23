<?php
declare(strict_types=1);
/**
 * Integration seam for the payment provider selected by the store owner.
 * Never trust a browser success redirect; verify provider webhooks server-side.
 */
final class PaymentGateway {
    public function createCheckout(int $orderId, int $amountMinor, string $currency='SAR'): array {
        throw new LogicException('Payment provider is not connected yet. Configure credentials and implement the provider SDK here.');
    }
    public function verifyWebhook(string $payload, string $signature): array {
        throw new LogicException('Payment webhook verification must be implemented for the selected provider.');
    }
}
