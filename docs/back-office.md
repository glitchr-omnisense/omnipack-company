---
title: The back office
order: 38
---

# The back office

The screens are loaded only when omnipack/admin is installed (it is required).

## The settings page

The field « SIREN de la société » (`company.siren`), from `CompanySettingsSection`
([The site's company](usage-company.md)).

## The deadlines

| CRUD | Slug | Actions of its own |
|---|---|---|
| `Base\Company\Controller\Admin\Crud\DeadlineCrudController` | `deadlines` | **Traitée** (`markDone`, `POST /admin/deadlines/{entityId}/done`): the next occurrence marked done; **Calculer les obligations** (`syncObligations`, `POST /admin/deadlines/sync`, with an obligation register): the computed obligations written again |

Open to `ROLE_ADMIN` (`#[OpenToAdmins(actions: ['markDone'])]`), not only the
super-administrator. Fields: the title and the date (required), every year, the company's SIREN
(`SirenType`; empty: the site's own), « Traitée pour le » (`doneFor`: emptied, the occurrence
is reopened), the notes. Listed by date; filters on every year and the date. The labels are the
`company` domain's (`admin.deadline.*`), the screen's name the `entities` domain's
(`company.deadline`).

## The dashboard card

`company_deadlines` (`Base\Company\Admin\Widget\NextDeadlinesWidgetType`, in the "+ Add widget"
palette): the overdue deadlines first, in red (« en retard de N jours ») until marked done, then the
next, the closest first, each with its date, the days left (in red from
7 days) and the SIREN of a company that is not the site's own; links to add one and to the list.
Its title is `company_widget.deadlines` (the `admin` domain).

```php
MenuItem::block('company_deadlines', 'company_widget.deadlines', 'fa-solid fa-calendar-day')->setSize(2)->setParams(['limit' => 5]);
```

| Parameter | Default | Effect |
|---|---|---|
| `limit` | `5` | the rows shown |
