<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Form\Type\Calculator;

use Sylius\Bundle\CoreBundle\Form\Type\ChannelCollectionType;
use Sylius\Component\Core\Model\ChannelInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Chronopost rates of a shipping method, one set per channel, in the base currency of the channel: the form of
 * the "Chronopost (rates by weight bracket)" calculator in the admin.
 */
final class ChannelBasedWeightBracketRateConfigurationType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'entry_type' => WeightBracketRateConfigurationType::class,
            'entry_options' => static fn (ChannelInterface $channel): array => [
                'label' => $channel->getName(),
                'currency' => (string) $channel->getBaseCurrency()?->getCode(),
            ],
        ]);
    }

    public function getParent(): string
    {
        return ChannelCollectionType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'waaz_chronopost_channel_based_rate_configuration';
    }
}
