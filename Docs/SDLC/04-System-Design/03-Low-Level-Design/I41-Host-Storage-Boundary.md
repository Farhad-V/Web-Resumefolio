# Forge host storage boundary and quota admission continuation

Date: 2026-12-01. Base: PR #81 merge `baf8b4577a138a68558d47113caf048bdeb4f500`.
Related #41/#38. This candidate versions the observed host boundary and implements
its disabled-by-default broker continuation; it does not enable public Git.

## Observed boundary and mandatory correction

The approved volume is identified by its provider ID and filesystem UUID, never by
an assumed `/dev/sdb` name. The exact deployed artifacts and checksums are in
`docker/host-storage`. It uses a separate XFS mount, user/project enforcement,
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
