# I39 — Pinned actor JWKS and bounded rotation

## Change

Core signs actor JWTs with a separate RSA actor key and an explicit kid. Its
public-only discovery endpoint is /.well-known/jwks.json. OAuth signing material
is independent. Forge resolves only the configured issuer's exact JWKS URL,
requires RS256, bounds transport and JSON/key sizes, rejects duplicate members
and key IDs, and fails closed on unavailable or malformed discovery. Token URLs
cannot select a discovery endpoint. No previously fetched key is retained as an
availability fallback. Current Core status checks remain required.

Retired public keys carry rf_retired_at. Publication and verification stop using
them after 300 seconds, the maximum actor-token lifetime. A retired key cannot
authorize tokens issued after its retirement or expiring beyond that overlap.
Historical PHPUnit tests explicitly opt into static-key mode only under testing
with an empty JWKS URL; real connected fixtures use discovery. Production cannot
use that compatibility path.

## Local evidence — 2026-12-11

- Core foundation/integration: 376 tests / 7,324 assertions; Pint 268 files;
  PHPStan passed. Log: .local/i39-jwks-check.log (prior completed integration).
- Fresh Forge check after adding the connected rotation fixture: 103 tests /
  806 assertions; Pint 106 files; PHPStan passed; git diff --check passed.
- Connected rotation: jwks_before 4, jwks_overlap 6, jwks_retired 6 checks passed.
  These call the real Core discovery/mint endpoints and real Forge verification.
  The original OAuth credential mints under key B; A and B work during overlap;
  A is omitted/rejected beyond the overlap while B remains accepted.
- Retirement-boundary coverage sets the synthetic manifest retirement timestamp
  to 301 seconds in the past; it does not wait 301 seconds or change system time.
- That run also passed read_verify 63 and Core consumer 23 checks. The overall
  connected journey was interrupted during a later Core outage/shutdown phase;
  this run is NOT claimed as a complete journey. Log:
  .local/i39-rotation-connected.log.
- Interrupted run 8e3d728a-8b77-40e7-95f3-dc534da44f59 had zero worker reservations.
  Existing run-scoped Forge/Core cleanup returned success. A preliminary ad-hoc
  SQL guard lacked test DB configuration and failed; its PHP process returned
  zero, so it was not an effective guard. It is not verification evidence.

## Configuration and rotation procedure

Keep identity disabled until its intended configuration is provisioned. Core:
IDENTITY_ACTOR_KEY_ID selects the active kid;
IDENTITY_ACTOR_PRIVATE_KEY_FILE contains its private PEM;
IDENTITY_ACTOR_PUBLIC_MANIFEST_FILE contains public JSON:

    {"keys":[{"kid":"actor-a","pem":"PUBLIC PEM","retiredAt":null}]}

Forge: IDENTITY_JWKS_URL must equal the configured Core issuer, with trailing
slash removed, plus /.well-known/jwks.json. Use HTTPS with normal certificate
verification; only the exact internal testing fixture issuer permits HTTP.
Never mount an actor private key in Forge or place it in the public manifest.

For planned rotation, coordinate Core's new private key and active kid with a
manifest containing the new active public key (retiredAt null) and previous
public key (retiredAt integer Unix seconds at the switch). Refresh the serving
process/configuration so the set is consistent; the connected fixture recreates
only synthetic Core. Do not sign with the old private key after retirement.
Retain the public overlap for at most 300 seconds, then remove the retired entry.
Emergency retirement may remove it immediately and invalidate outstanding JWTs.
Do not roll back by reactivating a retired or compromised key.

## Acceptance boundary

The criterion review document describes baseline 7817eaa, before this change.
This evidence addresses its JWKS implementation gap. Hosted CI must still verify
the complete candidate journey. Production ingress, deployment configuration,
broader gates and issue #39 completion are not asserted by these local results.
No independent review or hosted CI success is claimed here.