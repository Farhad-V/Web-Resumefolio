# I13-T03 — Safe artifact retirement and interrupted cleanup

Extends merged text/image admission and owner delivery/selection (PRs #92–#94).
Applies to the currently admitted small formats and their attributed source/output
reservations. It does not create publication/submission lifecycle policy, remove
historical references, implement other media producers or claim whole #13 acceptance.

## Explicit owner command

GET `/media/{artifactId}/retirement` previews without changing bytes, references,
quota or artifact state. POST to the same route takes only `expectedVersion`,
rechecks current owner/session/factor authority and applies the reviewed intent.
Another account, including an administrator, cannot preview or apply it.

Preview returns the permitted artifact projection, outcome, requested version and
remaining allocation count. Outcomes are `eligible`, `held_reference`,
`held_state`, `cleanup_pending` or `deleted`. Active image/receiving workers cause
429 rather than a guessed abandoned-worker decision. A held apply or stale version
conflicts. The response exposes no worker token, private path or inode identity.

The My Files interface separates check/review from permanent removal, identifies
the file, warns that removal is irreversible and offers Cancel. Unavailable image
attempts use the same path. Pending cleanup and recent completion remain visible;
retries resolve the same durable intent. Unknown request outcomes are not blindly
repeated. Existing interrupted-upload reconciliation is exposed for receiving or
uncertain upload tickets, with eligibility preview and explicit discard.

## Reference and writer fences

Retirement acquires the image processor slot, then both receiving slots, then the
existing global → actor → owner-account SQL lock. Reservations are locked in UUID
order. This is compatible with the image pipeline and excludes active receivers
and image parents without relying on elapsed time. All kernel slots are released
on failure; a killed parent releases its slots. An orphan codec has only its
stdin/stdout channel and cannot independently finalize a stored artifact.

The actual `resume_artifacts` association is checked even if a draft's storage
reference projection is absent. Any remaining draft, publication, submission,
rendition, other-artifact or unknown reference holds the associated bytes. Legacy
protection, or a protected reservation without this artifact's attributable
reference, also holds it. Archived/deleted consumer rows do not imply permission
to erase their associations. This slice never removes historical consumer refs.

An eligible text artifact binds one canonical reservation. An image binds its
canonical, original and output identities from the existing owner-scoped journal;
duplicate identities collapse. Missing attribution fails closed. No client chooses
which storage keys or reservations to reclaim.

## Commit intent, then unlink, then settle

One transaction creates `artifact_retirements`, keyed by artifact and owner with
the originally requested version. It changes the artifact to `deleting`, fences
an unfinished image journal by setting it failed and clearing its worker receipt,
removes only the artifact's own storage references, and sets committed uncertain
cleanup intent for each unreleased reservation. No bytes are unlinked here.
The public retirement operation refuses a caller-owned outer transaction, preventing
a savepoint from hiding the durable fence before a filesystem effect.

After that commit, each reservation runs the existing inode-bound confirmed-cleanup
protocol. Actual absence or attributable successful unlink permits exactly one
quota settlement. A failure, unreadable store or replacement/unproven inode leaves
the allocation charged and unavailable. A database rollback or process kill after
unlink retains the committed cleanup fence; a retry observes absence and settles
once. Neither a timer nor a failed observation frees allowance.

Only when all attributed reservations are `released` does another transaction set
the artifact `deleted`, record completed_at and emit the retirement audit event.
Metadata, image journals, released reservation tombstones and the original-version
receipt remain for retry attribution. Repeating the same version resolves the
same result; different intent conflicts. Migration rollback refuses to discard
nonempty retirement receipts.

Owner selection and retirement serialize on the same actor/artifact authority.
A selection that commits first holds retirement; a retirement fence that commits
first makes selection fail. New delivery and image completion cannot restore
`deleting`/`deleted` artifacts. Old image receipts are rejected; private failure
bookkeeping cannot turn a deleted artifact back into a failed/usable one.
Already admitted/downloaded bytes cannot be recalled.

There is no background deletion scheduler, age-only image restart or automatic
claim of unknown files. Unproven replacement bytes remain held for separate
operator investigation. Production storage/filesystem behavior and full
publication/submission workflows require their own integrated evidence.
