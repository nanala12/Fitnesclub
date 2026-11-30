<?php

use App\Actions\Memberships\IssuePaidMembership;
use App\Actions\Payments\InitiatePayUPayment;
use App\Actions\Payments\VerifyPayUPayment;
use App\Enums\PaymentStatus;
use App\Models\DocumentDelivery;
use App\Models\Membership;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RegulationVersion;
use App\Models\User;
use App\Services\Payments\PayUClient;
use App\Services\Payments\PayUConfiguration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Support\PayU;

uses(DatabaseMigrations::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    PayU::configure();
    $regulation = new RegulationVersion;
    $regulation->forceFill(['version_number' => 1, 'body' => '<p>Regulamin</p>', 'published_at' => now(), 'created_by_user_id' => User::factory()->admin()->create()->id])->save();
    $this->payuOrder = Order::factory()->create(['payment_method' => 'payu', 'accepted_regulation_version_id' => $regulation->id, 'regulation_accepted_at' => now()]);
});

afterEach(function () {
    // Dispose synthetic attempts before guarded payment-history schema rollback.
    DB::table('payments')->delete();
});

function payuStart(): Payment
{
    return app(InitiatePayUPayment::class)->handle(test()->payuOrder->id, null, '203.0.113.10');
}

function payuNotify(Payment $payment, string $status = 'COMPLETED', array $overrides = []): TestResponse
{
    [$body, $signature] = PayU::notification($payment, $status, $overrides);

    return test()->call('POST', route('payments.payu.notification'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_OPENPAYU_SIGNATURE' => $signature], $body);
}

test('PayU uses committed immutable grosz snapshot OAuth and a single remote order with safe redirect', function () {
    PayU::fake(function (Request $request) {
        expect(DB::transactionLevel())->toBe(0)->and(Payment::count())->toBe(1)
            ->and($request['totalAmount'])->toBe((string) $this->payuOrder->amount_grosz)
            ->and($request['merchantPosId'])->toBe('456')->and($request['currencyCode'])->toBe('PLN')
            ->and($request['extOrderId'])->toBe(Payment::sole()->provider_session_id)
            ->and($request['customerIp'])->toBe('203.0.113.10')
            ->and($request['buyer']['email'])->toBe($this->payuOrder->purchaser_email)
            ->and($request['notifyUrl'])->toBe('https://merchant.example.test/payments/payu/notification')
            ->and($request->header('Authorization'))->toBe(['Bearer fake-oauth-token'])
            ->and(isset($request['buyer']['holder_email']))->toBeFalse();

        return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orderId' => 'PAYU-1', 'extOrderId' => $request['extOrderId'], 'redirectUri' => 'https://secure.snd.payu.com/pay/token'], 302);
    });
    $payment = payuStart();
    expect($payment->provider->value)->toBe('payu')->and($payment->payu_environment)->toBe('sandbox')
        ->and($payment->payu_pos_id)->toBe('456')->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->provider_transaction_id)->toBe('PAYU-1')
        ->and(app(PayUClient::class)->redirectUrl($payment))->toBe('https://secure.snd.payu.com/pay/token');
    expect(payuStart()->id)->toBe($payment->id)->and(Membership::count())->toBe(0);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/oauth/authorize') && $request['grant_type'] === 'client_credentials' && $request['client_secret'] === 'fake-payu-secret');
    expect(json_encode($payment))->not->toContain('payu_environment', 'provider_token', 'PAYU-1', 'fake-payu-secret');
});

test('valid signed completion plus authenticated API issues exactly one pending pass and delivery even on replay', function () {
    PayU::fake();
    $payment = payuStart();
    payuNotify($payment)->assertOk();
    payuNotify($payment)->assertOk();
    // Later notifications must never regress an already confirmed payment.
    payuNotify($payment, 'CANCELED')->assertOk();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Confirmed)->and($this->payuOrder->fresh()->status->value)->toBe('paid')
        ->and(Membership::count())->toBe(1)->and(DocumentDelivery::count())->toBe(1)
        ->and(Membership::sole()->starts_on)->toBeNull()->and(Membership::sole()->activated_at)->toBeNull()
        ->and(DocumentDelivery::sole()->recipient_email)->toBe($this->payuOrder->recipient_email);
    Http::assertSentCount(4); // OAuth + POST; OAuth + authoritative GET; replays make no HTTP calls.
});

