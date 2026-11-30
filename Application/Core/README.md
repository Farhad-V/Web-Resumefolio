# Resumefolio Core

Independent Laravel 13 / Inertia 3 / React 19 foundation, derived from the MIT-licensed Laravel skeleton v13.11.0. Run through the repository's local setup tools; use synthetic MySQL stores only.

The I10-T01 slice adds administrator invitations and one-use activation. Public signup and login routes remain absent. Package sessions use canonical UUID strings; Core identity and invitation tables use owner-local binary UUIDs.

An existing active administrator can use `/admin/invitations`; guests, regular users and suspended/disabled administrators receive 403. Authority is read from the database again inside the issuance transaction. There is no first-user promotion, seeded administrator, public bootstrap or role-assignment endpoint. Initial administrator provisioning still requires the selected reviewed operator procedure. Fortify login/recovery, administrator TOTP/recent authentication and full session revocation belong to I10-T02/T03 and must precede operational use of administrator sessions.

Issuance commits an invited account, SHA-256 token digest, encrypted database-queue job and minimal audit event together. Run a Core worker through `app-entrypoint php artisan queue:work database --stop-when-empty` in the intended local Compose project to deliver queued invitations to Core Mailpit. A queued job is not delivery evidence. SMTP sends have one automatic attempt; reconcile uncertain sends before any manual retry. Consumed, expired or disabled-account jobs are skipped. No provider email is sent by the test suite.

The emailed `/activate#<token>` link opens a React/Inertia form. GET never consumes it; POST requires CSRF, a confirmed 15–128-character password and an eligible invitation younger than 72 hours. Activation locks invitation then account and commits consumption, Argon2id password, account state and audit event together. It does not sign in, grant administration or grant ProjectForge entitlement. Token/password values are excluded from validation flash data; responses disable caching and referrers. Existing accounts cannot be reinvited by this endpoint; resend/recovery requires a later explicit operation.

Run `../../tools/docker-local.ps1 Up` and `../../tools/docker-local.ps1 Check` from this directory, or the corresponding root commands. The suite includes real MySQL concurrency and encrypted-queue-to-Mailpit delivery fixtures. The local isolated helper is the only migration entry point; never point these checks at live stores.
