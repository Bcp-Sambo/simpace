# SIMPace

![SIMPace: send SMS from WordPress through your own SIM](docs/images/banner.jpg)

**Send SMS broadcasts from a real SIM card in a spare Android phone, through your own WordPress site.**
Free and open source (GPL-2.0-or-later). By [Kabiru Sambo](https://simpace.bubblebotsolutions.com).

SIMPace is a WordPress plugin. You install the open-source [SMSGate](https://github.com/capcom6/android-sms-gateway)
app on a dedicated Android phone, connect it to SIMPace, then write messages in WordPress and send them to groups
of contacts. SIMPace releases the messages a few at a time, follows delivery reports, retries temporary failures
and shows you what happened. It is not tied to any kind of organisation: churches, clubs, schools, shops and small
businesses use the same features.

> **Not affiliated with or endorsed by the SMSGate / capcom6 project.** SIMPace is an independent client of
> SMSGate's public API. No SMSGate code is bundled.

Current version: **0.9.1** (pre-release). See [docs/status.md](docs/status.md) for what has and has not been tested.

## Screenshots

| | |
| --- | --- |
| ![Dashboard](.wordpress-org/screenshot-1.png)<br>Dashboard | ![Compose](.wordpress-org/screenshot-2.png)<br>Compose, with merge tags and a phone preview |
| ![Campaign](.wordpress-org/screenshot-3.png)<br>Per-recipient delivery | ![Contacts](.wordpress-org/screenshot-4.png)<br>Contacts and groups |
| ![Inbox](.wordpress-org/screenshot-5.png)<br>Inbox with STOP opt-out | ![Reports](.wordpress-org/screenshot-6.png)<br>Reports |
| ![Health](.wordpress-org/screenshot-7.png)<br>Health | ![Settings](.wordpress-org/screenshot-8.png)<br>Settings |

The screenshots use the built-in mock gateway and made-up demo contacts.

## What it does

| Area | Features |
| --- | --- |
| Contacts | Add, edit, search, opt out, bulk actions, CSV import with preview and per-row errors, CSV export. Phone numbers are normalised to E.164 (default country code +234, configurable). |
| Groups | Create groups, add people by search or by typing a name and number, remove them. |
| Compose | Live SMS segment counter, phone preview, recipient preview, **merge tags** (`{first_name}`, `{last_name}`, `{name}`, `{group}`, with `{first_name\|friend}` fallbacks), saved **templates**, and a **confirm step** that shows how many people will receive the message. |
| Scheduling | Send now or at a chosen time. Scheduled campaigns can be sent early or cancelled. |
| Sending | A paced queue on WP-Cron (20 per tick, back-pressure at 100), quiet hours, message expiry (TTL), pause, resume and cancel. |
| Delivery | Webhooks from the phone report sent, delivered and failed. Temporary failures are retried (default 2 retries); permanent ones such as an invalid number are not. Every failure shows its reason. |
| SIM watch | If several messages in a row fail with a phone radio error (typically no airtime or no signal), sending pauses and you are alerted by banner and email. |
| Inbox | Replies from contacts appear as conversations (SMS, and MMS text such as RCS fallbacks and picture messages). A reply that is exactly `STOP` (or another configured keyword) opts the person out and cancels their queued messages. |
| Phone watch | Every 5 minutes SIMPace checks when the gateway last saw the phone. Sidebar status, banner and one email per outage if it goes quiet. |
| Reports | Delivery rate, messages per day, why messages failed and a per-campaign table for any date range, with CSV export. |
| Health | One screen that checks the gateway login, queue runner, webhooks, stuck messages and failure rate, with plain fixes and ready-to-copy cron job commands. |
| WooCommerce (optional) | Copy paid customers' billing name and phone into contacts, only after you confirm you have permission to message them. |
| Privacy | WordPress personal data exporter and eraser, retention setting for logs, and an uninstall option that removes all data. |
| Developer | `simpace_send()` and `simpace_send_to_group()`, hooks and filters. See [docs/developer-api.md](docs/developer-api.md). |

## What it is built on

SIMPace is a thin, careful layer over open-source software. It does not run any server of its own and there is no
SIMPace account.

**Needed to send messages**

| Component | Role | License |
| --- | --- | --- |
| [SMSGate](https://github.com/capcom6/android-sms-gateway) (capcom6) | The Android app that sends the SMS from your SIM, and its cloud or self-hosted API. SIMPace talks to its public HTTP API. | Apache-2.0 |
| [WordPress](https://wordpress.org) | The platform. Uses its REST API, roles and capabilities, WP-Cron, options, `$wpdb` and the privacy tools. | GPL-2.0-or-later |
| PHP 7.4+ with libsodium | The gateway password is encrypted with libsodium (`sodium_crypto_secretbox`), which ships with PHP. | PHP License |
| [WooCommerce](https://woocommerce.com) (optional) | Only used for the customer sync, and only if it is active. | GPL-3.0-or-later |

**Bundled in the admin interface** (details and versions in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md))

[Vue 3](https://vuejs.org) (MIT), [Tailwind CSS](https://tailwindcss.com) (MIT, build time, only generated CSS
ships) and the [Inter](https://rsms.me/inter/) variable font (SIL OFL 1.1, self-hosted). Nothing is loaded from a CDN.

**Build and test tools (not shipped)**: Vite, PostCSS, Autoprefixer, PHPUnit, WordPress Coding Standards and
PHPCompatibility.

## Where your data goes

SIMPace connects to **one** external service: the SMS gateway you configure in Settings (by default the SMSGate cloud
at `https://api.sms-gate.app`, or your own private SMSGate server). For each message it sends the recipient number,
the message text and your gateway login. Nothing is sent until you confirm a send. Contacts, messages and logs stay in
your WordPress database. No analytics, no telemetry, no third-party scripts or fonts.

## Honest limits and your responsibility

* A normal SIM is not a bulk-SMS service. Mobile networks may limit, flag or block a SIM that sends too much,
  especially promotional messages. The defaults are deliberately slow. Use a dedicated SIM, send modest volumes and
  message only people who expect to hear from you.
* The phone must stay on, charged, online and have airtime. There is no delivery guarantee.
* **SIMPace does not make you legally compliant by itself.** Rules on consent, opt-out and promotional messaging
  differ by country (for example the NDPA 2023 and NCC rules in Nigeria, or TCPA and GDPR elsewhere). You are
  responsible for having permission to message your contacts and for following the law and your carrier's terms.
  SIMPace helps by recording a consent source for each contact, honouring `STOP`, and excluding opted-out contacts from
  every send.

## Install

1. Install it from the WordPress plugin directory once it is listed, or download the release zip from the
   [Releases page](https://github.com/Bcp-Sambo/simpace/releases) and use **Plugins > Add New > Upload Plugin**. Then activate it.
2. Open **SIMPace** in the admin menu and follow the **Setup guide**.
3. Install SMSGate on the phone, create a login in the app, enter it in **Settings** and press **Test connection**.
4. Press **Register with gateway** (needs HTTPS) so delivery reports and replies reach your site.
5. Open **Health** and set up the real cron job it shows you.

Requirements: WordPress 6.2+, PHP 7.4+, HTTPS for delivery reports. You can define `SIMPACE_GATEWAY_USER` and
`SIMPACE_GATEWAY_PASS` in `wp-config.php` instead of saving the login in the database.

## Develop

```powershell
git clone https://github.com/Bcp-Sambo/simpace.git
cd simpace
composer install          # PHPUnit, PHPCS + WordPress standards (dev only)
npm install
npm run build             # builds the Vue app into assets/app/
vendor/bin/phpunit        # unit tests for the pure logic
vendor/bin/phpcs          # WordPress coding standards
php bin/make-pot.php      # languages/simpace.pot
bash bin/make-zip         # dist/simpace-<version>.zip
```

On Windows/Laragon, Composer may need the zip extension: `php -d extension=zip composer.phar install`.
`assets/app/` is generated and not committed; run `npm run build` before using a checkout.

**Testing without a phone.** Set the gateway driver to **Mock** (available only when `WP_DEBUG` is on or
`SIMPACE_ENABLE_MOCK` is defined). The mock never contacts a network. By the last two digits of the number: `99`
fails once with `RESULT_RIL_GENERIC_ERROR` and then succeeds on retry, `00` fails with "Invalid number", `77` is
sent but never delivered, anything else is delivered. Settings has **Load demo data**.

**Layout.** `includes/` is PHP: the REST API (`class-rest.php`), the queue, gateway drivers (`gateways/`) behind the
`SIMPace_Gateway` interface, and pure logic covered by `tests/unit/`. `src/` is the Vue 3 + Tailwind admin app with
styles scoped to `#simpace-app`. Conventions: REST namespace `simpace/v1`, prefix `simpace_`, text domain `simpace`.

## Security

See [SECURITY.md](SECURITY.md) for how the plugin is protected and how to report a vulnerability privately.
Please do not open a public issue for a security problem.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) and the [Code of Conduct](CODE_OF_CONDUCT.md).

## License and trademark

The code is GPL-2.0-or-later. See [LICENSE](LICENSE). The SIMPace name and logo are trademarks of Kabiru Sambo;
see [TRADEMARKS.md](TRADEMARKS.md) for how they may be used, and what to do if you make a fork.
