# Licenses and asset provenance

The original code of Del001 Self-Hosted CAPTCHA is licensed under [GPL-3.0-only](LICENSE), as declared in `composer.json`. See the [module copyright notice](README.md#license-and-assets).

## Distributed widget

ALTCHA widget **3.8.0** is distributed under MIT. Its upstream commit is `83f014b903c13727d711c23fafcd33fe7084f5e9` and its tree is `de8f823efa8f5402a8a46ac7bd95fd1e9794881f`. The three upstream files are published unmodified. `init.js` is the Magento integration's local entry point. [Pinned ALTCHA source](https://github.com/altcha-org/altcha/tree/83f014b903c13727d711c23fafcd33fe7084f5e9)

| File under `view/base/web/altcha/3.8.0/` | Origin | SHA-256 |
| --- | --- | --- |
| `altcha.js` | `dist/external/altcha.js` | `996d5c44483a5b1cddd2ae60079b98e20b8ad92cea0c0cb24f1e78713b3cbe70` |
| `altcha.css` | `dist/external/altcha.css` | `23f59d6d386941ef56ce2c7d97a4342971a69202ab71a6057fa15c249433502b` |
| `pbkdf2.js` | `dist/workers/pbkdf2.js` | `f2dcf92ba8cd81a7a6170c2c6181248359ddf5a6e35340c7472a313208273336` |
| `init.js` | Local module | `4c66d5a67b7a019cb7f6a6580e6a18ba8e6cb73cec34cc6b63926e8ef3dd45b9` |

| Component | License | Included notice |
| --- | --- | --- |
| ALTCHA widget 3.8.0 | MIT | [Upstream license](licenses/ALTCHA-widget-3.8.0-LICENSE.txt) |
| Svelte 5.57.0 | MIT | [Svelte license](licenses/ALTCHA-widget-3.8.0/svelte-5.57.0/LICENSE.md) |
| clsx 2.1.1 | MIT | [clsx license](licenses/ALTCHA-widget-3.8.0/clsx-2.1.1/license) |
| esm-env 1.2.2 | MIT | [esm-env license](licenses/ALTCHA-widget-3.8.0/esm-env-1.2.2/LICENSE) |
| hash-wasm 4.12.0 | MIT | [hash-wasm license](licenses/ALTCHA-widget-3.8.0/hash-wasm-4.12.0/LICENSE) |

Svelte and clsx are identifiable in the external JavaScript. esm-env and hash-wasm notices are retained conservatively from the pinned build lock. The upstream `package-lock.json` has Git blob ID `8c32ac2fec836d152b73428e8bbc055f480a07c3`. L06 compared the shipped files with their pinned upstream bytes and the four notices with the registry tarballs validated against the lock's SHA-512 integrity entries. This establishes the provenance of the checked files. Full bundle-to-source attribution and a reproducible rebuild remain open. The [legacy widget notice](licenses/ALTCHA-widget-LICENSE.txt) is retained for attribution history. The old widget bundle and Prototype fixture assets are absent from the candidate ZIP.

## Composer dependencies

| Dependency | License recorded by its publisher | Qualified or targeted reference |
| --- | --- | --- |
| [ALTCHA PHP](https://packagist.org/packages/altcha-org/altcha#v2.4.0) | MIT | `2.4.0` at `4de2c0c2909a567428ca566a749af23ddffa58e2` |
| [Del001 Core](https://github.com/nmarcy-del/m2-modules-core/releases/tag/1.0.0) | GPL-3.0-only | `1.0.0` at `8051a7814d75b2de003580a26180d69f2d74e90c` |

Their licenses and files ship with their own packages. Before public distribution, confirm the notices and obligations for the intended release model.
