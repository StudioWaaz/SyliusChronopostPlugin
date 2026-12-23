<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\Form;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Waaz\SyliusChronopostPlugin\Api\AccountCredentials;
use Waaz\SyliusChronopostPlugin\Form\Type\ShippingGatewayType;

final class ShippingGatewayTypeAccountTest extends TypeTestCase
{
    private const STORED = ['contractNumber' => '19869502', 'subAccount' => '1', 'password' => 'stored', 'print_mode' => 'PDF'];

    private AccountCredentials $credentials;

    protected function setUp(): void
    {
        $this->credentials = new AccountCredentials();

        parent::setUp();
    }

    protected function getExtensions(): array
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return [new PreloadedExtension([new ShippingGatewayType($entityManager, $this->credentials)], [])];
    }

    public function testTheStoredPasswordIsNeverShown(): void
    {
        $form = $this->factory->create(ShippingGatewayType::class, self::STORED);
        $password = $form->createView()['password'];

        self::assertInstanceOf(PasswordType::class, $form->get('password')->getConfig()->getType()->getInnerType());
        self::assertSame('', $password->vars['value']);
        self::assertFalse($password->vars['required']);
        self::assertSame('waaz.ui.chronopost.password_help', $password->vars['help']);
    }

    public function testANewGatewayRequiresAPassword(): void
    {
        $view = $this->factory->create(ShippingGatewayType::class, [])->createView();

        self::assertTrue($view['password']->vars['required']);
        self::assertNull($view['password']->vars['help']);
        self::assertSame(['contractNumber', 'subAccount', 'password'], \array_slice(array_keys($view->children), 0, 3));
    }

    public function testAnEmptyPasswordKeepsTheStoredOne(): void
    {
        $form = $this->factory->create(ShippingGatewayType::class, self::STORED);
        $form->submit(['contractNumber' => '87654321', 'password' => '']);

        self::assertSame('87654321', $form->getData()['contractNumber']);
        self::assertSame('stored', $form->getData()['password']);
    }

    public function testANewPasswordReplacesTheStoredOne(): void
    {
        $form = $this->factory->create(ShippingGatewayType::class, self::STORED);
        $form->submit(['contractNumber' => '19869502', 'password' => ' changed ']);

        self::assertSame('changed', $form->getData()['password']);
    }

    public function testAConfiguredAccountIsRemovedFromTheGateway(): void
    {
        $this->credentials = new AccountCredentials('12345678', null, 'configured');
        parent::setUp();

        $form = $this->factory->create(ShippingGatewayType::class, self::STORED);
        foreach (AccountCredentials::GATEWAY_KEYS as $key) {
            self::assertFalse($form->has($key));
        }

        $form->submit(['print_mode' => 'THE']);

        self::assertTrue($form->isSynchronized());
        self::assertSame('THE', $form->getData()['print_mode']);
        self::assertSame([], array_intersect_key($form->getData(), array_flip(AccountCredentials::GATEWAY_KEYS)));
    }
}
