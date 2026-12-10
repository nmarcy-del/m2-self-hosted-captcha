# Del001 Self-Hosted CAPTCHA for Magento 2

Del001 Self-Hosted CAPTCHA replaces Magento's image CAPTCHA with a locally served ALTCHA proof-of-work widget on compatible storefront and admin forms. Magento still decides which forms need CAPTCHA and when. ALTCHA verification runs on your Magento servers and uses locally deployed JavaScript, CSS and a Web Crypto worker.

## Compatibility

| Magento Open Source | PHP profile exercised with L05 |
| --- | --- |
| 2.4.6 | 8.1 |
| 2.4.6 | 8.2 |
| 2.4.7 | 8.3 |
| 2.4.8 | 8.4 |
| 2.4.9 | 8.5 |

Use the PHP version and infrastructure supported for your exact Magento patch level. Composer enforces package version ranges across these Magento release lines. The table records the five native profiles exercised and gives no coverage for additional PHP combinations, arbitrary patch levels, Adobe Commerce, third-party themes or headless clients. See the [Magento system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements) and the [release qualification record](docs/release-qualification.md).

Use trusted HTTPS for the storefront and admin, a browser with module workers and Web Crypto, and same-origin static assets. Every application node must share the effective Magento application cache, lock namespace and deployment key. See [deployment requirements](docs/operations.md#deployment-requirements).

## Install and configure

Version **0.0.1** is distributed as the Composer package `del001/magento2-self-hosted-captcha`. Install the ZIP using a local Composer package repository or use a configured repository that exposes the release. The [installation instructions](docs/operations.md#install-with-composer) pin Del001 Core **1.0.0** and ALTCHA PHP **2.4.0**, the versions exercised in L06b.

Open **Del001 → ALTCHA** or **Stores → Configuration → Del001 → ALTCHA**. Enable Magento CAPTCHA and select the protected forms for each area. The replacement switch is enabled by default. With this switch off, compatible native forms use Magento image CAPTCHA whenever Magento requires it and Google has no active guard. The private development HTTP bypass defaults to off. See [configuration and permissions](docs/operations.md#configuration).

## CAPTCHA provider selection

Google reCAPTCHA takes priority per mapped form when Magento's corresponding guard is active and fully configured. The checkout sign-in popup, native AJAX login, coupon and payment CAPTCHA paths retain native handling. REST, SOAP and GraphQL keep the Magento contract wherever Magento requires CAPTCHA. The full mapping, fallback rules and scope are in [provider selection](docs/operations.md#provider-selection).

## Upgrades and removal

See the procedures for [upgrading or moving from app/code](docs/operations.md#upgrade-or-migrate-from-appcode), [rollback](docs/operations.md#rollback) and [uninstalling](docs/operations.md#uninstall). Keep a working admin session while testing sign-in changes.

## License and assets

Copyright © nmarcy-del001. Del001 Self-Hosted CAPTCHA is licensed under [GPL-3.0-only](LICENSE).

The local ALTCHA widget, upstream asset identities, bundled notices and separately installed Composer dependencies are listed in [third-party notices](THIRD-PARTY-NOTICES.md). See the [changelog](CHANGELOG.md) for release contents.
