# Open bugs and fix plan

As of 21 December 2026, Laravel HRMS. IDs match `MIGRATION_PLAN.md`. Fixed items are not listed.

**Where these come from:** almost all were copied from the Java system on purpose, so that behaviour stayed the same. They come from reading the code, from automated tests and from the browser run of 21 December 2026.

**Columns:** *Decide?* = **Yes** when the fix changes a rule or who can do something, so it needs your approval first. *Size*: S = one place, M = a few files, L = new screen or process.

## Summary

| Wave | What | Items | Needs your decision |
| --- | --- | --- | --- |
| 0 | Safe fixes: messages, display, error text, package updates | 16 (B41 fixed 29 Dec) | No |
| 1 | Access and permission risks | **Done** (4 fixed, 2 accepted) | |
| 2 | Money and leave accuracy | **Done** (12 fixed) | |
| 3 | Missing or broken features | 11 (B6 fixed 29 Dec) | Some |
| 4 | Reporting, speed and minor | 22 | Some |

**Fixed on 16 December 2026 at your request** (removed from the tables below): P1 payouts are Finance department only; P3 and B9, B16, B46 only the applicant's own supervisor decides, nobody approves their own application, CEO-level applications go to HR; P4 attendance corrections are Superadmin only; N1 no internal error text; N2 payouts are recorded under the Finance staff member. Details: `MIGRATION_PLAN.md`, "Rules changed on 16 December 2026".

**Fixed on 21 December 2026:** Waves 1 and 2, the registration approval, and B65. Details: `MIGRATION_PLAN.md`, "Rules changed on 21 December 2026".

Recommended order: 0 (quick), then 3 and 4. Each fix gets an automated test, is noted in the migration plan under "Logic changed on request", and is re-checked with the matching row of the browser checklist.

## Most critical bugs for real users

What is still open and most likely to hurt staff who use the system daily, ranked by impact. The earlier ranks 1 to 8, 11 and 12 were closed on 21 December 2026; B93 and B96 on 22 December 2026; B6 on 29 December 2026.

| Rank | ID | Impact on real users | Why it is critical | Wave |
| --- | --- | --- | --- | --- |
| 1 | B98 | Mileage claims cannot be made on the live site until its address is added to the Google Maps key | The distance cannot be typed | New |
| 2 | B92 | Outdated Symfony and Guzzle packages have known security holes; one lets a crafted upload point at any file on the server | This app takes uploads from every employee | 0 |
| 3 | B3 | A password-reset flag sends users to a missing page; no "forgot password" | Locked-out users cannot get back in without developer help | 3 |

**Before go-live, at minimum:** all three, and the data change under "Answer to 1" on the live database.

## Found in the browser run of 21 December 2026

Details: `BROWSER_TEST_CHECKLIST.md`. *Origin*: **Conversion** = our Laravel version differs from Java; **Java** = the same in the old system; **Setup** = a setting, not code.

