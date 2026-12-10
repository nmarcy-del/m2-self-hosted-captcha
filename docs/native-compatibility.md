# Native image compatibility (L04b candidate)

The initial global preference for `Magento\Captcha\Model\DefaultModel` replaced
image generation for every form, including native checkout components which still
consume an image URL. A lazy ALTCHA `generate()` alone cannot satisfy that
contract. This compatibility layer preserves the existing Magento image flows
until the corresponding JavaScript components are explicitly adapted and tested.
It is a conservative interim scope, not a claim of complete ALTCHA checkout or
headless support.

Magento configures CAPTCHA activation, the protected forms, the display policy and
storefront inheritance. The ALTCHA section exposes four native Magento fields
for each area when the user has that area's Magento permission. The fields use
Magento's own configuration paths for enabling CAPTCHA, choosing forms, display
mode and number of failed logins. Storefront fields inherit at website scope.
Admin CAPTCHA and the two ALTCHA switches are global. Saving from the ALTCHA
section also requires the ALTCHA edit permission.

The global replacement switch chooses ALTCHA for compatible protected forms
when enabled and the native image when disabled. Google remains responsible
wherever its independent validation guard is active, regardless of the switch.

| Path | CAPTCHA implementation if required by Magento |
| --- | --- |
| Ordinary admin and storefront HTML forms | ALTCHA when replacement is enabled, otherwise Magento image, with L04a Google priority where applicable |
| Checkout / authentication popup `user_login` | Magento image (or Google only when the L04a guard is active) |
| Native `customer_ajax_login` POST | Same native image validation, or existing L04a Google delegation |
| `sales_rule_coupon_request` | Magento image |
| `payment_processing_request` | Magento image |
| `payment_saving_request` | Magento image |
| REST, SOAP, GraphQL areas | Native Magento CAPTCHA contract, where Magento actually requires it |
| Declared custom HTML forms | Existing ALTCHA behavior; integration still requires a suitable native block |

The last three checkout form IDs are image-only. The ALTCHA issuance endpoint
rejects them before reserving quota or generating a cryptographic challenge.
Native requirement, rate-limiting and attempt accounting stay with Magento.
No customer-supplied header, token format or alternate proof selects the
validation algorithm. A failed ALTCHA check never falls back to an image word.
No new Google delegation is introduced for payments, coupons or APIs. Their
native Google settings and native CAPTCHA policies remain untouched: configuring
both may retain both stock Magento protections. A Google checkout/coupon guard
must not be presumed equivalent to every corresponding REST service method.

The native checkout config provider explicitly selects image rendering for
`user_login` while it builds config, without affecting validation. The native
`captcha/refresh` controller gets a separate rendering context for declared
frontend forms; it retains Magento's existing request/CSRF/session contract.
Unknown or malformed form IDs do not enable additional image generation via
that context. This also preserves the stock image refresh path for API clients.
Both rendering contexts restore their state in `finally`; they do not change
ordinary HTML submission validation. A frontend AJAX login selects image
validation only on the native `customer_ajax_login` POST action; ordinary HTML
login always validates ALTCHA when required. API validation is selected by
Magento's actual area, not by an HTTP header. Context resolution errors do not
select a new native-image validation path for ordinary HTML forms.

Native `generate()`, `getBlockName()` and `isCorrect()` are called through the
parent implementation where applicable. Native image validation is never
bypassed by the module's developer-only ALTCHA HTTP bypass. The login popup's
private customer-data `captcha` section is also covered by L04a Google priority,
so refreshing customer data does not reassert the native login requirement
when Google owns that form. The ALTCHA challenge and solution protocol, keys,
TTL and consumption rules are unchanged. Restored native image generation uses
Magento's own security policy, not the ALTCHA issuance limiter; protect native
refresh and protected routes appropriately at the edge as well.

## Source review and qualification

Reviewed Magento Open Source `2.4.6` and `2.4.9` source contracts:

- `Magento_Captcha/Model/DefaultModel.php`, `Controller/Refresh/Index.php`,
  `Model/Checkout/ConfigProvider.php`, `CustomerData/Captcha.php`,
  `Model/Customer/Plugin/AjaxLogin.php`, `Observer/CaptchaStringResolver.php`.
- `Magento_Checkout/Model/PaymentCaptchaConfigProvider.php`,
  `CaptchaPaymentProcessingRateLimiter`, `CaptchaPaymentSavingRateLimiter`,
  `CaptchaRateLimiter` and the native `etc/config.xml` form registry.
- `Magento_SalesRule/Model/Coupon/CaptchaConfigProvider.php`.
- Magento 2.4.9 `Magento_Captcha/Model/CaptchaValidator.php` and
  `Magento_Customer/Model/Plugin/ValidateCaptcha.php` with area-specific
  REST/GraphQL DI. API captcha remains native even when HTML Google priority
  is active. Actual installed patch-level behavior must still be exercised.

Run the isolated contract:

```sh
php -d error_reporting=E_ALL Test/Standalone/native-compatibility-contract.php
```

It uses native image and Google doubles to check selection, rendering context,
wrong-proof rejection, API areas, exception cleanup and popup state. It does not
actually generate a GD image, establish an API session, process a payment or
exercise live Google/Magento. `rate-limit-contract.php` additionally checks the
three image-only forms are rejected before quota/SDK work.

Before V1 release, qualify actual checkout/cart/auth popup generation and image
refresh, normal HTML ALTCHA login on the same installation, successful and
failed AJAX login with both provider settings, customer-data refresh and
conditional requirements, coupons/payment native positive and negative paths,
API header/session behavior, and no regressions in Google protections. Use
sandbox payment methods and test accounts only. Full ALTCHA rendering and token
transport for checkout/Knockout/API clients remain a separate product decision
and integration task, not completed by this compatibility lot.
