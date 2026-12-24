<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Api;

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

final class ShippingLabelFetcherErrorsTest extends TestCase
{
    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
    }

    public function testItExplainsWhyChronopostCouldNotBeReached(): void
    {
        $soapClient = $this->createMock(SoapClientInterface::class);
        $soapClient->method('createShipment')->willThrowException(new \SoapFault('HTTP', 'Could not connect to host'));

        $fetcher = $this->fetcher($soapClient);
        self::assertNull($fetcher->fetchLabel(self::gateway(), self::shipment(), 1.5));
        self::assertSame(['Chronopost Service for #000042 order: Could not connect to host'], $this->session->getFlashBag()->get('error'));
    }

    public function testItShowsTheErrorChronopostReturned(): void
    {
        $soapClient = $this->createMock(SoapClientInterface::class);
        $soapClient->method('createShipment')->willReturn((object) ['return' => (object) [
            'errorCode' => 3,
            'errorMessage' => 'Le numéro de contrat est invalide',
        ]]);

        $fetcher = $this->fetcher($soapClient);
        self::assertNull($fetcher->fetchLabel(self::gateway(), self::shipment(), 1.5));
        self::assertSame(['Le numéro de contrat est invalide'], $this->session->getFlashBag()->get('error'));
    }

    public function testItReturnsTheLabel(): void
    {
        $soapClient = $this->createMock(SoapClientInterface::class);
        $soapClient->method('createShipment')->willReturn((object) ['return' => (object) [
            'errorCode' => 0,
            'skybill' => '%PDF-1.4',
            'skybillNumber' => 'XY123456789FR',
        ]]);

        $fetcher = $this->fetcher($soapClient);
        self::assertSame(['parcelNumber' => 'XY123456789FR', 'label' => '%PDF-1.4'], $fetcher->fetchLabel(self::gateway(), self::shipment(), 1.5));
        self::assertSame([], $this->session->getFlashBag()->get('error'));
    }

    public function testAFailedCallDoesNotReturnTheLabelOfThePreviousShipment(): void
    {
        $soapClient = $this->createMock(SoapClientInterface::class);
        $soapClient->method('createShipment')->willReturnOnConsecutiveCalls(
            (object) ['return' => (object) ['errorCode' => 0, 'skybill' => '%PDF-1.4', 'skybillNumber' => 'XY123456789FR']],
            self::throwException(new \SoapFault('HTTP', 'Could not connect to host')),
        );

        $fetcher = $this->fetcher($soapClient);
        self::assertNotNull($fetcher->fetchLabel(self::gateway(), self::shipment(), 1.5));
        self::assertNull($fetcher->fetchLabel(self::gateway(), self::shipment(), 1.5));
    }

    private function fetcher(SoapClientInterface $soapClient): ShippingLabelFetcher
    {
        $request = new Request();
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new ShippingLabelFetcher($requestStack, $soapClient);
    }

    private static function gateway(): object
    {
        return new class() {
            /** @var array<string, mixed> */
            private array $config = [
                'contractNumber' => '19869502',
                'password' => '255562',
                'print_mode' => 'PDF',
                'weight_unit' => 'kg',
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
                'product_CHRONO13' => [7],
            ];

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

        $customer = new Customer();
        $customer->setEmail('jeanne@example.com');

        $order = new Order();
        $order->setNumber('000042');
        $order->setShippingAddress($address);
        $order->setCustomer($customer);

        $shipment = new Shipment();
        $shipment->setMethod($method);
        $order->addShipment($shipment);

        return $shipment;
    }
}
