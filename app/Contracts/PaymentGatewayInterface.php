<?php
namespace App\Contracts;

/**
 * NexHire - Payment Gateway Contract
 * Abstract payment gateway contract implemented by Razorpay and test mock adapters.
 */
interface PaymentGatewayInterface {

    /**
     * Create an order on the payment gateway
     * @return array{id: string, amount: int|float, currency: string, status: string, redirect_url?: string, raw?: array}
     */
    public function createOrder(float $amount, string $currency = 'INR', string $receipt = '', array $notes = []): array;

    /**
     * Verify payment checkout signature
     */
    public function verifySignature(string $orderId, string $paymentId, string $signature, ?string $secret = null): bool;

    /**
     * Verify webhook signature
     */
    public function verifyWebhookSignature(string $payload, string $signatureHeader, ?string $webhookSecret = null): bool;

    /**
     * Fetch payment details from gateway
     */
    public function fetchPayment(string $paymentId): ?array;

    /**
     * Process refund on gateway
     */
    public function refund(string $paymentId, float $amount, ?string $reason = null): array;
}
