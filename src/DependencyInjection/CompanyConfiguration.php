<?php

namespace Base\Company\DependencyInjection;

use Base\Bundle\AbstractBaseConfiguration;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

class CompanyConfiguration extends AbstractBaseConfiguration
{
    private bool $childrenDeclared = false;

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = $this->getTreeBuilder();
        if ($this->childrenDeclared) {
            return $treeBuilder;
        }
        $this->childrenDeclared = true;

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('reminders')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('days')
                            ->info('How many days before a deadline its reminder goes out: one e-mail at each of these steps (company:deadlines:remind, daily).')
                            ->integerPrototype()->min(0)->end()
                            ->defaultValue([30, 7, 1])
                        ->end()
                        ->scalarNode('role')
                            ->info('Who is reminded: every account reaching this role (security.role_hierarchy).')
                            ->defaultValue('ROLE_ADMIN')
                            ->cannotBeEmpty()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ->end();

        return $treeBuilder;
    }
}
