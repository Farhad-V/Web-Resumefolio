# Local Docker setup

Requires Docker Desktop with Linux containers and Compose v2 or later. On Windows, enable Virtual Machine Platform as administrator and restart Windows before starting the engine. Image versions/digests and application lockfiles are committed. This setup is local only; it does not provision the Hetzner host.

From the repository root in PowerShell 7.4+:

```powershell
./tools/docker-local.ps1 Prepare
./tools/docker-local.ps1 Up
./tools/docker-local.ps1 Check
./tools/docker-local.ps1 Down
```

Open Core at http://127.0.0.1:8180 and ProjectForge at http://127.0.0.1:8181. `Up` builds locked dependencies, starts independent MySQL 8.4 stores and runs reviewed migrations. `Check` uses separate synthetic test schemas and runs a synthetic BuildKit context guard. Run `./tools/docker-local.ps1 CheckContext` for the guard alone; it excludes runtime uploads/private files/test artifacts while preserving source and folder placeholders. No accounts or domain fixtures are created. Never run `down -v` against data you need.

Each app has its own network, keys, cookies, database credentials and storage volume. Database ports are not published. Only the public application entry is served. Ignored `.local/docker-secrets` files are generated once and retained; changing them does not rotate credentials in existing database volumes. Back them up privately if retaining these disposable local stores. Do not publish `docker compose config` output or private logs.

Source changes require `Up` to rebuild. Queue workers and schedulers are not started by default: this slice has no business jobs. The helper owns a checkout-specific Compose project. Later job slices must add and verify owner-local worker/scheduler commands before enabling their jobs. Mail remains local log output; #5 owns SMTP. #6 owns independent backup preparation.

A fresh checkout needs new ignored secrets and a unique Compose project name (`-ProjectName`); it never reuses this checkout's stores. Code candidate `7593422` passed the clean-clone procedure with existing build cache and fresh secrets/volumes; see [Sprint 02 evidence](../Docs/SDLC/05-Agile-Iterative-Development/Sprints/Sprint-02/Evidence/PBI-030.md). Farhad accepted the local setup and authorized PR #54 merge on 2026-11-29.
