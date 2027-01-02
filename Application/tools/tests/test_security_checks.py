import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

SPEC = importlib.util.spec_from_file_location('security_checks', Path(__file__).parents[1] / 'security_checks.py')
CHECK = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(CHECK)


class SecurityChecksTest(unittest.TestCase):
    def test_secret_patterns_are_redacted_and_templates_are_checked(self):
        # Construct clearly fictional, invalid fixture tokens at runtime so
        # the repository never contains even a token-shaped literal.
        synthetic = 'ghp_' + 'X' * 36
        fake_pem = '-----BEGIN ' + 'PRIVATE KEY-----\n' + 'A' * 48 + '\n-----END PRIVATE KEY-----'
        self.assertEqual(CHECK.scan_text('test.txt', synthetic), [('github-token', 1)])
        self.assertEqual(CHECK.scan_text('test.txt', fake_pem), [('pem-private-key', 1)])
        self.assertNotIn(synthetic, CHECK.safe_path('docs/' + synthetic + '.txt'))
        self.assertNotIn('\x1b', CHECK.safe_path('docs/\x1b[31m.txt'))
        self.assertEqual(CHECK.scan_text('.env.example', 'APP_KEY=\nDB_PASSWORD=changeme\nAPI_TOKEN=${TOKEN}'), [])
        self.assertEqual(CHECK.scan_text('.env.example', 'DB_PASSWORD=synthetic-secret-value'), [('nonplaceholder-env-credential', 1)])
        self.assertEqual(CHECK.scan_text('.npmrc', '//registry.npmjs.org/:_authToken=${TOKEN}'), [])
        self.assertEqual(CHECK.scan_text('.npmrc', '//registry.npmjs.org/:_authToken=synthetic-value'), [('npm-auth-value', 1)])
        with tempfile.TemporaryDirectory() as work:
            repo = Path(work)
            paths = ['.env', '.local/.env.example', 'Application/Core/.env.example', 'notes.txt', 'private.pfx']
            for name in paths:
                path = repo / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(b'\x00' if name.endswith('.pfx') else b'empty')
            (repo / 'not-tracked.txt').write_text(synthetic)
            findings, scanned = CHECK.scan_tracked(repo, paths)
            self.assertEqual(scanned, 4)
            self.assertEqual({name for name, rule, _ in findings if rule == 'prohibited-secret-path'},
                             {'.env', '.local/.env.example', 'private.pfx'})
            self.assertNotIn('not-tracked.txt', {name for name, _, _ in findings})

    def npm_report(self, total=0):
        return json.dumps({'metadata': {'vulnerabilities': {'info': 0, 'low': 0, 'moderate': 0, 'high': total, 'critical': 0, 'total': total}},
                           'vulnerabilities': {'sample-package': {'severity': 'high'}} if total else {}})

    def test_audit_distinguishes_clean_findings_and_provider_failure(self):
        self.assertEqual(CHECK.parse_audit('npm', 0, self.npm_report()), ('clean', 0, 0))
        self.assertEqual(CHECK.parse_audit('npm', 1, self.npm_report(1)), ('findings', 1, 0))
        self.assertEqual(CHECK.parse_audit('npm', 0, self.npm_report(1)), ('findings', 1, 0))
        self.assertEqual(CHECK.parse_audit('npm', 1, self.npm_report()), ('unavailable', 0, 0))
        self.assertEqual(CHECK.parse_audit('npm', 1, '{"error":{"code":"network"}}'), ('unavailable', 0, 0))
        self.assertEqual(CHECK.parse_audit('npm', 0, '{}'), ('unavailable', 0, 0))
        self.assertEqual(CHECK.parse_audit('composer', 0, '{"advisories":[],"abandoned":[]}'), ('clean', 0, 0))
        self.assertEqual(CHECK.parse_audit('composer', 1, '{"advisories":{"vendor/sample":[{"id":"fixture"}]},"abandoned":[]}'), ('findings', 1, 0))
        self.assertEqual(CHECK.parse_audit('composer', 2, '{"advisories":[],"abandoned":{"vendor/sample":null}}'), ('findings', 0, 1))
        self.assertEqual(CHECK.parse_audit('composer', 0, 'provider unavailable'), ('unavailable', 0, 0))
        self.assertEqual(CHECK.parse_audit('composer', 1, '{"advisories":[],"abandoned":[]}'), ('unavailable', 0, 0))

    def test_advisory_details_include_only_safe_identifiers_and_locked_versions(self):
        report = {'advisories': {'vendor/sample': [{'advisoryId': 'PKSA-demo-1234', 'cve': 'CVE-2026-1234',
                  'severity': 'high', 'title': 'untrusted message', 'link': 'https://example.invalid/private'}]}}
        lock = {'packages': [{'name': 'vendor/sample', 'version': '1.2.3'}]}
        result = CHECK.advisory_details('composer', json.dumps(report), json.dumps(lock))
        self.assertEqual(len(result), 1)
        self.assertIn('vendor/sample locked=1.2.3', result[0])
        self.assertIn('CVE-2026-1234', result[0])
        self.assertNotIn('untrusted message', result[0])
        self.assertNotIn('https://', result[0])

    def test_all_tracked_locks_use_native_read_only_audit_and_no_env_tokens(self):
        files = ['Application/Core/composer.lock', 'Application/ProjectForge/composer.lock',
                 'Application/Core/package-lock.json', 'Application/ProjectForge/package-lock.json',
                 'Application/tools/browser-qa/package-lock.json', 'other.txt']
        self.assertEqual(CHECK.audit_targets(files), sorted(files[:-1]))
        with tempfile.TemporaryDirectory() as work:
            repo = Path(work)
            (repo / 'package.json').write_text('{}')
            with patch.dict('os.environ', {'NPM_TOKEN': 'synthetic', 'COMPOSER_AUTH': 'synthetic'}), \
                    patch.object(CHECK.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, self.npm_report(), '')) as run:
                self.assertEqual(CHECK.run_audit(repo, 'package-lock.json'), ('clean', 0, 0))
                self.assertIn('--package-lock-only', run.call_args.args[0])
                self.assertIn('--ignore-scripts', run.call_args.args[0])
                self.assertIn('--include=dev', run.call_args.args[0])
                self.assertNotIn('NPM_TOKEN', run.call_args.kwargs['env'])
                self.assertNotIn('COMPOSER_AUTH', run.call_args.kwargs['env'])
            (repo / 'composer.json').write_text('{"config":{"audit":{"ignore":["fixture"]}}}')
            with patch.object(CHECK.subprocess, 'run') as run:
                self.assertEqual(CHECK.run_audit(repo, 'composer.lock'), ('unavailable', 0, 0))
                run.assert_not_called()
            (repo / 'composer.json').write_text('{}')
            with patch.object(CHECK.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, '{"advisories":[],"abandoned":[]}', '')) as run:
                self.assertEqual(CHECK.run_audit(repo, 'composer.lock'), ('clean', 0, 0))
                self.assertIn('--locked', run.call_args.args[0])
                self.assertIn('--no-plugins', run.call_args.args[0])


if __name__ == '__main__':
    unittest.main()
