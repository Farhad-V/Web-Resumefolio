# Application Tracking | Engineering case study

**Problem.** A job seeker needs a single reliable history of applications, next actions and the exact materials prepared for a submission. A spreadsheet can track dates, but it does not preserve the connection between documents and application events.

**Approach.** Build a manual, authenticated workflow inside Resumefolio Core. Separate preparation and progress from the record of a submission; an application is not sent to an employer by this software.

## 60-second walkthrough

1. **Organize opportunities.** Create an application, associate a resume if applicable, and use the tracking list and follow-up views to find the next action.
2. **Record progress deliberately.** Update details or record a status event after confirmation. The history remains available even when an application is archived.
3. **Preserve the application materials.** Review the selected resume, cover letter and supporting documents before recording the exact materials. Changes invalidate a previous review; a fresh confirmation is required.

![Application list on desktop: company, role, status, associated resume and next action](Application-Tracking-20261230/core-desktop-light.png)

<table>
<tr>
<td width="35%" valign="top"><strong>Responsive list</strong><br><img src="Application-Tracking-20261230/core-mobile-dark.png" alt="Mobile tracking list in dark mode" width="300"></td>
<td width="65%" valign="top"><strong>Review before recording</strong><br><img src="Application-Tracking-20261230/core-material-review.png" alt="Exact-material review with confirmation gate" width="600"></td>
</tr>
</table>

The images are captures of the actual compiled Core interface using synthetic fixtures, not a connected account or a live deployment. They were captured during the December 30 refinement; later safety fixes do not change the visual design shown here.

## Engineering decisions

| Decision | Why |
| --- | --- |
| React + Inertia + Laravel | Keep the UI and server-side authorization within one coherent application while retaining component-based interaction. |
| Owner-scoped, server-paginated records | Protect private application data and avoid treating the browser as the canonical source. |
| Explicit confirmation and version checks | Avoid unintentional updates and overwriting a more recent change. |
| Check saved state after an uncertain response | A lost response is not proof of failure; prevent automatic or duplicate writes until the user deliberately checks the record. |

The latter protection covers creation, progress, details, archive and trash; the respective changes are [#245](https://github.com/Farhad-V/Web-Resumefolio/pull/245), [#246](https://github.com/Farhad-V/Web-Resumefolio/pull/246) and [#247](https://github.com/Farhad-V/Web-Resumefolio/pull/247).

## Explore the evidence

- [Interactive design prototype](https://farhad-v.github.io/Web-Resumefolio/) — fictional data and some design-only workflows, not the authenticated application.
- [Implementation and verification record](I145-Application-Tracking-Refinement.md) and [UI refinement pull request](https://github.com/Farhad-V/Web-Resumefolio/pull/243).
- [Passing main-branch CI baseline, December 31](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52905024738) — automated checks on commit `c010950`, not a production deployment or user acceptance sign-off.
- [Run Core locally](../../../../../../README.md#run-locally) to evaluate the authenticated workflow. No account data or credentials are provided here.

**Scope:** MVP in development; no automatic job submission, external account connection, or notification delivery is demonstrated by this walkthrough.
