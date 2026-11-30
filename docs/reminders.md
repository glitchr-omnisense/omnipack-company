---
title: Reminders
order: 35
---

# Reminders

## The command

```bash
bin/console company:deadlines:remind                    # what is due today, sent and remembered
bin/console company:deadlines:remind --dry-run          # listed, nothing sent nor remembered
bin/console company:deadlines:remind --date=2026-12-14  # as if it were that day
```

It is meant for a daily cron (no Symfony Scheduler). `Base\Company\Service\DeadlineReminders`
does the work; `remind(?$today, bool $send = true)` returns what was due.

Before reminding, it synchronises the computed obligations ([Legal and tax obligations](obligations.md)),
unless `--no-sync` or `--dry-run`.

## When

For each deadline, its next occurrence and the days left to it. The steps are
`company.reminders.days` (`[30, 7, 1]` by default): the closest step reached - the smallest
that is at least the days left - is due unless its reminder, or a closer one's, already went
out for that occurrence. So:

- each step's e-mail goes out once: run twice the same day, nothing more;
- a day the cron did not run is caught up by one e-mail, the closest step's, not one per step
  missed;
- a deadline typed 5 days before its date gets the 7 days' reminder at the next run;
- a deadline with a later **online date** (a computed one: `onlineDueOn`) is reminded toward both
  dates: the steps before its date, then - once that date has gone - before the online date, for the
  steps that still lie ahead (shorter than the days between the two dates: with 15 days between
  them, the 7 and 1 days' steps, not the 30 days'). Each date and step once (the online round's in
  `onlineRemindedDays`); the two never fall on the same day. The e-mail says which date it is about
  (« Échéance papier », « Échéance en ligne », `reminder.subject_online`) and shows the other;
- an occurrence marked done gets nothing; a conditional one is reminded like any other (its
  condition in the e-mail);
- a deadline gone past its last date (the online one when it has one) and not done is **overdue**:
  one more e-mail the day after that date
  (« En retard : … », `reminder.subject_overdue`; step `DeadlineReminders::OVERDUE`, -1), once - a
  missed run catches it up within the longest step (30 days by default), a deadline overdue for
  longer before the task first ran is not mailed (it is on the list and the card); never a daily
  e-mail;
- the next occurrence of a yearly deadline starts afresh.

The deadline remembers the reminder (`remindedFor`, `remindedDays`), flushed after the run.

## Who

Every account reaching `company.reminders.role` (`ROLE_ADMIN` by default) through
`security.role_hierarchy` - a super-administrator too - read from the application's
`App\Entity\User`, each at its e-mail address, one e-mail each.

## The e-mail

`@Company/email/deadline_reminder.html.twig`, through Symfony's mailer (a `TemplatedEmail`):
the subject « Dans 7 jours : Taxe foncière » (`reminder.subject`, the `company` domain), the
date, the days left, the company's SIREN (« Société du site » for the site's own), whether it
comes back each year, the notes, a link to the deadline in the back office. It comes from the
settings page's mail sender (`base.settings.mail`, `base.settings.mail.name`), else
`MAILER_CONTACT`.
