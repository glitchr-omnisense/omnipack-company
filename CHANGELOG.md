# Changelog

## Unreleased

## [1.0.0] - 2026-11-30

omnipack/company: the site's company and its deadlines, on omnisense/omnibase 7.1 or later and omnipack/admin 2.1.

- The SIREN on the back office's settings page (`company.siren`, `Settings\CompanySettingsSection`): typed with or
  without spaces, stored as its nine digits, refused unless its Luhn key holds (`Form\SirenType`, `Siren`).
- `Service\SiteCompany`: the SIREN, and with omnisense/omnistate (a `suggest`) the register identity
  (`Model\CompanyIdentity`: legal name, legal form, head office, creation date), kept a day; a register that does
  not answer gives none for a quarter of an hour, never an error.
- `Entity\Deadline` (table `company_deadline`): the hand-typed deadline of omnipack/estate, moved here - title,
  date, yearly, notes, `next(?$today)` -, plus the SIREN of the company it concerns (null: the site's own), the
  occurrence marked done (`doneFor`) and the last reminder (`remindedFor`, `remindedDays`). `Service\Deadlines`
  lists them in the order they come, all or one company's.
- `company:deadlines:remind` (daily): the accounts reaching `company.reminders.role` e-mailed
  `company.reminders.days` before each deadline, once per step.
- Legal and tax obligations, with omnisense/omnistate 1.1's obligation registers (`omnistate/france`), still a
  `suggest`: the settings page asks what the company's calendar depends on (`company.tax_regime`,
  `company.vat_regime`, `company.closing`, `company.has_employees`, `company.owns_property`,
  `company.options.unfurnished_homes_only`, `company.options.approval_months`); `Service\CompanyObligations` makes
  omnistate's query from them and the register's legal form and creation date (`CompanyIdentity::$legalFormCode`);
  `Service\DeadlineSync` writes the next twelve months' obligations as deadlines, keyed (`obligationKey`) so that a
  re-run adds nothing, a corrected date moves the row with its state, an obligation gone is removed unless done or
  past; `company:deadlines:sync`, also run by `company:deadlines:remind`, and **Calculer les obligations** on the
  list (`syncObligations`). A computed row keeps `office`, `form`, `legalBasis`, `sourceUrl`, `onlineDueOn`,
  `confirmed`, `condition` (column `conditionText`), its title and date read-only; the list, the card and the
  reminder e-mail show them. The registers' texts are asked in the site's language
  (`framework.default_locale`, omnistate's `ObligationQuery::$locale`) and stored as they come; a sync rewrites them
  on the rows it holds.
- The registers' options on the settings page, by the register's own keys and only for the registers installed
  (`CompanyObligations::REGISTER_OPTIONS`, `offeredOptions()`): omnistate/france's `turnover`, `corporate_tax`,
  `vat_last_year`, `cfe_last_year`, `cvae_last_year` (amounts in euros, the year each is of in its help),
  `vat_due_day` (15-24), `headcount`, beside `unfurnished_homes_only` and `approval_months`
  (`company.options.<key>`; translations `settings.option.<key>`).
- `Siren::toVatNumber()`: the French intra-EU VAT number of a SIREN.
- The identity's cache: a day's answer, and the last good one kept without end and served while the register does
  not answer (before: nothing for a quarter of an hour); `CompanyIdentity` gains `legalFormShort`, `street`,
  `postcode`, `city`, `readAt`; `SiteCompany::remembered()` reads the kept identity without asking the register.
- Overdue deadlines (`Deadline::isOverdue()`: a one-off - computed or typed - past and not done; a yearly one moves
  on): kept first on the list and the dashboard card, in red, until marked done; « en retard » in the list's « À
  savoir »; one e-mail the day after the date (`DeadlineReminders::OVERDUE`, idempotent, within the longest step),
  never daily. Before, a past deadline left the card and the reminders quietly. Translations `deadline.overdue`,
  `widget.overdue`, `reminder.subject_overdue`, `reminder.overdue`.
- Reminders toward both dates of a deadline with a later online date: its date's steps, then - once it has gone -
  the online date's steps still ahead, each once (`onlineRemindedDays`, new column); the e-mail says which date
  (`reminder.subject_online`, `about_paper`, `about_online`, `paper_was`); overdue only after the online date, « échéance
  papier passée, en ligne jusqu'au … » between (`Deadline::isPaperPast()`, `lastDueOn()`, `daysToLast()`,
  `deadline.paper_past`). `DeadlineReminders::reminder()` gives the date kind (`PAPER`, `ONLINE`).
- DeadlineSync logs a key a register repeats (code and period identify an obligation) instead of dropping it silently.
- The register's note (`Obligation::$note`) kept on a computed row (`registerNote`, new column), rewritten by each
  sync; on the detail and edit pages, in the reminder e-mail (`reminder.register_note`), « note » in « À savoir »
  (`deadline.has_note`).
- The back office: `DeadlineCrudController` (`/admin/deadlines`, open to `ROLE_ADMIN`, its **Done** action), the
  dashboard card `company_deadlines`.
