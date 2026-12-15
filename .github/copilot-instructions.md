# Copilot instructions

This workspace converts a Java JSP/Servlet HRMS (`hrms-java/`, read-only) into Laravel (`hrms-laravel/`).

Follow every rule in `AGENTS.md` at the workspace root. The most important:

- Never edit anything in `hrms-java/`.
- Keep the existing MySQL schema exactly (see `db/schema.sql`); never run destructive migration or DB commands.
- Convert one module at a time and preserve business logic, validations, role checks and UI markup exactly.
- Update `docs/MIGRATION_PLAN.md` after each task.
