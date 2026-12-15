# Security policy

## Reporting a vulnerability

Please report security problems **privately**, not in a public issue or discussion.

Use GitHub's private vulnerability reporting: open the **Security** tab of this repository and choose
**Report a vulnerability**. Include the plugin version, what you did, what you expected and what happened. If you
can, say whether it needs a logged-in user and which role.

You can expect an acknowledgement within a few days and a fix or a plan as soon as it is understood. Please give us a
reasonable time to release a fix before you publish details. We will credit you in the changelog unless you prefer
not to be named.

Supported versions: the latest release only while the plugin is pre-1.0.

## How the plugin is protected

This is what the code does today. It is a description, not a guarantee; please report anything that does not hold.

**Access control**
* Every REST route (`simpace/v1`) has a `permission_callback` that checks a capability (`simpace_send`,
  `simpace_manage_contacts` or `simpace_settings`, granted to administrators). Logged-out users, subscribers, authors
  and editors are refused on every route; this was verified by calling every registered route (every method) as each
  of those roles before each release.
* State-changing requests from the admin app use WordPress's REST nonce (`X-WP-Nonce`), which protects against CSRF.
* The only public route is the gateway webhook. It is gated by a random secret in its address (compared in constant
  time). A wrong secret returns the same answer as an unknown route. It is rate limited, has a body size limit (64 KB, or
  up to 8 MB only for a downloaded-MMS event, whose attachments are never stored), validates the payload and is
  idempotent. If you set a signing key, the `X-Signature` HMAC and `X-Timestamp`
  (within 5 minutes) are verified as well.

**Data handling**
* All SQL uses `$wpdb->prepare()`; where an `IN (...)` list is built, every value is cast to an integer first.
* Input is sanitised and validated on the server; output in the PHP-rendered page is escaped; the admin app is
  Vue with no `v-html`, so values are escaped by default.
* CSV import accepts only `.csv` or `.txt`, at most 2 MB, rejects binary content, caps the number of rows and reports
  errors per row. CSV exports neutralise cells that start with `=`, `+`, `-` or `@` so a spreadsheet cannot run them.
* The gateway password is encrypted with libsodium (`sodium_crypto_secretbox`, key derived from your WordPress
  salts) before it is stored. It is never returned by the API; the field stays blank. You can instead define
  `SIMPACE_GATEWAY_USER` and `SIMPACE_GATEWAY_PASS` in `wp-config.php` so nothing is stored in the database.
* Credentials, the webhook secret and full message bodies are never written to logs at debug level. Inbound reply text
  is kept out of the event log.
* A confirm step is required before any campaign is sent. Opted-out contacts are excluded from every send.
* The plugin makes no requests except to the gateway you configure. It loads no third-party scripts or fonts.

**Packaging**
* The release zip contains only runtime files (no tests, `node_modules`, `vendor` or source maps).
* The mock gateway can only be selected when `WP_DEBUG` is on or `SIMPACE_ENABLE_MOCK` is defined.
* Dependencies are checked with `npm audit` and `composer audit`; Dependabot is configured for both and for the
  GitHub Actions used in CI.

## Things to know when you deploy

* **Use HTTPS** for your site and for the gateway address. The Health screen warns if the gateway address is plain
  http to a non-local host, because the gateway username and password are sent with every request.
* The webhook secret is part of the webhook address, so it can appear in web server access logs. Treat those logs as
  sensitive, and use **Rotate secret** in Settings if you think it leaked. Setting the optional signing key adds a
  second check.
* If you use the SMSGate cloud, message text passes through that service. Use a private SMSGate server, or SMSGate's
  end-to-end encryption, if that matters to you.
* Keep WordPress and PHP up to date and give SIMPace capabilities only to people who should send messages.

## Known limits

* Some gateway behaviour has not been verified against the real service; see `docs/gateway-notes.md`.
* The plugin has not had an independent security audit.
