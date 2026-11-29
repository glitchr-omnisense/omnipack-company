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
