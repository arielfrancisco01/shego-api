<?php

declare(strict_types=1);

namespace App\Shared\Money;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Valor monetário imutável em unidades menores (ex.: cêntimos de AOA).
 * Nunca usar float para dinheiro.
 */
final class Money implements JsonSerializable
{
    private function __construct(
        public readonly int $amount,
        public readonly string $currency,
    ) {
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException("Moeda inválida: {$currency}");
        }
    }

    public static function of(int $amount, string $currency): self
    {
        return new self($amount, strtoupper($currency));
    }

    public static function zero(string $currency): self
    {
        return new self(0, strtoupper($currency));
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    public function times(int $factor): self
    {
        return new self($this->amount * $factor, $this->currency);
    }

    /** Percentagem em basis points (100 bps = 1%), arredondada ao mais próximo. */
    public function percentage(int $basisPoints): self
    {
        return new self((int) round($this->amount * $basisPoints / 10_000), $this->currency);
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount && $this->currency === $other->currency;
    }

    /** @return array{amount:int,currency:string} */
    public function toArray(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency];
    }

    /** @return array{amount:int,currency:string} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Moedas diferentes: {$this->currency} e {$other->currency}"
            );
        }
    }
}
