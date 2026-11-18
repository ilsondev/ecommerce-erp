<?php

use App\Services\Gtin;

test('GTIN check digits follow the GS1 modulo ten algorithm', function (string $body, string $expected) {
    expect((new Gtin)->checkDigit($body))->toBe($expected);
})->with([
    'GTIN-8' => ['9638507', '4'],
    'GTIN-12' => ['03600029145', '2'],
    'GTIN-13' => ['400638133393', '1'],
    'GTIN-14' => ['1001234567890', '2'],
]);

test('valid GTIN structures preserve leading zeroes', function (string $value) {
    expect((new Gtin)->isValid($value))->toBeTrue();
})->with(['96385074', '036000291452', '4006381333931', '10012345678902']);

test('invalid GTIN structures are rejected', function (string $value) {
    expect((new Gtin)->isValid($value))->toBeFalse();
})->with([
    'wrong check digit' => '4006381333932',
    'nine digits' => '123456789',
    'ten digits' => '1234567890',
    'eleven digits' => '12345678901',
    'all zeroes' => '0000000000000',
    'letters' => 'ABCDEFGHIJKLM',
    'empty' => '',
    'too long' => '100123456789012',
    'embedded newline' => "400638\n1333931",
]);

test('check digit calculation rejects malformed bases', function (string $body) {
    expect(fn () => (new Gtin)->checkDigit($body))->toThrow(InvalidArgumentException::class);
})->with(['', '12345678', '1234567890', 'ABCDEFGHIJKL', "400638133393\n"]);
