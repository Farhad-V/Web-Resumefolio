# Local Docker setup

Requires Docker Desktop with Linux containers and Compose v2 or later. On Windows, enable Virtual Machine Platform as administrator and restart Windows before starting the engine. Image versions/digests and application lockfiles are committed. This setup is local only; it does not provision the Hetzner host.

From the repository root in PowerShell 7.4+:

```powershell
./Application/tools/docker-local.ps1 Prepare
./Application/tools/docker-local.ps1 Up
./Application/tools/docker-local.ps1 Check
./Application/tools/docker-local.ps1 Down
```

Open Core at http://127.0.0.1:8180 and ProjectForge at http://127.0.0.1:8181. `Up` builds locked dependencies, starts independent MySQL 8.4 stores and runs reviewed migrations. `Check` uses separate synthetic test schemas and runs a synthetic BuildKit context guard. Run `./Application/tools/docker-local.ps1 CheckContext` for the guard alone; it excludes runtime uploads/private files/test artifacts while preserving source and folder placeholders. No accounts or domain fixtures are created. Never run `down -v` against data you need.

Each app has its own network, keys, cookies, database credentials and storage volume. Database ports are not published. Only the public application entry is served. Ignored `.local/docker-secrets` files are generated once and retained; changing them does not rotate credentials in existing database volumes. Do not publish `docker compose config` output or private logs.

Source changes require `Up` to rebuild. The helper stops an existing `core-worker`, starts Core and Forge, initializes the separate test databases and runs migrations, then starts the Core default-queue worker. The worker is not the submissions worker or a scheduler; those are not started by the ordinary helper. No Forge worker is started. To relay and settle pending actual-material references in the guarded Core development database, run `./Application/tools/docker-local.ps1 SettleSubmissions` (use the same `-ProjectName` as `Up`). This bounded pass runs only the dedicated `submissions` queue; it does not process mail or other queues. Repeat it safely after interruption. Accepted events remain protected by their durable associations before settlement. The helper owns a checkout-specific Compose project. Local SMTP is captured by separate Mailpit inboxes; #5 retains real-delivery verification.

For a supervised Core runtime, the selected database queue uses `php artisan queue:work database --queue=submissions --timeout=30 --tries=5` and the existing Laravel scheduler runs `php artisan schedule:run` each minute. `submissions:dispatch-outbox` relays pending rows transactionally to the same database's `jobs` table. Worker delivery and reference settlement are idempotent; completed outbox rows are retained. The relay retries a missing delivery, while an existing queued/reserved job follows Laravel's configured retry policy. These commands do not provision or deploy a runtime. Core and Forge workers must never share credentials, queues or databases.

A fresh checkout needs new ignored secrets and a unique Compose project name (`-ProjectName`); it never reuses this checkout's stores. Code candidate `7593422` passed the clean-clone procedure with existing build cache and fresh secrets/volumes; see [Sprint 02 evidence](../../Docs/SDLC/05-Agile-Iterative-Development/Sprints/Sprint-02/Evidence/PBI-030.md). The local setup was accepted and the PR #54 merge was authorized on 2026-11-29.

## Local email inboxes

Core: http://127.0.0.1:8025 - ProjectForge: http://127.0.0.1:8026. `Up` starts both isolated capture containers without credentials. Forwarding/relay is not configured; SMTP has no published host port. Use synthetic data only. Inboxes are temporary: stopping their containers removes captured messages.

`./Application/tools/docker-local.ps1 CheckMail` sends two `.test` previews per app, checks their subjects/body/recipient and inbox isolation, and observes an expected local connection failure. It is also part of `Check`. It adds previews without deleting prior captures; no accounts or live invitation/reset links are created. The diagnostic refuses external SMTP configuration. Capture proves local developer transport, not provider receipt, real throttling/retry or G4 readiness.

`./Application/tools/docker-local.ps1 CheckRetry` runs a loopback-only SMTP fixture inside the Core CLI. It verifies a temporary 451 rejection is surfaced and one explicit retry produces exactly one accepted synthetic message with the same message ID. It also runs in `Check`; it does not prove business-action idempotency or ambiguous post-acceptance recovery.


## Website sender profile (Windows)

Resend has verified `resumefolio.de`. The website sender is `Resumefolio <notifications@resumefolio.de>` using `smtp.resend.com`, port 465, implicit TLS. This is separate from personal Gmail access.

Run `powershell -NoProfile -ExecutionPolicy RemoteSigned -File ./Application/tools/configure-resend.ps1 -Action Configure` and enter the sending-only, domain-restricted key at the hidden prompt. The ignored `.local/resend-smtp` profile uses Windows current-user credential encryption and a private directory ACL. It is a local operator profile, not a deployment or a change to the running web server.

`-Action Status` displays non-secret profile metadata. `-Action Check -Recipient <authorized-address>` explicitly sends two synthetic Core invitation/password-reset previews through Laravel SMTP; confirm recipient receipt separately. The credential travels over stdin, not process arguments or container environment. Provider errors are sanitized. No account or usable reset link is created. This check is never part of automatic `Check`; normal local tests retain Mailpit. Existing profiles are not overwritten automatically.

