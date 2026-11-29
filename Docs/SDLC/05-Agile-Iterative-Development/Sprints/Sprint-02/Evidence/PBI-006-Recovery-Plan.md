# PBI-006 - Capture and isolated recovery preparation

**Not executed.** [Inventory](PBI-006.md) - [Runbook](../../../../06-Deployment-Release/02-Runbook.md) - [Selected T08](https://github.com/Farhad-V/Web-Resumefolio/blob/1f2acaa351ac306cb57cbe4fe9742e8bd90720d9/docs/MVP/baseline/technical-decisions.md#t08--operations-backup-and-release)

## Capture

Preserve T08: encrypted restic on an independent operator workstation disk outside webroot/cloud-sync, with restricted SSH pull for the future server. Before capture, verify destination identity/access/capacity, separately held recovery keys and measured staging that preserves the server safety reserve. Same-host copies and Docker volumes do not establish independence.

Pause writes, migrations, jobs and Git pushes in both systems. Hold that verified boundary through owner-local InnoDB logical dumps, referenced immutable/private files, future bare repositories and protected configuration inventory. Never copy live MySQL data directories. Seal a paired manifest of source/locks/images, schema versions, file hashes/Git refs and both owners' completion before resuming. Protect required application encryption keys separately.

Retain **7 daily / 4 weekly** generations. Review retention groups/dry-run results before authorized cleanup; backup retention must not delete protected application history.

## Restore prerequisites for #27

1. Require explicit rehearsal authority and usable snapshot/keys. Verify fresh project, volumes, schema/users and staging paths; stop if any resolved target overlaps active source data.
2. Isolate networks, remove published ports, disable mail and keep workers/schedulers stopped. Do not reuse live mounts or configuration implicitly.
3. Verify manifest/digests before isolated import. Reconcile current grants, deletions, revocations and pending effects; stop if current authority cannot be established.
4. #27 demonstrates database/private-byte/Git integrity, allowed/denied access and no external replay before any exposure. No restore or production replacement is authorized here.

Sources: [MySQL consistency](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html), [restic retention](https://restic.readthedocs.io/en/stable/060_forget.html), [restore targets](https://restic.readthedocs.io/en/stable/050_restore.html).
