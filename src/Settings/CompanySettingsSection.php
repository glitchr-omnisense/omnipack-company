<?php

namespace Base\Company\Settings;

use Base\Admin\Settings\SettingsSectionInterface;
use Base\Company\Form\SirenType;
use Base\Company\Service\CompanyObligations;
use Base\Company\Service\SiteCompany;
use Base\Field\Type\BooleanType;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The company behind the site, on the settings page: its SIREN
 * (company.siren), typed with or without spaces, stored as its nine
 * digits, refused unless its key holds. SiteCompany reads it back, and the
 * registers' identity from it when omnisense/omnistate is installed.
 *
 * With omnistate's obligation registers, what its legal and tax calendar
 * depends on and the registers do not say (CompanyObligations): the tax
 * regime (empty: the default of the legal form the register gives), the VAT
 * regime, the financial year's closing day, employees, real property, and
 * the register's own options that change the answer for a property company -
 * lets unfurnished homes only, the months its statutes give to approve the
 * accounts. After omnipack/admin's business section (90).
 */
#[AsTaggedItem(priority: 80)]
final class CompanySettingsSection implements SettingsSectionInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ?SiteCompany $company = null,
        private readonly ?CompanyObligations $obligations = null,
    ) {
    }

    public function getPage(): string
    {
        return self::SETTINGS;
    }

    public function getFields(): array
    {
        $fields = [
            SiteCompany::SIREN => [
                'form_type' => SirenType::class,
                'required' => false,
                'label' => $this->trans('siren'),
                'help' => $this->trans('siren_help'),
            ],
        ];
        if (!$this->obligations?->isAvailable()) {
            return $fields;
        }

        $identity = $this->company?->identity();
        $form = null === $identity?->legalFormCode ? $this->trans('legal_form_unknown') : $this->trans('legal_form', ['form' => $identity->legalForm ?? $identity->legalFormCode, 'code' => $identity->legalFormCode]);
        $choice = fn (array $choices, ?string $placeholder = null): array => [
            'form_type' => ChoiceType::class,
            'required' => false,
            'choices' => $choices,
            'choice_translation_domain' => false,
            'placeholder' => $placeholder,
        ];

        return $fields + [
            CompanyObligations::TAX_REGIME => $choice([
                $this->trans('tax_regime.income_tax') => 'income_tax',
                $this->trans('tax_regime.corporate_tax') => 'corporate_tax',
            ], $this->trans('tax_regime.default')) + ['label' => $this->trans('tax_regime'), 'help' => $form],
            CompanyObligations::VAT_REGIME => $choice([
                $this->trans('vat_regime.none') => 'none',
                $this->trans('vat_regime.simplified') => 'simplified',
                $this->trans('vat_regime.normal_monthly') => 'normal_monthly',
                $this->trans('vat_regime.normal_quarterly') => 'normal_quarterly',
            ], $this->trans('vat_regime.unset')) + ['label' => $this->trans('vat_regime')],
            CompanyObligations::CLOSING => $choice($this->days(), $this->trans('closing.default')) + ['label' => $this->trans('closing'), 'help' => $this->trans('closing_help')],
            CompanyObligations::HAS_EMPLOYEES => ['form_type' => BooleanType::class, 'required' => false, 'label' => $this->trans('has_employees')],
            CompanyObligations::OWNS_PROPERTY => ['form_type' => BooleanType::class, 'required' => false, 'label' => $this->trans('owns_property')],
            CompanyObligations::OPTIONS.'unfurnished_homes_only' => ['form_type' => BooleanType::class, 'required' => false, 'label' => $this->trans('unfurnished_homes_only'), 'help' => $this->trans('unfurnished_homes_only_help')],
            CompanyObligations::OPTIONS.'approval_months' => $choice($this->months(), $this->trans('approval_months.unknown'))
                + ['label' => $this->trans('approval_months'), 'help' => $this->trans('approval_months_help')],
        ];
    }

    /** @return array<string, string> "6 mois après la clôture" => "6", from 1 to 12 */
    private function months(): array
    {
        $months = [];
        foreach (range(1, 12) as $m) {
            $label = $this->trans('approval_months.n', ['count' => $m]);
            $months[isset($months[$label]) ? $label.' ('.$m.')' : $label] = (string) $m;
        }

        return $months;
    }

    /** @return array<string, string> "31 décembre" => "12-31", every day of a year (29 February: the last day of February) */
    private function days(): array
    {
        $formatter = new \IntlDateFormatter($this->translator->getLocale(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, 'd MMMM');
        $days = [];
        for ($date = new \DateTimeImmutable('2024-01-01 UTC'); '2025' !== $date->format('Y'); $date = $date->modify('+1 day')) {
            $days[(string) $formatter->format($date)] = $date->format('m-d');
        }

        return $days;
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans('settings.'.$key, $parameters, 'company');
    }
}
