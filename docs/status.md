# SIMPace status: done, tested and open

Version 0.9.1 (pre-release). Last updated 2026-12-15.

## Built

**Milestone 1:** settings with connection test and encrypted gateway password, contacts, groups, CSV import and export,
composer with live segment counter and a confirm step, paced WP-Cron queue (20 per tick, back-pressure at 100), quiet
hours, expiry, retries, webhook delivery tracking (secret in the address, rate limit, size cap, optional HMAC,
idempotent), campaigns, logs with CSV export, dashboard, setup guide, `simpace_send()`.

**Milestone 2:** merge tags, scheduling, templates, inbox with STOP opt-out, SIM watch (pause and alert on radio
failures), health screen with cron instructions, WooCommerce customer sync, WordPress privacy exporter and eraser,
clean uninstall.

**Milestone 3 (started):** reports and CSV export.

**Added after live testing (0.9.1):** phone online/offline watch, MMS replies, campaign refresh button.

## Tested

* PHPUnit: 127 tests, 295 assertions, passing. PHPCS (WordPress standard, PHP 7.4+ compatibility) clean.
* `npm audit` and `composer audit`: no known vulnerabilities at the time of release.
* Every REST route (every method) refused for logged-out users, subscribers, authors and editors.
* Mock gateway end to end: queued, sent, delivered, failed with retry, invalid number, expiry.
* Real SMSGate (cloud mode, real phone): send, `sms:sent` and `sms:delivered` webhooks received, failure with
  `RESULT_RIL_GENERIC_ERROR` retried; an out-of-airtime SIM explained the first failure.
* Admin app checked in a browser: every screen listed above.
* Uninstall: with the setting off nothing is removed; with it on all 7 tables and all `simpace_*` options are removed.
* Privacy: export returns the contact, its messages and replies; erase removes them.
* WooCommerce sync: tested against a stand-in for WooCommerce's order functions, not a real shop.

## Open

* **Not yet tested on a real site:** inbound replies (`sms:received`), the SIM-watch alert email, WooCommerce sync,
  scheduling against a real cron. The field names for inbound replies come from the SMSGate documentation.
* Unverified against the gateway (see `gateway-notes.md`): recipient limit per request, offline TTL behaviour, whether
  cloud mode signs webhooks, exact `RESULT_RIL_*` strings.
* Not tested on a private SMSGate server, with end-to-end encryption on, or with very large imports.
* Screens not yet compared side by side with the designs: Campaigns list, Logs, Setup wizard, Import contacts.
* No independent security audit.
* Not built yet: WP-CLI commands (optional), multi-device support, other gateway drivers, translations.
