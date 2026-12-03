---
title: Configuration reference
order: 40
---

# Configuration reference

## `company:`

`Base\Company\DependencyInjection\CompanyConfiguration`:

```yaml
company:
    reminders:

        # How many days before a deadline its reminder goes out: one e-mail at each of these steps (company:deadlines:remind, daily).
        days:

            # Default:
            - 30
            - 7
            - 1

        # Who is reminded: every account reaching this role (security.role_hierarchy).
        role:                 ROLE_ADMIN
```

| Option | Type | Default | Effect |
|---|---|---|---|
| `reminders.days` | list of int, 0 or more | `[30, 7, 1]` | the steps before a deadline; `0` adds the day itself, `[]` sends nothing |
| `reminders.role` | string | `ROLE_ADMIN` | the role the reminded accounts reach |

Every key is optional; the file can be left out.

## Parameters

`company.reminders`, `company.reminders.days`, `company.reminders.role` (the core's
`AbstractBaseExtension::setConfiguration()`).

## Settings

| Path | Written by | Read by |
|---|---|---|
| `company.siren` | the settings page | `SiteCompany::siren()` |
| `company.tax_regime`, `company.vat_regime`, `company.closing`, `company.has_employees`, `company.owns_property`, `company.options.<key>` (the registers' options: `unfurnished_homes_only`, `approval_months`, `turnover`, `corporate_tax`, `vat_last_year`, `cfe_last_year`, `cvae_last_year`, `vat_due_day`, `headcount`, `capital_income`, `capital_income_month`) | the settings page (with an obligation register) | `CompanyObligations` ([Legal and tax obligations](obligations.md)) |

## Services

`config/services.php` autowires and autoconfigures every class of `src/`, except
`DependencyInjection/`, `Entity/`, `Model/`, `Siren.php` and the bundle class; when
omnipack/admin is there, `Controller/Admin/` (tagged `controller.service_arguments`), `Admin/`
and `Settings/` too.

| Service | Role |
|---|---|
| `Base\Company\Service\SiteCompany` | the SIREN, the register identity |
| `Base\Company\Service\Deadlines` | the deadlines in the order they come |
| `Base\Company\Service\DeadlineReminders` | the reminders (`$days`, `$role` from the parameters) |
| `Base\Company\Service\CompanyObligations` | the profile and the computed obligations (omnistate) |
| `Base\Company\Service\DeadlineSync` | the obligations written as deadlines |
| `Base\Company\Command\DeadlinesSyncCommand` | `company:deadlines:sync` |
| `Base\Company\Command\DeadlinesRemindCommand` | `company:deadlines:remind` |
| `Base\Company\Form\SirenType` | the SIREN field |
| `Base\Company\Settings\CompanySettingsSection` | the settings page's field |
| `Base\Company\Admin\Widget\NextDeadlinesWidgetType` | the dashboard card |
| `Base\Company\Controller\Admin\Crud\DeadlineCrudController` | the deadlines' screen |
