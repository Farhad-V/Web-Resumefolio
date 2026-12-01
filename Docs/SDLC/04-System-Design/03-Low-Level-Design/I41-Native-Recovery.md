# Fenced accounting of interrupted native receives

Date: 2026-12-01. Base: PR #82 merge `d87785d1442d9ee2a2ef3655c1e72182e123f1e6`.
Related #38/#41. The broker and public Git remain disabled; no production installer
or remote recovery endpoint is added.

## Contract and preserved data

An explicit root operator may reconcile one interrupted operation on the same
boot and immutable filesystem/project/store epoch. Recovery never replays Git,
rewrites a ref, rolls back a commit or deletes any stored file. All remaining
allocated bytes, including incomplete objects, quarantine and locks, become used
bytes before reservation release. This is safe accounting, not automatic cleanup
or repository-health acceptance. Retained locks may still need separate reviewed
repair. Missing journals, legacy launches, changed boots/epochs, unexpected refs,
unconfirmed worker death or changing measurements retain the charge.

The broker parses only the bounded initial one-ref command and flush, allowing a
non-deleting main update. It compares the declared old value with an independent
bounded observation of loose/packed main before saving intent. The durable record
binds baseline and requested target, alongside the signed ticket/store identities.
Pack interpretation remains in unprivileged Git. No repository configuration is
executed by root; ref observation reads bounded regular files after project checks.

## One-use launch and recovery revocation

New records carry `launchFenceVersion: 1`. A root-owned, hash-verified
`native_gate.py` runs as the service's fixed privileged ExecCondition before native
ExecStart. Under a per-operation flock it requires launching phase, same boot and
unexpired admission; it fsyncs a running transition before permitting startup.
The same gate cannot be consumed twice. Native ExecStart retains UID/GID 10003,
NoNewPrivileges, no capabilities, ioctl denial and the private repository namespace.
The root condition takes no pack, command override or application key. This uses
the documented privileged command prefix; see [systemd.service](https://www.freedesktop.org/software/systemd/man/256/systemd.service.html).

Recovery acquires the existing per-repository fence, reloads the operation and
requires the new fence version and current boot. It atomically saves reconciling
under the same per-operation lock **before** stopping the fixed native unit. A
queued condition either consumed its permit before revocation, in which case
stop drains that unit, or observes revocation and cannot start Git. Delayed
systemd client delivery and unit restart do not reopen the consumed permit.
The inherited launch-helper lock still denies recovery while its client is alive.
No helper is killed merely to obtain the lock.

The stop/observation requires loaded/not-found unit state, inactive/failed activity,
zero main/control PIDs, no pending job, and an unpopulated cgroup if one remains.
An unsuccessful stop is accepted only with an explicitly not-found unit. Errors
preserve the durable revocation and SQL charge. Root then verifies the current
filesystem, mapping, project inheritance and source hashes; syncfs precedes reads.
Main must equal the baseline or target. Measured allocation must be aligned and
within the original ceiling. A nonzero frozen hard limit, readback, another
syncfs/ref/allocation observation and durable close precede the signed receipt.

The existing Forge authenticated finish verifies that receipt against the original
ticket digest, settling once. `recoveryOutcome` is `unchanged` or
`target-ref-observed`, with observed before/after hashes. Neither claims the client
received a successful push acknowledgment. An unchanged ref can coexist with
retained newly allocated objects; those bytes are counted. A repeated reconcile
or inspect of a closed operation returns the receipt without native work.

## Required hook-start correction

The original live fixture placed its hook under noexec `/run`. Git silently skipped
it even with mode 0755, so earlier hook-runtime assertions were not established.
The continuation reproduces this failure and adds `native_worker.py`, a root-owned
hash-verified wrapper that checks actual credentials, namespace, scrubbed environment,
hook executability/readability and a denied project-mutation ioctl **before Git**.
The payload policy is separately hashed, root-owned and readable; repository hooks
remain replaced with the fixed image-owned path.

The observed Ubuntu Python file startup calls FIOCLEX; denying every ioctl makes
that startup fail. A fixed `-c` loader opens only the root-owned program with normal
O_CLOEXEC file access. The executable shell hook preserves Git stdin and uses the
same loader for its root-owned Python policy. No ioctl restriction is weakened,
and positive-case fixture hooks now reside on an executable root filesystem.
Both unprivileged loaders use Python isolated mode (`-I`) so a repository module,
PYTHONPATH or user site cannot replace their trusted imports before verification.
The negative noexec case must deny before Git, preserve all store contents and keep
the reservation uncertain until explicit recovery.

## Remaining gates

The host mount/quota/service reboot check was demonstrated in merged PR #85.
Remaining admission gates cover safe denial after journal loss/rollback or changed
boot/store identity, legacy unknown operations, retained-lock/quarantine handling,
provisioner/inode/journal policy, runtime/proxy validation and combined workload
capacity. An uncertain operation must remain charged and unable to launch; providing
an automated repair or authoritative epoch-adoption mechanism is not required to
prove that denial. An operator rollback that falsely retains the old epoch remains
outside this protocol's detection guarantee. G2/G5 remain unaccepted.
