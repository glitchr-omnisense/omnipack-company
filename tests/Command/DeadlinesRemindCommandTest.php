<?php

namespace Base\Company\Tests\Command;

use Base\Company\Command\DeadlinesRemindCommand;
use Base\Company\Entity\Deadline;
use Base\Company\Service\DeadlineReminders;
use Base\Company\Service\SiteCompany;
use Base\Company\Tests\InMemoryPersistence;
use Base\Database\Repository\Entities;
use Base\Service\ReadSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * company:deadlines:remind as the daily cron runs it - whatever is due in one
 * e-mail to each administrator, with the months around today: the administrators
 * (the accounts reaching ROLE_ADMIN, not the members) e-mailed when a
 * deadline is 30, 7 and 1 days away, once per step - run twice the same
 * day, nothing more -, a day missed caught up by one e-mail, nothing for
 * an occurrence marked done.
 */
final class DeadlinesRemindCommandTest extends TestCase
{
    /** @var array<class-string, list<object>> */
    private array $records = [];
    /** @var list<Email> */
    private array $sent = [];
    private InMemoryPersistence $persistence;
    private CommandTester $command;

    protected function setUp(): void
    {
        $users = [
            self::user(['ROLE_SUPERADMIN'], 'marco@example.test'),
            self::user(['ROLE_ADMIN'], 'gestion@example.test'),
            self::user(['ROLE_USER'], 'locataire@example.test'),
        ];
        $id = 0;
        $this->persistence = new InMemoryPersistence($this->records, static function (object $entity) use (&$id): void {
            if ($entity instanceof Deadline && null === $entity->getId()) {
                (new \ReflectionProperty(Deadline::class, 'id'))->setValue($entity, ++$id);
            }
        }, ['App\\Entity\\User' => self::users($users)]);

        $mailer = new class($this->sent) implements MailerInterface {
            public function __construct(private array &$sent)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };
        $settings = new ReadSettings(static fn (string $path): ?string => match ($path) {
            'company.siren' => '552032534',
            'base.settings.mail' => 'contact@example.test',
            default => null,
        });
        $reminders = new DeadlineReminders(
            $this->persistence,
            $this->persistence,
            $mailer,
            new IdentityTranslator(),
            new RoleHierarchy(['ROLE_SUPERADMIN' => ['ROLE_ADMIN'], 'ROLE_ADMIN' => ['ROLE_USER']]),
            new SiteCompany($settings, new ArrayAdapter()),
            [30, 7, 1],
            'ROLE_ADMIN',
            $settings,
        );
        $this->command = new CommandTester(new DeadlinesRemindCommand($reminders));
    }

    public function testTheAdministratorsAreRemindedOncePerStep(): void
    {
        $tax = new Deadline('Taxe foncière', new \DateTimeImmutable('2026-10-15'));
        $this->persistence->persist($tax);
        $this->persistence->persist(new Deadline('Assemblée générale', new \DateTimeImmutable('2027-06-30')));

        $this->runOn('2026-09-10'); // 35 days before: nothing yet
        self::assertCount(0, $this->sent);

        $this->runOn('2026-09-15'); // 30 days before
        self::assertSame(['marco@example.test', 'gestion@example.test'], $this->recipients(), 'the administrators, not the tenant');
        self::assertSame('contact@example.test', $this->sent[0]->getFrom()[0]->getAddress(), 'from omnibase\'s mail sender');
        self::assertSame($tax, $this->sent[0]->getContext()['items'][0]['deadline'], 'about the deadline');
        self::assertSame(30, $this->sent[0]->getContext()['items'][0]['left']);
        self::assertNull($this->sent[0]->getContext()['items'][0]['siren'], 'the site\'s own company: no SIREN shown');
        self::assertSame('2026-10-15', $tax->getRemindedFor()?->format('Y-m-d'));
        self::assertSame(30, $tax->getRemindedDays());

        $this->runOn('2026-09-15'); // the cron run again the same day
        self::assertCount(2, $this->sent, 'sent once');

        $this->runOn('2026-09-20'); // between two steps
        self::assertCount(2, $this->sent);

        $this->runOn('2026-10-08'); // 7 days before
        self::assertCount(4, $this->sent);
        self::assertSame(7, $tax->getRemindedDays());
    }

