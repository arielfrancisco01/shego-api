<?php

declare(strict_types=1);

use App\Shared\Money\Money;

it('soma e subtrai na mesma moeda', function () {
    $a = Money::of(285_000, 'AOA');
    $b = Money::of(15_000, 'aoa');

    expect($a->add($b)->amount)->toBe(300_000)
        ->and($a->subtract($b)->amount)->toBe(270_000)
        ->and($a->add($b)->currency)->toBe('AOA');
});

it('recusa operações entre moedas diferentes', function () {
    Money::of(100, 'AOA')->add(Money::of(100, 'USD'));
})->throws(InvalidArgumentException::class);

it('calcula percentagens em basis points com arredondamento', function () {
    expect(Money::of(10_000, 'AOA')->percentage(1_000)->amount)->toBe(1_000)
        ->and(Money::of(999, 'AOA')->percentage(1_000)->amount)->toBe(100);
});

it('multiplica por quantidade e serializa em JSON', function () {
    $total = Money::of(28_500, 'AOA')->times(3);

    expect($total->amount)->toBe(85_500)
        ->and(json_encode($total))->toBe('{"amount":85500,"currency":"AOA"}');
});

it('rejeita código de moeda inválido', function () {
    Money::of(1, 'kz');
})->throws(InvalidArgumentException::class);
