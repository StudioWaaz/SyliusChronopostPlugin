<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Shipping\Calculator;

use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Exception\MissingChannelConfigurationException;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\OrderItem;
use Sylius\Component\Core\Model\OrderItemUnit;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Model\Shipment;
use Sylius\Component\Core\Model\ShippingMethod;
use Waaz\SyliusChronopostPlugin\Shipping\Calculator\WeightBracketRateCalculator;

final class WeightBracketRateCalculatorTest extends TestCase
{
    private const RATES = [
        'brackets' => [
            ['max_weight' => 1.0, 'amount' => 2150],
            ['max_weight' => 3.0, 'amount' => 2350],
            ['max_weight' => 10.0, 'amount' => 2710],
        ],
        'packaging_weight' => 0.8,
        'default_item_weight' => 0.5,
    ];

    public function testItPricesTheShipmentWithTheRatesOfTheChannelOfTheOrder(): void
    {
        $shipment = self::shipment('WEB', [0.2, 0.2, null]);

        // 0.2 + 0.2 + 0.5 (no weight) + 0.8 (packaging) = 1.7 kg
        self::assertSame(2350, (new WeightBracketRateCalculator())->calculate($shipment, ['OTHER' => ['brackets' => []], 'WEB' => self::RATES]));
    }

    public function testItNeedsTheRatesOfTheChannel(): void
    {
        $this->expectException(MissingChannelConfigurationException::class);

        (new WeightBracketRateCalculator())->calculate(self::shipment('WEB', [1.0]), ['OTHER' => self::RATES]);
    }

    public function testItHasAType(): void
    {
        self::assertSame('chronopost_weight_brackets', (new WeightBracketRateCalculator())->getType());
    }

    /**
     * @param list<float|null> $weights the weight of each unit
     */
    private static function shipment(string $channelCode, array $weights): Shipment
    {
        $channel = new Channel();
        $channel->setCode($channelCode);
        $order = new Order();
        $order->setChannel($channel);

        $method = new ShippingMethod();
        $method->setCurrentLocale('en_US');
        $method->setFallbackLocale('en_US');
        $method->setName('Chronofresh');

        $shipment = new Shipment();
        $shipment->setMethod($method);
        $order->addShipment($shipment);

        foreach ($weights as $weight) {
            $variant = new ProductVariant();
            $variant->setWeight($weight);
            $item = new OrderItem();
            $item->setVariant($variant);
            $unit = new OrderItemUnit($item);
            $shipment->addUnit($unit);
        }

        return $shipment;
    }
}
