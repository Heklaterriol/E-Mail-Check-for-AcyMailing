# E-Mail Check for AcyMailing (Joomla 6)

Finds suspicious AcyMailing subscribers and can reject obvious junk at signup. No verification service is used; only DNS lookups are made. Independent project, not affiliated with Acyba.

## Installation

1. Back up your database. Install AcyMailing.
2. **System > Install > Extensions**: upload `pkg_echfam_1.0.0.zip`.
3. Open **Components > E-Mail Check for AcyMailing**.

## Settings

Rules, exceptions, blocklist, name rules and signup protection (off by default) are in the component **Options**.

For a regular scan create a task under **System > Scheduled Tasks** of type *E-Mail Check for AcyMailing* (e.g. weekly). It never deactivates or deletes anyone.

## Notes

- A result is an indication, not proof. Mailbox existence is not checked.
- Disposable domain list: github.com/disposable-email-domains/disposable-email-domains (CC0).
- Licence: GPL-2.0-or-later.

## Updates

Joomla checks `update.xml` in the GitHub repository `Heklaterriol/email-check-for-acymailing`. For a new release: raise the version in all manifests, build the package, attach it to a GitHub release tagged `v<version>`, then update version, download URL and SHA-256 in `update.xml` on the `main` branch.