    public function testADayMissedIsCaughtUpByOneEmail(): void
    {
        $this->persistence->persist(new Deadline('CFE', new \DateTimeImmutable('2026-12-15')));

        $this->runOn('2026-12-14'); // the 30 and 7 days runs missed: the closest step only
        self::assertCount(2, $this->sent);

        $this->runOn('2026-12-14');
        self::assertCount(2, $this->sent);
    }

    public function testNothingForAnOccurrenceMarkedDone(): void
    {
        $one = (new Deadline('Renouvellement de l\'assurance', new \DateTimeImmutable('2026-10-15')))->setYearly(false);
        $one->markDone(new \DateTimeImmutable('2026-09-01'));
        $this->persistence->persist($one);

        $this->runOn('2026-10-14');
        self::assertCount(0, $this->sent);
    }

    public function testAYearlyDeadlineIsRemindedAgainTheNextYear(): void
    {
        $meeting = new Deadline('Assemblée générale', new \DateTimeImmutable('2026-06-30'));
        $this->persistence->persist($meeting);

        $this->runOn('2026-06-29');
        self::assertCount(2, $this->sent);

        $this->runOn('2027-06-29');
        self::assertCount(4, $this->sent, 'another occurrence, its own reminders');
    }

    public function testAnOverdueDeadlineIsMailedOnceTheDayAfter(): void
    {
        $return = (new Deadline('Déclaration 2065', new \DateTimeImmutable('2026-11-30')))->setYearly(false);
        $this->persistence->persist($return);

        $this->runOn('2026-11-30'); // on the day: the 1-day step
        self::assertCount(2, $this->sent);

        $this->runOn('2026-12-01'); // the day after, not done: overdue, once
        self::assertCount(4, $this->sent);
        self::assertSame('reminder.subject_overdue', $this->sent[2]->getSubject());
        self::assertSame(-1, $this->sent[2]->getContext()['items'][0]['left']);
        self::assertSame(-1, $return->getRemindedDays());

        $this->runOn('2026-12-01');
        $this->runOn('2026-12-02');
        $this->runOn('2026-12-20');
        self::assertCount(4, $this->sent, 'no daily nagging');
    }

    public function testADeadlineLongOverdueBeforeTheTaskRanIsNotMailed(): void
    {
        $this->persistence->persist((new Deadline('Déclaration oubliée', new \DateTimeImmutable('2026-06-30')))->setYearly(false));
        $late = (new Deadline('Déclaration manquée', new \DateTimeImmutable('2026-11-25')))->setYearly(false);
        $this->persistence->persist($late);

        $this->runOn('2026-12-01');

        self::assertCount(2, $this->sent, 'the one missed by days caught up, not the one past for months');
        self::assertSame($late, $this->sent[0]->getContext()['items'][0]['deadline']);
    }

