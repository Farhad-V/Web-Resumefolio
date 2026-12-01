# Backup consistency, isolated restore and reboot preparation evidence

Date: 2026-12-01. Candidate: this revision on `feat/41-store-recovery-verification`.
Base: PR #83 merge `0b06160eedf4b31677b8d719e799aa2728ef76f0`. Exact submitted head,
hosted CI and any prepared reboot-probe RunId are attached to the PR/issues.

## Preceding checkpoint

PR #83 was reviewed on `eb2ae5037baa4f8a1ceb536d377a600c9cb12ace`, with no blocking
findings identified within its disabled same-boot accounting scope. Fresh review
passed 42 Linux methods and Forge 47 tests / 292 assertions, Pint 70 files and
PHPStan; exact-head CI 46697274738 passed. Review 6136280800 records the boundary.
Merged tree matches that head. Post-merge main CI 46701270332 passed on
`0b06160eedf4b31677b8d719e799aa2728ef76f0`. No reboot/restore/production acceptance
was inferred from that merge.

## Direct isolated rehearsal

The supervised manual command used the actual provisioned XFS volume 107707120
(UUID e80ea97a-36a7-4111-894b-f57e97e2eb63), Git 2.43.0/Python 3.12.3/xfsprogs 6.6.0,
and the local Docker Forge MySQL 8.4 test database. It selected the post-ref uncertain
case with BackupRestoreRehearsal and RestartTestDatabase explicitly enabled.

Actual native Git first committed its valid descendant target, then the broker
exited before closing/acknowledging. The signed uncertainty receipt retained the
full growth reservation and fresh admission was denied with 429. Test-only backup
captured all attributed actor/repository/native account/operation/admission rows,
their inventory and encrypted context. Only the local Forge database container was
restarted; the remote production host and its MySQL were not restarted.

After reconnect, restore atomically deleted/reinserted only those synthetic rows
under the global lock. The restored inventory equalled the captured inventory, and
the raw global used/reserved row was unchanged throughout the transaction. No
temporary credit or fresh native permission was granted. This exercises the real
SQL round trip, not an array-only mock.

With the source repository fenced and native unit confirmed quiescent, the root
fixture verified/synced the actual store and captured hashes/metadata and projected
journal bindings. It made private same-volume copies, restored into a separate
directory/project 900062 capped at 1 MiB, reapplied native UID/GID/modes, and verified
XFS project inheritance. Source and restored allocated usage were each **28,672
bytes**. Unprivileged Git fsck --full --no-reflogs passed in a scrubbed, read-only,
bounded private namespace; the target ref and file/directory metadata matched.

| Check | Expected | Observed |
| --- | --- | --- |
| Original fenced point | SQL/journal/tree/observation match, no admission grant | Pass; consistencyMatched true, admissionReady/actionsApplied false |
| Restored project/new epoch | Bytes/metadata/SQL/journal match but placement is unadopted | Pass; component matches true, identity mismatch denied |
| Copied journal removed | Missing operation provenance remains visible | Pass; missing-operation-journal finding; no charge released |
| Copied bytes corrupted | Data hash mismatch | Pass; stored-content mismatch |
| Wrong external manifest pin | No comparison result accepted | Pass; exit one, no JSON result |
| Changed boot observation | Fail closed without relaunch | Pass with **simulated** other boot only; not a host reboot |
| Source preservation | Same bytes/metadata and operation record after rehearsal | Pass |
| Attributed teardown | No live verifier, only owned copies/temporary project removed | Pass; deployed readiness guard passed |

The subsequent normal same-boot source reconciliation/receipt settlement still
passed exactly once and cleanup removed only its attributed synthetic SQL/native
state. No production app/schema/authority restore or provider/external effect was
performed. Backup copies/context were temporary test artifacts, not an independent
protected backup service or retained disaster recovery point.

## Controlled verification

**58 Linux methods passed:** the prior 42, nine audit tests and seven reboot-probe
tests. Audit tests copy real trees, compare content/owners/modes/empty directories,
exercise unsafe inode/byte bounds and CLI manifest pinning, and detect SQL versions,
digests/charges, orphan/missing journal, epoch/boot and settlement mismatches. Reboot
probe tests use real private files/fsync and controlled kernel/service/boot/quota
observations; they cover pending vs changed boot, corruption, partial preparation,
scope/source mismatches, cleanup and preflight denials. These controlled observations
are explicitly not real host reboot or kernel-enforcement results.

Forge focused verification passed **50 tests / 310 assertions**. The first three new
tests failed because the inventory service/option did not exist. One initial row
comparison incorrectly compared stdClass identities; comparing raw column arrays
corrected the oracle. PHPStan found a nullable-row boolean guard, corrected with
an explicit null check. Final style/static and full rebuilt local/hosted results
are attached to the PR after execution; failures are not counted as passes.

## Live reboot preflight and pending action

Read-only remote preflight observed nginx/mysql/php8.3-fpm active and enabled,
storage verification enabled, no pending systemd jobs, passing exact-mount/quota/
reserve/policy readiness, zero native-user bytes after fixture cleanup, and verified
TLS website HEAD 302. Available filesystem bytes were 20,963,876,864, minimum reserve
10 GiB and aggregate native-user hard ceiling 3 GiB. These are timestamped readings,
not an availability SLA or proof of the next boot.

The separate Prepare/Verify/Cleanup helper has **no reboot action**. Its exact source
hash and RunId are required across phases. Any actual prepared state and same-boot
pending verification are recorded in the PR/issues after execution. The intended
next disruptive action is one orderly reboot of the identified existing host,
followed by changed-boot, canary/quota, current-boot verifier, service and TLS checks
in the [reviewable procedure](../../../../04-System-Design/03-Low-Level-Design/I41-Reboot-Procedure.md).
It awaits a specific maintenance decision because the existing website is interrupted.

Initial actual preparation denied file creation with ENOSPC at an empty project's
64-KiB cap, despite free space and unlimited project inodes. Increasing only that
disposable project's cap to 1 MiB allowed the identical create; the empty diagnostic
file and attributed partial probe were then removed and its limit cleared. This
establishes quota/create-reservation causality on the observed XFS instance, not a
minimum-size benchmark. The reviewed probe now uses a bounded 1-MiB cap and records
the observed soft/hard limits explicitly. The failed preparation is not a reboot Pass.

Remaining: actual full-host reboot result, cross-boot native settlement/authoritative
epoch adoption, lost/rolled-back journal recovery, independent protected backup
destination/key recovery/schedule/retention/RPO/RTO, multi-store and current-authority
recovery, production rollout and combined capacity. Public Git stays disabled;
#38/#41/G2/G5 remain open / In Progress.
