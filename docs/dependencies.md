# ALTCHA dependencies

## Del001 Core (L05)

The module requires `del001/magento2-core:^1.0` and loads after `Del001_Core`.
Core owns the Del001 menu and configuration tab. The ALTCHA child points to
the Magento configuration section and keeps the existing
`Del001_SelfHostedCaptcha::configuration` grant for editing. A restricted editor
also needs `Del001_Core::del001` to see the shared menu. The separate
`Del001_SelfHostedCaptcha::view_configuration` grant gives read-only access
through Magento's configuration navigation.

## PHP SDK (L02 candidate)

Composer requires `altcha-org/altcha:~2.4.0` for L06. The qualification target is the
published `2.4.0` release (PHP >= 8.1, MIT), reference
`4de2c0c2909a567428ca566a749af23ddffa58e2`. The constraint permits later
2.4 patch releases. Review and qualify updates, especially because upstream may introduce
behavioral changes in minor releases. The module uses local challenge creation
and verification, not the optional remote Sentinel integration.

The known missing-signature advisory for 2.0.0 through 2.0.2 was already outside
our previous ^2.1 constraint. This update is not evidence that the previous
module was exploitable. The newer SDK incorporates subsequent signature and
canonicalization changes. Upstream sources and release information:

- https://github.com/altcha-org/altcha-lib-php/tree/4de2c0c2909a567428ca566a749af23ddffa58e2
- https://packagist.org/packages/altcha-org/altcha
- https://github.com/altcha-org/altcha-lib-php/releases/tag/v2.4.0

Run the exact-version SDK fixture from the module root:

```sh
bash Test/Standalone/run-sdk-contract.sh
```

The runner resolves and audits the public SDK in a new temporary Composer
project, without loading the Magento project's dependencies or modifying its
lockfile. It then runs the real SDK with the module's actual generator,
validator and secret derivation, using isolated Magento configuration, cache
and lock doubles. The SDK is pinned by version, source reference and the Git
blob of its main class. Do not supply a live Magento autoloader to this test.
The Docker fallback disables networking for the PHP test process after the
installation. The host Composer path does not establish network isolation.
This is not a browser, native Magento, distributed cache or concurrency test.
Record the actual output before claiming SDK qualification.

## JavaScript widget (L04c2 candidate)

The production candidate uses the external distribution of ALTCHA **v3.8.0**,
commit `83f014b903c13727d711c23fafcd33fe7084f5e9`. See
[`widget-integration.md`](widget-integration.md) for the exact identities,
license inventory, acquisition and qualification requirements. The previous
3.2.2 bundled widget (`view/base/web/js/altcha.js`, Git blob
`9ec92054c1377ce0dbd6fd555cc721ea421a31ee`) is removed by the complete L04c2
patch. Do not keep loading the old bundle from a theme override.

The upstream artifacts must be acquired and verified at development/package
preparation time. No npm, Composer or CDN access is introduced into browser
execution. The local PHP SDK requirement is unchanged. The actual deployed
Magento assets and the native form behavior still require qualification.
