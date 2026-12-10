#!/usr/bin/env python3
"""Run real widget/SDK interoperability on an isolated loopback PHP fixture."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
from urllib.request import urlopen

WIDGET_COMMIT = '83f014b903c13727d711c23fafcd33fe7084f5e9'
WIDGET = 'https://raw.githubusercontent.com/altcha-org/altcha/' + WIDGET_COMMIT + '/'
MAGENTO = 'https://raw.githubusercontent.com/magento/magento2/'
# Exact upstream Git blob IDs: no unpinned JS, CDN, npm scripts, or production files.
ASSETS = {
    'altcha.js': (WIDGET + 'dist/external/altcha.js', '39fa905a758900604dc2248a03f23d035b1c2c7e', 233406),
    'altcha.css': (WIDGET + 'dist/external/altcha.css', 'dd63b342e09a967cec903cded87f99cc8ca8bcb7', 15549),
    'pbkdf2.js': (WIDGET + 'dist/workers/pbkdf2.js', '99b510f40e384a3898d4404b8ef28287c2ffd6b1', 6540),
    'ALTCHA-LICENSE.txt': (WIDGET + 'LICENSE.txt', '9bcb471427c754951740b051eb9cfcf60d532340', 1095),
    'prototype-246.js': (MAGENTO + '2.4.6/lib/web/prototype/prototype.js', '24118875dce94d0b639cfe8abd1520cb7de2a048', None),
    'prototype-249.js': (MAGENTO + '2.4.9/lib/web/prototype/prototype.js', '7fb768f74ae7c51f5c758c9464c2bf81fa39ed8b', None),
}
INIT = """import './altcha.js';
globalThis.$altcha.algorithms.set('PBKDF2/SHA-256', () =>
    new Worker(new URL('./pbkdf2.js', import.meta.url), { type: 'module' }));
