# omnipack/company

The company behind a site built on [omnisense/omnibase](https://github.com/glitchr-omnisense/omnibase),
and the dates it must not miss. It is a Symfony bundle (`Base\Company\CompanyBundle`) on the
core 7.1 or later, through omnibridge/symfony, with omnipack/admin for its back office.

What it gives a site:

- **The SIREN on the settings page** (`/admin/settings`, the setting `company.siren`): typed
  as people write it, kept as its nine digits, refused unless its check digit holds.
- **The site's company** (`Base\Company\Service\SiteCompany`): its SIREN and - with
  omnisense/omnistate installed - its identity as the registers hold it: legal name, legal
  form, head office, creation date. Kept a day; a register that does not answer never breaks
  a page.
- **Deadlines** (`Base\Company\Entity\Deadline`, table `company_deadline`): typed by hand in
  the back office, each with its date, whether it comes back each year, notes, and the
  company it concerns where a site holds several. The next date is computed; an occurrence
  marked done is reminded no more.
- **Reminders**: `company:deadlines:remind`, run daily, e-mails the administrators 30, 7 and
  1 days before each deadline (configurable), once per step.
- **The back office**: the deadlines' screen (`/admin/deadlines`) and the dashboard card
  `company_deadlines`.

- **Legal and tax obligations** (with omnisense/omnistate 1.1 and `omnistate/france`): the
  company's calendar computed from its profile - the legal form and creation date the registers
  give, the tax and VAT regimes, the closing day... typed on the settings page - and written as
  deadlines (`company:deadlines:sync`), reminded like the others.

## How this manual is organised

- [Installation](installation.md): requirements, the bundle, the schema, the cron, the
  dashboard.
- [Deadlines](concepts.md): the entity, its next date, done and reminded, the queries.
- [The site's company](usage-company.md): the SIREN setting, `SiteCompany`, the registers.
- [Legal and tax obligations](obligations.md): the profile, the sync, the computed rows.
- [Reminders](reminders.md): the command, who receives what and when, the e-mail.
- [The back office](back-office.md): the settings field, the screen and its action, the card.
- [Configuration reference](configuration.md): `company:`, the parameters, the services.
- [Testing](testing.md): the suite and what each test checks.
