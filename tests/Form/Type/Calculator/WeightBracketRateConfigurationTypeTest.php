<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Form\Type\Calculator;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;
use Waaz\SyliusChronopostPlugin\Form\Type\Calculator\WeightBracketRateConfigurationType;
use Waaz\SyliusChronopostPlugin\Shipping\WeightBracketRates;

final class WeightBracketRateConfigurationTypeTest extends TestCase
{
    public function testANewShippingMethodStartsWithOneBracketToFillIn(): void
    {
        self::assertSame(WeightBracketRates::defaultConfiguration(), self::form()->getData());
    }

    public function testChoosingTheCalculatorInTheAdminStartsWithOneBracketToFillIn(): void
    {
        // The admin submits the form of the calculator without values when the calculator is chosen.
        $form = self::form();
        $form->submit(null);

        $view = $form->createView();
        self::assertCount(1, $view['brackets']);
        self::assertSame('kg', $view['weight_unit']->vars['value']);
        self::assertFalse($form->isValid());
    }

    public function testItStoresTheBracketsLightestFirst(): void
    {
        $form = self::form();
        $form->submit(self::submitted([
            ['max_weight' => '30', 'amount' => '49.00'],
            ['max_weight' => '1', 'amount' => '21.50'],
            ['max_weight' => '3,5', 'amount' => '23.50'],
        ]));

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));

        /** @var array<string, mixed> $data */
        $data = $form->getData();
        self::assertEquals([
            ['max_weight' => 1.0, 'amount' => 2150],
            ['max_weight' => 3.5, 'amount' => 2350],
            ['max_weight' => 30.0, 'amount' => 4900],
        ], $data['brackets']);
        self::assertEquals(18.5, $data['fuel_surcharge']);
        self::assertSame(40, $data['parcel_fee']);

        self::assertSame(4900 + 2350 + 2 * 40, WeightBracketRates::fromConfiguration(['fuel_surcharge' => 0] + $data)->price(30.0));
    }

    public function testItRefusesTwoBracketsForTheSameWeight(): void
    {
        $form = self::form();
        $form->submit(self::submitted([
            ['max_weight' => '1', 'amount' => '21.50'],
            ['max_weight' => '1.000', 'amount' => '23.50'],
        ]));

        self::assertFalse($form->isValid());
        self::assertStringContainsString('waaz.chronopost.rates.brackets.unique', (string) $form->getErrors(true));
    }

    public function testItRefusesAPackagingAsHeavyAsTheHeaviestBracket(): void
    {
        $form = self::form();
        $form->submit(['packaging_weight' => '1'] + self::submitted([['max_weight' => '1', 'amount' => '21.50']]));

        self::assertFalse($form->isValid());
        self::assertStringContainsString('waaz.chronopost.rates.packaging_weight.below_max', (string) $form->getErrors(true));
    }

    public function testItNeedsABracket(): void
    {
        $form = self::form();
        $form->submit(self::submitted([]));

        self::assertFalse($form->isValid());
        self::assertStringContainsString('waaz.chronopost.rates.brackets.min', (string) $form->getErrors(true));
    }

    /**
     * @param list<array{max_weight: string, amount: string}> $brackets
     *
     * @return array<string, mixed>
     */
    private static function submitted(array $brackets): array
    {
        return [
            'brackets' => $brackets,
            'packaging_weight' => '0.8',
            'default_item_weight' => '0.25',
            'weight_unit' => 'kg',
            'fuel_surcharge' => '18.5',
            'parcel_fee' => '0.40',
        ];
    }

    private static function form(): FormInterface
    {
        return self::factory()->create(WeightBracketRateConfigurationType::class, null, [
            'currency' => 'EUR',
            'validation_groups' => ['sylius'],
        ]);
    }

    private static function factory(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }
}
