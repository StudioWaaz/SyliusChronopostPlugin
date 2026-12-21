<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Shipping;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Waaz\SyliusChronopostPlugin\Shipping\WeightBracketRates;

final class WeightBracketRatesTest extends TestCase
{
    /** The public Chronofresh home delivery prices (December 2026), in cents. */
    private const FRESH_HOME = [
        ['max_weight' => 1.0, 'amount' => 2150],
        ['max_weight' => 3.0, 'amount' => 2350],
        ['max_weight' => 10.0, 'amount' => 2710],
        ['max_weight' => 20.0, 'amount' => 3770],
        ['max_weight' => 30.0, 'amount' => 4900],
    ];

    /** The relay offer stops at 20 kg. */
    private const FRESH_RELAY = [
        ['max_weight' => 1.0, 'amount' => 1850],
        ['max_weight' => 3.0, 'amount' => 2050],
        ['max_weight' => 10.0, 'amount' => 2410],
        ['max_weight' => 20.0, 'amount' => 3470],
    ];

    /**
     * @return iterable<string, array{array<string, mixed>, float, int}>
     */
    public static function shipments(): iterable
    {
        $home = ['brackets' => self::FRESH_HOME, 'packaging_weight' => 0.8];
        $relay = ['brackets' => self::FRESH_RELAY, 'packaging_weight' => 0.8];

        yield 'a slice of salmon, 1 kg with its box' => [$home, 0.2, 2150];
        yield 'just over 1 kg with its box' => [$home, 0.25, 2350];
        yield 'a family order, 5 kg' => [$home, 5.0, 2710];
        yield 'a caterer, 25 kg' => [$home, 25.0, 4900];
        yield 'two parcels, 40 kg' => [$home, 40.0, 4900 + 3770];
        yield 'relay above 20 kg: two parcels' => [$relay, 25.0, 3470 + 2410];
        yield 'empty cart: the packaging alone' => [$home, 0.0, 2150];
        yield 'no packaging' => [['brackets' => self::FRESH_HOME], 1.0, 2150];
        yield 'brackets in any order' => [['brackets' => array_reverse(self::FRESH_HOME)], 2.0, 2350];
        yield 'fuel surcharge on the bracket prices' => [$home + ['fuel_surcharge' => 18.5], 5.0, 3211];
        yield 'fee per parcel after the surcharge' => [$home + ['fuel_surcharge' => 10, 'parcel_fee' => 40], 40.0, 9537 + 80];
        yield 'one bracket only' => [['brackets' => [['max_weight' => 10, 'amount' => 1000]]], 25.0, 3000];
        yield 'float weights at the bound' => [['brackets' => self::FRESH_HOME, 'packaging_weight' => 0.3], 0.1 + 0.6, 2150];
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[DataProvider('shipments')]
    public function testItPricesAShipment(array $configuration, float $productsWeight, int $expected): void
    {
        self::assertSame($expected, WeightBracketRates::fromConfiguration($configuration)->price($productsWeight));
    }

    public function testItSplitsAHeavyShipmentIntoParcels(): void
    {
        $rates = new WeightBracketRates(self::FRESH_HOME, packagingWeight: 0.8);

        self::assertSame([30.0, 11.6], $rates->parcels(40.0));
        self::assertSame([0.8], $rates->parcels(0.0));
        self::assertSame(30.0, $rates->maxParcelWeight());
    }

    public function testItWeighsTheProducts(): void
    {
        $kilograms = new WeightBracketRates(self::FRESH_HOME, defaultItemWeight: 0.25);
        $grams = new WeightBracketRates(self::FRESH_HOME, defaultItemWeight: 0.25, weightUnit: WeightBracketRates::GRAMS);

        // A variant without a weight, or a weight of 0, counts for the default item weight.
        self::assertSame(1.7, $kilograms->productsWeight([0.2, 1, null, 0]));
        self::assertSame(0.95, $grams->productsWeight([200, 500, null]));
    }

    public function testItIgnoresTheIncompleteBracketsOfAConfiguration(): void
    {
        $rates = WeightBracketRates::fromConfiguration(['brackets' => [
            ['max_weight' => 2, 'amount' => 1000],
            ['max_weight' => null, 'amount' => 500],
            'not a bracket',
        ]]);

        self::assertSame(2.0, $rates->maxParcelWeight());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'no bracket' => [['brackets' => []]];
        yield 'a new method, not filled in' => [WeightBracketRates::defaultConfiguration()];
        yield 'two brackets for the same weight' => [['brackets' => [['max_weight' => 1, 'amount' => 100], ['max_weight' => 1.0, 'amount' => 200]]]];
        yield 'a packaging as heavy as a parcel' => [['brackets' => [['max_weight' => 1, 'amount' => 100]], 'packaging_weight' => 1]];
        yield 'a negative price' => [['brackets' => [['max_weight' => 1, 'amount' => -1]]]];
        yield 'a negative surcharge' => [['brackets' => [['max_weight' => 1, 'amount' => 100]], 'fuel_surcharge' => -5]];
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[DataProvider('invalidConfigurations')]
    public function testItRefusesAnInvalidConfiguration(array $configuration): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WeightBracketRates::fromConfiguration($configuration);
    }
}
