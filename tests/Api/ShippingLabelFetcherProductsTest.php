<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\ShippingMethod;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Yaml\Yaml;
use Waaz\SyliusChronopostPlugin\Api\ShippingLabelFetcher;
use Waaz\SyliusChronopostPlugin\Api\SoapClientInterface;
use Waaz\SyliusChronopostPlugin\Form\Type\ShippingGatewayType;

final class ShippingLabelFetcherProductsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function products(): iterable
    {
        yield 'fresh 13' => ['CHRONOFRESH13', '2R'];
        yield 'fresh 18' => ['CHRONOFRESH18', '5Z'];
        yield 'freeze 13' => ['CHRONOFREEZE13', '2S'];
        yield 'freeze 18' => ['CHRONOFREEZE18', '6A'];
        yield 'fresh relay' => ['CHRONOFRESHRELAIS', '6S'];
    }

    #[DataProvider('products')]
    public function testTheChronofreshProductsHaveTheirCode(string $product, string $code): void
    {
        self::assertContains($product, ShippingGatewayType::$products);
        self::assertSame($code, self::call('guessProductCode', $product));
    }

    public function testEveryProductOfTheGatewayHasACodeAndALabel(): void
    {
        /** @var array{waaz: array{ui: array{chronopost: array{products: array<string, string>}}}} $labels */
        $labels = Yaml::parseFile(\dirname(__DIR__, 2) . '/src/Resources/translations/messages.fr.yml');

        foreach (ShippingGatewayType::$products as $product) {
            self::assertNotSame('', self::call('guessProductCode', $product), $product);
            self::assertArrayHasKey(strtolower($product), $labels['waaz']['ui']['chronopost']['products'], $product);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function relayProducts(): iterable
    {
        yield 'relay' => ['CHRONORELAIS'];
        yield 'fresh relay' => ['CHRONOFRESHRELAIS'];
    }

    #[DataProvider('relayProducts')]
    public function testARelayShipmentGoesToTheChosenRelayPoint(string $product): void
    {
        $gateway = new class($product) {
            public function __construct(private string $product)
            {
            }

            /** @return array<string, mixed> */
            public function getConfig(): array
            {
                return ['product_' . $this->product => [7]];
            }
        };

        $reference = self::call('getRefValue', $gateway, self::relayShipment('1234R'));

        self::assertSame('1234R', $reference['recipientRef']);
    }

    private static function relayShipment(string $relayPointId): object
    {
        $method = new ShippingMethod();
        (new \ReflectionProperty(ShippingMethod::class, 'id'))->setValue($method, 7);
        $order = new Order();
        $order->setNumber('000042');
        $order->setCustomer(new Customer());

        return new class($method, $order, $relayPointId) {
            public function __construct(private object $method, private object $order, private string $relayPointId)
            {
            }

            public function getMethod(): object
            {
                return $this->method;
            }

            public function getOrder(): object
            {
                return $this->order;
            }

            public function getId(): int
            {
                return 1;
            }

            public function getPickupPoint(): object
            {
                return (object) ['id' => $this->relayPointId];
            }
        };
    }

    private static function call(string $method, mixed ...$arguments): mixed
    {
        $fetcher = new ShippingLabelFetcher(new RequestStack(), new class() implements SoapClientInterface {
            public function createShipment(array $requestData)
            {
            }

            public function findPickupPoints(string $zipcode)
            {
            }

            public function findPickupPoint(string $zipcode)
            {
            }
        });

        return (new \ReflectionMethod(ShippingLabelFetcher::class, $method))->invoke($fetcher, ...$arguments);
    }
}