test('noncompleted provider state cannot issue or activate a pass', function (string $status) {
    PayU::fake(status: $status);
    $payment = payuStart();
    payuNotify($payment, $status)->assertOk();
    expect(Membership::count())->toBe(0)->and(DocumentDelivery::count())->toBe(0)
        ->and($this->payuOrder->fresh()->paid_at)->toBeNull()
        ->and($payment->fresh()->status)->toBe($status === 'CANCELED' ? PaymentStatus::Cancelled : PaymentStatus::Pending);
})->with(['PENDING', 'WAITING_FOR_CONFIRMATION', 'CANCELED']);

test('forged altered or missing signatures never call PayU or issue a pass', function (string $variant) {
    PayU::fake();
    $payment = payuStart();
    [$body, $signature] = PayU::notification($payment);
    [$body, $signature] = match ($variant) {
        'missing' => [$body, ''], 'algorithm' => [$body, str_replace('MD5', 'SHA256', $signature)],
        'changed' => [str_replace('COMPLETED', 'CANCELED', $body), $signature],
        'duplicate' => [$body, $signature.';signature='.md5($body.'fake-payu-second-key')],
        'invalid' => [$body, str_replace('signature=', 'signature=00', $signature)],
    };
    $this->call('POST', route('payments.payu.notification'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_OPENPAYU_SIGNATURE' => $signature], $body)->assertStatus(400);
    expect(Membership::count())->toBe(0)->and($payment->fresh()->verification_attempts)->toBe(0);
    Http::assertSentCount(2);
})->with(['missing', 'algorithm', 'changed', 'duplicate', 'invalid']);

test('signed notification must match session amount currency merchant and transaction', function (array $changes) {
    PayU::fake();
    $payment = payuStart();
    payuNotify($payment, overrides: $changes)->assertStatus(400);
    expect(Membership::count())->toBe(0)->and($this->payuOrder->fresh()->paid_at)->toBeNull();
    Http::assertSentCount(2);
})->with([
    [['totalAmount' => '1']], [['totalAmount' => 16000]], [['totalAmount' => '1.00']],
    [['totalAmount' => '999999999999999999999999']], [['currencyCode' => 'EUR']],
    [['merchantPosId' => '999']], [['extOrderId' => 'other-session']], [['orderId' => 'OTHER-ORDER']],
]);

test('signed success is insufficient if API retrieval disagrees or is unavailable', function (string $variant) {
    PayU::fake();
    $payment = payuStart();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($payment, $variant) {
        if (str_ends_with($request->url(), '/oauth/authorize')) {
            return Http::response(['access_token' => 'token']);
        }
        if ($variant === 'unavailable') {
            return Http::failedConnection();
        }
        $order = PayU::order($payment);
        $order = [...$order, ...match ($variant) {
            'amount' => ['totalAmount' => '1'], 'pos' => ['merchantPosId' => '999'],
            'session' => ['extOrderId' => 'other'], 'id' => ['orderId' => 'OTHER'],
            'pending' => ['status' => 'PENDING'],
        }];

        return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orders' => [$order]]);
    });
    payuNotify($payment)->assertStatus(in_array($variant, ['unavailable', 'pending'], true) ? 503 : 400);
    expect(Membership::count())->toBe(0)->and(DocumentDelivery::count())->toBe(0)->and($payment->fresh()->status)->toBe(PaymentStatus::Unknown);
})->with(['amount', 'pos', 'session', 'id', 'pending', 'unavailable']);

test('lost order response never retries POST and a signed callback can recover its committed external ID', function () {
    PayU::fake(fn () => Http::failedConnection());
    expect(fn () => payuStart())->toThrow(ValidationException::class);
    $payment = Payment::sole();
    expect($payment->status)->toBe(PaymentStatus::Unknown)->and($payment->provider_transaction_id)->toBeNull();
    expect(fn () => payuStart())->toThrow(ValidationException::class);
    expect(app(VerifyPayUPayment::class)->reconcile($payment->id))->toBeNull();
    Http::assertSentCount(2);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($payment) {
        if (str_ends_with($request->url(), '/oauth/authorize')) {
            return Http::response(['access_token' => 'token']);
        }

        return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orders' => [PayU::order($payment)]]);
    });
    payuNotify($payment)->assertOk();
    expect(Membership::count())->toBe(1)->and(Payment::count())->toBe(1);
});

