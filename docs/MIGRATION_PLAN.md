# HRMS migration plan

> Filled in by the AI agent (`/1-analyze-java`) and updated after each module. Review it before converting.
>
> Analysis date: 2026-12-15. Source analysed: `hrms-java/HRMS/` (commit `d982d2b`) and `db/hrms.sql` (full export: structure and dummy data). This is a reading of the source code and data; the Java app was not run.

## Read this first

1. **Rule (2026-12-15):** fix every security vulnerability, but change no business logic, process or permission rule. Users can do exactly what they do today.
2. **Permission gaps stay as they are.** For example, any staff member can still open the HR directory and payouts. See [Process risks](#process-risks-not-changed).
3. **The data changes some assumptions.** CEO is role 6, not 4, and no role is named `HOD`. See [Roles and data](#roles-and-data).
4. **Git:** the old `HRMS` entry shows as deleted and `hrms-java/HRMS/` is untracked. It still contains its own `.git`, so `git add` would record a nested repository, not the files. `dist/` and `build/` are also still inside it.

Related: [browser test checklist](BROWSER_TEST_CHECKLIST.md) · [open bugs and fix plan](OPEN_BUGS_AND_FIX_PLAN.md) · [Java and Laravel compared](JAVA_VS_LARAVEL.md) (2026-12-16).

## Environment

| Item | Value |
| --- | --- |
| Local PHP version | 8.5.9 (CLI) |
| Laravel version | 13.46.0 installed (`composer.json`: `^13.17`, PHP `^8.3`) |
| Production hosting PHP version | **Unknown**, ask IT / cPanel. Must be 8.3 or newer. The database dump was taken with PHP 8.3.11 |
| Database (development) | `hrms_db_laravel` (MySQL 8.0.40), imported from `db/hrms_db_laravel.sql`; row counts match `db/hrms.sql`. The Java app keeps `hrms` |
| Schema and data | `db/hrms.sql`. `AGENTS.md` calls it `db/schema.sql`; no file has that name |

State of `hrms-laravel/`: a fresh install. `.env` and `.env.example` use `mysql` / `hrms_db_laravel`, file session and cache, sync queue.

Set up before converting anything:

- Done: the three default migrations, `UserFactory` and the seeding of a test user are removed. Never run `php artisan migrate` against these databases.
- Done: `User` is mapped to the existing `users` table.
- Timezone: `.env` has `APP_TIMEZONE=Asia/Kuala_Lumpur` and `config/app.php` reads it. Set it on the host too. Java mixes JVM time and MySQL `NOW()`/`CURDATE()`.
- Done: `config/hrms.php` reads `ALLOWED_EMAIL_DOMAINS` (in `.env` and `.env.example`, `glosev.com,gmail.com` since 28 December 2026).
- Production `.env`: `APP_DEBUG=false`.
- Done: the real Google, Gemini and SMTP values are copied from the Java `config.properties` into `.env` (git-ignored); `.env.example` holds placeholders only. `MAIL_MAILER=log`, so development sends no real email; set it to `smtp` to send.

## Java project structure

All paths are under `hrms-java/HRMS/` (read-only). It is a NetBeans/Ant web app for Tomcat, context path `/HRMS`.

| What | Where |
| --- | --- |
| Servlets (31) | `src/java/com/glosev/hrs/controller/` with `activity/`, `admin/`, `api/`, `attendance/`, `claim/`, `leave/`, `onboarding/` |
| DAOs (17) | `src/java/com/glosev/hrs/dao/` with `admin/`, `attendance/`, `claim/`, `leave/` (`dao/activity`, `dao/onboarding` are empty) |
| Models (16) | `src/java/com/glosev/hrs/model/` |
| Services (5) | `src/java/com/glosev/hrs/service/` |
| Utils (8) | `src/java/com/glosev/hrs/util/` |
| Filters | **None.** Each servlet/JSP checks the session itself |
| Listeners | `ReminderScheduler`, `CashAdvanceScheduler` (in `web/WEB-INF/web.xml`) |
| JSP views | `web/` (root and `admin/`, `activity/`, `attendance/`, `auth/`, `claim/`, `components/`, `finance/`, `includes/`, `leave/`, `onboarding/`) |
| CSS | `web/assets/css/`: `style`, `details-modal`, `action-slots`, `payroll` |
| JS | `web/assets/js/`: `auth`, `claim`, `onboarding`, `details-modal`, `pdf-utils`, `ai-review`, `payroll`, `mobile-nav`, `tailwind-config`. Much page JS is inline in the JSPs |
| Images | `web/assets/img/`, `web/upload/Media/` |
| Config | `src/java/config.properties` (not tracked, real values), `config.properties.example`, root `config.properties` (SMTP keys), `web/WEB-INF/web.xml`, `web/META-INF/context.xml` |
| Libraries | `web/WEB-INF/lib/`: jBCrypt 0.4, iTextPDF 5.5.13.3, JavaMail, JSTL 1.2, MySQL Connector/J 9.2.0, activation, servlet API |
| Uploaded files | `Upload/` (`Claim`, `Employees`, `Leave`, `Payout`, `Payroll`) |
| Not application code | `build/`, `dist/`, `nbproject/`, `build.xml`, `build_and_deploy.ps1`, `fix_format.ps1`, `layout.php`, `scratch/`, `test/` (AI analytics tests, useful as expected behaviour), `DB Patch/` (SQL history), `docs/LEAVE_MODULE.docx`, `System_Requirements_Specification.md` (not reviewed) |

Config keys: `db.url/user/password`, `smtp.host/port/user/password`, `google.maps.api.key`, `google.calendar.api.key`, `gemini.api.key`, `upload.dir`. `AppConfig` reads the file, then falls back to environment variables. In Laravel these go to `.env` + `config/services.php`.

External services: Office365 SMTP, Google Maps JS (browser), Google Calendar holidays (server), Gemini (server). CDNs: Tailwind, Google Fonts, Chart.js, FullCalendar, jsPDF.

## Login, sessions and roles (current Java behaviour)

There are **two separate logins**.

| | Staff | Admin |
| --- | --- | --- |
| Servlet | `AuthController` (`/Auth`, `/login`, `/auth`, `/Login`) | `AdminAuthController` (`/admin/auth`, `/admin/login`) |
| Table | `users` (+ `roles`, `departments`) | `super_admins` |
| Identifier | email | username |
| Password | `Base64(SHA-256(password))`, **unsalted** (`util/PasswordUtil.java:28-45`) | BCrypt (jBCrypt) |
| Extra condition | `account_status='ENABLED'` | none |
| Session | `userSession`, `userRole`, `userDept`, `role`, `role_id`, `department`, `userId`, `isSuperAdmin` | `adminSession`, `adminRole`, `role`, `role_id` (5 superadmin, else 3), `isSuperAdmin`; timeout 3600 s |
| Logout | invalidates the session | removes only `adminSession` |

- Staff login query: email + hash + `ENABLED` (`dao/UserDAO.java:26`). Failure message: "Invalid credentials or disabled account".
- After login, in order: `needs_password_reset` → `reset-password.jsp` (**does not exist**); not onboarded → onboarding; superadmin → also set `adminSession`, go to `/admin/dashboard`; otherwise `dashboard.jsp`.
- CEO/Boss roles have `department` forced to `Management` in the session.
- Admin messages: "Username and password are required.", "Invalid credentials. Please try again."

### Roles and data

Roles are checked by id and by name, differently in different files. These are the real rows.

| `roles.id` | `roles.name` | Note |
| --- | --- | --- |
| 1 | Staff | |
| 2 | Supervisor | Treated as HOD. No role is named `HOD` |
| 3 | HR | |
| 4 | Boss/Supervisor | Code that tests `role_id == 4` means "CEO" |
| 5 | Superadmin | |
| 6 | CEO | Missed by the `role_id == 4` checks; matched only where the name `CEO` is tested |

Departments: 1 HR, 2 Finance, 3 Sales, 4 Technical, 5 Administration, 6 Management. These match the ids in the code.

- Superadmin: `roleId==5` or role name `Superadmin`, `Super Admin`, `Super_Admin`, `App Admin`.
- HR admin: `roleId==3` or `HR Admin`, `HR_Admin`, `HR`.
- **Admin acting as staff:** several controllers build a fake `userSession` for an admin session using `super_admins.id` as `users.id` (Approval and Team use 0). See S6.
- Role-name lists differ by file. For example `ApprovalDAO` accepts `CEO`, `Boss`, `CEO/Boss` for the CEO view but not `Boss/Supervisor`. Port each check as written.

What the dummy data contains:

- 7 `users`, all `ENABLED` and onboarded, using roles 1 and 2 only. **No staff account has role HR, Boss/Supervisor, Superadmin or CEO**, so those paths need test accounts (Q18).
- Manager tree: user 8 (no manager) manages 5, 9 and 10001; 10001 manages 10004 and 10008; 10011 (Staff, Finance) has no manager.
- 4 `super_admins` (two `Superadmin`, two `HR Admin`), BCrypt `$2a$`.
- All 7 staff hashes are SHA-256/Base64. `password_hash` is `varchar(255)`, so bcrypt fits.
- Table structure is unchanged from the earlier structure-only dump; only `AUTO_INCREMENT` lines differ.

**Laravel design**

- Two guards: `web` (`users`) and `admin` (`super_admins`). Both models use `password_hash` and have no remember token.
- Staff login: if the stored hash starts with `$2`, use `Hash::check`. Otherwise compare `base64_encode(hash('sha256', $password, true))` with `hash_equals`, then save a bcrypt hash. No forced reset. The `account_status = 'ENABLED'` condition and failure message stay.
- `HRMS_REHASH_PASSWORDS` (`config('hrms.rehash_passwords')`), default `true`. Set `false` only if the Java app ever shares the database; new passwords are then stored as SHA-256/Base64.
- Admin passwords are already bcrypt (`$2a$`) and are not rewritten; set `HASH_VERIFY=false` or use `password_verify`, and keep `hashing.rehash_on_login` off for admins.
- The Java app keeps running after go-live on its own database (see [Running both apps](#running-both-apps)).
- `RoleMiddleware` plus one policy/helper that reproduces each check exactly, including the ones listed under Process risks. Do not merge or tighten them.

## Module status

The number is the recommended conversion order.

| # | Module | Status | Notes |
| --- | --- | --- | --- |
| 1 | Foundation / Login | Tested by user | See [Module 1 result](#module-1-result) |
| 2 | Notifications & Email | Converted | Not yet tested by you. See [Module 2 result](#module-2-result) |
| 3 | Profile & Onboarding | Converted | Not yet tested by you. See [Module 3 result](#module-3-result) |
| 4 | Attendance | Converted | Not yet tested by you. See [Module 4 result](#module-4-result) |
| 5 | Leave | Converted | Not yet tested by you. See [Module 5 result](#module-5-result) |
| 6 | Staff Activity Monitoring | Converted | Not yet tested by you. See [Module 6 result](#module-6-result) |
| 7 | Claims & Cash Advance | Converted, changed 28 Dec 2026 | Not yet tested by you. See [Module 7 result](#module-7-result) and "Claims: mileage stops and settled cash advances" |
| 8 | Approvals | converted (8a + 8b) | 8a = staff approval hub ([Module 8a result](#module-8a-result)). 8b = admin approvals page, `AdminApprovalsController` ([Module 8b result](#module-8b-result)). Not yet tested by you in a browser |
| 9 | Finance Payouts | Converted | Not yet tested by you in a browser. See [Module 9 result](#module-9-result) |
| 10 | Dashboard | Converted | Reads from most modules |
| 11 | Team | Converted, changed 28 Dec 2026 | New chart "Team Ranking", not yet tested by you |
| 12 | Admin Console | Converted | Admin dashboard and user management |
| 13 | Payroll | Converted | Tests pass; pages not checked in a browser |
| 14 | HR Directory & Documents | Converted | Tests pass; not checked in a browser. Uses `barryvdh/laravel-dompdf` |
| 15 | Calendar | Converted | Public screen, as in Java. Tests pass; not checked in a browser |
| 16 | Scheduled Jobs | Converted | Tests pass. Needs a cron entry on the host (Q8) |
| 17 | Reports | Converted | Tests pass. Page not checked in a browser |
| 18 | KPI / Performance & AI Insights | Converted | Tests pass. No real Gemini call made; pages not checked in a browser |
| 19 | Manage Leave & leave balances (branch `feature/el-to-ul-split`) | Converted | Tests pass. Not checked in a browser. See [Module 19 result](#module-19-result--manage-leave-and-leave-balances-converted) |

Status values: Not started · In progress · Converted · Reviewed · Tested by user

## Module inventory

Conventions for all modules:

- Java paths are relative to `hrms-java/HRMS/src/java/com/glosev/hrs/`; JSP and JS paths to `hrms-java/HRMS/web/`.
- Line numbers are given where checked; a rule without one is in the file named for its section.
- Laravel names, routes and new URLs are **proposals**.
- JSON keys: **keep the current keys** (mostly camelCase) by mapping in the controller, so existing JS keeps working.
- State-changing GETs and `action=` branches become separate POST routes with CSRF.

### Module: 1. Foundation / Login

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `AuthController` | GET login page | `AuthController@show` | `login` |
| | GET `action=logout` | `AuthController@logout` | `logout` |
| | POST `action=login` | `AuthController@login` | `auth.login` |
| | POST `action=register` | `AuthController@register` | `auth.register` |
| | POST `action=activate` | `AuthController@showActivate/activate` (since 26 Dec 2026 a page behind an e-mailed link, see "Authenticator app") | `auth.activate`, `auth.activate.confirm` |
| none (new) | the authenticator code, second step of both logins | `AuthController@showAuthenticator/confirmAuthenticator`, `Admin\AuthController@showAuthenticator/confirmAuthenticator` | `auth.authenticator`, `admin.authenticator` (+ `.confirm`) |
| `admin/AdminAuthController` | GET page / `action=logout`; POST login | `Admin\AuthController@show/logout/login` | `admin.login`, `admin.logout` |
| `FileServlet` | `/uploads/*`, `/Upload/*`, `/Employees/*`, `/Media/*`, `/Payout/*` and case/prefix variants | `FileController@show` | `files.show` |
| `index.jsp` (welcome file) | `/` → `/calendar` | closure redirect | `home` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/UserDAO` (authenticate, register, activate, HOD checks, manager assignment) | `users`, `roles`, `departments` | `User`, `Role`, `Department`, `UserRegistrationService` |
| `model/User`, `model/SuperAdmin` | `users`, `super_admins` | `User`, `SuperAdmin` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `auth.jsp` (login, register, activate, "forgot" panel) | direct, `auth/auth.jsp`, `auth/login.jsp`, `login.jsp` forward to it | `auth/index` (forgot password made to work on 23 Dec 2026, see "Forgot password"; the activate form became the authenticator form on 26 Dec 2026, see "Authenticator app") |
| `admin/login.jsp` | `AdminAuthController` | `admin/login` |
| `components/navbar.jsp`, `components/sidebar.jsp` (`includes/*` wrap them) | included | `layouts/app`, `partials/navbar`, `partials/sidebar` |
| `admin/components/navbar.jsp`, `sidebar.jsp` | included | `layouts/admin`, `partials/admin/*` |
| `index.jsp`, `index.html` | welcome file | none (redirect) |

**JS / AJAX:** `auth.js` (client validation, form posts), `mobile-nav.js`, `tailwind-config.js`. Copy `assets/` to `public/`; change the form actions (`/Auth` → the routes above) and the domain check in `auth.js`.

**Utils:** `PasswordUtil`, `DBConnection` (drop), `AppConfig` (→ `config/`), `SimpleJson` (drop).

**Business rules**

- Registration: passwords must match; role must be 1 or 2 ("Invalid role selection. Please choose Staff or Supervisor.", `controller/AuthController.java:196`).
- Email domain: allow only `config('hrms.allowed_email_domains')` (from `ALLOWED_EMAIL_DOMAINS`), matching the whole domain, case-insensitive. Build the error message from the list. This replaces the Java check that rejects every address (`AuthController.java:173-174`, B1). Login does not check the domain, so the existing `@gmail.com` users still sign in.
- The browser also restricts it: `assets/js/auth.js:244,262` accepts only `@gmail.com`, and `auth.jsp` says "@gmail.com" in placeholders and help text (B18). Pass the configured domains to the page and use them in all three places. This is one of the few edits to the copied JS.
- Password: at least 8 characters with upper, lower, digit and special character, and not in the blacklist (`password`, `password1`, `password12`, `password123`, `admin`, `admin123`, `admin1234`, `qwerty`, `qwert`, `qwerty123`, `123456`, `1234567`, `12345678`, `123456789`, `letmein`, `welcome`, `iloveyou`, `monkey`, `dragon`, `master`, `sunshine`, `princess`, `glosev`, `glosev123`, `hrms`, `hrms123`). **Stricter in Laravel since 26 December 2026**, see "New password rule".
- Only one active HOD per department. Staff must choose an employment type; intern duration 2–6 months; role 2 is forced to Permanent. Duplicate email: "Email is already registered."
- New account is `DISABLED` with a 6-digit code sent by email (`java.util.Random`). Activation needs email + code + `DISABLED`, then sets `ENABLED` and clears the code. No rate limit. **Changed in Laravel on 26 December 2026**, see "Authenticator app".
- Manager assignment (`dao/UserDAO.java`, from line 191): CEO → none; HOD → active CEO; staff → active HOD of the department (lowest id), else CEO. Activating a HOD sets their manager to the CEO and moves department staff under them. `hire_date` = registration date.

### Module: 2. Notifications & Email

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `NotificationController` | GET `/api/notifications` | `NotificationController@index` | `notifications.index` |
| | POST `/api/notifications`, `/api/notifications/mark-read` (with `id` = one, without = all) | `@markRead` | `notifications.markRead` |
| `NotificationAcknowledgeController` | GET/POST `/api/notifications/acknowledge`, `/api/notification/acknowledge` | `@acknowledge` | `notifications.acknowledge` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/NotificationDAO`, `model/Notification` | `notifications` (acknowledge also touches `bank_change_requests`, `statutory_change_requests`) | `Notification`, `NotificationService` |
| `util/EmailUtility`, `service/EmailService` | reads `users`, `super_admins` for recipients | `app/Mail/*`, `RecipientResolver` |

**JSP → Blade:** no own page; the bell is in `components/navbar.jsp`.

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline `components/navbar.jsp` | `/api/notifications/mark-read` | `notifications.markRead` |
| inline `dashboard.jsp`, `profile.jsp` | `/api/notifications/acknowledge` | `notifications.acknowledge` |

**Business rules**

- Response: `{success, unreadCount, notifications[id,type,title,message,isRead,createdAt]}`; the navbar shows the 15 most recent.
- Acknowledge works without login (user id 0 matches any id) and also marks bank and statutory requests with the same id as acknowledged (B2).
- `NotificationDAO` runs `CREATE TABLE IF NOT EXISTS` / `ALTER TABLE` at runtime. **Do not port.**
- Email: SMTP defaults `smtp.office365.com:587`, STARTTLS, sender `smtpoutgoing@glosev.com`. Base URL for links: `APP_BASE_URL`, default `http://localhost:8080/HRMS`. Most sends are fire-and-forget threads.
- Recipient fallback for approvals: manager → department HOD → a user with role 4/3 → `super_admins` email.
- Emails that are really sent come from registration, reminders, leave, claim, activity, attendance, approval and cash-advance code. `EmailService` also has many templates with no caller found; port only the used ones.
- Some email links point to `/approvals`, `/leave.jsp`, `/claims.jsp`; `/approvals` has no servlet (B3).

### Module: 3. Profile & Onboarding

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `ProfileController` (`/Profile`, `/profile`, `/ProfileServlet`) | GET | `ProfileController@show` | `profile.show` |
| | POST `addAsset` | `@addAsset` | `profile.assets.store` |
| | POST `requestStatutoryChange` | `@requestStatutory` | `profile.statutory.request` |
| | POST `updateStatutory` | `@updateStatutory` | `profile.statutory.update` |
| | POST `updateContact` | `@updateContact` | `profile.contact.update` |
| | POST `requestBankChange` / `updateBank` | `@requestBank` | `profile.bank.request` |
| `onboarding/OnboardingController` (`/Onboarding`, `/onboarding`, `/OnboardingServlet`) | GET; POST `complete` | `OnboardingController@show/complete` | `onboarding.show`, `onboarding.complete` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/AssetDAO`, `model/Asset` | `assets` (view), `assets_handover` | `Asset` |
| `dao/StatutoryDAO`, `model/StatutoryChangeRequest` | `statutory_change_requests`, `users`, `notifications` | `StatutoryChangeRequest` |
| `dao/BankAmendmentDAO`, `model/BankChangeRequest` | `bank_change_requests`, `users`, `notifications` | `BankChangeRequest` |
| `dao/DocumentDAO` | `user_documents` | `UserDocument` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `profile.jsp` (also calls Asset/Bank/Statutory/Notification DAOs) | `ProfileController` | `profile/index` |
| `onboarding/onboarding.jsp` (`onboarding.jsp` forwards) | `OnboardingController` | `onboarding/index` |

**JS / AJAX:** `onboarding.js` (wizard, no AJAX; form action changes); inline JS in `profile.jsp` (acknowledge, module 2).

**Utils:** `service/ReminderService` (triggered on profile view), upload handling.

**Business rules**

- Onboarding requires bank name (`OTHER` → custom name), account number, holder, emergency contact name/phone/relation, IC file and CV file. Files are saved as `Upload/Employees/<id>/IC_document.ext` and `CV_document.ext`; `user_documents` rows `IC`, `CV`; `is_onboarded=1`. Message: "Welcome to Glosev HRMS! Your profile setup is complete."
- Onboarding does not check whether the user is already onboarded, so it can be re-run to overwrite bank details without approval (S8). No account-number format check here.
- Profile: asset needs `model_name`; statutory change needs a justification; direct statutory entry only while none are recorded, then locked.
- Bank change creates a pending request (one at a time, all fields required); account number `^\d{7,17}$` (`controller/ProfileController.java:305`), else `?error=InvalidBankAccountFormat`.
- Approve/reject (module 8) writes to `users` and notifies (`STATUTORY_APPROVED`, `BANK_DETAILS_APPROVED/REJECTED`).

### Module: 4. Attendance

**Servlets → controllers** (`attendance/AttendanceController`, `/attendance`, `/Attendance`)

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `AttendanceController` | GET (`year`, `month`) | `AttendanceController@index` | `attendance.index` |
| | POST `clockIn` | `@clockIn` | `attendance.clockIn` |
| | POST `clockOut` | `@clockOut` | `attendance.clockOut` |
| | POST `requestCorrection` | `@requestCorrection` | `attendance.requestCorrection` |
| | POST `approveCorrection` | `@approveCorrection` | `attendance.approveCorrection` |
| | POST `amendAttendance` | `@amend` | `attendance.amend` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/attendance/AttendanceDAO`: getTodayAttendance, getAttendanceById, getApprovedLeaveForDate, getApprovedActivityForDate, getPublicHolidayName, clockIn, clockOut, sweepMissedPunchesForUser, requestCorrection, approveCorrection, amendAttendance, getPendingAttendanceAmendments, getPendingAttendanceCount, approve/rejectAttendanceAmendment, parseDateTimeOrTime, getAttendanceHistory, getMonthlyKpis, getTeamTodayStatus, getTeamAttendanceLogs, getAllAttendanceLogsForAdmin | `attendance_logs`, `users`, `departments`, `roles`, `leave_requests`, `activity_reports` | `AttendanceLog`, `AttendanceService` |
| `model/AttendanceLog` | `attendance_logs` | accessors + `calculateOvertime` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `attendance/attendance.jsp` (`attendance.jsp` forwards) | `AttendanceController` | `attendance/index` |

**JS / AJAX:** inline JS (GPS, Google Maps), `pdf-utils.js` (client PDF). Form posts only.

**Business rules**

- Shift 09:00–18:00. Status `LATE` if clock-in after 09:15, else `PRESENT` (`dao/attendance/AttendanceDAO.java:31`).
- One row per user per day; clocking in again updates location and work mode (`:192`).
- Geofence only when `workMode` is `OFFICE`: 50 m from 3.11068988349841, 101.66577158216316, Haversine (`controller/attendance/AttendanceController.java:36-38, 275`). Errors: "Out of Office Range: GPS coordinates are required for Work from Office punch-in." / "Out of Office Range: You are X.Xm away from Glosev Office (allowed radius: 50.0m)."
- Since 28 December 2026 three office areas, and a location check at clock-out, see "Attendance: three office areas".
- Location containing "apartment" → "Office"; blank or "GPS" → "Location Logged".
- Clock-out: `total_hours = ROUND(seconds/3600, 2)`, repeatable; remarks appended with ` | Out: `.
- Overtime = worked minutes − 540 − 30, floor 0; shown as "0 hrs", "X mins", "1 hr", "Xh Ym".
- Past days with clock-in and no clock-out become `MISSED_PUNCH` when the page is viewed.
- Monthly KPIs: days present (`PRESENT/LATE/HALF_DAY/ACTIVITY`), late arrivals, average hours (1 dp), overtime hours (1 dp), missed punches (`MISSED_PUNCH` or correction requested).
- Correction needs time and reason ("Proposed clock-out time and reason are required."). `amendAttendance` is superadmin only.
- Messages: "Successfully clocked in for today.", "Successfully clocked out. Total hours recorded.", "Time correction request submitted for supervisor review."
- GET shows the whole year if the month has at most 1 record and no month was chosen.

### Module: 5. Leave

**Servlets → controllers** (`leave/LeaveController`, `/Leave`, `/leave`, multipart 10 MB)

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `LeaveController` | GET page | `LeaveController@index` | `leave.index` |
| | GET `calculateDays` / `calculateWorkingDays` (JSON) | `@workingDays` | `leave.workingDays` |
| | POST `submit` | `@store` | `leave.store` |
| | POST `edit` / `editLeave` / `updateLeave` | `@update` | `leave.update` |
| | POST `uploadMcSlip` | `@uploadMcSlip` | `leave.mcSlip` |
| | POST `requestCancellation` | `@requestCancellation` | `leave.requestCancellation` |
| | POST `cancel` | `@cancel` | `leave.cancel` |
| `DocumentUploadController` (leave slips; the page's "Upload MC Slip" dialog) | POST `id`, `type`, file | `DocumentUploadController@store` | `documents.upload` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/leave/LeaveDAO`: getLeaveBalances, seedDefaultBalances, calculateWorkingDays, getPublicHolidayDateStrings, getLeaveHistory, getTotalLeaveHistoryCount, getUlUsedDaysThisYear, getHlUsedDays, submitLeaveRequest, uploadMcSlip, requestCancellation, getLeaveById, editLeaveRequest, updatePendingLeave, cancelLeaveRequest, updateLeaveStatus, getPendingApprovals | `leave_requests`, `leave_balances`, `users`, `roles`, `departments` | `LeaveRequest`, `LeaveBalance`, `LeaveService` |
| `model/LeaveRequest` | `leave_requests` | accessors |
| `util/HolidayAPIService` | `public_holidays` + Google Calendar | `HolidayService` (cache driver `file`) |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `leave/leave.jsp` (queries pending counts itself) | `LeaveController` | `leave/index` |
| `leave.jsp` | redirect stub | none |

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline `leave/leave.jsp` (~line 804) | `/leave?action=calculateDays...` | `leave.workingDays` |
| `details-modal.js`, `pdf-utils.js` | none (file links) | unchanged |

**Business rules**

- Types `AL`, `MC`, `EL`, `UL`, `HL`; all fields required; working days (excluding Saturday, Sunday, public holidays) must be > 0.
- Notice 3 days, except MC and EL (`controller/leave/LeaveController.java:57`).
- Unpaid: max 90 calendar days per year, counting `PENDING`, `PENDING_VERIFICATION`, `INCOMPLETE`, `APPROVED` (`:53`; see B4).
- Hajj: 30–45 calendar days, 36 months' service, once only (any status except `REJECTED`) (`:54`).
- **No balance check for AL, MC, EL** (B5).
- Initial status: EL → `APPROVED` and balance deducted at once; MC with slip → `PENDING`, without → `INCOMPLETE`; others → `PENDING`.
- Messages: "Emergency Leave submitted and automatically approved. Wishing you well." / "Medical Leave submitted. Please upload your MC slip within 48 hours to complete your application." / "Leave request submitted successfully and is pending approval. Working days charged: N."
- Balances seeded when a year has none: AL 18, MC 14, EL 3, HL 40, UL 90. The approval path creates a missing row with 14.
- MC slip upload: `INCOMPLETE`/`PENDING` → `PENDING_VERIFICATION`; image or PDF.
- Cancel: `PENDING` or future `APPROVED` → `REJECTED`, restoring balance ("Leave request cancelled and leave balance restored."). `requestCancellation`: future `APPROVED` → `PENDING_CANCELLATION` (B6).
- Edit: owner and `PENDING` only; no re-validation of notice, limits or type.
- List: 5 per page; onboarding required. The working-days endpoint has no login check. JSON: `{success, workingDays, calendarDays, weekendsCount, holidaysCount, holidays[{date,name}], displayRemark}`.
- Holidays: Google Calendar `en.malaysia` (observances skipped), cached in memory per year and copied to `public_holidays` with `INSERT IGNORE`; on failure falls back to the table and a built-in list.

### Module: 6. Staff Activity Monitoring

**Servlets → controllers** (`activity/ActivityController`, `/Activity`, `/activity`)

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `ActivityController` | GET history | `ActivityController@index` | `activity.index` |
| | POST submit | `@store` | `activity.store` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/ApprovalDAO`: insertActivity, getActivityHistory, searchActivities, getActivityById | `activity_reports`, `users` | `ActivityReport` |
| `model/ActivityReport` | `activity_reports` | `ActivityReport` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `activity/activity.jsp` | `ActivityController` | `activity/index` |
| `activity.jsp` | redirect stub | none |

**JS / AJAX:** inline JS, `pdf-utils.js`. No AJAX.

**Business rules**

- Category `MEETING`, `TRAINING`, `OUTSTATION`, `SUPPORT`; category, name and date required ("Missing required fields.", `controller/activity/ActivityController.java:102`). Optional: start/end time, location, client, details, attachment.
- Initial status `PENDING`; no past-date check. Success: "Activity report submitted successfully."
- Attachment saved inside the webapp (`uploads/activities/<userId>/`) with no type check (S4).
- Past-dated `PENDING` reports become `EXPIRED` (module 8 sweep).

### Module: 7. Claims & Cash Advance

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `claim/ClaimController` (`/Claims`, `/claims`, `/Claim`, `/claim`) | GET (`tab`, page) | `ClaimController@index` | `claim.index` |
| | POST `submit` (default) | `@store` | `claim.store` |
| | POST `uploadReceipt` | `@uploadReceipt` | `claim.receipt` |
| | POST `editClaim` / `updateClaim` / `edit` | `@update` | `claim.update` |
| `DocumentUploadController` (`/UploadDocument` and two variants) | POST `id`/`leaveId`/`claimId`, `type`, `file` | `DocumentUploadController@store` | `documents.upload` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/claim/ClaimDAO`: savePurchaseClaim, submitClaim, insertClaimTolls, getTollsByClaimId, getItemsByClaimId, getClaimHistory, getTotalClaimCount, uploadReceipt, updateReceiptUrl, updatePendingClaim, getYearlyMedicalClaimTotal, getPendingClaimsForManager, getPendingApprovals, approveClaim, getPendingTransferAdvances, rejectClaim, getClaimById, getPendingClaims | `claims`, `claim_items`, `claim_tolls`, `payout_transactions`, `users` | `Claim`, `ClaimItem`, `ClaimToll`, `ClaimService` |
| `model/Claim`, `ClaimItem`, `ClaimToll` | same | accessors (`canUploadAdvanceReceipt`, `isAwaitingProposedDate`, labels, tolls) |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `claim/claims.jsp` (the one the controller uses) | `ClaimController` | `claim/index` |
| `claim/claim.jsp` (near-copy), `claim.jsp`, `claims.jsp` | unused / redirect stubs | none (Q11) |

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| `claim.js` (form, mileage, Google Places/Routes) | form posts to `/claim` | claim routes |
| `details-modal.js`, `pdf-utils.js` | none | unchanged |

**Business rules**

- Types: `MILEAGE`, `OFFICE_STATIONARY`, `OFFICE_FOOD`, `OTHERS`, `MEAL`, `ACCOMMODATION`, `MEDICAL` (`MC_EXPENSE` maps to it), `ADVANCE` (`CASH_ADV` maps to it), `PURCHASE`.
- Amount > 0 (accommodation may be 0 or blank, not negative; location required). Claim date required and not older than 3 months ("Claims cannot be made for expenses older than 3 months."). Advance needs a future proposed date.
- Remarks fall back to the title, or "origin -> destination" for mileage (all points for a trip with stops).
- Mileage rate **RM 0.65/km** (`assets/js/claim.js:24`, `model/Claim.java`). The amount is calculated in the browser and trusted by the server (S7). Tolls go to `claim_tolls`, purchase items to `claim_items`.
- Medical limit RM300 per year ("Annual medical claim limit of RM300 exceeded. Remaining balance: RMx."), see B7.
- Initial status `PENDING_SV`. Edit only `PENDING`/`PENDING_SV`.
- Receipt upload (`APPROVED` or `INCOMPLETE`; Java also `PENDING_SV`, closed 2026-12-21, B8; on or after the proposed date) → `PENDING_VERIFICATION` and clears the performance penalty. Message says "marked as Completed" (B8).
- Status flow:
  - Ordinary claim: `PENDING_SV` → `AWAITING_PAYOUT` → `COMPLETED`
  - Cash advance: `PENDING_SV` → `APPROVED` (`stage1_approved_at`) → receipt → `PENDING_VERIFICATION` → `AWAITING_PAYOUT` → `COMPLETED`. **Changed 28 Dec 2026:** Finance pays the advance first and only the difference later, see "Claims: mileage stops and settled cash advances"
  - Reject → `REJECTED`; escalation → `INCOMPLETE` (module 16)
- List: 10 per page; default tab "office"; shows medical used/remaining.

### Module: 8. Approvals

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `ApprovalController` (`/ApprovalController`) | GET | `ApprovalController@index` | `approvals.index` |
| | POST `Approve`, `Reject` (`type` leave/claim/activity) | `@approve`, `@reject` | `approvals.approve`, `.reject` |
| | POST `bulkApprove` / `ApproveBatch` | `@bulkApprove` | `approvals.bulkApprove` |
| `admin/AdminApprovalsController` (`/admin/approvals`, `/admin/ceo-approvals`, `/admin/audit-amendments`, `/admin/audit`) | GET (`category`, `status`; since 22 Dec kept in the session, and the browser is sent to `/admin/audit-amendments` (Superadmin) or `/admin/approvals` (HR Admin) with no query) | `Admin\ApprovalController@index` | `admin.approvals.index` |
| | POST `approveCeoRequest`, `rejectCeoRequest` | `@approveCeo`, `@rejectCeo` | `admin.approvals.ceo.*` |
| | POST `amendActivity`, `amendLeave`, `amendClaim`, `amendAttendance` | `@amend*` | `admin.approvals.amend.*` |
| | POST `approveStatutory`, `rejectStatutory`, `approveBank`, `rejectBank` | `@approve*`, `@reject*` | `admin.approvals.statutory.*`, `.bank.*` |
| | POST `approveAttendance`, `rejectAttendance` | `@approveAttendance`, `@rejectAttendance` | `admin.approvals.attendance.*` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/ApprovalDAO`: expireOverduePendingRequests, autoCompletePastApprovedLeaves, updateLeaveStatus, updateClaimStatus, updateActivityStatus, batch updates, getCeo*ByStatus, getAll*ByStatus, amendApprovedLeave/Claim, amendActivity, isCeoApplication, pending lists | `leave_requests`, `leave_balances`, `claims`, `activity_reports`, `users`, `roles`, `departments`, `notifications` | `ApprovalService`, `RequestExpiryService` (create with module 5) |
| `service/ConflictDetectionService` | `leave_requests`, `claims`, `activity_reports`, `users`, `departments` | `ConflictDetectionService` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `supervisor_approvals.jsp` | `ApprovalController` | `approvals/index` |
| `admin/approvals.jsp` | `AdminApprovalsController` | `admin/approvals` |
| `admin/audit_amendments.jsp`, `audit_amendments.jsp` | copies of the above | none (Q11) |

**JS / AJAX:** inline JS, `details-modal.js` (Google Maps route view). Form posts only.

**Business rules**

- Approver access: HR, superadmin, HOD/CEO/Boss/Supervisor or `role_id` 2. HR sees CEO applications; superadmin gets empty lists here; CEO/Boss see requests from users whose role name is `HOD`; others see direct reports (`manager_id`).
- CEO application: applicant role 4/CEO or no manager. Only HR admin may approve it. **Changed 22 Dec 2026 (stakeholders):** only the CEO tier is a CEO application; staff with no manager are decided by the CEO. See "Who decides, and the Reporting Structure tab".
- **The POST does not check that the approver manages the applicant** (S3). Bulk approve skips expired and, for non-HR, CEO applications.
- Leave: only `PENDING`/`PENDING_VERIFICATION`; past end date → `EXPIRED`; on approval ensure the balance row, add `total_days` to `total_used`, notify `LEAVE_APPROVED/REJECTED` and email (`dao/ApprovalDAO.java:262`).
- Claim: flow as module 7 (`:680`). Approving an already `APPROVED` advance moves it to `AWAITING_PAYOUT` even without a receipt.
- Activity: `PENDING` only; sets `amended_by_admin_id` to the approver (`:939`).
- Missing or unknown `type` falls back to trying leave, claim, then activity with the same id (B9).
- Expiry sweep, run on many page loads (`:46`): `PENDING` non-MC leave past end date → `EXPIRED`; past `PENDING` activities → `EXPIRED`; past `APPROVED` leave → `COMPLETED`; then MC and cash-advance checks (module 16).
- Admin page: superadmin or HR admin; default category attendance (superadmin) or claims (HR). Bank approve/reject and attendance amendment are superadmin only; statutory approve/reject is either.
- Amendments need a reason ("Reason for Amendment is mandatory."). Leave: `APPROVED` only, balances are moved (`:1495`). Claim: `APPROVED`, `AWAITING_PAYOUT`, `COMPLETED`, amount > 0 (`:1659`).
- Expired CEO request: "This application has expired and can no longer be approved or rejected."
- Conflict flags: department understaffing at 2 or more others away; claims or activities dated inside leave; claim or activity dated during the applicant's leave. At most 2 AI flags per row.

### Module: 9. Finance Payouts

**Servlets → controllers** (`claim/PayoutController`; `/finance/payouts`, `/finance/payout`, `/api/finance/payouts`, `/finance_payouts`; 25 MB)

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `PayoutController` | GET page | `PayoutController@index` | `payouts.index` |
| | GET `staffList`, `staffClaims`, `transactionClaims`, `recentTransactions` (JSON) | same-named methods | `payouts.*` |
| | POST `processPayout` | `@process` | `payouts.process` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/claim/PayoutDAO`: getStaffWithPendingPayouts, getAwaitingPayoutClaimsByUserId, processPayout, getRecentPayoutTransactions, getClaimsForTransaction | `payout_transactions`, `claims`, `users`, `notifications` | `PayoutTransaction`, `PayoutService` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `finance/payouts.jsp` | `PayoutController` | `finance/payouts` |
| `finance_payouts.jsp` | copy | none (Q11) |

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline `finance/payouts.jsp` | `/finance/payouts?action=staffClaims&userId=` | `payouts.staffClaims` |
| inline `finance/payouts.jsp` | POST `/finance/payouts` | `payouts.process` (add CSRF header) |

**Business rules**

- Receipt mandatory: pdf, png, jpg, jpeg, webp.
- One transaction with `FOR UPDATE` (`dao/claim/PayoutDAO.java:157`): claims must be `AWAITING_PAYOUT` and belong to the staff member; insert the payout, set `COMPLETED`, notify `PAYOUT_PROCESSED`.
- **New, 22 Dec 2026 (stakeholders): Finance may block the payment** of a claim awaiting payout, with a required remark. The claim becomes `BLOCKED` (final, never paid). See "Blocked payments".
- **New, 28 Dec 2026:** the list also holds approved cash advances to transfer (`APPROVED`) and negative lines (money to return). See "Claims: mileage stops and settled cash advances".
- Access: any admin session, Finance department (2), `role_id` 1/2/3, or CEO/Boss/Super Admin/HR. **Role 1 is ordinary staff** (S1).

### Module: 10. Dashboard

**Servlets → controllers:** none. `dashboard.jsp` checks the session and queries the database itself.

| Java | URL | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `dashboard.jsp` | `/dashboard.jsp` | `DashboardController@index` | `dashboard` |

**DAO / models → Eloquent:** inline SQL on `leave_balances`, `leave_requests`, `claims`, `activity_reports`, `users`; plus `NotificationDAO` and `ApprovalDAO.expireOverduePendingRequests` → `DashboardService`.

**JSP → Blade:** `dashboard.jsp` → `dashboard/index`.

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline + `ai-review.js` | `/api/ai-analytics?mode=self[&refresh=true]` | module 18 |
| inline | `/api/notifications/acknowledge` | module 2 |

**Business rules**

- Balance cards default to AL 14, MC 14, EL 3 when there is no row (module 5 seeds AL 18, B10).
- "Supervisor" view only if session role is exactly `Supervisor`. Pending counts are **company-wide**, not the supervisor's team.
- HR view: role/department HR, `role_id` 3 or department 1. Shows count of `ENABLED` users and a payslip upload form that posts to `/Payroll`, which only redirects (B11).
- Recent activity: approved leave and approved activity reports.
- Since 26 December 2026 also a "Late Attendance" box (not in Java), see "Dashboard: late attendance box".

### Module: 11. Team

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `TeamController` | GET `/team` (`tab`) | `TeamController@index` | `team.index` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/TeamDAO`: getSubordinatesForHod, getAllStaffForCeo, team leave/claim/activity lists (HOD and CEO variants), member and pending counts; plus `AttendanceDAO` team methods | `users`, `roles`, `departments`, `leave_requests`, `claims`, `activity_reports`, `attendance_logs` | `TeamService` |

**JSP → Blade:** `team.jsp` → `team/index`.

**JS / AJAX:** `ai-review.js` + inline (`/api/ai-analytics...` → module 18), `details-modal.js`, `pdf-utils` style exports. A form posts to `/attendance` (amend/approve).

**Business rules**

- CEO/superadmin see all staff except CEO/admin roles; HOD, supervisor, role 2 see direct reports; others: "Access denied. Supervisor or Management role required."
- Default tab members; also leaves, claims, activities, today's status, attendance, AI panel.
- **New, 28 Dec 2026:** Team Ranking chart (`GET /team/ranking`, `team.ranking`). See "Team: ranking chart, and Performance Summary for admins only".

### Module: 12. Admin Console

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `admin/AdminDashboardController` (`/admin/dashboard`) | GET | `Admin\DashboardController@index` | `admin.dashboard` |
| | POST `setEmployeeStatus` | `Admin\UserController@setStatus` | `admin.users.status` |
| | POST `setEmployeeRole` / `promoteToHod` | `@setRole` | `admin.users.role` |
| | POST `approveCeoRequest` / `rejectCeoRequest` | module 8 methods | module 8 |
| `admin/ToggleUserStatusServlet` (`/ToggleUserStatusServlet`, `/admin/toggle-user-status` and variants) | GET and POST | `Admin\UserController@toggle` | `admin.users.toggle` |
| `admin/user-management.jsp` (no servlet) | GET | `Admin\UserController@index` | `admin.users.index`, at `/admin/users` since 2026-12-22 (the `.jsp` addresses forward there) |
| (new, 2026-12-22) | GET | `Admin\UserController@activations` | `admin.activations`, at `/admin/activations` |
| `api/StaffByDeptController` (`/api/staffByDept`, `/api/admin/staffByDept`) | GET `action=departments` or `departmentId` | `Api\StaffByDeptController@index` | `api.staffByDept` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/admin/AdminDAO` (totals, employee list, status, role, pending counts, CEO pending lists) | `users`, `roles`, `departments`, `leave_requests`, `claims`, `activity_reports` | `AdminService` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `admin/dashboard.jsp` | `AdminDashboardController` | `admin/dashboard` |
| `admin/user-management.jsp` (`user-management.jsp` forwards) | direct | `admin/user-management` (also holds the staff table of `admin/dashboard.jsp` since 2026-12-22) |
| (new, 2026-12-22) | `UserController@activations` | `admin/activations` |

**JS / AJAX:** inline only; form posts.

**Business rules**

- Status and role changes are superadmin only; CEO approvals HR admin only; CEO pending lists shown to HR admin only.
- Activating a HOD reassigns department staff to them.
- Toggle accepts `userId|id` and `status|account_status|action`, writes `ACTIVE/INACTIVE/SUSPENDED`, which the enum `ENABLED/DISABLED` does not allow (B12). `returnUrl` is an open redirect.
- User management counts `ACTIVE/INACTIVE/PENDING`, so they never match (B12). Any logged-in staff can open the page (S5).

### Module: 13. Payroll

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `PayrollController` (`/Payroll`, `/PayrollController`, `/my-payroll`, `/my_payroll`) | GET (`year`); POST only redirects | `PayrollController@index` | `payroll.index` |
| `admin/UploadPayslipController` (`/UploadPayslips`, `/UploadPayslipController`, `/admin/upload-payslips`) | GET roster; POST single or bulk | `Admin\PayslipController@index/store` | `admin.payslips.index`, `.store` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/PayrollDAO`: upsertDocument, insertDocument, getDocumentsByUserId(AndType), getPayslipsByUserIdAndYear, getAvailableYears, getEmployeeRoster; `dao/PayslipDAO` (delegates) | `payroll_documents`, `payslips` (view), `users` | `PayrollDocument`, `PayrollService` |
| `model/PayrollDocument` | `payroll_documents` | `PayrollDocument` |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |
| `payroll.jsp` | `PayrollController` | `payroll/index` |
| `admin/upload_payslips.jsp` (`upload_payslips.jsp` redirects) | `UploadPayslipController` | `admin/upload-payslips` |

**JS / AJAX:** `payroll.js` (upload page; form posts), `payroll.css`.

**Business rules**

- Upload is HR admin only; superadmin is refused ("exclusively assigned to HR Admin", `controller/admin/UploadPayslipController.java:131`).
- Fields: `document_type` (default `PAYSLIP`), month, year, one `userId` + file or `selectedEmployees` + `file_<id>`. File name `empId_TYPE_Month_Year.ext`; one row per user/type/month/year (upsert). No extension check.
- Staff view: up to 12 payslips for the year plus EA forms.

### Module: 14. HR Directory & Documents

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `HrDirectoryController` (`/HrDirectory`, `/EmployeeDirectory` + `...Controller`) | GET list | `HrDirectoryController@index` | `hr.directory` |
| | GET `getProfileJson` / `getEmployeeDetails` | `@profile` | `hr.directory.profile` |
| | GET `exportPdf` | `@exportPdf` | `hr.directory.pdf` |
| `DocumentViewController` | GET `/hr/documents/view?type=IC\|CV&userId=` | `DocumentViewController@show` | `hr.documents.view` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/HrDirectoryDAO` | `users`, `roles`, `departments`, `assets`, `user_documents` | `User`, `Asset`, `UserDocument` |

**JSP → Blade:** `hr_directory.jsp` → `hr/directory`.

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline `hr_directory.jsp` | `/HrDirectory?action=getProfileJson&userId=` | `hr.directory.profile` |

**Business rules**

- List: onboarded and `ENABLED` users. JSON includes bank, KWSP, SOCSO, tax and assets.
- PDF (iText) sections: Personal, Emergency Contact, Financial & Payroll, Assets. Needs a PHP PDF library (dompdf or TCPDF).
- Access includes `roleId==1` (ordinary staff), in both servlets and the JSP (`controller/HrDirectoryController.java:82`, `controller/DocumentViewController.java:60`) (S2).

### Module: 15. Calendar

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `CalendarController` (`/calendar`, `/tv_calendar`, `/tv`, `/CalendarController`) | GET page | `CalendarController@index` | `calendar.index` |
| | GET `?date=` / `action=absences`, `/api/calendar/absences` (JSON) | `@absences` | `calendar.absences` |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |
| `dao/CalendarDAO`: getApprovedLeavesAndOutstations, getApprovedEntriesForMonth, getAbsencesAndActivitiesByDate, buildDailyGridMap, toJson; `model/CalendarEntry` | `leave_requests`, `activity_reports`, `claims`, `users`, `departments`, `public_holidays` (via holiday service) | `CalendarService` |

**JSP → Blade:** `tv_calendar.jsp` (`calendar.jsp`, `global_calendar.jsp` include it) → `calendar/index`.

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline `tv_calendar.jsp` (FullCalendar) | `/calendar?action=absences&date=` | `calendar.absences` |

**Business rules**

- Shows approved/completed leave, approved activities, completed mileage claims (as outstation), and holidays for last, current and next year. Synthetic ids use offsets 100000, 200000, 300000.
- No login: names, departments, leave types and remarks are public (S9, Q9).

### Module: 16. Scheduled Jobs

Java uses in-process schedulers. On shared hosting use one cron entry running `php artisan schedule:run` (Q8). Commands must be safe to run twice.

| Java | When | Laravel command |
| --- | --- | --- |
| `util/ReminderScheduler` | daily, plus a repeating check and a run at startup | `hrms:leave-reminders` |
| `util/CashAdvanceScheduler` | daily, plus 20 s after startup | `hrms:cash-advance-checks` |
| `service/ReminderService` | on profile view (not scheduled) | `ReminderService` |

Tables: `leave_requests`, `leave_balances`, `claims`, `activity_reports`, `users`, `notifications`, `audit_logs`. No JSP or JS.

**Business rules**

- MC without slip, 24–48 h after submission: one reminder (`mc_reminder_sent`) (`util/ReminderScheduler.java:135`).
- MC without slip after 48 h: converted to AL (or UL if AL is insufficient), status `COMPLETED`, balance updated, `audit_logs` `AUTO_CONVERT_MC_TO_AL/UL`, emails to staff, HR and approver, notification `MC_AUTO_CONVERTED` (`:233`).
- Approval reminders: leave or activity starting in 3 days and still pending (`:554`); claim pending 7 days (`:639`).
- Past approved leave → `COMPLETED`.
- Finance alert 2 days before an approved advance's use date (`util/CashAdvanceScheduler.java:110`, `transfer_notified`).
- Missing advance receipt (**Java rule; since 28 Dec 2026 flagged once, right after the deadline**): warning 1 once past use date + 2 days; warning 2 after 7 more days; final warning after 7 more; after another 7 → `INCOMPLETE` + `performance_penalty=1` (`escalation_level` 1–3), with `audit_logs`.
- Asset reminder at 7+ days' service with no assets, weekly; statutory reminder at 90+ days with missing numbers, every 30 days (`service/ReminderService.java:151-205`).

### Module: 17. Reports

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `admin/SuperadminHistoryController` (`/superadmin/history`, `/admin/history`, `/SuperadminHistory`) | GET with filters | `Admin\HistoryController@index` | `admin.history` |

**DAO / models → Eloquent:** `ApprovalDAO` history queries and `AttendanceDAO.getAllAttendanceLogsForAdmin` on `leave_requests`, `claims`, `activity_reports`, `attendance_logs`, `users` → `ReportService`.

**JSP → Blade:** `superadmin_history.jsp` → `admin/history`.

**JS / AJAX:** inline + jsPDF from CDN; no AJAX. The per-page PDF exports (`pdf-utils.js`) are client-side and move with their modules.

**Business rules**

- Superadmin only. Filters: `category`, `dateFilter` (`ALL`, `SPECIFIC_DATE`, `THIS_WEEK`, `THIS_MONTH`, `THIS_YEAR`, `CUSTOM`), dates, staff, status. Attendance limited to 5000 rows.

### Module: 18. KPI / Performance & AI Insights

There is no KPI scoring module in the code. This is the closest match (Q10).

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |
| `admin/AdminPerformanceController` | GET `/admin/performance` | `Admin\PerformanceController@index` | `admin.performance` |
| | GET `/api/admin/performance` | `@data` | `admin.performance.data` |
| `AIInsightsController` (`/api/ai-analytics`, `/team/ai-insights`, `/ai-insights`, `/analytics`) | GET, POST (force refresh) | `AiInsightController@show/refresh` | `ai.insights`, `ai.insights.refresh` |
| `AnalyticsController` | empty stub | none | |

**DAO / models → Eloquent**

| Java DAO / model / service | Tables | Laravel model / service |
| --- | --- | --- |
| inline SQL in `AdminPerformanceController` | `attendance_logs`, `leave_requests`, `claims`, `activity_reports`, `users`, `departments` | `PerformanceService` |
| `service/GeminiAnalyticsService`, `service/AnalyticsMetrics`, `model/CachedAIInsight` (in-memory cache, no table) | same, read only | `AiInsightService`, `AnalyticsMetrics`; cache driver `file` |

**JSP → Blade:** `admin/performance_dashboard.jsp` → `admin/performance`.

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |
| inline `performance_dashboard.jsp` (Chart.js, jsPDF) | `/api/admin/performance?...` | `admin.performance.data` |
| `ai-review.js` + inline (dashboard, team) | `/api/ai-analytics` | `ai.insights` |

**Business rules**

- Filters: `filterType` (default `QUARTERLY`), `dateTarget`, `subdivision`, `category` (default `CLAIMS`; also `ATTENDANCE_OT`, `ATTENDANCE_LATES`, `LEAVES`, `UNPLANNED_LEAVES`, `CASH_ADVANCES`, `INCOMPLETE_ADVANCES`, `MEDICAL_CLAIMS`, `ACCOMMODATION_MILEAGE`, `ACTIVITIES`), `employeeIds`. Week = ceil(day/7).
- Overtime threshold here is 570 minutes a day. Unplanned leave = MC + EL.
- Access: any admin session, superadmin, `role_id` 3/4, or HR/CEO names.
- AI: model `gemini-3.8-flash`; employee name and email are replaced by a token before sending; refresh at most once a minute; results cached for the day; local analysis when Gemini fails. Managers (superadmin, CEO, HOD, role 2) may pick an employee; Supervisors and HODs only their direct reports (P10); others only themselves.
- On errors the controller returns made-up scores (B13).
- Port `hrms-java/HRMS/test/` cases as PHPUnit tests.

## Database tables

| Table | Used by module(s) | Eloquent model |
| --- | --- | --- |
| `users` | all | `User` |
| `super_admins` | 1, 2 | `SuperAdmin` |
| `roles` | 1, 4, 5, 8, 11, 12, 14 | `Role` |
| `departments` | 1, 4, 5, 8, 11, 12, 14, 15, 18 | `Department` |
| `user_documents` | 3, 14 | `UserDocument` |
| `assets_handover` | 3, 14 | `Asset` |
| `statutory_change_requests` | 2, 3, 8 | `StatutoryChangeRequest` |
| `bank_change_requests` | 2, 3, 8 | `BankChangeRequest` |
| `notifications` | 2, 3, 8, 9, 10, 16 | `Notification` |
| `attendance_logs` (unique user + date) | 4, 8, 11, 17, 18 | `AttendanceLog` |
| `leave_requests` | 4, 5, 8, 10, 11, 12, 15, 16, 17, 18 | `LeaveRequest` |
| `leave_balances` | 5, 8, 10, 16 | `LeaveBalance` |
| `public_holidays` | 5, 15 | `PublicHoliday` |
| `activity_reports` | 4, 6, 8, 10, 11, 12, 15, 16, 17, 18 | `ActivityReport` |
| `claims` | 7, 8, 9, 10, 11, 12, 15, 16, 17, 18 | `Claim` |
| `claim_items` | 7 | `ClaimItem` |
| `claim_tolls` | 7 | `ClaimToll` |
| `payout_transactions` | 7, 9 | `PayoutTransaction` |
| `payroll_documents` | 13 | `PayrollDocument` |
| `audit_logs` | 16 (write only) | `AuditLog` |
| `leave_balance_adjustments` | **no code found** (Q6) | none yet |
| `authenticators` (**new, not in Java**, 26 Dec 2026) | 1, 12 | `Authenticator` |
| `cash_advance_settlements` (**new, not in Java**, 28 Dec 2026) | 7, 8, 9, 16 | `CashAdvanceSettlement` |
| `leave_balances_bak_20261204` | no code (manual backup) | none |

| View | Definition | Used |
| --- | --- | --- |
| `assets` | `assets_handover` | yes (3, 14) |
| `payslips` | `payroll_documents` payslips | yes (13) |
| `cash_advances` | advance claims | no query found |
| `leaves` | leave + user | no query found |

The views are `DEFINER=root@localhost SQL SECURITY DEFINER`, which will usually fail to import on shared hosting. Recreate them there with the hosting database user, or query the base tables. There are 22 foreign keys, many cascading from `users`.

## Module 1 result

Converted 2026-12-15: staff login, registration, activation, logout, admin login and logout, file serving, staff and admin layouts.

| Laravel | Replaces |
| --- | --- |
| `AuthController`, `UserRegistrationService`, `PasswordService` | `AuthController`, `UserDAO` (login and registration parts), `PasswordUtil` |
| `Admin\AuthController`, `EnsureAdmin`, `AdminContext` | `AdminAuthController`, `AdminDAO.authenticate`, `adminSession` |
| `FileController` | `FileServlet` |
| `auth/index`, `admin/login`, `layouts/*`, `partials/*` | `auth.jsp`, `admin/login.jsp`, `components/*`, `admin/components/*` |
| `LoginThrottle`, `config/hrms.php`, `hrms:test-accounts` | new |

Checked: 13 feature tests (`php artisan test`, against `hrms_db_laravel`, rolled back) and an HTTP run of staff login, dashboard and file download. **Not checked:** how the pages look in a browser, sending real email, admin login with your existing admin passwords.

Temporary until later modules:

- `/` goes to the login page (Java: the calendar, module 15).
- Dashboard, onboarding and admin dashboard are placeholders (modules 10, 3, 12).
- Sidebar links to unconverted pages give "not found". They use the Java paths; switch to named routes per module.
- The bell lists notifications and marks them read (module 2).
- The CEO pending badges stay empty until module 8.

Differences from Java:

- JSON keys: this module has no JSON.
- Logout is a POST button that looks like the old link.
- Messages after a redirect are no longer in the address bar. Old `?error=` and `?message=` links still show.
- Session timeout is 60 minutes for both logins. Java sets 60 for admins; staff get the Tomcat default, assumed to be 30.
- `auth.js` has one change: the allowed domains come from the page.
- The file routes match Java's casing, but file names are case-sensitive on a Linux host. Java on Windows was not.

## Module 2 result

Converted 2026-12-15: the notification bell and its API, banner dismissal, email sending, the email layout and recipient lookup.

| Laravel | Replaces |
| --- | --- |
| `NotificationService`, `Notification` | `NotificationDAO` (not its runtime `CREATE`/`ALTER TABLE`) |
| `NotificationController` | `NotificationController`, `NotificationAcknowledgeController` |
| `EmailService`, `HtmlNotification`, `mail/notification` | `EmailUtility.sendEmail`, `sendEmailAsync`, `getBaseAppUrl`, `buildHtmlEmail` |
| `RecipientResolver` | `EmailUtility.resolveUserEmail`, `resolveApproverEmail`, `resolveHrEmail` |

Checked: 9 new feature tests, a real message through the log mailer, and "mark all read" over HTTP. **Not checked:** delivery through Office365.

- JSON keys: **the Java ones** (camelCase), so existing JS is unchanged.
- The banner JS in the dashboard and profile pages must send `X-CSRF-TOKEN` when those pages are converted.
- `notifications.acknowledge` accepts POST only; Java also accepted GET, which no page used.
- Email links start with `APP_URL` (Java: `APP_BASE_URL`). Set it on the host. Links to `/approvals` work since module 8a (B3).
- Later modules call `EmailService::sendLater` where Java sent on a background thread.
- Not ported: the templates in `service/EmailService.java` (no caller). `notifyApproverMcUploaded` moves with module 5, `ReminderService` with module 3.
- Fixed here: the module 1 bell sorted by id; it now lists unread first, as Java does.

## Module 3 result

Converted 2026-12-15: My Profile, its five forms, first-login onboarding with IC/CV upload, and the asset and statutory reminders.

| Laravel | Replaces |
| --- | --- |
| `ProfileController`, `ProfileService` | `ProfileController`, `AssetDAO`, `StatutoryDAO.createRequest`, `BankAmendmentDAO.createRequest`, `UserDAO.updateStatutoryInfo` / `updateContactInfo` |
| `OnboardingController`, `OnboardingService` | `OnboardingController`, `DocumentDAO`, `UserDAO.completeOnboarding` |
| `ReminderService`, `mail/asset-reminder`, `mail/statutory-reminder` | `service/ReminderService` |
| `Asset`, `StatutoryChangeRequest`, `BankChangeRequest`, `UserDocument` | the models of the same names |
| `profile/index`, `onboarding/index` | `profile.jsp`, `onboarding/onboarding.jsp` |

Checked: 10 new feature tests (32 in total pass), and over HTTP: login, profile page, a rejected form post, a post without a token and three assets. **Not checked:** how the two pages look and behave in a browser, a real file upload through the browser, and email delivery.

- Routes: one per action. `/Profile`, `/ProfileServlet`, `/profile.jsp`, `/Onboarding`, `/OnboardingServlet` and `/onboarding/onboarding.jsp` still open the pages.
- Request and form field names are unchanged. No JSON in this module.
- `Asset` uses the table `assets_handover`; `assets` is a plain view of it.
- Reminders run after the profile response (Java: background thread). Java also runs them on the dashboard: **add the call in module 10.** Module 16 may need the result object of `executeRemindersForUser`, which is not ported yet.
- Reminder email links use `APP_URL`; Java hardcoded `http://localhost:8080/HRMS/profile`.
- The onboarding "Log Out" link is now a button with the same style, because logout is a POST.
- Upload limits: 10MB a file as in Java (`public/.user.ini` sets PHP on the host). **`php artisan serve` uses your `php.ini`, which allows 2MB locally**, so larger files fail with "Failed to save onboarding data".

## Module 4 result

Converted 2026-12-15: the attendance page, clock in and out with the office geofence, missed punches, correction requests and approval, superadmin amendment, and the public holiday lookup.

| Laravel | Replaces |
| --- | --- |
| `AttendanceController` | `attendance/AttendanceController` |
| `AttendanceService`, `AttendanceLog` | `AttendanceDAO` (staff page and actions), `model/AttendanceLog` |
| `HolidayService` | `util/HolidayAPIService` (name of a day and a year's list) |
| `PdfExport` | `EmailUtility.getGlosevLogoBase64` |
| `attendance/index` | `attendance/attendance.jsp` |

Checked: 8 new feature tests (40 in total pass), the page and a rejected clock-in over HTTP, and the syntax of the page's inline scripts. **Not checked:** the page in a browser, GPS, Google Maps, the PDF export and a live Google Calendar call (see below).

- Routes: one per action. `/Attendance`, `/attendance.jsp` and `/attendance/attendance.jsp` still open the page. Field names are unchanged; no JSON.
- **The forms in `team.jsp` (module 11) and the admin approvals page (module 8) must post to `attendance.approveCorrection` and `attendance.amend`.** Both redirect to `/team` and `/admin/approvals`, which do not exist yet.
- Not ported yet: the team queries (modules 10, 11) and the amendment list, approve and reject (module 8). `HolidayService` still needs the working-day count for module 5.
- Holidays are cached for one day (Java: until restart).
- **Local setup:** PHP has no certificate bundle (`curl.cainfo` in `php.ini` is empty), so the Google Calendar call fails and the fallback list is used. Set it, then run `php artisan cache:clear`. Check the host too, as this also affects other HTTPS calls.
- An admin from the admin portal sees an empty page and cannot clock in (S6).

## Module 5 result

Converted 2026-12-15: the leave page (balances, application, working-day preview, history), edit, cancel, cancellation request, MC slip upload, the leave e-mails and notices, and the automatic checks Java runs when the page loads.

| Laravel | Replaces |
| --- | --- |
| `LeaveController` | `leave/LeaveController` |
| `DocumentUploadController` | `DocumentUploadController` (leave slips only) |
| `LeaveService`, `LeaveRequest`, `LeaveBalance` | `LeaveDAO` (staff side), `model/LeaveRequest` |
| `LeaveSweepService` | `ApprovalDAO.expireOverduePendingRequests` (all five steps; the cash advance checks were added on 22 Dec 2026), the medical leave checks of `ReminderScheduler` |
| `LeaveNotifier` | the leave e-mails in `LeaveController`, `ReminderScheduler` and `EmailUtility.notifyApproverMcUploaded` |
| `HolidayService::between`, `::workingDays` | `HolidayAPIService` (working-day count) |
| `leave/index` | `leave/leave.jsp` |

Checked: 10 new feature tests (52 in total pass), the rendered page and the syntax of its inline scripts. **Not checked:** the page in a browser, a real file upload, the PDF export, live Google Calendar and real e-mail delivery.

- Routes: one per action; `/Leave`, `/leave.jsp` and `/leave/leave.jsp` still open the page. Field names are unchanged. JSON keys are Java's (`workingDays`, ...).
- **Opening the page changes data, as in Java:** overdue pending leave and activity reports expire, past approved leave becomes `COMPLETED`, and medical leave without a slip gets its 24-hour reminder or is converted after 48 hours.
- Java also runs the medical check every hour. Here it runs only when the page is opened until module 16 adds the cron job. The 3-day approver reminder is also module 16.
- Not ported yet: approving and rejecting (`updateLeaveStatus`, `getPendingApprovals`, module 8), cash-advance receipts in `DocumentUploadController` and the cash-advance checks (claims).
- S9: the working-days address now needs a login. S16: an invalid date there returns the form's own message, not the Java exception text.
- S4: only a plain file extension is taken from the uploaded file's name. A file over 10 MB is refused.
- S6: an admin from the admin portal sees an empty page, and an application from it fails with the same database message as before.
- A duplicate reminder or conversion from two page loads at the same moment is now prevented.
- Holiday lookups go to Google only for years within 5 of this one, so a date such as year 9999 cannot start thousands of requests.
- **Local setup:** `upload_max_filesize` in `php.ini` is 2M; raise it to 10M. **Done 2026-12-16** (see upload limits below).

## Module 6 result

Converted 2026-12-15: the activity page (submit form, personal history, PDF export), the submission notice and the two e-mails.

| Laravel | Replaces |
| --- | --- |
| `ActivityController` (`activity.index`, `activity.store`) | `activity/ActivityController` |
| `ActivityService`, `ActivityReport` | `ApprovalDAO.insertActivity`, `getActivityHistory`, `model/ActivityReport` |
| `ActivityNotifier` | the notice and e-mails sent by `ActivityController` |
| `LeaveSweepService::run` | `ApprovalDAO.expireOverduePendingRequests` (run when the page opens, as Java does; the same sweep as the leave page) |
| `activity/index` | `activity/activity.jsp` |

Checked: 9 new feature tests (70 in total pass) and the compiled views. **Not checked:** the page in a browser, a real file upload, the PDF export and real e-mail delivery.

- Routes: `/activity` and `/Activity` (GET, POST), plus `/activity.jsp` and `/activity/activity.jsp` (GET). Field names are unchanged. No onboarding check, as in Java.
- Rules ported: category, title and date are required ("Missing required fields."); the category is stored in capitals; texts are trimmed; start and end time are optional; status starts `PENDING`; no past-date check; no check that the end is after the start; success message "Activity report submitted successfully."; the notice `ACTIVITY_SUBMITTED` and the two e-mails (employee and approver, with the same approver fallback as leave, B20).
- Attachment: any type, up to 10 MB, no type check (as Java, S4); only a plain extension is kept from the file name. It is stored encrypted (see "Encrypted uploaded files").
- Messages for input Java answered with a raw Java error: a date that is not a real date → "System error processing submission: Invalid date format. Please use the date picker."; a time that is not a time → "System error processing submission: Invalid time format."; a category outside the four, or a text too long for its column → "Database error: Failed to submit activity." (as Java, where the database refuses it).
- S6: an admin from the admin portal sees an empty history and cannot submit (same database message as in leave).
- User-typed text is escaped on the page and in the e-mails (S19); Java printed it raw.
- Past-dated `PENDING` reports are marked `EXPIRED` when this page, the leave page or the claims page opens (in Java every page that calls `expireOverduePendingRequests` runs the whole sweep, including the medical leave checks). The hourly job comes with module 16.

## Module 7 result

Converted 2026-12-15: the claims page (six claim forms, history, filter, details, PDF export), the claim submission, the cash-advance receipt upload (both dialogs), the edit of a pending claim, the annual medical limit and the submission notice and e-mails. Payouts (`PayoutController`) and approvals are later modules.

| Laravel | Replaces |
| --- | --- |
| `ClaimController` (`claim.index`, `claim.store`, `claim.receipt`, `claim.update`) | `claim/ClaimController` |
| `DocumentUploadController` (now also claim receipts) | `DocumentUploadController` |
| `ClaimService`, `Claim`, `ClaimItem`, `ClaimToll` | `dao/claim/ClaimDAO` (employee side), `model/Claim`, `ClaimItem`, `ClaimToll` |
| `ClaimNotifier` | the notice and e-mails sent by `ClaimController` |
| `claim/index`, `claim/_row` | `claim/claims.jsp` (`claim.jsp` is an unused copy, Q11) |

Checked: 16 new feature tests (86 in total pass), the compiled views, and the rendered page (9 forms, all with a CSRF token; its 5 inline scripts pass `node --check`). **Not checked:** the page in a browser, Google Maps and route distances, a real file upload, the PDF export and real e-mail delivery.

- Routes: `/claims` (also `/claim`, `/Claims`, `/Claim`, `/claims.jsp`, `/claim.jsp`) opens the page; one route per action. The edit form and the receipt dialog post to the new routes; `POST /claims` with an `action` field no longer exists. Field names and `claim.js` are unchanged (the page sets `data-active-tab` from a script, as the layout owns `<body>`).
- Rules ported: type list and `CASH_ADV`/`MC_EXPENSE` mapping; amount rules (accommodation may be 0); remarks fall back to the title, then "origin -> destination"; claim date required, not older than 3 months; advance needs a future proposed date; medical limit RM300 per calendar year (pending, approved and paid claims count; Java leaves out `AWAITING_PAYOUT`, B7); accommodation needs a location; status starts `PENDING_SV`; history 10 per page; edit only while `PENDING`/`PENDING_SV`, owner only (403 otherwise); receipt upload from `APPROVED`, `INCOMPLETE` or `PENDING_SV`, on or after the proposed date, then `PENDING_VERIFICATION` and the penalty is cleared (B8).
- **S7 (security):** the server recalculates a new mileage or purchase total. Mileage = 0.65 per km per leg, rounded to 2 places, plus tolls above zero; a round trip takes its two leg distances from the trip breakdown. Purchase = sum of the item amounts. A total within RM 0.02 of the server's (float rounding in the browser) is kept as sent; any other total is replaced. Negative toll and item amounts are saved as 0. The edit form still accepts any amount, as agreed (P7).
- S4: receipts keep only a plain extension; a file over 10 MB is refused (413). The submit form accepts any file type, as Java; the edit form and both receipt dialogs accept PDF or image only.
- Receipts are stored encrypted in `Claim/`. A replacement receipt from the edit form is now saved as `Claim/<uuid>.<ext>` (Java saved the bare file name; both open through the file route).
- The Google Maps key comes from `GOOGLE_MAPS_API_KEY` in `.env`; the browser needs it, so restrict it by website in the Google console.
- S6: an admin from the admin portal sees an empty page and cannot submit (database message, as in leave and activity).
- Typed text is escaped on the page and in the e-mails (S19).
- Opening the claims page runs the same sweep as the leave page (it can expire pending leave and activity reports and send or convert medical leave). **Done 22 Dec 2026:** the sweep now ends with the cash-advance checks, as Java's step 5 does (`CashAdvanceService::run()`: the Finance transfer notice 2 days before the use date, and the receipt warnings that end in `INCOMPLETE`). A failure there is reported and the page still loads, as Java catches it. This matters for an advance approved after the 08:15 daily check, two days before its use date: the daily check misses it (the next day it is only one day away), and the first page that runs the sweep now sends the Finance notice, once (`transfer_notified`).

## Module 8a result

Converted 2026-12-15: the staff approval hub (`/approvals`, was `/ApprovalController`): the three queues (leaves, claims, activities), the "Pending Transfer" tab, the conflict alerts, single approve / reject and bulk approve. Module 8 was split: **8b** (the admin portal's `AdminApprovalsController` and `admin/approvals.jsp`: CEO requests, amendments, statutory and bank approvals, attendance corrections) is not converted yet.

| Laravel | Replaces |
| --- | --- |
| `ApprovalController` (`approvals.index`, `approvals.approve`, `approvals.reject`, `approvals.bulk`, `approvals.legacy`) | `controller/ApprovalController` |
| `ApprovalService` | `dao/ApprovalDAO` (pending lists, `updateLeaveStatus`, `updateClaimStatus`, `updateActivityStatus`, `approve`, `reject`, `isRequestExpired`, `isCeoApplication`) and `ClaimDAO.getPendingTransferAdvances` |
| `ApprovalNotifier` | the notice and e-mail sent after each decision |
| `ConflictDetectionService` | `service/ConflictDetectionService` |
| `approvals/index` | `supervisor_approvals.jsp` |
| `User::isHrAdmin()`, `Claim::typeLabel/totalTolls/itemsTotal`, `ActivityReport::formattedTime` | the same helpers on the Java models |

Checked: 15 new feature tests (101 in total pass), the compiled views, and the rendered page (no leftover Blade; its 2 inline scripts pass `node --check`). **Not checked:** the page in a browser (tabs, modal, bulk select), the Google Maps route preview in the claim dialog, real e-mail delivery.

- Routes: `/approvals` (also `/ApprovalController`, `/approvals.jsp`, `/supervisor_approvals.jsp`). Actions are one route each: `POST /approvals/approve`, `/approvals/reject`, `/approvals/bulk`; the old `POST /ApprovalController` with an `action` field still works and follows the Java order of checks and messages. The checkboxes are now `selectedIds[]` (PHP keeps only the last value of a repeated plain field); the single-action form sets its target from the button.
- **Changed 2026-12-16 (your decision):** only the applicant's own supervisor (`users.manager_id`) may decide; nobody decides their own application; CEO-level applications go to HR. See "Rules changed on 16 December 2026". The text below is the original port.
- Access (as first ported, P3/S3): HR admin (admin portal or staff role id 3 / "HR"), superadmin, roles HOD, CEO, Boss, CEO/Boss, Supervisor, Boss/Supervisor, or role id 2. Anyone else is sent to the dashboard with "Access denied. Supervisor or Management role required." The approver is **not** checked against the applicant's manager, and self-approval is still possible. Only an HR admin may approve CEO-tier applications (applicant without a manager, role id 4 or a CEO/Boss role): single action returns 403 "Only HR Admin can approve CEO applications."; bulk skips them silently.
- Queues, as in Java (the CEO queue changed on 2026-12-16, B16): HR admin sees CEO-tier applicants; superadmin sees nothing; CEO/Boss sees leaves and claims of role "HOD" (B16: none exist, so empty) and the activities of their direct reports; everyone else sees their direct reports (`users.manager_id`). Leaves and activities past their date are not listed; the page load runs the same sweep as the leave page.
- Decisions: leave `PENDING`/`PENDING_VERIFICATION` → `APPROVED`/`REJECTED` in one transaction, sets `approved_by` only when the approver is a staff user, and on approval adds the days to `leave_balances` (a missing row is created with 14 days, B10). Claim: approve → `AWAITING_PAYOUT`; an advance still in `PENDING`/`PENDING_SV` → `APPROVED` with `stage1_approved_at` (stage 1); reject → `REJECTED` from `PENDING`, `PENDING_SV`, `APPROVED`, `INCOMPLETE`, `PENDING_VERIFICATION`. Activity → `APPROVED`/`REJECTED` and the approver's id is written to `amended_by_admin_id`. Expired or past-dated leaves and activities are marked `EXPIRED` and refused ("This application has expired and can no longer be approved or rejected."). Notices (`LEAVE_APPROVED`, `CLAIM_REJECTED`, `ACTIVITY_APPROVED`, ...) and e-mails use the Java wording; e-mails go out after the response and typed values are escaped (S19).
- Missing or unknown `type` on approve tried leave, then claim, then activity with the same id (B9). **Fixed 2026-12-16:** refused with "Invalid submission. Missing request type."
- Conflict alerts: department away count (2 or more others), claims or activity reports inside a leave, a claim or activity dated inside the applicant's leave. **Not ported yet:** the up-to-two "AI:" lines per row from today's cached Gemini analysis; they come with the AI module (18), until then the alerts are the SQL checks only.
- The e-mail links to `/approvals` (B3) now work. The admin portal can open the page too, as in Java; an admin without a staff login acts as user 0.
- Typed text is escaped everywhere (the JSP printed names, remarks and file names raw); the route-preview error text is inserted as text.

## Module 8b result

Converted 2026-12-15: the admin portal's approvals page (`/admin/approvals`, also `/admin/ceo-approvals`, `/admin/audit-amendments`, `/admin/audit`): CEO leave / claim / outstation decisions (HR Admin), amendments of approved leave, claims and activities, statutory and bank change requests, attendance amendment requests, the transfers tab and the conflict alerts.

| Laravel | Replaces |
| --- | --- |
| `Admin\ApprovalController` (`admin.approvals.index`, `admin.approvals.legacy`, one named route per action: `.ceo.approve/reject`, `.leave.amend`, `.claim.amend`, `.activity.amend`, `.statutory.approve/reject`, `.bank.approve/reject`, `.attendance.approve/reject/amend`) | `controller/AdminApprovalsController` |
| `AdminApprovalService` | admin parts of `ApprovalDAO` (CEO / company-wide lists, `amendApprovedLeave`, `amendApprovedClaim`, `amendActivity`, `searchActivities`), `StatutoryDAO`, `BankAmendmentDAO`, attendance amendment methods of `AttendanceDAO` |
| `admin/approvals/index` | `web/admin/approvals.jsp` |
| CEO decisions reuse `ApprovalService::approve/reject/isExpired` from 8a | `ApprovalDAO.approve/reject/isRequestExpired` |

Checked: 11 new feature tests (112 in total pass, including approve and reject of an attendance amendment), compiled views clean. **Not checked:** the page in a browser (tabs, modals), the Google Maps route preview, real e-mail delivery of attendance decisions.

- The forms post to `POST /admin/approvals` with the same `action` values as Java (`approveCeoRequest`, `amendLeave`, ...), so the HTML is unchanged; each action also has its own named route. Messages and redirect addresses are the Java ones. JSON keys: not used (server-rendered).
- Access (unchanged): HR Admin and Superadmin only. CEO approve / reject: HR Admin only (403 "Only HR Admin can approve CEO applications."). Bank approve / reject: Superadmin only (403). Amend leave / claim / activity: Superadmin or HR Admin (the activity "Amend" button is shown to Superadmin only, as in Java). Attendance edit (`amendAttendance`): Superadmin only. **Changed 2026-12-16:** attendance approve / reject is Superadmin only (HR Admin sees "Superadmin only"), and a CEO decision is refused unless the applicant is CEO-level (B46).
- Differences from Java, all small: a malformed date or time typed into an amend form gives the normal "Failed to amend ..." message instead of a server error; typed text is escaped on the page; the unused `attendanceLogs` list is not loaded; a missing distance prints empty instead of `null`.

### Issues found in Module 8b (ported as is)

| ID | Issue |
| --- | --- |
| B14 (fixed on request) | Java wrote status `APPROVED` / `REJECTED` into `attendance_logs.status`, which has no such value, and `last_amended_by` points at `users`; under strict MySQL every attendance approve / reject failed. **Changed:** approving sets the times, hours and `correction_requested = 0`, and turns `MISSED_PUNCH` into `PRESENT`, or since 26 December 2026 into `LATE` when the clock-in is after 09:15 (other statuses are kept); rejecting closes the request, turns `MISSED_PUNCH` into `ABSENT`, and stores the reason as "Rejected: <remarks>" (default "Rejected attendance amendment"). The page lists a closed request as Approved, or as Rejected when the reason starts with "Rejected". `last_amended_by` is stored only when the admin id has a `users` row, otherwise NULL. The table was not altered. Limit: a rejection of a request that is not a missed punch keeps its old status, and the Approved/Rejected tabs rely on the reason text |
| B45 | Amending an approved leave reconciles the balance in the **new start date's year**; if the year changes, the old year's balance is not reduced |
| B46 | Admin CEO approve / reject does not check that the id belongs to a CEO applicant: any HR Admin can decide any leave, claim or activity id (see P3). **Fixed 2026-12-16:** "This is not a CEO application. It must be decided by the applicant's own supervisor." |
| B47 | The claim-amend dropdown offers DENTAL, OPTICAL, TRANSPORT and ENTERTAINMENT, which `claims.claim_type` does not accept; choosing one ends in "Failed to amend claim" |
| B48 | Bank approve / reject buttons are shown to HR Admin, but the server answers 403 (Superadmin only) |
| B49 | The CEO claims list does not load `trip_type`, so "Round Trip" never shows on this page |
| B50 | Approving or rejecting an activity as a portal admin writes the admin id into `amended_by_admin_id` only if a `users` row has that id (B33), so the audit name can be wrong or empty |
## Module 9 result

Converted 2026-12-15: the finance payouts page (`/finance/payouts`, also `/finance/payout`, `/api/finance/payouts`, `/finance_payouts`): staff with claims awaiting payout, their claims with View Details, bulk or single payout with a mandatory bank slip, recent payout history.

| Laravel | Replaces |
| --- | --- |
| `PayoutController` (`payouts.index`, `payouts.staffList`, `payouts.staffClaims`, `payouts.transactionClaims`, `payouts.recentTransactions`, `payouts.process`) | `controller/claim/PayoutController` |
| `PayoutService` | `dao/claim/PayoutDAO` |
| `PayoutTransaction` model | `model/PayoutTransaction` |
| `finance/payouts` | `web/finance/payouts.jsp` (the copy `finance_payouts.jsp` is not ported, Q11) |

Checked: 6 new feature tests (118 in total pass), compiled view, the page script passes `node --check`. **Not checked:** the page in a browser (staff list, claim selection, upload dialog, View Details), the Google Maps route preview in View Details, a payout above PHP's `upload_max_filesize` (see go-live note).

- Rules ported: one transaction with `FOR UPDATE`; claims must exist, belong to the staff member and be `AWAITING_PAYOUT`; payout row inserted with the claim total, claims set to `COMPLETED` with `payout_transaction_id`; notice `PAYOUT_PROCESSED` ("Finance has processed a payout of RM x for n claim(s). Ref #id."), a notice failure does not stop the payout. The slip is mandatory (pdf, png, jpg, jpeg, webp, up to 25 MB) and stored as `Payout/payout_<staff>_<ms>_<8 hex>.<ext>`, encrypted at rest; it is deleted again when the payout fails. Duplicate or non-numeric claim ids are skipped as in Java. Messages are the Java ones.
- **Changed 2026-12-16 (your decision):** Finance department staff only; no admin login, no Superadmin. `processed_by` is the Finance staff member (N2). See "Rules changed on 16 December 2026".
- Access (as first ported, P1): any admin session, Finance department (id 2 or name), role id 1, 2 or 3, or role name CEO, Boss, Super Admin or HR. Role 1 is ordinary staff. Someone else is sent to the login page (JSON callers get 401). `processed_by` is the staff user, else the admin id, else 1. There is still no check that the payer is not the payee (P1).
- JSON keys: kept as the Java camelCase names (`claimType`, `receiptUrl`, `totalAmount`, ...) so the page script is unchanged. The page script now calls `payouts.staffClaims` and `payouts.process` (the old `?action=` addresses still answer), and sends the CSRF token in the `X-CSRF-TOKEN` header.
- Differences from Java: typed text from the database is escaped in the page script (it was put into the page raw); a failed payout shows "Payout was not processed. … Please try again." (since 2026-12-16; first port: "A database error occurred. Please try again.") instead of the raw SQL message; a non-numeric `transactionId` answers 400 instead of a server error. Receipt links open `/Upload/Payout/...` through the file controller (login required).
- Go-live: the slip limit is 25 MB in the code, but PHP's `upload_max_filesize` / `post_max_size` must be at least that on the host.

### Issues found in Module 9 (ported as is)

| ID | Issue |
| --- | --- |
| B51 | The payout total is the sum of the stored claim amounts and the page shows the total the browser computed; they are not compared, so a stale page pays what the database holds. **Fixed 2026-12-21** |
| B52 | A payout can include a claim of the person processing it. **Not a bug (your confirmation, 2026-12-16):** only Finance pays, and Finance processing their own claims is the company's workflow |
| B53 | The staff list and the claim list are two separate reads; a claim paid by someone else in between is only caught when the payout runs ("Claim #N is not in AWAITING_PAYOUT status") |

### Module 10 result — Dashboard (converted)

- Replaces `web/dashboard.jsp` (it has no servlet). Files: `DashboardController`, `DashboardService`, `resources/views/dashboard/index.blade.php`, `tests/Feature/DashboardTest.php`. Routes `/dashboard` (name `dashboard`) and `/dashboard.jsp`, behind `auth`; a logged-out visit goes to login with "Session expired. Please log in." (as Java did).
- Ported: greeting and first name, date, department and Staff ID badge; leave balances for AL/MC/EL (defaults 14/14/3, values cut to whole numbers, bar percentage cut the same way); Today's Status card; unread notification banners with dismiss (CSRF header added); the toast from `?error=` / `?message=` (auto-hides after 6 s); Supervisor Overview (the overdue-request sweep runs first, then company-wide pending counts); Team Activity table (10 latest approved leave / OUTSTATION or SUPPORT activity reports).
- Differences from Java: typed text is escaped (Java only replaced `<` and `>` in the toast); the AI review button sends the CSRF header on refresh.
- Not checked: the page in a browser.

| ID | Issue (ported as is) |
| --- | --- |
| B54 | The HR "Upload Payslip / EA Form" and "Active Employees" section is inside HTML comments in the JSP, so nobody sees it. It is not rendered and the employee list is not queried |
| B55 | The AI Personal Performance Review calls `/api/ai-analytics?mode=self`, which belongs to module 18. Until then the button shows "Could not generate performance review: …". **Resolved in module 18** |
| B56 | The absence list is company-wide (not limited to the team) and its type join only knows AL, MC, EL, UL and HL, so approved leave stored as MEDICAL or UNPAID_LEAVE never appears |
| B57 | The supervisor counts are company-wide and count a Supervisor's own pending items; the "Supervisor" check is by role name only |
| B58 | The dashboard does not check onboarding (Java does not either) |

### Module 11 result — Team (converted)

- Replaces `TeamController`, `TeamDAO`, the team methods of `AttendanceDAO` and `web/team.jsp`. Files: `TeamController`, `TeamService`, `resources/views/team/index.blade.php`, `tests/Feature/TeamModuleTest.php`. Route `GET /team` (name `team.index`), signed-in staff or admin portal.
- Access (same as the servlet): role CEO / Boss / CEO/Boss / Boss/Supervisor, HOD / Supervisor or role_id 2, or any admin portal session. Anyone else goes to the dashboard with "Access denied. Supervisor or Management role required."
- Scope: HOD sees active users whose `manager_id` is theirs; CEO and admins see every active user except the CEO tier (those role names, or role_id 4). KPI counts, Who's In Today, the five tabs (Members, Leaves, Claims, Activities, Attendance), filters and PDF export all ported; the Approve button on a pending time correction posts to the attendance module and returns to `/team?tab=attendance`; superadmins get the Amend button and modal.
- Differences from Java: names and text are escaped (Java printed several raw); the View Details buttons pass their values as JSON so a name with a quote cannot break the page script; the AI refresh request sends the CSRF header.
- Not checked: the page in a browser, PDF export, the AI panel (needs module 18).

| ID | Issue (ported as is) |
| --- | --- |
| B59 | Any admin portal session, including an HR admin, gets the organisation-wide view and counts as a superadmin for the page (the servlet sets `isSuperAdmin = adminSession != null`) |
| B60 | The HR role is not on the access list: an HR staff member without another qualifying role cannot open Team |
| B61 | Who's In Today joins leave and activity rows without de-duplicating, so a person with two matching rows shows twice |
| B62 | The CEO scope hides anyone whose role is NULL (`NOT IN` on a NULL role name) |
| B63 | The AI panel calls `/api/ai-analytics?target_user_id=…` (module 18); until then it shows "Could not load AI Insights". **Resolved in module 18** |

### Module 12 result — Admin Console (converted)

- Replaces `AdminDashboardController`, `ToggleUserStatusServlet`, `StaffByDeptController`, the totals/employee/status/role part of `AdminDAO`, and the pages `admin/dashboard.jsp`, `admin/user-management.jsp` (`user-management.jsp` only forwarded). Files: `Admin\DashboardController`, `Admin\UserController`, `Api\StaffByDeptController`, `AdminService`, views `admin/dashboard` and `admin/user-management`, `tests/Feature/AdminConsoleTest.php` (the temporary admin placeholder page is gone).
- Routes: `GET /admin/dashboard` (`admin.dashboard`); the Java POST `/admin/dashboard` with `action` still works (`admin.dashboard.legacy`) and each action also has its own route (`admin.users.status`, `admin.users.role`, `admin.dashboard.ceo.approve`, `admin.dashboard.ceo.reject`); `GET /admin/user-management.jsp` and `/user-management.jsp`; `POST /ToggleUserStatusServlet` (also `/admin/toggle-user-status`, `/admin/toggleUserStatus`, `/ToggleUserStatus`); `GET /api/staffByDept` and `/api/admin/staffByDept` (JSON keys as Java: `id`, `name`, `departmentId`, `department`).
- Rules kept: status and role changes Superadmin only (403 with the Java text otherwise); CEO approve/reject HR Admin only; CEO queue shown to HR Admin only; activating or promoting a head of department makes them manager of that department's active staff (and the CEO their manager) in one transaction; the toggle accepts `userId`/`id` and `status`/`account_status`/`action`; the Java messages and redirects.
- Fixes asked for in the security rule: S22 and S23 above. The user-management page stays open to any signed-in staff (P5, not changed).
- Not checked: the pages in a browser; payslip upload from the dashboard modal (module 13 provides `/UploadPayslips`).

| ID | Issue (ported as is) |
| --- | --- |
| B64 | **Fixed on request (2026-12-16).** `users.account_status` only holds `ENABLED`/`DISABLED`, but the dashboard and the toggle wrote `ACTIVE`, `INACTIVE`, `SUSPENDED`, so every change failed. Now Activate stores `ENABLED`; Deactivate and Suspend both store `DISABLED` (Suspend is therefore the same as Deactivate). The pages read `ENABLED`/`DISABLED`, the Suspend button is hidden on a disabled account, and success messages name the stored value. The table is unchanged |
| B65 | With B64 fixed, the Active and Disabled counts work. "Pending Activations" / pending counts stay 0: no stored value means "pending". **Fixed 2026-12-21** with the registration approval |
| B66 | The CEO approve/reject actions exist on the dashboard POST but the page has no button for them (the CEO queue is handled on the Approvals page) |
| B67 | Any admin portal login, including an HR admin, is accepted by the user-management page; its "Superadmin" label comes from the session role only |
### Module 13 result — Payroll (converted)

- Replaces `PayrollController`, `UploadPayslipController`, `PayrollDAO`, `PayslipDAO`, `model/PayrollDocument`, `payroll.jsp`, `admin/upload_payslips.jsp` (`upload_payslips.jsp` only redirected). Files: `PayrollController`, `Admin\PayslipController`, `PayrollService`, `PayrollDocument`, views `payroll/index` and `admin/upload-payslips`, `tests/Feature/PayrollModuleTest.php`. `payroll.js` and `payroll.css` were already identical in `public/assets`.
- Routes: `GET /Payroll` (`payroll.index`; also `/PayrollController`, `/my-payroll`, `/my_payroll`, `/payroll.jsp`); `GET`/`POST /UploadPayslips` (`admin.payslips.index`/`.store`; also `/UploadPayslipController`, `/admin/upload-payslips`). Form posts only, no JSON.
- Rules kept: who may open and upload (P9); superadmin read-only; field names (including the dashboard modal's); file name `empId_TYPE_Month_Year.ext` under `Payroll/`; one row per employee, type, month and year; 25 MB per file; up to 12 payslips for the chosen year plus all EA forms; Java messages and redirects.
- Not checked: the pages in a browser.
- Go-live: PHP needs `upload_max_filesize` of at least 25M, `post_max_size` of at least 150M, and `max_file_uploads` at least the number of files in one bulk batch (the default 20 silently drops the rest). The development machine had 2M / 8M / 20; **raised on 2026-12-16** (see upload limits below). The `payslips` view is defined for `root@localhost` and may not import on shared hosting; the page then reads the table directly, as Java does.

| ID | Issue (ported as is) |
| --- | --- |
| B68 | The month box is only greyed out for an EA form, so a month is still sent and stored. A second EA form for the same year under another month adds a second entry instead of replacing. **Fixed 2026-12-21** |
| B69 | The upload page defaults are fixed: year 2026, month August (bulk) and October (single) |
| B70 | The server accepts any file type; only the browser asks for PDF |
| B71 | A staff user (not an admin login) who opens the upload page gets the admin sidebar with the Superadmin menu, which has no Upload Payslips link |
| B72 | An upload for an employee id that does not exist stores the file but no record. **Fixed 2026-12-21** |
| B73 | The department filter on the upload page is a fixed list, not the departments table |

### Module 14 result — HR Directory & Documents (converted)

- Replaces `HrDirectoryController`, `HrDirectoryDAO`, `DocumentViewController`, `hr_directory.jsp`. Files: `HrDirectoryController`, `DocumentViewController`, `HrDirectoryService`, views `hr/directory`, `hr/profile-pdf`, `hr/document-missing`, `tests/Feature/HrDirectoryTest.php`. The layout gained an `afterMain` slot for the page footer. New package: `barryvdh/laravel-dompdf`.
- Routes: `GET /HrDirectory` (`hr.directory`; also `/HrDirectoryController`, `/EmployeeDirectory`, `/EmployeeDirectoryController`, `/hr_directory.jsp`; the old `?action=` addresses still work), `/HrDirectory/profile` (`hr.directory.profile`), `/HrDirectory/pdf` (`hr.directory.pdf`), `/hr/documents/view` (`hr.documents.view`).
- JSON keys stay as Java (camelCase), so the page script is unchanged apart from the addresses. Financial numbers are shown decrypted.
- Access: changed on request (see "Logic changed on request"). The admin portal login alone cannot open these pages, as in Java.
- The page's PDF button builds the PDF in the browser (jsPDF, unchanged). The server export is reachable only by address; its layout differs from the iText one.
- Not checked: the pages and PDFs in a browser.

| ID | Issue (ported as is) |
| --- | --- |
| B74 | A staff account with the Superadmin role may open the directory but has no menu link to it |
| B75 | The page loads jsPDF from a public CDN, so the browser export needs internet access |

### Module 15 result — Calendar (converted)

- Replaces `CalendarController`, `CalendarDAO`, `model/CalendarEntry`, `tv_calendar.jsp` (`calendar.jsp` and `global_calendar.jsp` included it). Files: `CalendarController`, `CalendarService`, view `calendar/index`, `tests/Feature/CalendarModuleTest.php`. `getApprovedEntriesForMonth` had no caller and was not ported.
- Routes: `GET /calendar` (`calendar.index`; also `/tv`, `/tv_calendar`, `/CalendarController`, `/index.jsp`, the three `.jsp` names), `GET /api/calendar/absences?date=` (`calendar.absences`; `/calendar?date=` still works). `/` now goes to the calendar, as Java's welcome page did.
- No login, as before (P8). JSON keys are as in Java (camelCase).
- Holidays come from the shared `HolidayService` (cached one day; built-in list and `public_holidays` when Google cannot be reached).
- Not checked: the page in a browser.

| ID | Issue (ported as is) |
| --- | --- |
| B76 | Every load of the public page reads the whole history of leave, activities and mileage claims, and the page reloads every minute. It will slow down as data grows |

### Module 16 result — Scheduled Jobs (converted)

- Replaces `util/ReminderScheduler` and `util/CashAdvanceScheduler`. Files: `ApprovalReminderService`, `CashAdvanceService`, commands `hrms:medical-leave-checks` (hourly), `hrms:leave-reminders` (08:00), `hrms:cash-advance-checks` (08:15), schedule in `routes/console.php`, `tests/Feature/ScheduledJobsTest.php`. `LeaveSweepService` gained `medicalLeaveChecks()`; since 22 Dec 2026 its `run()` (page loads) also calls `CashAdvanceService::run()`, while the commands still call `medicalLeaveChecks()` only. `service/ReminderService` runs on page views, not on a timer (done in module 3).
- Safe to run twice: each row is claimed before anything is sent; approval reminders go once per request per day.
- Not ported: the run at application start-up, and the `CREATE TABLE IF NOT EXISTS audit_logs`.
- **Go-live:** add one cron entry, `* * * * * cd /path/to/hrms-laravel && php artisan schedule:run >> /dev/null 2>&1`, and set `APP_URL` (e-mail links) and the mail settings. If the host cannot run cron every minute, schedule the three commands directly at their times.
- **Do not enable the cron while the Java app is still in use:** each app has its own database, so staff would get two sets of reminders and warnings, and the two would convert or flag records independently.
- Not run against the development database (the commands change data and send e-mail).

| ID | Issue (ported as is) |
| --- | --- |
| B77 | A cash advance that was never approved (still pending) also gets the missing-receipt warnings and can be flagged INCOMPLETE. **Fixed 2026-12-21** |
| B78 | The "Finance" transfer alert is sent to the HR address |
| B79 | Approval reminders match exactly 3 days before (or 7 days after), so a day when cron does not run is never made up |
| B80 | The 08:00 job already runs the cash-advance checks; the 08:15 job repeats them |

### Module 17 result — Reports (converted)

Converted 2026-12-16. Replaces `controller/admin/SuperadminHistoryController` and `web/superadmin_history.jsp`.

- Files: `ReportService`, `Admin\HistoryController`, view `admin/history`, `tests/Feature/HistoryModuleTest.php`. `created_at` added to the admin claims query (the page falls back to it when a claim has no purchase date).
- URLs: `/superadmin/history` (`admin.history`), `/admin/history`, `/SuperadminHistory` and the two old `.jsp` addresses.
- Access: Superadmin only, as in Java.
- Filters and the PDF export run in the browser, as in Java. No AJAX, so no JSON keys.
- Opening the page expires overdue pending leave and activity reports, as in Java.
- Limits kept: 2000 activity reports, 5000 attendance logs; leave and claims have no limit.
- The browser tab title is the admin layout's ("Global History & Master Reports — Glosev HRMS"), slightly different from the JSP's.

| ID | Issue (ported as is) |
| --- | --- |
| B81 | The controller works out a date range and reads `statusFilter`, but neither is used: the page filters in the browser and the status box never preselects from the address |
| B82 | The page's four tables are sent whole, so it will slow down as records grow |
| B83 | The PDF shades any cell containing "late" red, including ordinary words such as "Chocolate" in a remark |

### Module 18 result — KPI / Performance & AI Insights (converted)

Converted 2026-12-16. Replaces `controller/admin/AdminPerformanceController`, `controller/AIInsightsController`, `service/GeminiAnalyticsService`, `service/AnalyticsMetrics`, `model/CachedAIInsight` and `web/admin/performance_dashboard.jsp`. `AnalyticsController` was an empty stub.

- Files: `PerformanceService`, `AnalyticsMetrics`, `AiDataset`, `AiReview`, `AiInsightService`, `Admin\PerformanceController`, `AiInsightController`, view `admin/performance`, tests `Unit/AnalyticsMetricsTest` and `Feature/PerformanceAndAiTest`. `ConflictDetectionService` now reads the cached AI conflicts.
- URLs: `/admin/performance`, `/api/admin/performance`, `/api/ai-analytics` (GET; POST forces a refresh) and the three Java aliases.
- JSON keys are the same as Java's, so no JavaScript changed.
- The Gemini key comes from `GEMINI_API_KEY` in `.env`. The call needs `curl.cainfo` set in `php.ini`.
- Results are cached until the end of the day in the file cache. They contain names and amounts and are not encrypted.
- On an unexpected error the AI endpoint now answers 503 (see B13). A Gemini failure still gives the local analysis.

| ID | Issue (ported as is) |
| --- | --- |
| B84 | The quarterly weekly view has 13 buckets, so data on day 92 of a quarter is left out |
| B85 | Leave days are shown as whole numbers, so half days are rounded |
| B86 | An admin-portal login with no staff account is analysed in "self" mode under its `super_admins` id, which can match an unrelated employee in `users`. **Fixed 2026-12-21** |
| B87 | The personal-data check scans the whole request, so a staff name that is also an ordinary word in the prompt stops the Gemini call (the local analysis is shown) |

The medical-claim difference between the chart and the table is B7.

### Module 19 result — Manage Leave and leave balances (converted)

Converted 2026-12-16 from the Java branch `feature/el-to-ul-split` (your choice; it contains `fix/leave-balance-service`, `feature/manage-leave` and `feature/staff-leave-quota`). No migrations; `hrms_db_laravel` already has the columns and table of both DB patches.

Replaces `service/LeaveBalanceService`, `service/EmergencyLeaveSplit`, `service/HolidayManagementService`, `dao/StaffQuotaDAO`, `controller/admin/ManageLeaveController`, `controller/admin/LeaveBalanceAdminController`, `web/admin/manage_leave.jsp`, `web/admin/components/staff_quota.jsp` and the branch changes to the leave, approval, dashboard and holiday code.

- Files: services `LeaveBalanceService`, `Balance`, `EmergencyLeaveSplit`, `LeaveSplit`, `HolidayManagementService`; exceptions `LeaveRuleException`, `InsufficientBalanceException`; `Admin\ManageLeaveController`, `Admin\LeaveBalanceController`; command `hrms:leave-balance-maintenance` (daily 08:00); views `admin/manage-leave`, `admin/partials/staff-quota`, `admin/leave-balance`; test `LeaveBalanceTest`.
- URLs: `/admin/manage-leave` (Superadmin), `/admin/leave-balance` (Superadmin and HR Admin), `/leave/el-preview`. The leave and approval pages keep their JSON keys.

Rules ported:

- Allocations AL 18 (plus up to 3 carried), MC 14, EL 3, HL 40, UL 90.
- Used days are always recalculated from approved, completed and pending-cancellation requests.
- AL and MC requests larger than the remaining balance are refused on submit, edit and approval.
- Emergency leave over the balance: the extra days become Unpaid Leave after the employee confirms. With no EL balance the whole request is Unpaid Leave. The Unpaid part waits for approval.
- Carry-forward daily/1 January; Superadmin quota changes (add, deduct, correct) with history; holiday add/edit/delete/remove/restore with a preview and confirmed recalculation of affected leave.

This replaces the earlier B5 rule (block when the balance is 0) and settles B10 (AL is 18 everywhere).

Before using on real data:

- **Carry-forward overwrites allocations.** Its first run in a year sets everyone's AL to 18 + carried + recorded adjustments; any other hand-edited value is lost. In `hrms_db_laravel` all AL rows are already 18.
- Three 2026 EL rows in `hrms_db_laravel` show more used than allocated. The branch has a data script for this (`DB Patch/split_over_limit_el_to_ul.sql`, also `restore_al_allocation_to_18.sql`). **Neither was run.**
- The production database needs `DB Patch/alter_public_holidays_manage_leave.sql` and `create_leave_balance_adjustments.sql`, run by you.

| ID | Issue (ported as is) |
| --- | --- |
| B88 | Requests waiting for approval do not reserve AL or MC balance, so several can be submitted against the same days; approval then refuses the ones that no longer fit. **Fixed 2026-12-21** |
| B89 | An admin amending approved leave is not checked against the AL or MC balance. **Fixed 2026-12-21** |

## Logic changed on request

On 2026-12-15 you asked me to fix questionable logic in the converted modules. Permission and approval rules (P1–P8) were not touched. Changes to unconverted modules wait for their module.

| # | Before (Java, and the first Laravel port) | After |
| --- | --- | --- |
| B4, B19 | The 90-day unpaid-leave limit counted `PENDING`, `PENDING_VERIFICATION`, `INCOMPLETE`, `APPROVED` only, and only type `UL`, so leave dropped out once it finished and old `UNPAID_LEAVE` rows were ignored | Also counts `COMPLETED` and `UNPAID_LEAVE`; leave converted from MC after 48 hours counts too |
| B26 | Editing a pending request skipped the 3-day notice, the unpaid limit and the Hajj rules, and accepted any type | Same checks as a new application (the request being edited is not counted against itself); unknown type gives "Invalid leave type selected." |
| B27 | Emergency leave was charged to the balance of the year of the submission date, and cancelling returned it to the year of the start date | Charged to the year the leave starts in, creating that year's default balances if missing |
| B15 | An edited MC slip was saved as a bare file name | Saved as `Leave/<name>`, like every other slip |
| B30 | The upload dialog sent type `MEDICAL` to the cash-advance branch | `MEDICAL` is treated as leave, in the server and in the dialog |
| B28 | Hajj card always "40 / 40 days"; MC card said "Auto-approved. Upload MC slip after." | Hajj card shows remaining / total from the balance; MC card says "Upload your MC slip within 48 hours." |
| B29 | Note under the slip field said the leave becomes Unpaid Leave after 48 hours | Says Annual Leave, or Unpaid Leave if Annual Leave is used up |
| B5 | AL, MC and EL could be applied for with no balance left. **Superseded by module 19** | Refused when the balance for the start year is 0 or less: "You have no Annual Leave (AL) balance left for 2027, so this application cannot be submitted." (also Medical, Emergency). Unpaid and Hajj leave are unaffected. Edits are held to it too. Note: requests still waiting for approval do not reduce the balance, so several can be submitted while the balance is above 0 |
| B20 | No manager and no department supervisor: e-mail went to a role 4 or 3 user, then any super admin | Goes to all HR Admins in `super_admins` (the people who approve CEO requests), then the Superadmins (until 28 Dec 2026: `hr@glosev.com`) |
| B23 | A second statutory request could be sent while one was pending; bank requests were already limited to one | Both refused with a notice to cancel first; "Cancel Request" button on the pending notice deletes the user's own pending request (the tables have no cancelled status) and the "Update Statutory Details" button is disabled while pending |
| B22 | Onboarding: 10–14 digits in the browser only; profile bank change: 7–17 digits on the server | Bank account number must be 10–16 digits, checked in the browser and on the server in both places (onboarding now answers "Invalid format: Account number must contain only numbers (10-16 digits).") |
| P10 | A Supervisor or HOD could get the AI review of any employee by typing the employee's ID | Only their direct reports; others are refused |
| B24 | The pages said financial data is encrypted; it was stored as plain text | Bank account, KWSP, SOCSO and tax numbers are stored encrypted (see below) |
| B13 | When the AI analysis failed unexpectedly (including a database error), it showed invented scores | An error message is shown instead. When only Gemini fails, the local analysis is shown, as before |

**Not changed, because the fix would alter a rule or needs your decision:** B3 (e-mail links to `/approvals`, module 8), B6 and B17 (approval flow, module 8), B31.
## Rules changed on 16 December 2026

Your instructions of 2026-12-16. These change who can do what, on purpose.

| # | Before | After |
| --- | --- | --- |
| P1 | Payouts open to any admin login, Finance, and roles 1, 2, 3 (any staff) | **Finance department staff only** (department id 2 or name "Finance"). There is no Finance role in `roles`, so "Finance role" was taken as the Finance department; today that is `finance@glosev.com` only. Admin logins (HR Admin, Superadmin) and a Superadmin signed in through the staff login are refused: "Access denied. Finance Payouts is only available to the Finance department." (staff go back to the dashboard, admins to the admin dashboard, JSON callers get 403). The sidebar link shows for Finance only |
| N2 | `processed_by` could hold an admin id or 1 | Always the Finance staff member |
| P3, B9, B16, B46 | Any approver could decide any id, including their own; a missing type tried every table; the CEO queue was empty; HR Admin could decide any id as "CEO" | Only the applicant's own supervisor (`users.manager_id`) may approve or reject leave, claims and activities. Nobody may decide their own application ("You cannot approve or reject your own application."); another manager is refused ("You can only approve or reject applications of staff who report to you."). An applicant with no manager or a CEO-tier role (CEO-level) is decided by HR: HR Admin, or a staff member with the HR role, never themselves. A missing type is refused. The CEO now sees and decides their direct reports. Bulk actions skip refused rows; if none succeed: "None of the selected requests can be decided by you. Only the applicant's own supervisor can approve them." |
| P4 | Any signed-in user could approve an attendance correction | **Superadmin only:** an admin-portal Superadmin or a staff user with the Superadmin role. HR Admin and supervisors are refused ("Only Superadmin can approve attendance corrections." / "Only Superadmin can approve or reject attendance corrections."). Team shows "Awaiting Superadmin"; admin approvals show "Superadmin only". Staff are told "Time correction request submitted for Superadmin review." |
| N1, S16 | Activity submit, claim receipt upload and payout could show internal error text; an over-limit upload showed PHP's "413" page | Plain messages in the page's usual error popup ("Activity report was not submitted. Please try again.", "Receipt was not uploaded. Please try again.", "Payout was not processed. …", "Invalid period selected.", "invalid record ID."); details go to the log. A request over PHP's size limit returns to the page with "Upload failed: the file is too large. Maximum 10 MB per file (25 MB for payslips and payout slips)." |

Not changed: Emergency Leave within the balance is still approved automatically (module 19 branch rule). Finance staff processing their own claims is the company's workflow, not a bug (B52). "Finance role" = Finance department, confirmed.

**Upload limits (2026-12-16).** The app's own limits are unchanged: 10 MB per file for onboarding IC/CV, MC slips, claim receipts and activity attachments; 25 MB for payout slips and payslips. PHP was raised to fit them:

| Setting | Was | Now | Why |
| --- | --- | --- | --- |
| `upload_max_filesize` | 2M | 25M | The largest single file (payout slip, payslip) |
| `post_max_size` | 8M | 256M | A bulk payslip upload sends one file per employee in one request |
| `max_file_uploads` | 20 | 100 | Above 20, PHP silently drops the rest of a bulk payslip batch |
| `memory_limit` | 128M | 512M | Encrypting one 25 MB file peaks at about 144 MB |
| `max_input_time` | -1 locally (no limit), usually 60 on hosts | unchanged locally; 300 in `.user.ini` | Large bulk uploads on a slow connection |

Set in `C:\Users\User\.config\herd-lite\bin\php.ini` (backup `php.ini.bak-2026-12-16`); restart `php artisan serve`. For the host: `hrms-laravel/public/.user.ini` has the same values (shared hosting with PHP-FPM reads it; some hosts use a control-panel "PHP settings" page instead). The web server's own body limit (nginx `client_max_body_size`, Apache `LimitRequestBody`) must allow 256 MB too. `curl.cainfo` is still empty locally (Google holidays and Gemini fail over HTTPS).

Checked: `tests/Feature/ApproverRuleTest.php` and updated module tests; 201 tests pass; the browser checklist was run as HTTP requests (`ChecklistRunTest`, no failures). Not checked in a real browser.

**Display change (2026-12-16, your request):** conflict alerts no longer appear in the list rows of the approval pages (supervisor and admin); they show inside View Details only. Java shows them in the rows too.

**No two leave requests for the same day (2026-12-16, your request):** a new application or an edit is refused when the employee already has leave on any of the dates (every status except rejected, cancelled and expired; any leave type). Java has no such check. Admin amendment of approved leave is held to the same rule (your decision).

## Rules changed on 21 December 2026

Your remarks in `OPEN_BUGS_AND_FIX_PLAN.md`, Waves 1 and 2. These change who can do what, or what is accepted, on purpose. P7 and P8 stay as they are (accepted by the stakeholder).

| # | Before | After |
| --- | --- | --- |
| P5 | Any signed-in staff could open the user list | Admin portal logins only. Staff go back to the dashboard: "Access denied. This page is for administrators only." |
| P6 | Any signed-in user could open any uploaded file by its address | `FileAccessService` checks the folder and the record that points to the file. **Payslips:** the employee and HR Admin. **Claim receipts:** the claimant, the person who decides the claim, Superadmin, and Finance once it is awaiting payout or paid. **MC slips and activity files:** the applicant, the person who decides, Superadmin. **Payout slips:** Finance and the paid employee. **IC / CV:** unchanged (2026-12-16). **Media:** any signed-in user. A file no record points to is refused. Personal files are no longer kept in the browser cache. The Team page leaves out links the viewer may not open |
| P9 | HR department, roles 3 and 4 and HR Admin could upload payslips | HR Admin in the admin portal only; Superadmin still sees the page read-only |
| P10 | Performance page: HR department, roles 3 and 4, admins | HR Admin, Superadmin, CEO, and HOD. An HOD sees direct reports only, as on the Team page. New sidebar link "Performance Summary" for HOD and CEO. The staff-by-department list follows the same rule. **Changed 28 Dec 2026: admins only**, see "Team: ranking chart, and Performance Summary for admins only" |
| B7 | Claims awaiting payout did not count against RM 300 | They count, in the limit and in the chart |
| B8 | An advance waiting for approval took a receipt and skipped the approval | "Receipt can only be uploaded after the cash advance has been approved." |
| B37 | Editing changed the amount but not the lines | The edit dialog edits purchase items and tolls, and the server calculates the total. A claim cannot be changed *into* Mileage (it has no route). Changing away from Purchase or Mileage removes the lines. An advance edits its date of use, which must be in the future |
| B38 | A claim could be sent without a receipt | Required on the server for every type except Mileage, Accommodation and Cash Advance. If the file cannot be saved, the claim is not saved either |
| B43 | An approved advance could still be rejected, or approved again without a receipt | The row is locked; only `PENDING`, `PENDING_SV` and `PENDING_VERIFICATION` can be decided |
| B51 | A stale page paid whatever the database held | The page sends the total it showed; when it differs nothing is paid and the page asks for a reload |
| B68 | An EA form was stored under a month | Always stored as "Annual"; a new upload replaces the one of that year |
| B72 | A payslip for an unknown employee stored a file with no record | "Invalid recipient employee selected."; nothing is stored |
| B77 | Advances that were never approved got receipt warnings and a penalty | Approved advances only |
| B86 | An admin login was analysed under an unrelated employee's ID | "Self-analysis needs a staff account. Please select an employee instead." |
| B88 | Pending AL/MC requests held no balance | Pending days are taken off when a request is submitted or edited. The message says how many days await approval |
| B89 | An admin amendment ignored the AL/MC balance | Refused when it does not fit, unless "Allow over balance" is ticked; that is written to `audit_logs` (`AMEND_OVER_BALANCE`). Shortening leave is never refused |
| B96 (22 Dec) | A purchase item amount box started with `0.00` in it (Java too). Typing after clicking in joined onto the zeros: 4.50 became 0.0045 or 4500.00 | The box starts empty with a grey `0.00` placeholder, on the claim form and for a new line in the Edit claim window. Saved amounts still show as before |
| B97 (22 Dec) | A meal, purchase or medical claim without a receipt was blocked by the browser with no message (Java too; the hidden file box cannot show the browser bubble) | "A receipt is required for this type of claim. Please attach a PDF, PNG, or JPG file." shows in red under the upload box, which gets a red border and scrolls into view. It goes away once a file is chosen. The server check (B38) is unchanged |

**Conversion bug found and fixed:** the claim form sent all toll and item rows under one name (`tollName`, `itemAmount`, …). Java reads every value; PHP keeps only the last. From the browser, every Purchase claim was refused and Mileage claims lost their tolls. The names now end in `[]`. The earlier tests posted lists directly, so they did not notice.

**Not changed:** an HR Admin or Superadmin can still amend the amount of an approved claim by hand; that is an audited override.

New files: `app/Services/FileAccessService.php` (replaces the login-only check of `FileServlet.java`), `app/Exceptions/PayoutTotalChangedException.php`, `tests/Feature/FileOwnershipTest.php`. No database change.

Checked: 223 automated tests pass. The claim edit dialog was also run in Chrome on a saved copy of the page. The other changed pages were not opened in a real browser.

## Encrypted financial data

Approved by you on 2026-12-15, **including changing these columns to `TEXT` in `hrms_db_laravel`** (an exception to "no changes to existing tables"; the data is unchanged apart from being encrypted).

- What: `users` (`account_number`, `kwsp_number`, `socso_number`, `tax_number`), `bank_change_requests.account_number`, `statutory_change_requests` (`kwsp_number`, `socso_number`, `tax_number`).
- How: Laravel's `encrypted` cast on those models (AES-256 with `APP_KEY`); each stored value is about 200 characters. A shorter format would still not fit the old `varchar(30)`, so the standard one was used.
- `php artisan hrms:encrypt-financial-data` widens the columns and encrypts the existing values. It is safe to run again, supports `--dry-run`, writes a plain-text backup to `storage/app/private/backups/` (delete it after checking) and prints counts only. **Run on 2026-12-15 against `hrms_db_laravel`: 33 values encrypted.**
- **Go-live:** run the same command once on the production Laravel database after it is loaded. Keep a copy of `APP_KEY` somewhere safe (not in the repository). Losing it makes these numbers unreadable. To change the key later, put the old one in `APP_PREVIOUS_KEYS`.
- **Rules for later modules:** read and write these columns only through the models (`User`, `BankChangeRequest`, `StatutoryChangeRequest`), never in SQL text or `User::where()->update()`. Copying a value from a request to the user in SQL (module 8 approvals) is fine, as both use the same key. Reports, the HR directory and payroll (modules 8–14) must show the decrypted value.
- The Java app cannot read the encrypted values: do not point it at this database.
- **Not encrypted:** uploaded files (IC, CV, payslips, receipts) and the free-text `bank_details` column. Say if you want files encrypted too.

## Uploaded files

Approved: store in `storage/app/private/uploads/` with the same sub-folders (`Claim`, `Employees`, `Leave`, `Payout`, `Payroll`) and file names. No `storage:link`. The 46 files are copied and the route is in place.

- `FileController` serves them behind `auth:web,admin`. **Login is the only check.** No per-user or per-role restriction, so anyone logged in who can open a file today still can. Signed-out visitors no longer can.
- Keep every `FileServlet` path working, in each casing it maps: `/uploads/`, `/upload/`, `/Upload/`, `/Employees/`, `/Payout/`, `/claim/Payout/`, `/claims/Upload/` and so on. Reproduce its `claim/`, `claims/`, `uploads/` prefix stripping and its search of the sub-folders. Reject paths that leave the uploads folder.
- `/hr/documents/view` keeps its own existing role check.
- Login page images (`/Upload/Media/...`) are needed before login: copy them to `public/Upload/Media/`.
- Stored paths stay as they are (`Claim/x.jpg`, `/Upload/Employees/10008/CV_document.pdf`); the database is not changed.
- Set `'serve' => false` on the `local` disk in `config/filesystems.php`.
- 46 files in `hrms-java/HRMS/Upload/`. All paths in the data resolve except `Payroll/10004_PAYSLIP_December_2025.pdf`, which is missing. Copy, never move. They are git-ignored, so copy them to the host separately.
- Activity attachments are saved inside the Java web app (`uploads/activities/<userId>/`), not in `Upload/`. Checked in module 6: the activity page itself never shows the link; the approvals and team pages do (`supervisor_approvals.jsp`, `team.jsp`) and Tomcat serves it with no login. In Laravel the files are in the private uploads folder (`activities/<userId>/`), encrypted, and open only through the logged-in file route with the same `uploads/activities/...` value in `document_url`. Modules 8 and 12 must link them as `/uploads/activities/<userId>/<name>`.

## Security fixes

All are **planned**; update the status as each module is converted. None may change what a user can do or see. **If one turns out to, stop and ask first.**

| # | Severity | Issue in Java | Fix in Laravel | Module | Status |
| --- | --- | --- | --- | --- | --- |
| S4, S14 | High | Uploads have no server-side type check, so an uploaded HTML or script file could run in another user's browser | Reject nothing. Store outside `public/` (nothing can execute), send `X-Content-Type-Options: nosniff`, show PDF and images inline, download every other type | 1, 3, 6, 7, 13 | Done (files served safely; uploads stored outside `public/`) |
| S5 | Critical | Uploads are served with no login | Login required (see Uploaded files) | 1 | Done |
| S6 | High | Admin `super_admins.id` is used as `users.id` | Never treat an admin id as a staff id. Columns that reference `users` get NULL for admin actions. Compare each admin screen with Java | 4, 8, 9, 11 | Mostly done; payout `processed_by` fixed 2026-12-16 (N2); open: AI self review (B86) |
| S7 | High | Mileage and purchase totals are trusted from the browser | On submit, recalculate from the submitted leg distances and items with the same formula and rounding as `claim.js`. The edit form is unchanged | 7 | **Done (module 7):** a new claim's total is checked on the server. The edit form is unchanged |
| S8 | High | A crafted request can replay onboarding and change bank details | Refuse the POST when `is_onboarded = 1`. The page already redirects such users, so nothing visible changes | 3 | Done |
| S9 | High | `StaffByDept` API and working-days endpoint need no login | Require login. Only signed-in pages call them. The public calendar is unchanged | 5, 12 | Done |
| S10 | High | Unsalted SHA-256; no rate limit; non-secure activation codes | bcrypt with re-hash on login; `random_int` codes; 5 wrong tries block login for one minute. Since 26 December 2026 an authenticator app replaces the activation code | 1 | Done |
| S11 | High | No CSRF protection; some state changes use GET | `@csrf` / `X-CSRF-TOKEN`; state changes by POST with the same buttons and links; an expired token returns to login | all | Done (every POST form has a token) |
| S12 | Medium | Reflected XSS in attendance messages and DocumentView `type` | Escape output with `{{ }}` | 4, 14 | Done |
| S13 | Medium | Open redirects (`returnUrl`, `redirectUrl`) | Follow internal URLs only; otherwise the default page | 4, 12 | Done |
| S15 | Medium | Session id unchanged at staff login | `session()->regenerate()` (admin login too) | 1 | Done |
| S16 | Medium | Internal error text shown to users | Log it and show a general message; keep the written business messages. `APP_DEBUG=false` in production | all | Done (N1 fixed 2026-12-16, plus an upload over PHP's limit now shows a popup instead of an error page) |
| S17 | Low | Admin logout leaves a superadmin's staff session open | A superadmin signed in through staff login is logged out of both. A separate staff login in the same browser stays, as the Java code intends. Regenerate the session | 1 | Done |
| B2 | Medium | Notification acknowledge works without login and can flag other users' requests | Require login. Staff acknowledge their own, admins any, as today. Bank and statutory rows are flagged only when they belong to the caller (the flags are never read) | 2 | Done |
| S19 | Medium | Names and remarks are put into email HTML unescaped | Escape every user value with `e()` before it goes into the email layout. The plain-text wrapper does it already | 2, then 3–9, 16 | Done |
| S20 | Medium | A crafted request with a blank or lower-case work mode is stored as `OFFICE` without the distance check | Check the distance whenever the stored mode is `OFFICE`. The page always sends one of the three modes | 4 | Done |
| S21 | High | Any admin who opens `/attendance` from the admin portal is treated as "Super Admin" for the session and can amend records | Only a superadmin can amend (**your decision**, 2026-12-15) | 4 | Done |
| S22 | Medium | `/api/staffByDept` lists every active employee (id, name, department) to anyone, with no login | Needs a login (staff or admin). Its only caller is the admin performance page, so nobody who used it loses access | 12 | Done |
| S23 | Medium | The status toggle changed accounts on a plain GET link (cross-site request forgery) and its `returnUrl` could send the browser to any website | POST with the CSRF token only; `returnUrl` must stay on this site. The user-management page already posts | 12 | Done |
| S24 | Medium | Payslip upload had no cross-site request forgery protection, put internal error text in the address bar, and took the file extension as sent | CSRF token required; fixed error messages (details go to the log); only letters and digits kept in the extension. Uploaded files are encrypted (B24) | 13 | Done |
| S25 | High | The document viewer built a file path from the `type` in the address (could leave the employee folder) and wrote it unescaped into the "not found" page (XSS) | Only letters, digits and `_` accepted; files only from inside the uploads folder; output escaped; other file types download | 14 | Done |
| S26 | High | The public calendar put remarks and names into the page script and one day-cell without escaping, so a leave remark could run script in every visitor's browser | Event data is script-safe encoded; the day cell escapes its text | 15 | Done |
| S27 | High | The Superadmin history page wrote names, departments, client names, work modes and statuses into the page without escaping, so text typed by staff could run script in the Superadmin's session | All output escaped | 17 | Done |
| S28 | High | When an admin-portal login called the AI endpoint, Java stored a made-up "Super Admin" staff session, giving that browser staff superadmin access | Not ported: no staff session is created | 18 | Done |
| S29 | Medium | The Gemini key was sent in the address, and the performance API returned database error text | Key sent in a request header; fixed error message, details logged | 18 | Done |

S18 (registration says when an email is already registered): **kept by decision**.

**S0 (Critical, your action):** the keys are real, and the Java repository tracks `dist/HRMS.war`, which contains them with the database password. Rotate them when you can, then update both apps. Laravel keeps them only in `.env`.

SQL: the queries reviewed use `PreparedStatement`, with dynamic parts limited to placeholders and fixed strings. No injection was found.

On 2026-12-16 you chose that only HR and Superadmin may read other staff's records (HR Directory, profile popup, PDF export, IC/CV viewer): the HR role, anyone in the HR department, and Superadmin. Java's server code also allowed every user with the Staff role. The menu link is unchanged.

Also on 2026-12-16: files under `uploads/Employees/<id>/` open only for HR, Superadmin and that employee (in Java, anyone logged in).

## Running both apps

The Java app stays live after go-live, and each app has its **own database** and upload folder (decided). No shared-database precautions are needed. Both would send their own timed reminders: see Module 16.

The two will not stay in step: an account, leave request, claim or file entered in one does not appear in the other. Before go-live, take a fresh copy of the Java database and `Upload/` folder into Laravel. The Java app keeps its security holes for as long as it runs.

## Process risks (not changed)

These are ported exactly as the Java code behaves, by decision. Review them when you like.

| # | Severity | Risk |
| --- | --- | --- |
| P1 (S1) | Critical | **Closed (your decision, 2026-12-16):** Finance department only. In Java any staff member (role 1), Supervisors and admins can view and process payouts; user 10011 has processed their own 8 times. Finance processing their own claims is intended (B52) |
| P2 (S2) | Critical | **Closed for the directory and document viewer (your decision, 2026-12-16):** only HR and Superadmin. In Java any user with the Staff role can read everyone's personal, bank and tax data, IC and CV. The files themselves can still be opened by address, see P6 |
| P3 (S3) | Critical | **Closed (your decision, 2026-12-16):** only the applicant's own supervisor; no self-approval. In Java the approver is not checked against the applicant; the data has 4 self-approvals and approvals outside direct reports |
| P4 (S3) | Critical | **Closed (your decision, 2026-12-16):** Superadmin only (not HR Admin, not supervisors). In Java `approveCorrection` has no role or ownership check |
| P5 (S5) | High | The user-management page lists all employees to any logged-in staff. **Closed 2026-12-21:** admin logins only |
| P6 (S5) | High | Any logged-in user can open any uploaded file if they know or guess its path, including payslips, claim receipts and MC slips. **Closed for `Employees/<id>/` (IC, CV) on your decision, 2026-12-16:** only HR, Superadmin and that employee. **Closed for every folder 2026-12-21:** see "Rules changed on 21 December 2026" |
| P7 (S7) | High | Distance, WFH/Outstation mode (which skips the geofence) and edited claim amounts are self-declared. **Accepted by the stakeholder (2026-12-21), stays as it is.** Edited mileage and purchase totals are now calculated from their lines (B37) |
| P8 (S9) | High | The public calendar shows names, departments and leave types, including medical, without login. **Accepted by the stakeholder (2026-12-21), stays as it is** |
| P9 | High | Payslips and EA forms for any employee can be uploaded (and overwritten) by any staff member in the HR department, anyone with role 3 or 4 (`Boss/Supervisor`), and any admin portal login except a superadmin. **Closed 2026-12-21:** the admin portal's HR Admin only |
| P10 | High | **AI review closed (your decision, 2026-12-16):** Supervisors, HODs and role 2 get direct reports only; Superadmin, admin sessions and the CEO tier (`CEO`, `Boss`, `Boss/Supervisor`), as on the Team page, still see anyone. **Still open:** the performance page is open to anyone in the HR department or with role 3 or 4. **Performance page closed 2026-12-21:** HR Admin, Superadmin, CEO, and HOD for the own team |

### Functional bugs (port faithfully unless decided otherwise)

| # | Bug |
| --- | --- |
| B1 | Registration rejects every email (`\|\|` should be `&&`). **Resolved by decision:** configured domain list |
| B2 | Notification acknowledge works without login and touches unrelated requests with the same id. **To be fixed** (see Security fixes) |
| B3 | Email links to `/approvals` return 404; `reset-password.jsp` does not exist |
| B4 | Unpaid-leave limit ignores `COMPLETED` leave, so it resets as leave ends | **Fixed in Laravel (your request, 2026-12-15):** finished (`COMPLETED`) leave now counts.
| B5 | AL/MC/EL can exceed the balance; balances are read as integers (half days lost) | **Changed (module 19, 2026-12-16):** AL and MC larger than the remaining balance are refused; EL over the balance becomes Unpaid Leave.
| B6 | `PENDING_CANCELLATION` has no screen or code that processes it |
| B7 | Medical claim total ignores `AWAITING_PAYOUT`, so the RM300 limit can be exceeded. Performance time series and summary differ the same way. **Fixed 2026-12-21** |
| B8 | A not-yet-approved advance can skip stage 1 by uploading a receipt; message says "Completed". **Fixed 2026-12-21** |
| B9 | Approve with a missing `type` can act on a different record type with the same id. **Fixed 2026-12-16:** refused |
| B10 | AL default 14 (dashboard, approval path) vs 18 (seeding). **Resolved in module 19:** 18 |
| B11 | Dashboard payslip upload form does nothing |
| B12 | Toggle status writes values not in the `account_status` enum; pending/active counts never match |
| B13 | AI errors return invented compliance and availability scores. **Fixed in Laravel** (module 18) |
| B14 | Attendance amendment approve/reject writes `APPROVED`/`REJECTED`, not in the status enum (fails in strict mode) |
| B15 | Editing a leave or claim attachment stores a path without the `Leave/` or `Claim/` folder. For leave this is ported as it is; the file still opens because the file route searches `Leave/` | **Fixed for leave:** the path now includes `Leave/`.
| B16 | CEO approval lists filter on role name `HOD`. **Confirmed:** there is no such role (role 2 is `Supervisor`), so a user with the CEO role sees nothing to approve. **Fixed 2026-12-16:** the CEO sees and decides their direct reports, like every other manager |
| B17 | Past approved leave is auto-completed, so it can no longer be amended; a late MC verification expires instead of approving |
| B18 | `auth.js` accepts only `@gmail.com` when registering. Fixed together with B1 |
| B19 | The data has `leave_type = 'UNPAID_LEAVE'` (3 rows); the unpaid-leave limit counts only `UL` (`dao/leave/LeaveDAO.java:173`) | **Fixed in Laravel (your request, 2026-12-15):** `UNPAID_LEAVE` rows now count.
| B20 | Code that uses `role_id == 4` for CEO treats `Boss/Supervisor` as CEO and misses the `CEO` role (6), e.g. the recipient fallback in `util/EmailUtility.java:299` | **Changed (your decision):** with no manager and no department supervisor the request goes to the HR Admins.
| B21 | Profile: the "+ Add Asset" popup sends no `action`, so saving answers "Unknown action." and nothing is stored (`profile.jsp:813`). Only the inline form, shown while a user has no assets, works. **Fixed in Laravel** (approved 2026-12-15): the popup saves like the inline form |
| B22 | Account number rules differ: onboarding accepts 10–14 digits in the browser and anything on the server; profile changes require 7–17 digits | **Changed (your decision, 2026-12-15):** 10 to 16 digits everywhere (browser and server, onboarding and profile).
| B23 | A statutory change request can be submitted while another is pending (bank requests are limited to one) | **Changed (your decision):** a second statutory request is refused while one is pending; the user can cancel the pending one (and a bank one) and submit again.
| B24 | The onboarding page says financial information is encrypted at rest; the columns and files are stored unencrypted | **Fixed (your decision):** see "Encrypted financial data".
| B26 | Leave: editing a pending request does not repeat the notice, limit or Hajj checks, and the type can be changed, e.g. to Emergency, without approval or deduction | **Fixed in Laravel (your request, 2026-12-15):** an edit follows the notice, unpaid and Hajj rules of a new application.
| B27 | Leave: Emergency and edited leave for next year is charged to this year's balance when submitted (`YEAR(CURDATE())`), but returned to the start year's balance when cancelled | **Fixed in Laravel (your request, 2026-12-15):** emergency leave is charged to the year it falls in.
| B28 | Leave: the page's Hajj card always shows 40 / 40 days, and the MC card says "Auto-approved" although MC needs approval | **Fixed in Laravel (your request, 2026-12-15):** the Hajj card shows the real balance and the MC card text is corrected.
| B29 | Leave: the MC note under the upload field says Unpaid Leave after 48 hours; the rule converts to Annual Leave first | **Fixed in Laravel (your request, 2026-12-15):** the note now says Annual Leave first.
| B30 | Leave: the upload dialog treats type `MEDICAL` as a cash-advance receipt (`DocumentUploadController.isLeaveType`) | **Fixed in Laravel (your request, 2026-12-15):** `MEDICAL` is treated as leave.
| B31 | Leave: the Java upload dialog disables its button 48 hours after applying, but the server still accepts the file until the conversion has run |
| B32 | Activity: the history tooltip says "Amended by Admin on null" for a report amended without a date (e.g. report #4). Laravel leaves the date out when it is empty |
| B33 | Activity: `getActivityHistory` joins `users` on `amended_by_admin_id`, but that column holds a `super_admins` id, so the amender's name is wrong. The name is never shown on this page; module 8 must use `super_admins` |
| B34 | Activity: nothing stops an end time before the start time or a report dated years away; ported as is |
| B35 | Claims: the "incomplete cash advance" banner looks for the status `APPROVED_INCOMPLETE`, which no claim has, so it never shows. Ported as is |
| B36 | Claims: the page loads only the 10 newest claims and has no page links, so older claims cannot be seen (`?page=2` works if typed). Ported as is |
| B37 | Claims: editing changes the type and amount freely but never the tolls, purchase items or proposed date, so a mileage or purchase claim can end up with a total that differs from its lines. Ported as is. **Fixed 2026-12-21** |
| B38 | Claims: nothing on the server requires a receipt (only the browser does), so claims without receipts can be submitted. Ported as is. **Fixed 2026-12-21** |
| B39 | Claims: the receipt dialogs say "max 5 MB" but the limit is 10 MB. Ported as is |
| B40 | Claims: a receipt upload sends no notice or e-mail to the approver (Java sends none) |
| B41 | Approvals: after a rejection the page says "Leave request approved successfully." (Java compares the action with "rejected" but the form sends "Reject"). Ported as is |
| B42 | Approvals: approving or rejecting an activity writes the approver's user id into `amended_by_admin_id`, so every decided activity shows as "amended by admin" in the staff history (and B33 looks the name up in the wrong table). Ported as is |
| B43 | Approvals: claims have no expiry check and the claim update is not in a transaction; any claim in `PENDING`, `PENDING_SV`, `APPROVED`, `INCOMPLETE` or `PENDING_VERIFICATION` can be rejected by posting its id, including an advance already approved at stage 1. Ported as is. **Fixed 2026-12-21** |
| B44 | Approvals: the leave "Working Days" column shows `total_days` cut to a whole number (half days show as 0 or the lower day), as in Java |
| B25 | **Attendance:** in Java, when the browser denies or fails to get a location, the page fills in the office coordinates, so an "Office" clock-in passes the geofence from anywhere. **Changed in Laravel** (your decision): no clock-in in any mode without a detected location; Office still requires 50 m (since 28 December 2026: one of three areas, also at clock-out). The Java app still has the fallback |

### Migration risks

| Risk | Handling |
| --- | --- |
| Upload folders hard-coded as `C:\Glosev\...` and `C:\GlosevUploads` | Use a Laravel disk outside `public/`. Stored DB paths (`/Upload/...`) must keep resolving; existing files must be copied |
| Schedulers need a long-running process | Cron + Laravel scheduler |
| Background email threads | Send synchronously or `dispatch()->afterResponse()`; no queue worker |
| In-memory holiday and AI caches | `file` cache |
| iText PDF | dompdf or TCPDF; layout will not be identical |
| Hand-built JSON and hand-parsed Google/Gemini replies | `response()->json()`, `Http` client; keep the same keys |
| Very large JSPs (up to ~2,300 lines) with logic and inline JS | Convert carefully, split into partials without changing markup |
| Tailwind from CDN | Keep as is, to keep the UI identical |
| `config.properties` | Never copy into the Laravel repository |

### Gaps

- **Manage Leave: converted in module 19** from a Java branch (Q6). Earlier note: `build/web/admin/manage_leave.jsp` exists (posts to `/admin/manage-leave`: recalculate balances, restore, holidays), but there is no source JSP or `ManageLeaveController` in `src/`. It would explain `leave_balance_adjustments` and the `is_excluded`/`created_by` columns of `public_holidays` (Q6).
- `DB Patch/` holds the Manage Leave SQL, and the data has `HOLIDAY_RECALC` audit rows and `LEAVE_DAYS_UPDATED` notifications, but no Java source writes them.
- Not reviewed: `System_Requirements_Specification.md`, `docs/LEAVE_MODULE.docx`, the SQL in `DB Patch/`. Read the relevant ones when converting.
- Large JSPs and `GeminiAnalyticsService` were scanned for rules and calls, not read line by line. Read each in full when porting (`AGENTS.md` rule 2).

## Decisions made

| # | Decision (2026-12-15) |
| --- | --- |
| B25 | Attendance must not register when the location cannot be detected; Office must be within 50 m of the office (since 28 December 2026: inside one of three areas; since 29 December: 150 m for Glosev Office and PDN) |
| Office location | 3.1106256053309664, 101.66569647961381 (your coordinate; about 11 m from the Java value), in `AttendanceService`. PDN and Polisas added on 28 December 2026 |
| Q1 | Java project moved to `hrms-java/HRMS/` |
| Q2 | Full export (structure and dummy data) supplied as `db/hrms.sql`. No migrations or seeders may alter existing tables |
| Q3 | Fix all security vulnerabilities (Critical to Low) without changing business logic, process or permissions. Re-hash old passwords on login |
| Q4 | Registration domains come from `ALLOWED_EMAIL_DOMAINS`; live is `glosev.com` and `gmail.com` (changed 28 December 2026) |
| Q5 | `roles` and `departments` rows are in the export |
| Q9 | The calendar stays as it is (P8) |
| Q14, Q20 | The Java app keeps running, on a separate database |
| Q15 | The keys are real; Laravel uses the same ones, from `.env` |
| Q18 | HR and CEO test accounts added to `hrms_db_laravel` with `php artisan hrms:test-accounts` |
| Q19 | Login and activation are limited: 5 wrong tries block for one minute |
| Q13 | Uploads in `storage/app/private/uploads`, served behind login, no `storage:link` |
| Q16, Q17 | Payout and approval rules are not changed (P1, P3). **Superseded on 2026-12-16**, see "Rules changed on 16 December 2026" |
| Medium/Low | Fix S12, S13, S15, S16, S17, S19 and B2; keep S18 |

### Registration approval, one CEO, and departments without a HOD (21 December 2026)

Your answers to the open questions. These differ from Java on purpose.

| Before | After |
| --- | --- |
| Registering e-mailed the activation code at once | The Superadmin approves first (User Management, or the dashboard). Only then is the code created and e-mailed, with a link to the activation form. "Resend Code" replaces the code. If the e-mail fails, the registration stays waiting |
| The Enable button could switch on an account that was never activated | Refused until the user activates it with the code |
| A code left on a disabled account could switch it back on | Disabling an account clears the code |
| "Pending Activations" was always 0 (B65); the sidebar entry "Activations" said "Coming soon" | Counts registrations waiting for approval; the entry opens its own Activations page (since 2026-12-22; first it opened User Management) |
| Any account in the Management department could be picked as the CEO; a Supervisor registering there got no manager, like a CEO | Only the CEO role counts, or a Supervisor in Management who reports to nobody. A second active CEO is refused |
| A disabled or demoted HOD kept their staff, whose requests then waited for nobody | The staff report to the CEO. A new HOD takes them over |
| Two HODs of one department could both be waiting and both activate | The second is stopped at approval and at activation |

**How it is stored (no table change):** `users.activation_code` holds `PENDING` while the registration waits for approval, then the 6-digit code, then NULL. `account_status` stays `DISABLED` until activation. Only six digits are accepted as a code, so the word itself does not work.

**Since 26 December 2026** the e-mail has a link to a QR code instead of a 6-digit code, and the button is "Resend Link". The approval itself is unchanged. See "Authenticator app".

New files: `resources/views/admin/_approve-registration.blade.php`, `tests/Feature/RegistrationApprovalTest.php`. New route: `POST /admin/registrations/approve` (`admin.users.approve`). Not in Java.

Checked: 234 automated tests pass. User Management, the admin dashboard and the activation form were looked at in Chrome; the whole flow was not clicked through by hand, and no real e-mail was sent.

Data changed in the development database on 21 December 2026, with your approval: user 8 has the CEO role, the test CEO account is disabled, and users 10011 and 10035 report to user 8 (SQL in `OPEN_BUGS_AND_FIX_PLAN.md`, "Answer to 1"). Any other copy of the database needs the same change.

Not done: a domain check at login, a Reject button, and the package updates (B92, postponed by you).

## Browser run of 21 December 2026

The checklist was run in Chrome for every role on a copy of the database: 100 pass, 5 fail, 2 not run. New issues found: B93 to B101 (`OPEN_BUGS_AND_FIX_PLAN.md`). Three are conversion mistakes: B93 (bulk payslips), B94 (attendance PDF) and B95 (welcome message). The automated tests missed B93 because they sent a proper list instead of what the page sends. No application code was changed in the run itself.

**Fixed on 22 December 2026 (your approval):**

- **B93, conversion bug:** the tick boxes on Upload Payslips are named `selectedEmployees[]` (`resources/views/admin/upload-payslips.blade.php`, `public/assets/js/payroll.js`). Java read the repeated name as a list; PHP kept only the last one. The controller already expected a list.
- **B94, conversion bug:** the attendance page loads jsPDF 2.5.1 and AutoTable 3.8.2 from cdnjs, as `attendance.jsp` does (`resources/views/attendance/index.blade.php`).
- **B95, conversion bug:** the dashboard also shows a flashed `message` / `error`, so the onboarding welcome appears (`DashboardController`). A message in the address still wins, as in Java.
- **B96 and B97:** differ from Java; see "Logic changed on request" (`public/assets/js/claim.js`, `resources/views/claim/index.blade.php`).

New file: `tests/Feature/BrowserRunFixesTest.php` (B93 posts what the page now sends: three employees, three saved). No database change.

Checked: 238 automated tests pass; all Blade views compile. Rows 3.3, 4.7, 7.2, 7.9 and 13.2 and a new Edit-claim line were rerun in Chrome on the copy and pass. `hrms_db_laravel` was checked afterwards: no rows created. B98 (Google Maps key) is still open and is yours to set.

## Admin portal tidied on request (22 December 2026)

You asked for an Activations page of its own, addresses without `.jsp`, and a tidier, less confusing admin portal. You chose clean addresses, a new frame for every admin page, and three rebuilt pages (Dashboard, User Management, Activations). For these pages this knowingly departs from rule 6 (same HTML as Java).

**What was confusing:** the menu item "User Management" opened the Dashboard, which had its own full staff table. The real User Management page was only reachable through "Activations", so that item never lit up, and its address ended in `.jsp`.

| Area | Before | After |
| --- | --- | --- |
| Addresses | `/admin/user-management.jsp` | `/admin/users` and `/admin/activations`. `/admin/user-management.jsp` and `/user-management.jsp` forward to `/admin/users`. The other old `.jsp` addresses still work as before |
| Menu (both admins) | Flat list; User Management and Employee Directory opened the Dashboard; Activations opened User Management | Grouped (Overview, People, Records or HR Operations, Reports). Each item opens its own page and lights up there. "Summary" is now "Performance Summary" |
| Top bar | Page title, a ticking clock, a "System Online" label | Breadcrumb (portal, then page), the date, the signed-in admin. Each page carries its own title |
| Dashboard | Counts, one info card, and the full staff table with status buttons and the single payslip upload | Counts that link to their pages (total, active, disabled, and pending activations or CEO approvals), a "Needs your attention" panel (Superadmin: the five newest registrations with Approve; HR Admin: the CEO queue) and shortcuts. No staff table |
| User Management / Employee Directory | A second staff table, registrations listed first | The one staff table: tabs All, Active, Disabled, Pending registration; a department filter; search. Superadmin: Enable or Disable, and a Review link to Activations for pending people. HR Admin: read-only, plus the single payslip upload (moved from the Dashboard) |
| Activations (new) | None | Superadmin only (HR Admin goes back to the Dashboard: "Only Superadmin can review new registrations."). Two lists: waiting for approval (Approve) and approved but not activated (Resend Link; until 26 December 2026 "Resend Code"), with phone, department, role, employment type and registration date. Approving from here returns here |
| Status buttons | "Deactivate" and "Suspend" were two buttons that both store `DISABLED` (the column has two values) | One "Disable" button. Nothing that could be done before is lost |
| B102 (Java bug, fixed in passing) | The single payslip upload from the Dashboard sent `?adminSuccess=` / `?adminError=`, but the Dashboard read `?success=` / `?error=`, so its result message never showed | The upload, now on the Users page, returns there with its message; the Dashboard also reads the old names |

Not changed: who may do what, the status rules, the approval and activation rules, and the five other admin pages (Approvals, History, Performance, Manage Leave, Upload Payslips), which only got the new frame.

New files: `resources/views/admin/activations.blade.php`, `resources/views/admin/partials/payslip-modal.blade.php`, `resources/views/partials/admin/toast.blade.php`, `resources/views/components/admin/page-header.blade.php`, `tests/Feature/AdminTidyTest.php`. New method: `AdminService::registrations()`. No database change.

Checked: 244 automated tests pass (six older tests now check the new wording and addresses); all Blade views compile. Both admin roles were clicked through in Chrome on a throw-away database with made-up people, deleted afterwards: filters, Enable and Disable, Review then Approve, the old address, the single payslip upload, every menu item, and a phone-sized screen.

## Admin portal, second round (22 December 2026)

Asked for before committing the tidy-up above. Again a knowing departure from rule 6 for the pages named.

| Request | What changed |
| --- | --- |
| 1. The Audit & Amendments address listed the action | Java put the filter and the result message in the address (`/admin/approvals?category=leaves&status=APPROVED&success=Approved%20Leave%20%2312…`). Now the browser only ever shows the page name: `/admin/audit-amendments` for the Superadmin, `/admin/approvals` for the HR Admin. The approval and amendment actions keep the category and status in the session and flash the message (`adminError` / `adminSuccess`). Old links that still carry `?category=&status=` (bookmarks, the e-mail "View Pending Transfers" link, the staff attendance page's link) keep working: the filter is remembered and the browser is sent to the clean address. The other addresses of the page (`/admin/audit`, `/admin/ceo-approvals`, and `/admin/approvals` for the Superadmin) forward the same way. A message typed into the address (`?success=…`, `?error=…`) is no longer shown, so nobody can send an admin a link with a fake "approved" message. The status filter now keeps the tab that is open, and the chosen tab and status stay after a reload |
| 2. Purple on the audit page; Users and Activations looked dull | Audit page: the selected tab, the section icons, the empty states and the "Superadmin Audit Active" tag are red like Manage Leave, Global History and Performance; "Pending Review" is amber like elsewhere; claim, leave and activity types are gray uppercase tags; the selected status filter is solid red. Users, Activations and the Dashboard: a red icon beside an extrabold title, uppercase section headings with red icons, uppercase table headers and badges, bold names, figure cards like Performance's (on Users they are also the status filter), red primary buttons. One set of shared styles in `layouts/admin.blade.php` |
| 3. Logo | The top-left of every admin page shows the Glosev logo, the same file and size as the staff sidebar (`assets/img/Glosev-logo.png`), linking to the Dashboard. The portal name stays in the top bar's breadcrumb. On a phone the menu's close button slightly overlaps the end of the logo, as it does on the staff side |
| 4. Bar chart on Performance Summary | A bar chart under the line chart that shows at a glance who is highest. X-axis: the ticked employees; Y-axis: each one's total for the whole filtered period (e.g. Quarterly + Claims: total RM claimed in that quarter), highest first, with a "Highest: …" tag (every name when tied). Works for every category. The total is the one the server already sends per person (`datasets[].total`, the line chart's points added up before rounding); for every category and period tried on the local data it equals the person's figure in the table below. One known 0.1-hour gap on overtime between the charts and the table was already there (rounding). Each person keeps their line-chart colour. Two people with the same name get their department on a second line, and their ID too if that is also the same. Counted categories step in whole numbers. It hides and shows with the line chart. The PDF export still holds the line chart only. The empty-selection message now ends "to display the charts." (Java: "to display lines.") |

Not changed: who may do what, every approval and amendment rule, every message text apart from the one above.

Files: `Admin/ApprovalController.php` (`cleanPath()`, `landing()`, `remember()`; every redirect back to the page goes through `landing()`), `admin/approvals/index.blade.php`, `admin/performance.blade.php`, `admin/user-management.blade.php`, `admin/activations.blade.php`, `admin/dashboard.blade.php`, `layouts/admin.blade.php`, `partials/admin/sidebar.blade.php`, `components/admin/page-header.blade.php`. Tests: `LocalDatabaseTestCase` gains `assertLanding()` and `assertLandingContains()`, which read the session and the flashed message where the old tests read the address; new tests for the clean address, the logo and the bar chart. No database change.

Checked: 247 automated tests pass; all Blade views compile. In Chrome on a throw-away copy with made-up data: old addresses with a filter land on the clean one with the right tab; a typed `?success=` is not shown; tab then status keeps the tab; both admin roles' pages; the bar chart has exactly the line chart's people, numbers and colours before and after changing the filters, and both clear together when no staff are ticked.

## Who decides, and the Reporting Structure tab (22 December 2026)

Asked for by you, following the stakeholders' requirement. A knowing change of a Java business rule.

**The rule.** Java treated every applicant with no supervisor as a "CEO application", decided by the HR Admin. Now:

| Applicant | Who approves or rejects their leave, claims and trips | Before |
| --- | --- | --- |
| The CEO tier (role CEO, Boss, CEO/Boss, Boss/Supervisor or role 4), and the active CEO | HR Admin | Same |
| Has a supervisor (`users.manager_id`) | That supervisor | Same |
| No supervisor | **The CEO** | HR Admin |

The rule lives in one place, `app/Services/ApproverRules.php`, and everything that needs it reads it from there: the CEO's approval queue (now also lists the staff with no supervisor), the HR Admin's CEO queue and its Dashboard count (the CEO tier only), the "who may decide" check (`ApprovalService::refusal`, new message "Only the CEO can approve or reject applications of staff who have no supervisor."), `isCeoApplication`, who may open attached receipts and MC slips, the "Action Required" e-mails (`RecipientResolver::approverEmail`) and the in-app MC-slip notice. Java's e-mail step "the department's supervisor" was dropped: that person could not decide the request. Requests already waiting follow the rule at once, because every check reads the current supervisor.

**The Reporting Structure tab.** User Management now has two tabs at the top: Accounts (`/admin/users`, as before) and Reporting Structure (`/admin/users/structure`). Layout: four filter cards at the top (All staff, Has a supervisor, No supervisor, Needs attention, each with its count), then one table with fixed column widths so every column lines up: Staff, Role, Reports to (with the chain above), Decided by (with the reason and any waiting requests), Team, Status, Action. Departments are header rows inside the table, Management first and "No department" last. The Status column shows the warning tags (reporting loop, supervisor not found, supervisor disabled, supervisor in another department), "Disabled", or a green "OK". Above the table: search, department and "Show disabled accounts". It fits without sideways scrolling from about 1280 px wide; on a phone the table scrolls inside its own box.

- **Superadmin**: "Change" opens a dialog to set the role and who they report to (or nobody, so the CEO decides). Before saving it says what will happen, e.g. "2 waiting requests move from Aina Rahman to Daniel Lee". Refused: reporting to yourself, to someone who reports to you (no loops; such people are not even offered), to a disabled account; a second CEO ("There is already an active CEO. The company has only one."). The address stays clean; the result is a flashed message.
- **Role changes** go through `AdminService::setRole` (Java `AdminDAO.setEmployeeRole`), so its side effects still happen: a new head of department gets the department's staff under them and the CEO as their supervisor; a head of department who loses the role hands their people to the department's other head or the CEO. The supervisor is only written when you changed that field, so these side effects are not undone by an untouched field. This closes B100.
- **HR Admin**: the same tab, read-only (no Change button; the save is refused with 403).
- Not stored: who changed what. There is no audit table for it, and none was added.

Files: `app/Services/ApproverRules.php`, `app/Services/ReportingStructureService.php`, `resources/views/admin/reporting-structure.blade.php`, `resources/views/admin/partials/users-switch.blade.php` (new); `UserController` (`structure`, `changeReporting`), `routes/web.php`, `ApprovalService`, `AdminApprovalService`, `FileAccessService`, `RecipientResolver`, `LeaveNotifier`, `admin/user-management.blade.php` (changed). No database change.

Tests: `tests/Feature/ReportingStructureTest.php` (7). Three older tests used "a staff member with no supervisor" as their CEO; they now use a CEO-tier person, and the e-mail test checks all three routes. 255 tests pass. In Chrome on a throw-away copy with made-up people (deleted afterwards): the CEO's queue held a no-supervisor employee's two waiting leaves; after "Change" put her under a head of department, both moved to that person's queue and left the CEO's; the dialog's preview said so beforehand; loops and disabled people are not offered; HR Admin has no Change button; phone size. After the tidy-up (same day): columns checked to line up with their headings at 1440 and 1280 px, the filter cards, search and empty message work, no script errors.

## Blocked payments (22 December 2026)

**New requirement from the stakeholders, not in the Java system.** Finance may block the payment of a claim the supervisor already approved (status `AWAITING_PAYOUT`), for example when the receipt does not match. The user chose: store it on the claims table, blocking is final, and the staff member is told in HRMS and by e-mail.

**Database (approved by the user; additive, nothing removed).** `claims.status` gains the value `BLOCKED`; new columns `claims.block_reason` (TEXT), `claims.blocked_by` (INT, the Finance user) and `claims.blocked_at` (TIMESTAMP). Applied with `php artisan hrms:add-payment-block` (safe to run again; `--dry-run` shows the SQL). Run on `hrms_db_laravel` on 22 Dec 2026 after a full backup (`storage/app/private/backups/hrms_db_laravel_before_payment_block_20261222.sql`); the claim counts per status were the same before and after. **Run the same command on the live server when this is deployed.** The Java database `hrms` was not changed.

Rules:
- Finance department staff only, like payouts. Admin logins and other staff are refused (403).
- One or more claims of one staff member, selected on the payout page like a payout. All or nothing: every claim must belong to that person and be `AWAITING_PAYOUT` (rows are locked), otherwise nothing changes and Finance sees "Payment was not blocked. One or more selected claims are no longer awaiting payout. Please reload the page and try again."
- The remark is required (up to 1000 characters): "A remark is required to block a payment, so the staff member knows why it was not released."
- Final: a blocked claim leaves the payout lists and cannot be paid. There is no "release". Like a rejected claim, it no longer counts against the medical claim limit or in the Performance Summary totals (those count only pending, approved, awaiting-payout and completed claims).
- The staff member gets an in-app notice (`PAYOUT_BLOCKED`, "Claim Payment Blocked", with the claim numbers, total and remark) and an e-mail with the remark, each claim and the total.

Where it shows:
- Finance payout page: a "Block Payment" button next to "Process Payout" (needs a selection), a dialog with the required remark and a warning that it is final, and a "Blocked Payments" tab (newest 50: claim, staff member, amount, remark, who blocked it, when). Finance can still open the receipts of blocked claims.
- Staff claims page: a red "Payment Blocked" badge with the remark under it, a "Payment Blocked" filter, and the remark at the top of Details.
- Team page (supervisor), Global History and Audit & Amendments: the status "BLOCKED" / "Payment Blocked", with the remark in the details where the page has them. Audit & Amendments does not allow amending a blocked claim.

Files: `app/Console/Commands/AddPaymentBlock.php`, `tests/Feature/PayoutBlockTest.php` (new); `PayoutController` (`block`), `PayoutService` (`block`, `recentBlocked`), `ClaimNotifier` (`paymentBlocked`), `Claim` model, `FileAccessService`, `TeamService`, `AdminApprovalService`, `routes/web.php` (`POST /finance/payouts/block`, `payouts.block`), `finance/payouts`, `claim/_row`, `claim/index`, `team/index`, `admin/history`, `admin/approvals/index`, `public/assets/js/details-modal.js`.

Tests: `PayoutBlockTest` (6): block with remark, notice and e-mail; remark required and length; only awaiting-payout claims of that person, all or nothing; final (cannot be paid, not listed); Finance only; the pages show it, escaped. 261 tests pass. In Chrome on a throw-away copy with made-up people (deleted afterwards): Finance blocked 2 of 3 claims; an empty remark was refused; the toast, the remaining claim and the Blocked Payments tab were right; the staff member saw the badge, the remark, the filter and the Details box; the notice and the e-mail carried the remark.

## Forgot password (23 December 2026)

**New feature on request, not in the Java system.** Java's "Forgot Password" panel posted to `AuthController.java`, which had no branch for it, and the panel promised a "temporary password". Now: the user enters their e-mail, receives a reset link, the link opens a "Set a New Password" card, and after saving they go to the login page with "Your password has been reset successfully. Please sign in with your new password."

**Database: no change.** The link is a signed URL (HMAC with `APP_KEY`), so no `password_reset_tokens` table is needed. It carries the user id, an expiry and a fingerprint of the current password hash.

Security rules:
- The page opens only through the link. Typing `/auth/reset-password/{id}` in the address bar, or changing the id, the expiry, the fingerprint or the signature, shows "This password reset link is invalid or has expired. Please request a new one." The link is checked again when the form is saved.
- It expires after 60 minutes (`config('auth.passwords.users.expire')`) and works once: saving a new password changes the hash, so the fingerprint no longer matches. (Passwords are bcrypt since `HRMS_REHASH_PASSWORDS=true`; a sign-in that upgrades an old SHA-256 hash also ends any open link.)
- No account discovery: the form always answers "If an active account uses that email, a password reset link has been sent to it. The link expires in 60 minutes.", and the e-mail is sent after the response so the timing is the same too. Only `ENABLED` accounts get a link (not disabled or unactivated registrations).
- Throttled: one e-mail per account per minute (silent) and 5 requests a minute per IP address ("Too many attempts...").
- The e-mail link is built from `APP_URL`, not the request's Host header, so a forged Host cannot redirect the link. **Set `APP_URL` correctly on the server**, including any sub-folder.
- The reset page is sent with `Cache-Control: no-store` and `Referrer-Policy: no-referrer`.
- The new password follows the registration rules exactly (`AuthController::passwordError`; since 26 December 2026 the stricter ones in "New password rule") and must be typed twice. The page shows the same live checklist as registration.
- Saving clears `needs_password_reset` (as Java's `UserDAO.updatePassword(id, hash, false)`), clears the login lock-out for that e-mail, and e-mails a "Glosev HRMS Password Changed" notice so an owner who did not ask can react.

Not covered: the admin portal logins (`super_admins` table) have no forgot password; other devices already signed in stay signed in until their session ends (file sessions cannot be listed per user).

Files: `app/Services/PasswordResetService.php`, `tests/Feature/PasswordResetTest.php` (new); `AuthController` (`forgot`, `showReset`, `reset`), `routes/web.php` (`GET`/`POST /auth/reset-password/{user}`, `auth.reset`, `auth.reset.update`), `auth/index` (forgot card wording "Send Reset Link", new `resetCard`), `public/assets/js/auth.js` (the checklist code is shared by both cards; reset form check).

Tests: `PasswordResetTest` (9): same answer for known and unknown addresses; no link for disabled or unactivated accounts; the link opens the card with private headers; address bar and five kinds of changed link refused; expiry at 60 minutes; each password rule and the mismatch; a successful reset works once, signs in with the new password only and sends the notice; throttling. 272 tests pass. **Not checked:** the pages in a browser, and a real e-mail.

**Removed on 28 December 2026 on request, before the upload to the live server:** the test inbox below. `config/mail.php` has no "to" address any more and `MAIL_TO_ADDRESS` does nothing, so every e-mail goes to the person it is for, also from a development computer that uses SMTP. Use `MAIL_MAILER=log` to test without sending. The same day `gmail.com` was added to the domains that may register (`config/hrms.php`, `ALLOWED_EMAIL_DOMAINS`).

**Test inbox (development only), history.** To try e-mails for real on a copy of the live data without mailing the staff in it, `config/mail.php` has a global "to" address: with `MAIL_TO_ADDRESS` set and `APP_ENV=local`, every e-mail goes to that one inbox (cc and bcc dropped). It is ignored in any other environment, so tests and the live server are not affected. The local `.env` now uses `MAIL_MAILER=smtp` (the Office 365 account the Java app uses) with `MAIL_TO_ADDRESS` set to the developer's own inbox. With `MAIL_MAILER=log` instead, the e-mail is written to `storage/logs/laravel.log` as HTML, so a link copied from there has `&amp;` where it needs `&`.

## Claim e-mails: Finance payout notices and new wording (23 December 2026)

**New on request, not in the Java system.** Finance Payouts had no e-mails: Java only creates the in-app `PAYOUT_PROCESSED` notice. Now the claim e-mails follow the whole process, and all of them were reworded to read professionally (the in-app notices are unchanged). The cash advance e-mails changed again on 28 December 2026 (transfer, difference, repayment, receipt accepted or refused):

| When | To | Subject |
| --- | --- | --- |
| Claim submitted | staff member | `Claim Submitted: {type} (RM {amount})` |
| Claim submitted | approver | `Approval Required: Expense Claim from {name}` |
| Approved for payout (`AWAITING_PAYOUT`) | staff member | `Claim #{id} Approved: Awaiting Payment` |
| Approved for payout (`AWAITING_PAYOUT`) | **Finance (new)** | `Payout Required: Claim #{id} for {name}` |
| Cash advance approved at stage 1 (`APPROVED`) | staff member | `Cash Advance #{id} Approved: Receipts Required` (Finance is not e-mailed: nothing to pay yet) |
| Rejected | staff member | `Claim #{id} Rejected` |
| Payout processed (`COMPLETED`) | **staff member (new)** | `Payment Released: Claim #{id} Completed`, or `Payment Released: {n} Claims Completed` |
| Payment blocked (`BLOCKED`) | staff member | `Payment Blocked: Claim #{id}`, or `Payment Blocked: {n} Claims` |

- "Finance" means the enabled staff of the Finance department (`RecipientResolver::financeEmail`, the same test as the Finance Payouts page), all in one e-mail. With nobody there it goes to the HR address, where Java sends its only Finance alert (the cash advance notice, unchanged).
- The Finance e-mail has the claim number, employee, department, type, amount and approval time, and a button to the Finance Payouts page. The payout e-mail lists each claim, the payout reference, the date and the total paid, and says the proof of payment is on the claim.
- The decision e-mails now greet the staff member by name (Java: "Team Member"), show the claim type as the page does ("Mileage Claim", not `MILEAGE`) and link to `/claims` (Java: `/claims.jsp`).
- A failed e-mail never undoes the approval or the payout; no e-mail is sent for a payout that failed.

Files: `ClaimNotifier` (`decided`, `awaitingPayout`, `paidOut` new; `submitted`, `paymentBlocked` reworded), `ApprovalNotifier::claim` (the e-mail moved to `ClaimNotifier::decided`), `ApprovalService::updateClaim` (passes the claim id), `PayoutController::process` (calls `paidOut`), `RecipientResolver::financeEmail`, `tests/Feature/ClaimEmailsTest.php` (new, 6 tests). 278 tests pass.

## New password rule (26 December 2026)

**Changed on request; stricter than Java.** A new password needs at least 14 characters, including at least 2 numbers, 2 special characters, one uppercase and one lowercase letter. Java asked for 8 characters with one number and one special character.

| Where | Rule |
| --- | --- |
| Registration, and "Set a New Password" (reset link) | Checked in the browser with the live checklist, and again on the server |
| Signing in | Not checked, so staff with an older, shorter password can still sign in |
| Admin portal (`super_admins`) | Not affected: it has no page to set a password |

- New messages: "Password must be at least 14 characters long.", "Password must contain at least 2 numbers (0–9).", "Password must contain at least 2 special characters (!@#$%...)."
- The registration checklist now also lists the uppercase and lowercase rules. Java checked them in the browser but did not list them, so the button did nothing and gave no reason.
- The common-password list never blocks anything, in Java either: it compares the whole password, and no entry has a special character. `Password@@2026` is accepted.

Files: `AuthController::passwordError`, `public/assets/js/auth.js` (`pwChecks`), `auth/index` (both checklists). No database change.

Tests: each rule on its own at registration and at reset, the full list on the registration form, and sign-in with an old short password. 280 tests pass. In a browser (Edge, no form sent): both checklists and buttons follow the rule, and the browser and the server agreed on 4,000 random passwords.

## Authenticator app (26 December 2026)

**Changed on request; Java has nothing like it.** A 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, or any app that follows RFC 6238) replaces the activation code Java sent by e-mail, and every sign-in asks for it, in both logins. No outside service or API key is involved: the QR code gives the app a key, and the app and the server work out the same code from that key and the time.

| Step | What happens |
| --- | --- |
| Register | As before. The account waits for the Superadmin |
| Approve | The e-mail has a button to the QR page instead of a code. The link is signed, works once and expires after 7 days. "Resend Link" replaces it |
| Activate | The user scans the QR code (or types the key by hand) and enters the first code. That switches the account on |
| Sign in | Password first, then the code. Nobody is signed in until the code is right |
| Lost phone, staff | Superadmin presses "Reset authenticator" in User Management. The next sign-in shows a new QR code |
| Lost phone, admin portal | `php artisan hrms:reset-authenticator {username}` on the server. These accounts have no page of their own. Without shell access, delete that account's row (`super_admin_id`) from `authenticators` in phpMyAdmin. Never do that for a staff row: without a row, a staff account signs in with the password only |

**Who needs the app**

| Account | Rule |
| --- | --- |
| Registered since this change | Always |
| Staff accounts from before | Password only, as you decided, because they are test accounts. **Remove or disable them before go-live** |
| Admin portal accounts, and a Superadmin who uses the staff login | Always. They do not register, so their QR code appears at the next sign-in |

**Rules**

- The current code, the one before and the one after are accepted (30 seconds either way), because phone clocks differ a little. A code works once: "This code was already used. Wait for the next one in your app (up to 30 seconds), then try again."
- 5 wrong codes block the code check of that account for 5 minutes, from any address. The password lock-out (5 tries, 1 minute) is unchanged.
- After the right password there are 15 minutes to enter the code.
- The key is stored encrypted with `APP_KEY`. Opening the QR page stores nothing in the database: until the first code is entered, the key waits encrypted in that browser's session.
- "Reset authenticator" is Superadmin only and is written to `audit_logs` (`AUTHENTICATOR_RESET`).
- Forgot Password is unchanged. After a reset the sign-in still asks for the code.

**Database (approved by you; one new table, no existing table or row changed).** `authenticators`: `user_id` or `super_admin_id`, `secret` (encrypted), `confirmed_at` (empty: the app must be set up at the next sign-in), `last_used_step`. A row goes when its account is deleted. Created in `hrms_db_laravel` on 26 December 2026 with `php artisan hrms:add-authenticator-table` (`--dry-run` prints the SQL; safe to run again). `users.activation_code` still holds `PENDING` until the approval; after it, a random mark that ties the link to that approval (it was the code), then NULL.

**Packages.** New: `pragmarx/google2fa` and `bacon/bacon-qr-code` (they need PHP's `iconv` and `xmlwriter`). Also on 26 December 2026, with your approval: 16 security updates of existing packages (Symfony 7.4.27, Guzzle 8.8.1, CommonMark 2.11.5, Carbon 3.17.0 and related). `composer audit` listed 29 advisories before and none after.

**On the server**

1. `composer install --no-dev`, then `php artisan hrms:add-authenticator-table`. Without shell access, run the SQL from `--dry-run` in phpMyAdmin. **Without this table nobody can sign in.**
2. `APP_URL` must be the real address; the e-mailed link is built from it.
3. `APP_ENV=production`. With `APP_ENV=local` and `MAIL_TO_ADDRESS` set, every activation link would go to that one inbox instead of the new user.
4. E-mail must work: without the e-mail there is no link, and the registration stays waiting. **Open:** on the hosted server, registration fails while sending the e-mail (reported 26 December 2026). The same SMTP login works from the development computer, so the cause is probably on the server: port 587 blocked, the login refused from there, or an older build. The error line from the server's log is needed. Microsoft also plans to turn off password login for SMTP by default at the end of December 2026; the Microsoft 365 administrator has to keep it on for the sending account until OAuth replaces it.
5. The server clock must be right, or correct codes are refused.
6. Back up `APP_KEY`. With another key the stored app keys cannot be read.

Files, new: `app/Services/AuthenticatorService.php`, `app/Models/Authenticator.php`, `app/Console/Commands/AddAuthenticatorTable.php`, `app/Console/Commands/ResetAuthenticator.php`, `resources/views/auth/_authenticator.blade.php`, `tests/Feature/AuthenticatorTest.php`. Changed: both `AuthController`s, `Admin\UserController` (`resetAuthenticator`), `UserRegistrationService` (`approve`, `userFromLink`, `activate`), `AdminService` (`CODE_SENT` is now `LINK_SENT`), `auth/index` (the activation card became the authenticator card), `admin/login`, the activations, dashboard and User Management pages, `auth.js`, `routes/web.php`.

Tests: `AuthenticatorTest` (17), and the registration tests moved from the code to the link. 297 tests pass. 22 deliberate faults (a code used twice, no limit, an unsigned link, a skipped code page and so on) were each noticed by a test. In a browser (Edge, on a separate copy with made-up accounts and a fake mail server): register, approve, link, scan the QR code from the screen, activate, sign in, reset, new QR code; and the only recipient of the e-mails was the test inbox. **Checked by you on 26 December 2026 with a real phone:** the admin portal sign-in, a registration with the e-mailed link, and the staff sign-in.

## Dashboard: late attendance box (26 December 2026)

**New on request; not in Java.** A fifth box on the staff dashboard, "Late Attendance", shows how much time the signed-in person was late this year, for example "12h 21m", "total in 2026" and "14 late days, counted from 9:00 AM".

| Question | Rule |
| --- | --- |
| Which days count | Days of this year marked `LATE`, and `MISSED_PUNCH` days with a clock-in after 09:15. Opening the Attendance page turns a late day without a clock-out from `LATE` into `MISSED_PUNCH`; without the second group the total would drop |
| How late | From the start of the shift (09:00), not from the end of the 15-minute grace time: a clock-in at 09:20 is 20 minutes late. Whole minutes, as the pages show the time |
| Not counted | Days with any other status (`PRESENT`, `HALF_DAY`, `ON_LEAVE`, `ACTIVITY`, `ABSENT`). So a Superadmin takes a day out of the total by amending its status |
| New year | Starts again at "0 hrs" on 1 January |

- "Late Arrivals" on the Attendance page counts `LATE` days only, so its number can be lower than the days in this box.
- **Approving a forgotten clock-out keeps a late day `LATE`** (your decision, Q22). On the admin Approvals page it always became `PRESENT`, so the late time left the total; the Team page already kept `LATE`. An approval that does not change the clock-in now also keeps its seconds: the page sends hours and minutes only, which turned 09:15:30 into 09:15:00, on time. A rejected request still becomes `ABSENT` and leaves the total.
- One row of five boxes from 1536 pixels wide; below that three and two, and two per row on a phone.

Files: `AttendanceService::lateThisYear` (new), `AttendanceLog::durationText` (the hours-and-minutes text of the overtime column, now shared), `DashboardController`, `dashboard/index`, `DashboardTest`. For the approval: `AttendanceService::statusFor` (the `LATE` rule, now in one place), `AdminApprovalService::approveAttendance`, `AdminApprovalsTest`. No database change, nothing to set up on the server.

Tests: 4 new (what is added up, what is left out, no late days, and the approval with what the page's own button sends). 301 tests pass. In a browser (Edge, on a separate copy with made-up accounts): seven widths from 390 to 1920 pixels, with no late days, 3h 25m and 125h 52m. For every account in `hrms_db_laravel` the figure equals a separate SQL sum.

## Attendance: three office areas (28 December 2026)

**Changed on request; stricter than Java at clock-out.** Java knows one office and never checks the location at clock-out.

| Area | Centre | Radius |
| --- | --- | --- |
| Glosev Office | 3.1106256053309664, 101.66569647961381 | 150 m (50 m until 29 December 2026) |
| PDN | 3.173301594976001, 101.70638065263081 | 150 m (50 m until 29 December 2026) |
| Polisas | 3.862073, 103.316798 | 500 m |

- **Clock-in as Office:** accepted inside any one of the three areas, for all staff. Outside, the message names the nearest: "Out of Office Range: You are 155.0m away from PDN (allowed radius: 150.0m)."
- **Clock-out after an Office clock-in:** needs one of the three areas too; it need not be the area of the clock-in. Without a location: "Location not detected: allow location access and try again to clock out." The typed early-departure reason is kept when it is refused.
- The page reads the location again when "Clock Out" is pressed, because it may have been open since the morning.
- **WFH and Outstation** are unchanged: a detected location at clock-in, no check at clock-out.
- Someone who leaves without clocking out gets `MISSED_PUNCH` the next day and needs a correction request.
- The clock-out position is checked, not stored: the table has no column for it. The position still comes from the browser (P7).

Files: `AttendanceService` (`OFFICE_AREAS`, `outOfOfficeRange`, `clockOutNeedsOffice`), `AttendanceController`, `attendance/index`. No database change.

Tests: 3 new; each area 5 m inside and 5 m outside its radius. 304 tests pass. In a browser (Edge, separate copy, simulated positions): 10 checks, among them a page opened at the office and "Clock Out" pressed elsewhere. **Not checked:** a real phone at the three places.

## Claims: mileage stops and settled cash advances (28 December 2026)

**Changed on request; no Java original** except where a Java rule is named. Module 7, 8, 9 and 16.

### Mileage: up to 10 points

- **One-way trips only:** "Add Stop" adds points up to 10 (A to J). A round trip keeps two points, there and back. Switching to round trip hides the stops; switching back brings them back.
- Google Maps gives the distance of each leg in the order entered. Each leg is rounded to 2 decimals and charged at RM 0.65/km, and the legs are added. The server calculates the same total again on submit. Tolls are unchanged.
- A trip with an empty point cannot be submitted. "Clear" now also empties the points.
- The points and legs are stored in the existing column `claims.trip_breakdown`. The staff member, approver, admin and Finance see every point, its distance, its amount and the whole route on the map.
- **Overlap with the top bar fixed (Java bug):** the One-Way / Round Trip buttons stayed above the top bar when the page was scrolled. The blue outline of a Google address field did the same.

### Cash advance: purpose, transfer, actual amount

| Step | Status | What happens |
| --- | --- | --- |
| Request | `PENDING_SV` | Purpose is required: **Purchase** (receipt within 48 hours after the date of use) or **Outstation** (within 2 weeks after the date of use) |
| Approver agrees | `APPROVED` | The advance goes to the Finance payout list at once, and Finance gets an e-mail |
| Finance transfers it with a bank slip | `APPROVED`, `paid_at` filled | It stays open until the receipt is settled |
| Staff member uploads the receipt | `PENDING_VERIFICATION` | One file, plus the required "Actual Amount Used" (0 is allowed) |
| Approver accepts the receipt | `COMPLETED` or `AWAITING_PAYOUT` | Used = advance: closed. Otherwise only the **difference** goes to the payout list |
| Approver refuses the receipt | `APPROVED` | It goes back to the staff member and the deadline starts again from that day |
| Deadline passed, no receipt | `INCOMPLETE` | Flagged the next morning with one e-mail; the receipt can still be uploaded. Replaces Java's three weekly warnings |

- The deadline is counted in days (48 hours = 2 days) from the date of use, but never from before Finance transferred the money.
- After the transfer an admin can no longer amend the amount of an advance; its type can never be amended.
- The "transfer needed" reminder two days before the date of use goes to Finance (Java: the HR address), and also covers an advance approved later than that.

### Finance payouts: difference and debt

- **Used more:** the difference is a normal payout line. **Used less:** a negative line, "−RM 80.00, owes the company".
- A debt is always ticked and cannot be unticked or blocked, so it is deducted from the next approved claims. The server refuses a payout that leaves a debt out.
- "Process Payout" is off while the total is negative. **"Record Repayment"** (new) closes the debt with a proof of repayment.
- When claims and debt cancel out exactly, "Settle (No Payment)" closes them without a slip.
- The total card counts what must be paid, and names separately what staff have to return.

### New table

`cash_advance_settlements`, one row per advance: `claim_id`, `purpose`, `paid_at`, `paid_transaction_id`, `actual_amount`, `evidence_from`. Existing tables are unchanged. Create it with `php artisan hrms:add-cash-advance-table` (`--dry-run` shows the SQL). **The Claims, Approvals and Finance Payouts pages do not work without it.**

The command also gives every open advance a row: purpose Purchase; flagged ones, and approved ones due within two days, count as already transferred. Locally: 31 rows (2 pending, 29 flagged). Completed advances have no row and stay as they are.

Files: `AddCashAdvanceTable`, `CashAdvanceSettlement`, `claim/_legs`, `claim/_advance` (new); `Claim`, `ClaimService`, `ApprovalService`, `PayoutService`, `CashAdvanceService`, `AdminApprovalService`, `ClaimNotifier`, `ApprovalNotifier`, `AiReview`, `AnalyticsMetrics`, `ClaimController`, `DocumentUploadController`, `PayoutController`, `Admin/ApprovalController`, `claim/index`, `claim/_row`, `approvals/index`, `admin/approvals/index`, `finance/payouts`, `claim.js`, `details-modal.js`.

Tests: `CashAdvanceFlowTest` (12) and `MileageStopsTest` (3) are new; five test files follow the new rules. 319 tests pass. In a browser (Edge, separate database, real Google Maps at `localhost:8080`): a 4-point trip, both trip types, the advance form, the upload window, the approver's view, the details on the admin Approvals page, and transfer, debt, repayment and zero settlement in Finance Payouts. **Not checked:** real e-mail delivery, a real phone.

## Team: ranking chart, and Performance Summary for admins only (28 December 2026)

**Asked for by you; no Java original.** Module 11 and 18. No database change, nothing to set up on the server.

### Performance Summary

- **Admins only** (HR Admin and Superadmin): it is where they make reports. The CEO and HODs, who had it since 21 December (P10), lose the sidebar link, the page and its data. Opening the address leads to the dashboard: "Access denied. HR Admin or Superadmin required."
- The AI review on the Team page is unchanged.

### Team Ranking (Team page, above the tabs)

One bar per active staff member, highest first, with the rank from 1 to the last. HOD: direct reports. CEO and admins: all staff, as on the rest of the page. Choices: Type, Time (Month, Quarter, Year) and Period.

| Type | Bar | What counts |
| --- | --- | --- |
| Claim | Total RM; number of claims under the name | `APPROVED`, `AWAITING_PAYOUT` and `COMPLETED` claims by claim date. **A cash advance only when `COMPLETED`** (your decision), by date of use, with the actual amount used; advances closed before 28 December have none and count with the amount paid |
| Leave | Days, split by colour into Annual, Emergency, Unpaid, Medical and Hajj | `APPROVED` and `COMPLETED` leave, also still to come, and `PENDING_CANCELLATION` (the leave balance counts it as used too). Leave that crosses the edge of the period counts with its working days inside it; the table then shows "4 of 8" |
| Attendance (Late) | **Late time and late days are both shown** (your decision); "Rank by" chooses which one ranks | The rule of the dashboard's "Late Attendance" box (`AttendanceService::lateLogs`, now shared): minutes after 9:00 for clock-ins after 9:15 |

- Everyone is listed, also with zero. Equal totals share a rank and the next one skips (1, 1, 3). When nobody has anything, a message is shown instead.
- **Click a bar:** that person's records of the same type and period appear in a table below the chart, with totals (leave: per type). Bar and table come from the same records, so they always agree. The table stays open when the type or period changes.
- The Claim total can differ from Performance Summary, which counts every approved cash advance with the amount requested.

Files: `TeamRankingService`, `team/_ranking`, `team-ranking.js` (new); `TeamController` (`ranking`, route `team.ranking`), `AttendanceService`, `PerformanceService` (`mayView` replaces `scopeFor`), `Admin/PerformanceController`, `Api/StaffByDeptController`, `partials/sidebar`, `team/index`.

Tests: `TeamRankingTest` (7) is new; one access test in `PerformanceAndAiTest` was rewritten and the one for the HOD's own figures there removed with that access. 325 tests pass. In a browser (Edge, separate database, made-up staff): all three types, the three times, both late rankings, click and hover, an empty period, an HOD without staff, the CEO, and phone width.

## Admin: security e-mails and My Profile (28 December 2026)

**Asked for by you; no Java original.** Modules 8, 12, 13 and 19. **No database change:** the address is `super_admins.email`, a column that already existed.

### Who is e-mailed

| What happens | HOD | Staff member | Superadmin and HR Admin |
| --- | --- | --- | --- |
| An approved leave or claim is amended | Yes | Yes, also in the app | Yes |
| A holiday change is applied to existing leave | Yes, one e-mail per HOD with all of their staff | In the app only, as before | Yes |
| Attendance or activity amended; attendance correction, CEO request, bank or statutory change decided | – | As before | Yes |
| Registration approved; account enabled or disabled; role or supervisor changed; authenticator reset | – | As before | Yes |
| Holiday, leave balance, carry-forward or reconciliation changed | – | As before | Yes |
| Payslips or EA forms uploaded | – | As before | Yes, one per upload with the names |
| Notification e-mail, password or authenticator of an admin account changed | – | – | Yes, and the old address |

- **"HOD" is whoever decides that person's requests** (`ApproverRules`): the supervisor; for staff without one, the CEO; for the CEO, HR Admin.
- The amendment e-mails show old and new values and the reason. `audit_logs` gets the same (`AMEND`), because the record itself keeps only the new values.
- **Two versions (your decision):** subjects start with `[Superadmin]` or `[HR Admin]`. The text differs for an action done with the reader's own kind of account ("If you do not recognise it, change your password"), and the button opens a page that role can use. One person holding both accounts with one address gets both e-mails; two accounts of the same role with one address get one.
- Sent immediately, also to the person who did it. Nothing is sent when nothing changed. A failed e-mail never undoes the action.
- Bank account and statutory numbers and payslip files are never in an e-mail.
- An HOD's or the CEO's own approvals are not reported: they do not happen in the admin portal.

### My Profile (`/admin/profile`)

Opened with the name at the bottom of the admin menu. Superadmin and HR Admin, own account only.

**Layout changed the same day on your request:** three buttons under the account box, "Notification Email", "Reset Password" and "Authenticator Setting"; only the chosen one is on the page. Each has its own address (`/admin/profile/email`, `/password`, `/authenticator`); `/admin/profile` opens the first.

- **Notification e-mail.** Any address; several accounts may share one. Needs the authenticator code. The old address is told, with the new one masked.
- **Only a saved address receives anything.** The accounts hold made-up addresses, so each admin must save theirs once, even if it is already right. Until then a yellow bar on every admin page reminds them. "Saved" is read from `audit_logs` (`NOTIFICATION_EMAIL_SET`): **do not empty that table.**
- **Password.** Current password, the rules of the staff password (14 characters, …) and the code. Five wrong current passwords block it for a minute. Someone already signed in elsewhere stays signed in until their session ends (2 hours without activity).
- **Move to a new phone.** The code of the old phone, then a new QR code. The old phone works until the new one is connected. For a lost phone there is still `php artisan hrms:reset-authenticator <username>`.
- A Superadmin who comes in through the staff login has no admin account, so the page only explains that.

### Also changed

- **No e-mail address is fixed in the code any more:** `hr@glosev.com` (the last resort of `RecipientResolver`, from Java) is replaced by the admins' addresses. The CEO's requests go to the HR Admins who saved an address; if nobody has, to all HR Admin accounts, as before.
- S6: the action `admin.approvals.attendance.amend`, which no page uses, wrote an admin id into a column that points at `users`; it stores NULL now.

Files: `AdminActionNotifier`, `AmendmentNotifier`, `AdminProfileService`, `Admin/ProfileController`, `admin/profile`, `admin/partials/authenticator-code`, `admin/partials/profile-error`, `partials/admin/email-reminder` (new); `AdminApprovalService`, `HolidayManagementService`, `AuthenticatorService`, `PasswordService` (password rules, moved from `AuthController`), `RecipientResolver`, `EmailService` (`rows`), `LeaveBalanceService`, `Admin/ApprovalController`, `Admin/DashboardController`, `Admin/UserController`, `Admin/ManageLeaveController`, `Admin/LeaveBalanceController`, `Admin/PayslipController`, `ApprovalController`, `AttendanceController`, `AuthController`, `layouts/admin`, `partials/admin/sidebar`, `routes/web.php`.

Tests: `AdminNotificationsTest` (10) and `AdminProfileTest` (8) are new. 343 tests pass. In a browser (Edge, separate database, made-up people): the reminder, the page, a wrong code, saving the address, the password, the new phone, signing in with both, phone width, one address on two accounts, and the 16 e-mails of these steps with a leave and a claim amendment. **Not checked:** real e-mail delivery.

## Notification cards on the dashboard and My Profile (28 December 2026)

**Changed on request; Java differs.** Java showed every unread message in a yellow box with a warning sign and "Update Profile", and it stayed until the X was pressed.

| Subject | Now |
| --- | --- |
| Look | A white card with title, message and time. Icon and colour follow the message type (`Notification::look()`): sent, approved or paid, rejected or blocked, reminder or warning, other. The bell list uses the same ones |
| Button | Opens the page the message is about (`Notification::link()`): View Claims, View Leave, View Activities, View Approvals, View Profile, Update Profile. None when you are already on that page |
| How long it stays | Until the X is pressed, the bell is opened (it marks everything read, as before; the card is gone at the next page load), or **the person signs in again** |
| Session ended without "Log Out" | The same: the clean-up runs at sign-in (`NotificationService::clearShown`), not at sign-out |
| Message that came while the person was signed out | Shows after the next sign-in, and is gone at the one after |
| Reminders (asset handover, statutory details) | Follow the same rule; they come back every 7 and 30 days while the details are missing, as before |

"Earlier session" means: the message existed when a staff page with the bell was last loaded (`countShown`). The newest such id is kept per person in the cache, so there is **no database change**. Clearing the cache (`optimize:clear`) at most shows a card for one more session. The bell list keeps every message.

Files: `partials/notification-cards` (new); `NotificationService`, `Notification`, `AuthController` (`signIn`), `partials/navbar`, `dashboard/index`, `profile/index`. Tests: 3 new in `NotificationModuleTest`; 346 tests pass. In a browser (Edge, separate database, made-up people): one and several cards, the button, the X, log out and in, a message that came meanwhile, My Profile, phone width.

## Executive Approvals: claims, leaves and outstation lists (28 December 2026)

**Layout changed on request; Java differs.** The claims table (HR Admin: Executive Approvals; Superadmin: Audit & Amendments, same page) has the columns Applicant, Claim Type with the claim number, Claim Date, Amount (RM), Status and Actions. The "Route / Details" column is gone: route, distance, tolls, remarks and the receipt are in the View Details window, which already showed all of them. Amounts are right-aligned, View Details starts at the same place in every row, and Approve / Reject or Amend follow it. A cash advance without a claim date shows its date of use. Rules, forms and messages are unchanged.

**Leaves and Outstation got the same layout the same day.** Leaves: Applicant, Leave Type, Dates, Days, Status, Actions (remarks and MC slip in View Details). Outstation: Applicant, Category, Date, Location, Status, Actions (client, time and details in View Details).

**Fixed on request:** B106, the Superadmin sees the department under each name and no "CEO" in the titles; the HR Admin page still says CEO. B107, an advance with an overdue receipt shows "Incomplete" in orange; it is still listed and counted under Pending.

File: `admin/approvals/index`. Tests: 5 new in `AdminApprovalsTest`; 351 tests pass. In a browser (Edge, separate database, made-up people), as HR Admin and Superadmin: the three lists, View Details, Approve, Reject, Amend, a long name at 1366 pixels, phone width.

**Also fixed on request:** B108, only a rejected request shows "Rejected". A leave that is taken shows "Completed", others "Cancellation Requested", "Auto Converted" or "Incomplete", the words of the staff leave history.

## Team Ranking: department filter and leave balance (29 December 2026)

New on request, no Java original.

- **Department filter:** a "Department" dropdown ("All departments" first) for those who see all staff on Team: the CEO and a Superadmin signed in as staff. It narrows Claim, Leave and Attendance (Late). An HOD does not get it, and the server ignores the value for them.
- **Leave balance in brackets:** for each leave type used in the period, the bar shows the days used, then the days left of that year, e.g. "AL 16 (2)" (hidden in a part too narrow for it; the hover box always has it). The details list shows "16 days (2 left)". The line under the name keeps the used days only, as the user asked. The bracket is the whole year of the chosen period, so for a month or quarter the first number is that period and the bracket the year. Quotas as in Manage Leave (AL 18 plus carried and adjusted days, MC 14, EL 3, HL 40, UL 90); negative when an amendment went over.
- The balance is read only (`LeaveBalanceService::remainingFor`): opening the chart creates or changes no balance row.

Files: `TeamController::ranking`, `TeamRankingService::leaveSummary`, `LeaveBalanceService::remainingFor`, `team/_ranking`, `public/assets/js/team-ranking.js`. Tests: `TeamRankingTest` (1 new, 1 extended); 371 pass. Browser check as CEO and HOD on a temporary copy: passed.

## Office hours and PDN shifts (29 December 2026)

No Java original: Java has one office and one 09:00 start. New on request.

| Choice at clock-in | Working hours | Late after |
| --- | --- | --- |
| Office, HQ Office (the former "Glosev Office", Bangsar) | 09:00–18:00 | 09:15 |
| Office, PDN, 8am shift | 08:00–17:00 | 08:15 |
| Office, PDN, 11am shift | 11:00–20:00 | 11:15 |
| Office, Polisas | 08:00–17:00 | 08:15 |
| WFH, Outstation | 09:00–18:00 | 09:15 |

- **Database change (existing table, approved by the user):** `attendance_logs.office_shift` (VARCHAR(20), empty allowed), e.g. `PDN 08:00`. Added by `php artisan hrms:add-attendance-shift-column` (`--dry-run` prints the SQL; safe to run again). Run on `hrms_db_laravel` on 29 December after a backup (`storage/app/private/backups/hrms_db_laravel_before_shift_column_20261229.sql`); all 871 earlier rows stay empty. **A database without the column must not get this code: every clock-in would fail.**
- **Clock-in:** an "Office" dropdown (HQ Office preselected) and, for PDN only, a "Shift" dropdown with nothing preselected. PDN is a flexible schedule with no supervisor assigning shifts, so the staff member chooses; choosing the wrong one is the staff member's responsibility (user's decision). The server requires the phone to be inside the chosen office ("Out of Office Range: … away from PDN …") and a PDN shift ("Choose your office, and your shift at PDN, before clocking in."). The choice is stored once; a second clock-in request cannot change it. No office in the request means HQ Office.
- **The same hours everywhere:** the "Shift:" line under the date, the late remark box, the early departure reason, late minutes (dashboard and Team ranking), approval of a correction (from the Team page or Audit & Amendments) and the proposed clock-out in the correction windows. Overtime is unchanged: it counts hours worked, and every shift is 9 hours.
- **Shown in history** as "PDN, 8am" on the staff Attendance page (and its PDF), the Team page and Admin History.
- Records without a value (WFH, Outstation, everything before this change) are judged by 09:00. Clock-out still needs any one of the three areas.
- **Clock In waits for the location (B110, logic change on request).** "Clock In Now", and Enter in the remark box, show "Checking your location...", read the position and send only then (20-second limit, a position of the last 30 seconds is reused; the address is waited for 3 seconds at most). Without a position nothing is sent: "Location not detected: allow location access and try again to clock in." or "… your phone could not find its position. Move near a window and try again to clock in." The server checks are unchanged.
- The AI summaries no longer say "after 09:15" for everyone.
- The office radius of HQ Office and PDN was raised from 50 m to 150 m the same day; Polisas stays 500 m.

Files: `AttendanceService` (`OFFICE_AREAS`, `officeShift`, `statusFor`, `lateLogs`), `AttendanceLog` (`shiftStartOf`, `shiftEndOf`, `shiftLabel`), `AttendanceController`, `AdminApprovalService`, `AddAttendanceShiftColumn`, the views `attendance/index`, `team/index`, `admin/history`, `admin/approvals/index`, and the wording in `AiReview`, `AiInsightService`.

Tests: 5 new in `AttendanceModuleTest`; 370 pass. Browser check on a temporary copy with simulated positions: 18 of 18 steps. **Not checked:** a real phone at the offices.

## Live update guide and package script (29 December 2026)

No Java original. `HRMS-Live-Update-Guide.pdf` (workspace root) describes how to update the code on the cPanel server. `hrms-laravel/scripts/build-live-package.php` builds the upload zip: the application and a production-only `vendor`, without `.env`, `storage`, tests, local SQLite files or `public/index.php`, `public/.htaccess` and `public/.user.ini`. The live site is served from `hrms-demo/public`; its `.htaccess` holds the cPanel PHP 8.3 setting.

Test fix the same day: `LeaveModuleTest::test_submission_rules` failed on 29 December because `today()->subMonths(10)` rolled over to 1 March. It now uses `subMonthsNoOverflow`. The application was correct. 352 tests pass.

## Onboarding on every page, and the user manual (29 December 2026)

**Onboarding (B109), new rule on request.** Java checked `is_onboarded` only in the Leave, Claim and Profile servlets and JSPs, so the Laravel port did the same. A new user who pressed Back on the onboarding page reached the authenticator page, which sends a signed-in user to the dashboard, and the dashboard, Attendance, Activity and Payroll had no check.

- `app/Http/Middleware/EnsureOnboarded.php`, added to the `web` group in `bootstrap/app.php`: a signed-in staff member with `is_onboarded = 0` reaches only `OnboardingController` and Log Out. Every other page goes to the onboarding page; a JSON call gets 403 `{"success":false,"error":"Please complete your onboarding first."}`.
- Back from onboarding: the page adds one history entry and logs out on `popstate`. Where the browser skips that entry, Back reaches the login or authenticator page; opening either of them while not onboarded logs the user out (other sign-in actions, such as an e-mailed link, go on signed out). The login page is now sent with `Cache-Control: no-store` and reloads when the browser shows it from memory, so the server always sees Back.
- The message after leaving the onboarding page, by Back or Log Out: "You have been logged out. Please complete your onboarding the next time you sign in."
- The old checks in the Leave, Claim and Profile controllers stay.

**User manual, new on request.** My Profile has a "User Manual" card under Contact Info with Open (new tab) and Download. The file is `storage/app/private/uploads/Media/Glosev HRMS User Manual.pdf` (setting `hrms.user_manual`); `Media` files open for every signed-in user through `FileController`. The card is hidden when the file is missing. The file is not in Git or in the live package: upload it to the same folder on the server.

Tests: `OnboardingGateTest` (6) and one in `ProfileModuleTest`.

## Leave cancellations and the rejection message (29 December 2026)

**Leave cancellations (B6), new rule on request.** In Java a staff member can ask to cancel an approved leave (status `PENDING_CANCELLATION`), but no page decides it, so the request stays for good and the days stay used. The answer of 29 December: the Superadmin decides, an approved cancellation gets the new status `CANCELLED`, and a leave whose dates have passed counts as taken (`COMPLETED`).

- **Database change (existing table, approved by the user):** `leave_requests.status` is an ENUM, so `CANCELLED` must be added once: `php artisan hrms:add-leave-cancelled-status` (`app/Console/Commands/AddLeaveCancelledStatus.php`). It only appends the value; no row changes. `--dry-run` prints the SQL, and a second run says "already allows CANCELLED. Nothing changed." Run on `hrms_db_laravel` on 29 Dec after a backup (`storage/app/private/backups/hrms_db_laravel_before_cancelled_status_20261229.sql`). The live database gets it with the next full import of the local database (the user's plan, 29 Dec); if the live database is ever updated without an import, run the command before uploading this code, or an approved cancellation fails with an error page.
- **Who and where:** Superadmin only. Audit & Amendments has a new tab "Leave Cancellations" with the number waiting. It lists every `PENDING_CANCELLATION` leave with View Details, Approve and Reject; both buttons ask first. The status filter does not apply to this tab. The HR Admin has no such tab; a direct post gets 403 "Only Superadmin can approve or reject leave cancellation requests."
- **Approve:** the leave becomes `CANCELLED` and its days go back into the balance. **Reject:** it goes back to `APPROVED` and still counts. A decision is possible up to and including the leave's last day.
- **Dates already passed:** whichever button is pressed, the leave becomes `COMPLETED` with "Leave #N has already ended, so it counts as taken. Its status is now Completed." The leave sweep (`LeaveSweepService::completePastLeaves`, run by the scheduled commands and when the admin dashboard, Audit & Amendments or Activity opens) now also turns an undecided `PENDING_CANCELLATION` into `COMPLETED` after its end date. The one such leave in `hrms_db_laravel` (26–28 Dec) becomes `COMPLETED` the first time the sweep runs.
- **Who is told:** the staff member gets a notice on the dashboard ("Leave Cancellation Approved" or "Leave Cancellation Rejected") and an e-mail with the same subject; the Superadmin and HR Admin get the usual security-log e-mail.
- **Shown as "Cancelled"** (grey) in the staff leave history, the Leaves tab of Executive Approvals and Audit & Amendments, the details window, Admin History and Team, with a filter option where the list has one. A cancelled leave no longer blocks a new application on the same days and does not count as the one Hajj leave.
- Files: `app/Services/LeaveCancellationService.php` (new), `Admin\ApprovalController` (approveCancellation, rejectCancellation), two routes `admin.approvals.cancellation.approve|reject`, `ApprovalNotifier::leaveCancellation`, `AdminActionNotifier::leaveCancellationDecided`, `LeaveService` (overlap and Hajj checks), `LeaveSweepService`, and the views named above.

**Rejection message (B41), fixed on request.** On the Approval Hub, rejecting a single leave, claim or activity said "… approved successfully." The request itself was rejected. The page compared the action with `rejected`, but the Reject button sends `Reject` (same in Java, `supervisor_approvals.jsp` line 51). `ApprovalController::index` now accepts both, so the message reads "Leave request rejected successfully." (or Claim, Activity).

Tests: `LeaveCancellationTest` (6, new), `ApprovalModuleTest` and `ChecklistRunTest` (row 8.2) updated; 365 tests pass. Browser check on a temporary copy, 29 Dec: 18 of 18 steps pass (request, tab count, approve with the balance going back, reject, both prompts, badges, phone width, staff history and notices, the Hub reject message).

## Phone layout (29 December 2026)

New on request, after the phone audit in `docs/MOBILE_VIEW_AUDIT.md`. **Desktop is unchanged by rule:** every new style sits inside `@media (max-width: 767px)` (the width where the sidebar becomes a slide-in menu), and the new script only adds attributes and classes, or acts only when that media query matches. Not in Java; no database change, no route change.

- **`public/assets/css/mobile.css`** (new), linked from both layouts and from the standalone pages (sign-up/login, onboarding, admin login, staff calendar).
- **`public/assets/js/mobile-tables.js`** (new), loaded by both layouts. It copies each table's column headings into its cells (`data-label`) and watches for rows added later by AJAX.
- **Tables as cards (`table.m-cards`):** on a phone each row becomes a card. The first column is the card title, the other columns are "LABEL ··· value" lines, and the buttons sit in one row at the bottom. A heading can set `data-m="title|actions|hide|stack|nowrap"`. Used on Leave and Claims history, Activity, the dashboard absences, the HR directory, Finance Payouts, Team (5 tables and the ranking), My Profile assets, Account Activations, Manage Leave, Staff Leave Quota, Reporting Structure, Audit & Amendments and Executive Approvals (8 tables), Performance, Upload Payslips and User Management. Elements hidden with `.hidden` stay hidden.
- **Global History (`table.m-slim`):** too many columns for cards, so on a phone it keeps the table with fewer columns (ID, department, remarks, location, hours and so on are dropped) and dates and status never wrap.
- **Attendance:** on a phone the history shows 15 cards, then "Show more (N more)". The PDF export still includes every row (the cards are hidden with a class, not with `style.display`, which `pdf-utils.js` skips).
- **Everywhere on a phone:** input boxes use 16px text (iPhones no longer zoom in on tap), drop-downs and buttons are at least 40px tall, and the Export/Filter bars wrap instead of running off screen.
- **Single pages:** the Performance bar chart lies on its side on a phone; the Finance and Approvals tab bars scroll in one line; the admin e-mail banner shows "No security e-mails yet." on a phone; `admin/leave-balance` gets the viewport tag it lacked; the sign-up hint is one sentence; Who's In names wrap to 2 lines instead of being cut.
- **Not changed:** "+ + Add Asset" on My Profile still shows two plus signs on desktop (the phone hides the extra icon). Changing it on desktop was outside this task.
- **Checked:** every page photographed at 390 × 844 before and after, and at 1366 × 900 with the code before (`git archive HEAD`) and after, compared pixel by pixel: 87 of 95 identical; the 8 others differ only in parts that move by themselves (clocks, the authenticator QR code, the map, an animated dot) and, on Login, the browser's saved-password fill in the "before" run. 371 tests pass.

## One account per browser, and the stale-tab guard (30 December 2026)

**Changed on request.** The user signed in as Finance, CEO and Superadmin in tabs of one browser, locally and on the live site. The CEO's menu showed admin links, and a tab kept showing the account it was opened with after another tab signed in as someone else. Cause: a browser holds one session for all its tabs; the session held a staff login and an admin login side by side, and the staff menu showed admin links whenever any admin was signed in. The user asked for the behaviour of large business web apps instead: one account per browser, a menu built only from that account, and tabs that notice a change.

1. **The menu follows the signed-in account only** (`partials/sidebar.blade.php`). Global History and Performance Summary appear on the staff menu only when the staff account itself is a Superadmin (staff login), never because an admin is signed in elsewhere in the browser.
2. **Signing in replaces the other login** (`AuthController::signIn`, `Admin\AuthController::confirmAuthenticator`). A staff sign-in ends an admin login in that browser and the other way round. Admin **Log Out** now ends the whole session (it used to keep a staff login). Someone who needs a staff and an admin account at the same time uses two browser profiles.
3. **Stale tabs:**
   - Every sign-in issues a new form token.
   - **Server:** Laravel 13 accepts forms and requests from the site's own pages without checking the token (`Sec-Fetch-Site: same-origin`). `app/Http/Middleware/PreventStaleTabRequests.php` takes the place of Laravel's `PreventRequestForgery` in the web group. A request that carries a token must carry the current one; a request without a token is judged as before. All forms send `@csrf`, and the four script POSTs (Finance payout and block, the two notification calls) send `X-CSRF-TOKEN`.
   - **Refused request (HTTP 419, `bootstrap/app.php`):** nothing is saved. A form lands on the current account's dashboard (staff or admin) with "Nothing was saved. This page was out of date because the account in this browser changed in another tab or window. You are now signed in as NAME. Please check and try again." A script gets the same message as JSON (`success: false`, `stale: true`). Signed out: the login page with "Your session has expired. Please try again." as before.
   - **Browser:** `partials/session-guard.blade.php`, included by both layouts, the onboarding page and `admin/leave-balance`, marks each signed-in page with a marker of its account (an HMAC, not the id). `public/assets/js/session-guard.js` asks `GET /session/identity` (`SessionIdentityController`, `App\Services\SessionIdentity`) which account is signed in whenever the user returns to the tab. If it differs, a notice covers the page and the page behind takes no clicks or keys:
     - account changed: "You switched account in another tab … now signed in as NAME", button **Go to my dashboard**;
     - signed out: "You signed out in another tab", button **Go to sign in**.

     Signed-out pages carry no marker.
- No database change, no `.env` change. Nothing changes on screen unless the account changed in another tab.
- Tests: `OneAccountPerBrowserTest` (8, new). `LoginModuleTest::test_admin_login_and_logout_keeps_separate_staff_login` became `test_admin_login_replaces_the_staff_login_and_logout_ends_both`. 379 tests pass.
- **Browser check** on a temporary copy, 30 Dec: 20 of 20 steps pass:
  - Finance and CEO in two tabs: the notice names the CEO, and there is no notice when nothing changed.
  - A stale form and a stale script request are refused, and the CEO stays signed in.
  - An admin sign-in ends the CEO login; the notice's button leads to the admin dashboard.
  - Sign-out in another tab shows the signed-out notice.
  - No script errors.

## Open questions

| # | Question | Suggested answer |
| --- | --- | --- |
| Q6 | Which Manage Leave branch is the intended system? | **Answered (2026-12-16):** `feature/el-to-ul-split`; converted in module 19 |
| Q7 | Should annual leave default be 14 or 18? Should balances be enforced? | **Answered by the branch (module 19):** 18, and enforced |
| Q8 | Does the hosting plan allow cron jobs? Which PHP version? | Needed before module 16 |
| Q10 | What should "KPI" cover? | The performance dashboard and AI insights; no new scoring |
| Q11 | Are the duplicate JSPs (`claim/claim.jsp`, `finance_payouts.jsp`, both `audit_amendments.jsp`) dead? | Do not port them |
| Q12 | Are existing bookmarked URLs required? | Keep the short paths; redirect the `.jsp` ones |
| Q21 | An authenticator app (Google or Microsoft) is to replace the e-mailed activation code. Where is the QR code shown, and when is a code asked for? | **Answered (2026-12-26):** on a page behind a link in the approval e-mail; a code at every sign-in, including the admin portal. Built, see "Authenticator app" |
| Q22 | Approving a forgotten clock-out on the admin Approvals page always sets the day to `PRESENT` (B14), even when the clock-in was after 09:15, so its late time leaves the "Late Attendance" total. The approve button on the Team page keeps `LATE`. Which one is right? | **Answered (2026-12-26):** keep `LATE` in both. Done, see "Dashboard: late attendance box" |

## Encrypted uploaded files (B24, files)

- Personal documents in `Claim/`, `Leave/`, `Employees/`, `Payroll/`, `Payout/` of the private uploads folder are encrypted at rest (Laravel AES-256 with `APP_KEY`; `app/Services/FileVault.php`). `Media/` (login image) stays plain.
- New uploads (onboarding IC/CV, MC slips) are encrypted when saved. `FileController` decrypts when a logged-in user opens a file. Who can open a file did not change (P6); file names and paths stored in the database did not change.
- Files without the header still open, so old plain files keep working until converted: `php artisan hrms:encrypt-files [--dry-run] [--no-backup]` (safe to repeat). Run on 2026-12-15 on the dev uploads folder: 53 files converted; plain backup copies in `storage/app/private/backups/uploads-before-encryption-*` (delete after checking).
- Go-live: run the command once on the production uploads folder. Losing `APP_KEY` makes these files unreadable. The Java app cannot read them. Later modules that save files (claims, payroll, payout) must use `FileVault::store()`.
