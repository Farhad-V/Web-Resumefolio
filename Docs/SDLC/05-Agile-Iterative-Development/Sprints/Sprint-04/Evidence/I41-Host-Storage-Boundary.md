# Forge host boundary source and evidence candidate

Date: 2026-12-01. Candidate: this revision on `feat/41-storage-boundary-broker`.
Base: merged PR #81, `baf8b4577a138a68558d47113caf048bdeb4f500`. Related #41/#38.
Exact submitted head and hosted CI are attached to the PR/issues.

**Evidence correction discovered in the recovery continuation:** the initial live
broker fixture stored its hook under `/run`, mounted noexec. Git silently skipped
it. The quota/SQL/receipt measurements below remain observed, but those initial
runs did **not** establish native hook execution, runtime hook assertions or hook
ref-policy enforcement. The earlier review missed this. The
[recovery evidence](I41-Native-Recovery.md) records the reproduced warning, syscall
diagnosis, fail-closed wrapper and corrected executable-hook crash/negative tests.
Public Git remained disabled and the production broker was never installed.

The committed readiness script, worker drop-in, verifier unit and fstab fragment
match the deployed 2026-12-01 configuration. `Application/docker/host-storage/observed-host.json`
records exact source hashes and actual host measurements. No credential, provider
API key, private key or deployed application secret is included. This PR itself
performs no host formatting, mounting, account creation, deployment or enablement.

Actual host evidence: Git 2.43.0 / Python 3.12.3 / xfsprogs 6.6.0 on Ubuntu 24.04.4,
kernel 6.8.0-124-generic. The 32-assertion disposable suite exercised native Git
loose-object allocation denial with retained committed ref, project/global/inode
exhaustion, private-path denial and corrected project-ID escape prevention. The
fsynced native-owned probe and quota configuration survived controlled remount;
disabled enforcement, wrong expected UUID, missing mount and bare-directory
fallback were denied. Native allocated bytes returned to zero after confirmed
fixture cleanup. Website services remained active; TLS-verified HEAD returned 302.

Failure history is retained: strict checker namespace initially observed its own
read-only mount; scoped ReadWritePaths corrected that. Project quota returns ENOSPC
on this kernel; controlled quota increases established causality before changing
the oracle. Most importantly, ownership/capability isolation permitted project-ID
mutation. The passing suite used real seccomp ioctl denial, with independent root
project-ID observation. That correction is mandatory for every future launcher.

Portable guard tests verify selected limits/reserve boundaries, identity/options,
quota accounting/enforcement, policy integrity/ownership and exact snapshot hashes.
They mock OS observations; a CI Pass is not another host XFS or restart Pass. Live
provisioning is historical direct evidence, separately identified above. Complete
host reboot/backup, production broker rollout and G2/G5 remain unaccepted.

## Broker verification on this candidate

The implemented disabled broker was tested on 2026-12-01 with the committed manual
host fixture and a real isolated Forge MySQL test database. Two separate runs passed:
normal completion and process exit 73 after durable close but before acknowledgment.
Each reported eight grouped native checks and five SQL checks, with final native
allocated usage **24,576 bytes**. These counts describe the fixture's grouped
checks, not a claim of thirteen separate test methods.

The normal path committed a real SQL allocated-byte reservation, verified its signed
ticket against the matching root store mapping, installed/read back the XFS hard
limit and performed native Git receive-pack with a valid three-object pack. The
initial test intended to check the hook's runtime ioctl denial, credentials and
single-store namespace, but the hook was skipped as corrected above. The main ref was
accepted; the quota was frozen to measured allocation before the closed receipt.
A fresh broker facade denied replay and inspect returned the same receipt without
native execution. Submitting the receipt twice settled exactly once: allocated
used bytes matched the kernel measurement and reserved bytes became zero.

The process-loss run terminated after the closed record without returning a receipt.
A new SSH/Python process recovered it by inspect, independently checked the expected
main ref, inactive native service and kernel allocated/hard values, then settled
once in SQL. This proves lost-ack recovery at that barrier; it does not prove a
full reboot, unknown mid-receive cleanup or backup/restore safety. Both runs removed
only attributed fixture rows/files after verifying an inactive unit and free lock,
reset their disposable project allowance, and passed the deployed readiness guard.
No production application deployment, migration, broker installation or Git enablement
occurred. The test signing key was ephemeral; it traveled only through stdin and
was removed with the private root fixture and isolated SQL context.

Failures corrected before the final passes: numeric flock command syntax originally
treated the descriptor as a filename; a real inherited-descriptor helper replaced
it and a parent-SIGKILL regression test proves lock retention. XFS project-check
stdout was not a stable success oracle; bounded fd-relative metadata checks now
verify project IDs and inheritance directly. The new manual preflight first denied
an absent quota record; an empty successful quota query is now accepted only for
the initial unallocated synthetic project. Later observations still require a row.

Linux verification: **25 unittest methods passed**, comprising eleven guard contract
tests and fourteen broker tests. They cover signatures/deadlines, duplicate JSON,
atomic intent/close failures, quota/readback/launch/sync failures, allocation drift,
never-unlimited freeze, real lock contention, inherited lock after parent SIGKILL,
output overflow cleanup and fixed sandbox launch arguments. Quota faults use a
controlled adapter; they do not substitute for the real XFS results above.
Forge verification: **47 tests / 292 assertions**, Pint (70 files) and PHPStan passed,
including actual SQL reservation/binding/rollback, native receipt requirements,
idempotent settlement, retained uncertainty, store-identity migration denial,
logical-basis denial and current service/PAT authority on the receiver.
The full rebuilt application regression and exact-head hosted CI are recorded in
PR #82 after execution; their status must be read from that PR, not inferred here.
