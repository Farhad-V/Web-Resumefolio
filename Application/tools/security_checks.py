"""Bounded tracked-source secret guard and native locked dependency audits.

No history, untracked data, credential extraction, package installation or raw
scanner output. Public advisory providers receive package identities only.
"""

import argparse
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import os
import tempfile
import unicodedata

TOKEN_RULES = {
    'github-token': re.compile(r'(?<!\w)(?:gh[pousr]_[A-Za-z0-9]{36,255}|github_pat_[A-Za-z0-9_]{82})(?!\w)'),
    'aws-access-key-id': re.compile(r'(?<![A-Z0-9])(?:AKIA|ASIA)[A-Z0-9]{16}(?![A-Z0-9])'),
    'slack-token': re.compile(r'(?<!\w)xox[baprs]-[A-Za-z0-9-]{20,}(?!\w)'),
    'google-api-key': re.compile(r'(?<!\w)AIza[A-Za-z0-9_-]{35}(?!\w)'),
    'openai-key': re.compile(r'(?<!\w)sk-(?:(?:proj|svcacct)-[A-Za-z0-9_-]{40,}|[A-Za-z0-9]{48})(?!\w)'),
    'pem-private-key': re.compile(r'-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----\s*(?:[A-Za-z0-9+/=\r\n]|\\n){32,}-----END (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----'),
}
SECRET_FILES = re.compile(r'(?i)(?:^|/)(?:\.env(?:\.[^/]+)?|\.git-credentials|\.netrc|id_rsa|id_ed25519|credentials\.json|service-account\.json)$|\.(?:p12|pfx|key|kdbx)$|(?:^|/)(?:\.local|\.aws)/')
ENV_NAME = re.compile(r'(?i)(?:^|_)(?:password|passwd|secret|token|private_key|api_key|app_key|access_key)(?:$|_)')
PLACEHOLDER = re.compile(r'(?i)(?:null|none|changeme|change-me|example|placeholder|your[-_][a-z0-9_-]+|<[^>]+>|\$\{[^}]+\})\Z')


def tracked_paths(repo):
    return [p for p in subprocess.check_output(['git', 'ls-files', '-z'], cwd=repo).decode('utf-8').split('\0') if p]


def safe_path(name):
    """Never print a matching token even if it was put in a filename."""
    for rule in TOKEN_RULES.values():
        name = rule.sub('[redacted]', name)
    return ''.join('[control]' if unicodedata.category(char).startswith('C') else char for char in name)


def scan_text(name, text):
    findings = []
    for rule, pattern in TOKEN_RULES.items():
        for match in pattern.finditer(text):
            findings.append((rule, text.count('\n', 0, match.start()) + 1))
    # Templates may contain blank values or explicit placeholders, never real
    # credential values. This avoids treating test API payloads as credentials.
    if PurePosixPath(name).name == '.env.example':
        for line_number, line in enumerate(text.splitlines(), 1):
            match = re.match(r'^\s*([A-Za-z_][A-Za-z_0-9]*)\s*=\s*(.*)$', line)
            if not match or not ENV_NAME.search(match[1]):
                continue
            value = match[2].strip().strip('"\'')
            if value and not PLACEHOLDER.fullmatch(value):
                findings.append(('nonplaceholder-env-credential', line_number))
    if PurePosixPath(name).name == '.npmrc':
        for line_number, line in enumerate(text.splitlines(), 1):
            match = re.match(r'^\s*(?:[^=]*:)?(?:_authToken|_auth|password)\s*=\s*(.*)$', line, re.I)
            if match and match[1].strip() and not PLACEHOLDER.fullmatch(match[1].strip()):
                findings.append(('npm-auth-value', line_number))
    return sorted(set(findings))


