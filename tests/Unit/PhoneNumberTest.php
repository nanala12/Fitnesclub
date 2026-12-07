<?php

use App\Support\PhoneNumber;

test('national and existing international phone inputs normalize consistently and idempotently', function (string $input, string $expected) {
    expect(PhoneNumber::normalize($input))->toBe($expected)
        ->and(PhoneNumber::normalize(PhoneNumber::normalize($input)))->toBe($expected);
})->with([
    ['555334333', '+48555334333'], ['555 334 333', '+48555334333'], ['555-334-333', '+48555334333'],
    ['(555) 334.333', '+48555334333'], ['+48 555 334 333', '+48555334333'], ['0048 555 334 333', '+48555334333'],
    ['+44 7700 900123', '+447700900123'], ['', ''], ['55533433', '55533433'], ['5553343333', '5553343333'],
    ['555abc333', '555abc333'], ['055334333', '055334333'],
]);
