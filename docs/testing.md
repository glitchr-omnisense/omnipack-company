---
title: Testing
order: 60
---

# Testing

## The suite

```bash
vendor/bin/phpunit                                                                     # checked out on its own
docker exec -w /srv/app/vendor/omnipack/company <site>-web-1 php /srv/app/vendor/bin/phpunit --do-not-cache-result   # in a site's container
```

`tests/bootstrap.php` registers the test namespace and this checkout's classes on the
autoloader it finds (its own `vendor/`, the current directory's, the application's), and the
classes of the omnipack/* packages it requires or suggests, read beside the checkout.

```
.................................................                          49 / 49 (100%)

OK (49 tests, 229 assertions)
```

## What each test checks

- `tests/Entity/DeadlineTest.php` - a coming deadline is itself (on the day too) and its days
  left; a yearly one gone past is the same day of a later year; a one-off gone past stays past;
  a yearly occurrence marked done moves on to the next year, a one-off marked done is done; the
  time of a date is left out; the SIREN kept as its digits, empty the site's own.
- `tests/Settings/SirenSettingTest.php` - the section puts `company.siren` on the settings
  page as a `SirenType`; typed with spaces, dots or none it is stored as its digits, empty is
  null, La Poste's is accepted, a wrong key, eight digits or letters are refused with
  `company.siren.invalid`; a stored SIREN is shown in groups of three; `SiteCompany` reads the
  setting, a stored value that is not a SIREN is none, no identity without omnistate.
- `tests/Service/SiteCompanyTest.php` (with omnisense/omnistate) - the identity from a register
  (legal name, form, head office, creation date) and kept, the register asked once; a register
  that does not answer gives none and the SIREN still; no SIREN, no question.
- `tests/Command/DeadlinesRemindCommandTest.php` - `company:deadlines:remind` as the cron runs
  it: the administrators (a super-administrator and an administrator, not a member) e-mailed 30
  days before, from omnibase's mail sender, about the deadline, the site's own SIREN; run again
  the same day, nothing; between two steps, nothing; 7 days before, again; a day missed caught
  up by one e-mail; nothing for an occurrence marked done; a yearly one reminded again the next
  year; a dry run sends and remembers nothing.
- `tests/Service/DeadlineSyncTest.php` (with omnisense/omnistate 1.1) - a fake obligation register
  in place of omnistate/france: the obligations written once, a second sync adding nothing, the
  hand-typed row untouched, the query made of the register's legal form and creation date and the
  settings (an empty tax regime the form's default, the options, twelve months ahead); a corrected
  date moving the row with its done and reminded state and its notes; a re-sync rewriting the texts
  (another language) with the state and notes kept; the query asked in the site's language; an obligation gone removed
  unless done or past; nothing touched when nothing can be computed; the settings page asking
  what the calendar depends on; the reminder with the register's French title, the office, an unconfirmed date, the
  condition, the legal basis and the source.
- `tests/Controller/CrudRequiredFieldsTest.php` - on omnipack/admin's `CrudFieldsTestCase`:
  the title and the date required, the SIREN, the date handled and the notes optional.
- `tests/Controller/DeadlineDocumentsTest.php` - a fixture `DeadlineDocumentsInterface`: its documents are buttons on
  the page of the deadline it supports (label, address, icon, after the page's own), none on another; the row of a
  supported deadline has the « Documents » icon opening its page; without a provider the list and the page keep their
  actions; the interface autoconfigured with the tag `company.deadline_documents`.

The tests need no database: the persistence is in memory (`tests/InMemoryPersistence.php`,
the core's `UnitOfWork` and `Repositories` over arrays).

## In a site's tests

A functional test signs an administrator in and opens `/admin/settings` (the field
`…[company-siren][value]`), `/admin/deadlines`, `/admin` (the card `.company-deadlines`); it
calls `DeadlineReminders::remind()` and reads the e-mails queued on the messenger's transport.