def scan_tracked(repo, tracked):
    findings, scanned = [], 0
    for name in sorted(tracked):
        # Only the existing explicit sample basename is exempt from the path
        # rule; its credential assignments are still inspected above.
        if SECRET_FILES.search(name) and name not in ('Application/Core/.env.example', 'Application/ProjectForge/.env.example'):
            findings.append((name, 'prohibited-secret-path', 0))
        path = repo / name
        if path.is_symlink() or not path.is_file():
            findings.append((name, 'unreadable-tracked-file', 0))
            continue
        data = path.read_bytes()
        if b'\x00' in data:
            continue
        try:
            text = data.decode('utf-8')
        except UnicodeDecodeError:
            continue
        scanned += 1
        findings.extend((name, rule, line) for rule, line in scan_text(name, text))
    return findings, scanned


def audit_targets(tracked):
    return sorted(name for name in tracked if PurePosixPath(name).name in ('composer.lock', 'package-lock.json'))


def parse_audit(kind, exit_code, output):
    """Interpret only known machine-readable shapes; never echo raw output."""
    try:
        report = json.loads(output)
    except (ValueError, TypeError):
        return 'unavailable', 0, 0
    if not isinstance(report, dict) or report.get('error'):
        return 'unavailable', 0, 0
    if kind == 'npm':
        metadata = report.get('metadata')
        counts = metadata.get('vulnerabilities') if isinstance(metadata, dict) else None
        if not isinstance(counts, dict) or not isinstance(report.get('vulnerabilities'), dict):
            return 'unavailable', 0, 0
        levels = ('info', 'low', 'moderate', 'high', 'critical')
        if any(type(counts.get(level)) is not int or counts[level] < 0 for level in (*levels, 'total')):
            return 'unavailable', 0, 0
        total = counts['total']
        if total != sum(counts[level] for level in levels) or total != len(report['vulnerabilities']):
            return 'unavailable', 0, 0
        abandoned = 0
    else:
        advisories, abandonment = report.get('advisories'), report.get('abandoned', [])
        if not isinstance(advisories, (dict, list)) or not isinstance(abandonment, (dict, list)):
            return 'unavailable', 0, 0
        if isinstance(advisories, list):
            if advisories:
                return 'unavailable', 0, 0
            total = 0
        else:
            if any(not isinstance(items, list) for items in advisories.values()):
                return 'unavailable', 0, 0
            total = sum(len(items) for items in advisories.values())
        abandoned = len(abandonment)
    if total or abandoned:
        return 'findings', total, abandoned
    return ('clean' if exit_code == 0 else 'unavailable'), 0, 0


def advisory_details(kind, output, lock_text):
    """Return only bounded package/version/severity/advisory IDs, never raw messages."""
    try:
        report, lock = json.loads(output), json.loads(lock_text)
    except (ValueError, TypeError):
        return []
    if kind == 'composer':
        versions = {item.get('name'): item.get('version') for item in lock.get('packages', []) + lock.get('packages-dev', [])}
        grouped = report.get('advisories')
    else:
        versions = {}
        for path, item in lock.get('packages', {}).items():
            if 'node_modules/' in path:
                package = path.split('node_modules/')[-1]
                versions.setdefault(package, item.get('version'))
        grouped = {name: [item] for name, item in report.get('vulnerabilities', {}).items()}
    if not isinstance(grouped, dict):
        return []
    lines = []
    for name, records in sorted(grouped.items()):
        if not isinstance(name, str) or not re.fullmatch(r'[@A-Za-z0-9_./-]{1,120}', name) or not isinstance(records, list):
            continue
        version = versions.get(name)
        version = version if isinstance(version, str) and re.fullmatch(r'[A-Za-z0-9_.+-]{1,80}', version) else 'unknown'
        severities, identifiers = set(), set()
        for record in records:
            if not isinstance(record, dict):
                continue
            severity = str(record.get('severity', '')).lower()
            severities.add(severity if severity in ('critical', 'high', 'moderate', 'medium', 'low', 'info') else 'unknown')
            for field in ('advisoryId', 'cve', 'source'):
                identifier = str(record.get(field, ''))
                if re.fullmatch(r'(?:CVE-\d{4}-\d+|GHSA-[A-Za-z0-9-]+|PKSA-[A-Za-z0-9-]+|\d{1,12})', identifier):
                    identifiers.add(identifier)
        lines.append(f"Advisory package {safe_path(name)} locked={safe_path(version)} count={len(records)} severity={','.join(sorted(severities)) or 'unknown'} ids={','.join(sorted(identifiers)[:6]) or 'not-reported'}")
    return lines[:30]


