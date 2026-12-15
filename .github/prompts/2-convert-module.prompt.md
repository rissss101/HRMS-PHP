---
description: Convert one HRMS module from Java to Laravel
agent: agent
---

Convert the **${input:module:Module name, e.g. Foundation/Login, Attendance, Leave, KPI}** module from `hrms-java/` into Laravel in `hrms-laravel/`, following every rule in `AGENTS.md`.

Use the inventory for this module in `docs/MIGRATION_PLAN.md`. If the module isn't inventoried yet, inventory it first.

Work in this order and read the Java originals before writing each part:

1. **Models**: one Eloquent model per table used by this module, matching `db/schema.sql` exactly (`$table`, `$primaryKey`, `$timestamps`, `$fillable`, `$casts`, relationships).
2. **Services**: move non-trivial business logic from servlets, DAOs and utils into `app/Services/`, keeping the logic identical.
3. **Controllers + routes**: one controller method per servlet action, named routes, `auth` and role middleware matching the Java access rules, and validation matching the Java checks.
4. **Blade views**: convert each JSP to Blade using `layouts.app`, keeping the same HTML structure, CSS classes and IDs. Add `@csrf` to every POST form.
5. **JavaScript**: update AJAX URLs to the new routes and add the CSRF header. Handle the camelCase → snake_case JSON keys.

When done:

- Run the checks listed in `AGENTS.md` → "Verifying your work" and fix any errors.
- Update this module's status and file mapping in `docs/MIGRATION_PLAN.md`.
- Give me: a table mapping each Java file to its new Laravel file(s); every business rule you ported; anything you were unsure about or that behaves differently; and a short manual test checklist for this module (which pages to open, which actions to try, with which role).

Only touch files belonging to this module (plus shared layout/routes when needed). Do not start the next module.
