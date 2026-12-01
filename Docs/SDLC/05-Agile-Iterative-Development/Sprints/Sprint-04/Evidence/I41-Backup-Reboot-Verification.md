# Backup consistency, isolated restore and live reboot evidence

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

## Historical preparation before maintenance approval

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

Remaining at that checkpoint: actual full-host reboot result, cross-boot native settlement/authoritative
epoch adoption, lost/rolled-back journal recovery, independent protected backup
destination/key recovery/schedule/retention/RPO/RTO, multi-store and current-authority
recovery, production rollout and combined capacity. Public Git stays disabled;
#38/#41/G2/G5 remain open / In Progress.

## Approved live reboot — 2026-12-01

The owner approved immediate maintenance with “let's go” after the specific proposed
reboot, website interruption and verification steps were presented. Executed against
merged PR #84 revision `75cc96463481a0dc3eb53773d1be33c4ba393389`; its tree equals
reviewed head `c05e79adcb612724211d329d743fc754576128c7`.
[Merged-revision CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/46749925463)
passed before maintenance. No application deployment or schema change occurred.

Target: `resume-demo-server`, 178.104.218.211. Probe RunId:
`2c5a7b8a-4885-48fd-9632-e6a30c6ede19`; program SHA-256:
`fde5474be1687f958496bac94a8f50e79e95cd70ab63a6493825bab912296a40`.
All helper phases used those same identities and strict SSH host-key checking.

| Criterion / risk | Direct observation | Result |
| --- | --- | --- |
| Fresh preflight | At 21:52:09 UTC, same-boot Verify matched content/quota; nginx/mysql/php8.3-fpm active/enabled, TLS HEAD 302, exact storage guard passed, no systemd jobs | Pass |
| Single orderly reboot | One `systemctl reboot` requested at 21:52:31.300 UTC (22:52:31 Europe/Berlin); SSH request exited zero | Request accepted; success determined below |
| Actual new boot | Before `c1f13ee4-67ce-47d7-be74-e3e754589315`; after `54bc77c9-bb3f-4a68-9d7a-33db49ed8b7a`; SSH returned at 21:52:55 UTC | Pass; real host reboot, not a simulated boot seam |
| Persistent mount and enforcement | XFS UUID `e80ea97a-36a7-4111-894b-f57e97e2eb63`, mount `/srv/projectforge-git`; rw/nosuid/nodev/noexec/usrquota/prjquota; deployed guard passed | Pass |
| Preserved native-owned probe | Verify reported contentPreserved/quotaPreserved true; project 900063 allocation 4,096 bytes and soft/hard limits 1,048,576 bytes retained; native owner and project inheritance verified | Pass |
| Current-boot readiness verifier | Result success, ExecMainStartTimestamp 21:52:53 UTC, ExecMainStartTimestampMonotonic 17001121 | Pass |
| Host service and website recovery | At 21:53:16 UTC, nginx/mysql/php8.3-fpm active/enabled, TLS-verified HEAD 302; no failed units or pending jobs | Pass |
| Attributed teardown | First Cleanup denied completion after removing the canary; retained manifest/lease. Follow-up showed directory absent, native allocation zero and project quota output empty with exit zero. The same source/run Cleanup then completed; manifest/lease/directory absent, guard passed and website HEAD 302 | Pass after inspected retry; initial denial retained below |

SSH was unreachable on the first bounded reconnect attempt and returned about 24
seconds after the reboot request. This is a sampled recovery interval, not a measured
website outage duration or availability SLA; no continuous external HTTP monitor ran.
Before reboot, seven failed transient units belonged to historical native-fixture and
diagnostic runs, including absent fixture paths. Live baseline services were healthy.
After reboot, the failed-unit list was empty. These historical records were not reset
to manufacture a preflight pass.

The initial cleanup denial occurred after canary removal and project-limit reset,
before manifest/lease removal. Delayed quota accounting is consistent with the later
zero-usage observation, but the helper emits only a generic denial, so the exact failed
postcondition was not established. No broad deletion, force-mount, source change or
second reboot was used. Reinspection preceded the identical, successful scoped retry.
Final native-user allocation was zero; available bytes 20,963,876,864, minimum reserve
10 GiB and aggregate hard limit 3 GiB. Probe project limits were cleared. Public Git
remained disabled throughout.

**Acceptance:** the actual full-host mount/quota/probe/service persistence check is
demonstrated on the merged revision. This does not establish cross-boot native
operation settlement, current-authority/epoch adoption, journal-loss/rollback repair,
independent disaster backups/key recovery/retention/RPO/RTO, multi-store recovery,
production application workflows or combined capacity. Those G2/G5 requirements
remain open; #38/#41 stay Sprint 04 / In Progress. This evidence PR requires review.
