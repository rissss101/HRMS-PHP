# Java HRMS and Laravel HRMS compared

As of 16 December 2026. Based on the source code; the Java system was not run.

**Java** = `hrms-java/HRMS/`. **Laravel** = `hrms-laravel/`.

**Note on the Java version:** the Java work is on two unmerged branches. The checked-out `feature/ai-analytics-fairness` has the newer AI review; `feature/el-to-ul-split` has Manage Leave and the new balance rules. No single Java build has both. Laravel contains both.

## 1. Technology

| Area | Java | Laravel |
| --- | --- | --- |
| Language, framework | Java Servlets and JSP, NetBeans/Ant | PHP 8.3+, Laravel 13 |
| Server | Tomcat | Apache or similar; shared hosting works |
| Database | MySQL, hand-written JDBC | Same tables; Eloquent and SQL |
| Views | JSP and JSTL | Blade |
| Sign-in | Session checks in each page; no filters | Two guards (staff, admin) and middleware |
| Scheduled work | Threads inside Tomcat | One cron entry and Laravel scheduler |
| E-mail | JavaMail, background threads | Laravel Mail, sent after the response |
| Server PDF | iText | dompdf |
| Settings | `config.properties` | `.env` |
| Tests | 2 files (AI analytics) | 182 tests across the modules |

## 2. Folders

| Purpose | Java | Laravel |
| --- | --- | --- |
| Request handling | `src/java/com/glosev/hrs/controller/` | `app/Http/Controllers/` |
| Database access | `…/dao/` | `app/Services/`, `app/Models/` |
| Data objects | `…/model/` | `app/Models/` |
| Business logic | `…/service/`, `…/util/` | `app/Services/` |
| Scheduled jobs | `util/*Scheduler.java` | `app/Console/Commands/`, `routes/console.php` |
| URL mapping | `@WebServlet`, `web.xml` | `routes/web.php` |
| Pages | `web/*.jsp` | `resources/views/` |
| CSS, JS, images | `web/assets/` | `public/assets/` |
| Configuration | `src/java/config.properties` | `config/`, `.env` |
| Libraries | `web/WEB-INF/lib/*.jar` | `composer.json`, `vendor/` |
| Uploaded files | `Upload/` (inside the project) | `storage/app/private/uploads/` |
| Database scripts | `DB Patch/` | none (tables unchanged) |
| Build output | `build/`, `dist/` | none |

## 3. File by file

### Controllers

| Java servlet | Laravel |
| --- | --- |
| `AuthController` | `AuthController` |
| `admin/AdminAuthController` | `Admin/AuthController` |
| `FileServlet` | `FileController` |
| `NotificationController`, `NotificationAcknowledgeController` | `NotificationController` |
| `ProfileController` | `ProfileController` |
| `onboarding/OnboardingController` | `OnboardingController` |
| `attendance/AttendanceController` | `AttendanceController` |
| `leave/LeaveController` | `LeaveController` |
| `DocumentUploadController` | `DocumentUploadController` |
| `activity/ActivityController` | `ActivityController` |
| `claim/ClaimController` | `ClaimController` |
| `claim/PayoutController` | `PayoutController` |
| `ApprovalController` | `ApprovalController` |
| `admin/AdminApprovalsController` | `Admin/ApprovalController` |
| (none; `dashboard.jsp` did the work) | `DashboardController` |
| `TeamController` | `TeamController` |
| `admin/AdminDashboardController` | `Admin/DashboardController` |
| `admin/ToggleUserStatusServlet` | `Admin/UserController` |
| `api/StaffByDeptController` | `Api/StaffByDeptController` |
| `PayrollController` | `PayrollController` |
| `admin/UploadPayslipController` | `Admin/PayslipController` |
| `HrDirectoryController` | `HrDirectoryController` |
| `DocumentViewController` | `DocumentViewController` |
| `CalendarController` | `CalendarController` |
| `admin/SuperadminHistoryController` | `Admin/HistoryController` |
| `admin/AdminPerformanceController` | `Admin/PerformanceController` |
| `AIInsightsController` | `AiInsightController` |
| `AnalyticsController` (empty) | not ported |
| `ManageLeaveController` (leave branch) | `Admin/ManageLeaveController` |
| `LeaveBalanceAdminController` (leave branch) | `Admin/LeaveBalanceController` |

