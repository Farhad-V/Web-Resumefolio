# Forge host storage boundary and quota admission continuation

Date: 2026-12-01. Base: PR #81 merge `baf8b4577a138a68558d47113caf048bdeb4f500`.
Related #41/#38. This candidate versions the observed host boundary and implements
its disabled-by-default broker continuation; it does not enable public Git.

The [native recovery refinement](I41-Native-Recovery.md) supersedes the original
launcher/hook assumptions: verify hook executability before Git, use the fixed
loader compatible with ioctl denial, and consume/revoke a durable one-use launch
permit. The initial `/run` fixture hook was skipped on noexec; see corrected evidence.

## Observed boundary and mandatory correction

The approved volume is identified by its provider ID and filesystem UUID, never by
an assumed `/dev/sdb` name. The exact deployed artifacts and checksums are in
`Application/docker/host-storage`. It uses a separate XFS mount, user/project enforcement,
3-GiB aggregate UID allowance, 512-MiB maximum repository allowance and the selected
physical reserve. Missing/wrong mounts and inactive enforcement deny readiness.
The bare mountpoint is root-owned mode 000. The fstab nofail option preserves host
boot availability; the future worker requires and binds to the intended mount.

The native inode owner **could change a project ID despite zero capabilities**.
The prior ownership-only assumption is rejected. All admitted native children must
inherit the measured ioctl-denying seccomp sandbox, NoNewPrivileges and capability
removal. A project ID/policy file without runtime enforcement is not security
acceptance. Broker scratch/object paths must remain inside the charged project;
an otherwise writable runtime directory is not a per-repository allocation fence.

Actual host tests used valid native packs and real quotas; CI contract tests use
controlled OS observations and do not claim to execute XFS. The tests/record retain
the ENOSPC finding (confirmed by an identical-pack larger-quota control), the
ownership escape and its tested sandbox correction. Full reboot, backup/restore,
combined capacity and G2/G5 remain pending.

## Broker ordering and failure contract

The continuation must reserve allocated bytes in Forge SQL before issuing an
operation-specific authenticated ticket. Logical st_size rows cannot be silently
adopted as allocated-byte baselines. Tickets bind repository, filesystem UUID,
project ID, store epoch, operation, before allocation, growth and a short admission
deadline. Every native start still receives current write authority at admission;
discovery/ticket retries do not grant additional receives.

A privileged local broker verifies the ticket and root-owned store mapping, then
fsyncs its operation intent before changing a project quota. It reads back a hard
limit no larger than before-plus-reserved allowance and 512 MiB, and checks current
allocation again before persisting a launching state and starting one fixed native
service in the required sandbox. The SQL reservation stays charged across every
lost response/crash. Expiry never releases capacity. Durable operation tombstones
and a repository fence reject duplicates and delayed starts, including after a
broker restart. Zero XFS hard limit means unlimited and must never be used as a
freeze. Quota and SQL updates and native refs are separate transactions.

Before settlement, recovery must fence the operation, establish actual worker/
boot/store epoch and ref outcome, confirm attributable cleanup/absence, and submit
measured allocated bytes with the current SQL version. Unknown/running/stale work
stays held; no blind replay or automatic expiration sweep is allowed. A stale
measurement or a policy hash alone is insufficient proof. Current public Git guard
and normal authority/broker defaults stay closed throughout this continuation.

## Implemented candidate

The Forge migration adds `measurement_kind`, operator-owned `git_native_stores`
and immutable digest/store bindings in `git_native_admissions`. All reservations
serialize under the existing global SQL lock. Mixed logical/allocated inventories
are denied; historical filesystem/project/epoch changes require reviewed migration.
The service-authenticated admission endpoint also checks the current PAT, grant
and Core account status. The separate HMAC key is read from a file and is never
inherited by native Git. Admission and finish routes remain disabled by default;
the public Git middleware still returns 503.

The root adapter uses fixed paths/commands, an atomic fsynced journal and a real
per-repository flock. A root-verified helper retains the same open-description lock
while systemd-run is queued/running, even after the broker parent is killed.
Native descendants do not inherit that descriptor. A consumed intent remains a
tombstone. Unknown operations block that repository and retain their SQL slot.
An admission deadline is checked again immediately before the launching record;
it is never a capacity lease or permission to replay.

The fixed native service has a 30-second runtime, cgroup exit semantics, 256-MiB
memory/32-task/64-descriptor limits, no capabilities, NoNewPrivileges, denied ioctl,
restricted address families and a read-only system. A private mount namespace hides
the repositories parent and binds back only the selected store. TMPDIR/HOME point
there; other temporary/application/secret/journal paths are inaccessible. Input is
bounded to 64 MiB and aggregate output to 256 KiB. Git configuration is scrubbed;
root-owned hooks replace repository-controlled hooks. The hook verifies actual
UID/capabilities/seccomp, an EPERM ioctl probe and single-store namespace before
allowing exactly one non-deleting `refs/heads/main` update. Non-fast-forwards are denied.

Successful cgroup exit is followed by syncfs, allocated measurement, a nonzero
frozen hard limit, readback, another syncfs/measurement and a durable closed record.
The signed receipt binds the original ticket digest. SQL settlement is idempotent
and rejects generic completion for allocated accounts. A process lost after the
closed record can recover via read-only inspect; an unknown outcome cannot become
a closed receipt through this path. No automated unknown-ref cleanup is implemented.

The full-host mount/quota/service reboot check was demonstrated in merged PR #85.
Remaining rollout gates cover unknown-worker/ref reconciliation, fail-closed
epoch/journal handling, production inode/metadata/journal retention
policy and combined-capacity acceptance. The current root metadata walk is bounded
at 100,000 inodes as an initial fail-closed engineering limit, not a production
inode policy. Journal overhead is root-owned on the reserved filesystem; its
retention/scale needs acceptance before enablement. The broker is not installed
on the host by this change. G2/G5 and issues #38/#41 remain open.
