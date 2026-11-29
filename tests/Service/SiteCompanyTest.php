<?php

namespace Base\Company\Tests\Service;

use Base\Company\Service\SiteCompany;
use Base\Service\ReadSettings;
use Omnistate\Exception\UnavailableException;
use Omnistate\Model\Address;
use Omnistate\Model\Company;
use Omnistate\Model\CompanyStatus;
use Omnistate\Model\Establishment;
use Omnistate\Model\LegalForm;
use Omnistate\Omnistate;
use Omnistate\Registry\CompanyRegistryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The site's company with omnisense/omnistate: its identity read from the
 * register by the SIREN of the settings, kept (the register asked once), and
 * a register that does not answer giving no identity rather than an error.
 */
final class SiteCompanyTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Omnistate::class)) {
            self::markTestSkipped('Needs omnisense/omnistate (a suggest).');
        }
    }

    public function testTheIdentityComesFromTheRegisterAndIsKept(): void
    {
        $register = self::register(static fn (string $siren): Company => new Company(
            identifier: $siren,
            name: 'SCI DES TILLEULS',
            status: CompanyStatus::ACTIVE,
            country: 'FR',
            source: 'fake',
            legalName: 'SCI DES TILLEULS',
            legalForm: new LegalForm('6540', 'Société civile immobilière'),
            createdOn: new \DateTimeImmutable('2025-02-14'),
            headOffice: new Establishment($siren.'00012', true, CompanyStatus::ACTIVE, new Address('12 RUE DES TILLEULS', '67100', 'STRASBOURG')),
        ));
        $company = new SiteCompany(self::settings('552 032 534'), new ArrayAdapter(), new Omnistate([$register]));

        $identity = $company->identity();

        self::assertTrue($company->hasRegisters());
        self::assertSame('552032534', $identity?->siren);
        self::assertSame('SCI DES TILLEULS', $identity->legalName);
        self::assertSame('Société civile immobilière', $identity->legalForm);
        self::assertSame('12 RUE DES TILLEULS 67100 STRASBOURG', $identity->headOffice);
        self::assertSame('2025-02-14', $identity->createdOn?->format('Y-m-d'));

        $company->identity();
        self::assertSame(1, $register->calls, 'kept: the register asked once');
    }

    public function testARegisterThatDoesNotAnswerGivesNoIdentity(): void
    {
        $register = self::register(static fn (): never => throw new UnavailableException('timeout'));
        $company = new SiteCompany(self::settings('552032534'), new ArrayAdapter(), new Omnistate([$register]));

        self::assertNull($company->identity());
        self::assertSame('552032534', $company->siren(), 'the SIREN still');
    }

    public function testNoSirenNoQuestion(): void
    {
        $register = self::register(static fn (): never => throw new \LogicException('not asked'));
        $company = new SiteCompany(self::settings(null), new ArrayAdapter(), new Omnistate([$register]));

        self::assertNull($company->identity());
        self::assertSame(0, $register->calls);
    }

    private static function settings(?string $siren): ReadSettings
    {
        return new ReadSettings(static fn (string $path): ?string => 'company.siren' === $path ? $siren : null);
    }

    private static function register(\Closure $answer): CompanyRegistryInterface
    {
        return new class($answer) implements CompanyRegistryInterface {
            public int $calls = 0;

            public function __construct(private readonly \Closure $answer)
            {
            }

            public function name(): string { return 'fake'; }
            public function supports(string $identifier): bool { return 1 === preg_match('/^\d{9}$/', $identifier); }
            public function company(string $identifier): ?Company { ++$this->calls; return ($this->answer)($identifier); }
            public function search(string $query, int $limit = 10): array { return []; }
        };
    }
}
