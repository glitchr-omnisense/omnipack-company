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
.................................                                 33 / 33 (100%)

OK (33 tests, 102 assertions)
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
- `tests/Controller/CrudRequiredFieldsTest.php` - on omnipack/admin's `CrudFieldsTestCase`:
  the title and the date required, the SIREN, the date handled and the notes optional.

The tests need no database: the persistence is in memory (`tests/InMemoryPersistence.php`,
the core's `UnitOfWork` and `Repositories` over arrays).

## In a site's tests

A functional test signs an administrator in and opens `/admin/settings` (the field
`…[company-siren][value]`), `/admin/deadlines`, `/admin` (the card `.company-deadlines`); it
calls `DeadlineReminders::remind()` and reads the e-mails queued on the messenger's transport.
