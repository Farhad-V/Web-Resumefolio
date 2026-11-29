# Web Resumefolio

Resumefolio is a private workspace for profiles, tailored resumes/portfolios, cover letters and manual job applications. The current product scope is the MVP; isolated local application foundations are available.

- Core: invited accounts, dashboard, explicit resume updates/publication, private same-server media, PDFs/protected employer sharing and preserved actual submitted materials.
- ProjectForge: a separate user-scoped API system with real Git transfers/permissions/file-history, issues and simple Kanban.
- After MVP: private mail/calendar, AI, advanced review/releases, general Sprints and user workflow/deployment execution.

[Documentation](Docs/SDLC/01-Project-Planning/02-Project-Management-Plan.md#sdlc-stages-and-deliverables) · [Stage 5: Agile Iterative Development](Docs/SDLC/01-Project-Planning/02-Project-Management-Plan.md#stage-5-agile-iterative-development) · [Selected Baseline](https://github.com/Farhad-V/Web-Resumefolio/blob/1f2acaa351ac306cb57cbe4fe9742e8bd90720d9/docs/MVP/baseline/README.md) · [Private Kanban](https://github.com/users/Farhad-V/projects/7/views/1)

The MVP is the planned first stable release, version `1.0.0`. See [deployment and release](Docs/SDLC/06-Deployment-Release/01-Deployment-Plan.md) for its verification and publication criteria.

## Application layout

- [Application/Core](Application/Core): Core Laravel application and its React/Inertia frontend resources.
- [Application/ProjectForge](Application/ProjectForge): independent ProjectForge Laravel application and its React/Inertia frontend resources.

Each application stays self-contained. Use the [local Docker setup](docker/README.md) to build and run them.