test('untrusted redirect URLs or wrong session response remain uncertain and cannot redirect a buyer', function (string $url) {
    PayU::fake(fn (Request $request) => Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orderId' => 'PAYU-1',
        'extOrderId' => $request['extOrderId'], 'redirectUri' => $url], 302));
    expect(fn () => payuStart())->toThrow(ValidationException::class);
    expect(Payment::sole()->status)->toBe(PaymentStatus::Unknown);
})->with(['https://evil.example.test/pay', 'http://secure.snd.payu.com/pay', 'https://secure.payu.com/pay', 'https://secure.snd.payu.com.evil.test/pay', 'https://user@secure.snd.payu.com/pay']);

test('merchant changes block old attempts and legacy P24 orders cannot initiate PayU', function () {
    PayU::fake();
    $payment = payuStart();
    config(['payments.payu.pos_id' => '999']);
    expect(fn () => payuStart())->toThrow(ValidationException::class);
    payuNotify($payment)->assertStatus(400);
    $legacy = Order::factory()->create();
    expect(fn () => app(InitiatePayUPayment::class)->handle($legacy->id, null))->toThrow(ValidationException::class);
    expect(Membership::count())->toBe(0);
    Http::assertSentCount(2);
});

test('payment confirmation and membership issuance roll back together if issuance fails', function () {
    PayU::fake();
    $payment = payuStart();
    $this->mock(IssuePaidMembership::class)->shouldReceive('handle')->once()->andThrow(new RuntimeException('Synthetic failure with private data'));
    payuNotify($payment)->assertStatus(503);
    expect($payment->fresh()->status)->not->toBe(PaymentStatus::Confirmed)
        ->and($this->payuOrder->fresh()->paid_at)->toBeNull()->and(DocumentDelivery::count())->toBe(0);
});

test('production configuration is unavailable outside production and requires live opt in', function () {
    config(['payments.payu.environment' => 'production', 'payments.payu.live_enabled' => true]);
    expect(fn () => PayUConfiguration::load())->toThrow(ValidationException::class);
    app()->instance('env', 'production');
    try {
        config(['payments.payu.live_enabled' => false]);
        expect(fn () => PayUConfiguration::load())->toThrow(ValidationException::class);
        config(['payments.payu.live_enabled' => true]);
        expect(PayUConfiguration::load()->baseUrl())->toBe('https://secure.payu.com');
    } finally {
        app()->instance('env', 'testing');
    }
});

test('operator reconciliation retrieves known orders without new order POST and excludes unknown registrations', function () {
    PayU::fake();
    $payment = payuStart();
    $this->artisan('payments:reconcile-payu', ['--payment' => $payment->id])->assertSuccessful();
    expect(Membership::count())->toBe(1)->and(Payment::count())->toBe(1);
    Http::assertSentCount(4);
    $unknown = Payment::factory()->create(['provider' => 'payu', 'method' => 'payu', 'status' => 'unknown', 'provider_session_id' => 'lost-registration']);
    $this->artisan('payments:reconcile-payu', ['--payment' => $unknown->id])->assertExitCode(1);
    $this->artisan('payments:reconcile-payu', ['--limit' => 0])->assertExitCode(2);
    $this->artisan('payments:reconcile-payu')->assertSuccessful();
    Http::assertSentCount(4);
});
