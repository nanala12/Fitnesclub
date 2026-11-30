<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentVerificationException;
use App\Models\Payment;
use SensitiveParameter;

final readonly class PayUOrder
{
    private function __construct(public string $id, public string $externalId, public string $posId, public int $amount, public string $currency, public string $status) {}

    public static function fromData(mixed $data): self
    {
        if (! is_array($data) || ! is_string($data['orderId'] ?? null) || ! preg_match('/^[a-zA-Z0-9_-]{1,190}$/D', $data['orderId'])
            || ! is_string($data['extOrderId'] ?? null) || ! is_string($data['merchantPosId'] ?? null)
            || ! is_string($data['totalAmount'] ?? null) || ! preg_match('/^[1-9][0-9]*$/D', $data['totalAmount'])
            || ($amount = filter_var($data['totalAmount'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false
            || ($data['currencyCode'] ?? null) !== 'PLN' || ! in_array($data['status'] ?? null, ['PENDING', 'WAITING_FOR_CONFIRMATION', 'COMPLETED', 'CANCELED'], true)) {
            throw new PaymentVerificationException('invalid_provider_order');
        }

        return new self($data['orderId'], $data['extOrderId'], $data['merchantPosId'], $amount, $data['currencyCode'], $data['status']);
    }

    public function matches(#[SensitiveParameter] Payment $payment, PayUConfiguration $settings): void
    {
        if ($this->externalId !== $payment->provider_session_id || $this->posId !== $settings->posId
            || $this->amount !== $payment->amount_grosz || $this->currency !== $payment->currency
            || ($payment->provider_transaction_id !== null && $this->id !== $payment->provider_transaction_id)) {
            throw new PaymentVerificationException('provider_state_mismatch');
        }
    }
}
