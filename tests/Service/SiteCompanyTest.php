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
            legalForm: new LegalForm('6540', 'Société civile immobilière', 'SCI'),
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
        self::assertSame(['6540', 'SCI', '12 RUE DES TILLEULS', '67100', 'STRASBOURG'], [$identity->legalFormCode, $identity->legalFormShort, $identity->street, $identity->postcode, $identity->city]);
        self::assertNotNull($identity->readAt);

        $company->identity();
        self::assertSame(1, $register->calls, 'kept: the register asked once');
    }

    public function testTheLastGoodAnswerIsServedWhileTheRegisterDoesNotAnswer(): void
    {
        $down = false;
        $register = self::register(static function (string $siren) use (&$down): Company {
            if ($down) {
                throw new UnavailableException('timeout');
            }

            return new Company($siren, 'GLITCH ART', CompanyStatus::ACTIVE, 'FR', 'fake', legalName: 'GLITCH ART', legalForm: new LegalForm('5499', 'Société à responsabilité limitée', 'SARL'));
        });
        $cache = new ArrayAdapter();
        $company = new SiteCompany(self::settings('732829320'), $cache, new Omnistate([$register]));
        self::assertSame('GLITCH ART', $company->identity()?->legalName);

        $down = true;
        $cache->delete('company.identity.v3.732829320'); // the day's answer gone: the register asked again, and silent
        $identity = $company->identity();

        self::assertSame('GLITCH ART', $identity?->legalName, 'the last good answer, not nothing');
        self::assertSame('SARL', $identity->legalFormShort);
        self::assertSame(2, $register->calls);
        self::assertSame('GLITCH ART', SiteCompany::remembered($cache, '732 829 320')?->legalName, 'read from the cache alone');
        self::assertSame(2, $register->calls, 'the register not asked');
        self::assertNull(SiteCompany::remembered(new ArrayAdapter(), '732829320'));
    }

    public function testARegisterThatNeverAnsweredGivesNoIdentity(): void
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
