<?php

declare(strict_types=1);

namespace Tests\Waaz\SyliusChronopostPlugin\DependencyInjection;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Waaz\SyliusChronopostPlugin\Api\AccountCredentials;
use Waaz\SyliusChronopostPlugin\Api\ShippingLabelFetcher;
use Waaz\SyliusChronopostPlugin\EventListener\ShippingExportEventListener;
use Waaz\SyliusChronopostPlugin\Form\Type\ShippingGatewayType;
use Waaz\SyliusChronopostPlugin\Pickup\Provider\ChronopostProvider;
use Waaz\SyliusChronopostPlugin\WaazSyliusChronopostPlugin;

final class AccountConfigurationTest extends TestCase
{
    public function testTheAccountIsReadFromEnvironmentVariables(): void
    {
        $_ENV['CHRONOPOST_TEST_ACCOUNT'] = '12345678';
        $_ENV['CHRONOPOST_TEST_PASSWORD'] = 'from-env';

        try {
            $credentials = self::credentials(['labels' => [
                'account_number' => '%env(CHRONOPOST_TEST_ACCOUNT)%',
                'password' => '%env(CHRONOPOST_TEST_PASSWORD)%',
                'sub_account' => 42,
            ]]);
        } finally {
            unset($_ENV['CHRONOPOST_TEST_ACCOUNT'], $_ENV['CHRONOPOST_TEST_PASSWORD']);
        }

        self::assertTrue($credentials->isConfigured());
        self::assertSame('12345678', $credentials->accountNumber);
        self::assertSame('from-env', $credentials->password);
        self::assertSame('42', $credentials->subAccount);
    }

    public function testTheLabelsAndTheGatewayFormUseTheConfiguredAccount(): void
    {
        $container = self::container(['labels' => ['account_number' => '12345678', 'password' => 'configured']]);

        foreach ([ShippingLabelFetcher::class, ShippingGatewayType::class] as $class) {
            $service = $container->get($class);

            self::assertSame(
                $container->get(AccountCredentials::class),
                (new \ReflectionProperty($class, 'credentials'))->getValue($service),
            );
        }
    }

    public function testNoAccountIsConfiguredByDefault(): void
    {
        self::assertFalse(self::credentials([])->isConfigured());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function incompleteAccounts(): iterable
    {
        yield 'no password' => [['account_number' => '12345678']];
        yield 'no account number' => [['password' => 'secret']];
        yield 'only a sub-account' => [['sub_account' => '42']];
    }

    /**
     * @param array<string, string> $labels
     */
    #[DataProvider('incompleteAccounts')]
    public function testAnIncompleteAccountIsRefused(array $labels): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::credentials(['labels' => $labels]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function credentials(array $config): AccountCredentials
    {
        $credentials = self::container($config)->get(AccountCredentials::class);
        self::assertInstanceOf(AccountCredentials::class, $credentials);

        return $credentials;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function container(array $config): ContainerBuilder
    {
        $extension = (new WaazSyliusChronopostPlugin())->getContainerExtension();
        self::assertNotNull($extension);

        $container = new ContainerBuilder();
        $container->register(RequestStack::class);
        $container->register(EntityManagerInterface::class)->setSynthetic(true);
        $container->registerExtension($extension);
        $container->loadFromExtension('waaz_sylius_chronopost', $config);
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                // They need the Setono and BitBag services.
                $container->removeDefinition(ChronopostProvider::class);
                $container->removeDefinition(ShippingExportEventListener::class);

                foreach ([AccountCredentials::class, ShippingLabelFetcher::class, ShippingGatewayType::class] as $id) {
                    $container->getDefinition($id)->setPublic(true);
                }
            }
        });
        $container->compile(true);
        $container->set(EntityManagerInterface::class, (new \ReflectionClass(EntityManager::class))->newInstanceWithoutConstructor());

        return $container;
    }
}
