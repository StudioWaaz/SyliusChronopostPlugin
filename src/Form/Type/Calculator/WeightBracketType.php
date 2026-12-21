<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Form\Type\Calculator;

use Sylius\Bundle\MoneyBundle\Form\Type\MoneyType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/**
 * One weight bracket of the Chronopost rates: the price of a parcel up to this weight, packaging included.
 */
final class WeightBracketType extends AbstractType
{
    /** The validation group of the shipping method form. */
    private const GROUPS = ['sylius'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('max_weight', NumberType::class, [
                'label' => 'waaz.ui.chronopost.rates.max_weight',
                'scale' => 3,
                'constraints' => [
                    new NotBlank(groups: self::GROUPS),
                    new GreaterThan(0, groups: self::GROUPS),
                    new LessThanOrEqual(100, groups: self::GROUPS),
                ],
            ])
            ->add('amount', MoneyType::class, [
                'label' => 'waaz.ui.chronopost.rates.amount',
                'currency' => $options['currency'],
                'constraints' => [
                    new NotBlank(groups: self::GROUPS),
                    new PositiveOrZero(groups: self::GROUPS),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults(['data_class' => null, 'label' => false])
            ->setRequired('currency')
            ->setAllowedTypes('currency', 'string')
        ;
    }

    public function getBlockPrefix(): string
    {
        return 'waaz_chronopost_weight_bracket';
    }
}