| ID | Severity | Bug | Origin | Fix plan | Decide? | Size |
| --- | --- | --- | --- | --- | --- | --- |
| B93 | High | **Fixed 22 Dec.** Bulk payslip upload saves only the last ticked employee. The others get nothing | Conversion | Name the tick boxes `selectedEmployees[]` in the page and in `payroll.js` | No | S |
| B98 | High | The Google Maps key accepts `localhost:8080` only, so mileage claims fail at `localhost:8000` and will fail on the live site | Setup | Add both addresses to the key in Google Cloud Console (yours to do) | No | S |
| B96 | High | **Fixed 22 Dec (logic change).** The purchase item amount starts as `0.00`. Clicking in and typing adds to the zeros: 4.50 can become 0.0045 or 4500.00 | Java | Start empty with a `0.00` placeholder, also for new lines in the Edit claim window | Yes, approved | S |
| B94 | Medium | **Fixed 22 Dec.** "Export to PDF" on Attendance never works | Conversion | Load the two PDF scripts, as the Java page does | No | S |
| B97 | Medium | **Fixed 22 Dec (logic change).** A meal, purchase or medical claim without a receipt is blocked with no message | Java | Show "A receipt is required…" by the upload box | Yes, approved | S |
| B101 | Medium | Holidays of other states count as non-working days, e.g. Good Friday and Harvest Festival, so leave on those days is not charged | Java | Remove them once a year in Manage Leave, or keep a list of states to ignore | Yes | S |
| B95 | Low | **Fixed 22 Dec.** The welcome message after onboarding is not shown | Conversion | Show the message on the dashboard | No | S |
| B99 | Low | On the attendance page the address lookup often runs before Google Maps has loaded, so "Location Verified (Maps API Offline)" is saved. Retry fixes it | Java | Wait for Maps before looking up the address | Yes | S |
| B100 | Low | **Fixed 22 Dec.** No screen changed an employee's role; only the server side existed | Java | User Management → Reporting Structure → Change sets the role and supervisor | Yes | S |
| B102 | Low | **Fixed 22 Dec.** After a single payslip upload from the admin Dashboard the result message was lost (sent as `adminSuccess`, read as `success`) | Java | Found during the admin tidy-up; see the migration plan | No | S |
| B103 | Low | **Fixed 28 Dec.** On the admin Approvals page a claim waiting for payout had the badge "Rejected" | Java | Shows "Approved" | No | S |
| B105 | Low | On a phone the employee list of the AI panel on the Team page is wider than the screen when a name is long | Java | Limit the list to the width of the screen | No | S |
| B104 | Low | On Finance Payouts the dark background behind a pop-up leaves a strip of 24 pixels free at the top | Java | Take the pop-ups out of the page's line spacing | No | S |
| B106 | Low | **Fixed 28 Dec.** On Audit & Amendments the Superadmin sees the claims, leaves and trips of all staff, but the page calls them "CEO ..." and shows "Chief Executive Officer" under every name | Java | Show the department under the name and leave "CEO" out of the titles for the Superadmin | No | S |
| B107 | Low | **Fixed 28 Dec.** On the approvals page an `INCOMPLETE` cash advance (receipt overdue) shows as "Pending" and has no Approve or Reject button, so it looks as if a button is missing | Java | Show "Incomplete" in its own colour | No | S |
| B110 | High | **Fixed 29 Dec (logic change). Found at PDN the same day.** Office clock-in refused with "Out of Office Range: GPS coordinates are required for Work from Office punch-in." The phone sent no position, so the distance was never checked. The page asks for the position once, when it opens (10-second limit), and "Clock In Now" sends the form at once without waiting for it. Reproduced in Edge with simulated positions: pressed while the box still says "Fetching location...", location blocked, or no GPS fix. After the error the page reads the position again, so the address shows under the red message and the position looks fine; pressing again then works. The three office areas themselves work | Java | "Clock In Now" (and Enter in the remark box) reads the position first and sends only when it has it; otherwise the page says why and nothing is sent. 20-second limit, a position of the last 30 seconds is reused | Yes, approved | S |
| B109 | High | **Fixed 29 Dec.** A new user can skip onboarding: Back on the onboarding page reaches the dashboard, and Attendance, Activity and Payroll open without the form. Only Leave, Claim and Profile checked it | Java | Every page except onboarding sends them back; Back signs them out | Yes, approved | S |
| B108 | Medium | **Fixed 28 Dec.** On the approvals page a leave that is `COMPLETED` (approved and taken) has the badge "Rejected"; so do `PENDING_CANCELLATION` and other statuses the badge does not know. It shows under All Records, so mostly for the Superadmin (135 of 158 leaves in `hrms_db_laravel`) | Java | Show the real status | No | S |

## Wave 1: access and permission risks (done)

P6, P9, P5 and P10 are **fixed** (21 December 2026). P8 and P7 are **accepted by the stakeholder** and stay as they are.

| ID | Severity | Bug | Fix plan | Decide? | Size |Remark|
| --- | --- | --- | --- | --- | --- |
| P6 | High | Any signed-in user can open payslips, receipts and MC slips by address | Per-folder rules: owner, their approver, HR, Finance for payouts | Yes | M |User can only open for their own only payslip, receipt and MC slips, but hr admin can view other user payslip due to it is their job to upload the payslip|

| P8 | High | The public calendar shows names and leave types, including medical | Require login, or show only "On leave" when signed out | NO | S |Let it be because this is the requirement from stakeholder and i already double check it|

| P9 | High | Any HR department member or role 3/4 can upload or overwrite anyone's payslip | Restrict to HR Admin | Yes | S |The job to upload and overwrite the payslip is limit to admin hr only|

| P5 | High | Any signed-in staff can open the user-management list | Restrict to admins | Yes | S |Any staff should not be able to access any admin page|

| P10 | High | The performance page is open to anyone in HR or with role 3 or 4 | Restrict to HR Admin, Superadmin, CEO | Yes | S |Another role that able to see the performance page is HOD. **Since 28 Dec 2026: admins only (your decision)**

