# Qualification of Self-Hosted CAPTCHA 0.0.1

## Historical evidence

The 1.0.0 lab candidate completed L06b with ten passed cases on private Magento and Chromium runtimes. L05 comprised 65 native recipes on the same five profiles. The historical ZIP SHA-256 is `226547bd0c09c944a4491da9cf6bb9619c93ab3c84c23c38aa77fcb0d15bcfa3`.

| Magento Open Source | PHP | L06b fresh | L06b migration from app/code |
| --- | --- | --- | --- |
| 2.4.9 | 8.5 | `4d70199bac3a` | `9ee26691ade9` |
| 2.4.8 | 8.4 | `f20c278c1575` | `f20c278c1575` |
| 2.4.7 | 8.3 | `33b9940d6872` | `0cb8b134e289` |
| 2.4.6 | 8.2 | `1782d7fff576` | `0cb8b134e289` |
| 2.4.6 | 8.1 | `0e8d3a79c186` | `0e8d3a79c186` |

## Evidence for the 0.0.1 archive

The 0.0.1 ZIP uses the same functional files and dependency constraints as the historical candidate. The release qualification report supplied alongside the ZIP records the byte comparison and the results attributable to the 0.0.1 SHA-256.

The package recipe exercises fresh locked Composer resolution, actual installation and removal on all five profiles. It checks the exact installed ZIP bytes, Magento module registration and autoloading, database status, signed production static deployment, and the return to native CAPTCHA after removal. The migration checks use approved native copies at the ends of the supported Magento/PHP range and compare saved CAPTCHA settings before and after the package switch. The earlier browser, native-provider and security contract evidence is retained for the unchanged runtime files.

## Scope and deployment limits

Use the [installation instructions](operations.md#install-with-composer) with the checksum and the qualification report that match this archive. The tested dependency versions are Core 1.0.0 and ALTCHA PHP 2.4.0. Compatibility is bounded by the profiles exercised and by Magento's platform requirements. Validate your production lock, exact Magento patch level and theme. Inherited advisories accepted for private test copies remain subject to review on the deployment lock.

Real Google reCAPTCHA service validation, upgrade from an earlier Composer distribution, multi-node behavior, end-to-end checkout and API operation coverage, custom themes, and a separate static asset domain remain outside this qualification. The [third-party notices](../THIRD-PARTY-NOTICES.md) record ALTCHA provenance and the reproducibility limit of the bundled JavaScript. Refer to the [operating instructions](operations.md#deployment-requirements) for cache, lock, reverse proxy and HTTPS requirements.
