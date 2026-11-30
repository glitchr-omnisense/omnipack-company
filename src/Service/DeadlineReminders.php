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
 * reached, not by one e-mail per step missed. A deadline gone past and not
 * done is overdue: one more e-mail the day after its date, once. An
 * occurrence marked done is reminded no more.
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

    /**
     * Sends what is due today and remembers it.
     *
     * @return list<array{deadline: Deadline, on: \DateTimeImmutable, days: int, left: int}> the reminders sent (or that would be, with $send false)
     */
    public function remind(?\DateTimeImmutable $today = null, bool $send = true): array
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $due = [];
        foreach ($this->repositories->of(Deadline::class)->findAll() as $deadline) {
            if (null !== $step = $this->step($deadline, $today)) {
                $due[] = ['deadline' => $deadline, 'on' => $deadline->next($today), 'days' => $step, 'left' => $deadline->daysLeft($today)];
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
            $reminder['deadline']->remind($reminder['on'], $reminder['days']);
        }
        $this->unitOfWork->flush();

        return $due;
    }

    /** The step of the reminder sent once a deadline is overdue (DeadlineReminders::step()). */
    public const OVERDUE = -1;

    /**
     * The step whose reminder is due today: the closest of company.reminders.days reached and not yet sent; for an
     * overdue deadline (past, not done) OVERDUE, once - the day after its date, or the first run after it within the
     * longest step (a deadline overdue for longer before this ran is not mailed: it is on the list and the card);
     * null for none.
     */
    public function step(Deadline $deadline, \DateTimeImmutable $today): ?int
    {
        if ($deadline->isDone($today)) {
            return null;
        }
        $left = $deadline->daysLeft($today);
        if ($deadline->isOverdue($today)) {
            $within = [] === $this->days ? 1 : max(1, ...$this->days);

            return -$left <= $within && !$deadline->isReminded($deadline->next($today), self::OVERDUE) ? self::OVERDUE : null;
        }
        $reached = array_filter($this->days, static fn (int $days): bool => $left >= 0 && $left <= $days);
        if (!$reached) {
            return null;
        }
        $step = min($reached);

        return $deadline->isReminded($deadline->next($today), $step) ? null : $step;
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

    /** @param array{deadline: Deadline, on: \DateTimeImmutable, days: int, left: int} $reminder */
    private function mail(string $to, array $reminder): void
    {
        $deadline = $reminder['deadline'];
        $subject = self::OVERDUE === $reminder['days']
            ? $this->translator->trans('reminder.subject_overdue', ['title' => $deadline->getTitle()], 'company')
            : $this->translator->trans('reminder.subject', ['title' => $deadline->getTitle(), 'left' => $reminder['left']], 'company');
        $email = (new TemplatedEmail())
            ->to(new Address($to))
            ->subject($subject)
            ->htmlTemplate('@Company/email/deadline_reminder.html.twig')
            ->context([
                'subject' => $subject,
                'deadline' => $deadline,
                'on' => $reminder['on'],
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
