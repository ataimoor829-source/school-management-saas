<?php

namespace Database\Seeders\Demo;

use Random\Engine\Mt19937;
use Random\Randomizer;

/** Seeded randomness so the demo data is identical on every run. */
final class DemoRandom
{
    private Randomizer $rng;

    public function __construct(int $seed = 2026)
    {
        $this->rng = new Randomizer(new Mt19937($seed));
    }

    public function int(int $min, int $max): int
    {
        return $this->rng->getInt($min, $max);
    }

    public function chance(float $probability): bool
    {
        return $this->rng->getInt(1, 10_000) <= (int) round($probability * 10_000);
    }

    /**
     * @template T
     *
     * @param  array<T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        $items = array_values($items);

        return $items[$this->rng->getInt(0, count($items) - 1)];
    }

    /** @param array<int|string, int> $weights value => weight */
    public function weighted(array $weights): int|string
    {
        $roll = $this->rng->getInt(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return $value;
            }
        }

        return array_key_last($weights);
    }

    public function digits(int $length): string
    {
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= $this->rng->getInt(0, 9);
        }

        return $out;
    }

    /** Pakistani mobile in wa.me format: 92 3xx xxxxxxx */
    public function mobile(): string
    {
        return '923'.$this->pick(['00', '01', '02', '03', '04', '05', '06', '08', '09', '11', '13', '21', '22', '23', '31', '33', '34', '36', '45', '47']).$this->digits(7);
    }

    /** Lahore-district CNIC (35202 prefix), 13 digits. */
    public function cnic(bool $male = true): string
    {
        $last = $this->int(0, 4) * 2 + ($male ? 1 : 0);   // odd = male, even = female

        return '35202'.$this->digits(7).$last;
    }
}
