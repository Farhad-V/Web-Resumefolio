# I12 independent resume drafts

This implements the private text-draft portion of #12 / I12-T02. It extends the
selected `resumes` and `resume_drafts` contracts; existing profile editing and
stale-save protection remain the I12-T01 foundation. Publication/history belongs
to #40, media to #13, and PDF/sharing to their own stories.

## Content and ownership

One owner has up to 100 named resumes (name 1–120 characters). Each resume has at
most one draft per `en`/`de` locale, with independent safe-integer versions and
ordered entries. Each entry has a stable canonical UUID and 1–2,000 characters
of plain text; at most 100 entries. Empty drafts are valid. No missing language
falls back to another draft or invokes translation. A second language starts
empty in the UI and is authored separately.

Draft `content_json` contains `entries` plus an internal `sourceEntries` mapping
of copied entry IDs to their last explicitly accepted source wording. It is not
returned as an editable client field. A changed draft wording, or an entry without
a source baseline, is an independent override. Source apply cannot replace or
remove it, even with a forged selection. The owner edits such wording directly.
Deleting a draft entry also drops its baseline. Re-adding source content requires
an explicit selection. Selected new source entries append in profile order;
existing draft order and unselected content remain intact. A selected source
deletion removes only an unchanged linked entry.

`source_profile_version` records the source version used by the last selected
copy/apply, not a claim that every draft entry is synchronized. Per-entry baselines
retain the meaning of partially applied sources and protect overrides.

## Private web commands

These are Inertia web routes under the existing session, current-generation,
factor, encrypted-history, no-store and resource-policy boundaries:

| Route | Meaning |
| --- | --- |
| GET `/workspace/resumes` | Bounded owner-only list and own source selection |
| POST `/resumes` | Create named resume + selected first locale draft |
| POST `/resumes/{id}/drafts` | Create a missing locale; duplicate conflicts |
| GET/PATCH `/resumes/{id}/drafts/{locale}` | Read/save only that private draft |
| GET `/resumes/{id}/drafts/{locale}/source` | Read-only comparison, draft/source versions and protected overrides |
| POST `/resumes/{id}/drafts/{locale}/apply` | Apply only selected eligible source IDs after both versions match |

Creation/variant inputs contain `locale`, `expectedSourceVersion`,
`selectedEntryIds`; only first creation adds `title`. Save contains
`expectedVersion`, `entries`. Apply contains `expectedVersion`,
`expectedSourceVersion`, `selectedEntryIds` (nonempty). Unknown authority, version,
content fields, invalid locales, UUIDs, duplicates and over-limit values are
rejected. Unauthorized IDs return 404 before resource-specific validation.

Every mutation locks and refreshes the actor and rechecks session/factor authority.
Source-consuming commands lock actor → profile → resume → draft. Save locks actor
→ resume → draft. Locked versions conflict instead of overwriting newer content.
The actor lock serializes competing owner commands, including profile writes and
revocation. The compound owner FK and resource policy also deny cross-user/admin
access. Audit metadata contains version/locale, never professional wording.

## User experience and failure boundaries

Extend the existing workspace visual system and light/dark tokens. The list leads
to locale-specific editing; comparison shows saved draft and current profile
wording side by side, stacking on mobile. Nothing is selected automatically.
Independent overrides are labelled and disabled. No publish/share command exists
in this slice. Pending saves disable editing; comparison requires a clean saved
draft. Stale/invalid commands show feedback and a GET reload action. The existing
shell retains its unknown-response alert and does not automatically retry writes;
after an uncertain creation, inspect the saved list before creating again.

This slice does not implement a general idempotency/reconciliation protocol,
archival/deletion UI, resume renaming, publication, submitted-history preservation,
media associations, employer retrieval, PDF generation or rich layout templates.
Those outcomes are not inferred from private draft tests.