def run_audit(repo, name, reporter=None):
    directory = (repo / name).parent
    kind = 'composer' if name.endswith('composer.lock') else 'npm'
    manifest = 'composer.json' if kind == 'composer' else 'package.json'
    if not (directory / manifest).is_file():
        return 'unavailable', 0, 0
    if kind == 'composer':
        try:
            config = json.loads((directory / manifest).read_text(encoding='utf-8')).get('config', {}).get('audit', {})
        except (ValueError, AttributeError):
            return 'unavailable', 0, 0
        if not isinstance(config, dict) or config.get('ignore') or config.get('abandoned') == 'ignore':
            return 'unavailable', 0, 0
    # Do not use any inherited registry/account credentials or persistent user
    # config. This public repository only needs its public lock identities.
    environment = {k: v for k, v in os.environ.items()
                   if not re.search(r'(?:TOKEN|PASSWORD|SECRET|COMPOSER_AUTH|COMPOSER_AUDIT_|NPM_CONFIG_)', k, re.I)}
    with tempfile.TemporaryDirectory() as work:
        environment.update({'COMPOSER_HOME': work, 'NPM_CONFIG_USERCONFIG': str(Path(work) / 'npmrc'),
                            'NPM_CONFIG_GLOBALCONFIG': str(Path(work) / 'global-npmrc'),
                            'COMPOSER_AUDIT_ABANDONED': 'fail'})
        command = (['composer', 'audit', '--locked', '--format=json', '--no-plugins', '--no-scripts', '--no-interaction']
                   if kind == 'composer' else ['npm', 'audit', '--package-lock-only', '--json', '--audit-level=low', '--ignore-scripts',
                                               '--include=dev', '--include=optional', '--include=peer', '--registry=https://registry.npmjs.org'])
        try:
            result = subprocess.run(command, cwd=directory, env=environment, capture_output=True, text=True, timeout=180, check=False)
        except (OSError, subprocess.TimeoutExpired):
            return 'unavailable', 0, 0
    status = parse_audit(kind, result.returncode, result.stdout)
    if reporter and status[0] == 'findings':
        for line in advisory_details(kind, result.stdout, (repo / name).read_text(encoding='utf-8')):
            reporter(line)
    return status


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--repo', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--secrets-only', action='store_true')
    parser.add_argument('--audit-only', action='store_true')
    args = parser.parse_args()
    if args.secrets_only and args.audit_only:
        parser.error('Choose at most one scope')
    tracked = tracked_paths(args.repo)
    failed = False
    if not args.audit_only:
        findings, scanned = scan_tracked(args.repo, tracked)
        print(f"Tracked-source secret guard: {len(tracked)} paths, {scanned} UTF-8 text files, {len(findings)} findings.")
        for name, rule, line in findings[:40]:
            print(f"Finding {safe_path(name)}:{line}: {rule} (value withheld)")
        if len(findings) > 40:
            print(f"{len(findings) - 40} additional findings withheld.")
        failed |= bool(findings)
    if not args.secrets_only:
        targets = audit_targets(tracked)
        if not targets:
            print('No recognized tracked lockfiles; audit unavailable.')
            failed = True
        for name in targets:
            status, advisories, abandoned = run_audit(args.repo, name, reporter=print)
            print(f"Audit {safe_path(name)}: {status}; advisory findings={advisories}, abandoned={abandoned} (raw output withheld)")
            failed |= status != 'clean'
    return int(failed)


if __name__ == '__main__':
    raise SystemExit(main())
