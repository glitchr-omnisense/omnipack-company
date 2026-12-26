<?php

namespace Base\Company\Tests\Service;

use Base\Company\Entity\Deadline;
use Base\Company\Service\CompanyObligations;
use Base\Company\Service\DeadlineReminders;
use Base\Company\Service\DeadlineSync;
use Base\Company\Service\SiteCompany;
use Base\Company\Tests\InMemoryPersistence;
use Base\Database\Repository\Entities;
use Base\Service\ReadSettings;
use Omnistate\Model\Company;
use Omnistate\Model\CompanyStatus;
use Omnistate\Model\LegalForm;
use Omnistate\Model\Obligation;
use Omnistate\Model\ObligationKind;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Model\TaxRegime;
use Omnistate\Omnistate;
use Omnistate\Registry\CompanyRegistryInterface;
use Omnistate\Registry\ObligationRegistryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Translation\Formatter\MessageFormatter;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\FilesystemLoader;

/**
 * The company's computed obligations as deadlines, with a fake obligation register in place of
 * omnistate/france: written once - a second sync adds nothing -, a date the register corrects moving the row
 * with its done and reminded state, an obligation gone removed unless done or past, the hand-typed rows untouched,
 * the settings making the query; and the reminder telling the office, the form, the date online, an unconfirmed
 * date, the condition and the official page.
 */
final class DeadlineSyncTest extends TestCase
{
    /** @var array<class-string, list<object>> */
    private array $records = [];
    /** @var list<Obligation> what the fake register answers */
    private array $answer = [];
    private ?ObligationQuery $asked = null;
    /** @var array<string, mixed> */
    private array $settings = [];
    private InMemoryPersistence $persistence;
    private DeadlineSync $sync;
    private SiteCompany $company;
    private CompanyObligations $obligations;

    protected function setUp(): void
    {
        if (!interface_exists(ObligationRegistryInterface::class)) {
            self::markTestSkipped('Needs omnisense/omnistate 1.1 (its obligation registers).');
        }
        $this->settings = ['company.siren' => '552032534', 'company.owns_property' => true, 'company.options.unfurnished_homes_only' => true];
        $id = 0;
        $this->persistence = new InMemoryPersistence($this->records, static function (object $entity) use (&$id): void {
            if ($entity instanceof Deadline && null === $entity->getId()) {
                (new \ReflectionProperty(Deadline::class, 'id'))->setValue($entity, ++$id);
            }
        });
        $settings = new ReadSettings(fn (string $path) => $this->settings[$path] ?? null);
        $omnistate = new Omnistate(companies: [$this->companies()], obligations: [$this->register()]);
        $this->company = new SiteCompany($settings, new ArrayAdapter(), $omnistate);
        $this->obligations = new CompanyObligations($this->company, $settings, $omnistate, null, 'fr_FR');
        $this->sync = new DeadlineSync($this->obligations, $this->company, $this->persistence, $this->persistence);
    }

