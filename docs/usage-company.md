---
title: The site's company
order: 30
---

# The site's company

## The SIREN setting

The settings page (`/admin/settings`) carries the field « SIREN de la société », declared by
`Base\Company\Settings\CompanySettingsSection` (omnipack/admin's `SettingsSectionInterface`,
priority 80: after the business section). Its path is `company.siren`
(`SiteCompany::SIREN`), its form type `Base\Company\Form\SirenType`:

- shown in groups of three (`552 032 534`), typed with spaces, dots or none;
- stored as its nine digits (`552032534`);
- refused unless it is nine digits whose last is the Luhn check digit
  (`company.siren.invalid`, the `validators` domain);
- optional: empty is no SIREN.

A site may set it in its fixtures:

```php
$settingBag->set(SiteCompany::SIREN, '552032534');
```

## `SiteCompany`

`Base\Company\Service\SiteCompany`:

| Method | Gives |
|---|---|
| `siren(): ?string` | the setting's nine digits; null when none is typed or what is stored is not a SIREN |
| `hasRegisters(): bool` | whether omnisense/omnistate is installed |
| `identity(?string $siren = null): ?CompanyIdentity` | the register identity of a SIREN, the site's own by default |

`Base\Company\Model\CompanyIdentity` is read only: `siren`, `legalName`, `legalForm` (its
label, « Société civile immobilière »), `headOffice` (the address on one line, as the register
writes it), `createdOn`, `legalFormCode` (`6540`), `legalFormShort` (`SCI`, when the register has
it), `street`, `postcode`, `city` (the head office's, in the register's capitals), `readAt` (when the
register gave it).

`SiteCompany::remembered($cache, $siren)` gives the identity as it was last kept, from the cache
alone, without asking the register: for code that must not build `SiteCompany` (a value resolved
while the container builds the services that read it).

```twig
{# a controller passes site_company.identity() #}
{% if identity %}{{ identity.legalName }} — {{ identity.legalForm }} — SIREN {{ identity.siren }}{% endif %}
```

### The registers

`SiteCompany` takes `Omnistate\Omnistate` when omnisense/omnistate is installed (an optional
constructor argument: nothing to configure) and asks it `company($siren)`. The answer is kept
a day in the application's cache (`company.identity.v3.<siren>`), and its last good answer
without end (`company.identity.last.<siren>`). A register that does not answer - a timeout, its
usage policy holding the call, no register of French companies installed - gives that last good
answer (asked again a quarter of an hour later) and a warning in the log, `null` only when it
never answered; never an exception. A SIREN the register does not know gives `null`.
