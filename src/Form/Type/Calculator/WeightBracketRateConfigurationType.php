<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Form\Type\Calculator;

use Waaz\SyliusChronopostPlugin\Shipping\WeightBracketRates;
use Sylius\Bundle\MoneyBundle\Form\Type\MoneyType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\UX\LiveComponent\Form\Type\LiveCollectionType;

/**
 * The Chronopost rates of a shipping method in one channel: the price of each weight bracket, the weights and the
 * surcharges of the contract.
 */
final class WeightBracketRateConfigurationType extends AbstractType
{
    private const GROUPS = ['sylius'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('brackets', LiveCollectionType::class, [
                'label' => 'waaz.ui.chronopost.rates.brackets',
                'help' => 'waaz.ui.chronopost.rates.brackets_help',
                'entry_type' => WeightBracketType::class,
                'entry_options' => ['currency' => $options['currency']],
                'allow_add' => true,
                'allow_delete' => true,
                // A collection passes its errors to its parent by default: keep them next to the brackets.
                'error_bubbling' => false,
                'button_add_options' => ['label' => 'waaz.ui.chronopost.rates.add_bracket'],
                'button_delete_options' => ['label' => 'waaz.ui.chronopost.rates.delete_bracket'],
                'constraints' => [new Count(min: 1, minMessage: 'waaz.chronopost.rates.brackets.min', groups: self::GROUPS)],
            ])
            ->add('packaging_weight', NumberType::class, [
                'label' => 'waaz.ui.chronopost.rates.packaging_weight',
                'help' => 'waaz.ui.chronopost.rates.packaging_weight_help',
                'scale' => 3,
                'constraints' => [new NotBlank(groups: self::GROUPS), new Range(min: 0, max: 30, groups: self::GROUPS)],
            ])
            ->add('default_item_weight', NumberType::class, [
                'label' => 'waaz.ui.chronopost.rates.default_item_weight',
                'help' => 'waaz.ui.chronopost.rates.default_item_weight_help',
                'scale' => 3,
                'constraints' => [new NotBlank(groups: self::GROUPS), new Range(min: 0, max: 100, groups: self::GROUPS)],
            ])
            ->add('weight_unit', ChoiceType::class, [
                'label' => 'waaz.ui.chronopost.rates.weight_unit',
                'help' => 'waaz.ui.chronopost.rates.weight_unit_help',
                'choices' => [
                    'waaz.ui.chronopost.rates.kilograms' => WeightBracketRates::KILOGRAMS,
                    'waaz.ui.chronopost.rates.grams' => WeightBracketRates::GRAMS,
                ],
            ])
            ->add('fuel_surcharge', NumberType::class, [
                'label' => 'waaz.ui.chronopost.rates.fuel_surcharge',
                'help' => 'waaz.ui.chronopost.rates.fuel_surcharge_help',
                'scale' => 2,
                'required' => false,
                'empty_data' => '0',
                'constraints' => [new Range(min: 0, max: 100, groups: self::GROUPS)],
            ])
            ->add('parcel_fee', MoneyType::class, [
                'label' => 'waaz.ui.chronopost.rates.parcel_fee',
                'help' => 'waaz.ui.chronopost.rates.parcel_fee_help',
                'currency' => $options['currency'],
                'required' => false,
                'empty_data' => '0',
                'constraints' => [new PositiveOrZero(groups: self::GROUPS)],
            ])
        ;

        // A new shipping method starts with one bracket to fill in. In the admin, the form of the calculator is
        // submitted without values when the calculator is chosen: start from the same configuration.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            if (null === $event->getData() || [] === $event->getData()) {
                $event->setData(WeightBracketRates::defaultConfiguration());
            }
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            if (null === $event->getData() || [] === $event->getData()) {
                $event->setData(self::submittedDefaults());
            }
        });

        // The brackets are stored lightest first, whatever the order they were entered in.
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (!\is_array($data) || !\is_array($data['brackets'] ?? null)) {
                return;
            }

            $brackets = array_values(array_filter($data['brackets'], 'is_array'));
            $weight = static fn (array $bracket): float => is_numeric($bracket['max_weight'] ?? null) ? (float) $bracket['max_weight'] : 0.0;
            usort($brackets, static fn (array $a, array $b): int => $weight($a) <=> $weight($b));
            $data['brackets'] = $brackets;
            $event->setData($data);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'data_class' => null,
                'error_bubbling' => false,
                'constraints' => [new Callback(self::validateGrid(...), groups: self::GROUPS)],
            ])
            ->setRequired('currency')
            ->setAllowedTypes('currency', 'string')
        ;
    }

    /**
     * The default configuration, as the admin submits it.
     *
     * @return array<string, mixed>
     */
    private static function submittedDefaults(): array
    {
        $defaults = WeightBracketRates::defaultConfiguration();

        return [
            'brackets' => [['max_weight' => '', 'amount' => '']],
            'packaging_weight' => (string) $defaults['packaging_weight'],
            'default_item_weight' => (string) $defaults['default_item_weight'],
            'weight_unit' => $defaults['weight_unit'],
            'fuel_surcharge' => (string) $defaults['fuel_surcharge'],
            'parcel_fee' => '',
        ];
    }

    public function getBlockPrefix(): string
    {
        return 'waaz_chronopost_rate_configuration';
    }

    /**
     * The rules the fields cannot check alone: no two brackets for the same weight, a packaging lighter than a
     * parcel.
     */
    public static function validateGrid(mixed $data, ExecutionContextInterface $context): void
    {
        if (!\is_array($data) || !\is_array($data['brackets'] ?? null)) {
            return;
        }

        $weights = [];
        foreach ($data['brackets'] as $bracket) {
            if (\is_array($bracket) && is_numeric($bracket['max_weight'] ?? null)) {
                $weights[] = (int) round((float) $bracket['max_weight'] * 1000);
            }
        }

        if (\count($weights) !== \count(array_unique($weights))) {
            $context->buildViolation('waaz.chronopost.rates.brackets.unique')->atPath('[brackets]')->addViolation();
        }

        $packaging = $data['packaging_weight'] ?? null;
        if ([] !== $weights && is_numeric($packaging) && (int) round((float) $packaging * 1000) >= max($weights)) {
            $context->buildViolation('waaz.chronopost.rates.packaging_weight.below_max')->atPath('[packaging_weight]')->addViolation();
        }
    }
}
