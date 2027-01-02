# Reviewed Forge host-storage boundary candidate

Current enforcement refinement: [peer-process isolation and bounded admission](../../../Docs/SDLC/04-System-Design/03-Low-Level-Design/I38-T03-Peer-Isolation.md).
The host launcher now requires the versioned AppArmor profile in enforce mode;
same-UID mount namespaces alone were bypassed through procfs. Both read/receive
wrappers fail closed without that profile. Manual fixtures load it only after
refusing an existing profile and unload it after scoped quiescence. This does not
install a production policy/service. `check-peer-isolation-host.ps1` demonstrates
both the old failure (`-Baseline`) and the corrected denial with own Git allowed.

Native project inode hard limits must be 1–100,000. Journal admission stops at
1,000 retained records, each bounded to 16 KiB, under a cross-repository admission
lock. Existing inspection/reconciliation remains available. Tombstones are never
expired or deleted automatically. Retained lock/quarantine state remains charged
and denies a new writer until reviewed repair. The explicit `-RetainedArtifacts`
pre-ref host scenario verifies preserved files/refs, accounting and denial.

The 2026-12-01 provisioning snapshot includes the original readiness script
(`tests/verify-storage-2026-12-01.py.txt`), worker policy, verifier unit and
new-volume fstab entry. The repository's `verify-storage.py` now also handles
wrapped XFS device rows. This change has not been deployed. The snapshot is reference
configuration for the identified volume, not an installer or permission to apply
it to another device. No format/mount/account/cloud-purchase command runs in CI.
The current host configuration is not changed by this PR.

The host uses XFS volume 107707120, UUID e80ea97a-36a7-4111-894b-f57e97e2eb63,
at `/srv/projectforge-git`. The non-login UID/GID 10003 has a 3-GiB user hard cap.
Project limits of 512 MiB were tested using disposable repositories; actual repository
provisioning remains later integration work. The selected inode guard is above. The candidate
SQL/quota adapter described below is implemented here and remains disabled.
`observed-host.json` records actual tool versions, counters, correction history and
source hashes. `verification-user.py` is the unprivileged body of the live 32-check
suite; it requires explicitly provisioned disposable project fixtures and the sandbox
in that record. CI does not execute it against a real store.

## Required Design correction

A file owner with zero capabilities **could change its project ID** on the observed
host. UID ownership alone is insufficient. The passing suite used the actual seccomp
ioctl denial (`SystemCallFilter=~ioctl`, `SystemCallErrorNumber=EPERM`), no-new-privileges
and capability removal. The kernel project ID was independently checked afterward.
The policy is a drop-in for a future worker, not a worker base unit or enablement.
A policy hash cannot prove a future launcher actually applies the sandbox. The
quota broker must enforce it, fixed operation paths and late-start/replay fencing.

The root-owned mode-000 bare mountpoint and UUID/quota readiness check deny fallback
writes when storage is absent. `nofail` preserves host boot availability; the future
worker requires/binds to the mount. The verifier's own namespace allows the intended
mount via ReadWritePaths so it can observe required writability. Persistent boot
configuration and a controlled remount were tested; a complete host reboot was not.

Run the guard and broker tests on Linux (Python standard library only) with:

```sh
python3 -m unittest discover -s docker/host-storage/tests -p 'test_*.py'
```

The guard tests mock OS observations. Broker tests exercise real signatures,
atomic journal writes and process locks, with controlled quota-adapter faults.
They also execute the launch fence across parent SIGKILL and bounded-output failure.
These are distinct from the recorded live XFS/native checks. Neither accepts
integrated production Git, backup/restore or G2/G5.

## Disabled native admission broker

**Correction:** the original live broker fixture put its hook on noexec `/run`;
Git skipped it. Those runs do not prove hook/runtime checks. The current native
wrapper checks the actual namespace, credentials, ioctl denial and hook access
before starting Git. Hooks use an executable root-owned shell entry point and a
fixed Python `-c` loader: Python file startup itself uses blocked FIOCLEX on the
observed host. No ioctl restriction is relaxed. The manual fixture now places
positive-case hooks on the executable root filesystem, with a separate noexec
negative case. Historical source hashes for the deployed guard/drop-in are unchanged.

`quota_broker.py` is a root-only local command, with no listener or installer.
`quota-broker.disabled.example.json` deliberately disables it. It requires a
separate purpose signing key, root-owned immutable store mappings, reviewed hook
and launch-helper hashes, and a private durable journal on the new filesystem.
Do not expose it through sudo, HTTP or SSH until the remaining G2 checks pass.

Forge commits an allocated-byte SQL reservation and digest-bound admission before
returning a signed 120-second ticket. Root verifies the store epoch and project
metadata, saves an intent, sets and reads back the reservation's kernel ceiling,
then starts one bounded native receive. The launcher hides every other repository,
denies ioctl, removes capabilities, scrubs the environment and limits writable
paths to the charged repository. Its root-owned pre-receive hook checks the actual
sandbox and permits one non-deleting main-ref update. No application key reaches Git.

