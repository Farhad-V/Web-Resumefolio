# Application scope

This independent Laravel application follows the repository SDLC documents and Docker setup in `../../docker/README.md`. Use the selected PHP 8.4 / Laravel 13 / React 19 / Inertia 3 / MySQL 8.4 stack. Do not install global runtimes or extra agent tooling from scaffold defaults.

Keep Core and ProjectForge keys, sessions, databases and private storage separate. Run migrations only through the guarded local Docker helper. Never commit `.env` files or `.local` secrets. Authentication/domain features belong to later backlog slices.
