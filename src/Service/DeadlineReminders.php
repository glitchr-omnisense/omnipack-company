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

        $recipients = $this->recipients();
        foreach ($due as $reminder) {
            foreach ($recipients as $address) {
                $this->mail($address, $reminder);
            }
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

    /** @param array{deadline: Deadline, kind: string, on: \DateTimeImmutable, days: int, left: int} $reminder */
    private function mail(string $to, array $reminder): void
    {
        $deadline = $reminder['deadline'];
        $subject = match (true) {
            self::OVERDUE === $reminder['days'] => $this->translator->trans('reminder.subject_overdue', ['title' => $deadline->getTitle()], 'company'),
            self::ONLINE === $reminder['kind'] => $this->translator->trans('reminder.subject_online', ['title' => $deadline->getTitle(), 'left' => $reminder['left']], 'company'),
            default => $this->translator->trans('reminder.subject', ['title' => $deadline->getTitle(), 'left' => $reminder['left']], 'company'),
        };
        $email = (new TemplatedEmail())
            ->to(new Address($to))
            ->subject($subject)
            ->htmlTemplate('@Company/email/deadline_reminder.html.twig')
            ->context([
                'subject' => $subject,
                'deadline' => $deadline,
                'on' => $reminder['on'],
                'kind' => $reminder['kind'],
                // The other date: the paper one when this is about the online date, the online one otherwise.
                'other' => self::ONLINE === $reminder['kind'] ? $deadline->getDueOn() : $deadline->getOnlineDueOn(),
                'left' => $reminder['left'],
                'siren' => Siren::format($deadline->getSiren() ?? $this->company->siren()),
                'own' => null === $deadline->getSiren() || $deadline->getSiren() === $this->company->siren(),
                'url' => $this->url($deadline),
            ]);
        if ($from = $this->sender()) {
            $email->from($from);
        }
        $this->mailer->send($email);
    }

    /** omnibase's mail sender (the settings page's base.settings.mail), else MAILER_CONTACT. */
    private function sender(): ?Address
    {
        $mail = $this->settings?->getScalar('base.settings.mail');
        if (\is_string($mail) && '' !== $mail) {
            $name = $this->settings->getScalar('base.settings.mail.name');

            return new Address($mail, \is_string($name) ? $name : '');
        }

        return $this->from ? Address::create($this->from) : null;
    }

    private function url(Deadline $deadline): ?string
    {
        try {
            return $this->urls?->generate('admin_crud_deadlines_edit', ['entityId' => $deadline->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (\Throwable) {
            return null; // the back office's routes not loaded
        }
    }
}
