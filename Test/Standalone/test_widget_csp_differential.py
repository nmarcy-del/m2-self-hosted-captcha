#!/usr/bin/env python3
"""Unit contracts for the L04c1 differential verdict; no real browser or SDK."""
import copy
import contextlib
import io
import json
from pathlib import Path
import runpy
import tempfile
import unittest
from unittest.mock import patch

API = runpy.run_path(str(Path(__file__).with_name('widget-csp-contract.py')))
ORIGIN = 'http://127.0.0.1:54321'
POLICY = API['CSP_POLICY']
COMPARE = API['compare_profile']
RUN = API['run_profiles']


def pair(profile):
    event = {
        'effectiveDirective': 'script-src-attr', 'blockedURI': 'inline',
        'sourceFile': ORIGIN + '/prototype-246.js', 'lineNumber': 2809,
        'columnNumber': 9, 'disposition': 'enforce', 'originalPolicy': POLICY,
        'sample': '',
    }
    console = {'text': "Executing inline event handler violates the following Content Security Policy directive: \"script-src 'self'\". The action has been blocked.",
               'location': {'url': ORIGIN + '/prototype-246.js', 'lineNumber': 2808, 'columnNumber': 0}}
    evidence = {'policy': POLICY, 'page_errors': [], 'outside': [], 'bad_responses': [],
                'violations': [event] if profile == '246' else [],
                'console_errors': [console] if profile == '246' else [], 'verified': False}
    evidence['initial'] = {key: copy.deepcopy(evidence[key]) for key in ('violations', 'console_errors')}
    full = copy.deepcopy(evidence)
    full['verified'] = True
    return evidence, full


# Reproduce the exact console payload reported by Chromium 159 / Playwright
# 1.65.2 in the real 246 witness and full page (only the loopback port varies).
REAL_CONSOLE = "Executing inline event handler violates the following Content Security Policy directive 'script-src 'self''. Either the 'unsafe-inline' keyword, a hash ('sha256-...'), or a nonce ('nonce-...') is required to enable inline execution. Note that hashes do not apply to event handlers, style attributes and javascript: navigations unless the 'unsafe-hashes' keyword is present. The action has been blocked."


def real_pair():
    data = pair('246')
    for evidence in data:
        for phase in (evidence, evidence['initial']):
            phase['console_errors'][0]['text'] = REAL_CONSOLE
            phase['console_errors'][0]['location'].update(line=2808, column=0)
    return data


