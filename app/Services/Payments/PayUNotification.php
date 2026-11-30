<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentVerificationException;
use JsonException;
use SensitiveParameter;

final class PayUNotification
{
    public static function authenticate(#[SensitiveParameter] string $body, #[SensitiveParameter] ?string $header, PayUConfiguration $settings): PayUOrder
    {
        if ($header === null || strlen($header) > 1024) {
            throw new PaymentVerificationException('invalid_signature');
        }
        $fields = [];
        foreach (explode(';', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2 || isset($fields[$pair[0]])) {
                throw new PaymentVerificationException('invalid_signature');
            }
            $fields[$pair[0]] = $pair[1];
        }
        if (($fields['algorithm'] ?? null) !== 'MD5' || ($fields['sender'] ?? null) !== 'checkout'
            || ($fields['content'] ?? null) !== 'DOCUMENT' || ! preg_match('/^[a-fA-F0-9]{32}$/D', $fields['signature'] ?? '')
            || ! hash_equals(md5($body.$settings->secondKey()), strtolower($fields['signature']))) {
            throw new PaymentVerificationException('invalid_signature');
        }
        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new PaymentVerificationException('invalid_json');
        }

        return PayUOrder::fromData(is_array($data) ? ($data['order'] ?? null) : null);
    }
}
