# Contributing to SIMPace

Thanks for helping. SIMPace is a small, careful plugin: it sends real text messages to real people, so changes are
reviewed with safety and clarity in mind.

## Before you start

* For anything bigger than a small fix, open an issue first so we can agree on the approach.
* **Security problems:** do not open a public issue. Follow [SECURITY.md](SECURITY.md).
* Be kind. See the [Code of Conduct](CODE_OF_CONDUCT.md).

## Set up

```powershell
git clone https://github.com/Bcp-Sambo/simpace.git
cd simpace
composer install
npm install
npm run build
vendor/bin/phpunit
vendor/bin/phpcs
```

Use the **Mock** gateway (needs `WP_DEBUG` or `SIMPACE_ENABLE_MOCK`) so you never need a phone to develop. Never
test against someone else's number, and never commit real credentials or phone numbers.

## Conventions

* PHP follows the WordPress Coding Standards and must stay compatible with PHP 7.4. `vendor/bin/phpcs` must pass.
* Prefix everything: functions and options `simpace_`, constants `SIMPACE_`, classes `SIMPace_`, tables
  `{$wpdb->prefix}simpace_*`, REST namespace `simpace/v1`, text domain `simpace`.
* Put decision logic in small **pure functions** (facts in, result out) and unit test them in `tests/unit/`. Keep
  WordPress calls in thin wrappers. The test suite does not load WordPress.
* The admin app is Vue 3 + Tailwind in `src/`, scoped to `#simpace-app`. Use `t( 'English text' )` for every visible
  string (ordered placeholders like `%1$s` when there are two or more), then run `node bin/extract-strings.js` and
  `php bin/make-pot.php`. No CDNs, no external fonts or scripts.
* Gateway drivers sit behind the `SIMPace_Gateway` interface. The `messages` table is the queue.
* Do not add runtime dependencies, change the database schema or change defaults without discussing it in an issue.

## Security rules for every change

* Sanitise input, escape output, `$wpdb->prepare()` for SQL (cast IDs to integers when building `IN (...)`).
* Every REST route needs a `permission_callback` with a capability. Only the webhook is public, and it is
  secret-gated, rate limited and validated.
* Never log credentials, the webhook secret or message bodies. Never return the gateway password from the API.
* Anything that sends messages needs an explicit confirm step.

## Pull requests

1. Branch from `main`, keep the change focused, and add or update tests.
2. Run `vendor/bin/phpunit`, `vendor/bin/phpcs` and `npm run build`.
3. Update the changelog in `readme.txt` if users will notice the change.
4. Open the pull request and fill in the template. CI runs the same checks.

By contributing you agree that your work is licensed under GPL-2.0-or-later, like the rest of the project.
