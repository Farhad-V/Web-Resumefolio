# Reviewed Forge host-storage boundary candidate

These are the exact deployed readiness script, worker policy, verifier unit and
new-volume fstab entry from the 2026-12-01 provisioning session. They are reference
configuration for the identified volume, not an installer or permission to apply
them to another device. No format/mount/account/cloud-purchase command runs in CI.
The current host configuration is not changed by this PR.

The host uses XFS volume 107707120, UUID e80ea97a-36a7-4111-894b-f57e97e2eb63,
at `/srv/projectforge-git`. The non-login UID/GID 10003 has a 3-GiB user hard cap.
Project limits of 512 MiB were tested using disposable repositories; actual repository
provisioning, inode policy and the SQL/quota adapter remain separate work.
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

Run portable read-only guard contract tests with:

```sh
python3 -m unittest discover -s docker/host-storage/tests -p 'test_*.py'
```

Those mocked OS-observation tests are distinct from the recorded live XFS/native
checks. Neither accepts integrated production Git, backup/restore or G2/G5.
