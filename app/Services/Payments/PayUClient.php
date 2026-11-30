<?php

namespace App\Services\Payments;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentRegistrationException;
use App\Exceptions\PaymentVerificationException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class PayUClient
{
    /** @return array{orderId: string, redirectUri: string} */
    public function register(#[SensitiveParameter] Order $order, #[SensitiveParameter] Payment $payment, PayUConfiguration $settings, string $customerIp): array
    {
        try {
            $token = $this->token($settings);
        } catch (PaymentVerificationException) {
            // No order POST has been sent yet, so this failure is safe to retry.
            throw new PaymentRegistrationException('authorization_unavailable', false);
        }
        try {
            $response = Http::withToken($token)->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->post($settings->baseUrl().'/api/v2_1/orders', [
                    'notifyUrl' => $settings->notifyUrl, 'continueUrl' => $settings->returnUrlFor($order->public_reference),
                    'customerIp' => $customerIp, 'merchantPosId' => $settings->posId, 'description' => 'Karnet ActiveFit',
                    'currencyCode' => $payment->currency, 'totalAmount' => (string) $payment->amount_grosz,
                    'extOrderId' => $payment->provider_session_id,
                    'buyer' => ['email' => $order->purchaser_email, 'firstName' => $order->purchaser_first_name, 'lastName' => $order->purchaser_last_name, 'language' => 'pl'],
                    'products' => [['name' => $order->plan_snapshot['name'], 'unitPrice' => (string) $payment->amount_grosz, 'quantity' => '1']],
                ]);
        } catch (ConnectionException) {
            throw new PaymentRegistrationException('registration_connection_error', true);
        }
        // Only explicit validation/auth rejection proves no remote order was accepted.
        if (in_array($response->status(), [400, 401, 403], true) && $response->json('status.statusCode') !== 'ERROR_ORDER_NOT_UNIQUE') {
            throw new PaymentRegistrationException('registration_rejected', false);
        }
        $id = $response->json('orderId');
        $redirect = $response->json('redirectUri');
        if (! in_array($response->status(), [200, 201, 302], true) || $response->json('status.statusCode') !== 'SUCCESS'
            || $response->json('extOrderId') !== $payment->provider_session_id || ! is_string($id) || ! preg_match('/^[a-zA-Z0-9_-]{1,190}$/D', $id)
            || ! $settings->validRedirect($redirect)) {
            throw new PaymentRegistrationException('registration_uncertain_response', true);
        }

        return ['orderId' => $id, 'redirectUri' => $redirect];
    }

    public function retrieve(string $id, PayUConfiguration $settings): PayUOrder
    {
        if (! preg_match('/^[a-zA-Z0-9_-]{1,190}$/D', $id)) {
            throw new PaymentVerificationException('invalid_provider_order');
        }
        try {
            $response = Http::withToken($this->token($settings))->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->get($settings->baseUrl().'/api/v2_1/orders/'.rawurlencode($id));
        } catch (ConnectionException) {
            throw new PaymentVerificationException('lookup_unavailable', true);
        }
        $orders = $response->json('orders');
        if ($response->status() !== 200 || $response->json('status.statusCode') !== 'SUCCESS' || ! is_array($orders) || count($orders) !== 1) {
            throw new PaymentVerificationException('lookup_unavailable', true);
        }

        return PayUOrder::fromData($orders[0]);
    }

    public function redirectUrl(#[SensitiveParameter] Payment $payment): string
    {
        $settings = PayUConfiguration::load();
        $payment = $payment->exists ? $payment->fresh() : null;
        if ($payment === null || $payment->provider !== PaymentProvider::PayU || $payment->status !== PaymentStatus::Pending
            || $payment->payu_environment !== $settings->environment || $payment->payu_pos_id !== $settings->posId
            || $payment->provider_transaction_id === null || ! $settings->validRedirect($payment->provider_token)) {
            throw ValidationException::withMessages(['payment' => 'Ta płatność nie jest gotowa do przekierowania. Wczytaj aktualny stan zamówienia.']);
        }

        return $payment->provider_token;
    }

    private function token(PayUConfiguration $settings): string
    {
        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->post($settings->baseUrl().'/pl/standard/user/oauth/authorize', [
                    'grant_type' => 'client_credentials', 'client_id' => $settings->clientId, 'client_secret' => $settings->clientSecret(),
                ]);
        } catch (ConnectionException) {
            throw new PaymentVerificationException('authorization_unavailable', true);
        }
        $token = $response->json('access_token');
        if ($response->status() !== 200 || ! is_string($token) || $token === '' || strlen($token) > 4096 || preg_match('/[\x00-\x20\x7F]/', $token)) {
            throw new PaymentVerificationException('authorization_unavailable', true);
        }

        return $token;
    }
}
