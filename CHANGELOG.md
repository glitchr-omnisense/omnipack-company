# Changelog

## Unreleased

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
  reminder e-mail show them. French titles for omnistate/france's codes (`obligation.<code>`).
- The back office: `DeadlineCrudController` (`/admin/deadlines`, open to `ROLE_ADMIN`, its **Done** action), the
  dashboard card `company_deadlines`.
