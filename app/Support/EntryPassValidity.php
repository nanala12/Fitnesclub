<?php

namespace App\Support;

final class EntryPassValidity
{
    public static function months(?int $entries): ?int
    {
        return match ($entries) {
            4 => 1,
            8 => 2,
            default => null,
        };
    }
}
