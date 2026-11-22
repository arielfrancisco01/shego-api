<?php

declare(strict_types=1);

use App\Shared\Support\Phone;

it('normaliza números angolanos para E.164', function (?string $input, ?string $expected) {
    expect(Phone::normalize($input))->toBe($expected);
})->with([
    'nove dígitos com espaços' => ['923 456 789', '+244923456789'],
    'com +244' => ['+244 923456789', '+244923456789'],
    'com 00244' => ['00244923456789', '+244923456789'],
    'com 244 sem +' => ['244923456789', '+244923456789'],
    'estrangeiro com +' => ['+1 202 555 0100', '+12025550100'],
    'vazio' => ['', null],
    'nulo' => [null, null],
    'lixo devolve o original (a validação rejeita)' => ['abc', 'abc'],
]);

it('valida o formato E.164', function () {
    expect(preg_match(Phone::E164_REGEX, '+244923456789'))->toBe(1)
        ->and(preg_match(Phone::E164_REGEX, '923456789'))->toBe(0)
        ->and(preg_match(Phone::E164_REGEX, 'abc'))->toBe(0);
});
