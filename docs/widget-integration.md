# L04c2 - integration du widget ALTCHA 3.8.0

Candidat V1.0.0 vérifié en développement sur Magento 2.4.9 et PHP 8.5.
La qualification native HTTPS a couvert le rendu et le comportement du widget.
L04c1 conserve la preuve différentielle widget/SDK dans une fixture PHP.

## Distribution locale

Commit upstream : `83f014b903c13727d711c23fafcd33fe7084f5e9`, ALTCHA v3.8.0.
Arbre : `de8f823efa8f5402a8a46ac7bd95fd1e9794881f`.
Source : https://github.com/altcha-org/altcha/tree/83f014b903c13727d711c23fafcd33fe7084f5e9

| Source upstream | Destination module | Blob Git SHA-1 | Octets |
|---|---|---|---:|
| `dist/external/altcha.js` | `view/base/web/altcha/3.8.0/altcha.js` | `39fa905a758900604dc2248a03f23d035b1c2c7e` | 233406 |
| `dist/external/altcha.css` | `view/base/web/altcha/3.8.0/altcha.css` | `dd63b342e09a967cec903cded87f99cc8ca8bcb7` | 15549 |
| `dist/workers/pbkdf2.js` | `view/base/web/altcha/3.8.0/pbkdf2.js` | `99b510f40e384a3898d4404b8ef28287c2ffd6b1` | 6540 |
| `LICENSE.txt` | `licenses/ALTCHA-widget-3.8.0-LICENSE.txt` | `9bcb471427c754951740b051eb9cfcf60d532340` | 1095 |

The complete patch contains the exact files, never a CDN loader or downloaded
code at runtime. The external build is intentionally not re-minified. The
local `init.js` registers `PBKDF2/SHA-256` and creates a module Worker from
a relative URL. When an ALTCHA challenge expires in a native Magento form,
the loader clears the proof while retaining the expiry message. Submitting
that form starts a new verification through the widget's `onsubmit` handler.
Both Magento templates request CSS and the entry module through `getViewFileUrl`.
The form-specific input name and widget attributes are unchanged. The challenge
path uses the frontend store link base, including the optional installation
directory, `index.php` and store code. From adminhtml, it uses the default
storefront base path on the current origin so Magento cannot put the frontend
challenge under the backend prefix or add an admin secret key to its URL.
The old 3.2.2 distribution is removed by the complete patch. Themes overriding
`captcha.phtml` must be checked for stale references or duplicate widgets.

Static URLs retain the area, theme, locale, store subdirectory and signed
static version prefix. Relative imports resolve from the entry module URL,
not from the document URL. The small `WidgetMinification` plugin appends
anchored exclusions only for this version's four paths, preserving existing
exclusions. It does not alter CSP, JS/CSS configuration values, or minification
for other assets. Source contracts checked against Magento 2.4.6 and 2.4.9:
`Magento\Framework\View\Asset\Minification::{getExcludes,isExcluded,addMinifiedSign}`
and `Magento\Framework\View\Asset\PreProcessor\Minify::process`.
Native publication and byte parity were checked in developer mode on 2.4.9.
The admin auth layout declares the device viewport and adapts the native card
below 500 px. Existing ALTCHA spacing was checked on the desktop admin login.

**Supported candidate assumption: same-origin static assets.** A distinct
static/CDN origin can violate worker same-origin restrictions even if scripts
have CORS enabled. Do not add Blob/data workers, unsafe-inline, unsafe-eval,
CSP whitelists, or forced URL rewrites as a workaround. Treat that deployment
as unqualified until a separately reviewed same-origin publication strategy
exists. HTTPS in real deployments is still required for Web Crypto; the
explicit existing insecure-context exception is not modified here.

## Notices and acquisition

The exact upstream MIT notice is included in the complete patch. Inspection
of the pinned external JS shows the bundled Svelte runtime and clsx code;
the PBKDF2 worker uses Web Crypto. The upstream `package-lock.json` blob
`8c32ac2fec836d152b73428e8bbc055f480a07c3` records Svelte 5.57.0, clsx
2.1.1, esm-env 1.2.2 and hash-wasm 4.12.0. Preserve the exact license/notice
files from those registry tarballs, verified against the lock's SHA-512
integrities, including esm-env and hash-wasm conservatively. This does not
claim that every one of those packages is present in the shipped chunks.
The old notice, outside the supplied source archive, must remain untouched.
No Prototype copies are packaged as production assets.

The preparation script accompanying the L04c2 patch verifies the supplied
archive and source patch, acquires only pinned artifacts and notice packages,
checks identities before constructing a complete patch in a temporary tree,
and checks applicability to both local copies without modifying them. It
never executes npm lifecycle scripts, installs dependencies, or contacts the
private repository remotely. The complete patch is reversible using
`git apply --reverse --check` and `git apply --reverse` on the matching
candidate after review. Do not apply the source-only patch by itself.

This is byte-for-byte retrieval of a published upstream distribution, not a
reproducible source build. Full bundle-to-source attribution, complete
third-party notices, dependency/security review and reproducible build
qualification remain release gates. Record the exact acquired SHA-256
manifest and retain the generated patch. Do not publish on the strength of
this partial license inventory alone.

## Local contracts and native qualification

From the module root:

```sh
php Test/Standalone/widget-integration-contract.php
python3 -B Test/Standalone/test_widget_installed_assets.py
python3 -B Test/Standalone/test_widget_csp_differential.py
```

Then run the real L04c1 browser fixture with `--installed-assets`, the exact
SDK autoload, existing Chromium and the cached Prototype fixtures. Require
`--accept-prototype-246-baseline` only for the exact inherited violation.
The absolute 246 verdict remains FAIL; no added CSP violation is accepted.

Before release, qualify Magento itself in the five existing profiles:

- Fresh plans/stages must bind the new module snapshot; never reuse old
  snapshot-bound stages. Review audits before explicit private acceptance.
- Real frontend/admin static deployment, minification disabled/enabled,
  static signing enabled, representative store subdirectory and locale;
  verify exact published bytes, actual JS/CSS/module/worker URLs, MIME types,
  HTTP responses and multiple widget instances. Check normal admin spacing.
- Actual HTML forms, success and rejection, replay, form binding, expiry,
  CSRF/form key, server-side rate limits, Google priority and unchanged
  native fallback for AJAX/API/checkout. No real Google request without
  separate authorization. Test Magento CSP with baseline comparison, not a
  blanket allowance for Prototype errors on all versions.
- Browser no-network-except-local verification (including worker traffic),
  real HTTPS deployment where applicable, and theme override review.

The isolated SDK and security contracts remain part of the regression suite.
The native route and layout corrections leave Composer requirements, CAPTCHA
validation, CSP and Google/native selection as before. L05 is separate.
