# Web Resumefolio

[![Core Application Tracking preview — synthetic records](Docs/SDLC/04-System-Design/02-UI-UX-Design/Validation-And-Handoff/Evidence/Application-Tracking-20261230/core-desktop-light.png)](Docs/SDLC/04-System-Design/02-UI-UX-Design/Validation-And-Handoff/Evidence/Application-Tracking-Showcase.md)

A private workspace for tailored resumes, portfolios, cover letters and manual job applications, with an independent Git and Kanban companion.

**Application Tracking:** organize applications and follow-ups, record progress, and preserve the exact materials associated with a submission. [Explore the engineering case study](Docs/SDLC/04-System-Design/02-UI-UX-Design/Validation-And-Handoff/Evidence/Application-Tracking-Showcase.md) for a 60-second walkthrough, actual-interface captures, design decisions and verification evidence. The preview above uses fictional records.

## Design preview

<table>
  <tr>
    <td width="34%" valign="middle">
      <a href="https://farhad-v.github.io/Web-Resumefolio/"><img src="Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes/UX01/assets/interactive-prototype.svg" alt="Try interactive prototype" width="230"></a>
      <p>Interactive prototype with fictional data.<br>Application in development.</p>
    </td>
    <td width="66%">
      <a href="https://farhad-v.github.io/Web-Resumefolio/"><img src="Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes/UX01/assets/interactive-prototype-light.jpg" alt="Interactive Resumefolio prototype in light mode" width="720"></a>
    </td>
  </tr>
</table>

## Design system

<table>
  <tr>
    <td width="34%" valign="middle">
      <a href="https://farhad-v.github.io/Web-Resumefolio/design-system/"><img src="Docs/SDLC/04-System-Design/02-UI-UX-Design/Design-System/Catalogue/assets/view-design-system.svg" alt="View design system: 48 component families" width="230"></a><br><br>
      <a href="Docs/SDLC/04-System-Design/02-UI-UX-Design/Design-System"><img src="Docs/SDLC/04-System-Design/02-UI-UX-Design/Design-System/Catalogue/assets/design-guidance.svg" alt="Read design system specification and usage guidance" width="230"></a>
      <p>Parts, variants and states.<br>Light and dark examples.<br>Review candidate.</p>
    </td>
    <td width="66%">
      <a href="https://farhad-v.github.io/Web-Resumefolio/design-system/"><img src="Docs/SDLC/04-System-Design/02-UI-UX-Design/Design-System/Catalogue/assets/component-catalogue.jpg" alt="Published design-system catalogue showing matching light and dark button variants" width="720"></a>
    </td>
  </tr>
</table>