`CheckFailureRetry -Recipient <authorized-address>` exercises connection failure, Resend authentication rejection and one valid-credential retry using the same message identity. It sends one synthetic preview. `CheckRetry` also covers a lost final acknowledgement locally: report unknown, inspect receiver/provider evidence and do not automatically resend. Reconcile the printed reference in provider records before retrying an uncertain send.

## Continuous integration

The Forge ledger continuation adds global/repository SQL used/reserved counters and operation versions, two global/one repository receive slots, and a purpose-only broker receiver. `CheckIdentity` runs a separate ledger-enabled HTTPS fixture after the existing concurrency regressions: kill before ref update, retain SQL uncertainty, deny retry, confirm owned cleanup, reconcile and retry, then compare SQL used bytes with native measurement. Normal Git/authority gates stay closed. The fixture gateway (UID 10001) and native worker (UID 10003) now have separate filesystems and a private backend network; the client cannot reach that network. Native hooks test Core/Forge/gateway permission canaries and absent gateway TLS/broker paths. See Sprint 04 Evidence/I41-Forge-Ledger-Worker.md and the matching LLD for results and unaccepted hard-growth/deployment/restart boundaries.


I38-T02d adds barrier-controlled native ref races, in-flight PAT revocation observations, temporary-envelope competition, killed-receive reconciliation/retry and actual hook UID/capability/canary permission probes to both Git fixtures. The one-off canary initializer has no network and creates only synthetic runtime bytes; teardown removes its fixture-owned volume. Already-admitted writes can finish after revocation while later requests fail: this is recorded behavior requiring explicit G2 policy disposition, not a mutation-time revocation Pass. The envelope journal is test-only and does not implement Forge aggregate quota. Production Git remains closed. See Sprint 04 Evidence/I38-T02d.md.

I38-T02c extends `CheckIdentity` with real persisted Forge PAT/repository-grant authorization and current Core account status behind the isolated HTTPS Git fixture. Normal `GIT_AUTHORITY_ENABLED` stays false and normal Git remains closed. The optional Git override joins only the test HTTP peer network, with no app keys or database mounts. Status hops are testing-only HTTP; client-to-Git TLS is verified. Test limiter keys are reset only within the exact unique run prefix between independent suites, and cleaned afterward; production limits are unchanged. The standalone file-policy `CheckGit` remains a separate regression. See Sprint 04 Evidence/I38-T02c.md for exact evidence and remaining G2 gaps.

`./Application/tools/docker-local.ps1 CheckGit` runs the standalone unpublished HTTPS/PAT native Git fixture in `Application/compose.git-spike.yaml`, also included at the end of `Check`. It generates ephemeral TLS keys/PATs, uses separate non-root server/client containers and private tmpfs storage, exercises real clone/fetch/push and denial/ref cases, then removes only its `<local-project>-git` fixture project. No application keys or databases enter it. Its authority is synthetic file-backed policy, not production Core/Forge wiring; small pack/protocol limits and the test-only Python server cannot accept G2 or enable the application Git route. See Sprint 04 Evidence/I38-T02b.md.

I38-T01b promotes the identity libraries to gated runtime dependencies while keeping normal identity receivers disabled and Passport auto-discovery suppressed. Guarded `Up` adds empty owner-local identity tables; only the synthetic test fixture provisions accounts/clients/keys. `Check` runs normal suites and then real HTTP identity interoperability using `Application/compose.identity-spike.yaml`; `CheckIdentity` reruns that fixture after test migrations exist. Temporary servers have no published ports, use separate test databases/app keys, and share only a test peer network plus the public signer key and narrow status credential. Fixture records/keys/containers are cleaned after each run. Its HTTP/insecure-cookie exceptions are testing-only and do not establish production TLS or G2. Full contracts and limits are in Sprint 04 Evidence/I38-T01b.md.

The [CI workflow](../../.github/workflows/ci.yml) runs the same Prepare/Up/Check/Down sequence on an ephemeral Ubuntu runner. Only synthetic runner secrets receive container-readable file modes inside a private 0700 parent directory; local Windows credentials are unchanged. Main requires the GitHub Actions check before merging. [Sprint 03 evidence](../../Docs/SDLC/05-Agile-Iterative-Development/Sprints/Sprint-03/Evidence/CI-064.md).

The read-only `git:inspect-reservations <repository-uuid> --environment=local --database=projectforge_dev` Artisan command reports one repository's retained SQL operations on an explicitly matching local Forge target. Run via the existing app entrypoint; it has no apply/cleanup mode. Test execution uses matching testing/projectforge_test credentials through the guarded helper. See Sprint 04 Evidence/I41-Git-Recovery-Inspection.md. Observation alone does not permit release or replay after a crash.

## Local shared browser sign-in (explicit opt-in)

