<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Form\Type;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Sylius\Component\Core\Model\ShippingMethod;
use Waaz\SyliusChronopostPlugin\Api\AccountCredentials;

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
        'SHOPTOSHOP'
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private AccountCredentials $credentials = new AccountCredentials(),
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($this->credentials->isConfigured()) {
            $this->removeStoredAccount($builder);
        } else {
            $this->addAccountFields($builder);
        }

        $builder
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
                'required' => false,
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
                'label' => 'waaz.ui.chronopost.products.'.$product,
                'choices' => $choices,
                'multiple' => true,
                'required' => false,
            ]);
        }
    }

    private function addAccountFields(FormBuilderInterface $builder): void
    {
        // The priorities keep the password, added once the gateway is known, below the account number.
        $builder
            ->add('contractNumber', TextType::class, [
                'label' => 'waaz.ui.chronopost.username',
                'required' => true,
                'priority' => 30,
            ])
            ->add('subAccount', TextType::class, [
                'label' => 'waaz.ui.chronopost.sub_account',
                'required' => false,
                'priority' => 20,
            ])
            ->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
                $stored = self::hasStoredPassword($event->getData());

                $event->getForm()->add('password', PasswordType::class, [
                    'label' => 'waaz.ui.chronopost.password',
                    'help' => $stored ? 'waaz.ui.chronopost.password_help' : null,
                    'required' => !$stored,
                    'trim' => true,
                    'priority' => 10,
                    'attr' => ['autocomplete' => 'new-password'],
                ]);
            })
            // The stored password is never shown: an empty field keeps it.
            ->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
                $submitted = $event->getData();
                $stored = $event->getForm()->getData();

                if (is_array($submitted) && '' === trim((string) ($submitted['password'] ?? '')) && self::hasStoredPassword($stored)) {
                    $submitted['password'] = $stored['password'];
                    $event->setData($submitted);
                }
            })
        ;
    }

    /** Saving the gateway drops the account it stored before the configuration had one. */
    private function removeStoredAccount(FormBuilderInterface $builder): void
    {
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
            $event->setData(array_diff_key((array) $event->getData(), array_flip(AccountCredentials::GATEWAY_KEYS)));
        });
    }

    private static function hasStoredPassword(mixed $config): bool
    {
        return is_array($config) && '' !== (string) ($config['password'] ?? '');
    }
}
