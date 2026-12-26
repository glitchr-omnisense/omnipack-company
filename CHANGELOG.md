# Changelog

## [1.3.1] - 2026-12-26

- « Verse des dividendes ou des intérêts » is a list - yes, no, unknown - in place of a switch. A "no" takes the IFU
  (2561) and the 2777 off the calendar, no answer keeps the IFU with its condition: an unticked box could not say which,
  and from omnibridge/symfony 3.5.2 on a box left unticked is stored as no answer. What was stored is read as before.

## [1.3.0] - 2026-12-03

- Documents of a deadline from other packages: a service implementing `Base\Company\Deadline\DeadlineDocumentsInterface`
  (`supports(Deadline)`, `documents(Deadline)`: a list of `Base\Company\Deadline\DeadlineDocument` - label, url,
  icon), autoconfigured with the tag `company.deadline_documents`, gives buttons on the deadline's page of the back
  office after « Modifier » and « Traitée », and a discreet « Documents » icon on its row of the list. Without one,
  nothing changes.
- The settings ask omnistate/france 1.2's options `capital_income` (« Verse des dividendes ou des intérêts ») and
  `capital_income_month` (« Mois du versement »): the IFU (2561) and the 2777 of a company at corporate tax.

## [1.2.0]

- The deadlines' actions are pages of their own (omnipack/admin 2.2's `#[CrudAction]`): `Controller\Admin\Deadline\
  MarkDone` (« Traitée »), `SyncObligations` (« Calculer les obligations »), `CheckFilings` (« Vérifier sur
  impots.gouv »), each with the services it uses; `DeadlineCrudController` keeps the screen and its buttons. Routes,
  addresses, tokens and permissions unchanged. Requires omnipack/admin ^2.2.
- « Vérifier sur impots.gouv » on the deadlines' list (`Service\FilingCheck`, with omnistate/france's `TaxAccount`
  and omnisense/omnistate 1.2): the administrator signs in to the company's professional space there and then - the
  image to copy, the e-mail address and password typed on an admin form, sent once to impots.gouv.fr and kept
  nowhere, the sign-in's state in the session for that check alone -, and the computed deadlines the account shows
  filed or paid are marked done. One attempt, never retried; a page that does not read as expected marks nothing.

## [1.1.2] - 2026-12-01

- The reminder's dates in the translator's language (`locale` in the context): the Messenger worker that renders the
  e-mail has no request, and wrote them in English.
- Below the calendar, only the other deadlines of the three months: those already listed at the top are marked on the
  calendar alone (`listed` on each of `calendar()`'s entries).

## [1.1.1] - 2026-12-01

- The reminder's calendar: the three months in one row of a table, centred and their tops aligned, in every mail client
  (1.1.0 floated them, and a client could put the third one under the second).

## [1.1.0] - 2026-12-01

The reminders as one short e-mail a day.

- Whatever is due on a run goes out in **one e-mail** to each administrator, the most urgent first (overdue, then the
  closest), instead of one e-mail per deadline. Each deadline is still remembered per step as before: no more e-mails,
  no fewer.
- The e-mail **names the site**: its title in the subject (« [Atelier Exemple] Dans 7 jours : … »), the sender named
  after it (unless `base.settings.mail.name` names it), its logo and title at the top - the e-mail's or the site's in the
  settings (`base.settings.title.email`, `base.settings.title`, `base.settings.logo.email`, `base.settings.logo`), else
  the company's name from the register.
- A **calendar** of the previous, current and next months (`DeadlineReminders::calendar()`): each day with a deadline
  coloured by its state (due, overdue, done, past, coming), today circled, the month's deadlines listed below.
- Plainer and shorter: titles without their references in brackets (`DeadlineReminders::shortTitle()`: « Acompte d'IS
  1 sur 4 (relevé d'acompte n° 2571) » reads « Acompte d'IS 1 sur 4 »), one line of date and days left, « si vous êtes
  concerné » and « date habituelle, à confirmer » where they apply; the legal basis, form, office, register note and
  source stay on the deadline's page in the back office. A new subject for several deadlines
  (`reminder.subject_many`); the keys `reminder.eyebrow`, `own`, `company`, `yearly`, `office`, `form`, `online`,
  `unconfirmed`, `condition`, `legal_basis`, `source`, `open`, `register_note`, `about_online`, `about_paper`,
  `paper_was` and `overdue` are gone.
- `company:deadlines:remind` and `company:deadlines:sync` count from the **site's date** (`base.opening_hours.timezone`,
  `DeadlinesRemindCommand::today()`), not PHP's: omnibridge/symfony sets PHP's zone to UTC, which in Paris is the day
  before until 1:00, so a run at midnight counted one day too many.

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