| P7 | High | Distance, WFH/Outstation and edited claim amounts are self-declared | Recalculate edited amounts on the server; require approval for WFH/Outstation | NO | L |Let it be because i already double check it against requirement and stakeholder

## Wave 2: money and leave accuracy (done)

All 12 are **fixed** (21 December 2026).

| ID | Bug | Fix plan | Decide? | Size | Remark|
| --- | --- | --- | --- | --- |
| B7 | Medical limit ignores claims awaiting payout, so RM 300 can be exceeded | Include `AWAITING_PAYOUT` in the total and the charts | Yes | S |
| B88 | Pending AL/MC requests do not reserve balance | Subtract pending days when checking a new request | Yes | M |
| B89 | Admin amendment is not checked against the AL/MC balance | Apply the same balance check, with an explicit override | Yes | S |
| B37 | Editing a claim can leave the total different from its tolls or items | Edit the lines and recalculate the total | Yes | M |
| B38 | The server does not require a claim receipt | Require it on the server for the types that need it | Yes | S |
| B8 | An unapproved cash advance can skip stage 1 by uploading a receipt | Accept receipts only from `APPROVED` or `INCOMPLETE` | Yes | S |
| B43 | Claim decisions have no transaction; an approved advance can still be rejected | Lock the row; allow only pending states | Yes | S |
| B77 | Never-approved advances get missing-receipt warnings and a penalty | Run warnings on approved advances only | Yes | S |
| B51 | The total shown when paying is not compared with the stored total | Send the shown total; refuse if it differs | No | S |
| B86 | An admin login with no staff account is analysed under an unrelated employee's ID | No self-analysis without a staff account | No | S |
| B72 | A payslip for a non-existent employee saves the file with no record | Check the employee exists first | No | S |
| B68 | A second EA form under another month adds a duplicate | Ignore the month for EA forms | Yes | S |

Please execute wave 1 and wave 2 first, then help me figure below things out :
1. I noticed this from early in the beginning where my role and department setting in the database is a little bit confusing. my idea was there was two table which is department(HR,Finance,Marketing,Sales and Technical) and a role (Staff, HOD, CEO(the only on boss in the current company)). So there so many misunderstanding in the codebase logic due to this role/department clash.
2. The registration logic is not completed yet, i leave it to the end to fix it. The domain that allowed to register and login into this system is only @glosev, currently any domain can login due to testing. so during the registration 

### Answer to 1: roles and departments

**Your decisions (21 December 2026):**

| Question | Your answer | State |
| --- | --- | --- |
| Who is the CEO? | One person, the director: user ID 8 | Done |
| HR staff and HR HOD | Same access for now: every HR employee can read all staff information, including the HR HOD's. The HR HOD approves the HR staff's requests. HR Admin keeps its current functions | Already worked this way; now covered by a test |
| Department without a HOD | Its staff report to the CEO. A new HOD reports to the CEO and takes over the department | Done |

What the code does now:

- A second active CEO cannot be appointed, and a Supervisor who registers in Management is no longer treated as one.
- When a HOD is disabled or gets another role, their staff report to the CEO. When a new HOD is activated, the staff move to that HOD.
- The manager is worked out again at activation, because the department may have changed while the registration waited.

**Data change, run on the development database on 21 December 2026** after a backup. Any other copy, such as the live database, needs it too (back up and check the IDs first):

```sql
UPDATE users SET role_id = 6, manager_id = NULL WHERE id = 8;      -- the CEO gets the CEO role
UPDATE users SET manager_id = 8 WHERE manager_id = 10034;          -- the test CEO's staff report to the CEO
UPDATE users SET account_status = 'DISABLED' WHERE id = 10034;     -- the test CEO account
UPDATE users SET manager_id = 8 WHERE id = 10011;                  -- Finance has no HOD, so its employee reports to the CEO
```

The rest of this section is the earlier proposal to rename and remove roles and departments. It is **not** approved and nothing of it has been changed.

**You are right, and it does cause wrong behaviour.** What the database holds today:

| Your idea | Database today |
| --- | --- |
| Roles: Staff, HOD, CEO | Staff (1), **Supervisor** (2), **HR** (3), **Boss/Supervisor** (4), **Superadmin** (5), CEO (6) |
| Departments: HR, Finance, Marketing, Sales, Technical | HR (1), Finance (2), Sales (3), Technical (4), **Administration** (5), **Management** (6). No Marketing |

