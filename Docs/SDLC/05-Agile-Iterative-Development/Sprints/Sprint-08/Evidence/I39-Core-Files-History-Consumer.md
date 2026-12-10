# I39 — Core Files/History consumer

## Scope and candidate

Extends the session-bound Core repository client with Files and History reads.
Baseline: 58ef689f66b0c30088613460d716aa1105944aa2.
The candidate is the implementation commit containing this evidence.

Core independently validates the selected response contract, including repository,
revision, literal paths, preview bounds, metadata fields and history entries.
The existing bounded HTTPS transport, narrow actor tokens and current-session
checks are reused.

## Actual verification

- Core: 370 tests / 7,301 assertions passed.
- Pint: 264 files passed.
- PHPStan: no errors.
- Core consumer connected journey: 23 checks passed.
- Existing Files/History connected journey: 63 checks passed.
- Consumer CA setup: 4 checks passed; cleanup: 3 checks passed.
- Full connected identity/Git journey and fixture cleanup passed.
- git diff --check passed.
- Baseline merged CI passed: run 48599045513.

Unit checks cover content/cursor forwarding, literal paths, invalid requests and
rejection of changed repository/revision or extra private response fields.
Connected checks cover real directory metadata, exact README.txt preview,
history continuation, traversal denial, cursor context mismatch, cross-user
denial and revoked-session denial.

## Failures resolved

The first connected attempt failed because the preceding reader test had removed
Forge's temporary read CA. The harness now installs it for the consumer phase
and removes it in finally. The preview fixture name was corrected from README.md
to the actually seeded README.txt. The corrected connected run passed.

## Environment and limits

Local isolated Docker fixtures, synthetic admitted sessions, real Core/Forge
receivers and the fixed synthetic HTTPS adapter were used. This does not
independently demonstrate browser login or production ingress.
No cross-application database shortcut is introduced.

Local connected log: .local/i39-content-consumer-connected.log (untracked).
Hosted CI for this candidate is pending.

Browser integration, issue mutations/versioning/idempotency and consolidated
deployment/isolation acceptance remain pending. Keep #39 open/In Progress.