    public function testTheObligationsAreWrittenOnce(): void
    {
        $this->answer = [self::obligation('fr.2072', '2027-05-04', online: '2027-05-19'), self::obligation('fr.property-tax', '2027-10-15', period: Period::year(2027))];
        $hand = new Deadline('Assurance', new \DateTimeImmutable('2027-01-15'));
        $this->persistence->persist($hand);

        $report = $this->sync->sync(new \DateTimeImmutable('2026-11-29'));

        self::assertSame([2, 0, 0, 0], [$report->added, $report->updated, $report->removed, $report->unchanged]);
        $computed = $this->computed();
        self::assertCount(2, $computed);
        $return = $computed['france|fr.2072|2026'];
        self::assertSame('2027-05-04', $return->getDueOn()->format('Y-m-d'));
        self::assertSame('2027-05-19', $return->getOnlineDueOn()?->format('Y-m-d'));
        self::assertFalse($return->isYearly(), 'each year its own row');
        self::assertSame('552032534', $return->getSiren());
        self::assertSame('Service des impôts des entreprises (DGFiP)', $return->getOffice());
        self::assertSame('2072-S-SD', $return->getForm());
        self::assertSame('https://www.impots.gouv.fr/', $return->getSourceUrl());

        self::assertSame('6540', $this->asked?->legalForm->code, 'the register\'s legal form');
        self::assertSame('2025-02-14', $this->asked->createdOn->format('Y-m-d'));
        self::assertNull($this->asked->taxRegime, 'empty: the legal form\'s default');
        self::assertTrue($this->asked->ownsProperty);
        self::assertSame(['unfurnished_homes_only' => true], $this->asked->options);
        self::assertSame('12-31', $this->asked->closing);
        self::assertSame('2027-11-29', $this->asked->to()->format('Y-m-d'), 'twelve months ahead');
        if (property_exists(ObligationQuery::class, 'locale')) {
            self::assertSame('fr-fr', strtolower($this->asked->locale), 'the site\'s language');
        }

        $report = $this->sync->sync(new \DateTimeImmutable('2026-11-29'));
        self::assertSame([0, 0, 0, 2], [$report->added, $report->updated, $report->removed, $report->unchanged], 'run again: nothing more');
        self::assertCount(3, $this->records[Deadline::class]);
        self::assertSame('Assurance', $hand->getTitle());
    }

    public function testACorrectedDateMovesTheRowAndItsState(): void
    {
        $this->answer = [self::obligation('fr.2072', '2027-05-04')];
        $this->sync->sync(new \DateTimeImmutable('2026-11-29'));
        $row = $this->computed()['france|fr.2072|2026'];
        $row->remind(new \DateTimeImmutable('2027-05-04'), 7);
        $row->markDone(new \DateTimeImmutable('2026-11-29'));
        $row->setNotes('Envoyée par le cabinet');

        $this->answer = [self::obligation('fr.2072', '2027-05-18', confirmed: false)]; // a newer register: the date fixed later
        $report = $this->sync->sync(new \DateTimeImmutable('2026-11-29'));

        self::assertSame(1, $report->updated);
        self::assertCount(1, $this->records[Deadline::class], 'the same row');
        self::assertSame('2027-05-18', $row->getDueOn()->format('Y-m-d'));
        self::assertSame('2027-05-18', $row->getDoneFor()?->format('Y-m-d'), 'still done');
        self::assertTrue($row->isDone(new \DateTimeImmutable('2026-11-29')));
        self::assertSame('2027-05-18', $row->getRemindedFor()?->format('Y-m-d'));
        self::assertSame(7, $row->getRemindedDays());
        self::assertFalse($row->isConfirmed());
        self::assertSame('Envoyée par le cabinet', $row->getNotes(), 'the notes are the administrator\'s');
    }

    public function testAReSyncRewritesTheTextsAndKeepsTheState(): void
    {
        $this->answer = [self::obligation('fr.2072', '2027-05-04', title: 'Return of the results (2072)', office: 'Business tax office (DGFiP)', note: 'Online filing is compulsory.')];
        $this->sync->sync(new \DateTimeImmutable('2026-11-29'));
        $row = $this->computed()['france|fr.2072|2026'];
        $row->markDone(new \DateTimeImmutable('2026-11-29'))->remind(new \DateTimeImmutable('2027-05-04'), 30)->setNotes('Cabinet');

        self::assertSame('Online filing is compulsory.', $row->getRegisterNote(), 'the register\'s note on its own column');
        $this->answer = [self::obligation('fr.2072', '2027-05-04', title: 'Déclaration de résultats 2072', office: 'Service des impôts des entreprises (DGFiP)', note: 'Le dépôt en ligne est obligatoire.')];
        $report = $this->sync->sync(new \DateTimeImmutable('2026-11-29'));
        self::assertSame('Le dépôt en ligne est obligatoire.', $row->getRegisterNote(), 'rewritten');

        self::assertSame(1, $report->updated);
        self::assertSame('Déclaration de résultats 2072', $row->getTitle());
        self::assertSame('Service des impôts des entreprises (DGFiP)', $row->getOffice());
        self::assertTrue($row->isDone(new \DateTimeImmutable('2026-11-29')));
        self::assertSame(30, $row->getRemindedDays());
        self::assertSame('Cabinet', $row->getNotes());
    }

