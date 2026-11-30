<?php

namespace App\Services\Payments;

use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class PayUConfiguration
{
    private function __construct(
        public string $environment, public string $posId, public string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        #[SensitiveParameter] private string $secondKey,
        public string $returnUrl, public string $notifyUrl,
    ) {}

    public static function load(): self
    {
        $data = config('payments.payu');
        $environment = $data['environment'] ?? null;
        if (($data['enabled'] ?? false) !== true || ! in_array($environment, ['sandbox', 'production'], true)
            || ($environment === 'production' && (! app()->isProduction() || ($data['live_enabled'] ?? false) !== true))
            || ($environment === 'sandbox' && ($data['live_enabled'] ?? false) !== false)
            || ! preg_match('/^[0-9]{1,32}$/D', (string) ($data['pos_id'] ?? ''))
            || ! is_string($data['client_id'] ?? null) || trim($data['client_id']) === ''
            || ! is_string($data['client_secret'] ?? null) || trim($data['client_secret']) === ''
            || ! is_string($data['second_key'] ?? null) || trim($data['second_key']) === ''
            || ! self::validUrl($data['return_url'] ?? null) || ! self::validUrl($data['notify_url'] ?? null)) {
            throw ValidationException::withMessages(['payment' => 'Płatności online nie są jeszcze dostępne. Skontaktuj się z klubem.']);
        }

        return new self($environment, (string) $data['pos_id'], $data['client_id'], $data['client_secret'], $data['second_key'], $data['return_url'], $data['notify_url']);
    }

    public function baseUrl(): string
    {
        return $this->environment === 'sandbox' ? 'https://secure.snd.payu.com' : 'https://secure.payu.com';
    }

    public function returnUrlFor(string $reference): string
    {
        [$base, $query] = array_pad(explode('?', $this->returnUrl, 2), 2, '');
        parse_str($query, $parameters);

        return $base.'?'.http_build_query([...$parameters, 'zamowienie' => $reference], '', '&', PHP_QUERY_RFC3986);
    }

    public function clientSecret(): string
    {
        return $this->clientSecret;
    }

    public function secondKey(): string
    {
        return $this->secondKey;
    }

    public function validRedirect(mixed $url): bool
    {
        if (! self::validUrl($url) || (parse_url($url, PHP_URL_PORT) ?? 443) !== 443) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $sandbox = str_ends_with($host, '.snd.payu.com');

        return $this->environment === 'sandbox' ? $sandbox : str_ends_with($host, '.payu.com') && ! $sandbox;
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['environment' => $this->environment, 'posId' => $this->posId];
    }

    private static function validUrl(mixed $url): bool
    {
        return is_string($url) && strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_USER) === null
            && parse_url($url, PHP_URL_PASS) === null && parse_url($url, PHP_URL_FRAGMENT) === null;
    }
}
