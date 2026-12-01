# Live host reboot verification procedure

Date: 2026-12-01. Target: existing `resume-demo-server` (178.104.218.211),
XFS volume 107707120, UUID e80ea97a-36a7-4111-894b-f57e97e2eb63. No other host,
format/mount operation, application deployment or database migration is in scope.

## Prepared, reviewable action

The proposed disruptive action is **one orderly `systemctl reboot` over the existing
verified root SSH connection**. It briefly interrupts resumefolio.de and its Nginx,
MySQL and PHP-FPM services. Obtain a specific owner-approved maintenance time before
that action. The helper has no reboot action and cannot silently schedule one.
Prepare/Verify/Cleanup only manage the attributed disposable probe and read evidence.
Use the exact reviewed source revision and preserve its RunId/source hash for all phases.

Read-only preflight on 2026-12-01 observed nginx/mysql/php8.3-fpm active and enabled,
the storage verifier enabled, no pending systemd jobs, passing storage guard with
zero native-user allocation, and TLS-verified website HEAD status 302. These readings
are time-bound and must be repeated at the actual maintenance boundary.

## Preparation

1. Confirm the exact SSH target/host key and operator console availability. Run
   the deployed read-only storage guard and current service/TLS checks; inspect
   pending jobs. Stop on unexpected drift and preserve evidence.
2. Run the reviewed helper with Prepare and explicit target/key path. It requires
   root, exact mounted filesystem readiness, active/enabled baseline services and
   TLS 302. It reserves unused test project 900063 with a 1-MiB hard/soft cap,
   creates a root-private uniquely attributed directory and native-owned probe,
   fsyncs file/directory/filesystem, and records the before boot ID, source hash,
   file hash, allocated bytes, limits and baseline health under `/root` mode 0600.
   A private exclusive lease prevents competing probes. No credentials enter evidence.
3. Keep the RunId and manifest until completion/cancellation. Verify before reboot
   must report rebootObserved false; this is pending evidence, never a reboot Pass.
   The existing site continues operating. The helper changes no service, fstab or
   production application/database configuration.

PowerShell invocation shape (use the actual existing private-key path locally):

```powershell
./tools/check-host-reboot.ps1 Prepare -SshTarget root@178.104.218.211 -IdentityFile <existing-key-path>
./tools/check-host-reboot.ps1 Verify -RunId <returned-run-id> -SshTarget root@178.104.218.211 -IdentityFile <existing-key-path>
```

## Approved reboot and observations

1. After approval for this specific interruption, repeat current preflight and
   issue the one orderly reboot. Expected SSH disconnect is not success proof.
2. Reconnect in bounded attempts using BatchMode/strict host-key checks. Keep each
   wait below 60 seconds; record elapsed unavailability without claiming an SLA.
   If it does not return promptly, use the owner-controlled provider console and
   inspect boot/service evidence. Do not reinstall, reformat or force-mount as a retry.
3. Run Verify with the same RunId/source. It requires a changed boot ID, the exact
   UUID/options/user+project enforcement/reserve/policy guard, preserved canary bytes,
   native owner/project inheritance and the same project allocation/1-MiB limits.
   It also requires nginx/mysql/php8.3-fpm active/enabled, successful execution of the
   boot verifier during the current boot and TLS HEAD 302. Any mismatch denies the
   result and retains probe state; do not broaden cleanup to make it pass.
4. Record exact before/after boot IDs, source revision/hash, observed quota/bytes,
   service/TLS/verifier result and limitations against the merged candidate.
5. Cleanup only the matching probe after verified attribution and content. It
   removes its file/directory, clears only project 900063's disposable limit after
   zero usage, then removes only its private manifest/lease. Cancellation before
   reboot uses the same scoped Cleanup; unrelated or modified entries are denied.

## Acceptance boundary

This procedure can demonstrate full-host mount/quota/service persistence for a
fsynced native-owned probe. It does **not** make an old closed receipt current,
adopt a restored epoch, reconstruct lost journals, restore production authority,
replay Git or accept independent disaster backup/key recovery. Those boundaries
retain their charges/gates. No production broker or public Git is enabled by it.
The approved 2026-12-01 execution and actual changed-boot verification are recorded
in [live reboot evidence](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I41-Backup-Reboot-Verification.md#approved-live-reboot--2026-12-01).
Future executions still require fresh approval/preflight; a prepared probe or simulated
boot-change test cannot close a new execution's check.
Service/TLS observations are the existing host baseline, not a restored-owner,
private-profile or production native-Git workflow acceptance test.
