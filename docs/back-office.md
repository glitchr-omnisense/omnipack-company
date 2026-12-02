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

### Documents of a deadline

Another package attaches documents to a deadline - a return's worksheet, the statements to send - by registering a
service implementing `Base\Company\Deadline\DeadlineDocumentsInterface` (autoconfigured: tagged
`company.deadline_documents`):

```php
interface DeadlineDocumentsInterface
{
    public function supports(Deadline $deadline): bool;            // asked for each row of the list: keep it cheap
    /** @return list<DeadlineDocument> */
    public function documents(Deadline $deadline): array;          // asked on the deadline's page
}

final readonly class DeadlineDocument
{
    public function __construct(
        public TranslatableInterface|string $label,   // words, '@domain.key', or a TranslatableMessage
        public string $url,
        public string $icon = 'fa-solid fa-file-lines',
    ) {}
}
```

Each document is a button on the deadline's page, after « Modifier » and « Traitée », in the providers' order; a
deadline some provider supports gets a discreet icon on its row of the list (« Documents », `fa-solid fa-paperclip`)
opening that page. The label is translated as every action label of the back office: a string naming its domain
(`'@estate.tax.worksheet'`) or a `TranslatableInterface`; plain words are shown as they are. The addresses are the
provider's - its pages guard themselves. Without any provider, the list and the page are unchanged.

```php
namespace Base\Estate\Tax;

final class TaxDeadlineDocuments implements DeadlineDocumentsInterface
{
    public function __construct(private AdminUrlGenerator $urls) {}

    public function supports(Deadline $deadline): bool
    {
        return str_starts_with((string) $deadline->getObligationKey(), 'france|fr.2072|');
    }

    public function documents(Deadline $deadline): array
    {
        $year = (int) explode('|', (string) $deadline->getObligationKey())[2];

        return [new DeadlineDocument(
            new TranslatableMessage('tax.worksheet', ['year' => $year], 'estate'),
            $this->urls->setController(OrganisationCrudController::class)->setAction('taxReturn')->set('year', $year)->generateUrl(),
            'fa-solid fa-file-invoice',
        )];
    }
}
```

A package where omnipack/company is optional registers it only when `interface_exists(DeadlineDocumentsInterface::class)`.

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
