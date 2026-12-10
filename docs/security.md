# Security and qualification

## Scope

This module replaces Magento's native CAPTCHA model with a locally served ALTCHA
widget and a server-verified proof of work. It is not a replacement for Magento
CSRF protection, authentication, 2FA, application throttling, or abuse monitoring.
Do not infer protection for a REST or GraphQL endpoint from its HTML counterpart.

## Challenge lifecycle

The current implementation binds each signed challenge to a native CAPTCHA form
identifier, uses PBKDF2 and separate HMAC contexts derived from Magento's deployment
key, and expires the challenge after 120 seconds. Issuance stores its signature
identifier and form in Magento's application cache for 150 seconds. Validation
checks the stored form and uses the ALTCHA PHP SDK to verify the signed payload.
A per-challenge Magento lock surrounds verification and cache removal.

The L01 policy rejects issuance if storage fails, and rejects validation if the
lock cannot be acquired, the challenge is absent, verification fails or expires,
consumption is not confirmed, or unlocking fails. The caller must retry with a
new challenge if a successfully consumed solution is rejected due to infrastructure
failure. Cache and lock providers must be available and consistent across every
application node that can issue or validate challenges. A shared cache alone does
not establish cross-node exclusion. Never configure a local-only lock for a
multi-node deployment without proving equivalent exclusion. Cache flushes may
invalidate in-flight challenges. Single-host concurrent consumption was tested
with a real SDK and OS locks in L02b. Native providers and multi-node exclusion
remain to be qualified.

The HTTP bypass is disabled by default. If explicitly enabled, it can apply only
in Magento developer mode and only to requests that Magento regards as insecure.
The same policy governs rendering and validation. It is ignored in default and
production modes. Do not expose an HTTP development instance with this option
on. Deploy HTTPS and configure trusted reverse proxies correctly. The developer
mode condition is not a substitute for network isolation or trusted proxy setup.

## Issuance abuse protection (L03)

The public challenge route rejects malformed or undeclared form identifiers
before issuing a challenge. The registry is read from Magento's merged default
configuration (`captcha/frontend/areas` and `captcha/backend/areas`), including
registered third-party forms. This is an allowlist of declared identifiers, not
an assertion that CAPTCHA is currently required for a specific user or form.
No storefront session is required to obtain an admin challenge. The native
CAPTCHA enablement, conditional requirements, and Google reCAPTCHA precedence
remain separate integration concerns.

The controller reserves an issuance budget before invoking PBKDF2 or storing a
challenge. All stores and form identifiers share a fixed 60-second window. The
candidate defaults are 30 reservations per IPv4 address or IPv6 /64 and 600
reservations across the installation per window. IPv4-mapped IPv6 is normalized
to IPv4. Changing forms does not reset the budget. A reservation is charged even
if challenge generation or storage subsequently fails. A fixed window can allow
a burst across adjacent window boundaries; it is not a rolling-window rate.

A single JSON cache record and a single nonblocking Magento lock bound state
cardinality and serialize updates. Client keys are HMAC-derived, not raw IP
addresses; they are transient pseudonyms, not anonymous identifiers. The cache
record lifetime is 65 seconds after a write. Quota exhaustion or lock contention
returns HTTP 429 with Retry-After; storage errors, exceptions, invalid server
addresses and invalid counter state return HTTP 503. All challenge responses are
noncacheable. Validation checks cache presence before acquiring a per-challenge
lock, then repeats the check inside the lock before verifying/consuming a solution.
This avoids allocating locks for unissued signatures without replacing the
L01 consumption rules.

Only the server-provided REMOTE_ADDR is used, never client-supplied forwarded
headers. Configure trusted proxy real-IP handling at the web server; otherwise
users behind the same proxy/NAT share a quota. If appropriate for a deployment,
override the integer `clientLimit` and `globalLimit` DI arguments of
`Del001\SelfHostedCaptcha\Model\IssuanceLimiter` in a deployment-specific module.
They must satisfy 1 <= clientLimit <= globalLimit <= 2000. The defaults are
provisional until native load and usability checks. Do not disable CAPTCHA to
work around an exhausted quota.

The limiter requires a consistent shared cache and lock provider on every node.
A cache miss is indistinguishable from eviction in Magento's cache contract;
cache flush/eviction or a backend that silently returns misses can reset the
budget. Cache read exceptions and failed writes are rejected. Clock skew can
cause temporary refusal; synchronize server clocks. A global quota can itself
be exhausted by abusive traffic. This is an application-level safety bound,
not a DDoS guarantee: add appropriate edge/web-server request limits for the
challenge and protected form routes, monitoring, and infrastructure protection.
Do not rely on it to bound all HTTP/bootstrap or validation traffic.

