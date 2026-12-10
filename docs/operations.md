# Installation and operation

## Install with Composer

Use the Magento project root and a deployment branch or disposable staging copy. Start from a working, locked Magento installation. Back up its database, `composer.json`, `composer.lock`, deployment configuration and code. Keep your usual Magento Composer repositories and authentication. The configured repositories must expose CAPTCHA 0.0.1, Core 1.0.0 and ALTCHA PHP 2.4.0.

To install the unpublished package, verify its SHA-256 and put the ZIP in a dedicated directory on the build host. The ZIP contains the Composer version and dependency metadata used by the local package repository.

```sh
candidate=/absolute/path/to/del001-magento2-self-hosted-captcha-0.0.1.zip
repository=$(php -r '
    $file = realpath($argv[1]);
    $zip = new ZipArchive();
    if ($file === false || $zip->open($file) !== true) {
        throw new RuntimeException("Cannot open CAPTCHA ZIP");
    }
    $package = json_decode($zip->getFromName("composer.json"), true, 512, JSON_THROW_ON_ERROR);
    if ($package["name"] !== "del001/magento2-self-hosted-captcha" || $package["version"] !== "0.0.1") {
        throw new RuntimeException("Unexpected CAPTCHA package");
    }
    $package["dist"] = ["type" => "zip", "url" => "file://" . implode("/", array_map("rawurlencode", explode("/", $file)))];
    echo json_encode(["type" => "package", "package" => $package], JSON_THROW_ON_ERROR);
' "$candidate")
composer config --json repositories.del001-captcha-local "$repository"
```

Publish the following root requirements and review the partial update before deploying it. Exact constraints reproduce the dependency versions targeted by this release. Maintain the application's lock file and review any future dependency refresh in staging.

```sh
composer require 'del001/magento2-self-hosted-captcha:0.0.1' \
    'del001/magento2-core:1.0.0' 'altcha-org/altcha:2.4.0' --no-update
composer update del001/magento2-self-hosted-captcha del001/magento2-core altcha-org/altcha \
    --minimal-changes --prefer-dist --dry-run
composer update del001/magento2-self-hosted-captcha del001/magento2-core altcha-org/altcha \
    --minimal-changes --prefer-dist
composer check-platform-reqs
composer audit
```

Review the lock changes against your baseline. If your supported Composer version lacks `--minimal-changes`, keep the explicit package list and review the dry run and lock diff. Use your usual production build and maintenance procedure. Run the deployment steps under the Magento filesystem owner and publish static assets for all deployed themes and locales.

```sh
php bin/magento module:enable Del001_Core Del001_SelfHostedCaptcha
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy
php bin/magento cache:clean
php bin/magento setup:db:status
php bin/magento module:status Del001_Core Del001_SelfHostedCaptcha
```

Compilation and forced static deployment in non-production modes follow your normal Magento build procedure. Verify admin and storefront sign-in, password recovery and the configured storefront forms. Confirm the worker and challenge load from the expected HTTPS origin. Retain both Del001 modules enabled while the replacement is in use.

## Configuration

- **CAPTCHA replacement** is global and enabled by default. Turn it off to return compatible protected forms to Magento's image CAPTCHA while keeping the configuration screen available.
- **Magento CAPTCHA — Storefront** edits Magento's `customer/captcha/` fields for enablement, forms, display mode and failed attempts. Configure these at Default Config or Website scope. Websites can inherit the default. The section has no store-view editor.
- **Magento CAPTCHA — Admin** edits the corresponding global `admin/captcha/` fields. Keep access to the native admin configuration and an authenticated recovery session while changing these settings.
- **Development** controls the global `self_hosted_captcha/general/bypass_insecure_context` switch. Leave it off on public installations. When enabled on a private developer-mode instance, it skips ALTCHA only for requests Magento recognizes as insecure. HTTPS requests, default and production modes, and the native image and Google providers keep their normal validation.
- Use canonical paths for configuration management. The replacement path is `self_hosted_captcha/general/replace_native`. Changes to the mirrored enable, forms, mode and failed-attempt fields write directly to Magento's native paths. Deployment locks on these paths apply in both the native and ALTCHA sections.

Restricted admins need `Del001_Core::del001` to see the shared menu. `Del001_SelfHostedCaptcha::configuration` grants ALTCHA editing and its child menu entry. `Del001_SelfHostedCaptcha::view_configuration` grants read-only access through Magento's configuration navigation. Access to each mirrored Magento CAPTCHA group also requires its native ACL. Grant Google configuration permissions separately.

## Provider selection

Google's Magento integration takes priority for the following mapped forms, independently of the ALTCHA replacement switch.

| Magento CAPTCHA form | Google configuration key | Magento integration | Scope |
| --- | --- | --- | --- |
| `user_login` | `customer_login` | `Magento_ReCaptchaCustomer` | Website |
| `user_create` | `customer_create` | `Magento_ReCaptchaCustomer` | Website |
| `user_forgotpassword` | `customer_forgot_password` | `Magento_ReCaptchaCustomer` | Website |
| `user_edit` | `customer_edit` | `Magento_ReCaptchaCustomer` | Website |
| `contact_us` | `contact` | `Magento_ReCaptchaContact` | Website |
| `share_wishlist_form` | `wishlist` | `Magento_ReCaptchaWishlist` where available | Website |
| `product_sendtofriend_form` | `sendfriend` | `Magento_ReCaptchaSendFriend` where available | Website |
| `backend_login` | `user_login` | `Magento_ReCaptchaUser` | Default |
| `backend_forgotpassword` | `user_forgot_password` | `Magento_ReCaptchaUser` | Default |