    public function testADeadlineWithAnOnlineDateIsRemindedTowardBothDates(): void
    {
        $return = (new Deadline('2072', new \DateTimeImmutable('2027-05-04')))->setYearly(false)->setOnlineDueOn(new \DateTimeImmutable('2027-05-19'));
        $this->persistence->persist($return);
        $sent = fn (): array => array_map(static fn ($email) => [$email->getContext()['items'][0]['kind'], $email->getContext()['items'][0]['left'], $email->getSubject()], array_values(array_filter($this->sent, static fn ($email, $i) => 0 === $i % 2, \ARRAY_FILTER_USE_BOTH)));

        foreach (['2027-04-04', '2027-04-27', '2027-05-03', '2027-05-04', '2027-05-05', '2027-05-10', '2027-05-12', '2027-05-12', '2027-05-18', '2027-05-19', '2027-05-20', '2027-05-21'] as $day) {
            $this->runOn($day);
        }

        self::assertSame([
            ['paper', 30, 'reminder.subject'], ['paper', 7, 'reminder.subject'], ['paper', 1, 'reminder.subject'],
            ['online', 7, 'reminder.subject_online'], ['online', 1, 'reminder.subject_online'],
            ['online', -1, 'reminder.subject_overdue'],
        ], $sent(), 'the paper round, the online round for the steps after the paper date (not its 30 days), one overdue e-mail the day after the online date');
        self::assertEquals(new \DateTimeImmutable('2027-05-04'), $this->sent[6]->getContext()['items'][0]['other'], 'the online reminder shows the paper date');
        self::assertEquals(new \DateTimeImmutable('2027-05-19'), $this->sent[0]->getContext()['items'][0]['other'], 'the paper reminder shows the online date');

        self::assertTrue($return->isPaperPast(new \DateTimeImmutable('2027-05-10')));
        self::assertFalse($return->isOverdue(new \DateTimeImmutable('2027-05-19')), 'overdue only after the online date');
        self::assertTrue($return->isOverdue(new \DateTimeImmutable('2027-05-20')));
    }

    public function testEverythingDueGoesOutInOneEmailWithTheMonthsAround(): void
    {
        $this->persistence->persist(new Deadline('Cotisation foncière des entreprises (CFE) 2026 : paiement du solde', new \DateTimeImmutable('2026-12-15')));
        $this->persistence->persist((new Deadline('Acompte d\'impôt sur les sociétés 1 sur 4 (relevé d\'acompte n° 2571)', new \DateTimeImmutable('2026-12-15')))->setYearly(false));
        $late = (new Deadline('Déclaration annuelle de TVA (CA12)', new \DateTimeImmutable('2026-11-30')))->setYearly(false);
        $this->persistence->persist($late);
        $this->persistence->persist(new Deadline('Assemblée générale', new \DateTimeImmutable('2027-06-30')));

        $this->runOn('2026-12-01');

        self::assertSame(['marco@example.test', 'gestion@example.test'], $this->recipients(), 'one e-mail for each administrator');
        $context = $this->sent[0]->getContext();
        self::assertSame([$late, -1], [$context['items'][0]['deadline'], $context['items'][0]['left']], 'the overdue one first');
        self::assertSame(['Déclaration annuelle de TVA', 'Cotisation foncière des entreprises 2026 : paiement du solde', 'Acompte d\'impôt sur les sociétés 1 sur 4'], array_column($context['items'], 'title'), 'the most urgent first (the same day: as found), the references in brackets left out');
        self::assertSame('reminder.subject_many', $this->sent[0]->getSubject());
        self::assertSame(['2026-11', '2026-12', '2027-01'], array_map(static fn (array $month): string => $month['month']->format('Y-m'), $context['months']), 'the previous, current and next months');
        self::assertSame([['2026-11-30', 'late']], array_map(static fn (array $entry): array => [$entry['date']->format('Y-m-d'), $entry['state']], $context['months'][0]['entries']));
        self::assertSame(['due', 'due'], array_column($context['months'][1]['entries'], 'state'));
        $days = array_merge(...$context['months'][1]['weeks']);
        self::assertSame('2026-11-30', $days[0]['date']->format('Y-m-d'), 'the weeks begin on Monday');
        self::assertSame(['due'], array_values(array_unique(array_filter(array_column(array_filter($days, static fn (array $day): bool => '2026-12-15' === $day['date']->format('Y-m-d')), 'state')))));
        self::assertCount(1, array_filter($days, static fn (array $day): bool => $day['today']));
        self::assertSame([], $context['months'][2]['entries'], 'the meeting of June is not in the months shown');
        self::assertSame([true], array_column($context['months'][0]['entries'], 'listed'), 'in the list above: only marked on the calendar');
        self::assertSame((new IdentityTranslator())->getLocale(), $context['locale'], 'the dates in the translator\'s language');

        $this->runOn('2026-12-01');
        self::assertCount(2, $this->sent, 'each reminder remembered: nothing more the same day');
    }

