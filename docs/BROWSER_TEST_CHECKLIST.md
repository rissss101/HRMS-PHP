# Browser test checklist: modules 2–19

Laravel HRMS. Module 1 (login) is already marked as tested. The **Result** column holds the automated result of 16 December 2026 (see the end). **Pass** = checked by a server request. **Pass (server). Check by hand** = the server side passed; the part named still needs your eyes. **Not tested** = only a browser can check it. Overwrite a cell with **Fail** or **Skip** if you see something different, and note it under Failures.

Rows were updated on 16 December 2026 for the new rules: payouts are Finance department only (9.x), only the applicant's own supervisor approves (8.x), and attendance corrections are Superadmin only (4.6).

## Before you start

1. **Back up `hrms_db_laravel`** (phpMyAdmin → Export). Testing changes data, and simply opening the leave, claims, approvals or activity page can expire or convert old requests.
2. `php.ini` already has `upload_max_filesize=25M`, `post_max_size=256M`, `max_file_uploads=100`, `memory_limit=512M` (set 16 December). Still to do: point `curl.cainfo` to a certificate bundle (needed for Google holidays and Gemini). Restart `php artisan serve` after any `php.ini` change.
3. From `hrms-laravel/` run `php artisan cache:clear`, then `php artisan serve`, and open `http://localhost:8000`.
4. `MAIL_MAILER=log`: no real e-mail is sent. "Check the mail log" means `hrms-laravel/storage/logs/laravel.log`.
5. Allow location access in the browser. Open the browser console (F12) and report any red error.

## Accounts

| Code | Role | Account | Signs in at |
| --- | --- | --- | --- |
| ST | Staff | A Technical department staff account (ID 10004 or 10008) | `/login` |
| SV | Supervisor | The Technical supervisor (ID 10001), manager of ST | `/login` |
| FN | Finance staff | `finance@glosev.com` | `/login` |
| HR | HR staff | `test.hr@glosev.com` | `/login` |
| CEO | CEO | `test.ceo@glosev.com` | `/login` |
| AH | HR Admin | `test_hradmin` | `/admin/login` |
| SA | Superadmin | your `superadmin` account | `/admin/login` |

The test accounts' password was printed when they were created. If you no longer have it, ask for a reset of those accounts. Use a second browser or a private window to keep two roles signed in.

## Module 2: Notifications and e-mail

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 2.1 | ST, then SV | ST submits an activity report, opens the bell; SV checks the mail log | ST gets a bell notification; SV gets an e-mail only (no bell notice, same as Java) | Pass |
| 2.2 | SV | Mark one as read, then "mark all read" | The count drops and stays dropped after reload | Pass |
| 2.3 | ST | Check the mail log after 2.1 | E-mails to the applicant and the approver, with links starting with your `APP_URL` | Pass |
| 2.4 | ST | Dismiss a notification banner on the dashboard, reload | It does not return | Pass |

## Module 3: Profile and onboarding

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 3.1 | New account, SA | Register; SA approves it (12.5); take the code from the mail log, open the link in it, activate, sign in | Onboarding page opens | Pass (server). Changed 21 December: check by hand |
| 3.2 | New account | Account number with 9 digits, then 17 | Refused; only 10–16 digits accepted | Pass |
| 3.3 | New account | Complete with IC and CV files (PDF, over 2 MB) | "Welcome to Glosev HRMS! Your profile setup is complete." | Pass |
| 3.4 | ST | Edit contact details | Saved and shown after reload | Pass |
| 3.5 | ST | "+ Add Asset", register one | Listed on the profile | Pass |
| 3.6 | ST | "Update Bank Details", submit; try again | Second request refused until the first is cancelled with "Cancel Request" | Pass |
| 3.7 | ST | Same for statutory details (the button appears once details are saved and locked) | Same; the update button is disabled while pending | Pass |

