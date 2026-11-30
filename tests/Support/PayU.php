<?php

namespace Tests\Support;

use App\Models\Payment;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class PayU
{
    public static function configure(): void
    {
        config(['payments.payu' => ['enabled' => true, 'environment' => 'sandbox', 'live_enabled' => false,
            'pos_id' => '456', 'client_id' => '456', 'client_secret' => 'fake-payu-secret', 'second_key' => 'fake-payu-second-key',
            'return_url' => 'https://merchant.example.test/platnosc/powrot', 'notify_url' => 'https://merchant.example.test/payments/payu/notification']]);
    }

    /** @return array<string, string> */
    public static function order(Payment $payment, string $status = 'COMPLETED'): array
    {
        return ['orderId' => $payment->provider_transaction_id ?? 'PAYU-'.$payment->id,
            'extOrderId' => $payment->provider_session_id, 'merchantPosId' => '456',
            'totalAmount' => (string) $payment->amount_grosz, 'currencyCode' => 'PLN', 'status' => $status];
    }

    public static function fake(?callable $registration = null, string $status = 'COMPLETED'): void
    {
        Http::fake(function (Request $request) use ($registration, $status) {
            if (str_ends_with($request->url(), '/oauth/authorize')) {
                return Http::response(['access_token' => 'fake-oauth-token', 'token_type' => 'bearer', 'expires_in' => 3600]);
            }
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/api/v2_1/orders')) {
                if ($registration !== null) {
                    return $registration($request);
                }

                return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orderId' => 'PAYU-'.Payment::latest('id')->value('id'),
                    'extOrderId' => $request['extOrderId'], 'redirectUri' => 'https://secure.snd.payu.com/pay/token'], 302);
            }
            if ($request->method() === 'GET') {
                $id = basename(parse_url($request->url(), PHP_URL_PATH));
                $payment = Payment::where('provider_transaction_id', $id)->firstOrFail();

                return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orders' => [self::order($payment, $status)]]);
            }
            throw new \RuntimeException('Unexpected synthetic gateway request');
        });
    }

    /** @return array{string, string} */
    public static function notification(Payment $payment, string $status = 'COMPLETED', array $overrides = []): array
    {
        $body = json_encode(['order' => [...self::order($payment, $status), ...$overrides]], JSON_THROW_ON_ERROR);

        return [$body, 'sender=checkout;signature='.md5($body.'fake-payu-second-key').';algorithm=MD5;content=DOCUMENT'];
    }
}
