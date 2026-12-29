# Verified copied-file recovery (#27)

## Scope and trust boundary

This procedure addresses the copied-inode failure retained in
[the original rehearsal](05-Quality-And-Recovery-Evidence.md#recovery-27).
It is restricted to operator CLI execution on recognized Linux local/test Core
databases. It is not a production restore or release approval. Core and Forge
remain independently keyed; the restored Core needs its original application
key. Protect that key, the database dump, the proof bundle and the private files
together. A compromised operator, application key or database backup is outside
this procedure's trust boundary.

`storage:copy-proof` authenticates a statement with Laravel's existing encrypted
envelope only after the source's original payload identities and canonical
hashes pass. The statement binds a snapshot UUID, environment/database,
owner/authority, artifact, reservations, references, quota accounts and image
admission metadata. All applications, writers, processors and workers must be
quiesced while producing the proof and paired SQL/files. The local fixture
helper stops both HTTP apps and starts no workers. A proof is not a signature
over the entire SQL dump; trusted paired backup handling remains necessary.

Old snapshots without a source proof remain unavailable. Equal file hashes
alone cannot create missing source provenance. Do not edit identity columns,
disable `ArtifactContent` verification, or broaden `storage:rebind-device`,
whose unchanged-inode contract remains intact.

## Recovery controls

`storage:recover-copy` requires explicit environment/database, target UUID and
review reference, disabled-by-default `STORAGE_COPY_RECOVERY_ENABLED=true`, a
matching `STORAGE_COPY_RECOVERY_TARGET`, and file-based maintenance mode.
It exposes no HTTP route. Preview writes nothing. Its token binds the source
proof, database state, target, review, root and observed copied identities.
Apply rechecks these under database, receiver and processor locks. All copies
of an artifact, including image source/output, must pass together.

The operator must provision an isolated, trusted private storage volume with
runtime-owned directories/files and no group/world write permissions. Payloads
must be regular single-link files under canonical confined paths. Symlinks,
hard links, changed bytes, stale versions/authority/references, changed paths,
another key/owner/target, busy receivers and replay fail closed. Apply updates
only payload identities and artifact/reservation versions/timestamps, and
records `storage.copy_recovered` with snapshot/target/review/proof digest.
Quota, references, ownership and canonical bytes remain unchanged.

Each artifact is one database transaction. A bundle previews every artifact
before writing, but the whole bundle is **not** one atomic transaction. If an
apply or protected read fails, the helper exits before HTTP startup and retains
maintenance mode, volumes and evidence. Keep the target offline and review
its audit/version state. Do not blindly replay a partially applied bundle or
overwrite retained target volumes; already-applied proofs are stale by design.
Use a new explicitly scoped recovery run after resolving the failure.

## Isolated reproduction

Build both candidate images with `Application/docker/Dockerfile` at a committed
source revision; keep exact image IDs and logs. Use a fresh run from
`Application/tools/quality-local.ps1 Up`, then tag its two candidate images and
select `Candidate`. Never reuse normal development storage or production data.
All subsequent helper calls require `-Run <the printed 32-hex ID>`.

1. `Seed -Fixture load`; `Load -WarmupSeconds 1 -MeasureSeconds 1` creates the
   exact committed draft expectations. This short run is recovery setup, not
   new performance evidence or a replacement for the existing 900-second run.
2. `Integrity -Label before` records domain, bytes, original identities,
   versions, references and quota digests.
3. `Snapshot -Label verified -VerifiedCopies` quiesces both apps, exports
   proofs from verified original files, and captures paired SQL/private files
   plus hashes and source/image metadata. Keep its private bundle under `.local`.
4. `Restore -Label verified -VerifiedCopies -Review GH-27-copy` refuses existing
   target containers/volumes and validates manifest confinement/hashes. It
   copies into new databases/storage, fences copied sessions/OAuth tokens,
   enters maintenance, previews/applies proofs and checks protected reads
   before disabling recovery mode and starting HTTP. Workers remain stopped.
5. Run `node Application/tools/browser-qa/quality-recovery.cjs
   .local/quality-<run>/restored-state.json restored --verified-copies`.
   The verifier checks exact drafts/publications/file bytes, cross-owner
   denials, unchanged business/quota/reference digests and only the permitted
   identity/version changes plus one audit per artifact.
6. `Down` stops only this named source/restore pair. Retain all volumes, logs,
   proofs and snapshots privately; the helper never removes volumes.

The standalone artisan command takes owner/artifact UUIDs and a private regular
JSON file containing `proof`. Supply `--target`, `--review`, `--environment` and
`--database` for preview; add `--apply --preview-token=<returned token>` only
after inspecting the preview. Export the proof with `storage:copy-proof` while
the original source is still verified, using the same snapshot/environment/DB.
Do not print proof bodies or keys into shared evidence.

## Verification record

The integration rehearsal and final check results will be recorded here after
execution. The original failed restore remains retained as regression evidence;
this document does not erase or reinterpret it. ADR-006's withdrawal of the
former T08 mandatory storage/restic/RPO/RTO obligations still applies.
