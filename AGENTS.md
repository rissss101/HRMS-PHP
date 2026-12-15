# AGENTS.md — HRMS Java → Laravel migration

You are converting an existing HRMS (Human Resource Management System) written in Java JSP/Servlet into PHP using Laravel. The goal is **the same features, business logic and database**, rewritten as idiomatic Laravel.

## Workspace layout

| Folder | Purpose | Rules |
| --- | --- | --- |
| `hrms-java/` | Original Java project: JSP views, Servlet controllers, DAO, Model and Util classes, CSS/JS | **READ-ONLY reference. Never edit, move or delete anything here.** |
| `hrms-laravel/` | New Laravel application | All new code goes here. |
| `db/schema.sql` | MySQL structure export of the existing database | Source of truth for table and column names. |
| `docs/MIGRATION_PLAN.md` | Inventory and progress tracker | Update it after every task. |

## Golden rules

1. **Work on one module at a time** (Foundation/Login, Attendance, Leave, KPI, Staff Activity, Reports). Never convert the whole project in one go.
2. **Read the Java code before writing PHP.** For each file you port, open the original servlet, DAO, model, JSP and related JS first.
3. **Keep the existing database exactly as it is.** Use the existing table names, column names and primary keys (`$table`, `$primaryKey`, `$timestamps = false` on models where needed).
   - Do NOT create migrations that alter or drop existing tables.
   - NEVER run `php artisan migrate:fresh`, `migrate:reset`, `db:wipe`, or any command that drops data.
   - Only create new migrations for genuinely new tables, and say so explicitly.
4. **Preserve business logic exactly**: calculations, validation rules, role/permission checks, status values (e.g. `"Pending"`, `"Approved"`), date handling and messages shown to users. If the Java code has a bug, port it faithfully and flag it in `docs/MIGRATION_PLAN.md` under "Issues found". Do not silently fix it.
5. **Don't invent features.** If something is unclear or missing in the Java code, stop and ask instead of guessing.
6. **Keep the UI the same**: the same HTML structure, CSS classes and IDs, so the existing CSS/JS keeps working.
7. After finishing a task, **summarise**: files created, Java files they replace, rules ported, anything you were unsure about.

## One-to-one mapping (Java → Laravel)

| Java (hrms-java) | Laravel (hrms-laravel) |
| --- | --- |
| Model class (POJO) | Eloquent model in `app/Models/` (no getters/setters; use `$fillable`, `$casts`) |
| DAO class (JDBC) | Eloquent queries in the model / controller. For complex or report SQL, use `DB::select()` with the original SQL and `?` bindings |
| DAO JOIN queries | Eloquent relationships (`belongsTo`, `hasMany`) + `with()` |
| Servlet (`doGet`/`doPost`) | Controller in `app/Http/Controllers/`, one method per action |
| `action` parameter branches in one servlet | A separate route + controller method per action |
| `@WebServlet` / `web.xml` mappings | `routes/web.php` with named routes |
| JSP page | Blade view in `resources/views/<module>/<page>.blade.php` |
| `header.jsp` / `footer.jsp` / sidebar includes | `resources/views/layouts/app.blade.php` + `resources/views/partials/*` |
| JSTL `<c:forEach>`, `<c:if>`, `<c:choose>` | `@foreach`, `@if`, `@elseif`, `@else` |
| EL `${obj.field}` | `{{ $obj->column_name }}` (escaped). Use `{!! !!}` only if the original intentionally output HTML |
| `<fmt:formatDate>` | `{{ $date->format('d/m/Y') }}` (Carbon) |
| `${pageContext.request.contextPath}/css/x.css` | `{{ asset('css/x.css') }}` |
| Links/forms to `XServlet?action=y` | `{{ route('x.y') }}` |
| `request.getParameter()` | `$request->input()` |
| Manual input checks | `$request->validate([...])` or a Form Request class |
| `request.setAttribute` + `forward` to JSP | `return view('...', [...])` |
| `response.sendRedirect` | `return redirect()->route(...)->with('msg', ...)` |
| JSON output (Gson/Jackson/PrintWriter) | `return response()->json(...)` |
| `HttpSession` attributes | `session()` helper; the logged-in user is `Auth::user()` |
| Login servlet + session check filter | Laravel `Auth` with the existing staff/employee table as the `Authenticatable` model + `auth` middleware |
| Role check filter / `if role == admin` | `RoleMiddleware` (`role:admin,hr`) on route groups, plus `@if` in Blade for UI elements |
| `DBConnection` util | Delete; `.env` + `config/database.php` |
| Password hashing util | `Hash::make` / `Hash::check`. If the existing hashes are not bcrypt, keep a compatible check and note it |
| Date utils | Carbon |
| Email util (JavaMail) | Laravel Mail (Mailables) |
| File upload util | `$request->file()->store()` |
| Business-logic util (KPI scoring, leave balance, etc.) | Service class in `app/Services/` |
| CSS / JS / images | `hrms-laravel/public/css`, `public/js`, `public/images`, unchanged |

## Frontend JS rules

- Update AJAX URLs from servlet names to the new routes.
- All POST/PUT/DELETE requests must send the CSRF token: `<meta name="csrf-token" content="{{ csrf_token() }}">` in the layout, then the `X-CSRF-TOKEN` header in `fetch`/jQuery.
- JSON keys now follow database column names (e.g. `leave_type`), not Java camelCase (`leaveType`). Either update the JS, or map keys in the controller response. Pick one per module and state which.
- Every Blade `<form method="POST">` must include `@csrf`.

## Coding conventions

- Laravel version: whatever `hrms-laravel/composer.json` declares. Check it before using version-specific features.
- Keep PHP compatible with the PHP version in `composer.json` (`require.php`). The production server is shared hosting, so no Redis, queues workers, websockets or Docker. Use the `file` session/cache drivers and the `sync` queue.
- Controllers stay thin; put non-trivial logic in `app/Services/`.
- Use named routes everywhere. Group routes per module with `Route::middleware('auth')->prefix('leave')->name('leave.')`.
- Use English names that match the Java ones, so the mapping stays traceable (`LeaveDAO` → `LeaveApplication` model + `LeaveService` if needed).
- Comment each new class with the Java file(s) it replaces, e.g. `// Replaces: hrms-java/.../controller/LeaveController.java`.

## Verifying your work

From `hrms-laravel/`:

- `php artisan route:list` shows the routes exist
- `php -l <file>` gives a syntax check
- `php artisan view:cache` compiles all Blade views (fails on syntax errors); run `php artisan view:clear` after
- `php artisan db:show` checks the database connection

Never run commands that write to or drop the database unless the user explicitly asks.
