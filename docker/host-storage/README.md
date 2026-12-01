# Reviewed Forge host-storage boundary candidate

These are the exact deployed readiness script, worker policy, verifier unit and
new-volume fstab entry from the 2026-12-01 provisioning session. They are reference
configuration for the identified volume, not an installer or permission to apply
them to another device. No format/mount/account/cloud-purchase command runs in CI.
The current host configuration is not changed by this PR.

The host uses XFS volume 107707120, UUID e80ea97a-36a7-4111-894b-f57e97e2eb63,
at `/srv/projectforge-git`. The non-login UID/GID 10003 has a 3-GiB user hard cap.
Project limits of 512 MiB were tested using disposable repositories; actual repository
provisioning and production inode policy remain separate work. The candidate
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

After the native cgroup exits, syncfs, measurement and a read-back frozen quota
precede the durable closed record and signed settlement receipt. Only that receipt
can release an allocated-byte reservation. Unknown outcomes stay charged. `inspect`
recovers an existing receipt without executing Git or deleting anything. Persistent
tombstones and the inherited repository fence prevent replay and delayed launch.

`tools/check-native-broker-host.ps1` is an explicit manual disposable-fixture test;
CI never invokes SSH. It requires a local test Docker project, an SSH target/key
path and `-DisposableXfsVerification`, and checks the already provisioned exact XFS
UUID. It reserves project 900061 only when empty/unlimited and unleased, creates
synthetic SQL/native state, tests a real receive and settles its signed receipt
twice. `-CrashAfterClose` exits before acknowledging, then inspects from a new
process. Cleanup requires matching fixture identity, inactive unit and free lock.
Secrets travel through stdin, not command arguments or local files. A failed
partial setup deliberately requires attributed operator cleanup; never rerun by
deleting an unidentified lease. This test does not install the production broker.
