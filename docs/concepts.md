---
title: Deadlines
order: 20
---

# Deadlines

## `Deadline`

`Base\Company\Entity\Deadline`, table `company_deadline`: a date the company must not miss,
typed by hand.

| Property | Default | Meaning |
|---|---|---|
| `title` | `''` | what it is: « Taxe foncière », « Assemblée générale » |
| `dueOn` | today | its date (the time is left out) |
| `yearly` | `true` | it comes back each year: once past, the same day of the next year |
| `notes` | `null` | free text |
| `siren` | `null` | the company it concerns, by its nine digits (`setSiren('552 032 534')` keeps `552032534`); `null`: the site's own |
| `doneFor` | `null` | the occurrence marked done |
| `remindedFor`, `remindedDays` | `null` | the occurrence the last reminder was about, and how many days before it it went out |

```php
$tax = new Deadline('Taxe foncière', new \DateTimeImmutable('2025-10-15'));       // yearly, the site's own company
$meeting = new Deadline('AG de la SCI', new \DateTimeImmutable('2027-06-15'), '732 829 320');
$unitOfWork->persist($tax);
$unitOfWork->flush();
```

### Its next date

`next(?\DateTimeImmutable $today = null)`: itself while it has not passed (on the day, still
itself); a yearly one gone past, the same day of a later year; a one-off gone past, itself.
`daysLeft(?$today)` counts the days to it (0 on the day, negative for a one-off gone past).

### Done

`markDone(?$today)` marks the next occurrence handled (`doneFor`): no reminder for it any more.
A yearly deadline then moves on - `next()` passes over the occurrence done and gives the next
year's; a one-off stays on its date and `isDone()` is true. Emptying `doneFor` reopens it.

### Overdue

`isOverdue(?$today)`: past and not done - a one-off deadline (computed, or typed by hand without
« chaque année ») whose last date has gone: its online date when it has one (`lastDueOn()`,
`daysToLast()`), else its date. Between the two dates it is not overdue but `isPaperPast()`:
« échéance papier passée, en ligne jusqu'au … » on the list and the card. A yearly one never is: it moves on to its next date. An
overdue deadline stays first on the list and the dashboard card, in red, until it is marked done,
and is mailed once the day after its date ([Reminders](reminders.md)).

### Reminded

`remind($occurrence, $days)` records a reminder sent, `isReminded($occurrence, $days)` whether
the one of that step (or a closer one) already went out. The reminders' service writes them
([Reminders](reminders.md)); a new occurrence of a yearly deadline starts afresh.

## `Deadlines`

`Base\Company\Service\Deadlines`, the deadlines in the order they come (their next date, then
their title). A site keeps a handful to a few dozen: they are read at once and sorted in PHP,
the next date of a yearly one being computed.

| Method | Gives |
|---|---|
| `upcoming(?int $limit = null, ?$today = null, bool $all = false)` | every deadline still to do, the overdue ones first; `$all` keeps the handled ones |
| `of(?string $siren, ?int $limit = null, ?$today = null, bool $all = false)` | those of one company: carrying its SIREN, and those carrying none (the site's own) |

omnipack/estate's associates' page shows `of($organisation->getSiren(), 6)`.

## `Siren`

`Base\Company\Siren`, static: `normalize()` (the nine digits, separators taken out, or null),
`isValid()` (nine digits and the Luhn key; La Poste's 356 000 000 accepted), `format()`
(`552 032 534`), `toVatNumber()` (`FR44732829320`: FR, the key, the SIREN).