### Data access, services and utilities

| Java | Laravel (`app/Services/` unless shown) |
| --- | --- |
| `UserDAO` | `UserRegistrationService`, `PasswordService`, `ProfileService`, `OnboardingService` |
| `ApprovalDAO` | `ApprovalService`, `AdminApprovalService`, `LeaveSweepService`, `ActivityService`, `ReportService` |
| `NotificationDAO` | `NotificationService` |
| `AssetDAO`, `StatutoryDAO`, `BankAmendmentDAO`, `DocumentDAO` | `ProfileService`, `OnboardingService` and their models |
| `attendance/AttendanceDAO` | `AttendanceService` |
| `leave/LeaveDAO` | `LeaveService` |
| `claim/ClaimDAO`, `claim/PayoutDAO` | `ClaimService`, `PayoutService` |
| `TeamDAO`, `admin/AdminDAO` | `TeamService`, `AdminService` |
| `PayrollDAO`, `PayslipDAO` | `PayrollService` |
| `HrDirectoryDAO` | `HrDirectoryService` |
| `CalendarDAO` | `CalendarService` |
| `StaffQuotaDAO`, `LeaveBalanceService`, `EmergencyLeaveSplit`, `HolidayManagementService` | `LeaveBalanceService`, `Balance`, `EmergencyLeaveSplit`, `LeaveSplit`, `HolidayManagementService` |
| `ConflictDetectionService` | `ConflictDetectionService` |
| `GeminiAnalyticsService`, `AnalyticsMetrics` | `AiInsightService`, `AiDataset`, `AiReview`, `AnalyticsMetrics`, `PerformanceService` |
| `ReminderService` | `ReminderService` |
| `EmailService`, `EmailUtility` | `EmailService`, `RecipientResolver`, `*Notifier`, `app/Mail/HtmlNotification` |
| `HolidayAPIService` | `HolidayService` |
| `ReminderScheduler` | `ApprovalReminderService`, `LeaveSweepService` and commands |
| `CashAdvanceScheduler` | `CashAdvanceService` and command |
| `PasswordUtil` | `PasswordService` |
| `AppConfig`, `DBConnection`, `SimpleJson` | built into Laravel |
| (none) | new: `TeamRankingService`, `LoginThrottle`, `FileVault` (encryption), `AdminContext`, `PdfExport` |

### Models

The 16 Java models map to models of the same name in `app/Models/`, except `CalendarEntry` and `CachedAIInsight`, which are plain data inside their services. Laravel adds `Department`, `Role`, `LeaveBalance`, `UserDocument`, `Authenticator` and `CashAdvanceSettlement`.

### Pages

