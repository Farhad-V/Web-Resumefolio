# I38-T01a — Identity compatibility refinement

Status: candidate Design refinement, review pending. This records required integration work discovered by the #38 spike; it does not change the selected SSO/actor-token contracts or authorize enablement. Base: merged PR #73, `fb3058c38402d732f7b861f874398b095a2f81b5`.

## Controlling contracts

[API §5.11](05-API-Specification.md#mvp-browser-and-native-interface-contracts) selects Core Passport authorization code with PKCE S256, independent Forge sessions, a one-use browser-bound state/verifier and five-minute callback deadline, subject-derived user-info, five-minute access lifetime, encrypted server-side tokens, no MVP refresh tokens, and current Core status on later protected requests. The actor-JWT paragraph separately pins RS256, Core issuer, `projectforge-api` audience, immutable UUID subject, action scopes and at most five minutes. A Core OAuth access token is not that actor JWT.

## Observed compatibility disposition

Locked probe versions: Passport 13.12.0, League OAuth2 Server 9.5.0, League OAuth2 Client 2.10.0, JWT signature verifier firebase/php-jwt 7.2.2. Existing dependency versions were not upgraded. These are development-only dependencies; Core suppresses Passport auto-discovery. Stock package migrations run only in the guarded Core test schema.

| Observation | Required integration before identity acceptance |
| --- | --- |
| A real canonical Core UUID cannot be persisted in stock `oauth_auth_codes.user_id`; strict MySQL rejects numeric truncation. Stock access-token `user_id` is also a BIGINT in the inspected package migration | Review an owner-local package UUID mapping/schema and compatibility/rollback plan; preserve binary domain IDs and canonical package/session IDs. Exercise the real Core provider and user-info subject derivation end to end; do not cast UUIDs to integers or invent a second identity |
| A cryptographically valid stock OAuth access token has client-ID audience and no issuer claim | Preserve token purpose separation. The Core resource token belongs at its pinned user-info receiver; do not accept it as the Forge API actor JWT merely because its signature verifies. Implement and test the separately pinned actor issuer/audience/scope contract |
| Stock authorization-code expiry is about ten minutes; the issued access lifetime exceeds five minutes; a refresh token is returned | Explicitly bound the receiving callback/state to five minutes, configure and verify a five-minute access lifetime, and prevent refresh issuance/use for the selected MVP client. Stock code expiry alone cannot enforce the callback deadline |
| Actual engine requests deny wrong PKCE verifier, wrong redirect, code replay and unknown scope without another token issuance | Retain those engine controls and add receiving-boundary S256-only validation, exact pinned endpoints, durable one-use browser state/verifier and callback expiry. Engine denial does not prove browser-context binding |
| GenericProvider constructs state and S256 challenge, and can restore the verifier for token-request serialization | Persist/consume those values in the initiating Forge browser context. Add real server-to-server exchange, fail-closed error handling, encrypted token storage and session fixation/replay tests; mocked request serialization is not interoperability evidence |
| There are no enabled SSO/status/actor-API receivers in this candidate | Add subject-derived user-info and a separate narrow status service credential, two-second timeout, current active/explicit entitlement checks and local grants with no positive cache. Test revoked entitlement, suspended account, unavailable/malformed status and wrong/missing action scope on each receiving surface |

No library vulnerability is asserted from configurable defaults. These findings show why installing the selected packages is insufficient to pass the application's contracts. No hand-written OAuth replacement, shared session/key/database, caller-selected identity or fallback positive status cache is approved.

## Required continuation and G2 decision

I38-T01b must implement the owner-local adapters and a real isolated Core/Forge SSO/user-info/status/API journey, with exact issuer/redirect/client configuration and allowed/denied evidence. Use the same selected package pair. Review concrete configuration and actual measurements before acceptance; do not substitute the diagnostic numeric subject for a Core account.

I38-T02 must still exercise actual HTTPS Smart HTTP/PAT clone/fetch/push, read/write and ref restrictions, revoked/forged/expired/wrong-repository credentials, anonymous/dumb denial, path/header/environment/hook isolation and quota/ref races. I38-T03 must record the combined G2 disposition. The native Git guard remains unconditional until mandatory evidence and the owning enablement review are satisfied.

## Primary references

- [Laravel 13 Passport documentation](https://laravel.com/framework/docs/13.x/passport): selected package grant and PKCE integration.
- [League client usage](https://github.com/thephpleague/oauth2-client/blob/master/docs/usage.md): GenericProvider state and PKCE verifier restoration. The locked source, not a moving documentation branch, controls probe results.
- [RFC 7636](https://www.rfc-editor.org/rfc/rfc7636): independent S256 verifier/challenge example used by the engine probes.
- [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700): authorization-code and redirect/PKCE security context.

Executed results, test limitations and exact candidate tracking are in [Sprint 04 evidence](../../05-Agile-Iterative-Development/Sprints/Sprint-04/Evidence/I38-T01a.md). G2 remains **not satisfied**; neither #38 nor I38-T01 is complete.
