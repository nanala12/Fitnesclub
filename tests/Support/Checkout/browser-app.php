<?php

use App\Models\Payment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Vite;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\PayU;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== '/tmp/activefit-checkout-browser.sqlite') {
    throw new RuntimeException('Dedicated disposable checkout browser database required.');
}
config(['inertia.ssr.enabled' => false, 'session.files' => '/tmp/activefit-checkout-browser-sessions',
    'filesystems.disks.local.root' => '/tmp/activefit-checkout-browser-media',
    'filesystems.disks.membership_documents.root' => '/tmp/activefit-checkout-browser-documents',
    'mail.mailers.membership.transport' => 'array',
    'payments.payu' => ['enabled' => true, 'environment' => 'sandbox', 'live_enabled' => false,
        'pos_id' => '456', 'client_id' => '456', 'client_secret' => 'fake-payu-secret', 'second_key' => 'fake-payu-second-key',
        'return_url' => 'https://merchant.example.test/platnosc/powrot', 'notify_url' => 'https://merchant.example.test/payments/payu/notification']]);
app(Vite::class)->useHotFile('/tmp/activefit-checkout-unused-hot-file');
if (($_COOKIE['checkout_test_mail'] ?? '') === 'fail') {
    Event::listen(MessageSending::class, fn () => throw new RuntimeException('Synthetic mail transport failure.'));
}
Http::preventStrayRequests();
Http::fake(function ($request) {
    if (! str_starts_with($request->url(), 'https://secure.snd.payu.com/')) {
        throw new RuntimeException('Unexpected test transport.');
    }
    if (str_ends_with($request->url(), '/oauth/authorize')) {
        return Http::response(['access_token' => 'fake-token']);
    }
    if ($request->method() === 'POST') {
        if (($_COOKIE['checkout_test_gateway'] ?? '') === 'reject') {
            return Http::response(['status' => ['statusCode' => 'ERROR_VALUE_INVALID']], 400);
        }
        if (($_COOKIE['checkout_test_gateway'] ?? '') === 'timeout') {
            return Http::failedConnection();
        }

        return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orderId' => 'PAYU-'.Payment::latest('id')->value('id'),
            'extOrderId' => $request['extOrderId'], 'redirectUri' => 'https://secure.snd.payu.com/pay/browser-test-token'], 302);
    }
    $id = basename(parse_url($request->url(), PHP_URL_PATH));
    $payment = Payment::where('provider_transaction_id', $id)->firstOrFail();

    return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orders' => [PayU::order($payment)]]);
});

return $app;
