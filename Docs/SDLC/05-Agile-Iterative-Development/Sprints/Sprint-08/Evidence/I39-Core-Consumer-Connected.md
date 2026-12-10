# I39 — Connected Core repository consumer

## Scope

Builds on PR #131, merged as 005b913b0c6e0d8721809a431864004e1b801546.

Exercises the Core repository-list consumer against the real Forge HTTP API
through the synthetic fixture's fixed HTTPS adapter. Sessions are synthetic
admitted Core sessions; this does not independently test browser login.

## Actual results

- Connected consumer: 11 checks passed.
- Existing connected Files/History verification: 63 checks passed.
- Full connected identity/Git journey and fixture cleanup passed.
- Core regression suite: 367 tests / 7,289 assertions passed.
- Pint: 263 files passed.
- PHPStan: no errors.
- git diff --check passed.

Consumer checks cover the permitted repository projection, separate users'
repository visibility, unentitled-user denial, revoked-session denial,
untrusted TLS certificate rejection, unavailable endpoint handling and
successful reads after those failures.

## Environment and boundaries

Isolated local Docker fixtures and synthetic records were used. The HTTPS
adapter forwards only the fixed repository-list path to the real Forge
receiver; it is not production ingress. Each application uses its own database.

The consumer permits the exact HTTP issuer http://identity-core:8000 only
when the application environment is testing, matching the existing identity
fixture convention. The Forge destination still requires HTTPS.

Local evidence: .local/i39-consumer-connected.log (untracked).
The test candidate is the commit containing this document.

## Remaining scope

Files/History consumer methods, browser integration, issue mutations and
consolidated deployment/isolation acceptance remain pending. This does not
complete #39 or enable production native Git. Keep #39 open/In Progress.

Merged CI for PR #131 was still running when these local results were recorded;
no successful post-merge CI result is asserted here.