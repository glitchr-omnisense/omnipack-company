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
| `company.options.unfurnished_homes_only` | omnistate/france's option: an SCI letting unfurnished homes only is outside the CFE and the CVAE |
| `company.options.approval_months` | omnistate/france's option, 1 to 12: the statutes' time to approve the accounts; empty: six months, with a condition |

The settings page shows these fields beside the SIREN (`CompanySettingsSection`) only when an
obligation register is installed; the tax regime's help names the legal form the register gives.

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
| one row per obligation | found again by its key `<register>\|<code>\|<period>` (`obligationKey`, unique): a second run adds nothing |
| a date corrected | a newer register moving a date updates the row (`Deadline::moveTo()`): done and reminded follow the new date |
| an obligation gone | a computed row no longer given (the profile changed) is removed, unless it is done or past |
| nothing computed | nothing is removed (`SyncReport::$skipped` says why) |
| hand-typed rows | never touched |
| each row | not yearly (each year's occurrence is a row), the site's SIREN, the register's title - in the site's language when the bundle has words for its code (`obligation.<code>`, the `company` domain), else the register's |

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

In the back office a computed row's title, date, every-year and company are read-only (the sync
rewrites them); its notes and **Traitée** are the administrator's. Its edit and detail pages say
where it comes from, the office, the form, the date online, an unconfirmed date, the condition and
the source. The list adds the date online, « date usuelle, à confirmer » and « sous condition » to
the title; the dashboard card the last two. The reminder e-mail shows the office, the form, the
date online, the notices, the legal basis and a link to the source.

## Cron

```crontab
0 8 * * *  php bin/console company:deadlines:remind -v   # syncs first
```
