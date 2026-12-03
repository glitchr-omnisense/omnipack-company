---
title: Legal and tax obligations
order: 32
---

# Legal and tax obligations

With omnisense/omnistate 1.1 and an obligation register (`omnistate/france`), the company's legal
and tax calendar is computed from its profile and written as `Deadline` rows: the list, the
dashboard card, **Traitée** and the reminders treat them as the deadlines typed by hand. Without
them, nothing here shows and nothing fails.

## The profile

`Base\Company\Service\CompanyObligations` builds omnistate's `ObligationQuery` from:

| From | What |
|---|---|
| the registers, by the SIREN (`SiteCompany::identity()`) | the legal form's code (`CompanyIdentity::$legalFormCode`, INSEE's category: `6540` an SCI, `5499` a SARL) and the creation date |
| `company.tax_regime` | `income_tax` or `corporate_tax`; empty: the register's default for the legal form |
| `company.vat_regime` | `none` (the default), `simplified`, `normal_monthly`, `normal_quarterly` |
| `company.closing` | the financial year's closing day, `MM-DD`; empty: `12-31` |
| `company.has_employees`, `company.owns_property` | booleans; empty: no |
| `company.options.<key>` | the options of the obligation registers installed, by the register's own key (below) |

The settings page shows these fields beside the SIREN (`CompanySettingsSection`) only when an
obligation register is installed; the tax regime's help names the legal form the register gives.

### The registers' options

`CompanyObligations::REGISTER_OPTIONS` lists, by register name, the options each reads beyond the
profile; `offeredOptions()` keeps those of the registers installed (`Omnistate::obligationRegistry($name)`),
so a field shows only when a register that uses it is there. Every one is optional: left empty, it
is not given, and the register returns the obligations depending on it with a `condition`.

| Key (`company.options.<key>`) | Field | omnistate/france reads it as |
|---|---|---|
| `unfurnished_homes_only` | switch | it only lets unfurnished homes: outside the CFE and the CVAE |
| `approval_months` | 1 to 12 months | the statutes' time to approve the accounts (an SCI, a SAS with several partners); empty: six, with a condition |
| `turnover` | amount, € excl. VAT | the **last financial year closed**'s turnover: the CVAE (return above 152,500 €, payment above 500,000 €), an SCI's CFE from 100,000 € of receipts |
| `corporate_tax` | amount, € | the corporate tax of the **last financial year closed**: no instalment at 3,000 € or less |
| `vat_last_year` | amount, € | the VAT of the **previous year** (simplified regime): no instalment under 1,000 € |
| `cfe_last_year` | amount, € | the CFE of the **previous year**: an instalment in June from 3,000 € |
| `cvae_last_year` | amount, € | the CVAE of the **previous year**: two instalments above 1,500 € |
| `vat_due_day` | the 15th to the 24th | the day of the month the company's professional account gives for its VAT; empty: the 15th, unconfirmed |
| `headcount` | whole number | employees: the DSN on the 5th from 50, on the 15th below |
| `capital_income` | switch | at corporate tax, it pays dividends or interest: the IFU (2561) and the 2777 due; off: both left out (omnistate/france 1.2) |
| `capital_income_month` | January to December | the month it pays them each year: the 2777 on the 15th of the next |

Amounts are typed in euros (two decimals at most) and given as numbers; whole numbers as integers.
The figures of a year are to be typed again when the next one closes: the bundle does not age them.

`query(?$today)` asks the twelve months from `$today`; `upcoming(?$today)` the obligations, earliest
first. Each gives `null` when it cannot - no register, no SIREN, no legal form or creation date
from the registers, a profile no register supports, a register failing - and `unavailable()` says
why.

## The sync

`Base\Company\Service\DeadlineSync::sync(?$today): SyncReport`, run by:

- `bin/console company:deadlines:sync [--date=Y-m-d]`;
- `company:deadlines:remind`, before it reminds (`--no-sync` to skip it; a `--dry-run` does not sync);
- **Calculer les obligations** on the deadlines' list (`POST /admin/deadlines/sync`).

| Rule | |
|---|---|
| one row per obligation | found again by its key `<register>\|<code>\|<period>` (`obligationKey`, unique) - code and period identify an obligation in a register's answer: a second run adds nothing; a pair a register repeats is written once and logged (a warning), never dropped silently |
| a date corrected | a newer register moving a date updates the row (`Deadline::moveTo()`): done and reminded follow the new date |
| an obligation gone | a computed row no longer given (the profile changed) is removed, unless it is done or past |
| nothing computed | nothing is removed (`SyncReport::$skipped` says why) |
| hand-typed rows | never touched |
| each row | not yearly (each year's occurrence is a row), the site's SIREN, the register's texts as they come |
| the texts | asked in the site's language (`framework.default_locale`, `CompanyObligations::locale()`: omnistate's `ObligationQuery::$locale`), English where a register lacks it; omnistate owns them - a sync rewrites the title, office, legal basis and condition of the rows it holds, their state and notes kept |

`SyncReport`: `added`, `updated`, `removed`, `unchanged`, `skipped`.

## What a computed row keeps

| Column | |
|---|---|
| `obligationKey` | the key above; null for a row typed by hand (`isComputed()`) |
| `office` | who it is owed to |
| `form` | the form's number |
| `legalBasis` | the texts |
| `sourceUrl` | the official page the rule was checked on |
| `onlineDueOn` | the later date online, when it differs |
| `confirmed` | false: the usual date, not yet published for that year - shown « date usuelle, à confirmer » |
| `conditionText` (`condition`) | what it depends on that the profile did not tell - shown « sous condition » |
| `registerNote` | the register's note (how the date was found, a reform under way): on the detail and edit pages and in the reminder; « note » in the list's « À savoir ». Not the administrator's `notes` |

In the back office a computed row's title, date, every-year and company are read-only (the sync
rewrites them); its notes and **Traitée** are the administrator's. Its edit and detail pages say
where it comes from, the office, the form, the date online, an unconfirmed date, the condition and
the source. The list shows the date online, « date usuelle, à confirmer » and « sous condition » in a
column of their own (« À savoir », `admin.deadline.marks`), « en retard » first for one gone past and not done; the dashboard card the last two. The reminder e-mail shows the office, the form, the
date online, the notices, the legal basis and a link to the source.

## Cron

```crontab
0 8 * * *  php bin/console company:deadlines:remind -v   # syncs first
```

## Checking on impots.gouv.fr

With omnistate/france's `TaxAccount` (omnisense/omnistate 1.2), the deadlines' list has a global
action « Vérifier sur impots.gouv » (`DeadlineCrudController::checkFilings`, `/admin/deadlines/check`).

- Opened, the page asks impots.gouv.fr for a sign-in and shows its image to copy, with the e-mail
  address and password of the company's professional space; the sign-in's state waits in the
  session (`company.filing_check`), for that one check.
- Posted, `Service\FilingCheck::check()` signs in once with what was typed - sent to impots.gouv.fr
  alone, kept nowhere - reads the filings of the year before and the year after today, and marks
  done each computed deadline whose key (`france|<code>|<period>`) the account shows filed or paid.
  A flash says which; rows typed by hand are never touched.
- Refused (identifiers, image, access suspended) or unreadable (a page that changed): a warning,
  nothing marked. Never retried by the site: too many attempts suspend the account's access.
- Without omnistate/france, or without the site's SIREN, the action is not offered
  (`FilingCheck::isAvailable()`).