| Java JSP | Laravel view (`resources/views/`) |
| --- | --- |
| `auth.jsp`, `auth/*.jsp`, `login.jsp` | `auth/index` |
| `admin/login.jsp` | `admin/login` |
| `components/`, `includes/`, `admin/components/` | `layouts/`, `partials/` |
| `dashboard.jsp` | `dashboard/index` |
| `profile.jsp` | `profile/index` |
| `onboarding/onboarding.jsp` | `onboarding/index` |
| `attendance/attendance.jsp` | `attendance/index` |
| `leave/leave.jsp` | `leave/index` |
| `activity/activity.jsp` | `activity/index` |
| `claim/claims.jsp` | `claim/index`, `claim/_row`, `claim/_legs`, `claim/_advance` |
| `supervisor_approvals.jsp` | `approvals/index` |
| `admin/approvals.jsp` | `admin/approvals/index` |
| `finance/payouts.jsp` | `finance/payouts` |
| `team.jsp` | `team/index`, `team/_ranking` (new) |
| `admin/dashboard.jsp`, `admin/user-management.jsp` | `admin/dashboard`, `admin/user-management` |
| `payroll.jsp`, `admin/upload_payslips.jsp` | `payroll/index`, `admin/upload-payslips` |
| `hr_directory.jsp` | `hr/directory`, `hr/profile-pdf`, `hr/document-missing` |
| `tv_calendar.jsp` | `calendar/index` |
| `superadmin_history.jsp` | `admin/history` |
| `admin/performance_dashboard.jsp` | `admin/performance` |
| `manage_leave.jsp`, `staff_quota.jsp` | `admin/manage-leave`, `admin/partials/staff-quota` |
| (leave balance servlet output) | `admin/leave-balance` |
| `claim/claim.jsp`, `finance_payouts.jsp`, `audit_amendments.jsp` (copies) | not ported |
| Redirect stubs (`leave.jsp`, `claim.jsp`, …) | routes; old addresses still open |

### CSS and JavaScript

All four stylesheets and the scripts are copied unchanged, except `auth.js` (allowed e-mail domains come from settings), `onboarding.js` (account number rule), and `claim.js` and `details-modal.js` (mileage stops, cash advance settlement). New: `team-ranking.js`.

## 4. Functionality

**Same** = behaves as Java. **Changed** = differs on your request or for security.

| Feature | Java | Laravel | Verdict |
| --- | --- | --- | --- |
| Staff and admin login | Unsalted SHA-256, no limit | bcrypt on next login; 5 wrong tries block 1 minute; then a code from an authenticator app (staff accounts from before 26 December 2026: password only) | Changed |
| Registration | Rejects every e-mail address (bug); activation code by e-mail | Accepts configured domains; passwords of 14 characters or more; Superadmin approves; activation by scanning a QR code | Changed |
| Forgot password | Panel without a server side | E-mailed link, 60 minutes, works once | New |
| Notifications, e-mail | Acknowledge works signed out | Needs login | Changed |
| Dashboard messages | Yellow box, "Update Profile" on all, stays until closed | Card by message type with a matching button; gone at the next sign-in | Changed |
| Profile, onboarding | Account number rules differ; numbers in plain text | 10–16 digits; encrypted; one pending request, cancellable | Changed |
| Attendance | Office fallback when location fails; anyone can approve a correction | No clock-in without location; Office inside the chosen office (HQ Office and PDN 150 m, Polisas 500 m), each with its own hours and two shifts at PDN; an office area also at clock-out; corrections approved by Superadmin only | Changed |
| Leave types, notice, Hajj, unpaid limit | As coded | Same, and edits are re-checked | Changed |
| Leave balances | AL 14 or 18; no check | AL 18 + up to 3 carried; AL/MC refused over balance; EL over balance becomes Unpaid | Same as leave branch |
| Manage Leave (holidays, quotas) | Leave branch only | Included | Same as leave branch |
| Staff activity | Attachments open without login | Login needed, encrypted | Changed |
| Claims | Total trusted from browser; mileage has two points | New totals recalculated on server; one-way mileage up to 10 points | Changed |
| Cash advance | Paid after the receipt, always the full amount; three weekly warnings, then flagged | Purpose Purchase (48 hours) or Outstation (2 weeks); Finance pays it first; settled on the actual amount used; flagged once, right after the deadline | Changed |
| Staff approvals | No ownership check; self-approval possible; CEO queue empty | Only the applicant's own supervisor; no self-approval; CEO-level applications to HR; CEO sees direct reports | Changed |
| Admin approvals | Attendance approve/reject fails in the database; HR Admin can decide any id as "CEO" | Works, Superadmin only; CEO decisions for CEO-level applicants only | Changed |
| Finance payouts | Open to ordinary staff and every admin | Finance department only (no admin login); payment can be blocked; unused advance money is deducted from later claims or recorded as repaid | Changed |
| Dashboard | — | Same layout; decimals on balances; new box "Late Attendance" with this year's total | Changed |
| Team | — | Same, plus the chart "Team Ranking" (claims, leave by type, lateness) with the details of one person | Changed |
| Admin console | Activate/deactivate fails in the database | Works; every action is e-mailed to the admins, leave and claim amendments also to the HOD and the staff member | Changed |
| Admin account | No page; e-mail address fixed in the code | My Profile: notification e-mail, password, authenticator app | New |
| Payroll | — | Same rules; CSRF protection | Same |
| HR directory, IC/CV | Any staff can read everyone | HR and Superadmin only | Changed |
| Public calendar | No login | Same, script injection closed | Same |
| Scheduled jobs | Run while Tomcat runs | Cron | Same rules |
| History reports | — | Same | Same |
| Performance Summary | HR department, roles 3 and 4, admins | HR Admin and Superadmin only | Changed |
| AI insights | Any manager, any employee; invented scores on error | Supervisors: direct reports; error message on failure | Changed |

