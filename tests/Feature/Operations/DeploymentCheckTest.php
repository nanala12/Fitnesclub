<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();
    $this->originalPaths = [public_path(), storage_path(), app()->bootstrapPath()];
    $this->deploymentRoot = sys_get_temp_dir().'/activefit-deployment-'.Str::uuid();
    foreach (['public/build', 'storage/framework', 'storage/logs', 'storage/app/private', 'storage/app/membership-documents', 'bootstrap/cache'] as $directory) {
        File::ensureDirectoryExists($this->deploymentRoot.'/'.$directory);
    }
    File::put($this->deploymentRoot.'/public/build/manifest.json', '{}');
    File::put($this->deploymentRoot.'/bootstrap/cache/config.php', '<?php return [];');
    app()->usePublicPath($this->deploymentRoot.'/public')->useStoragePath($this->deploymentRoot.'/storage')->useBootstrapPath($this->deploymentRoot.'/bootstrap');
    app()->forgetInstance('config_loaded_from_cache');
    app()->instance('env', 'staging');
    config(['app.debug' => false, 'app.url' => 'https://staging.example.test', 'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
        'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax', 'session.domain' => null, 'session.driver' => 'database',
        'database.default' => 'mysql', 'cache.default' => 'database', 'queue.default' => 'database',
        'queue.connections.database.after_commit' => true, 'queue.connections.database.retry_after' => 90,
        'mail.default' => 'smtp', 'mail.from.address' => 'club@example.test',
        'filesystems.disks.local.root' => storage_path('app/private'),
        'filesystems.disks.membership_documents.root' => storage_path('app/membership-documents'),
        'payments.payu.enabled' => false, 'payments.payu.environment' => 'sandbox', 'payments.payu.live_enabled' => false]);
    foreach (['smtp', 'membership'] as $mailer) {
        config(["mail.mailers.{$mailer}.transport" => 'smtp', "mail.mailers.{$mailer}.host" => 'smtp.example.test', "mail.mailers.{$mailer}.port" => 587]);
    }
});

afterEach(function () {
    app()->instance('env', 'testing');
    app()->usePublicPath($this->originalPaths[0])->useStoragePath($this->originalPaths[1])->useBootstrapPath($this->originalPaths[2]);
    File::deleteDirectory($this->deploymentRoot);
});

test('deployment check is read only and explicitly distinguishes configuration from external acceptance', function () {
    // No database connection may be opened, including on a valid MySQL configuration.
    DB::shouldReceive('connection')->never();
    expect(Artisan::call('deployment:check'))->toBe(0);
    $output = Artisan::output();
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect(array_unique(array_values($report['checks'])))->toBe(['pass'])
        ->and($report['online_checkout'])->toBe('disabled')
        ->and($report['not_checked'])->toContain('backup_restore', 'worker_and_scheduler', 'release_approval')
        ->and($output)->not->toContain($this->deploymentRoot, config('app.key'), 'smtp.example.test');
    Http::assertNothingSent();
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

test('unsafe deployment configuration returns failure without printing raw values', function (string $key, mixed $value, string $check) {
    config([$key => $value]);
    expect(Artisan::call('deployment:check'))->toBe(1);
    $output = Artisan::output();
    expect(json_decode($output, true)['checks'][$check])->toBe('fail')
        ->and($output)->not->toContain('private-secret', $this->deploymentRoot);
})->with([
    ['app.debug', true, 'debug_disabled'], ['app.url', 'http://localhost', 'https_url'],
    ['app.key', 'private-secret', 'app_key'], ['session.secure', false, 'secure_session'],
    ['session.domain', '.example.test', 'secure_session'], ['session.http_only', false, 'secure_session'],
    ['queue.connections.database.retry_after', 60, 'database_queue'], ['queue.connections.database.after_commit', false, 'database_queue'],
    ['mail.default', 'log', 'smtp_configuration'], ['mail.mailers.membership.host', '127.0.0.1', 'smtp_configuration'],
    ['payments.payu.environment', 'production', 'payu_environment'], ['payments.payu.live_enabled', true, 'payu_environment'],
    ['filesystems.disks.membership_documents.serve', true, 'private_documents'],
]);

test('private documents must not resolve under the webroot including symlinks', function () {
    symlink(public_path(), $this->deploymentRoot.'/exposed-documents');
    config(['filesystems.disks.membership_documents.root' => $this->deploymentRoot.'/exposed-documents']);
    expect(Artisan::call('deployment:check'))->toBe(1);
    expect(json_decode(Artisan::output(), true)['checks']['private_membership_documents_storage'])->toBe('fail');
});

test('deployment requires cached configuration built assets and no Vite hot file', function (string $scenario, string $check) {
    match ($scenario) {
        'config' => unlink(app()->getCachedConfigPath()),
        'assets' => unlink(public_path('build/manifest.json')),
        'hot' => File::put(public_path('hot'), 'http://localhost:5173'),
    };
    expect(Artisan::call('deployment:check'))->toBe(1);
    expect(json_decode(Artisan::output(), true)['checks'][$check])->toBe('fail');
})->with([['config', 'config_cached'], ['assets', 'assets_built'], ['hot', 'assets_built']]);

test('online checkout must be explicitly configured with this environment and merchant origin', function () {
    expect(Artisan::call('deployment:check', ['--online-payments' => true]))->toBe(1);
    config(['payments.payu' => ['enabled' => true, 'environment' => 'sandbox', 'live_enabled' => false,
        'pos_id' => '456', 'client_id' => '456', 'client_secret' => 'private-secret', 'second_key' => 'private-secret',
        'return_url' => 'https://staging.example.test/platnosc/powrot', 'notify_url' => 'https://staging.example.test/payments/payu/notification']]);
    expect(Artisan::call('deployment:check', ['--online-payments' => true]))->toBe(0);
    expect(Artisan::output())->not->toContain('private-secret');
    config(['payments.payu.notify_url' => 'https://other.example.test/payments/payu/notification']);
    expect(Artisan::call('deployment:check', ['--online-payments' => true]))->toBe(1);
    Http::assertNothingSent();
});

test('production profile rejects sandbox and staging never permits production payments', function () {
    app()->instance('env', 'production');
    expect(Artisan::call('deployment:check', ['--target' => 'production']))->toBe(1);
    config(['payments.payu.environment' => 'production']);
    expect(Artisan::call('deployment:check', ['--target' => 'production']))->toBe(0);
    expect(Artisan::call('deployment:check'))->toBe(1);
});

test('unsupported target returns invalid usage', function () {
    expect(Artisan::call('deployment:check', ['--target' => 'local']))->toBe(2);
});
