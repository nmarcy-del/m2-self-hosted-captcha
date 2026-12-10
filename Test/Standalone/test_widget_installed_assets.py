#!/usr/bin/env python3
"""Local byte-selection contracts; no upstream bytes, real browser or SDK."""
import contextlib
import io
from pathlib import Path
import runpy
import tempfile
import unittest
from unittest.mock import patch

API = runpy.run_path(str(Path(__file__).with_name('widget-csp-contract.py')))
PREPARE = API['prepare_assets']


class InstalledAssets(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.installed = self.root / 'module'
        self.source = self.root / 'source'
        self.target = self.root / 'target'
        self.source.mkdir()
        self.target.mkdir()
        self.assets = {}
        for name in API['ASSETS']:
            data = ('fixture ' + name).encode()
            self.assets[name] = ('https://invalid.example/' + name, API['git_blob'](data), len(data))
            if name in API['INSTALLED_ASSETS']:
                path = self.installed / API['INSTALLED_ASSETS'][name]
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(data)
                # Must not prefer this invalid cached file over production bytes.
                (self.source / name).write_bytes(b'wrong cached asset')
            else:
                (self.source / name).write_bytes(data)
        self.loader = self.installed / API['INSTALLED_LOADER']
        module = Path(__file__).resolve().parents[2]
        self.loader.write_bytes((module / API['INSTALLED_LOADER']).read_bytes())

    def run_prepare(self):
        with patch.dict(PREPARE.__globals__, {'ASSETS': self.assets}), contextlib.redirect_stdout(io.StringIO()):
            PREPARE(self.target, self.source, self.installed)

    def test_actual_installed_assets_and_loader_used(self):
        self.run_prepare()
        for name, path in API['INSTALLED_ASSETS'].items():
            self.assertEqual((self.target / name).read_bytes(), (self.installed / path).read_bytes())
        self.assertEqual((self.target / 'init.js').read_bytes(), self.loader.read_bytes())

    def test_missing_installed_file_never_falls_back_to_cache(self):
        name = 'altcha.js'
        path = self.installed / API['INSTALLED_ASSETS'][name]
        (self.source / name).write_bytes(path.read_bytes())
        path.unlink()
        with self.assertRaises(FileNotFoundError):
            self.run_prepare()

    def test_every_changed_installed_asset_rejected(self):
        for name, rel in API['INSTALLED_ASSETS'].items():
            with self.subTest(name=name):
                path = self.installed / rel
                original = path.read_bytes()
                path.write_bytes(b'x' * len(original))
                try:
                    with self.assertRaisesRegex(RuntimeError, 'Asset identity mismatch'):
                        self.run_prepare()
                finally:
                    path.write_bytes(original)

    def test_changed_loader_rejected(self):
        self.loader.write_bytes(b'wrong loader')
        with self.assertRaisesRegex(RuntimeError, 'Installed loader differs'):
            self.run_prepare()

    def test_missing_loader_rejected(self):
        self.loader.unlink()
        with self.assertRaises(FileNotFoundError):
            self.run_prepare()

    def test_bad_prototype_still_rejected(self):
        (self.source / 'prototype-246.js').write_bytes(b'wrong Prototype')
        with self.assertRaisesRegex(RuntimeError, 'Asset identity mismatch: prototype-246.js'):
            self.run_prepare()

    def test_original_source_mode_unchanged(self):
        for name, path in API['INSTALLED_ASSETS'].items():
            (self.source / name).write_bytes((self.installed / path).read_bytes())
        self.loader.unlink()
        with patch.dict(PREPARE.__globals__, {'ASSETS': self.assets}), contextlib.redirect_stdout(io.StringIO()):
            PREPARE(self.target, self.source)
        self.assertEqual((self.target / 'init.js').read_bytes(), API['INIT'].encode())


if __name__ == '__main__':
    unittest.main(verbosity=2)
