<?php

use App\Actions\Payments\VerifyPayUPayment;
use App\Models\Payment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\PayU;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'activefit_testing') {
    throw new RuntimeException('An isolated MySQL testing database is required.');
}
[$script, $paymentId, $barrier, $worker, $operation] = $argv;
PayU::configure();
Http::preventStrayRequests();
Http::fake(function ($request) use ($paymentId, $barrier, $worker) {
    if (DB::transactionLevel() !== 0) {
        throw new RuntimeException('Verification must not hold a database transaction.');
    }
    if (str_ends_with($request->url(), '/oauth/authorize')) {
        return Http::response(['access_token' => 'token']);
    }
    touch($barrier.'.sent.'.$worker);
    $deadline = microtime(true) + 12;
    while (! file_exists($barrier.'.release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Test HTTP release timed out.');
        }
        usleep(10000);
    }

    return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orders' => [PayU::order(Payment::findOrFail((int) $paymentId))]]);
});
[$body, $signature] = PayU::notification(Payment::findOrFail((int) $paymentId));
touch($barrier.'.ready.'.$worker);
$deadline = microtime(true) + 12;
while (! file_exists($barrier)) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Test start barrier timed out.');
    }
    usleep(10000);
}
$action = app(VerifyPayUPayment::class);
$membership = $operation === 'reconcile' ? $action->reconcile((int) $paymentId) : $action->handle($body, $signature);
echo 'issued:'.$membership?->id;