class DifferentialVerdict(unittest.TestCase):
    def test_clean_profiles(self):
        for profile in ('none', '249'):
            with self.subTest(profile=profile):
                self.assertEqual(COMPARE(ORIGIN, profile, *pair(profile)),
                                 {'absolute_csp': 'PASS', 'widget_delta': 'PASS'})

    def test_exact_inherited_baseline(self):
        self.assertEqual(COMPARE(ORIGIN, '246', *pair('246')),
                         {'absolute_csp': 'FAIL_INHERITED_PROTOTYPE_246', 'widget_delta': 'PASS'})

    def test_unknown_profile_cannot_use_baseline(self):
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '247', *pair('246'))

    def test_inherited_signature_cannot_leak_to_other_profiles(self):
        for profile in ('none', '249'):
            with self.subTest(profile=profile), self.assertRaises(AssertionError):
                COMPARE(ORIGIN, profile, *pair('246'))

    def test_missing_expected_baseline_requires_review(self):
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', *pair('none'))

    def test_each_csp_field_matters_even_when_both_pages_agree(self):
        changes = {'effectiveDirective': 'script-src-elem', 'blockedURI': 'eval',
                   'sourceFile': ORIGIN + '/altcha.js', 'lineNumber': 2810, 'columnNumber': 8,
                   'disposition': 'report', 'originalPolicy': POLICY + '; report-uri /report',
                   'sample': 'unexpected sample'}
        for key, value in changes.items():
            with self.subTest(field=key):
                witness, full = pair('246')
                for evidence in (witness, full):
                    evidence['violations'][0][key] = value
                    evidence['initial']['violations'][0][key] = value
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', witness, full)

    def test_changed_full_event_is_rejected(self):
        witness, full = pair('246')
        full['violations'][0]['sourceFile'] = ORIGIN + '/altcha.js'
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_missing_source_is_rejected(self):
        witness, full = pair('246')
        del full['violations'][0]['sourceFile']
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_extra_identical_violation_is_rejected(self):
        witness, full = pair('246')
        full['violations'].append(copy.deepcopy(full['violations'][0]))
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_extra_identical_witness_violation_is_rejected(self):
        witness, full = pair('246')
        for evidence in (witness, full):
            for violations in (evidence['violations'], evidence['initial']['violations']):
                violations.append(copy.deepcopy(violations[0]))
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_late_violation_is_rejected(self):
        for which in ('witness', 'full'):
            with self.subTest(which=which):
                witness, full = pair('246')
                (witness if which == 'witness' else full)['initial']['violations'].clear()
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', witness, full)

    def test_console_location_must_match_known_source(self):
        witness, full = pair('246')
        for evidence in (witness, full):
            evidence['console_errors'][0]['location']['lineNumber'] = 17
            evidence['initial']['console_errors'][0]['location']['lineNumber'] = 17
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_real_playwright_location_with_redundant_fields(self):
        data = real_pair()
        original = copy.deepcopy(data)
        self.assertEqual(COMPARE(ORIGIN, '246', *data),
                         {'absolute_csp': 'FAIL_INHERITED_PROTOTYPE_246', 'widget_delta': 'PASS'})
        self.assertEqual(data, original, 'Raw evidence must remain unchanged')

    def test_conflicting_coordinates_rejected_even_if_both_pages_agree(self):
        for field, value in (('line', 2809), ('column', 1),
                             ('lineNumber', 2809), ('columnNumber', 1)):
            with self.subTest(field=field):
                data = real_pair()
                for evidence in data:
                    for phase in (evidence, evidence['initial']):
                        phase['console_errors'][0]['location'][field] = value
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', *data)

    def test_incomplete_location_schema_rejected(self):
        for field in ('line', 'column', 'lineNumber', 'columnNumber', 'url'):
            with self.subTest(field=field):
                data = real_pair()
                for evidence in data:
                    for phase in (evidence, evidence['initial']):
                        del phase['console_errors'][0]['location'][field]
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', *data)

    def test_unknown_location_field_rejected(self):
        data = real_pair()
        for evidence in data:
            for phase in (evidence, evidence['initial']):
                phase['console_errors'][0]['location']['unexpected'] = True
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', *data)

    def test_non_integer_coordinates_rejected(self):
        for field, value in (('line', 2808.0), ('column', False),
                             ('lineNumber', 2808.0), ('columnNumber', False),
                             ('line', '2808'), ('column', '0')):
            with self.subTest(field=field):
                data = real_pair()
                for evidence in data:
                    for phase in (evidence, evidence['initial']):
                        phase['console_errors'][0]['location'][field] = value
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', *data)

    def test_single_capture_non_integer_coordinate_rejected(self):
        for side in (0, 1):
            for initial in (False, True):
                with self.subTest(side=side, initial=initial):
                    data = real_pair()
                    phase = data[side]['initial'] if initial else data[side]
                    phase['console_errors'][0]['location']['column'] = False
                    with self.assertRaises(AssertionError):
                        COMPARE(ORIGIN, '246', *data)

    def test_real_location_wrong_origin_rejected(self):
        for url in (ORIGIN + '/altcha.js', 'http://127.0.0.1:12345/prototype-246.js'):
            with self.subTest(url=url):
                data = real_pair()
                for evidence in data:
                    for phase in (evidence, evidence['initial']):
                        phase['console_errors'][0]['location']['url'] = url
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', *data)

    def test_location_schema_difference_between_pages_rejected(self):
        witness, full = real_pair()
        for phase in (full, full['initial']):
            del phase['console_errors'][0]['location']['line']
            del phase['console_errors'][0]['location']['column']
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_real_location_change_after_initial_capture_rejected(self):
        witness, full = real_pair()
        full['console_errors'][0]['location']['column'] = 2
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_unrelated_console_message_cannot_be_accepted(self):
        witness, full = pair('246')
        for evidence in (witness, full):
            evidence['console_errors'][0]['text'] = 'TypeError: unexpected'
            evidence['initial']['console_errors'][0]['text'] = 'TypeError: unexpected'
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_console_message_must_match_exactly(self):
        witness, full = pair('246')
        full['console_errors'][0]['text'] += ' Unexpected second error.'
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_extra_console_error_rejected_even_if_identical(self):
        witness, full = pair('246')
        full['console_errors'].append(copy.deepcopy(full['console_errors'][0]))
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_late_console_error_rejected(self):
        witness, full = pair('246')
        full['initial']['console_errors'].clear()
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)

    def test_clean_profile_rejects_any_new_violation_or_console_error(self):
        bad = pair('246')[1]
        for profile in ('none', '249'):
            for key in ('violations', 'console_errors'):
                with self.subTest(profile=profile, key=key):
                    witness, full = pair(profile)
                    full[key] = copy.deepcopy(bad[key])
                    with self.assertRaises(AssertionError):
                        COMPARE(ORIGIN, profile, witness, full)

    def test_both_pages_must_enforce_exact_policy(self):
        for side in (0, 1):
            with self.subTest(side=side):
                data = pair('246')
                data[side]['policy'] += "; script-src 'unsafe-inline'"
                with self.assertRaises(AssertionError):
                    COMPARE(ORIGIN, '246', *data)

    def test_network_http_and_page_errors_never_exempted(self):
        for side in (0, 1):
            for key in ('outside', 'bad_responses', 'page_errors'):
                with self.subTest(side=side, field=key):
                    data = pair('246')
                    data[side][key].append('unexpected')
                    with self.assertRaises(AssertionError):
                        COMPARE(ORIGIN, '246', *data)

    def test_sdk_rejection_never_exempted(self):
        witness, full = pair('246')
        full['verified'] = False
        with self.assertRaises(AssertionError):
            COMPARE(ORIGIN, '246', witness, full)


