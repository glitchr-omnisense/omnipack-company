<?php

namespace Base\Company\Settings;

use Base\Admin\Settings\SettingsSectionInterface;
use Base\Company\Form\SirenType;
use Base\Company\Service\SiteCompany;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The company behind the site, on the settings page: its SIREN
 * (company.siren), typed with or without spaces, stored as its nine
 * digits, refused unless its key holds. SiteCompany reads it back, and the
 * registers' identity from it when omnisense/omnistate is installed.
 * After omnipack/admin's business section (90).
 */
#[AsTaggedItem(priority: 80)]
final class CompanySettingsSection implements SettingsSectionInterface
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function getPage(): string
    {
        return self::SETTINGS;
    }

    public function getFields(): array
    {
        return [
            SiteCompany::SIREN => [
                'form_type' => SirenType::class,
                'required' => false,
                'label' => $this->translator->trans('settings.siren', [], 'company'),
                'help' => $this->translator->trans('settings.siren_help', [], 'company'),
            ],
        ];
    }
}
