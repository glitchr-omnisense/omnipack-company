<?php

namespace Base\Company\DependencyInjection;

use Base\Bundle\AbstractBaseExtension;
use Base\Company\Deadline\DeadlineDocumentsInterface;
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
        // Another package's documents of a deadline (buttons on its page of the back office): tagged wherever registered.
        $container->registerForAutoconfiguration(DeadlineDocumentsInterface::class)->addTag(DeadlineDocumentsInterface::TAG);

        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config')))->load('services.php');
        $configuration = new CompanyConfiguration();
        $config = (new Processor())->processConfiguration($configuration, $configs);

        // company.reminders.days, company.reminders.role
        $this->setConfiguration($container, $config, $configuration->getTreeBuilder()->buildTree()->getName());
    }
}
