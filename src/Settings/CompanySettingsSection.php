<?php

namespace Base\Company\Settings;

use Base\Admin\Settings\SettingsSectionInterface;
use Base\Company\Form\SirenType;
use Base\Company\Service\CompanyObligations;
use Base\Company\Service\SiteCompany;
use Base\Field\Type\BooleanType;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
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
 * the options of the obligation registers installed, by their own keys
 * (CompanyObligations::REGISTER_OPTIONS: omnistate/france's lets unfurnished
 * homes only, the statutes' time to approve the accounts, last year's
 * turnover, corporate tax, VAT, CFE and CVAE, the VAT day, the headcount).
 * After omnipack/admin's business section (90).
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
        ] + $this->options($choice);
    }

    /**
     * The fields of the options the registers installed read (CompanyObligations::offeredOptions()), by the register's
     * own key: a switch, or yes, no and unknown, a choice for a whole number between bounds, a whole number, an amount in euros. Labels and
     * helps settings.option.<key>, settings.option.<key>_help (the help says which year a figure is of).
     *
     * @return array<string, array<string, mixed>>
     */
    private function options(\Closure $choice): array
    {
        $fields = [];
        foreach ($this->obligations->offeredOptions() as $key => $option) {
            $base = ['required' => false, 'label' => $this->trans('option.'.$key), 'help' => $this->trans('option.'.$key.'_help')];
            $fields[CompanyObligations::OPTIONS.$key] = match (true) {
                'bool' === $option['type'] && ($option['unknown'] ?? false) => $base + [
                    'choice_value' => static fn (mixed $value): ?string => null === $value || '' === $value ? null : (CompanyObligations::flag($value) ? '1' : '0'),
                ] + $choice([$this->trans('yes') => true, $this->trans('no') => false], $this->trans('option.'.$key.'.unset')),
                'bool' === $option['type'] => ['form_type' => BooleanType::class] + $base,
                'int' === $option['type'] && isset($option['min'], $option['max']) => $base + $choice($this->range($key, $option['min'], $option['max']), $this->trans('option.'.$key.'.unset')),
                'int' === $option['type'] => ['form_type' => IntegerType::class, 'attr' => ['min' => $option['min'] ?? null], 'constraints' => [new PositiveOrZero()]] + $base,
                default => ['form_type' => NumberType::class, 'scale' => 2, 'html5' => true, 'attr' => ['min' => 0, 'step' => '0.01'], 'constraints' => [new PositiveOrZero()]] + $base,
            };
        }

        return $fields;
    }

    /** @return array<string, string> "6 mois après la clôture" => "6": each whole number of an option's bounds, labelled settings.option.<key>.choice */
    private function range(string $key, int $min, int $max): array
    {
        $choices = [];
        foreach (range($min, $max) as $n) {
            $label = $this->trans('option.'.$key.'.choice', ['count' => $n]);
            $choices[isset($choices[$label]) ? $label.' ('.$n.')' : $label] = (string) $n;
        }

        return $choices;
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