## 5. Limitations

### In both systems

- Permission gaps in files, payslip upload and the public calendar. (Payout and approval gaps were closed in Laravel on 16 December 2026.)
- Pending leave does not reserve balance.
- Some lists are not paged and will slow down as data grows.
- Pages load Tailwind, fonts and chart libraries from public sites, so they need internet access.
- Opening some pages changes data (expiry and conversion of old requests).

See `OPEN_BUGS_AND_FIX_PLAN.md`.

### Only Java

- Security holes: unsalted passwords, no CSRF protection, uploads served without login, plain-text bank and tax numbers, script injection in several pages, keys inside a tracked build file.
- Needs a Java application server.
- Upload folders are fixed Windows paths.
- No screen to process leave cancellation requests. (Laravel: the Superadmin decides them since 29 December 2026; an approved one becomes `CANCELLED`.)

### Only Laravel

| Limitation | Effect |
| --- | --- |
| Not checked in a browser (modules 2–19) | Layout or script faults may remain |
| No real Gemini call, SMTP delivery or cron run yet | Test on the server before go-live |
| Reminders need cron | Without it, reminders and conversions run late or not at all |
| Separate database from Java | Entries in one system do not appear in the other |
| Java cannot read Laravel's encrypted numbers and files | No switching back without converting data |
| Losing `APP_KEY` makes encrypted data unreadable | Back it up |
| PHP upload limits default to 2 MB | Must be raised on the host |
| Server-side PDF layout differs from iText | Cosmetic |
| File names are case-sensitive on Linux | Check old file paths after moving |

## 6. Before go-live

1. Complete the browser checklist.
2. Decide the Wave 1 items in the bug plan.
3. Set up HTTPS, cron, mail, upload limits, `curl.cainfo`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`. Set `APP_TIMEZONE=Asia/Kuala_Lumpur`, and run `SELECT NOW()` in phpMyAdmin: it must show Malaysian time, because clock-in times come from the database clock.
4. Run the two leave database scripts on production, then `hrms:add-payment-block`, `hrms:add-authenticator-table` (without this table nobody can sign in), `hrms:add-cash-advance-table` (without it the Claims, Approvals and Finance Payouts pages fail), `hrms:encrypt-financial-data` and `hrms:encrypt-files`.
5. Remove or disable the test accounts: staff accounts from before 26 December 2026 sign in without an authenticator code. Each admin signs in once and saves their e-mail on My Profile; until then they get no security e-mails.
6. Back up `APP_KEY`; rotate the real keys.
7. Copy a fresh Java database and `Upload/` folder into Laravel; do not run both systems' reminders on the same people.