class SummaryContract(unittest.TestCase):
    def run_summary(self, accept, failure=None, *, real_location=False):
        calls = []

        def browser(_browser, _origin, profile, _fixture, *, witness=False):
            calls.append((profile, witness))
            data = real_pair() if real_location and profile == '246' else pair(profile)
            evidence = data[0 if witness else 1]
            if not witness and profile == failure:
                evidence['violations'].append({'unexpected': 'event'})
            return evidence

        with tempfile.TemporaryDirectory() as directory:
            fixture = Path(directory)
            with patch.dict(RUN.__globals__, {'run_browser': browser}), contextlib.redirect_stdout(io.StringIO()):
                code = RUN(None, ORIGIN, fixture, accept)
            report = json.loads((fixture / 'summary.json').read_text())
        self.assertEqual(calls, [(profile, witness) for profile in ('none', '246', '249') for witness in (True, False)])
        self.assertEqual(code, report['exit_code'])
        return code, report

    def test_default_is_still_absolute_failure(self):
        code, report = self.run_summary(False)
        self.assertEqual(code, 1)
        self.assertTrue(report['widget_delta_pass'])
        self.assertFalse(report['absolute_csp_pass'])

    def test_opt_in_only_changes_overall_exit_not_absolute_verdict(self):
        code, report = self.run_summary(True)
        self.assertEqual(code, 0)
        self.assertFalse(report['absolute_csp_pass'])
        self.assertTrue(report['widget_delta_pass'])
        self.assertEqual(report['profiles']['246']['absolute_csp'], 'FAIL_INHERITED_PROTOTYPE_246')

    def test_real_location_summary_preserves_strict_and_opt_in_verdicts(self):
        for accept in (False, True):
            with self.subTest(accept=accept):
                code, report = self.run_summary(accept, real_location=True)
                self.assertEqual(code, 0 if accept else 1)
                self.assertFalse(report['absolute_csp_pass'])
                self.assertTrue(report['widget_delta_pass'])
                self.assertEqual(report['profiles']['246']['absolute_csp'], 'FAIL_INHERITED_PROTOTYPE_246')

    def test_opt_in_does_not_accept_unexpected_error_and_runs_later_profile(self):
        for profile in ('none', '246', '249'):
            with self.subTest(profile=profile):
                code, report = self.run_summary(True, failure=profile)
                self.assertEqual(code, 1)
                self.assertFalse(report['widget_delta_pass'])
                self.assertEqual(report['profiles'][profile]['widget_delta'], 'FAIL')


if __name__ == '__main__':
    unittest.main(verbosity=2)
