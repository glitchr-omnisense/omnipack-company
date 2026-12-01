<?php

namespace Base\Company\Service;

use Base\Company\Entity\Deadline;
use Base\Company\Siren;
use Base\Contract\UnitOfWork;
use Base\Database\Repository\Finder\Criterion;
use Base\Database\Repository\Finder\Group;
use Base\Database\Repository\Finder\Parser;
use Base\Database\Repository\Repositories;
use Base\Service\SettingBagInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The administrators told by e-mail that a deadline comes: at each step of
 * company.reminders.days before it (30, 7 and 1 by default), every account
 * reaching company.reminders.role. A step goes out once for an occurrence -
 * the deadline remembers it - so running twice the same day sends nothing
 * more, and a day the task did not run is caught up by the closest step
 * reached, not by one e-mail per step missed. A deadline with a later
 * online date is reminded toward both: its date, then - once that is gone -
 * the online date for the steps still ahead. Gone past its last date and not
 * done, it is overdue: one more e-mail the day after, once. An occurrence
 * marked done is reminded no more; a conditional one is reminded as any.
 * Whatever is due on a run goes out in one e-mail to each recipient, named
 * after the site (its title and logo), with the calendar of the previous,
 * current and next months.
 */
class DeadlineReminders
{
    /** @param list<int> $days */
    public function __construct(
        private readonly Repositories $repositories,
        private readonly UnitOfWork $unitOfWork,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly RoleHierarchyInterface $roles,
        private readonly SiteCompany $company,
        private readonly array $days = [30, 7, 1],
        private readonly string $role = 'ROLE_ADMIN',
        private readonly ?SettingBagInterface $settings = null,
        private readonly ?UrlGeneratorInterface $urls = null,
        #[Autowire('%env(default::MAILER_CONTACT)%')] private readonly ?string $from = null,
    ) {
    }

    /** The date a reminder is about: a deadline's date, or its later online date. */
    public const PAPER = 'paper';
    public const ONLINE = 'online';

    /** The step of the reminder sent once a deadline is overdue (DeadlineReminders::step()). */
    public const OVERDUE = -1;

    /**
     * Sends what is due today and remembers it.
     *
     * @return list<array{deadline: Deadline, kind: string, on: \DateTimeImmutable, days: int, left: int}> the reminders
     *                                                                                                     sent (or that would be, with $send false)
     */
    public function remind(?\DateTimeImmutable $today = null, bool $send = true): array
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $due = [];
        foreach ($this->repositories->of(Deadline::class)->findAll() as $deadline) {
            if (null !== $reminder = $this->reminder($deadline, $today)) {
                $due[] = $reminder;
            }
        }
        if (!$due || !$send) {
            return $due;
        }

        // One e-mail a run and a recipient: every reminder due, the most urgent first, and the calendar around today.
        usort($due, static fn (array $a, array $b): int => [$a['left'] >= 0, $a['left']] <=> [$b['left'] >= 0, $b['left']]);
        foreach ($this->recipients() as $address) {
            $this->mail($address, $due, $today);
        }
        foreach ($due as $reminder) {
            $deadline = $reminder['deadline'];
            if (self::ONLINE === $reminder['kind']) {
                $deadline->remindOnline($reminder['days']);
            } else {
                $deadline->remind($deadline->next($today), $reminder['days']);
            }
        }
        $this->unitOfWork->flush();

