<?php

namespace App\Support;

class PhoneNumber
{
    public static function normalize(string $value): string
    {
        $value = preg_replace('/[\s().-]+/u', '', trim($value)) ?? $value;

        $value = str_starts_with($value, '00') ? '+'.substr($value, 2) : $value;

        return preg_match('/^[1-9][0-9]{8}$/D', $value) === 1 ? '+48'.$value : $value;
    }
}
