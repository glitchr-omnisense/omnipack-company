<?php

namespace Base\Company\Service;

use Base\Service\SettingBagInterface;
use Omnistate\Model\LegalForm;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Model\VatRegime;
use Omnistate\Omnistate;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The site's company's legal and tax obligations, computed by
 * omnisense/omnistate's obligation registers (omnistate/france) from its
 * profile: the legal form and the creation date the registers give for its
 * SIREN, and what the settings page says - the tax regime (empty: the
 * legal form's default), the VAT regime, the financial year's closing day,
 * whether it has employees and owns real property, and the register's own
 * options (company.options.*). The registers' texts are asked in the site's
 * language (framework.default_locale), English where a register lacks it.
 *
 * Nothing here is required: without omnistate's obligations, without a
 * SIREN, without the registers' identity, or for a profile no register
 * supports, there is no query and no obligation - never an error.
 */
class CompanyObligations
{
    public const TAX_REGIME = 'company.tax_regime';
    public const VAT_REGIME = 'company.vat_regime';
    public const CLOSING = 'company.closing';
    public const HAS_EMPLOYEES = 'company.has_employees';
    public const OWNS_PROPERTY = 'company.owns_property';
    /** The register's own options, by their key: company.options.<key>. */
    public const OPTIONS = 'company.options.';

    /**
     * The options each obligation register reads beyond the profile - by its name(), each option by the register's
     * own key: its type (bool, int, number: an amount in euros), a whole number's bounds, and `unknown` where a "no"
     * is not the same answer as none given. The settings page offers
     * those of the registers installed (offeredOptions()), stored at company.options.<key>; an option left empty is
     * not given, and the register says in an obligation's condition what it then assumes.
     */
    public const REGISTER_OPTIONS = [
        'france' => [
            'unfurnished_homes_only' => ['type' => 'bool'],
            'approval_months' => ['type' => 'int', 'min' => 1, 'max' => 12],
            'turnover' => ['type' => 'number'],
            'corporate_tax' => ['type' => 'number'],
            'vat_last_year' => ['type' => 'number'],
            'cfe_last_year' => ['type' => 'number'],
            'cvae_last_year' => ['type' => 'number'],
            'vat_due_day' => ['type' => 'int', 'min' => 15, 'max' => 24],
            'headcount' => ['type' => 'int', 'min' => 0],
            'capital_income' => ['type' => 'bool', 'unknown' => true],
            'capital_income_month' => ['type' => 'int', 'min' => 1, 'max' => 12],
        ],
    ];

    /** How far ahead the obligations are asked. */
    public const AHEAD = '+12 months';

    private ?string $failure = null;

    public function __construct(
        private readonly SiteCompany $company,
        private readonly SettingBagInterface $settings,
        private readonly ?Omnistate $omnistate = null,
        private readonly ?LoggerInterface $logger = null,
        /** The language the registers' texts are asked in: the site's (framework.default_locale). */
        #[Autowire('%kernel.default_locale%')] private readonly ?string $locale = null,
    ) {
    }

    /** Whether obligations can be computed here: an omnistate with obligation registers (omnisense/omnistate 1.1). */
    public function isAvailable(): bool
    {
        return null !== $this->omnistate && method_exists($this->omnistate, 'obligations') && class_exists(ObligationQuery::class)
            && [] !== $this->omnistate->obligationRegistries();
    }

    /**
     * The query for the obligations due from $today to twelve months later;
     * null when one is missing: omnistate's obligations, the SIREN, the
     * register's legal form or creation date (unavailable() says which).
     */
    public function query(?\DateTimeImmutable $today = null): ?ObligationQuery
    {
        $this->failure = null;
        if (!$this->isAvailable()) {
            return $this->fail('no obligation register installed');
        }
        if (null === $siren = $this->company->siren()) {
            return $this->fail('no SIREN on the settings page');
        }
        $identity = $this->company->identity($siren);
        if (null === $identity?->legalFormCode || null === $identity->createdOn) {
            return $this->fail('the registers gave no legal form or creation date for '.$siren);
        }
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $options = [];
        foreach ($this->offeredOptions() as $key => $option) {
            $value = $this->settings->getScalar(self::OPTIONS.$key);
            if (null === $value || '' === $value || (\is_string($value) && !is_numeric($value) && 'bool' !== $option['type'])) {
                continue;
            }
            $options[$key] = match ($option['type']) {
                'bool' => self::flag($value),
                'int' => (int) $value,
                default => (float) $value,
            };
        }

        try {
            $arguments = [
                'legalForm' => new LegalForm($identity->legalFormCode),
                'createdOn' => $identity->createdOn,
                'within' => Period::between($today, $today->modify(self::AHEAD)),
                'closing' => $this->closing(),
                'taxRegime' => TaxRegime::tryFrom((string) $this->settings->getScalar(self::TAX_REGIME)),
                'vatRegime' => VatRegime::tryFrom((string) $this->settings->getScalar(self::VAT_REGIME)) ?? VatRegime::NONE,
                'hasEmployees' => self::flag($this->settings->getScalar(self::HAS_EMPLOYEES)),
                'ownsProperty' => self::flag($this->settings->getScalar(self::OWNS_PROPERTY)),
                'options' => $options,
            ];
            if (property_exists(ObligationQuery::class, 'locale')) {
                $arguments['locale'] = $this->locale(); // omnisense/omnistate from the obligations' locale on
            }

            return new ObligationQuery(...$arguments);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * The obligations due within the next twelve months, earliest first;
     * null when they cannot be computed: no query, no register supporting the
     * profile, a register failing (unavailable() says why).
     *
     * @return list<\Omnistate\Model\Obligation>|null
     */
    public function upcoming(?\DateTimeImmutable $today = null): ?array
    {
        if (null === $query = $this->query($today)) {
            return null;
        }
        try {
            return $this->omnistate->obligations($query);
        } catch (\Throwable $e) {
            $this->logger?->warning('The obligations of the company could not be computed: {message}', ['message' => $e->getMessage()]);

            return $this->fail($e->getMessage());
        }
    }

    /**
     * The options of the obligation registers installed (REGISTER_OPTIONS), by their key; none without omnistate's
     * obligations.
     *
     * @return array<string, array{type: string, min?: int, max?: int}>
     */
    public function offeredOptions(): array
    {
        if (!$this->isAvailable()) {
            return [];
        }
        $options = [];
        foreach (self::REGISTER_OPTIONS as $register => $own) {
            if (null !== $this->omnistate->obligationRegistry($register)) {
                $options += $own;
            }
        }

        return $options;
    }

    /** Why the last query() or upcoming() gave nothing; null when it gave something. */
    public function unavailable(): ?string
    {
        return $this->failure;
    }

    /** The financial year's closing day, "MM-DD": the setting, else 31 December. */
    public function closing(): string
    {
        $closing = (string) $this->settings->getScalar(self::CLOSING);

        return 1 === preg_match('/^(\d{2})-(\d{2})$/', $closing, $m) && checkdate((int) $m[1], (int) $m[2], 2024) ? $closing : '12-31';
    }

    /** The site's language as BCP 47 ("fr_FR" → "fr-FR"); English when none is configured. */
    public function locale(): string
    {
        return str_replace('_', '-', trim((string) $this->locale)) ?: 'en';
    }

    private function fail(string $reason): null
    {
        $this->failure = $reason;

        return null;
    }

    /** @internal the yes of a stored switch, however it was stored */
    public static function flag(mixed $value): bool
    {
        return true === $value || (\is_scalar($value) && \in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true));
    }
}