    public function testTheEmailNamesTheSite(): void
    {
        $settings = new ReadSettings(static fn (string $path): ?string => match ($path) {
            'base.settings.title' => 'Atelier Exemple',
            'base.settings.logo' => '00000000-0000-4000-8000-000000000001',
            'base.settings.mail' => 'support@example.test',
            default => null,
        });
        $sent = [];
        $mailer = new class($sent) implements MailerInterface {
            public function __construct(private array &$sent)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };
        $reminders = new DeadlineReminders($this->persistence, $this->persistence, $mailer, new IdentityTranslator(), new RoleHierarchy(['ROLE_SUPERADMIN' => ['ROLE_ADMIN']]), new SiteCompany($settings, new ArrayAdapter()), [30, 7, 1], 'ROLE_ADMIN', $settings);
        $this->persistence->persist(new Deadline('Taxe foncière', new \DateTimeImmutable('2026-10-15')));

        $reminders->remind(new \DateTimeImmutable('2026-10-14'));

        self::assertSame('[Atelier Exemple] reminder.subject', $sent[0]->getSubject(), 'the site in the subject');
        self::assertSame('Atelier Exemple', $sent[0]->getFrom()[0]->getName(), 'the sender named after the site');
        self::assertSame(['name' => 'Atelier Exemple', 'logo' => '00000000-0000-4000-8000-000000000001'], $sent[0]->getContext()['site']);
    }

    public function testTodayIsTheSitesDayNotPhps(): void
    {
        foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago', 'Europe/Paris'] as $zone) {
            $today = DeadlinesRemindCommand::today($zone);
            self::assertSame((new \DateTimeImmutable('now', new \DateTimeZone($zone)))->format('Y-m-d'), $today->format('Y-m-d'), $zone);
            self::assertSame('00:00:00', $today->format('H:i:s'));
            self::assertSame(date_default_timezone_get(), $today->getTimezone()->getName(), 'a day of PHP\'s zone, as the deadlines\' are');
        }
        self::assertSame(DeadlinesRemindCommand::today('Europe/Paris')->format('Y-m-d'), DeadlinesRemindCommand::today('Not/AZone')->format('Y-m-d'), 'an unknown zone read as Paris');
    }

    public function testADryRunSendsAndRemembersNothing(): void
    {
        $tax = new Deadline('Taxe foncière', new \DateTimeImmutable('2026-10-15'));
        $this->persistence->persist($tax);

        $this->command->execute(['--date' => '2026-10-14', '--dry-run' => true]);
        self::assertStringContainsString('Taxe foncière', $this->command->getDisplay());
        self::assertCount(0, $this->sent);
        self::assertNull($tax->getRemindedFor());
    }

    private function runOn(string $today): void
    {
        self::assertSame(0, $this->command->execute(['--date' => $today]));
    }

    /** @return list<string> */
    private function recipients(): array
    {
        return array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $this->sent);
    }

    /** @param list<string> $roles */
    private static function user(array $roles, string $email): object
    {
        return new class($roles, $email) {
            public function __construct(private array $roles, private string $email)
            {
            }

            public function getRoles(): array { return $this->roles; }
            public function getEmail(): string { return $this->email; }
        };
    }

    /** The site's accounts, whatever the criteria: the service sorts them by role itself. */
    private static function users(array $users): Entities
    {
        return new class($users) implements Entities {
            public function __construct(private array $users)
            {
            }

            public function find($id): ?object { return null; }
            public function findAll(): array { return $this->users; }
            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array { return $this->users; }
            public function findOneBy(array $criteria, ?array $orderBy = null): ?object { return $this->users[0] ?? null; }
            public function count(array $criteria = []): int { return \count($this->users); }
            public function persist($entity, bool $flush = false): void {}
            public function remove($entity, bool $flush = false): void {}
            public function flush(bool $autoclear = false) {}
            public function clear(): void {}
        };
    }
}