Run the L03 isolated tests:

```sh
php Test/Standalone/rate-limit-contract.php
```

The tests use a deterministic clock and Magento/ALTCHA doubles; they cover quota
accounting, network normalization, registry lookup, failure handling and the
pre-lock validation check, not native providers, proxy topology or load testing.

## Qualification status

Run the standalone control-flow checks from the module root:

```sh
php -d error_reporting=E_ALL Test/Standalone/security-contract.php
```

The suite uses deliberately isolated Magento and ALTCHA test doubles. It verifies
failure handling and the local security contract, not ALTCHA cryptographic
correctness, native Magento integration, live cache/lock providers, or real
concurrency. Do not load the doubles in a running Magento application.

For the separate real-SDK fixture, upstream widget provenance and dependency
upgrade scope, see [ALTCHA dependencies](dependencies.md). The L02a fixture
passed 24 real-SDK checks on PHP 8.4.28 with ALTCHA 2.4.0, including
cryptographic integrity, expiry, and sequential replay. The Magento cache
and lock providers were isolated doubles.

The separate L02b concurrency fixture reuses the installed exact SDK, with
PHP CLI `pcntl` (test-only requirement), two independent processes and a
shared filesystem cache with OS `flock`. It forces actual contention before
checking that both processes enter the critical section serially, exactly
one validation succeeds, and the challenge is consumed once:

```sh
php Test/Standalone/concurrency-contract.php /isolated/project/vendor/autoload.php
```

L02b passed all nine checks on PHP 8.4.28 and ALTCHA 2.4.0 both before and
after the L03 validator precheck. One process accepted, one rejected, and the
challenge was consumed exactly once. The L03 isolated suite also passed all 62
checks on the development machine. Repeat the targeted concurrency fixture if
the validator changes again. This fixture is not a test of Magento native
cache/lock providers or cross-node consistency.

Before declaring a public stable version:

- Resolve and test the actual ALTCHA PHP dependency; verify its exact version,
  widget compatibility and known security fixes.
- Identify the JavaScript bundle's exact version, source, license and build;
  qualify CSP, workers and native form submission without globally relaxing CSP.
- Exercise actual challenge creation, valid and invalid signed solutions,
  expiration, form separation, concurrent consumption and cache/lock failures.
- Qualify L03 issuance limits, declared-form allowlist and validation precheck
  in the native runtime. Assess quotas under shared NAT, trusted proxies and
  concurrency; test actual providers and document edge protection for issuance
  and protected form routes. Revisit thresholds based on measured usage.
- Qualify admin and storefront routes, distinct domains, subdirectories, stores,
  native enabled/disabled and conditional CAPTCHA settings, login and password
  recovery. Google reCAPTCHA must take precedence per effectively protected
  form and scope when active, without double widgets or any fail-open on Google
  failure. Check both protections disabled, conditional native CAPTCHA and
  modules absent. Include an offline ALTCHA-only recipe and failure/retry behavior.
- Verify the exact Magento/PHP/Composer compatibility matrix before advertising
  support. No native Magento or full Composer qualification is recorded by L01.
- Review Del001 Core integration, package requirements and license notices before
  publication. No new dependency or licensing change is introduced by L01.

### L04a: Google reCAPTCHA priority

See [Google reCAPTCHA coexistence](recaptcha-priority.md) for the mapped native
forms, independent configuration scopes, optional module detection, validation
contexts and remaining native checks. Delegation is not a success result from
`isCorrect()` and must never be inferred from a submitted Google token. The
payment/coupon and API paths require separate review. Offline qualification of
ALTCHA is performed with Google disabled for the selected forms.

### L04b: native image compatibility

L04a passed all 167 isolated Google-priority checks on the development machine.
The L04b candidate preserves native image generation/validation on the checkout
login popup, coupon/payment form IDs and native API areas. It does not make
ALTCHA and image proofs interchangeable. See [native compatibility](native-compatibility.md)
for exact selection rules, endpoint exclusions, restored stock refresh behavior,
limitations and required native qualification. Full ALTCHA checkout/headless
coverage is not yet implemented. The native Google payment/coupon/API guards
are not replaced or disabled by this lot.