Delegation requires an enabled v2 checkbox, v2 invisible or v3 invisible integration. Magento's native enabled check must confirm configuration including the keys. The relevant version, UI and validation modules, the form integration and its official merged observer must be enabled. Customer login requires both ordinary and AJAX guards. Delegation applies to the recognized Magento submission or admin authentication context. On delegated forms Magento's Google integration handles rendering and validation. A failed Google verification stays with that integration. If the guard cannot be established, Magento's own CAPTCHA requirement still applies and the replacement switch selects ALTCHA or the image on compatible forms. Forms for which Magento requires neither provider remain unprotected by CAPTCHA.

| Native path | Treatment when CAPTCHA is required |
| --- | --- |
| Standard HTML forms | ALTCHA with replacement enabled, Magento image with it disabled, subject to the Google priority above |
| Checkout/authentication popup and `customer_ajax_login` POST | Magento image or the mapped active Google login guard |
| `sales_rule_coupon_request`, `payment_processing_request`, `payment_saving_request` | Magento image; ALTCHA challenge issuance is unavailable for these IDs |
| REST, SOAP and GraphQL | Native Magento CAPTCHA contract for the operations that require it |
| `captcha/refresh` | Native image rendering for declared frontend form IDs in the refresh context; normal HTML validation retains its provider |

Checkout configuration and the private customer-data CAPTCHA section retain their own rendering context. The module adds no Google delegation for payments, coupons or APIs. Native Google protection on those routes follows Magento's configuration and can coexist with stock image requirements. Provider selection uses Magento routing and configuration. A failed ALTCHA proof remains a failure. Custom theme overrides, custom POST routes, alternative checkout or checkout APIs, B2B, PayPal, SPA/headless rendering and other non-PHTML integrations need their own review. A declared custom HTML form also needs compatible Magento rendering and validation hooks.

## Deployment requirements

- Serve the storefront, admin and widget over valid, trusted HTTPS. The scripts, styles and module worker must load from the page's origin. Verify the public challenge URL from both areas, including store codes or subdirectory installs. Configure trusted proxy TLS handling so Magento recognizes HTTPS. Keep CSP active and verify the worker with your actual CSP. A separate static/CDN origin remains unqualified.
- Use a healthy, consistent Magento application-cache backend. Every node must be able to read and consume issued challenges and update the same issuance budget. Forward the public `del001_captcha/challenge/index` route to Magento without caching its responses at a reverse proxy, CDN or full-page cache.
- Configure Magento's lock provider so every node competes for the same locks. Use the same lock namespace and Magento deployment crypt key across nodes and synchronize their clocks. Single-host filesystem locking evidence does not establish cross-node exclusion. Qualify the actual cache and lock combination before deployment.
- Reload the form after a cache flush, eviction or expired challenge. Issuance can reject requests when quota or storage is unavailable. Verification rejects absent, expired or consumed challenges and failures to lock or consume them. Shared NAT or proxy addresses can share an issuance budget. Configure trusted real-IP handling and appropriate edge request limits for both the challenge and protected forms.

## Upgrade or migrate from app/code

1. Back up the working release as above. Record module status, effective website inheritance, deployment locks, configuration values, role grants and any CAPTCHA template overrides.
2. For Composer-to-Composer upgrades, update the root CAPTCHA constraint and use the same targeted resolution and deployment steps as a fresh installation. Include Core and the SDK in the update when moving to their target versions. Review the dependency diff before accepting it.
3. For an existing `app/code` installation, prepare the Composer build offline from the serving deployment. Move the old code outside Magento's scan paths and switch to the Composer copy in the same deployment. Check both `Del001_SelfHostedCaptcha` and `Del001_Core` for duplicate registrations. Coordinate the Core move with other consumers. Preserve the existing module flags and configuration.
4. Apply the Magento deployment steps and verify both admin and storefront forms, website inheritance, ACLs, static assets and the chosen provider. Update template overrides to load the local 3.8.0 assets from the deployed Magento paths. Review prior references to the removed 3.2.2 bundle.

### Rollback

Restore the previous code, lock file, module flags, generated code and statics as a consistent deployment. If the Magento upgrade changed database state, restore the matching backup according to your rollback plan. Test admin and storefront access before returning traffic. For an immediate switch to the native image CAPTCHA on compatible forms, use the replacement setting and clean the configuration, layout, block HTML and full-page caches. Google priority remains active where configured.

## Uninstall

1. Back up the Magento deployment and confirm the intended native image or Google settings. Disable replacement and test native behaviour before removing the code.
2. Disable `Del001_SelfHostedCaptcha` with `php bin/magento module:disable Del001_SelfHostedCaptcha`. In the build, run `composer remove del001/magento2-self-hosted-captcha` and review the lock changes. Keep `Del001_Core` and `del001/magento2-core` when another installed extension uses Core. If you installed Core and the SDK as explicit root requirements solely for CAPTCHA, remove those requirements only after checking for other consumers.
3. Run your normal Magento upgrade, compilation, static deployment and cache-clean steps. Check both sign-in flows and other selected protected forms using the remaining native providers.

The removal procedure preserves Magento CAPTCHA and Google settings. The module's own settings can also be retained for reinstall or removed separately from their canonical paths, including any deployment-locked entries, after backing them up.
