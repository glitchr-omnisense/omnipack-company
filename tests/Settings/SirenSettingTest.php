<?php

namespace Base\Company\Tests\Settings;

use Base\Company\Form\SirenType;
use Base\Company\Service\SiteCompany;
use Base\Company\Settings\CompanySettingsSection;
use Base\Company\Siren;
use Base\Service\ReadSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * The SIREN on the settings page: the section declares company.siren as a
 * SirenType; typed with spaces it is stored as its nine digits, a wrong key
 * or a wrong length is refused, empty is no SIREN. SiteCompany reads it
 * back - and without omnistate, gives no register identity.
 */
final class SirenSettingTest extends TestCase
{
    public function testTheSectionPutsTheSirenOnTheSettingsPage(): void
    {
        $section = new CompanySettingsSection(new IdentityTranslator());
        $fields = $section->getFields();

        self::assertSame(CompanySettingsSection::SETTINGS, $section->getPage());
        self::assertSame(['company.siren'], array_keys($fields));
        self::assertSame(SirenType::class, $fields['company.siren']['form_type']);
        self::assertFalse($fields['company.siren']['required']);
    }

    /** @return iterable<string, array{string, ?string, bool}> typed, stored, accepted */
    public static function typed(): iterable
    {
        yield 'with spaces' => ['552 032 534', '552032534', true];
        yield 'with dots' => ['732.829.320', '732829320', true];
        yield 'digits' => ['552032534', '552032534', true];
        yield 'empty' => ['', null, true];
        yield 'la poste' => ['356 000 000', '356000000', true];
        yield 'wrong key' => ['552 032 535', '552032535', false];
        yield 'eight digits' => ['55203253', '55203253', false];
        yield 'letters' => ['RCS Strasbourg', 'RCS Strasbourg', false];
    }

    #[DataProvider('typed')]
    public function testTheFieldStoresTheDigitsAndChecksTheKey(string $typed, ?string $stored, bool $accepted): void
    {
        $form = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory()
            ->create(SirenType::class);

        $form->submit($typed);

        self::assertSame($stored, $form->getData());
        self::assertSame($accepted, $form->isValid(), (string) $form->getErrors(true));
        if (!$accepted) {
            self::assertSame('company.siren.invalid', $form->getErrors()[0]->getMessageTemplate());
        }
    }

    public function testAStoredSirenIsShownInGroupsOfThree(): void
    {
        $form = Forms::createFormFactory()->create(SirenType::class, '552032534');

        self::assertSame('552 032 534', $form->getViewData());
    }

    public function testTheSiteCompanyReadsTheSetting(): void
    {
        $stored = '552032534';
        $company = new SiteCompany(new ReadSettings(static function (string $path) use (&$stored): ?string {
            return 'company.siren' === $path ? $stored : null;
        }), new ArrayAdapter());

        self::assertSame('552032534', $company->siren());
        self::assertFalse($company->hasRegisters(), 'no omnistate given');
        self::assertNull($company->identity());

        $stored = '552 032 535';
        self::assertNull($company->siren(), 'a stored value that is not a SIREN is none');
        $stored = null;
        self::assertNull($company->siren());
    }

    public function testTheKey(): void
    {
        self::assertTrue(Siren::isValid('552032534'));
        self::assertTrue(Siren::isValid('732 829 320'));
        self::assertFalse(Siren::isValid('732829321'));
        self::assertSame('732 829 320', Siren::format('732829320'));
        self::assertSame('FR44732829320', Siren::toVatNumber('732 829 320'), 'Glitch Art\'s, as VIES knows it');
        self::assertNull(Siren::toVatNumber('9018'));
    }
}
