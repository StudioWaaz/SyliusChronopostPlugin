<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Api;

use BitBag\SyliusShippingExportPlugin\Entity\ShippingGateway;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Address;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\Shipment;
use Sylius\Component\Core\Model\ShippingMethod;
use Symfony\Component\HttpFoundation\RequestStack;
use Waaz\SyliusChronopostPlugin\Api\AccountCredentials;
use Waaz\SyliusChronopostPlugin\Api\ShippingLabelFetcher;
use Waaz\SyliusChronopostPlugin\Api\SoapClientInterface;

final class ShippingLabelFetcherAccountTest extends TestCase
{
    private const STORED = ['contractNumber' => '19869502', 'subAccount' => '7', 'password' => 'stored'];

    public function testTheAccountOfTheGatewayIsUsedByDefault(): void
    {
        $sent = $this->send(self::STORED, new AccountCredentials());

        self::assertSame(19869502, $sent['headerValue']['accountNumber']);
        self::assertSame('7', $sent['headerValue']['subAccount']);
        self::assertSame('stored', $sent['password']);
    }

    public function testTheConfiguredAccountReplacesTheOneOfTheGateway(): void
    {
        $sent = $this->send(self::STORED, new AccountCredentials('12345678', null, 'configured'));

        self::assertSame(12345678, $sent['headerValue']['accountNumber']);
        self::assertNull($sent['headerValue']['subAccount']);
        self::assertSame('configured', $sent['password']);
    }

    public function testTheGatewayNeedsNoAccountWhenOneIsConfigured(): void
    {
        $sent = $this->send([], new AccountCredentials('12345678', '42', 'configured'));

        self::assertSame(12345678, $sent['headerValue']['accountNumber']);
        self::assertSame('42', $sent['headerValue']['subAccount']);
        self::assertSame('configured', $sent['password']);
    }

    /**
     * @param array<string, string> $account
     *
     * @return array<string, mixed>
     */
    private function send(array $account, AccountCredentials $credentials): array
    {
        $sent = [];
        $soapClient = $this->createMock(SoapClientInterface::class);
        $soapClient->expects(self::once())->method('createShipment')->willReturnCallback(static function (array $data) use (&$sent): object {
            $sent = $data;

            return new \stdClass();
        });

        (new ShippingLabelFetcher(new RequestStack(), $soapClient, $credentials))->createShipment(self::gateway($account), self::shipment(), 1.5);

        return $sent;
    }

    /**
     * @param array<string, string> $account
     */
    private static function gateway(array $account): ShippingGateway
    {
        $gateway = new ShippingGateway();
        $gateway->setConfig($account + [
            'print_mode' => 'PDF',
            'weight_unit' => 'kg',
            'recipientPreAlert' => false,
            'fresh_expiration_days' => null,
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
        ]);

        return $gateway;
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
