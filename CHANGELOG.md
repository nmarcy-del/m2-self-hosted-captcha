# Changelog

## 0.0.1

- Replaces Magento image CAPTCHA on compatible native forms with a self-hosted ALTCHA proof-of-work widget.
- Serves the local ALTCHA 3.8.0 widget and worker through Magento static deployment and verifies solutions using ALTCHA PHP 2.4.
- Preserves Magento's activation, display mode and attempt counting, and delegates mapped forms to active Magento Google reCAPTCHA guards.
- Retains Magento image handling on native checkout, AJAX and API paths where Magento requires it.
- Binds challenges to forms, expires and consumes proofs once, and limits challenge issuance through Magento's cache and lock interfaces.
- Adds Del001 Core navigation, scoped storefront settings, separate view and edit permissions, a native image switch and a private development HTTP bypass.
- Includes Composer installation, migration and removal instructions, the GPL-3.0-only license and third-party notices. The runtime files match the historical L06b candidate byte for byte.
