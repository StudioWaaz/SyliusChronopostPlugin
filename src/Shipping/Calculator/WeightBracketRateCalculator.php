<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Shipping\Calculator;

use Waaz\SyliusChronopostPlugin\Shipping\WeightBracketRates;
use Sylius\Component\Core\Exception\MissingChannelConfigurationException;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Shipping\Calculator\CalculatorInterface;
use Sylius\Component\Shipping\Model\ShipmentInterface as BaseShipmentInterface;

/**
 * The shipping cost of a Chronopost or Chronofresh shipment, from the rates of the shipping method in the channel of
 * the order (the rates of your contract): the weight of the products plus the packaging, priced by weight bracket, split into several parcels above
 * the heaviest bracket.
 */
final class WeightBracketRateCalculator implements CalculatorInterface
{
    public const TYPE = 'chronopost_weight_brackets';

    /**
     * @param array<array-key, mixed> $configuration the rates of the shipping method, by channel code
     *
     * @throws MissingChannelConfigurationException when the shipping method has no rates for the channel of the order
     */
    public function calculate(BaseShipmentInterface $subject, array $configuration): int
    {
        if (!$subject instanceof ShipmentInterface) {
            throw new \InvalidArgumentException(\sprintf('The weight bracket rates price the shipments of an order (%s).', ShipmentInterface::class));
        }

        $channel = $subject->getOrder()?->getChannel();
        $rates = $configuration[(string) $channel?->getCode()] ?? null;

        if (!\is_array($rates)) {
            throw new MissingChannelConfigurationException(\sprintf(
                'The shipping method %s has no weight bracket rates for the channel %s.',
                (string) $subject->getMethod()?->getName(),
                (string) $channel?->getName(),
            ));
        }

        $grid = WeightBracketRates::fromConfiguration($rates);

        return $grid->price($grid->productsWeight(self::unitWeights($subject)));
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    /**
     * @return iterable<float|null>
     */
    private static function unitWeights(ShipmentInterface $shipment): iterable
    {
        foreach ($shipment->getUnits() as $unit) {
            yield $unit->getShippable()?->getShippingWeight();
        }
    }
}