## Module 4: Attendance

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 4.1 | ST | Block location access, try to clock in (WFH) | Refused: "Location not detected: allow location access and try again to clock in." | Pass (server). Check by hand: blocking location in the browser |
| 4.2 | ST | Away from the office, clock in as Office | "Out of Office Range: You are …m away from Glosev Office (allowed radius: 50.0m)." | Pass (server). Check by hand: real GPS position |
| 4.3 | ST | Inside the office, clock in as Office | Succeeds; `LATE` if after 09:15, else `PRESENT` | Pass (server). Check by hand: real GPS position |
| 4.4 | ST | Clock out | "Successfully clocked out. Total hours recorded." | Pass |
| 4.5 | ST | "Request Correction" with time and reason | "Time correction request submitted for Superadmin review."; "Correction Pending" shown | Pass |
| 4.6 | SV, AH, SA | SV: Team → Attendance shows "Awaiting Superadmin", no Approve button. AH: admin approvals show "Superadmin only". SA: approve it | Only SA can approve; record updated | Pass |
| 4.7 | ST | "Export to PDF" and the map | PDF downloads; map loads | Pass (server). Check by hand: PDF download and map loading |

## Module 5: Leave (balance rules are in module 19)

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 5.1 | ST | Pick a range spanning a weekend | Preview counts working days only | Pass |
| 5.2 | ST | Annual Leave starting tomorrow | Refused: at least 3 days' notice | Pass |
| 5.3 | ST | Valid Annual Leave | "…pending approval. Working days charged: N." | Pass |
| 5.4 | ST | Medical Leave without a slip | Status `INCOMPLETE`; told to upload within 48 hours | Pass |
| 5.5 | ST | Upload the slip | Status `PENDING_VERIFICATION`; the file opens | Pass |
| 5.6 | ST | Edit a pending request | Saved; days recalculated | Pass |
| 5.7 | ST | Cancel a pending request | "Leave request cancelled. Your leave balance has been updated." | Pass |
| 5.8 | ST | On future approved leave, request cancellation | Status `PENDING_CANCELLATION` (nothing processes it: known issue B6) | Pass |
| 5.9 | ST | Apply for a date that already has leave; also edit a request onto such a date | Refused: "…You cannot apply for leave on the same day twice." | Pass |
| 5.10 | SA | Amend an approved leave onto a date the same employee already has leave on | Refused: "This employee already has a leave application for …" | Pass |

## Module 6: Staff activity

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 6.1 | ST | "Submit Report" with no title | Refused: missing required fields | Pass |
| 6.2 | ST | Submit with an attachment | "Activity report submitted successfully.", status `PENDING` | Pass |
| 6.3 | SV | Open the attachment from Approvals | It opens | Pass |
| 6.4 | ST | "Export to PDF" | PDF downloads | Pass (server). Check by hand: PDF download |

## Module 7: Claims and cash advance

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 7.1 | ST | Mileage claim with one toll, round trip | Total = distance × RM 0.65 + toll; status `PENDING_SV` | Pass |
| 7.2 | ST | Purchase claim with two items | Total = sum of items | Pass |
| 7.3 | ST | Meal, accommodation and medical claims | Each submits; accommodation needs a location | Pass |
| 7.4 | ST | Claim dated over 3 months ago | "Claims cannot be made for expenses older than 3 months." | Pass |
| 7.5 | ST | Medical claims above RM 300 in the year | Refused with the remaining balance | Pass |
| 7.6 | ST | "Request Cash Advance" with a future date | Submitted | Pass |
| 7.7 | ST, SV | SV approves it; on or after the use date ST uploads a receipt | `APPROVED`, then `PENDING_VERIFICATION` | Pass |
| 7.9 | ST | Meal claim without a receipt | Refused: "A receipt is required for this type of claim. …" | New, not run by hand |
| 7.10 | ST | Edit a pending Purchase claim: change an item, add one, remove one | Amount follows the items and cannot be typed | New, not run by hand |
| 7.8 | ST | Edit a pending claim; export PDF | Saved; PDF downloads | Pass (server). Check by hand: PDF download |

