<?php

namespace Base\Company;

use Base\Bundle\AbstractBaseBundle;
use Base\Traits\SingletonTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The site's company on top of omnibase: its SIREN on the back office's
 * settings page, its identity as the registers hold it (with
 * omnisense/omnistate), and the deadlines it must not miss - typed in the
 * back office, shown on the dashboard, reminded to the administrators.
 */
class CompanyBundle extends AbstractBaseBundle
{
    use SingletonTrait;

    public function __construct()
    {
        parent::__construct();
    }

    /** The bundle root is the package root: ./templates is @Company, ./src/Entity is mapped. */
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $this->setMapping($this->getPath().'/src/Entity', 'Base\Company\Entity', 'App\Entity\Company');
    }
}
