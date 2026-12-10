# I39-T02b — Files and History API

## Candidate and scope

- Issue: #39; Sprint 08; I39-T02 Files/History API slice.
- Implementation: PR #129.
- Reviewed candidate: commit 32c151a.
- Merged revision: 4222e59f1809acbacc83f81800e7166044cc6cdf.
- Root-agent review found no merge-blocking issues.
- This is partial acceptance of #39, not completion of the full issue.

## Verification results

| Check | Expected | Actual |
| --- | --- | --- |
| Forge application suite | Tests, formatting and static analysis pass | 77 tests / 623 assertions; Pint and PHPStan passed locally |
| Native reader contracts | Reader, protocol and launcher tests pass | 10 tests passed |
| Connected Files/History journey | Authorized reads succeed; invalid and unauthorized requests fail | read_verify passed: 63 checks |
| Connected identity/Git journey | Admission, revocation, isolation and recovery checks pass | Full journey and fixture cleanup passed |
| PR hosted CI | Build and verification succeed | Passed on 32c151a; run 48571924743 |
| Merged hosted CI | Build and verification succeed on merged code | Passed on 4222e59; run 48575822644 |

Connected checks used isolated Docker fixtures and synthetic data. The local
connected run preceded the final test-fixture/CI-diagnostic correction;
the corrected candidate subsequently passed reader tests and hosted CI.

## Acceptance coverage

- Narrow repository:read admission with current Core status and local grants.
- Immutable revision and literal path validation.
- Bounded metadata, file preview and deterministic history pagination.
- Actor/repository/operation/query-bound encrypted cursors.
- Expired, altered and context-mismatched cursor rejection.
- Revoked repository access denied on continuation.
- Strict response projection, safe errors and 8 MiB serialized public budget.
- Purpose-separated signed native read jobs and nonce replay prevention.

These checks contribute to I39-T02. They do not establish acceptance of every
criterion referenced by #39.

## Failures resolved

- Duplicate OAuth-client fixture identity: setup and cleanup now use a run-specific ID.
- Interrupted synthetic fixture: worker quarantine reconciled, SQL reservation settled,
  and the two attributed stale repository records removed.
- Reused isolation fixture prevented startup; teardown removed its retained volume,
  and the clean rerun passed.
- Hosted Git rejected intentionally malformed commit construction; the test now uses
  hash-object --literally.
- Early CI diagnostics are skipped when synthetic secret files do not yet exist.

## Limits and remaining work

- Actual host/XFS deployment acceptance was not demonstrated by the Docker transport seam.
- Production native Git remains gated.
- Core API consumer, issue writes/versioning/idempotency and consolidated
  production/isolation acceptance remain pending.
- Keep #39 open/In Progress and its full-task completion checkboxes unchecked.

## Evidence links

- Implementation: https://github.com/Farhad-V/Web-Resumefolio/pull/129
- PR CI: https://github.com/Farhad-V/Web-Resumefolio/actions/runs/48571924743
- Merged CI: https://github.com/Farhad-V/Web-Resumefolio/actions/runs/48575822644
- Local connected log: .local/i39-connected-read.log (untracked; not published).