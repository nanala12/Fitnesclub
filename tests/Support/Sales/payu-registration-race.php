<?php

use App\Actions\Payments\InitiatePayUPayment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\PayU;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'activefit_testing') {
    throw new RuntimeException('An isolated MySQL testing database is required.');
}
[$script, $orderId, $barrier, $worker] = $argv;
PayU::configure();
Http::preventStrayRequests();
Http::fake(function ($request) use ($barrier, $worker) {
    if (DB::transactionLevel() !== 0) {
        throw new RuntimeException('Registration cannot hold a database transaction.');
    }
    if (str_ends_with($request->url(), '/oauth/authorize')) {
        return Http::response(['access_token' => 'token']);
    }
    touch($barrier.'.sent.'.$worker);
    $deadline = microtime(true) + 10;
    while (! file_exists($barrier.'.release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Test HTTP release timed out.');
        }
        usleep(10000);
    }

    return Http::response(['status' => ['statusCode' => 'SUCCESS'], 'orderId' => 'PAYU-RACE', 'extOrderId' => $request['extOrderId'], 'redirectUri' => 'https://secure.snd.payu.com/pay/race-token'], 302);
});
touch($barrier.'.ready.'.$worker);
$deadline = microtime(true) + 10;
while (! file_exists($barrier)) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Test start barrier timed out.');
    }
    usleep(10000);
}
try {
    $payment = app(InitiatePayUPayment::class)->handle((int) $orderId, null);
    echo 'ready:'.$payment->id;
} catch (ValidationException) {
    echo 'blocked';
} finally {
    touch($barrier.'.done.'.$worker);
}
