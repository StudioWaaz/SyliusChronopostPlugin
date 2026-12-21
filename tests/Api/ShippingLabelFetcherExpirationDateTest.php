<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Address;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\Shipment;
use Sylius\Component\Core\Model\ShippingMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Waaz\SyliusChronopostPlugin\Api\ShippingLabelFetcher;
use Waaz\SyliusChronopostPlugin\Api\SoapClientInterface;

final class ShippingLabelFetcherExpirationDateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int|null, int|null}>
     */
    public static function shipments(): iterable
    {
        yield 'fresh' => ['CHRONOFRESH13', 5, 5];
        yield 'frozen' => ['CHRONOFREEZE13', 5, 5];
        yield 'less than 3 days: 3 days' => ['CHRONOFRESH18', 1, 3];
        yield 'no delay set: no date' => ['CHRONOFRESH13', null, null];
        yield 'not a fresh product: no date' => ['CHRONO13', 5, null];
    }

    #[DataProvider('shipments')]
    public function testItSendsTheUseByDateOfFreshAndFrozenParcels(string $product, ?int $days, ?int $expectedDays): void
    {
        $sent = [];
        $soapClient = $this->createMock(SoapClientInterface::class);
        $soapClient->method('createShipment')->willReturnCallback(static function (array $data) use (&$sent): object {
            $sent = $data;

            return (object) ['return' => (object) ['skybill' => '%PDF-1.4', 'skybillNumber' => 'XY123456789FR']];
        });

        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        (new ShippingLabelFetcher($requestStack, $soapClient))->createShipment(self::gateway($product, $days), self::shipment(), 1.5);

        if (null === $expectedDays) {
            self::assertArrayNotHasKey('scheduledValue', $sent);

            return;
        }

        self::assertSame(
            (new \DateTimeImmutable(\sprintf('+%d days', $expectedDays)))->format('Y-m-d'),
            (new \DateTimeImmutable($sent['scheduledValue']['expirationDate']))->format('Y-m-d'),
        );
    }

    private static function gateway(string $product, ?int $days): object
    {
        return new class($product, $days) {
            /** @var array<string, mixed> */
            private array $config;

            public function __construct(string $product, ?int $days)
            {
                $this->config = [
                    'contractNumber' => '19869502',
                    'password' => '255562',
                    'print_mode' => 'PDF',
                    'weight_unit' => 'kg',
                    'fresh_expiration_days' => $days,
                    'expeditorAddress' => [
                        'company' => 'Shop',
                        'address1' => '1 rue du Port',
                        'zipcode' => '75010',
                        'city' => 'Paris',
                        'country' => 'FR',
                        'email' => 'shop@example.com',
                        'phone' => '0102030405',
                        'mobile' => '0602030405',
                    ],
                    'product_' . $product => [7],
                ];
            }

            public function getConfigValue(string $key): mixed
            {
                return $this->config[$key] ?? null;
            }

            /** @return array<string, mixed> */
            public function getConfig(): array
            {
                return $this->config;
            }
        };
    }

    private static function shipment(): Shipment
    {
        $method = new ShippingMethod();
        (new \ReflectionProperty(ShippingMethod::class, 'id'))->setValue($method, 7);

        $address = new Address();
        $address->setFirstName('Jeanne');
        $address->setLastName('Martin');
        $address->setStreet('2 rue des Lilas');
        $address->setPostcode('69001');
        $address->setCity('Lyon');
        $address->setCountryCode('FR');
        $address->setPhoneNumber('0611223344');

        $order = new Order();
        $order->setNumber('000042');
        $order->setShippingAddress($address);
        $order->setCustomer(new Customer());

        $shipment = new Shipment();
        $shipment->setMethod($method);
        $order->addShipment($shipment);

        return $shipment;
    }
}
