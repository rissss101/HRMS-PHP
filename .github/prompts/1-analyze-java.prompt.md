---
description: Analyze the Java HRMS project and build the migration inventory
agent: agent
---

Analyze the Java project in `hrms-java/` and the database structure in `db/schema.sql`. Do NOT write any PHP yet, and do NOT edit anything in `hrms-java/`.

1. List the project structure: where the JSPs, servlets/controllers, DAOs, models, utils, filters, CSS, JS and config (`web.xml`, `context.xml`, properties files) live.
2. Identify how login, sessions and role checks currently work (which servlet/filter, which table, how passwords are stored or hashed).
3. Group every file into modules: **Foundation/Login**, **Dashboard**, **Attendance**, **Leave**, **KPI**, **Staff Activity Monitoring**, **Reports**, **Other**. Add modules if the code has others.
4. For each module, list:
   - Servlets, with their URL mapping and every `action`/method they handle
   - DAO methods and the tables they read/write
   - Models
   - JSP pages and which servlet renders them
   - JS files and the AJAX URLs they call
   - Util classes used
   - Business rules found (calculations, validations, status flows, role restrictions)
5. List every database table from `db/schema.sql` and which module uses it.
6. Note anything risky: raw SQL built by string concatenation, plain-text or unusual password hashing, hard-coded paths or credentials, Java libraries with no obvious PHP equivalent, bugs you notice.

Write the result into `docs/MIGRATION_PLAN.md` using its existing template, replacing the placeholder sections. Then give me a short summary and the recommended conversion order.
