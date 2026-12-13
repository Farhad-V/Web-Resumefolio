# Interrupted native receive accounting evidence

Date: 2026-12-01. Candidate: this revision on `feat/41-native-receive-recovery`.
Base: merged PR #82, `d87785d1442d9ee2a2ef3655c1e72182e123f1e6`.
PR/issues attach the exact submitted head and hosted CI. #38/#41 remain In Progress.

## Review/merge of the preceding checkpoint

PR #82 was reviewed on `6ab24de20d8caa80ebfa547e372a24198c768dae` with no blocking
findings identified within its gated contract. Fresh review reproduced 25 Linux
tests and Forge 47 tests / 292 assertions, Pint 70 files and PHPStan. Its hosted
CI 46687132147 passed. Merge `d87785d1442d9ee2a2ef3655c1e72182e123f1e6` has the
same tree; post-merge CI 46689340333 passed. The review later missed a hook-execution
evidence defect, reproduced and corrected below; it is not presented as a Pass.

## Material evidence correction and diagnosis

Initial pre-ref crash attempts unexpectedly accepted the receive without reaching
the barrier. Bounded synthetic stderr showed Git ignored the hook because it could
not execute. Independent findmnt confirmed `/run` has noexec. Thus PR #82's earlier
normal/lost-close-ack runs establish their quota/SQL/receipt observations, but do
not establish hook execution, runtime hook assertions or hook ref-policy acceptance.
An anchored follow-up review records that correction on PR #82; the old evidence
file is annotated rather than silently replacing history.

Moving the hook revealed Python file startup also failed under all-ioctl denial.
A bounded read-only strace with public `/etc/os-release` showed open succeeded,
then FIOCLEX was denied with EPERM and Python rejected startup. Fixed `-c` loaders
avoid that file-startup path while leaving ioctl denied. A shell-hook draft also
had Windows line endings and was rejected; Linux LF was restored. The delayed-unit
test initially expected exit zero for a skipped condition; actual systemd-run exits
one. The corrected oracle requires exit one, no native output and the actual root
gate denial message, plus unchanged store content. None of these failed attempts
is counted as a passing recovery test.

## Actual host / SQL experiments

Host: existing provisioned XFS volume 107707120, UUID
`e80ea97a-36a7-4111-894b-f57e97e2eb63`, Ubuntu 24.04.4/kernel 6.8.0-124-generic,
Git 2.43.0/Python 3.12.3/xfsprogs 6.6.0. Manual tool:
`Application/tools/check-native-broker-host.ps1`, explicit disposable opt-in and local isolated
Forge MySQL test database. Positive hooks were root-owned under a unique temporary
`/usr/local/libexec` directory; programs/private key context were under a unique
`/run` directory. Only the negative hook case intentionally used noexec `/run`.
The key traveled through stdin, not argv or local files, and was cleaned afterward.

Each fixture seeded a real existing commit using fixed trusted data. The target
was a valid descendant commit in a three-object native pack. Root did not unpack
client input. The pre-ref barrier was appended only to the fixture's root-owned
policy after all real runtime/ref checks; production policy has no pause.
The final fixture also places an empty untrusted `pathlib.py` in the repository;
positive native/ hook execution proves the isolated loaders ignore that import path.

| Scenario | Expected | Observed result |
| --- | --- | --- |
| Normal | Executable hook, native update, frozen quota, signed settle once | Pass; target accepted, 28,672 allocated bytes; repeat finish idempotent |
| Exit after durable close | New process inspects saved receipt without Git replay | Pass; target retained, 28,672 bytes, settle once |
| SIGKILL broker while real pre-ref hook waits | Live launch fence denies recovery; after worker stop, preserve baseline and account all bytes | Pass; real barrier observed, live recovery denied, baseline unchanged, 28,672 bytes retained/accounted |
| Exit after native committed ref but before broker sync/measure/close | New process observes target, preserves all files and reconciles actual allocation | Pass; target-ref-observed, 28,672 bytes, no replay |
| Hook on noexec mount | Wrapper denies before Git; all files/ref unchanged; uncertain SQL charge retained | Pass; native exit one/no output, 24,576 bytes; explicit recovery reports unchanged |
| Delayed native unit after each uncertain case is reconciled | Actual root condition denies revoked permit | Pass; explicit denial message, exit one/no native output, identical store-content snapshot |

The SQL hold phase validated uncertain/idempotent finish, unchanged used baseline,
full growth reservation retained and a fresh receive denied with 429 before recovery.
After the root closed receipt, SQL used bytes equalled the kernel observation,
reserved bytes became zero and repeated finish was identical. All objects, refs,
quarantine/lock files were hashed immediately before/after recovery and were
unchanged. Recovery made no payload deletion or native receive call. The late-unit
test deliberately bypassed Broker.receive from the root fixture solely to test the
actual ExecCondition; that path is not a production entry point.

Cleanup checked matching fixture identity, inactive original/delayed units and a
free repository lock, then removed only attributed synthetic native/SQL state,
reset project 900061's temporary allowance and passed the deployed readiness guard.
No production application migration/deployment, host reboot, broker installation
or public Git enablement occurred.

## Controlled tests and limits

Linux standard-library suite: **42 methods passed** (11 guard, 14 existing broker,
17 recovery/worker). Real signatures, atomic journals, locks, parent SIGKILL and
threaded gate/revocation serialization are exercised. Quota/worker/boot observation
faults use controlled adapters: stop/sync/readback/fsync failures, allocation/ref
drift, active lock, missing/legacy journal and changed boot retain uncertainty.
Ref parsing, loose/packed observation, unit-job/PID checks, fail-closed hook access
and fixed native command policy are covered. These are not kernel/reboot claims.
The original ten recovery tests failed first because reconcile did not exist.

Full rebuilt local Check and exact-head hosted CI are attached to the PR after
execution, including both application suites and existing identity/native-ledger/
isolation/HTTP/SMTP scenarios. Pending gates: changed-boot/journal-loss/legacy/restore
recovery; repository-health or retained lock/quarantine repair; production inode,
journal retention/provisioner policy; application/proxy/runtime rollout and combined
capacity. This establishes same-boot non-destructive accounting, not those gates.
