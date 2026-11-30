---
title: Installation
order: 10
---

# Installation

## Requirements

What `composer.json` requires: PHP 8.2 or later, `omnisense/omnibase` 7.1 or later (7.x),
`omnibridge/symfony` 3.1 or later, `omnipack/admin` 2.1 or later, and Symfony's `cache-contracts`,
`config`, `console`, `dependency-injection`, `form`, `http-kernel`, `mailer`, `security-bundle` and
`validator` 7 or 8. The persistence is the site's (`omnibridge/doctrine` or `omnibridge/eloquent`).

Suggested: `omnisense/omnistate` 1.1 with `omnistate/france` for the legal and tax obligations
([Legal and tax obligations](obligations.md)), and with a register of French companies
(`omnistate/annuaire-entreprises`), for the company's identity from its SIREN. The bundle
requires no provider: without omnistate, `SiteCompany` gives the SIREN alone.

## The bundle

```bash
composer require omnipack/company
```

```php
// config/bundles.php
return [
    // ...
    Base\BaseBundle::class => ['all' => true],
    Base\Admin\AdminBundle::class => ['all' => true],
    Base\Company\CompanyBundle::class => ['all' => true],
];
```

`CompanyBundle` extends the core's `AbstractBaseBundle`: its `build()` maps `src/Entity` to
`App\Entity\Company\*` (an application's `App\Entity\Company\Deadline` extending the bundle's
is used in its place), its `templates/` is the `@Company` namespace. The extension loads
`config/services.php` and turns the `company:` tree into parameters
([Configuration reference](configuration.md)). There are no public routes; the back office's
come from omnipack/admin's loader.

## The schema

One table, `company_deadline`:

```bash
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

| Column | Type |
|---|---|
| `id` | int, auto increment |
| `title` | varchar(160) |
| `dueOn` | date |
| `yearly` | boolean |
| `notes` | text, nullable |
| `siren` | varchar(9), nullable |
| `doneFor` | date, nullable |
| `remindedFor` | date, nullable |
| `remindedDays` | smallint, nullable |
| `onlineRemindedDays` | smallint, nullable |
| `obligationKey` | varchar(190), nullable, unique |
| `office` | varchar(190), nullable |
| `form` | varchar(64), nullable |
| `legalBasis` | text, nullable |
| `sourceUrl` | varchar(255), nullable |
| `onlineDueOn` | date, nullable |
| `confirmed` | boolean (existing rows: true) |
| `conditionText` | text, nullable |
| `registerNote` | text, nullable |

A site on omnibridge/eloquent makes it with `omnibridge:schema:update --force`.

### From omnipack/estate's deadlines

omnipack/estate held the deadlines before (`estate_deadline`, one organisation each). A site
moving to this bundle copies its rows, each organisation becoming its SIREN, then drops the
old table - in MySQL:

```sql
INSERT INTO company_deadline (id, title, dueOn, yearly, notes, siren)
    SELECT d.id, d.title, d.dueOn, d.yearly, d.notes, NULLIF(REPLACE(o.siren, ' ', ''), '')
    FROM estate_deadline d LEFT JOIN estate_organisation o ON o.id = d.organisation_id;
DROP TABLE estate_deadline; -- its foreign key first
```

## The cron

```crontab
0 8 * * *  php /srv/app/bin/console company:deadlines:remind -v >> /srv/app/var/log/cron.company-deadlines-remind.log 2>&1
```

Once a day is what the steps are counted in; running it more often sends nothing more
([Reminders](reminders.md)).

## The dashboard and the menu

```php
// App\Controller\Admin\DashboardController
public function configureWidgetItems(): iterable
{
    yield MenuItem::block('company_deadlines', 'company_widget.deadlines', 'fa-solid fa-calendar-day')->setSize(2)->setParams(['limit' => 5]);
    yield MenuItem::section('La société', 'fa-solid fa-landmark')->setSubItems([
        MenuItem::linkToCrud(\Base\Company\Entity\Deadline::class, 'Échéances', 'fa-solid fa-calendar-day'),
    ]);
}
```

The settings page needs nothing: its section is autoconfigured.