    public function testEveryCodeAndPeriodIsARowAndARepeatedOneIsSaid(): void
    {
        $this->answer = [
            self::obligation('fr.is.instalment.1', '2026-12-15', period: Period::between(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'))),
            self::obligation('fr.is.instalment.2', '2027-03-15', period: Period::between(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'))),
            self::obligation('fr.is.instalment.1', '2027-12-15', period: Period::between(new \DateTimeImmutable('2027-09-01'), new \DateTimeImmutable('2028-08-31'))),
            self::obligation('fr.is.instalment.1', '2026-12-16', period: Period::between(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2027-08-31'))),
        ];
        $logger = new class extends \Psr\Log\AbstractLogger {
            public array $logs = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logs[] = [$level, strtr((string) $message, array_map(static fn ($v) => (string) $v, array_combine(array_map(static fn ($k) => '{'.$k.'}', array_keys($context)), $context)))];
            }
        };
        $report = (new DeadlineSync($this->obligations, $this->company, $this->persistence, $this->persistence, $logger))->sync(new \DateTimeImmutable('2026-11-30'));

        self::assertSame(3, $report->added, 'same code, two periods; same period, two codes: each a row');
        self::assertSame(['france|fr.is.instalment.1|2026-09-01/2027-08-31', 'france|fr.is.instalment.1|2027-09-01/2028-08-31', 'france|fr.is.instalment.2|2026-09-01/2027-08-31'], array_keys($this->computed()));
        self::assertCount(1, $logger->logs, 'the repeated pair said');
        self::assertSame('warning', $logger->logs[0][0]);
        self::assertStringContainsString('france|fr.is.instalment.1|2026-09-01/2027-08-31 twice', $logger->logs[0][1]);
    }

    public function testTheCorporateTaxRowsAreRemindedConditionalOrNot(): void
    {
        $period = Period::between(new \DateTimeImmutable('2025-09-01'), new \DateTimeImmutable('2026-08-31'));
        $this->answer = [
            self::obligation('fr.is.instalment.1', '2026-12-15', period: $period, condition: 'Dû seulement si l\'impôt de référence dépasse 3 000 €.', form: '2571-SD'),
            self::obligation('fr.is.balance', '2026-12-15', period: $period, form: '2572-SD'),
            self::obligation('fr.2065', '2026-12-15', period: $period, online: '2026-12-30', form: '2065-SD'),
        ];
        $this->sync->sync(new \DateTimeImmutable('2026-11-30'));
        $users = new class implements Entities {
            public function find($id): ?object { return null; }
            public function findAll(): array { return $this->findBy([]); }
            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array
            {
                return [new class { public function getRoles(): array { return ['ROLE_ADMIN']; } public function getEmail(): string { return 'gestion@example.test'; } }];
            }
            public function findOneBy(array $criteria, ?array $orderBy = null): ?object { return null; }
            public function count(array $criteria = []): int { return 1; }
            public function persist($entity, bool $flush = false): void {}
            public function remove($entity, bool $flush = false): void {}
            public function flush(bool $autoclear = false) {}
            public function clear(): void {}
        };
        $records = &$this->records;
        $persistence = new InMemoryPersistence($records, null, ['App\\Entity\\User' => $users]);
        $reminders = new DeadlineReminders($persistence, $persistence, new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void {}
        }, new \Symfony\Component\Translation\IdentityTranslator(), new RoleHierarchy([]), $this->company, [30, 7, 1]);

        $due = $reminders->remind(new \DateTimeImmutable('2026-12-08'), false);

        $codes = array_map(static fn (array $r) => explode('|', $r['deadline']->getObligationKey())[1], $due);
        sort($codes);
        self::assertSame(['fr.2065', 'fr.is.balance', 'fr.is.instalment.1'], $codes, 'every corporate tax row, the conditional instalment too: nothing filters a condition out');
        foreach ($due as $reminder) {
            self::assertSame(7, $reminder['days']);
        }
    }

    public function testAnObligationGoneIsRemovedUnlessDoneOrPast(): void
    {
        $this->answer = [
            self::obligation('fr.cfe', '2027-12-15', period: Period::year(2027)),
            self::obligation('fr.2072', '2027-05-04'),
            self::obligation('fr.property-tax', '2026-10-15', period: Period::year(2026)),
        ];
        $this->sync->sync(new \DateTimeImmutable('2026-10-01'));
        $rows = $this->computed();
        $rows['france|fr.2072|2026']->markDone(new \DateTimeImmutable('2026-10-01'));

        $this->answer = []; // the profile changed (unfurnished homes only): nothing owed any more
        $report = $this->sync->sync(new \DateTimeImmutable('2026-11-29'));

        self::assertSame(1, $report->removed);
        self::assertSame(['france|fr.2072|2026', 'france|fr.property-tax|2026'], array_keys($this->computed()), 'the CFE removed; the one done and the past one kept');
        $deadlines = new \Base\Company\Service\Deadlines($this->persistence);
        self::assertSame(['france|fr.property-tax|2026'], array_map(fn ($d) => $d->getObligationKey(), $deadlines->upcoming(null, new \DateTimeImmutable('2026-11-29'))), 'the past one, not done, overdue on the list; the done one left out');
    }

    public function testNothingIsTouchedWhenNothingCanBeComputed(): void
    {
        $this->answer = [self::obligation('fr.2072', '2027-05-04')];
        $this->sync->sync(new \DateTimeImmutable('2026-11-29'));

        $this->settings['company.siren'] = null;
        $report = $this->sync->sync(new \DateTimeImmutable('2026-11-29'));

        self::assertTrue($report->isSkipped());
        self::assertSame('no SIREN on the settings page', $report->skipped);
        self::assertCount(1, $this->computed(), 'kept');
    }

    public function testTheSettingsMakeTheQuery(): void
    {
        $this->settings += ['company.tax_regime' => 'corporate_tax', 'company.vat_regime' => 'normal_quarterly', 'company.closing' => '06-30', 'company.has_employees' => '1', 'company.options.approval_months' => '9',
            'company.options.turnover' => 180000.5, 'company.options.corporate_tax' => '2500', 'company.options.vat_due_day' => '19', 'company.options.headcount' => 3, 'company.options.cvae_last_year' => ''];
        $this->sync->sync(new \DateTimeImmutable('2026-11-29'));

        self::assertSame(TaxRegime::CORPORATE_TAX, $this->asked?->taxRegime);
        self::assertSame('normal_quarterly', $this->asked->vatRegime->value);
        self::assertSame('06-30', $this->asked->closing);
        self::assertTrue($this->asked->hasEmployees);
        self::assertSame(['unfurnished_homes_only' => true, 'approval_months' => 9, 'turnover' => 180000.5, 'corporate_tax' => 2500.0, 'vat_due_day' => 19, 'headcount' => 3], $this->asked->options, 'amounts as numbers, whole numbers as integers, the empty ones left out');
    }

    public function testARegisterOffersOnlyItsOwnOptions(): void
    {
        $other = new class implements ObligationRegistryInterface {
            public function name(): string { return 'elsewhere'; }
            public function countries(): array { return ['XX']; }
            public function supports(ObligationQuery $query): bool { return false; }
            public function obligations(ObligationQuery $query): array { return []; }
        };
        $settings = new ReadSettings(fn (string $path) => $this->settings[$path] ?? null);
        $obligations = new CompanyObligations($this->company, $settings, new Omnistate(obligations: [$other]));

        self::assertTrue($obligations->isAvailable());
        self::assertSame([], $obligations->offeredOptions(), 'no "france" register: none of its options');
        self::assertArrayHasKey('turnover', $this->obligations->offeredOptions());
    }

    public function testTheSettingsPageAsksWhatTheCalendarDependsOn(): void
    {
        $fields = (new \Base\Company\Settings\CompanySettingsSection(new \Symfony\Component\Translation\IdentityTranslator(), $this->company, $this->obligations))->getFields();

        self::assertSame(['company.siren', 'company.tax_regime', 'company.vat_regime', 'company.closing', 'company.has_employees', 'company.owns_property',
            'company.options.unfurnished_homes_only', 'company.options.approval_months', 'company.options.turnover', 'company.options.corporate_tax',
            'company.options.vat_last_year', 'company.options.cfe_last_year', 'company.options.cvae_last_year', 'company.options.vat_due_day',
            'company.options.headcount', 'company.options.capital_income', 'company.options.capital_income_month'], array_keys($fields), 'the "france" register\'s options, by its own keys');
        self::assertSame(\Symfony\Component\Form\Extension\Core\Type\NumberType::class, $fields['company.options.turnover']['form_type'], 'an amount in euros');
        self::assertSame(array_map('strval', range(15, 24)), array_values($fields['company.options.vat_due_day']['choices']));
        self::assertSame(\Symfony\Component\Form\Extension\Core\Type\IntegerType::class, $fields['company.options.headcount']['form_type']);
        $income = $fields['company.options.capital_income'];
        self::assertSame([[true, false], ['1', '0', '0', null]], [array_values($income['choices']), array_map($income['choice_value'], [true, false, '0', null])], 'a "no" takes two deadlines away, no answer keeps one: not a switch');
        self::assertSame(['income_tax', 'corporate_tax'], array_values($fields['company.tax_regime']['choices']));
        self::assertContains('12-31', $fields['company.closing']['choices']);
        self::assertCount(366, $fields['company.closing']['choices']);
        self::assertSame(array_map('strval', range(1, 12)), array_values($fields['company.options.approval_months']['choices']));
    }

    public function testTheReminderTellsWhatToDoAndWhere(): void
    {
        if (!class_exists(IntlExtension::class) || !class_exists(Environment::class)) {
            self::markTestSkipped('Needs twig/intl-extra.');
        }
        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__.'/../../translations/company+intl-icu.fr.yaml', 'fr', 'company+intl-icu');
        $this->answer = [self::obligation('fr.accounts.approval', '2027-06-30', confirmed: false, condition: 'Les statuts fixent le délai.', form: null, title: 'Approbation des comptes annuels de l\'exercice 2026', note: 'Six mois après la clôture, sauf prorogation.')];
        $this->sync->sync(new \DateTimeImmutable('2026-11-29'));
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
        $users = new class implements Entities {
            public function find($id): ?object { return null; }
            public function findAll(): array { return $this->findBy([]); }
            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array
            {
                return [new class { public function getRoles(): array { return ['ROLE_ADMIN']; } public function getEmail(): string { return 'gestion@example.test'; } }];
            }
            public function findOneBy(array $criteria, ?array $orderBy = null): ?object { return null; }
            public function count(array $criteria = []): int { return 1; }
            public function persist($entity, bool $flush = false): void {}
            public function remove($entity, bool $flush = false): void {}
            public function flush(bool $autoclear = false) {}
            public function clear(): void {}
        };
        $records = &$this->records;
        $persistence = new InMemoryPersistence($records, null, ['App\\Entity\\User' => $users]);
        $reminders = new DeadlineReminders($persistence, $persistence, $mailer, $translator, new RoleHierarchy([]), $this->company, [30, 7, 1]);

        $reminders->remind(new \DateTimeImmutable('2027-06-23'));

        self::assertCount(1, $sent);
        $email = $sent[0];
        self::assertInstanceOf(TemplatedEmail::class, $email);
        $twig = new Environment($loader = new FilesystemLoader());
        $loader->addPath(__DIR__.'/../../templates', 'Company');
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new IntlExtension());
        (new BodyRenderer($twig))->render($email);
        $html = html_entity_decode((string) $email->getHtmlBody(), \ENT_QUOTES);

        self::assertSame('Dans 7 jours : Approbation des comptes annuels de l\'exercice 2026', $email->getSubject(), 'the register\'s title, as it came');
        self::assertStringContainsString('Auprès de : Service des impôts des entreprises (DGFiP)', $html);
        self::assertStringContainsString('Date usuelle, à confirmer', $html);
        self::assertStringContainsString('Sous condition : Les statuts fixent le délai.', $html);
        self::assertStringContainsString('href="https://www.impots.gouv.fr/"', $html);
        self::assertStringContainsString('Textes : CGI', $html);
        self::assertStringContainsString('Note du registre : Six mois après la clôture, sauf prorogation.', $html);

        // The day after, not done: overdue, once.
        $reminders->remind(new \DateTimeImmutable('2027-07-01'));
        self::assertCount(2, $sent);
        (new BodyRenderer($twig))->render($sent[1]);
        self::assertSame('En retard : Approbation des comptes annuels de l\'exercice 2026', $sent[1]->getSubject());
        self::assertStringContainsString('échue depuis 1 jour, pas encore marquée « Traitée »', html_entity_decode((string) $sent[1]->getHtmlBody(), \ENT_QUOTES));
    }

    /** @return array<string, Deadline> the computed rows by their key */
    private function computed(): array
    {
        $rows = [];
        foreach ($this->records[Deadline::class] ?? [] as $deadline) {
            if ($deadline->isComputed()) {
                $rows[$deadline->getObligationKey()] = $deadline;
            }
        }
        ksort($rows);

        return $rows;
    }

    private static function obligation(string $code, string $due, ?string $online = null, ?Period $period = null, bool $confirmed = true, ?string $condition = null, ?string $form = '2072-S-SD', ?string $title = null, string $office = 'Service des impôts des entreprises (DGFiP)', ?string $note = null): Obligation
    {
        return new Obligation(
            $code, $title ?? 'Obligation '.$code, $office, new \DateTimeImmutable($due), 'CGI, art. 1', $period ?? Period::year(2026),
            ObligationKind::DECLARATION, 'france', 'https://www.impots.gouv.fr/', $confirmed, null === $online ? null : new \DateTimeImmutable($online), $form, $condition, $note,
        );
    }

    private function register(): ObligationRegistryInterface
    {
        return new class($this) implements ObligationRegistryInterface {
            public function __construct(private readonly DeadlineSyncTest $test)
            {
            }

            public function name(): string { return 'france'; }
            public function countries(): array { return ['FR']; }
            public function supports(ObligationQuery $query): bool { return '6540' === $query->legalForm->code; }
            public function obligations(ObligationQuery $query): array { return $this->test->answer($query); }
        };
    }

    /** @internal the fake register's answer, the query kept */
    public function answer(ObligationQuery $query): array
    {
        $this->asked = $query;

        return $this->answer;
    }

    private function companies(): CompanyRegistryInterface
    {
        return new class implements CompanyRegistryInterface {
            public function name(): string { return 'fake'; }
            public function supports(string $identifier): bool { return true; }
            public function search(string $query, int $limit = 10): array { return []; }
            public function company(string $identifier): ?Company
            {
                return new Company($identifier, 'SCI DES TILLEULS', CompanyStatus::ACTIVE, 'FR', 'fake', legalForm: new LegalForm('6540', 'Société civile immobilière'), createdOn: new \DateTimeImmutable('2025-02-14'));
            }
        };
    }
}