Ordinary `Up` is still identity-disabled. To enter both real applications on a development laptop, run `./Application/tools/docker-local.ps1 Up -ProjectName rf-local-mvp -EnableLocalIdentity -ForgeAccountEmail <existing-active-account-email>` from the repository root. Preserve the existing `.local/docker-secrets` and named database volumes. The command creates a separate retained identity key set only if absent, registers the exact loopback OAuth client, and gives only the specified existing active Core account ProjectForge entitlement with an operator audit event; it does not change passwords, MFA, existing repository grants or administrator roles. If no account exists, use the existing reviewed Core administrator bootstrap first and complete its mandatory MFA.

Open `http://127.0.0.1:8180/login` for Core, or `http://127.0.0.1:8181/` and **Continue with Core** for ProjectForge. Sign in with the same Core account. The first-time administrator MFA setup still requires completion before returning to ProjectForge. Re-run the opt-in command on subsequent rebuilds; ordinary `Up` returns to the disabled configuration. Use the ordinary configuration for `Check`/synthetic fixtures.

The local option only accepts the exact loopback origins with the matching local development databases; the OAuth backchannel connects to Core through a dedicated internal Docker peer network. Existing PKCE, account/entitlement checks, signatures, session expiry, no-redirect HTTP clients, and independent databases remain mandatory. No production HTTP exception, native Git activation, repository provisioning, host port expansion or production configuration is included.

## Current local user and operator walkthrough

This is a source-checked local navigation guide, not a production deployment procedure. Use the existing tested helpers and synthetic data; do not invoke them against a production or copied private store.

| Task | Entry or action | Boundary / result to check |
| --- | --- | --- |
| Identify checkout and local services | `git rev-parse HEAD`; `./Application/tools/docker-local.ps1 Status` (same project name as `Up`) | Check actual revision and expected containers before diagnosing. Local services may be stopped; status does not start them. |
| Start an isolated checkout | `Prepare` then `Up` using the same unique `-ProjectName` with this helper | Independent Core and Forge keys/stores; Core worker starts only after successful migrations; inspect startup errors without credentials. |
| Check application health | Open `http://127.0.0.1:8180/up` and `http://127.0.0.1:8181/up` | HTTP 200 confirms entry health only, not a logged-in user, database isolation or release readiness. |
| Verify synthetic setup | `Check` on ordinary `Up`, not local-identity opt-in | The helper rejects shared local login configuration first, then checks both applications and controlled identity/Git/provision/mail fixtures. |
| Core account entry | `/login`; invitation and password reset use the Core capture mailbox in local mode | Recovery does not silently remove second factor; complete the current challenge or follow established recovery guidance. |
| Owner content | Core workspace: Private profile, Resumes, My Files, Applications | Keep EN/DE draft versions distinct; save is not publish; select an exact PDF/artifact for sharing or submission; retain historical captures. |
| Recipient | Open the explicitly shared public link from the selected publication | Protection, download and revocation are independent; recipients do not receive owner navigation or private content. |
| Admin | `/admin/invitations` and `/admin/accounts` as an authorized administrator | Review exact account and action, including session revocation and changed-state recovery; administration does not grant private content. |
| ProjectForge | Use the explicit local shared-sign-in option above, then `/workspace` and a permitted repository | Repository grant and current Core status control visibility. Code/Commits, Issues and fixed Projects board are separately scoped; pending provisioning does not imply usable storage. |
| Git credentials | Account-level credential metadata, issue/revoke actions only when Git authority and receiving context allow | A credential ceiling does not widen repository grants. Plaintext is revealed once; do not save it in logs or settings examples. Native enablement is not provided by ordinary `Up` or local shared sign-in. |
| Stop the local stack | `./Application/tools/docker-local.ps1 Down` (same project name) | Named stores are retained. Do not remove volumes or rotate existing secrets as a troubleshooting shortcut. |

For an unexpected stale, denied or uncertain write, observe the current account/resource status and reconcile the same operation before retrying. Do not replay an unknown effect as a new request. For suspected privacy loss, disable affected access through the authorized incident procedure, retain bounded non-secret evidence and consult the [runbook](../../Docs/SDLC/06-Deployment-Release/02-Runbook.md). For restores use the [verified-copy process](../../Docs/SDLC/06-Deployment-Release/07-Verified-Copy-Recovery.md); raw byte equality alone is insufficient for protected content.

Evidence and release limits: the [continuation](../../Docs/SDLC/06-Deployment-Release/04-Mvp-Continuation-Readiness.md), [quality/recovery rehearsal](../../Docs/SDLC/06-Deployment-Release/05-Quality-And-Recovery-Evidence.md), [live account journeys](../../Docs/SDLC/06-Deployment-Release/06-Account-And-Live-Journey-Evidence.md) and [hosted CI](https://github.com/Farhad-V/Web-Resumefolio/actions/workflows/ci.yml) identify historical candidates and actual observations. This guide was reconciled against source at `9d524d94d90613e2f974495b44f988394a4ade03` on 2027-01-02; the isolated documentation review did not execute Docker or access the intended host. #28 remains open pending #25/#27 and a candidate-specific clean operator walkthrough. No production change, real email send or permission change is prescribed here.
