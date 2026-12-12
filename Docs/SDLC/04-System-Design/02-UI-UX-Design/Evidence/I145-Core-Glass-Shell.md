# I145 — Core floating-glass shell and dashboard

## Scope and design authority

Applies the owner-selected D direction from the #144 prototype to the shared Core
workspace shell and dashboard. Related prototypes were preserved through PRs
#148–150. Core and ProjectForge remain separate applications.

The dashboard prioritizes Applications/follow-up, professional materials and
ProjectForge access. It uses existing profile-summary and workspace-context props;
no fictional applications, repository records, counts or follow-up dates were
copied into production components. Existing routes, authorization and form writes
are retained. The glass palette is scoped to the workspace; public/authentication
screen styling is not redesigned.

## Implementation

- Scoped lavender/blue glass surfaces with four decorative background objects.
- Reading surfaces retain 80% opacity; form surface tokens remain opaque where used.
- Pause/Resume is stored under a Core-specific browser preference key and synchronized
  across same-origin tabs. Storage failure has an in-memory fallback.
- System reduced motion takes precedence; CSS also disables decorative animation.
- Opaque no-blur/reduced-transparency and forced-color alternatives are supplied.
- The appearance toolbar is raised above the isolated glass background. An initial
  review missed its visual occlusion; owner feedback identified it, and the final
  rebuilt preview confirmed visible, operable Light/Dark controls on desktop/mobile.

## Fresh verification

- User-run guarded Docker build: TypeScript, existing client checks and Vite passed.
- Core checks: 376 tests / 7,324 assertions; Pint 268 files; PHPStan no errors.
- Following the toolbar-only CSS correction, the frontend checks/build passed again.
  The PHP suite was not repeated for that CSS-only change.
- Browser review used the compiled Core UI in a disposable container on loopback
  port 8190. The overridden preview routes supplied synthetic props, no real sign-in
  or database, and disabled saving. These route fixtures are ignored local files.
- Dashboard, resume list/create-form presentation and private-profile form were
  inspected at desktop/mobile widths, in light/dark; long names wrapped and no
  horizontal overflow was observed at the checked widths (1440 and 390 CSS pixels).
- Dashboard ready, empty and unavailable profile states, plus available,
  not-entitled and unavailable Forge context were exercised with synthetic props.
- Mobile navigation, post-navigation main-content focus and profile keyboard focus
  were checked. Pause remained applied across navigation and synchronized with a
  second same-origin tab; all four computed animation states reflected pause/resume.
- No console errors were captured during the checked preview journeys.
- git diff --check passed.

## Limits and remaining acceptance

The preview proves rendering and client interaction, not real HTTP form saves or
receiving-system authorization. Existing backend checks are separate evidence.
The Core hook's system reduced-motion runtime path, storage-denial fallback,
reduced-transparency and forced-colors runtime coverage remain pending. Prototype
reduced-motion emulation is prior evidence, not a substitute for testing this hook.
Previously calculated contrast bounds are not screenshot sampling or a complete
accessibility audit. The toolbar correction does not establish one either.

Other Core pages inherit the shell but have not all had page-by-page visual and
journey review. #145 therefore remains open/In Progress. #144 and #146 are not
completed by this change. Hosted and post-merge CI are pending at submission.
Review was performed in the main session; no separate advisor review is claimed.

## Subsequent CI record

[PR #151](https://github.com/Farhad-V/Web-Resumefolio/pull/151) merged; [post-merge CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/48961283061) passed on `8cc5afccf72a93faeeda208966797fc6c5a1c1d7`. This resolves the submission-time CI-pending note above; it adds no new browser/task acceptance.