## Module 8: Approvals

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 8.1 | SV | Open `/approvals` | Only direct reports' pending leave, claims, activities | Pass |
| 8.2 | SV | Approve one leave, reject another | Statuses change, applicant notified. (The reject message says "approved": known B41) | Pass |
| 8.3 | SV | "Approve Selected" on two rows | Both approved | Pass |
| 8.4 | ST | Open `/approvals` | "Access denied. Supervisor or Management role required." | Pass |
| 8.5 | AH | Admin approvals: approve a CEO-level request (applicant with no manager) | Approved. A request from someone who has a supervisor is refused: "This is not a CEO application…" | Pass |
| 8.6 | SA | Amend an approved leave without a reason, then with one | Refused, then saved; day count excludes weekends and holidays | Pass |
| 8.7 | AH | Amend an approved claim and activity | Saved (activity "Amend" shows for SA only) | Pass |
| 8.8 | AH, SA | Approve a statutory change (AH) and a bank change (SA) | Profile updates. AH gets 403 on bank (known B48) | Pass |
| 8.9 | SA | Approve and reject attendance amendments | Listed under Approved / Rejected | Pass |
| 8.10 | SV, CEO | SV applies for leave and tries to approve it; CEO tries to approve SV's leave (SV does not report to the CEO) | "You cannot approve or reject your own application."; "You can only approve or reject applications of staff who report to you." | Pass |
| 8.11 | CEO | Open `/approvals` | Direct reports' requests are listed and can be decided | Pass |

## Module 9: Finance payouts

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 9.1 | FN | `/finance/payouts`, "View Claims" for a staff member | Claims awaiting payout, total matches | Pass |
| 9.2 | FN | "Process Payout" with no slip | Refused | Pass |
| 9.3 | FN | Process with a slip (PDF or image) | Claims `COMPLETED`, staff notified, listed in history | Pass |
| 9.4 | FN | Open the history entry and the slip | Claims shown; slip opens; "processed by" is FN | Pass |
| 9.5 | ST, SV, HR, CEO | Look for "Finance Payouts" in the sidebar; open `/finance/payouts` | No link; back to the dashboard with "Access denied. Finance Payouts is only available to the Finance department." | Pass |
| 9.6 | AH, SA | Open `/finance/payouts` | No link; back to the admin dashboard with the same message | Pass |

## Module 10: Dashboard

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 10.1 | ST | Open `/dashboard` | Greeting, Staff ID, AL (with "18 + X carried"), MC, EL, today's status | Pass (server). Check by hand: today's status card |
| 10.2 | SV | Open the dashboard | Supervisor Overview with company-wide pending counts | Pass (server). Check by hand: the pending counts |
| 10.3 | ST | "AI Personal Performance Review" | A review appears (local analysis if Gemini is not set up) | Pass (server). Check by hand: the review panel |

## Module 11: Team

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 11.1 | SV | Open `/team`, each tab and filter | Direct reports only | Pass (server). Check by hand: clicking the tabs and filters |
| 11.2 | CEO | Open `/team` | All staff except CEO and admin roles | Pass |
| 11.3 | SV | "View Details", "Export PDF Report", "Analyze Employee" | Dialog, PDF and review work | Pass (server). Check by hand: the dialog and PDF |
| 11.4 | ST | Open `/team` | Access denied | Pass |

## Module 12: Admin console

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 12.1 | SA | Admin dashboard | Totals and employee list | Pass |
| 12.2 | SA | Deactivate a test employee; try to sign in as them; Activate | Sign-in refused, then works | Pass |
| 12.3 | SA | Change a test employee's role (then change it back) | Saved | Pass |
| 12.4 | AH | Try to deactivate someone | No button, or refused (403) | Pass |
| 12.5 | SA | Sidebar "Activations", press Approve on a new registration | "AWAITING APPROVAL" becomes "CODE SENT"; the code is in the mail log | New, not run by hand |
| 12.6 | New account | Before the approval, try to sign in | "Invalid credentials or disabled account" | New, not run by hand |

## Module 13: Payroll

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 13.1 | AH | Upload one payslip for ST | Success | Pass |
| 13.2 | AH | Bulk upload for three employees, then repeat | Uploaded; the repeat replaces, no duplicates | Pass |
| 13.3 | SA | Open the upload page | Read only | Pass |
| 13.4 | ST | My Payslips, choose year, open the file | Own payslips and EA forms only | Pass |
| 13.5 | ST, SV, HR | Open another employee's payslip address; open `/UploadPayslips` | 403; back to the dashboard with a message | New, not run by hand |
| 13.6 | SV, CEO | "Performance Summary" in the sidebar | SV sees direct reports only, CEO everyone | New, not run by hand |

