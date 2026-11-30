<?php

namespace App\Console\Commands;

use App\Services\Payments\PayUConfiguration;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Validation\ValidationException;

class CheckDeployment extends Command
{
    protected $signature = 'deployment:check {--target=staging : staging or production} {--online-payments : Require configured online checkout}';

    protected $description = 'Read-only deployment configuration checks; no database, provider, mail or file writes';

    public function handle(): int
    {
        $target = $this->option('target');
        if (! in_array($target, ['staging', 'production'], true)) {
            $this->error('Wybierz środowisko staging albo production.');

            return self::INVALID;
        }
        $key = config('app.key');
        $key = is_string($key) && str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $url = config('app.url');
        $checks = [
            'environment' => app()->environment($target),
            'debug_disabled' => config('app.debug') === false,
            'app_key' => is_string($key) && Encrypter::supported($key, config('app.cipher')),
            'https_url' => $this->httpsUrl($url),
            'secure_session' => config('session.secure') === true && config('session.http_only') === true
                && config('session.same_site') === 'lax' && config('session.domain') === null,
            'database_mysql' => config('database.default') === 'mysql',
            'database_session' => config('session.driver') === 'database',
            'durable_cache' => in_array(config('cache.default'), ['database', 'redis', 'file', 'memcached'], true),
            'database_queue' => config('queue.default') === 'database'
                && config('queue.connections.database.after_commit') === true
                && config('queue.connections.database.retry_after') > 60,
            'smtp_configuration' => $this->smtpConfigured('smtp') && $this->smtpConfigured('membership')
                && config('mail.default') === 'smtp'
                && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false
                && ! str_ends_with((string) config('mail.from.address'), '@example.com'),
            'config_cached' => app()->configurationIsCached(),
            'assets_built' => is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot')),
            'runtime_directories' => is_writable(storage_path('framework')) && is_writable(storage_path('logs'))
                && is_writable(app()->bootstrapPath('cache')),
        ];
        foreach (['local', 'membership_documents'] as $disk) {
            $root = config("filesystems.disks.{$disk}.root");
            $resolved = is_string($root) ? realpath($root) : false;
            $public = realpath(public_path());
            $checks["private_{$disk}_storage"] = config("filesystems.disks.{$disk}.driver") === 'local'
                && $resolved !== false && $public !== false && $resolved !== $public
                && ! str_starts_with($resolved, $public.DIRECTORY_SEPARATOR) && is_writable($resolved);
        }
        $checks['private_documents'] = config('filesystems.disks.membership_documents.visibility') === 'private'
            && config('filesystems.disks.membership_documents.serve') === false;
        $payuEnabled = config('payments.payu.enabled') === true;
        $checks['payu_environment'] = config('payments.payu.environment') === ($target === 'staging' ? 'sandbox' : 'production')
            && ($target !== 'staging' || config('payments.payu.live_enabled') === false);
        $checks['payu_configuration'] = ! $payuEnabled && ! $this->option('online-payments');
        if ($payuEnabled) {
            try {
                $settings = PayUConfiguration::load();
                $settings->returnUrlFor(str_repeat('0', 26));
                $checks['payu_configuration'] = $this->sameOrigin($settings->returnUrl, $url)
                    && $this->sameOrigin($settings->notifyUrl, $url)
                    && parse_url($settings->returnUrl, PHP_URL_PATH) === '/platnosc/powrot'
                    && parse_url($settings->notifyUrl, PHP_URL_PATH) === '/payments/payu/notification';
            } catch (ValidationException) {
                $checks['payu_configuration'] = false;
            }
        }
        $checks = array_map(fn (bool $passed): string => $passed ? 'pass' : 'fail', $checks);
        $this->line(json_encode([
            'checks' => $checks,
            'online_checkout' => $payuEnabled ? 'enabled' : 'disabled',
            'not_checked' => ['database_connectivity', 'https_certificate_and_proxy', 'webroot_exposure', 'smtp_delivery',
                'payu_connectivity_and_callback', 'worker_and_scheduler', 'ssr_process', 'backup_restore', 'release_approval'],
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        return in_array('fail', $checks, true) ? self::FAILURE : self::SUCCESS;
    }

    private function smtpConfigured(string $mailer): bool
    {
        $host = config("mail.mailers.{$mailer}.host");

        return config("mail.mailers.{$mailer}.transport") === 'smtp' && is_string($host) && trim($host) !== ''
            && ! in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)
            && filter_var(config("mail.mailers.{$mailer}.port"), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false;
    }

    private function httpsUrl(mixed $url): bool
    {
        return is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PASS) === null
            && parse_url($url, PHP_URL_QUERY) === null && parse_url($url, PHP_URL_FRAGMENT) === null;
    }

    private function sameOrigin(string $url, mixed $base): bool
    {
        return is_string($base) && parse_url($url, PHP_URL_HOST) === parse_url($base, PHP_URL_HOST)
            && (parse_url($url, PHP_URL_PORT) ?? 443) === (parse_url($base, PHP_URL_PORT) ?? 443);
    }
}
