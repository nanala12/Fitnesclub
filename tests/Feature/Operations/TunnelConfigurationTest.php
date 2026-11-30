<?php

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

test('HTTPS forwarding is trusted only from explicitly configured proxy addresses', function (bool $trusted) {
    config(['trustedproxy.proxies' => $trusted ? ['192.0.2.10'] : []]);
    Route::get('/__test/tunnel', fn (Request $request) => response()->json([
        'secure' => $request->isSecure(), 'host' => $request->getHost(), 'ip' => $request->ip(),
    ]));
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10', 'SERVER_PORT' => '80'])
        ->withHeaders(['Host' => 'club.example.test', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.20', 'X-Forwarded-Host' => 'evil.example.test'])
        ->get('http://club.example.test/__test/tunnel')->assertOk()->assertJson([
            'secure' => $trusted, 'host' => 'club.example.test', 'ip' => $trusted ? '203.0.113.20' : '192.0.2.10',
        ]);
})->with([true, false]);

test('built asset opt in ignores a hot server without deleting its file', function () {
    $hot = tempnam(sys_get_temp_dir(), 'activefit-hot-');
    file_put_contents($hot, 'http://localhost:5173');
    $vite = new Vite;
    $vite->useHotFile($hot);
    app()->instance(Vite::class, $vite);
    try {
        config(['app.use_built_assets' => false]);
        (new AppServiceProvider(app()))->boot();
        expect($vite->isRunningHot())->toBeTrue();
        config(['app.use_built_assets' => true]);
        (new AppServiceProvider(app()))->boot();
        expect($vite->isRunningHot())->toBeFalse()->and(file_get_contents($hot))->toBe('http://localhost:5173');
    } finally {
        unlink($hot);
    }
});
