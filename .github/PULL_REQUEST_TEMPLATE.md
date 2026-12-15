## What and why

## Checklist

- [ ] `vendor/bin/phpunit` and `vendor/bin/phpcs` pass; `npm run build` works
- [ ] New logic has a unit test where it can be tested without WordPress
- [ ] Input is sanitised, output escaped, SQL uses `$wpdb->prepare()`
- [ ] New REST routes have a `permission_callback` with a capability
- [ ] New user-facing text is translatable (`t()` in Vue, `__()` in PHP) and `node bin/extract-strings.js` was run
- [ ] No secrets, real phone numbers or personal data in the change
- [ ] `readme.txt` changelog updated if users will notice the change
