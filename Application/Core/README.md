# Resumefolio Core

Independent Laravel 13 / Inertia 3 / React 19 foundation, derived from the MIT-licensed Laravel skeleton v13.11.0. Run through the repository's local setup tools; use synthetic MySQL stores only.

This slice provides the entry page and framework session/cache/job tables. Account/domain tables, invitation/authentication flows and scoped integration belong to later work items. No public signup or login route is exposed. Package session user identifiers use nullable canonical UUID strings; later domain identities retain the selected owner-local binary UUID contract.
