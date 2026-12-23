<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Form\Type;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Sylius\Component\Core\Model\ShippingMethod;
use Waaz\SyliusChronopostPlugin\Api\ShippingLabelFetcher;

final class ShippingGatewayType extends AbstractType
{
    static array $products = [
        'CHRONO10',
        'CHRONO13',
        'CHRONO18',
        'CHRONORELAIS',
        'CHRONOCLASSIC',
        'CHRONOEXPRESS',
        'RELAISEUROPE',
        'RELAISDOM',
        'SAMEDAY',
        'CHRONORDV',
        'CHRONOFRESH13',
        'CHRONOFRESH18',
        'CHRONOFREEZE13',
        'CHRONOFREEZE18',
        'CHRONOFRESHRELAIS',
        'SHOPTOSHOP'
    ];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('contractNumber', TextType::class, [
                'label' => 'waaz.ui.chronopost.username',
                'required' => true
            ])
            ->add('subAccount', TextType::class, [
                'label' => 'waaz.ui.chronopost.sub_account',
                'required' => false
            ])
            ->add('password', TextType::class, [
                'label' => 'waaz.ui.chronopost.password',
                'required' => true,
            ])
            ->add('expeditorAddress', CompanyType::class, [
                'label' => 'waaz.ui.chronopost.shipping_address.label'
            ])
            ->add('billingAddress', CompanyType::class, [
                'label' => 'waaz.ui.chronopost.billing_address.label'
            ])
            ->add('returnAddress', CompanyType::class, [
                'label' => 'waaz.ui.chronopost.return_address.label'
            ])

            ->add('print_mode', ChoiceType::class, [
                'label' => 'waaz.ui.chronopost.print_mode',
                'required' => true,
                'choices' => [
                    'Fichier PDF' => 'PDF',
                    'Imprimante thermique' => 'THE',
                    'Format PDF sans preuve de dépôt' => 'SPD'
                ]
            ])
            ->add('weight_unit', ChoiceType::class, [
                'label' => 'waaz.ui.chronopost.weight_unit',
                'required' => true,
                'choices' => [
                    'Grammes' => 'g',
                    'Kilogrammes' => 'kg',
                ],
            ])
            ->add('recipientPreAlert', CheckboxType::class, [
                'label' => 'waaz.ui.chronopost.recipient_pre_alert',
                'required' => false,
            ])
            ->add('fresh_expiration_days', IntegerType::class, [
                'label' => 'waaz.ui.chronopost.fresh_expiration_days',
                'help' => 'waaz.ui.chronopost.fresh_expiration_days_help',
                'required' => false,
                // Chronopost refuses fresh and frozen parcels whose use-by date is less than 3 days away.
                'constraints' => [new GreaterThanOrEqual(
                    value: ShippingLabelFetcher::MIN_EXPIRATION_DAYS,
                    message: 'waaz.chronopost.fresh_expiration_days.min',
                    groups: ['bitbag'],
                )],
            ])
        ;

        $choices = [];
        foreach ($this->em->getRepository(ShippingMethod::class)->findBy(['enabled' => true]) as $shippingMethod) {
            try {
                $translation = $shippingMethod->getTranslations()->first();
            } catch (\TypeError) {
                $translation = false;
            }

            $name = $translation ? $translation->getName() : null;
            $label = $name ? sprintf('%s (%s)', $name, $shippingMethod->getCode()) : $shippingMethod->getCode();

            $choices[$label] = $shippingMethod->getId();
        }

        foreach (self::$products as $product) {
            $builder->add('product_'.$product, ChoiceType::class, [
                'label' => 'waaz.ui.chronopost.products.'.strtolower($product),
                'choices' => $choices,
                'multiple' => true,
                'required' => false,
            ]);
        }
    }
}