**Status:** MVP in development. On 2026-12-14 the owner authorised page-by-page design and implementation from the existing demo, starting with resumes. Full new prototypes are no longer a prerequisite; [UX/UI acceptance](https://github.com/Farhad-V/Web-Resumefolio/issues/159) and release approval remain separate. [Current change](Docs/SDLC/02-Requirements-Engineering/01-Software-Requirements-Specification/07-Change-And-Baseline/Changes/CR-RESUME-001.md).

## Product scope

- **Core:** invited accounts, profiles and independent resume drafts, private media, PDFs, protected sharing and preserved submitted materials.
- **ProjectForge:** separate, user-scoped Git repositories, file/history access, issues and a fixed Kanban board.
- **After MVP:** personal Gmail/calendar connections, AI, advanced reviews/releases and user-defined workflow execution.

These describe the selected scope; completed work is recorded in the [Sprint Reviews](Docs/SDLC/05-Agile-Iterative-Development/Sprints).

## Stack and structure

Laravel 13, PHP 8.4, React 19, Inertia 3, Tailwind 4, Vite, MySQL 8.4 and Docker Compose. Each application owns its frontend resources, dependencies, database, sessions and private storage.

```text
Application/
  Core/          Main workspace application
  ProjectForge/  Independent Git/Kanban application
  docker/        Container definitions and runtime verification contracts
  tools/         Local setup and verification helpers
  compose*.yaml  Local service orchestration and isolated overrides
Docs/            Requirements, design, prototypes and delivery records
README.md        Project entry point
```

Git configuration and GitHub workflows remain in their required hidden root locations. Existing ignored `.local` configuration stays at the repository root; the helpers preserve the checkout's existing Docker project identity.

## Run locally

Requires Git, PowerShell 7.4+ and a running Docker Desktop engine using Linux containers and Compose v2.

```powershell
git clone https://github.com/Farhad-V/Web-Resumefolio.git
cd Web-Resumefolio
./Application/tools/docker-local.ps1 Prepare
./Application/tools/docker-local.ps1 Up
./Application/tools/docker-local.ps1 Check
```

| Service | Local address |
| --- | --- |
| Core | http://127.0.0.1:8180 |
| ProjectForge | http://127.0.0.1:8181 |
| Core email capture | http://127.0.0.1:8025 |
| ProjectForge email capture | http://127.0.0.1:8026 |

`Check` runs both application test suites, formatting/static analysis, HTTP, email isolation and SMTP failure/retry fixtures. Normal local email stays in Mailpit; provider delivery checks require explicit configuration and an authorized recipient.

Use `Application/tools/docker-local.ps1 Down` to stop services while retaining database volumes. Private configuration is generated under ignored `.local/`; never commit credentials. See [Docker setup](Application/docker/README.md) for rebuilds, troubleshooting prerequisites and optional Resend configuration.

## Continuous integration

The repository link-integrity gate checks tracked Markdown local paths and supported headings/explicit anchors, Markdown reference destinations and HTML image/link attributes, current repository `main` links, and the published design-preview HTML links/assets/fragments (including workspace journey deep links). It uses exact tracked path case and verifies repository-owned Pages links against the generated static output. External URLs, historical immutable Git refs, code examples and local runtime URLs are not fetched. This is an offline static-reference check, not a general external-link or arbitrary JavaScript route crawler; the existing browser suites exercise interactive routes.

Run against a fresh output directory from the repository root:

```sh
python3 Application/tools/build-design-preview.py --output .local/link-review
python3 Application/tools/link_integrity.py --preview .local/link-review
python3 -m unittest discover -s Application/tools/tests -p test_link_integrity.py
```


The read-only security job runs on pull requests, main pushes and a weekly schedule (weekly runs execute only the security job). It checks every tracked npm/Composer lock using native public-registry advisory audits, including development/optional/peer dependencies, with no package installation, scripts or inherited registry tokens. Any reported advisory/abandoned package or unavailable/invalid audit response fails the gate; raw provider output is not printed. Findings identify only bounded package names, locked versions, severity and recognized advisory IDs.

The bounded tracked-source secret guard detects defined provider token shapes, complete private-key blocks, prohibited secret file paths and nonplaceholder credentials in the two allowed environment templates or npm config. It prints only relative path, rule and line number (never matched value). It is not a full historical secret scan, arbitrary entropy scanner or production security assessment; binary credential paths are checked, binary payloads are not scanned.

```sh
python3 -m unittest discover -s Application/tools/tests -p test_security_checks.py
python3 Application/tools/security_checks.py --secrets-only
python3 Application/tools/security_checks.py --audit-only
```

[GitHub Actions](https://github.com/Farhad-V/Web-Resumefolio/actions/workflows/ci.yml) builds and checks both applications on pull requests and main pushes using the same Docker commands. The check must pass before merging to `main`. CI uses synthetic data and Mailpit; external email and deployment are excluded.

## Project references

- [Project management and documentation](Docs/SDLC/01-Project-Planning/02-Project-Management-Plan.md)
- [Product backlog](Docs/SDLC/02-Requirements-Engineering/02-Product-Backlog/README.md) and [delivery plan](Docs/SDLC/05-Agile-Iterative-Development/03-Sprint-Delivery-Plan.md)
- [Issues](https://github.com/Farhad-V/Web-Resumefolio/issues) and [Kanban](https://github.com/users/Farhad-V/projects/7/views/1) (access required)
- [Release criteria](Docs/SDLC/06-Deployment-Release/01-Deployment-Plan.md)

Changes are developed on separate branches and merged through reviewed pull requests. Keep issue checklists, Kanban and evidence synchronized with actual results.
