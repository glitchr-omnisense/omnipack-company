<?php

namespace Base\Company\Entity;

use Base\Company\Siren;
use Base\Mapping as ORM;

/**
 * A date the company must not miss, typed by hand: the property tax, the
 * general meeting, an insurance renewal. A yearly one comes back each year.
 * It concerns the site's own company (no SIREN) or, where a site holds
 * several, the one whose SIREN it carries.
 *
 * Or computed: an obligation of the company's legal and tax calendar,
 * given by omnisense/omnistate's obligation registers from the company's
 * profile and written here by the sync (company:deadlines:sync) under its
 * key ($obligationKey) - never yearly, its title and date the register's,
 * with what the administrator needs to act on it: the office it is owed
 * to, the form, the legal basis, the official page, the later date online,
 * whether the date is confirmed, what it depends on.
 *
 * Its reminders (company:deadlines:remind) remember the occurrence they
 * last wrote about and how many days before it, so that one goes out once
 * per step; an occurrence marked done is reminded no more - a yearly
 * deadline then shows its next year.
 */
#[ORM\Entity]
#[ORM\Table(name: 'company_deadline')]
class Deadline
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160)]
    private string $title = '';

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $dueOn;

    /** Comes back each year: once past, its next one is shown. */
    #[ORM\Column]
    private bool $yearly = true;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** The company it concerns, by its nine digits; null: the site's own. */
    #[ORM\Column(length: 9, nullable: true)]
    private ?string $siren = null;

    /** The occurrence marked done: no reminder for it any more, and a yearly deadline moves on to the next. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $doneFor = null;

    /** The occurrence the last reminder was about. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $remindedFor = null;

    /** How many days before that occurrence the last reminder went out (the step reached, company.reminders.days). */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $remindedDays = null;

    /** How many days before its online date the last reminder of the online round went out, once the paper date had passed. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $onlineRemindedDays = null;

    /** The register's key of a computed deadline: "<register>|<code>|<period>" ("france|fr.2072|2026"); null: typed by hand. */
    #[ORM\Column(length: 190, unique: true, nullable: true)]
    private ?string $obligationKey = null;

    /** Who it is owed to: "Service des impôts des entreprises (DGFiP)". */
    #[ORM\Column(length: 190, nullable: true)]
    private ?string $office = null;

    /** The form's number: "2072-S-SD". */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $form = null;

    /** The texts it rests on. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $legalBasis = null;

    /** The official page the rule and the date were checked on. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $sourceUrl = null;

    /** The later date granted when filing online, when one is. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $onlineDueOn = null;

    /** false: the usual date, not yet confirmed for that year (or the company's own day). */
    #[ORM\Column]
    private bool $confirmed = true;

    /** What it depends on that the company's profile did not tell; null: it applies as it is. */
    #[ORM\Column(name: 'conditionText', type: 'text', nullable: true)]
    private ?string $condition = null;

    /** The register's note on a computed deadline: how the date was found, a reform under way. Not the administrator's notes. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $registerNote = null;

    public function __construct(string $title = '', ?\DateTimeImmutable $dueOn = null, ?string $siren = null)
    {
        $this->title = $title;
        $this->dueOn = self::day($dueOn ?? new \DateTimeImmutable('today'));
        $this->setSiren($siren);
    }

    public function __toString(): string { return $this->title; }
    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = $title; return $this; }
    public function getDueOn(): \DateTimeImmutable { return $this->dueOn; }
    public function setDueOn(\DateTimeImmutable $dueOn): self { $this->dueOn = self::day($dueOn); return $this; }
    public function isYearly(): bool { return $this->yearly; }
    public function setYearly(bool $yearly): self { $this->yearly = $yearly; return $this; }
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): self { $this->notes = $notes; return $this; }
    public function getSiren(): ?string { return $this->siren; }

    /** Kept as its nine digits ("552 032 534" → "552032534"); empty is the site's own company. */
    public function setSiren(?string $siren): self
    {
        $siren = null === $siren || '' === trim($siren) ? null : trim($siren);
        $this->siren = null === $siren ? null : (Siren::normalize($siren) ?? $siren);

        return $this;
    }

    public function getDoneFor(): ?\DateTimeImmutable { return $this->doneFor; }
    public function setDoneFor(?\DateTimeImmutable $occurrence): self { $this->doneFor = null === $occurrence ? null : self::day($occurrence); return $this; }
    public function getRemindedFor(): ?\DateTimeImmutable { return $this->remindedFor; }
    public function getRemindedDays(): ?int { return $this->remindedDays; }
    public function getObligationKey(): ?string { return $this->obligationKey; }
    public function setObligationKey(?string $key): self { $this->obligationKey = $key; return $this; }
    /** Computed from the company's profile (company:deadlines:sync), not typed by hand. */
    public function isComputed(): bool { return null !== $this->obligationKey; }
    public function getOffice(): ?string { return $this->office; }
    public function setOffice(?string $office): self { $this->office = $office; return $this; }
    public function getForm(): ?string { return $this->form; }
    public function setForm(?string $form): self { $this->form = $form; return $this; }
    public function getLegalBasis(): ?string { return $this->legalBasis; }
    public function setLegalBasis(?string $legalBasis): self { $this->legalBasis = $legalBasis; return $this; }
    public function getSourceUrl(): ?string { return $this->sourceUrl; }
    public function setSourceUrl(?string $url): self { $this->sourceUrl = $url; return $this; }
    public function getOnlineDueOn(): ?\DateTimeImmutable { return $this->onlineDueOn; }
    public function setOnlineDueOn(?\DateTimeImmutable $on): self { $this->onlineDueOn = null === $on ? null : self::day($on); return $this; }
    public function isConfirmed(): bool { return $this->confirmed; }
    public function setConfirmed(bool $confirmed): self { $this->confirmed = $confirmed; return $this; }
    public function getCondition(): ?string { return $this->condition; }
    public function setCondition(?string $condition): self { $this->condition = $condition; return $this; }
    public function getRegisterNote(): ?string { return $this->registerNote; }
    public function setRegisterNote(?string $note): self { $this->registerNote = null === $note || '' === trim($note) ? null : $note; return $this; }
    /** Due only under a condition the profile did not tell. */
    public function isConditional(): bool { return null !== $this->condition; }

    /**
     * A computed deadline's date corrected (a newer register): the state that
     * followed the old date - done, reminded - follows the new one.
     */
    public function moveTo(\DateTimeImmutable $dueOn): self
    {
        $dueOn = self::day($dueOn);
        if (self::same($this->dueOn, $dueOn)) {
            return $this;
        }
        if (self::same($this->dueOn, $this->doneFor)) {
            $this->doneFor = $dueOn;
        }
        if (self::same($this->dueOn, $this->remindedFor)) {
            $this->remindedFor = $dueOn;
        }
        $this->dueOn = $dueOn;

        return $this;
    }

    /**
     * Its next date from today: itself, or - yearly and past - the same day
     * of a later year. A yearly occurrence marked done is passed over: the
     * next is the year after.
     */
    public function next(?\DateTimeImmutable $today = null): \DateTimeImmutable
    {
        $today = self::day($today ?? new \DateTimeImmutable('today'));
        $date = $this->dueOn;
        while ($this->yearly && ($date < $today || self::same($date, $this->doneFor))) {
            $date = $date->modify('+1 year');
        }

        return $date;
    }

    /** Whether its next occurrence is handled: a one-off deadline marked done (a yearly one has moved on). */
    public function isDone(?\DateTimeImmutable $today = null): bool
    {
        return self::same($this->next($today), $this->doneFor);
    }

    /** Its next occurrence handled: reminded no more. */
    public function markDone(?\DateTimeImmutable $today = null): self
    {
        $this->doneFor = $this->next($today);

        return $this;
    }

    /**
     * Past and not done: a one-off deadline (a computed one, or one typed by hand without « chaque année ») whose last
     * date - its online date when it has one, else its date - has gone without being marked done. A yearly one is
     * never overdue: once past, it moves on to its next date.
     */
    public function isOverdue(?\DateTimeImmutable $today = null): bool
    {
        return !$this->isDone($today) && $this->daysToLast($today) < 0;
    }

    /** Its date gone, its later online date still ahead (or today), not done: « échéance papier passée, en ligne jusqu'au … ». */
    public function isPaperPast(?\DateTimeImmutable $today = null): bool
    {
        return null !== $this->onlineDueOn && !$this->isDone($today) && $this->daysLeft($today) < 0 && $this->daysToLast($today) >= 0;
    }

    /** Its last date: the online one when it is later, else its next date. */
    public function lastDueOn(?\DateTimeImmutable $today = null): \DateTimeImmutable
    {
        $next = $this->next($today);

        return null !== $this->onlineDueOn && $this->onlineDueOn > $next ? $this->onlineDueOn : $next;
    }

    /** Days from today to its last date: negative once it has gone. */
    public function daysToLast(?\DateTimeImmutable $today = null): int
    {
        $today = self::day($today ?? new \DateTimeImmutable('today'));

        return (int) $today->diff($this->lastDueOn($today))->format('%r%a');
    }

    /** Days from today to its next occurrence: 0 on the day, negative for a one-off deadline gone past. */
    public function daysLeft(?\DateTimeImmutable $today = null): int
    {
        $today = self::day($today ?? new \DateTimeImmutable('today'));

        return (int) $today->diff($this->next($today))->format('%r%a');
    }

    /** A reminder went out about $occurrence, $days before it. */
    public function remind(\DateTimeImmutable $occurrence, int $days): self
    {
        $this->remindedFor = self::day($occurrence);
        $this->remindedDays = $days;

        return $this;
    }

    public function getOnlineRemindedDays(): ?int { return $this->onlineRemindedDays; }

    /** A reminder of the online round went out, $days before the online date. */
    public function remindOnline(int $days): self
    {
        $this->onlineRemindedDays = $days;

        return $this;
    }

    /** Whether the online round's reminder of the $days step (or a closer one) already went out. */
    public function isRemindedOnline(int $days): bool
    {
        return null !== $this->onlineRemindedDays && $this->onlineRemindedDays <= $days;
    }

    /** Whether the reminder of the $days step for $occurrence (or a closer one) already went out. */
    public function isReminded(\DateTimeImmutable $occurrence, int $days): bool
    {
        return self::same($occurrence, $this->remindedFor) && null !== $this->remindedDays && $this->remindedDays <= $days;
    }

    private static function day(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date->setTime(0, 0);
    }

    private static function same(\DateTimeImmutable $date, ?\DateTimeImmutable $other): bool
    {
        return null !== $other && $date->format('Y-m-d') === $other->format('Y-m-d');
    }
}
