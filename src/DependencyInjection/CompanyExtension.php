<?php

namespace Base\Company\DependencyInjection;

use Base\Bundle\AbstractBaseExtension;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

class CompanyExtension extends AbstractBaseExtension
{
    public function getConfiguration(array $config, ContainerBuilder $container): CompanyConfiguration
    {
        return new CompanyConfiguration();
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config')))->load('services.php');
        $configuration = new CompanyConfiguration();
        $config = (new Processor())->processConfiguration($configuration, $configs);

        // company.reminders.days, company.reminders.role
        $this->setConfiguration($container, $config, $configuration->getTreeBuilder()->buildTree()->getName());
    }
}
