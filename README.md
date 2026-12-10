# Del001 Self-Hosted CAPTCHA for Magento 2

[![Buy me a coffee](https://img.shields.io/badge/Buy_me_a_coffee-FFDD00?style=flat&logo=buymeacoffee&logoColor=black)](https://www.buymeacoffee.com/del001)

A free, self-hosted alternative to Magento's native image CAPTCHA, powered by [ALTCHA](https://altcha.org/). Protect compatible storefront and administration forms without asking visitors to identify distorted characters or solve image puzzles.

ALTCHA uses cryptographic proof of work instead of visual challenges. Verification starts automatically when a protected form is submitted, so visitors do not normally need an extra click. Challenges are generated and verified on your own Magento servers. No external CAPTCHA service, subscription, API key or CDN is required for ALTCHA.

## Features

- Free and open source, with locally deployed JavaScript, CSS and Web Crypto worker.
- Integrated with Magento's native CAPTCHA settings: Magento still decides which forms need protection and when.
- Supports compatible storefront forms, including customer sign-in, registration, password recovery and contact, as well as native administrator sign-in and password recovery.
- Signed, time-limited, single-use challenges bound to the form, with challenge issuance limits to reduce automated abuse.
- Respects configured Google reCAPTCHA integrations on supported forms.
- Shared Del001 administration menu, provided by [Del001 Core](https://github.com/nmarcy-del/m2-modules-core).
- A configuration switch restores native image CAPTCHA on compatible forms without uninstalling the module.

Proof of work increases the computational cost of automated submissions; it does not identify every bot or prove that a visitor is human. Use it alongside appropriate rate limits and other security controls.

## Compatibility

Version **0.0.1** was qualified on the following Magento Open Source and PHP profiles:

| Magento Open Source | PHP tested |
| --- | --- |
| 2.4.6 | 8.1 |
| 2.4.6 | 8.2 |
| 2.4.7 | 8.3 |
| 2.4.8 | 8.4 |
| 2.4.9 | 8.5 |

The qualification includes native Magento integration and installation/removal of the release package on all five profiles. See the [release qualification record](docs/release-qualification.md) for the exact scope, migration checks and retained evidence.

Use the PHP version and infrastructure supported for your exact Magento patch level. Composer enforces package version ranges across these release lines. Other PHP combinations, arbitrary patch levels, Adobe Commerce, third-party themes and headless clients are not covered by this qualification. Follow Adobe's [Magento system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements).

## Installation

Back up your Magento installation and review dependency changes in staging. Once the release is available in your configured Composer repositories, run from the Magento root:

```sh
composer require del001/magento2-self-hosted-captcha:0.0.1
php bin/magento module:enable Del001_Core Del001_SelfHostedCaptcha
php bin/magento setup:upgrade
```

Composer automatically resolves and installs [Del001 Core](https://github.com/nmarcy-del/m2-modules-core) (`del001/magento2-core:^1.0`) and the ALTCHA PHP SDK (`altcha-org/altcha:~2.4.0`) when compatible versions are available. No separate `composer require` is normally needed. The enable command above enables both Magento modules in dependency order. The exact dependency versions tested with this release are Core **1.0.0** and ALTCHA PHP **2.4.0**; compatible later versions are permitted by Composer but have not been qualified with this release. Review and retain your application's lock file.

Follow your normal deployment procedure. In production, compile dependency injection and deploy static content for the themes and locales in use, then clean the caches. For example:

```sh
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy en_US
php bin/magento cache:clean
```

Replace `en_US` with your deployed locales. For offline installation, the exact tested dependency versions and the verified ZIP from the [GitHub release](https://github.com/nmarcy-del/m2-self-hosted-captcha/releases/tag/v0.0.1) can be used with the local Composer repository procedure in the [installation instructions](docs/operations.md#install-with-composer).

Do not keep duplicate copies of either module in `app/code` and `vendor`. When moving from a manual installation, follow the [migration procedure](docs/operations.md#upgrade-or-migrate-from-appcode).

## Configuration

Open **Del001 → ALTCHA** or **Stores → Configuration → Del001 → ALTCHA** in the Magento administration.

Enable Magento CAPTCHA and select the protected forms for each area. The replacement switch is enabled by default, but ALTCHA only protects compatible forms when Magento requires CAPTCHA. Storefront settings follow Magento's native website/default inheritance; admin settings are global. Turning the replacement switch off restores Magento image CAPTCHA on compatible protected forms when no active Google guard takes priority.

Keep the private development HTTP bypass disabled on public installations. See [configuration and permissions](docs/operations.md#configuration) for the native settings, scope and ACL requirements. Keep a working admin session while testing changes to authentication.

## CAPTCHA provider selection and scope

Google reCAPTCHA takes priority per mapped form when Magento's corresponding guard is active and fully configured. The checkout sign-in popup, native AJAX login, coupon and payment CAPTCHA paths retain native handling. REST, SOAP and GraphQL keep the Magento contract wherever Magento requires CAPTCHA.

The full mapping, fallback rules and scope are described in [provider selection](docs/operations.md#provider-selection). Real Google service validation, end-to-end checkout and API coverage, and custom or headless integrations are outside the qualification scope.

## Deployment requirements

Use trusted HTTPS for the storefront and admin, a browser with module workers and Web Crypto, and same-origin static assets. No external ALTCHA scripts or services are required. Every application node must share the effective Magento application cache, lock namespace and deployment key. Multi-node behavior and separate static asset origins have not been qualified; validate your actual infrastructure before deployment. See [deployment requirements](docs/operations.md#deployment-requirements).

## Upgrades and removal

See the procedures for [upgrading or moving from app/code](docs/operations.md#upgrade-or-migrate-from-appcode), [rollback](docs/operations.md#rollback) and [uninstalling](docs/operations.md#uninstall). Keep Del001 Core installed when another extension depends on it. The removal procedure preserves Magento CAPTCHA and Google settings.

## Documentation

- [Installation and operation](docs/operations.md)
- [Release qualification and scope](docs/release-qualification.md)
- [Third-party notices and bundled ALTCHA assets](THIRD-PARTY-NOTICES.md)
- [Changelog](CHANGELOG.md)

## Support

If this project saves you time, you can support its development with a coffee. Thank you!

[![Buy me a coffee](https://img.shields.io/badge/Buy_me_a_coffee-FFDD00?style=flat&logo=buymeacoffee&logoColor=black)](https://www.buymeacoffee.com/del001)

## License

Copyright © nmarcy-del001. Del001 Self-Hosted CAPTCHA is licensed under [GPL-3.0-only](LICENSE).

The local ALTCHA widget, upstream asset identities, bundled notices and separately installed Composer dependencies are listed in [third-party notices](THIRD-PARTY-NOTICES.md).