        return $due;
    }

    /** The step whose reminder is due today (reminder()'s days); null for none. */
    public function step(Deadline $deadline, \DateTimeImmutable $today): ?int
    {
        return $this->reminder($deadline, $today)['days'] ?? null;
    }

    /**
     * The reminder due today for a deadline, null for none. Toward its date, the closest of company.reminders.days
     * reached and not yet sent; when it has a later online date, once its date has gone, again toward the online date
     * for the steps still ahead (each date and step once: the online round only starts the day after the date, so the
     * two never fall on the same day); overdue (past its last date, not done) OVERDUE, once - the day after its last
     * date, or the first run after it within the longest step (a deadline overdue for longer before this ran is not
     * mailed: it is on the list and the card). Conditional deadlines are reminded like the others.
     *
     * @return array{deadline: Deadline, kind: string, on: \DateTimeImmutable, days: int, left: int}|null
     */
    public function reminder(Deadline $deadline, \DateTimeImmutable $today): ?array
    {
        $today = $today->setTime(0, 0);
        if ($deadline->isDone($today)) {
            return null;
        }
        $online = $deadline->getOnlineDueOn();
        $kind = null !== $online && $deadline->lastDueOn($today) == $online && $deadline->daysLeft($today) < 0 ? self::ONLINE : self::PAPER;
        $on = self::ONLINE === $kind ? $online : $deadline->next($today);
        $left = self::ONLINE === $kind ? $deadline->daysToLast($today) : $deadline->daysLeft($today);

        if ($deadline->isOverdue($today)) {
            $within = [] === $this->days ? 1 : max(1, ...$this->days);
            $sent = $deadline->isReminded($deadline->next($today), self::OVERDUE) || (self::ONLINE === $kind && $deadline->isRemindedOnline(self::OVERDUE));

            return -$left <= $within && !$sent ? ['deadline' => $deadline, 'kind' => $kind, 'on' => $on, 'days' => self::OVERDUE, 'left' => $left] : null;
        }
        // The online round: only the steps that fall after the date (shorter than the days between the two dates).
        $steps = self::ONLINE === $kind ? array_filter($this->days, static fn (int $days): bool => $days < (int) $deadline->next($today)->diff($online)->format('%r%a')) : $this->days;
        $reached = array_filter($steps, static fn (int $days): bool => $left >= 0 && $left <= $days);
        if (!$reached) {
            return null;
        }
        $step = min($reached);
        $sent = self::ONLINE === $kind ? $deadline->isRemindedOnline($step) : $deadline->isReminded($on, $step);

        return $sent ? null : ['deadline' => $deadline, 'kind' => $kind, 'on' => $on, 'days' => $step, 'left' => $left];
    }

    /**
     * The e-mail addresses of the accounts reaching the role.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        // Every account above a plain member (roles <> 'ROLE_USER'), then those who reach the role.
        $users = $this->repositories->of('App\\Entity\\User')->findBy([Group::of(Parser::SEPARATOR_AND, Criterion::of('roles', 'ROLE_USER', Parser::OPTION_NOT_EQUAL))]);
        $addresses = [];
        foreach ($users as $user) {
            if (\in_array($this->role, $this->roles->getReachableRoleNames($user->getRoles()), true) && $user->getEmail()) {
                $addresses[strtolower($user->getEmail())] = $user->getEmail();
            }
        }

        return array_values($addresses);
    }

    /**
     * The e-mail of a run: the site it comes from (its name and logo), what is due, and the calendar of the previous,
     * current and next months.
     *
     * @param list<array{deadline: Deadline, kind: string, on: \DateTimeImmutable, days: int, left: int}> $due
     */
    private function mail(string $to, array $due, \DateTimeImmutable $today): void
    {
        $site = $this->siteName();
        $first = $due[0];
        $title = self::shortTitle($first['deadline']->getTitle());
        $subject = match (true) {
            \count($due) > 1 => $this->translator->trans('reminder.subject_many', ['count' => \count($due), 'title' => $title, 'others' => \count($due) - 1], 'company'),
            self::OVERDUE === $first['days'] => $this->translator->trans('reminder.subject_overdue', ['title' => $title], 'company'),
            self::ONLINE === $first['kind'] => $this->translator->trans('reminder.subject_online', ['title' => $title, 'left' => $first['left']], 'company'),
            default => $this->translator->trans('reminder.subject', ['title' => $title, 'left' => $first['left']], 'company'),
        };
        if (null !== $site) {
            $subject = '['.$site.'] '.$subject;
        }

        $own = $this->company->siren();
        $items = [];
        foreach ($due as $reminder) {
            $deadline = $reminder['deadline'];
            $items[] = $reminder + [
                'title' => self::shortTitle($deadline->getTitle()),
                // The other date: the paper one when this is about the online date, the online one otherwise.
                'other' => self::ONLINE === $reminder['kind'] ? $deadline->getDueOn() : $deadline->getOnlineDueOn(),
                'siren' => null !== $deadline->getSiren() && $deadline->getSiren() !== $own ? Siren::format($deadline->getSiren()) : null,
                'url' => $this->url('admin_crud_deadlines_edit', ['entityId' => $deadline->getId()]),
            ];
        }

        $email = (new TemplatedEmail())
            ->to(new Address($to))
            ->subject($subject)
            ->htmlTemplate('@Company/email/deadline_reminder.html.twig')
            ->context([
                'subject' => $subject,
                'site' => ['name' => $site, 'logo' => $this->setting('base.settings.logo.email', 'base.settings.logo')],
                'items' => $items,
                'today' => $today,
                'months' => $this->calendar($today, $due),
                'list_url' => $this->url('admin_crud_deadlines_index'),
                // The dates written in the translator's language: the worker that renders the e-mail has no request.
                'locale' => $this->translator instanceof \Symfony\Contracts\Translation\LocaleAwareInterface ? $this->translator->getLocale() : null,
            ]);
        if ($from = $this->sender($site)) {
            $email->from($from);
        }
        $this->mailer->send($email);
    }

    /**
     * The previous, current and next months, Monday first, each day with the deadlines that fall on it, and the list
     * of those deadlines in date order. A day's state: due (in this e-mail), late (gone, not done), done, past, coming.
     *
     * @param list<array{deadline: Deadline, kind: string, on: \DateTimeImmutable, days: int, left: int}> $due
     *
     * @return list<array{month: \DateTimeImmutable, weeks: list<list<array{date: \DateTimeImmutable, in: bool, today: bool, state: ?string}>>, entries: list<array{date: \DateTimeImmutable, title: string, state: string, online: bool, listed: bool}>}>
     */
    public function calendar(\DateTimeImmutable $today, array $due = []): array
    {
        $today = $today->setTime(0, 0);
        $start = $today->modify('first day of last month');
        $end = $today->modify('last day of next month');
        $inMail = [];
        foreach ($due as $reminder) {
            $inMail[spl_object_id($reminder['deadline'])] = true;
        }

        $entries = [];
        foreach ($this->repositories->of(Deadline::class)->findAll() as $deadline) {
            $dates = [];
            if ($deadline->isYearly()) {
                for ($date = $deadline->getDueOn(); $date <= $end; $date = $date->modify('+1 year')) {
                    if ($date >= $start) {
                        $dates[] = [$date, false];
                    }
                }
            } else {
                $dates[] = [$deadline->getDueOn(), false];
            }
            if (null !== $online = $deadline->getOnlineDueOn()) {
                $dates[] = [$online, true];
            }
            foreach ($dates as [$date, $online]) {
                if ($date < $start || $date > $end) {
                    continue;
                }
                $done = null !== $deadline->getDoneFor() && $deadline->getDoneFor()->format('Y-m-d') === ($online ? $deadline->getDueOn() : $date)->format('Y-m-d');
                $state = match (true) {
                    $done => 'done',
                    isset($inMail[spl_object_id($deadline)]) && $date >= $today => 'due',
                    $date < $today && !$deadline->isYearly() && $deadline->isOverdue($today) => 'late',
                    isset($inMail[spl_object_id($deadline)]) => 'late',
                    $date < $today => 'past',
                    default => 'coming',
                };
                // listed: the deadline is in the e-mail's list already, only marked on the calendar.
                $entries[] = ['date' => $date, 'title' => self::shortTitle($deadline->getTitle()), 'state' => $state, 'online' => $online, 'listed' => isset($inMail[spl_object_id($deadline)]) && !$online];
            }
        }
        usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);

        $rank = ['late' => 5, 'due' => 4, 'coming' => 3, 'done' => 2, 'past' => 1];
        $months = [];
        for ($month = $start; $month <= $end; $month = $month->modify('first day of next month')) {
            $byDay = [];
            foreach ($entries as $entry) {
                if ($entry['date']->format('Y-m') === $month->format('Y-m')) {
                    $day = $entry['date']->format('Y-m-d');
                    if (!isset($byDay[$day]) || $rank[$entry['state']] > $rank[$byDay[$day]]) {
                        $byDay[$day] = $entry['state'];
                    }
                }
            }
            $weeks = [];
            $day = $month->modify('monday this week');
            $last = $month->modify('last day of this month')->modify('sunday this week');
            while ($day <= $last) {
                $week = [];
                for ($i = 0; $i < 7; ++$i, $day = $day->modify('+1 day')) {
                    $in = $day->format('Y-m') === $month->format('Y-m');
                    $week[] = ['date' => $day, 'in' => $in, 'today' => $day == $today, 'state' => $in ? ($byDay[$day->format('Y-m-d')] ?? null) : null];
                }
                $weeks[] = $week;
            }
            $months[] = ['month' => $month, 'weeks' => $weeks];
        }

        return array_map(static fn (array $month): array => $month + ['entries' => array_values(array_filter($entries, static fn (array $entry): bool => $entry['date']->format('Y-m') === $month['month']->format('Y-m')))], $months);
    }

    /** A deadline's title without its references in brackets: « Acompte d'IS 1 sur 4 (relevé n° 2571) » reads « Acompte d'IS 1 sur 4 ». */
    public static function shortTitle(string $title): string
    {
        $short = trim((string) preg_replace(['/\s*\([^()]*\)/u', '/\s+-\s+/u'], ['', ' - '], $title), " \t-");

        return '' === $short ? $title : $short;
    }

    /** The site as the e-mail names it: the e-mail's or the site's title in the settings, else the company's name. */
    private function siteName(): ?string
    {
        $title = $this->setting('base.settings.title.email', 'base.settings.title');
        if (null !== $title) {
            return $title;
        }
        try {
            $identity = $this->company->identity();
        } catch (\Throwable) {
            $identity = null;
        }

        return null !== $identity && '' !== (string) $identity->legalName ? (string) $identity->legalName : null;
    }

    private function setting(string ...$paths): ?string
    {
        foreach ($paths as $path) {
            $value = $this->settings?->getScalar($path);
            if (\is_string($value) && '' !== trim($value)) {
                return $value;
            }
        }

        return null;
    }

    /** omnibase's mail sender (the settings page's base.settings.mail), else MAILER_CONTACT; named after the site unless the settings name it. */
    private function sender(?string $site = null): ?Address
    {
        $name = $this->setting('base.settings.mail.name') ?? $site ?? '';
        $mail = $this->setting('base.settings.mail');
        if (null !== $mail) {
            return new Address($mail, $name);
        }
        if (!$this->from) {
            return null;
        }
        $from = Address::create($this->from);

        return '' === $from->getName() && '' !== $name ? new Address($from->getAddress(), $name) : $from;
    }

    /** @param array<string, mixed> $parameters */
    private function url(string $route, array $parameters = []): ?string
    {
        try {
            return $this->urls?->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (\Throwable) {
            return null; // the back office's routes not loaded
        }
    }
}
