<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Shipping;

/**
 * The Chronopost rates of a shipping method in one channel, as a contract prices them: a price per parcel by weight
 * bracket, the weight of the packaging (the isothermal box of Chronofresh) and the surcharges of the contract.
 *
 * A shipment heavier than the heaviest bracket is split into several parcels, each with its own packaging: Chronopost
 * carries one parcel per label, up to a weight limit. The weights are counted in grams, to avoid rounding errors.
 */
final readonly class WeightBracketRates
{
    public const KILOGRAMS = 'kg';

    public const GRAMS = 'g';

    /** @var non-empty-list<array{int, int}> the upper bound of each bracket in grams and its price, lightest first */
    private array $brackets;

    private int $packagingGrams;

    private int $defaultItemGrams;

    /**
     * @param list<array{max_weight: float, amount: int}> $brackets      the upper bound of each bracket in kg and its price in cents
     * @param float                                       $fuelSurcharge the fuel surcharge of the contract, in percent of the bracket prices
     * @param int                                         $parcelFee     a fee per parcel in cents (security fee, handling…), added after the fuel surcharge
     * @param string                                      $weightUnit    the unit of the weights set on the product variants, KILOGRAMS or GRAMS
     */
    public function __construct(
        array $brackets,
        float $packagingWeight = 0.0,
        float $defaultItemWeight = 0.0,
        public float $fuelSurcharge = 0.0,
        public int $parcelFee = 0,
        public string $weightUnit = self::KILOGRAMS,
    ) {
        $grams = [];
        foreach ($brackets as $bracket) {
            $upTo = self::grams($bracket['max_weight']);
            if ($upTo <= 0 || $bracket['amount'] < 0) {
                throw new \InvalidArgumentException('A weight bracket needs a weight above 0 and a price of 0 or more.');
            }

            if (isset($grams[$upTo])) {
                throw new \InvalidArgumentException(\sprintf('Two weight brackets go up to %s kg.', $bracket['max_weight']));
            }

            $grams[$upTo] = $bracket['amount'];
        }

        if ([] === $grams) {
            throw new \InvalidArgumentException('Weight bracket rates need the price of one weight bracket at least.');
        }

        ksort($grams);
        $sorted = [];
        foreach ($grams as $upTo => $amount) {
            $sorted[] = [$upTo, $amount];
        }
        $this->brackets = $sorted;

        if ($packagingWeight < 0 || $defaultItemWeight < 0 || $fuelSurcharge < 0 || $parcelFee < 0) {
            throw new \InvalidArgumentException('The weights, the fuel surcharge and the parcel fee cannot be negative.');
        }

        if (!\in_array($weightUnit, [self::KILOGRAMS, self::GRAMS], true)) {
            throw new \InvalidArgumentException(\sprintf('The weight unit "%s" is not "kg" or "g".', $weightUnit));
        }

        $this->packagingGrams = self::grams($packagingWeight);
        $this->defaultItemGrams = self::grams($defaultItemWeight);

        if ($this->packagingGrams >= $this->maxParcelGrams()) {
            throw new \InvalidArgumentException(\sprintf('The packaging (%s kg) must weigh less than the heaviest bracket (%s kg).', $packagingWeight, $this->maxParcelWeight()));
        }
    }

    /**
     * @param array<array-key, mixed> $configuration the configuration of a shipping method for one channel
     *
     * @throws \InvalidArgumentException when the configuration holds no valid rates
     */
    public static function fromConfiguration(array $configuration): self
    {
        $brackets = [];
        foreach (\is_array($configuration['brackets'] ?? null) ? $configuration['brackets'] : [] as $bracket) {
            if (\is_array($bracket) && is_numeric($bracket['max_weight'] ?? null) && is_numeric($bracket['amount'] ?? null)) {
                $brackets[] = ['max_weight' => (float) $bracket['max_weight'], 'amount' => (int) $bracket['amount']];
            }
        }

        $number = static fn (string $key, float $default): float => is_numeric($configuration[$key] ?? null) ? (float) $configuration[$key] : $default;

        return new self(
            $brackets,
            $number('packaging_weight', 0.0),
            $number('default_item_weight', 0.0),
            $number('fuel_surcharge', 0.0),
            (int) $number('parcel_fee', 0.0),
            self::GRAMS === ($configuration['weight_unit'] ?? null) ? self::GRAMS : self::KILOGRAMS,
        );
    }

    /**
     * The configuration of a new shipping method in one channel: one bracket to fill in, no packaging, no surcharge.
     *
     * @return array{brackets: list<array{max_weight: float|null, amount: int|null}>, packaging_weight: float, default_item_weight: float, weight_unit: string, fuel_surcharge: float, parcel_fee: int}
     */
    public static function defaultConfiguration(): array
    {
        return [
            'brackets' => [['max_weight' => null, 'amount' => null]],
            'packaging_weight' => 0.0,
            'default_item_weight' => 0.0,
            'weight_unit' => self::KILOGRAMS,
            'fuel_surcharge' => 0.0,
            'parcel_fee' => 0,
        ];
    }

    /**
     * The weight of the products, in kg, from the weights set on their variants (in the unit of the rates): a
     * variant without a weight counts for the default item weight.
     *
     * @param iterable<float|int|null> $unitWeights the weight of each unit of the shipment
     */
    public function productsWeight(iterable $unitWeights): float
    {
        $grams = 0;
        foreach ($unitWeights as $weight) {
            $weight = (float) $weight;
            $grams += $weight > 0
                ? self::grams(self::GRAMS === $this->weightUnit ? $weight / 1000 : $weight)
                : $this->defaultItemGrams;
        }

        return $grams / 1000.0;
    }

    /**
     * The parcels a shipment of this weight goes in, packaging included, in kg: as many full parcels of the heaviest
     * bracket as needed, then one with the rest.
     *
     * @param float $productsWeight the weight of the products, packaging excluded, in kg
     *
     * @return non-empty-list<float>
     */
    public function parcels(float $productsWeight): array
    {
        $remaining = max(0, self::grams($productsWeight));
        $capacity = $this->maxParcelGrams() - $this->packagingGrams;
        $parcels = [];

        while ($remaining > $capacity) {
            $parcels[] = $this->maxParcelGrams() / 1000.0;
            $remaining -= $capacity;
        }

        $parcels[] = ($remaining + $this->packagingGrams) / 1000.0;

        return $parcels;
    }

    /**
     * The shipping cost of the products, in cents: the bracket price of each parcel, plus the fuel surcharge, plus
     * the fee of each parcel.
     *
     * @param float $productsWeight the weight of the products, packaging excluded, in kg
     */
    public function price(float $productsWeight): int
    {
        $parcels = $this->parcels($productsWeight);
        $transport = array_sum(array_map($this->bracketPrice(...), $parcels));

        return (int) round($transport * (1 + $this->fuelSurcharge / 100)) + \count($parcels) * $this->parcelFee;
    }

    /**
     * The price of the bracket a parcel of this weight (packaging included, in kg) falls in.
     */
    public function bracketPrice(float $parcelWeight): int
    {
        $grams = self::grams($parcelWeight);
        foreach ($this->brackets as [$upTo, $amount]) {
            if ($grams <= $upTo) {
                return $amount;
            }
        }

        throw new \InvalidArgumentException(\sprintf('A parcel of %s kg is above the heaviest bracket (%s kg).', $parcelWeight, $this->maxParcelWeight()));
    }

    /**
     * The weight limit of a parcel, packaging included, in kg: the upper bound of the heaviest bracket.
     */
    public function maxParcelWeight(): float
    {
        return $this->maxParcelGrams() / 1000.0;
    }

    public function packagingWeight(): float
    {
        return $this->packagingGrams / 1000.0;
    }

    public function defaultItemWeight(): float
    {
        return $this->defaultItemGrams / 1000.0;
    }

    private function maxParcelGrams(): int
    {
        return $this->brackets[\count($this->brackets) - 1][0];
    }

    private static function grams(float $kilograms): int
    {
        return (int) round($kilograms * 1000);
    }
}