What goes wrong because of it:

1. **CEO has three definitions:** role 6, role 4, or "a Supervisor in Management with no manager" (used at registration).
2. **"No manager" is treated as CEO level.** The one Finance employee has no manager, so that person's leave and claims go to HR like the CEO's. **Changed 22 Dec (stakeholders):** staff with no manager are now decided by the CEO; only the CEO tier goes to HR Admin.
3. **HR has three definitions:** role 3, the HR department, and the HR Admin portal account. Each page checks a different mix. A normal employee in the HR department can open the HR directory, but cannot decide CEO applications.
4. **HOD is stored as "Supervisor".** Code that looks for a role named "HOD" finds nobody.
5. **IDs are written into the code** (department 1 = HR, 2 = Finance, 6 = Management).

Proposed target: the *role* says how senior someone is, the *department* says what they work on.

| Now | Becomes |
| --- | --- |
| Role 2 Supervisor | Renamed **HOD** |
| Role 3 HR | Retired: such a user becomes **Staff or HOD in the HR department** |
| Role 4 Boss/Supervisor | Retired (no user has it) |
| Role 5 Superadmin | Retired as a staff role (no user has it); Superadmin stays an admin portal account |
| Role 6 CEO | Stays; one person only |
| Department Administration | Removed (no user has it) |
| Department Management | Kept for the CEO only, or the CEO has no department |
| Department Marketing | Added |

In the code, one class would answer "is this person CEO, HOD, HR or Finance?", and every page would ask it. A missing manager would become a data error to fix, not "CEO level".

**Needed from you:** approval. This changes rows in `roles`, `departments` and `users`, so it also needs a backup first.

### Answer to 2: registration and login domain

- **Registration already refuses** other domains: `.env` has `ALLOWED_EMAIL_DOMAINS=glosev.com`.
- **Login does not check the domain.** That is a small change, but three working accounts use gmail.com, two of them Supervisors in Management. They would be locked out, so their e-mail addresses must change first.
- **Registration approval (done, 21 December 2026):**
  1. The user registers with a `glosev.com` address. The account is locked and no code is sent.
  2. The Superadmin sees it on the **Activations** page (`/admin/activations` since 22 December 2026; the count is in the menu and on the Dashboard) and presses **Approve**.
  3. The user receives a 6-digit code and a link by e-mail, enters the code, and can sign in.

  "Resend Code" sends a new code. The normal Enable button does not work on such an account, so the approval and the code cannot be skipped. If the e-mail cannot be sent, the registration stays waiting.
- **There is no Reject button**, because you did not ask for one. An unwanted registration stays in the list, locked.
- **E-mail must work before go-live:** the development copy only writes e-mails to a log file (`MAIL_MAILER=log`).

## Wave 3: missing or broken features

| ID | Bug | Fix plan | Decide? | Size |
| --- | --- | --- | --- | --- |
| B6 | **Fixed 29 Dec.** Leave cancellation requests have no screen; they stay `PENDING_CANCELLATION` and still use balance. **Traced 29 Dec:** nobody is told of the request; no page lists it with a button (Executive Approvals only shows the badge); the nightly sweep skips it, so it stays after the dates pass; the staff member cannot withdraw it; and it counts as leave taken for the balance and Team ranking while the calendar, Team, Attendance and Performance treat the person as at work. 1 such leave in `hrms_db_laravel` (26–28 Dec 2026, already past) | Done: a Superadmin tab "Leave Cancellations" on Audit & Amendments. Approve makes the leave `CANCELLED` (new status) and gives the days back; Reject keeps it approved; a leave already ended becomes `COMPLETED`. See `MIGRATION_PLAN.md` | Yes, answered: the Superadmin | L |
| B17 | Past approved leave cannot be amended; a late MC check expires it | Allow amending `COMPLETED` leave; keep MC verification open | Yes | M |
| B3 | A password-reset flag sends the user to a page that does not exist; no "forgot password" | Build reset by e-mail link | Yes | L |
| B36 | Claims page shows only the 10 newest | Add page links | No | S |
| B35 | The "incomplete cash advance" banner never appears | Test for `INCOMPLETE` | No | S |
| B11 | The dashboard payslip upload form does nothing | Remove it, or point it at the upload page | No | S |
| B47 | Claim amendment offers types the database refuses | Offer only valid types | No | S |
| B48 | HR Admin sees bank approve/reject buttons that answer 403 | Hide them from HR Admin | No | S |
| B60 | HR staff cannot open Team | Add HR to the access list, if intended | Yes | S |
| B74 | A Superadmin staff account has no menu link to the HR directory | Add the link | No | S |
| B91 | Purchase claim: the "Please specify" text for the category Others is not saved | Save it with the item | Yes (where to store it) | S |

