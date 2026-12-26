=== E-Mail Check for AcyMailing ===
Contributors: heklaterriol
Tags: acymailing, newsletter, spam, subscribers, email
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find suspicious AcyMailing subscribers and reject obvious junk at signup.

== Description ==

E-Mail Check for AcyMailing rates your newsletter subscribers and lists the suspicious ones together with the reasons. You decide what happens: delete, deactivate or mark as safe. Nothing is removed automatically.

* Checks syntax, mail domain (DNS), disposable domains, common typos, bounces and patterns in address and name
* Your own exceptions, blocklist and name rules
* Optional signup protection for AcyMailing, WordPress and WooCommerce
* Optional weekly or monthly scan with e-mail notification
* Single address test and action log

No verification service is used and no subscriber data is sent to third parties. Only DNS lookups for e-mail domains are made through your server's resolver.

A result is an indication, not proof. Mailbox existence is not checked.

This plugin is an independent project and is not affiliated with or endorsed by Acyba, the maker of AcyMailing.

== Installation ==

1. Install and activate AcyMailing.
2. Install and activate this plugin.
3. Back up your database, then open Tools > E-Mail Check for AcyMailing and start a scan.

== Frequently Asked Questions ==

= Are subscribers deleted automatically? =

No.

= Which data does the plugin store? =

E-mail addresses (and names in the result list) in its own database tables. Log entries are kept for 90 days by default. Deleting the plugin removes its data.

== Changelog ==

= 1.0.0 =
* First release.

== Credits ==

Disposable domain list: https://github.com/disposable-email-domains/disposable-email-domains (CC0).
