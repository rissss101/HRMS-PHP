---
description: Review a converted module against the Java original
agent: agent
---

Review the **${input:module:Module name}** module in `hrms-laravel/` against the original Java code in `hrms-java/`. Act as a strict reviewer. Don't trust the earlier conversion.

For every servlet action, DAO method, JSP page and JS call in this module, check that the Laravel version:

1. Exists (nothing was skipped): list any missing action, page, field, button or AJAX call.
2. Runs the same queries on the same tables and columns, with the same filters, ordering and joins.
3. Applies the same business rules and calculations. Compare the code line by line for KPI, leave balance, attendance hours, late/early rules, status transitions and so on.
4. Applies the same validation rules and error messages.
5. Enforces the same login and role restrictions (who can view, create, approve, delete).
6. Renders the same data and UI elements, with the CSS classes and IDs intact.
7. Is safe: CSRF on all POST forms and AJAX, no raw SQL built with string concatenation, mass-assignment protected with `$fillable`, output escaped with `{{ }}`.

Report a table of findings (Java file → Laravel file → issue → severity), then fix the issues you are confident about. Leave anything ambiguous as a question for me. Update `docs/MIGRATION_PLAN.md`.