## Wave 0: safe fixes (no rule changes)

| ID | Bug | Fix plan | Size |
| --- | --- | --- | --- |
| B92 | `composer audit` reports known security holes in Guzzle and Symfony (http-foundation, mime, mailer, routing, error-handler) | Update those packages, run all tests | S |
| B41 | **Fixed 29 Dec.** After rejecting, the page says "approved successfully". **Traced 29 Dec:** only the message is wrong, the request is rejected. The Reject button sends `Reject`, the page compares with `rejected` (`ApprovalController::index`, Java `supervisor_approvals.jsp` line 51). Approval Hub only, single leave, claim and activity rejections; Executive Approvals words it correctly | Compare the right action word | S |
| B42, B33, B50 | Decided activities show as "amended by admin", with a wrong or empty name | Record amendments only for real amendments; read the name from the admin table | M |
| B44, B85 | Half days are shown as whole or zero days | Show one decimal | S |
| B49 | "Round Trip" never shows on CEO claims | Load the trip type | S |
| B39 | Dialog says "max 5 MB"; the limit is 10 MB | Correct the text | S |
| B56 | Leave stored as MEDICAL or UNPAID_LEAVE is missing from the dashboard absence list | Include both names | S |
| B61 | A person can appear twice in "Who's In Today" | Remove duplicates | S |
| B71 | A staff user on the upload page gets the Superadmin menu | Show the staff menu | S |
| B83 | PDF shades any word containing "late" red | Match the status only | S |
| B69 | Payslip upload defaults are fixed at 2026, August/October | Default to the current month | S |
| B73 | Upload page department filter is a fixed list | Read the departments table | S |
| B31 | The MC upload button disables after 48 hours though the server accepts | Disable only after conversion | S |

## Wave 4: reporting, speed and minor

| ID | Bug | Fix plan | Decide? |
| --- | --- | --- | --- |
| B76 | The public calendar loads all history every minute | Load the shown months only | No |
| B82 | History reports send whole tables | Add server paging | No |
| B84 | Quarterly weekly view drops day 92 | Add the day to the last week | No |
| B87 | A staff name that is an ordinary word stops the AI call | Replace only whole names in data fields | No |
| B79 | A missed cron day means reminders are never sent | Catch up on unsent reminders | Yes |
| B80 | Cash-advance checks run twice a day | Keep one schedule | No |
| B78 | The "Finance" alert goes to HR | Send to Finance | Yes |
| B40 | A receipt upload does not notify the approver | Add a notice | Yes |
| B34 | End time before start time, or dates years away, are accepted | Validate | Yes |
| B53 | A claim paid by someone else is noticed only at payout | Refresh the list | No |
| B57 | Supervisor counts are company-wide and include own items | Count the team only | Yes |
| B58 | Dashboard does not check onboarding | Redirect to onboarding | Yes |
| B59, B67 | Any admin login counts as Superadmin on Team and user management | Use the real admin role | Yes |
| B62 | Staff with no role are hidden from the CEO | Include them | No |
| B66 | Dashboard CEO approve actions have no button | Remove the unused actions | No |
| B70 | Payslip upload accepts any file type | Accept PDF only | Yes |
| B75 | PDF export needs a public CDN | Serve the library locally | No |
| B81 | Unused date range and status filter in history | Preselect the filter or remove | No |
| B54 | HR payslip section on the dashboard is commented out | Remove it | No |
| B90 | The medical limit adds up this calendar year only, so a December expense claimed in January counts in neither year | Check the year of the expense date | Yes |
| S18 | Registration reveals that an e-mail is already registered | Kept by your decision | Yes |

## Open questions

- Should **clock-out** require a detected location, as clock-in now does?
- Should statutory numbers have a format check on the server?
- For B6: who approves a cancellation request?
- Login: should it refuse other domains too? The CEO's own account is a gmail.com address, so it would be locked out until its e-mail changes.
- Registration: should the Superadmin be able to reject one? If so, is the user told, and may they register again?

## Action needed from you (not code)

- **Rotate the real API keys and passwords.** The Java repository tracks a built file that contains them.
- On real data, review the branch's scripts for over-limit Emergency Leave before running any (three 2026 rows in the development copy).
