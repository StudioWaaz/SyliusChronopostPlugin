<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('waaz_sylius_chronopost');

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('labels')
                    ->info('The Chronopost account the labels are created with, instead of the one of the shipping gateway')
                    ->addDefaultsIfNotSet()
                    ->validate()
                        ->ifTrue(static fn (array $labels): bool => (null === $labels['account_number']) !== (null === $labels['password']))
                        ->thenInvalid('Set both "account_number" and "password", or none of them to use the ones of the shipping gateway.')
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $labels): bool => null !== $labels['sub_account'] && null === $labels['account_number'])
                        ->thenInvalid('The "sub_account" needs an "account_number" and a "password".')
                    ->end()
                    ->children()
                        ->scalarNode('account_number')->defaultNull()->end()
                        ->scalarNode('sub_account')->defaultNull()->end()
                        ->scalarNode('password')->defaultNull()->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