Immediately before native ExecStart, a root-only ExecCondition consumes a durable
one-use launch permit. It checks boot, phase and admission deadline under the same
per-operation lock used to persist recovery revocation. A queued/restarted unit
cannot pass after consumption or revocation; native Git never gains root privileges.
Only this fixed root condition bypasses the native unit's privilege restrictions.

After the native cgroup exits, syncfs, measurement and a read-back frozen quota
precede the durable closed record and signed settlement receipt. Only that receipt
can release an allocated-byte reservation. Unknown outcomes stay charged. `inspect`
recovers an existing receipt without executing Git or deleting anything. Persistent
tombstones and the inherited repository fence prevent replay and delayed launch.

`Application/tools/check-native-broker-host.ps1` is an explicit manual disposable-fixture test;
CI never invokes SSH. It requires a local test Docker project, an SSH target/key
path and `-DisposableXfsVerification`, and checks the already provisioned exact XFS
UUID. It reserves project 900061 only when empty/unlimited and unleased, creates
synthetic SQL/native state, tests a real receive and settles its signed receipt
twice. `-CrashAfterClose` exits before acknowledging, then inspects from a new
process. Cleanup requires matching fixture identity, inactive unit and free lock.
Secrets travel through stdin, not command arguments or local files. A failed
partial setup deliberately requires attributed operator cleanup; never rerun by
deleting an unidentified lease. This test does not install the production broker.

The explicit root `reconcile <operation UUID>` command accounts interrupted work
without deleting payloads or replaying Git. It requires the new launch fence and
the same boot/store identity, durably revokes the permit, confirms no native job,
PID or populated cgroup remains, then syncs, observes main, measures all allocation
and freezes/readbacks quota before a closed receipt. Main must match the admitted
baseline or target; any other value stays charged. Leftover objects, quarantine and
locks remain charged as used bytes; this does not certify repository health or
authorize their removal. Missing/legacy journals and changed boots/epochs need
separate reviewed recovery. Receipt inspection remains read-only.

Manual tests accept `-RecoveryScenario pre-ref`, `post-ref` or `hook-denied`.
They prove held SQL reservations/retry denial before reconciliation and exactly-once
settlement afterward. The interrupted tests seed an existing committed baseline
and compare every stored file's content before/after recovery. A delayed synthetic
unit explicitly bypasses the broker in the root fixture to prove the actual root
condition denies its revoked permit. No production service is installed.

## Backup diagnostics and isolated rehearsal

`recovery_audit.py` reads an explicitly supplied recovery inventory, bounded native
tree and journal, plus independently observed filesystem/epoch/project/boot/allocation.
It captures or compares content hashes, directory/owner/mode metadata, SQL versions,
reservation totals and ticket/store bindings. Audit requires an externally pinned
manifest SHA-256. It rejects symlinks, hardlinks, special inodes and budget overruns.
The initial limits are 512 MiB of logical file content, 100,000 inodes, 1,000 operations
and a 16-MiB manifest; they are fail-closed engineering bounds, not capacity acceptance.

The tool performs no restore, SQL/quota write, native launch or settlement. Even a
matching point always returns `admissionReady: false`, `actionsApplied: false` and
`requiresIndependentReview: true`. Caller-supplied identity and manifest pin are not
freshness, authenticity, quiescence or current-authority proof. Keep these diagnostic
artifacts private. A missing journal, changed epoch/boot, uncovered native allocation
or mismatched bytes/metadata must not be bypassed by editing the expected manifest.

The explicitly guarded local/test command
`git:inspect-reservations <repository> --recovery --environment=testing --database=projectforge_test`
exports native bindings/versions without ticket signatures, signing keys or credentials.
The default inspection projection and production-target denial remain unchanged.

The manual host tool supports `-RecoveryScenario post-ref -BackupRestoreRehearsal`.
`-RestartTestDatabase` additionally restarts only the named local Forge database
container. The rehearsal restores only its synthetic SQL rows with global charges
held, copies its private Git/journal fixture into a separate bounded XFS project,
reapplies metadata, and runs unprivileged read-only Git fsck. Changed-epoch and
missing-journal/corruption/wrong-pin controls must remain denied. It cleans only
attributed test state. These same-volume temporary copies are not disaster backups;
no destination, schedule, retention, encryption/key recovery or production restore
has been configured by this work.

## Live reboot probe

`Application/tools/check-host-reboot.ps1` supports only Prepare, Verify and Cleanup. It never
executes reboot. It records a private root manifest and fsynced disposable native-owned
file in project 900063 (1-MiB cap), checks actual quotas/services/TLS status, and
requires a changed boot ID plus successful current-boot verifier execution for a
reboot Pass. Same-boot Verify is explicitly pending. Cleanup refuses mismatched
source/run identity, unexpected files or changed content. Use the same pinned source
for all phases. See the [reboot procedure](../../../Docs/SDLC/04-System-Design/03-Low-Level-Design/I41-Reboot-Procedure.md)
before the separate maintenance decision; the existing website will be interrupted.
