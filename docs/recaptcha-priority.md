# Coexistence with Magento Google reCAPTCHA

L04a isolated contracts passed on the development machine: the module delegates a known native form to Google's Magento
integration only if the matching Google guard is configured and available. No
configuration is written; Google validation and error handling remain owned by
Magento. The native CAPTCHA enablement and attempt accounting are preserved
when Google does not take responsibility for the form.

## Mappings and scope

| Native form ID | Google key | Integration module (Magento_) | Area |
| --- | --- | --- | --- |
| `user_login` | `customer_login` | `ReCaptchaCustomer` | Frontend |
| `user_create` | `customer_create` | `ReCaptchaCustomer` | Frontend |
| `user_forgotpassword` | `customer_forgot_password` | `ReCaptchaCustomer` | Frontend |
| `user_edit` | `customer_edit` | `ReCaptchaCustomer` | Frontend |
| `contact_us` | `contact` | `ReCaptchaContact` | Frontend |
| `share_wishlist_form` | `wishlist` | `ReCaptchaWishlist` (where available) | Frontend |
| `product_sendtofriend_form` | `sendfriend` | `ReCaptchaSendFriend` | Frontend |
| `backend_login` | `user_login` | `ReCaptchaUser` | Admin |
| `backend_forgotpassword` | `user_forgot_password` | `ReCaptchaUser` | Admin |

Frontend configuration is read in the current website scope, admin configuration
in the default scope, matching the upstream type resolvers. The supported Google
types are `recaptcha`, `invisible` and `recaptcha_v3` (v2 checkbox, v2 invisible
and v3 invisible). The UI, validation, version and form-specific integration
modules must be enabled. The official observer must be present and enabled in
the merged event configuration. Customer login requires both the normal and
AJAX login observers. The native `IsCaptchaEnabledInterface` must confirm that
reCAPTCHA is enabled for the key, including the public/private key configuration.
The service is resolved lazily only for this optional integration, so the
constructor/Composer manifest do not require a Google module. No keys are read
or logged directly by Del001.

## Rendering and validation

- The ALTCHA block is not rendered for a mapped form with an active Google
  guard. There is no additional ALTCHA token field or widget script from that
  block.
- Native `isRequired()` retains its parent result except when the form can be
  delegated. Server-side delegation for ordinary frontend and admin reset forms
  is limited to the known POST action guarded by the corresponding Google
  observer. The existing admin login observer is wrapped in a temporary context
  for the shared `admin_user_authenticate_before` event; the original observer
  still executes, including logging attempts. The native checkout config
  provider and the native private customer-data CAPTCHA section have a
  rendering-only context for `user_login`, not a broad checkout validation
  exception. Temporary contexts are restored in `finally` blocks.
- `ChallengeValidator` is unchanged. The L04b native image compatibility
  layer preserves native validation on specific non-ALTCHA paths (see
  [native compatibility](native-compatibility.md)). On ALTCHA paths a Google
  response submitted to the ALTCHA input cannot act as an ALTCHA proof. No client-supplied parameter, token or header
  selects delegation. Google is still responsible for independently validating
  a delegated submission; missing/invalid tokens and Google service errors are
  handled by the native Google integration, not treated as success by Del001.
- Disabled or absent modules, incomplete configuration, unknown types, missing
  or replaced observers, unknown areas and resolver exceptions retain the native
  ALTCHA requirement (if enabled/required by Magento). A form not mapped here
  does not delegate. Turning off the Google configuration restores the native
  requirement. If neither protection is enabled, this module does not invent a
  CAPTCHA requirement. Keep at least one appropriate protection configured.
- The challenge endpoint does not assume that a frontend request for an
  admin form shares the admin area. L04b rejects permanently native-image
  form IDs before ALTCHA issuance; its quota is unchanged.

This is intentionally not a global switch. A custom controller reusing a native
form ID with a different submission action is outside this contract; its native
validation is not delegated by the POST allowlist. Custom themes or plugins that
remove Google's widget or alter its observer/validator behavior need their own
integration review. No claim is made that the presence of an observer proves
that arbitrary third-party modifications preserve its security behavior.

## Remaining integration scope

This lot does not delegate `sales_rule_coupon_request`,
`payment_processing_request`, PayPal, B2B or arbitrary custom forms. Checkout
payment/coupon, REST/GraphQL and non-PHTML UI integration have different
validation and rendering paths. L04b preserves Magento image behavior on
these paths pending native qualification and possible dedicated ALTCHA UI/API
integration; do not assume the mappings for normal HTML forms cover them.

The offline recipe applies to ALTCHA when Google is not enabled for the tested
form. Google itself is a network-dependent provider. Do not enable automatic
fallback from a failed Google verification.

## Evidence and required native qualification

Source review: Magento Open Source tags `2.4.6` and `2.4.9`
(`Magento_Captcha` default model/block, observer and checkout config contracts),
and `magento/security-package` tags `1.1.5` and `1.1.8` plus the inspected develop
tree. The optional wishlist guard is absent in the inspected `1.1.5` tag; its
mapping is conditional on the installed integration. Actual package versions in
each target Magento environment must still be checked.

Run `php Test/Standalone/recaptcha-priority-contract.php` for isolated logic
checks covering the three types, known form/area/route mappings, website scope,
missing keys, disabled modules, merged observers, failures, direct validation,
and context cleanup. The test doubles are not real Google or Magento execution.

Native qualification must include both providers configured on the same forms,
Google-only, ALTCHA-only and neither enabled; independent websites, missing keys,
optional Google modules removed/disabled, missing/invalid Google tokens and a
controlled Google failure (no accepted protected submission), and restoration of
ALTCHA on deactivation. Exercise the actual admin authentication event, normal
and AJAX login, and the mapped storefront forms. Confirm no additional ALTCHA
widget/input on delegated forms, no weakening of Google's rejection path,
unchanged native attempt counting, and successful DI compilation without a hard
Google dependency. Real Google success requires a suitable test configuration;
never use production keys in the fixtures. These native and browser tests are
not yet recorded as passed.
