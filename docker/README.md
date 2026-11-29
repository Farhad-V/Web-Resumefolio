# Local Docker setup

Requires Docker Desktop with Linux containers and Compose v2 or later. On Windows, enable Virtual Machine Platform as administrator and restart Windows before starting the engine. Image versions/digests and application lockfiles are committed. This setup is local only; it does not provision the Hetzner host.

From the repository root in PowerShell 7.4+:

```powershell
./tools/docker-local.ps1 Prepare
./tools/docker-local.ps1 Up
./tools/docker-local.ps1 Check
./tools/docker-local.ps1 Down
```

Open Core at http://127.0.0.1:8180 and ProjectForge at http://127.0.0.1:8181. `Up` builds locked dependencies, starts independent MySQL 8.4 stores and runs reviewed migrations. `Check` uses separate synthetic test schemas. No accounts or domain fixtures are created. Never run `down -v` against data you need.

Each app has its own network, keys, cookies, database credentials and storage volume. Database ports are not published. Only the public application entry is served. Ignored `.local/docker-secrets` files are generated once and retained; changing them does not rotate credentials in existing database volumes. Back them up privately if retaining these disposable local stores. Do not publish `docker compose config` output or private logs.

Source changes require `Up` to rebuild. Queue workers and schedulers are not started by default: this slice has no business jobs. Start an owner-local worker with `docker compose exec core php artisan queue:work` (or `forge`) when a later slice introduces jobs; stop it with Ctrl+C before `Down`. Mail remains local log output; #5 owns SMTP. #6 owns independent backup preparation.

A fresh checkout needs new ignored secrets and a unique Compose project name (`-ProjectName`); it never reuses this checkout's stores. Container execution remains unverified until recorded in Sprint 02 evidence.
