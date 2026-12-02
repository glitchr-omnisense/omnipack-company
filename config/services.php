<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/*
 * Plain autowiring over src/. Entities and models are not services; the back
 * office's screen, settings section and dashboard card are loaded only when
 * omnipack/admin is there. The register identity needs no exclusion:
 * SiteCompany takes omnisense/omnistate's Omnistate when it is installed, and
 * gives the SIREN alone otherwise. FilingCheck takes omnistate/france's
 * TaxAccount when it is there.
 */
return function (ContainerConfigurator $configurator) {
    $src = dirname(__DIR__).'/src';

    $services = $configurator->services();
    $services->defaults()->autowire(true)->autoconfigure(true)->public(false);

    $services->load('Base\\Company\\', $src.'/')
        ->exclude([
            $src.'/DependencyInjection/',
            $src.'/Entity/',
            $src.'/Model/',
            $src.'/Deadline/DeadlineDocument.php',
            $src.'/Siren.php',
            $src.'/Controller/Admin/',
            $src.'/Admin/',
            $src.'/Settings/',
            $src.'/CompanyBundle.php',
        ]);

    $services->set(\Base\Company\Service\DeadlineReminders::class)
        ->arg('$days', '%company.reminders.days%')
        ->arg('$role', '%company.reminders.role%');

    // A filing register: omnistate/france's TaxAccount (impots.gouv.fr), when installed with omnistate 1.2.
    if (class_exists('Omnistate\\France\\TaxAccount') && interface_exists('Omnistate\\Registry\\FilingStatusInterface')) {
        $services->set('Omnistate\\France\\TaxAccount');
        $services->alias('Omnistate\\Registry\\FilingStatusInterface', 'Omnistate\\France\\TaxAccount');
    }

    if (class_exists('Base\\Admin\\Controller\\AbstractCrudController')) {
        $services->load('Base\\Company\\Controller\\Admin\\', $src.'/Controller/Admin/')->tag('controller.service_arguments');
        $services->load('Base\\Company\\Admin\\', $src.'/Admin/');
        $services->load('Base\\Company\\Settings\\', $src.'/Settings/');
    }
};
