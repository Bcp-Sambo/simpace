# Third-party notices

SIMPace is licensed GPL-2.0-or-later. Everything below is compatible with the GPL.

## Bundled in the shipped plugin (`assets/app/`)

| Component | Version | License | Notes |
| --- | --- | --- | --- |
| Vue 3 (`vue` and its `@vue/*` runtime packages) | 3.5.x | MIT, Copyright (c) 2018-present Yuxi (Evan) You and Vue contributors | Runtime of the admin interface, compiled into `assets/app/app.js`. |
| Inter Variable font (`@fontsource-variable/inter`) | 5.3.x | SIL Open Font License 1.1, Copyright The Inter Project Authors (https://github.com/rsms/inter) | Self-hosted woff2 files in `assets/app/fonts/`. No CDN. |
| Tailwind CSS | 3.4.x | MIT | Used at build time; only the generated CSS ships. |

The MIT license requires this notice to be kept: *Permission is hereby granted, free of charge, to any person
obtaining a copy of this software and associated documentation files, to deal in the Software without restriction,
including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, subject to the above copyright notice and this permission notice being included in all copies
or substantial portions of the Software. The Software is provided "as is", without warranty of any kind.* The full
text is in each package's `LICENSE` file.

## Services and software SIMPace works with (not bundled)

| Component | License | Notes |
| --- | --- | --- |
| SMSGate (https://github.com/capcom6/android-sms-gateway, by capcom6) | Apache-2.0 | The Android app and API that send the messages. SIMPace is an independent client of its public HTTP API; no SMSGate code is bundled. Not affiliated with or endorsed by that project. |
| WordPress | GPL-2.0-or-later | The host platform. |
| WooCommerce | GPL-3.0-or-later | Optional; only read through its public functions when it is active. |
| PHP libsodium extension | PHP License | Used to encrypt the saved gateway password. |

## Brand

The SIMPace name and logo are trademarks of Kabiru Sambo (see `TRADEMARKS.md`). The logo files are distributed with the
plugin under the GPL like the rest of the files; the trademark rights are reserved separately.

## Build and test tools (not shipped)

Vite, `@vitejs/plugin-vue`, PostCSS and Autoprefixer (MIT); PHPUnit (BSD-3-Clause); WordPress Coding Standards (MIT);
PHPCompatibility and PHPCompatibilityWP (LGPL-3.0-or-later); PHP_CodeSniffer (BSD-3-Clause);
`dealerdirect/phpcodesniffer-composer-installer` (MIT). These are used only by developers and CI.
