<?php

namespace Base\Company\Tests\Service;

use Base\Company\Entity\Deadline;
use Base\Company\Service\FilingCheck;
use Base\Company\Service\SiteCompany;
use Base\Company\Tests\InMemoryPersistence;
use Base\Service\ReadSettings;
use Omnistate\Exception\UnavailableException;
use Omnistate\Model\Filing;
use Omnistate\Model\Period;
use Omnistate\Model\SignIn;
use Omnistate\Model\SignInChallenge;
use Omnistate\Registry\FilingStatusInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The computed deadlines checked against a fake tax account: what it shows filed or paid marked done for its date,
 * the rest left, the rows typed by hand untouched; an unreadable account marks nothing.
 */
final class FilingCheckTest extends TestCase
{
    /** @var array<class-string, list<object>> */
    private array $records = [];
    /** @var list<Filing>|null null: the account unreadable */
    private ?array $answer = [];
    private ?string $asked = null;
    private InMemoryPersistence $persistence;

    protected function setUp(): void
    {
        if (!interface_exists(FilingStatusInterface::class)) {
            self::markTestSkipped('Needs omnisense/omnistate 1.2 (its filing registers).');
        }
        $this->persistence = new InMemoryPersistence($this->records);
    }

    public function testWhatTheAccountShowsFiledOrPaidIsMarkedDone(): void
    {
        $return = $this->row('fr.2065', '2025-09-01/2026-08-31', '2026-12-01');
        $vat = $this->row('fr.vat.ca12.instalment.12', '2026-09-01/2027-08-31', '2026-12-21');
        $cfe = $this->row('fr.cfe', '2026', '2026-12-15');
        $hand = new Deadline('Assurance', new \DateTimeImmutable('2026-12-20'));
        $this->persistence->persist($hand);
        $this->answer = [
            new Filing('fr.2065', Period::between(new \DateTimeImmutable('2025-09-01'), new \DateTimeImmutable('2026-08-31')), 'france', new \DateTimeImmutable('2026-11-30')),
            new Filing('fr.vat.ca12.instalment.12', Period::between(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31')), 'france', new \DateTimeImmutable('2026-11-27')),
            new Filing('fr.cfe', Period::year(2025), 'france', null, new \DateTimeImmutable('2025-11-08')), // last year's: no row of this one
        ];

        $marked = $this->check()->check(new SignInChallenge('s', 'data:image/png;base64,AAAA'), new SignIn('a', 'b', 'c'), new \DateTimeImmutable('2026-12-01'));

        self::assertSame([$return, $vat], $marked);
        self::assertTrue($return->isDone(new \DateTimeImmutable('2026-12-01')));
        self::assertTrue($vat->isDone(new \DateTimeImmutable('2026-12-01')));
        self::assertFalse($cfe->isDone(new \DateTimeImmutable('2026-12-01')), 'this year\'s CFE not paid yet');
        self::assertNull($hand->getDoneFor());
        self::assertSame('552032534', $this->asked);
    }

    public function testAnUnreadableAccountMarksNothing(): void
    {
        $row = $this->row('fr.2065', '2025-09-01/2026-08-31', '2026-12-01');
        $this->answer = null;
        try {
            $this->check()->check(new SignInChallenge('s', null), new SignIn('a', 'b', null), new \DateTimeImmutable('2026-12-01'));
            self::fail('unreadable');
        } catch (UnavailableException) {
        }
        self::assertNull($row->getDoneFor());
    }

    public function testWithoutARegisterNoCheck(): void
    {
        $settings = new ReadSettings(static fn (string $path) => 'company.siren' === $path ? '552032534' : null);
        self::assertFalse((new FilingCheck(new SiteCompany($settings, new ArrayAdapter()), $this->persistence, $this->persistence))->isAvailable());
    }

    private function row(string $code, string $period, string $due): Deadline
    {
        $row = (new Deadline($code, new \DateTimeImmutable($due), '552032534'))->setYearly(false)->setObligationKey('france|'.$code.'|'.$period);
        $this->persistence->persist($row);

        return $row;
    }

    private function check(): FilingCheck
    {
        $settings = new ReadSettings(static fn (string $path) => 'company.siren' === $path ? '552 032 534' : null);
        $account = new class($this) implements FilingStatusInterface {
            public function __construct(private readonly FilingCheckTest $test)
            {
            }

            public function name(): string
            {
                return 'france';
            }

            public function countries(): array
            {
                return ['FR'];
            }

            public function challenge(): SignInChallenge
            {
                return new SignInChallenge('s', null);
            }

            public function signIn(SignInChallenge $challenge, #[\SensitiveParameter] SignIn $signIn): string
            {
                return 'session';
            }

            public function filings(#[\SensitiveParameter] string $session, string $company, Period $within): array
            {
                return $this->test->answer($company);
            }
        };
        $check = new FilingCheck(new SiteCompany($settings, new ArrayAdapter()), $this->persistence, $this->persistence, $account);
        self::assertTrue($check->isAvailable());

        return $check;
    }

    /** @return list<Filing> */
    public function answer(string $company): array
    {
        $this->asked = $company;

        return $this->answer ?? throw new UnavailableException('impots.gouv.fr answered a page that does not read as expected.');
    }
}