## Module 14: HR directory and documents

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 14.1 | HR | `/HrDirectory`, "View Profile" | Details with bank and statutory numbers readable | Pass |
| 14.2 | HR | "Export Employee Record to PDF"; open IC and CV | PDF and files open | Pass |
| 14.3 | ST | Open `/HrDirectory` | Access denied | Pass |
| 14.4 | ST | Open another employee's IC address (copy it from 14.2) | Refused | Pass |

## Module 15: Calendar

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 15.1 | Signed out | Open `/calendar` | Month view with leave, activities, outstation, holidays | Pass (server). Check by hand: what the month view shows |
| 15.2 | Signed out | Click a day | Absence list for that day | Pass |

## Module 16: Scheduled jobs (run by command; they change data and write e-mails)

| # | Steps | Expected | Result |
| --- | --- | --- | --- |
| 16.1 | `php artisan schedule:list` | Four jobs: medical checks hourly; reminders, balance maintenance 08:00; cash advance 08:15 | Pass |
| 16.2 | With an MC request over 48 hours old and no slip, run `php artisan hrms:medical-leave-checks` | Converted to Annual Leave (or Unpaid Leave); notified | Pass |
| 16.3 | Run it again | Nothing happens twice | Pass |
| 16.4 | Run `php artisan hrms:leave-reminders`, then `php artisan hrms:cash-advance-checks` | No errors; reminders in the mail log where due | Pass |

## Module 17: History reports

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 17.1 | SA | `/superadmin/history`; try each tab and filter | Records filter correctly | Pass (server). Check by hand: the on-screen filters |
| 17.2 | SA | Export PDF | PDF matches the filtered table | Not tested: PDF export |
| 17.3 | AH | Open the same address | Refused (403) | Pass |

## Module 18: Performance and AI insights

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 18.1 | SA | `/admin/performance`; change period, department, category, employees | Charts and table update | Pass (server). Check by hand: charts updating |
| 18.2 | SA | Export PDF | PDF downloads | Not tested: PDF export |
| 18.3 | SV | Team → Analyze a direct report, then Refresh | Review with strengths and areas to watch; refresh limited to once a minute | Pass |
| 18.4 | SA | With a real `GEMINI_API_KEY`, refresh a review | A Gemini result, not only the local analysis (never tested yet) | Not tested: needs a real Gemini key |

## Module 19: Manage Leave and balances

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 19.1 | ST | Emergency Leave within the balance | No popup; approved | Pass |
| 19.2 | ST | Emergency Leave longer than the balance; press Cancel on the popup | Popup explains the split; nothing saved | Pass (server). Check by hand: the popup and its Cancel button |
| 19.3 | ST | Same, press OK | EL part approved; Unpaid Leave part pending | Pass |
| 19.4 | ST | With 0 EL left, apply again | Whole request is Unpaid Leave | Pass |
| 19.5 | ST | Annual Leave longer than the balance | "Insufficient Annual Leave balance for …" | Pass |
| 19.6 | SA | Manage Leave → Add Holiday inside approved leave | Affected leave listed with old → new days | Pass |
| 19.7 | SA | "Recalculate selected" | Days and balance update; staff notified | Pass |
| 19.8 | SA | Edit and delete that holiday; Remove a Google holiday, then Restore | Each works; preview offered | Pass (server). Check by hand: Remove / Restore of a Google holiday (covered by an automated test without Google) |
| 19.9 | SA | Staff Leave Quota: Adjust (add, deduct, correct), View History | New allocation shown; history lists the reason | Pass |
| 19.10 | SA | Deduct below used days without ticking "Allow negative remaining" | Refused (never allowed for EL) | Pass |
| 19.11 | AH | Open Manage Leave | Refused (403) | Pass |
| 19.12 | AH | Open `/admin/leave-balance` | Maintenance page opens (do not run it on data you want to keep) | Pass |

## Automated pre-run, 16 December 2026

Every row was run as HTTP requests against `hrms_db_laravel` (`tests/Feature/ChecklistRunTest.php`, everything rolled back afterwards, e-mail and Google/Gemini faked). Result: **0 failures**; 17.2, 18.2 and 18.4 are not tested, and the rows marked "Check by hand" are only partly covered. Known issues still present: B41 (8.2), B48 (8.8), B6 (5.8).

Rerun from `hrms-laravel/`: `php artisan test --filter=ChecklistRunTest`.

## Failures

| Test # | What happened | Screenshot / message |
| --- | --- | --- |
| | | |