"""


def git_blob(data):
    return hashlib.sha1(b'blob ' + str(len(data)).encode() + b'\0' + data).hexdigest()


# The production candidate uses the exact external distribution qualified by L04c1.
INSTALLED_ASSETS = {
    'altcha.js': 'view/base/web/altcha/3.8.0/altcha.js',
    'altcha.css': 'view/base/web/altcha/3.8.0/altcha.css',
    'pbkdf2.js': 'view/base/web/altcha/3.8.0/pbkdf2.js',
    'ALTCHA-LICENSE.txt': 'licenses/ALTCHA-widget-3.8.0-LICENSE.txt',
}
INSTALLED_LOADER = 'view/base/web/altcha/3.8.0/init.js'
INSTALLED_LOADER_SHA256 = '4c66d5a67b7a019cb7f6a6580e6a18ba8e6cb73cec34cc6b63926e8ef3dd45b9'


def prepare_assets(target, source=None, installed=None):
    for name, (url, expected, size) in ASSETS.items():
        if installed is not None and name in INSTALLED_ASSETS:
            with (installed / INSTALLED_ASSETS[name]).open('rb') as stream:
                data = stream.read(2_000_001)
        elif source:
            with (source / name).open('rb') as stream:
                data = stream.read(2_000_001)
        else:
            with urlopen(url, timeout=30) as response:
                data = response.read(2_000_001)
        if len(data) > 2_000_000 or (size is not None and len(data) != size) or git_blob(data) != expected:
            raise RuntimeError(f'Asset identity mismatch: {name}')
        (target / name).write_bytes(data)
        print(f'PASS: upstream blob {name} {expected}', flush=True)
    if installed is not None:
        with (installed / INSTALLED_LOADER).open('rb') as stream:
            loader = stream.read(2_000_001)
        if hashlib.sha256(loader).hexdigest() != INSTALLED_LOADER_SHA256:
            raise RuntimeError('Installed loader differs from the qualified Magento loader')
        print('PASS: installed widget, CSS, worker, license and loader verified', flush=True)
    else:
        loader = INIT.encode('utf-8')
    (target / 'init.js').write_bytes(loader)


# Exactly the policy sent by widget-csp-fixture.php, including on /verify.
CSP_POLICY = ("default-src 'none'; script-src 'self'; style-src 'self'; "
              "worker-src 'self'; connect-src 'self'; img-src 'self'; font-src 'self'; "
              "form-action 'self'; base-uri 'none'; frame-ancestors 'none'")

CSP_LISTENER = """globalThis.__del001CspPending = [];
    document.addEventListener('securitypolicyviolation', e => {
        globalThis.__del001CspPending.push(window.__del001RecordCsp({
            effectiveDirective: e.effectiveDirective,
            blockedURI: e.blockedURI,
            sourceFile: e.sourceFile,
            lineNumber: e.lineNumber,
            columnNumber: e.columnNumber,
            disposition: e.disposition,
            originalPolicy: e.originalPolicy,
            sample: e.sample
        }));
    });"""


def known_prototype_246(origin, evidence):
    """Fail closed on any change to the observed, pinned Prototype baseline."""
    expected = {
        'effectiveDirective': 'script-src-attr',
        'blockedURI': 'inline',
        'sourceFile': origin + '/prototype-246.js',
        'lineNumber': 2809,
        'columnNumber': 9,
        'disposition': 'enforce',
        'originalPolicy': CSP_POLICY,
        'sample': '',
    }
    assert evidence['violations'] == [expected], f'Unexpected 246 CSP baseline: {evidence["violations"]}'
    errors = evidence['console_errors']
    assert len(errors) == 1, f'Unexpected 246 console baseline: {errors}'
    error = errors[0]
    # Playwright can expose the underlying line/column fields alongside its
    # lineNumber/columnNumber aliases. Accept only the two observed/expected
    # schemas, with exact coordinates in every field; retain the raw event.
    expected_location = {
        'url': origin + '/prototype-246.js', 'lineNumber': 2808, 'columnNumber': 0,
    }
    location = error['location']
    allowed_locations = (expected_location, dict(expected_location, line=2808, column=0))
    assert isinstance(location, dict) and any(
        location == allowed and all(type(location[key]) is int for key in allowed if key != 'url')
        for allowed in allowed_locations
    ), f'Unexpected 246 console origin: {error}'
    assert all(part in error['text'].lower() for part in (
        'inline event handler', 'content security policy', "script-src 'self'",
    )), f'Unexpected 246 console message: {error}'


def compare_profile(origin, profile, witness, full):
    """Compare raw events, including multiplicity and pre-submit attribution."""
    assert profile in ('none', '246', '249'), 'Unknown profile'
    for evidence in (witness, full):
        assert evidence['policy'] == CSP_POLICY, 'Unexpected fixture CSP'
        assert not evidence['page_errors'], f'Browser exceptions: {evidence["page_errors"]}'
        assert not evidence['outside'], f'Nonlocal requests: {evidence["outside"]}'
        assert not evidence['bad_responses'], f'HTTP failures: {evidence["bad_responses"]}'
    assert full['verified'] is True, 'SDK verification not established'
    if profile == '246':
        # Check every capture explicitly: Python equality alone also equates
        # integer coordinates with floats/bools of the same numeric value.
        for evidence in (witness, full):
            known_prototype_246(origin, evidence)
            known_prototype_246(origin, evidence['initial'])
    else:
        assert not witness['violations'], f'Unexpected witness CSP: {witness["violations"]}'
        assert not witness['console_errors'], f'Unexpected witness console: {witness["console_errors"]}'
    for key in ('violations', 'console_errors'):
        assert witness['initial'][key] == witness[key], f'Late witness {key}: {witness[key]}'
        assert full['initial'][key] == witness[key], f'Unexpected {key} before submit: {full["initial"][key]}'
        assert full[key] == witness[key], f'Unexpected {key} in complete profile: {full[key]}'
    return {
        'absolute_csp': 'FAIL_INHERITED_PROTOTYPE_246' if profile == '246' else 'PASS',
        'widget_delta': 'PASS',
    }


def run_browser(browser, origin, profile, fixture, *, witness=False):
    context = browser.new_context(service_workers='block')
    outside, page_errors, console_errors, bad_responses, requested, workers, violations = [], [], [], [], [], [], []
    evidence = {'profile': profile, 'witness': witness, 'outside': outside,
                'page_errors': page_errors, 'console_errors': console_errors,
                'bad_responses': bad_responses, 'requests': requested, 'workers': workers,
                'violations': violations, 'policy': None, 'verified': False}
    try:
        def guard(route):
            url = route.request.url
            if not url.startswith(origin + '/'):
                outside.append(url)
                route.abort()
            else:
                route.continue_()
        context.route('**/*', guard)
        page = context.new_page()
        page.on('request', lambda request: requested.append(request.url))
        page.on('response', lambda response: bad_responses.append(f'{response.status} {response.url}') if response.status >= 400 else None)
        page.on('pageerror', lambda error: page_errors.append(str(error)))
        page.on('console', lambda message: console_errors.append({'text': message.text, 'location': message.location}) if message.type == 'error' else None)
        page.on('worker', lambda worker: workers.append(worker.url))
        # Keep observations in Python across the form's document navigation.
        page.expose_function('__del001RecordCsp', lambda event: violations.append(event))
        page.add_init_script(CSP_LISTENER)

        def flush_csp():
            # Wait for the listener's exposed-function calls in the current document.
            page.evaluate("""async () => {
                await new Promise(resolve => setTimeout(resolve, 0));
                await Promise.all(globalThis.__del001CspPending);
            }""")

        path = ('/witness' if witness else '/') + '?prototype=' + profile
        response = page.goto(origin + path, wait_until='load')
        if not response or response.status != 200:
            raise RuntimeError('Fixture page did not load')
        evidence['policy'] = response.headers.get('content-security-policy', '')
        if evidence['policy'] != CSP_POLICY:
            raise RuntimeError('Unexpected fixture CSP')
        if profile != 'none':
            assert page.evaluate('globalThis.Prototype?.Version') == '1.7.3', 'Prototype did not load'
            assert origin + '/prototype-' + profile + '.js' in requested, 'Missing Prototype request'
        else:
            assert page.evaluate('typeof globalThis.Prototype') == 'undefined', 'Unexpected Prototype'
        if witness:
            assert page.evaluate("""() => !customElements.get('altcha-widget') &&
                typeof globalThis.$altcha === 'undefined' && !document.querySelector('altcha-widget')"""), 'ALTCHA present in witness'
        else:
            page.wait_for_function("""() => customElements.get('altcha-widget') &&
                globalThis.$altcha?.algorithms?.has('PBKDF2/SHA-256') &&
                document.querySelector('altcha-widget')?.querySelector('.altcha')""", timeout=15000)
        if profile == '246':
            # This specific pinned upstream probe is expected during initial load.
            # A missing or late baseline is a qualification failure, not a waiver.
            page.wait_for_function('globalThis.__del001CspPending.length >= 1', timeout=10000)
        flush_csp()
        evidence['initial'] = {'violations': list(violations), 'console_errors': list(console_errors)}
        if witness:
            expected_requests = {origin + path, origin + '/favicon.ico'}
            if profile != 'none':
                expected_requests.add(origin + '/prototype-' + profile + '.js')
            assert set(requested) <= expected_requests, f'Unexpected witness requests: {requested}'
            assert not workers, f'Unexpected witness workers: {workers}'
        else:
            with page.expect_response(lambda r: r.url == origin + '/verify' and r.request.method == 'POST', timeout=120000) as result:
                page.get_by_role('button', name='Submit fixture').click()
            verification = result.value
            page.wait_for_load_state('load')
            assert verification.status == 200 and verification.json() == {'verified': True}, 'SDK rejected browser solution'
            evidence['verified'] = True
            assert verification.headers.get('content-security-policy', '') == CSP_POLICY, 'Unexpected verification CSP'
            flush_csp()
            for required in ('/altcha.js', '/altcha.css', '/init.js', '/challenge?form_id=user_login'):
                assert origin + required in requested, f'Missing expected request {required}'
            assert workers and all(url == origin + '/pbkdf2.js' for url in workers), f'Unexpected worker URLs {workers}'
        assert not outside, f'Nonlocal requests: {outside}'
        assert not page_errors, f'Browser exceptions: {page_errors}'
        assert not bad_responses, f'HTTP failures: {bad_responses}'
        return evidence
    except Exception as error:
        evidence['failure'] = f'{type(error).__name__}: {error}'
        print(json.dumps(evidence, indent=2), flush=True)
        raise
    finally:
        try:
            context.close()
        finally:
            suffix = 'witness' if witness else 'full'
            (fixture / f'{profile}-{suffix}.json').write_text(json.dumps(evidence, indent=2) + '\n', encoding='utf-8')


def run_profiles(browser, origin, fixture, accept_baseline):
    summary = {}
    for profile in ('none', '246', '249'):
        try:
            witness = run_browser(browser, origin, profile, fixture, witness=True)
            full = run_browser(browser, origin, profile, fixture)
            verdict = compare_profile(origin, profile, witness, full)
            summary[profile] = verdict
            print(f'{profile}: ABSOLUTE_CSP={verdict["absolute_csp"]} WIDGET_DELTA={verdict["widget_delta"]}', flush=True)
            print(f'PASS: {profile}: browser solution accepted by real SDK; local CSS/module/worker; no external page request observed', flush=True)
        except Exception as error:
            summary[profile] = {'absolute_csp': 'NOT_QUALIFIED', 'widget_delta': 'FAIL',
                                'failure': f'{type(error).__name__}: {error}'}
            print(f'FAIL: {profile}: {summary[profile]["failure"]}', flush=True)
    result = all(row['widget_delta'] == 'PASS' for row in summary.values())
    absolute = result and all(row['absolute_csp'] == 'PASS' for row in summary.values())
    exit_ok = result and (absolute or accept_baseline)
    (fixture / 'summary.json').write_text(json.dumps({
        'profiles': summary, 'absolute_csp_pass': absolute, 'widget_delta_pass': result,
        'accept_prototype_246_baseline': accept_baseline, 'exit_code': 0 if exit_ok else 1,
    }, indent=2) + '\n', encoding='utf-8')
    if exit_ok:
        print('OK: 3 real widget/SDK differential CSP profiles (no new CSP violation; known 246 baseline blocked; not Magento or OS-level offline qualification).', flush=True)
    elif result:
        print('FAIL: absolute CSP; known Prototype 246 baseline requires explicit differential qualification acceptance.', flush=True)
    else:
        print('FAIL: differential widget/CSP qualification; see evidence JSON.', flush=True)
    return 0 if exit_ok else 1


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('autoload', type=Path, help='existing ALTCHA SDK 2.4.0 Composer autoload.php')
    parser.add_argument('--browser', default=shutil.which('chromium') or shutil.which('google-chrome'), help='existing Chromium executable')
    parser.add_argument('--source-dir', type=Path, help='directory of previously fetched, identically named upstream assets; no downloads')
    parser.add_argument('--installed-assets', action='store_true',
                        help='test exact module assets and loader; Prototype still comes from --source-dir or pinned upstream')
    parser.add_argument('--accept-prototype-246-baseline', action='store_true',
                        help='accept only the exact reproduced 246 baseline for differential qualification; absolute CSP remains FAIL')
    args = parser.parse_args()
    if not args.autoload.is_file():
        parser.error('SDK autoload not found; reuse L02a fixture')
    if not args.browser or not Path(args.browser).is_file():
        parser.error('existing Chromium executable required (use --browser)')
    try:
        from playwright.sync_api import sync_playwright
    except ImportError:
        parser.error('Python Playwright required in an isolated test environment; no dependencies installed automatically')
    fixture = Path(tempfile.mkdtemp(prefix='del001-widget-csp-'))
    print(f'Evidence directory: {fixture}', flush=True)
    env = dict(os.environ, DEL001_WIDGET_SDK_AUTOLOAD=str(args.autoload.resolve()),
               DEL001_WIDGET_TEST_SECRET=secrets.token_hex(32), DEL001_WIDGET_TEST_ASSETS=str(fixture))
    router = Path(__file__).with_name('widget-csp-fixture.php').resolve()
    subprocess.run(['php', str(router)], env=env, check=True)
    module_root = Path(__file__).resolve().parents[2] if args.installed_assets else None
    prepare_assets(fixture, args.source_dir, module_root)
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    origin = f'http://127.0.0.1:{port}'
    with (fixture / 'php-server.log').open('wb') as log:
        server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', str(fixture), str(router)], cwd=fixture, env=env, stdout=log, stderr=log)
        try:
            for _ in range(100):
                if server.poll() is not None:
                    raise RuntimeError('PHP server exited; see php-server.log')
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=0.2):
                        break
                except OSError:
                    time.sleep(0.05)
            else:
                raise RuntimeError('PHP server not ready')
            with sync_playwright() as pw:
                browser = pw.chromium.launch(executable_path=args.browser, headless=True, args=['--disable-background-networking'])
                try:
                    exit_code = run_profiles(browser, origin, fixture, args.accept_prototype_246_baseline)
                finally:
                    browser.close()
        finally:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()
    return exit_code


if __name__ == '__main__':
    if not __debug__:
        raise SystemExit('Run without Python optimization; assertions are mandatory')
    raise SystemExit(main())
