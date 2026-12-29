# Browser test checklist: modules 2–19

Laravel HRMS. Module 1 (login) is already marked as tested. The **Result** column holds the run of 21 December 2026 in real Chrome (see the end). Overwrite a cell with **Fail** or **Skip** if you see something different, and note it under Failures.

Rows were updated on 16 December 2026 for the new rules: payouts are Finance department only (9.x), only the applicant's own supervisor approves (8.x), and attendance corrections are Superadmin only (4.6).

## Before you start

1. **Back up `hrms_db_laravel`** (phpMyAdmin → Export). Testing changes data, and simply opening the leave, claims, approvals or activity page can expire or convert old requests.
2. `php.ini` already has `upload_max_filesize=25M`, `post_max_size=256M`, `max_file_uploads=100`, `memory_limit=512M` (set 16 December). Still to do: point `curl.cainfo` to a certificate bundle (needed for Google holidays and Gemini). Restart `php artisan serve` after any `php.ini` change.
3. From `hrms-laravel/` run `php artisan cache:clear`, then `php artisan serve`, and open `http://localhost:8000`.
4. The local `.env` sends real e-mails **to the real recipients** (since 28 December; the one test inbox is gone). "Check the mail log" means their inbox. With `MAIL_MAILER=log` instead, nothing is sent and the e-mails are in `hrms-laravel/storage/logs/laravel.log`.
5. Allow location access in the browser. Open the browser console (F12) and report any red error.

## Accounts

| Code | Role | Account | Signs in at |
| --- | --- | --- | --- |
| ST | Staff | A Technical department staff account (ID 10004 or 10008) | `/login` |
| SV | Supervisor | The Technical supervisor (ID 10001), manager of ST | `/login` |
| FN | Finance staff | `finance@glosev.com` | `/login` |
| HR | HR staff | `test.hr@glosev.com` | `/login` |
| CEO | CEO | The director's own account (ID 8). `test.ceo@glosev.com` is disabled since 21 December 2026 | `/login` |
| AH | HR Admin | `test_hradmin` | `/admin/login` |
| SA | Superadmin | your `superadmin` account | `/admin/login` |

The test accounts' password was printed when they were created. If you no longer have it, ask for a reset of those accounts. Use a second browser or a private window to keep two roles signed in.

Since 26 December 2026, AH and SA see a QR code at their next sign-in. Scan it with Google Authenticator or Microsoft Authenticator (choose "Other account"). After that, each sign-in asks for the app's code. ST, SV, FN, HR and CEO are accounts from before and still sign in with the password only.

## Module 1: Authenticator app (26 December 2026)

Open the e-mailed link on this PC: it starts with `http://localhost:8000`, which a phone cannot open. Scan with the phone.

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 1.1 | SA | Sign in at `/admin/login`; scan the QR code; enter the code | The console opens. The next sign-in asks for the code only | Pass (you, 26 Dec) |
| 1.2 | New account, SA | Register with any `@glosev.com` address; SA approves it (12.5); open the link in the e-mail, scan, enter the code | "Account activated successfully. You may now log in." The e-mail came to your inbox and names the account | Pass (you, 26 Dec) |
| 1.3 | New account | Sign in with password and code; sign out; sign in again at once with the same code | First time the onboarding page; second time "This code was already used…" until the app shows the next code | Signing in: pass (you, 26 Dec). The same code again: not yet checked by you |
| 1.4 | New account | Open the e-mailed link again | "This activation link has expired or was already used…" | Not yet checked by you |
| 1.5 | SA, new account | User Management → Reset authenticator; the user signs in | A new QR code after the password; the old entry in the app no longer works | Not yet checked by you |
| 1.6 | ST | Sign in | Password only, no code | Not yet checked by you |

## Module 2: Notifications and e-mail

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 2.1 | ST, then SV | ST submits an activity report, opens the bell; SV checks the mail log | ST gets a bell notification; SV gets an e-mail only (no bell notice, same as Java) | Pass |
| 2.2 | SV | Open the bell, then reload | The count drops to 0 and stays there | Pass. Opening the bell already marks everything as read; there is no "mark one" button |
| 2.3 | ST | Check the mail log after 2.1 | E-mails to the applicant and the approver, with links starting with your `APP_URL` | Pass |
| 2.4 | ST | Dismiss a notification banner on the dashboard, reload | It does not return | Pass |
| 2.5 | ST | Submit a claim, open the dashboard, log out, sign in again | A white card "Claim Application Submitted" with "View Claims"; after signing in again it is gone, and the bell still lists it | Not yet checked by you |

## Module 3: Profile and onboarding

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 3.1 | New account, SA | Register, get approved, activate and sign in (1.2 and 1.3) | Onboarding page opens | Pass on 21 Dec with the e-mailed code; with the authenticator app: pass (you, 26 Dec) |
| 3.2 | New account | Account number with 9 digits, then 17 | Refused; only 10–16 digits accepted | Pass |
| 3.3 | New account | Complete with IC and CV files (PDF, over 2 MB) | "Welcome to Glosev HRMS! Your profile setup is complete." | Pass after the fix of 22 Dec (B95). Failed on 21 Dec: no message |
| 3.4 | ST | Edit contact details | Saved and shown after reload | Pass |
| 3.5 | ST | "+ Add Asset", register one | Listed on the profile | Pass |
| 3.6 | ST | "Update Bank Details", submit; try again | Second request refused until the first is cancelled with "Cancel Request" | Pass |
| 3.7 | ST | Same for statutory details (the button appears once details are saved and locked) | Same; the update button is disabled while pending | Pass |
| 3.8 | New account | On the onboarding page type `/dashboard`, `/attendance`, `/activity`, `/Payroll` in the address bar | Each time back on the onboarding page (B109) | Pass in headless Edge, 29 Dec |
| 3.9 | New account | On the onboarding page press the browser Back button; then open `/dashboard` | Login page: "You have been logged out. Please complete your onboarding the next time you sign in."; `/dashboard` asks to log in | Pass in headless Edge, 29 Dec (with and without authenticator, and the Log Out button) |
| 3.10 | ST | My Profile, card "User Manual" under Contact Info: Open, then Download | The manual opens in a new tab; Download saves `Glosev HRMS User Manual.pdf`. No card when the file is not on the server | Open: pass in headless Edge, 29 Dec. Download: not tried |

## Module 4: Attendance

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 4.1 | ST | Block location access, try to clock in (WFH) | Refused: "Location not detected: allow location access and try again to clock in." | Pass |
| 4.2 | ST | Away from all three offices, clock in as Office | "Out of Office Range: You are …m away from HQ Office (allowed radius: 150.0m)." The nearest office is named | Pass (simulated GPS position) |
| 4.3 | ST | Inside the office, clock in as Office | Succeeds; `LATE` if after 09:15, else `PRESENT` | Pass (simulated GPS position). The address shows "Maps API Offline" (B98, B99) |
| 4.4 | ST | Clock out (after an Office clock-in: at an office) | "Successfully clocked out. Total hours recorded." | Pass |
| 4.5 | ST | "Request Correction" with time and reason | "Time correction request submitted for Superadmin review."; "Correction Pending" shown | Pass |
| 4.6 | SV, AH, SA | SV: Team → Attendance shows "Awaiting Superadmin", no Approve button. AH: admin approvals show "Superadmin only". SA: approve it | Only SA can approve; record updated | Pass |
| 4.7 | ST | "Export to PDF" and the map | PDF downloads; map loads | Pass after the fix of 22 Dec (B94): PDF downloads. Failed on 21 Dec: "PDF export library is still loading". The page has no map, only an address lookup (B98) |
| 4.8 | ST | On a phone at PDN, then at Polisas: clock in as Office | With the matching Office chosen, succeeds within 150 m (PDN) or 500 m (Polisas) | Not yet checked by you |
| 4.9 | ST | After an Office clock-in, press Clock Out away from all three places, then inside one | Refused with "Out of Office Range…" naming the nearest place; then "Successfully clocked out" | Not yet checked by you |

| 4.10 | ST | Attendance: choose Office, then PDN; press Clock In without a shift; then pick 8am, then 11am | "Choose your shift before clocking in." The "Shift:" line and the late remark follow the pick (08:15 or 11:15) | Pass in headless Edge, 29 Dec. Not yet checked by you |
| 4.11 | ST | At PDN, choose HQ Office and clock in; then choose PDN with its shift | Refused naming HQ Office; then accepted. History shows "PDN, 8am" or "PDN, 11am" | Pass with simulated positions, 29 Dec. Not yet checked on a phone |
| 4.12 | SV, SA | After row 4.11, open Team (Attendance) and Admin History | The record shows the office and shift | Pass in headless Edge, 29 Dec |

| 4.13 | ST | On a phone, open Attendance and press Clock In Now at once, before the grey box shows an address. Then block location for the site and press it again | First: "Checking your location...", then clocked in. Blocked: "Location not detected: allow location access…" and nothing is saved | Pass in headless Edge with simulated positions, 29 Dec. Not yet checked on a phone |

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
| 5.8 | ST | On future approved leave, request cancellation | Status `PENDING_CANCELLATION`; the Superadmin sees it under Leave Cancellations (row 8.16) | Pass |
| 5.9 | ST | Apply for a date that already has leave; also edit a request onto such a date | Refused: "…You cannot apply for leave on the same day twice." | Pass |
| 5.10 | SA | Amend an approved leave onto a date the same employee already has leave on | Refused: "This employee already has a leave application for …" | Pass |

## Module 6: Staff activity

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 6.1 | ST | "Submit Report" with no title | Refused: missing required fields | Pass |
| 6.2 | ST | Submit with an attachment | "Activity report submitted successfully.", status `PENDING` | Pass |
| 6.3 | SV | Open the attachment from Approvals | It opens | Pass |
| 6.4 | ST | "Export to PDF" | PDF downloads | Pass |

## Module 7: Claims and cash advance

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 7.1 | ST | Mileage claim with one toll, round trip | Total = distance × RM 0.65 + toll; status `PENDING_SV` | **Fail at `localhost:8000` (B98)**: Google Maps refuses the address. Pass at `localhost:8080`: 11 km + RM 2 toll = RM 9.15 |
| 7.2 | ST | Purchase claim with two items | Total = sum of items | Pass. Since 22 Dec the amount box starts empty (B96) |
| 7.3 | ST | Meal, accommodation and medical claims | Each submits; accommodation needs a location | Pass |
| 7.4 | ST | Claim dated over 3 months ago | "Claims cannot be made for expenses older than 3 months." | Pass |
| 7.5 | ST | Medical claims above RM 300 in the year | Refused with the remaining balance | Pass |
| 7.6 | ST | "Request Cash Advance": choose Purchase, then Outstation, with a future date | The hint shows the receipt date: 2 days, then 2 weeks after the date of use; submitted | Not yet checked by you (changed 28 Dec) |
| 7.7 | ST, SV, FN | SV approves it; FN transfers it (9.10); on or after the use date ST uploads one receipt with the actual amount used | The window says what happens with the difference; status goes to the approver again | Not yet checked by you (changed 28 Dec) |
| 7.9 | ST | Meal claim without a receipt | Refused: "A receipt is required for this type of claim. …" | Pass after the fix of 22 Dec (B97): the message shows under the upload box. Failed on 21 Dec: nothing shown |
| 7.10 | ST | Edit a pending Purchase claim: change an item, add one, remove one | Amount follows the items and cannot be typed | Pass |
| 7.8 | ST | Edit a pending claim; export PDF | Saved; PDF downloads | Pass |
| 7.11 | ST | One-way mileage claim, "Add Stop" twice, choose four places | Three legs, each with km and RM; the total is their sum | Not yet checked by you |
| 7.12 | ST | On 7.11 press "Round Trip", then "One-Way Trip" | Stops disappear and only two points count; then they come back | Not yet checked by you |
| 7.13 | ST | Scroll the claim page after clicking the trip buttons and an address field | The top bar covers both | Not yet checked by you |
| 7.14 | SV | Open the details of 7.11 on Approvals | Every point, its distance and the route on the map | Not yet checked by you |
| 7.15 | SV | Refuse the receipt of an advance | It goes back to ST, who can upload again; the deadline starts again | Not yet checked by you |

## Module 8: Approvals

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 8.1 | SV | Open `/approvals` | Only direct reports' pending leave, claims, activities | Pass |
| 8.2 | SV | Approve one leave, reject another | Statuses change, applicant notified. The reject message says "Leave request rejected successfully." (B41, fixed 29 Dec) | Pass. The message was fixed on 29 Dec and passed in headless Edge; not yet checked by you |
| 8.3 | SV | "Approve Selected" on two rows | Both approved | Pass |
| 8.4 | ST | Open `/approvals` | "Access denied. Supervisor or Management role required." | Pass |
| 8.5 | AH | Admin approvals: approve a request of the CEO | Approved. A request from someone who has a supervisor is refused: "This is not a CEO application…" | Pass |
| 8.6 | SA | Amend an approved leave without a reason, then with one | Refused, then saved; day count excludes weekends and holidays | Pass |
| 8.7 | AH | Amend an approved claim and activity | Saved (activity "Amend" shows for SA only) | Pass |
| 8.8 | AH, SA | Approve a statutory change (AH) and a bank change (SA) | Profile updates. AH gets 403 on bank (known B48) | Pass. HR Admin still sees the bank buttons and gets a 403 page (B48) |
| 8.9 | SA | Approve and reject attendance amendments | Listed under Approved / Rejected. A missed clock-out with a clock-in after 09:15 becomes `LATE`, not `PRESENT` (since 26 Dec) | Pass; the `LATE` part not yet checked by you |
| 8.12 | SA, AH | Open Audit & Amendments (SA) or Executive Approvals (AH); approve or amend something; pick a tab, then a status | The address stays `/admin/audit-amendments` (SA) or `/admin/approvals` (AH), never with `?category=`, `?status=` or a message; the message still shows; the tab is kept | Pass on 22 Dec (preview copy) |
| 8.13 | CEO, AH | A staff member with no supervisor applies for leave; open /approvals as the CEO, then Executive Approvals as the HR Admin | The CEO sees it and can decide it; the HR Admin does not see it (only the CEO's own requests) | Not yet checked by you (checked on a preview copy) |
| 8.15 | AH, SA | Open Executive Approvals: Claims, Leaves, Outstation; press View Details on each; approve one and reject one. Then Audit & Amendments as SA | Short lists without details columns; SA sees departments, not "Chief Executive Officer"; for a mileage claim the window shows route, distance, tolls, remarks and receipt; both decisions work | Not yet checked by you |
| 8.10 | SV, CEO | SV applies for leave and tries to approve it; then the CEO approves it (SV reports to the CEO) | "You cannot approve or reject your own application."; the CEO's approval works | Pass |
| 8.11 | CEO | Open `/approvals` | Direct reports' requests are listed and can be decided | Pass |
| 8.14 | AH or SA | Amend an approved leave, then an approved claim, of ST | SV and ST each get an e-mail with the old and new values and the reason; SA and AH get their security log | Not yet checked by you |
| 8.16 | ST, SA, AH | ST asks to cancel two future approved leaves. SA opens Audit & Amendments, tab Leave Cancellations: Approve one, Reject the other. Then AH opens Executive Approvals | The tab shows 2; each button asks first. The approved one shows "Cancelled" and its days are back in ST's balance; the rejected one stays Approved. ST gets a dashboard notice and an e-mail for each. AH has no Leave Cancellations tab | Pass in headless Edge on 29 Dec (temporary copy); e-mail delivery not checked. Not yet checked by you |
| 8.17 | SA | A cancellation request whose leave has already ended: press Approve | "Leave #N has already ended, so it counts as taken. Its status is now Completed." The scheduled sweep does the same to undecided requests | Automated test only |

## Module 9: Finance payouts

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 9.1 | FN | `/finance/payouts`, "View Claims" for a staff member | Claims awaiting payout, total matches | Pass |
| 9.2 | FN | "Process Payout" with no slip | Refused | Pass |
| 9.3 | FN | Process with a slip (PDF or image) | Claims `COMPLETED`, staff notified, listed in history | Pass |
| 9.4 | FN | Open the history entry and the slip | Claims shown; slip opens; "processed by" is FN | Pass |
| 9.5 | ST, SV, HR, CEO | Look for "Finance Payouts" in the sidebar; open `/finance/payouts` | No link; back to the dashboard with "Access denied. Finance Payouts is only available to the Finance department." | Pass |
| 9.6 | AH, SA | Open `/finance/payouts` | No link; back to the admin dashboard with the same message | Pass |
| 9.7 | FN | Select a claim, "Block Payment", leave the remark empty, then type one and confirm | Empty remark refused; then "Payment blocked for 1 claim (RM …)", the claim leaves the list and shows under "Blocked Payments" with the remark | Not yet checked by you |
| 9.8 | ST (the claim's owner) | Open Claims after 9.7; open Details; check notifications and e-mail | "Payment Blocked" badge with the remark; Details shows it; notice "Claim Payment Blocked" and an e-mail with the remark | Not yet checked by you |
| 9.9 | FN | Look for the blocked claim in the payout list | Not listed and cannot be paid: blocking is final | Not yet checked by you |
| 9.10 | FN | Pay an approved cash advance ("advance to transfer") with a slip | It leaves the list; ST can upload the receipt from the use date | Not yet checked by you |
| 9.11 | FN | Advance RM 500, used RM 420, receipt approved; ST has no other claims | "−RM 80.00, owes the company"; always ticked; "Process Payout" and "Block Payment" are off | Not yet checked by you |
| 9.12 | FN | "Record Repayment" on 9.11 with a proof | The debt closes; history says "repayment received" | Not yet checked by you |
| 9.13 | FN | The same debt plus an approved claim of RM 100 | Total RM 20.00; one payout closes both | Not yet checked by you |
| 9.14 | FN | Advance RM 100, used RM 120.50, receipt approved | A line of RM 20.50, "difference to pay" | Not yet checked by you |

## Module 10: Dashboard

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 10.1 | ST | Open `/dashboard` | Greeting, Staff ID, AL (with "18 + X carried"), MC, EL, today's status | Pass |
| 10.2 | SV | Open the dashboard | Supervisor Overview with company-wide pending counts | Pass |
| 10.3 | ST | "AI Personal Performance Review" | A review appears (local analysis if Gemini is not set up) | Pass |
| 10.4 | ST | "Late Attendance" box; compare it with the Attendance page for this year, all months | The time after 9:00 AM of all late days of this year added up, and the number of late days. "0 hrs" and "No late days" when there are none | Not yet checked by you |

## Module 11: Team

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 11.1 | SV | Open `/team`, each tab and filter | Direct reports only | Pass |
| 11.2 | CEO | Open `/team` | All staff except CEO and admin roles | Pass |
| 11.3 | SV | "View Details", "Export PDF Report", "Analyze Employee" | Dialog, PDF and review work | Pass |
| 11.4 | ST | Open `/team` | Access denied | Pass |
| 11.5 | SV | Team → Team Ranking: Claim, then Month, Quarter and Year | One bar per direct report, highest first, ranks 1 to the last, total RM | Not yet checked by you |
| 11.6 | SV | Click a bar | That person's claims below the chart; the total equals the bar | Not yet checked by you |
| 11.7 | SV | Type "Leave" | Each bar split by colour: AL, EL, UL, MC (and Hajj); the table has a total per type | Not yet checked by you |
| 11.8 | SV | Type "Attendance (Late)", then "Rank by: Total late days" | Late time and late days both shown; the order follows the choice | Not yet checked by you |
| 11.9 | CEO | Team → Team Ranking | All staff, with their department | Not yet checked by you |
| 11.R1 | CEO, HOD | Team, Team Ranking: Type Leave. As CEO pick a department, then All departments. As HOD look for the Department filter | Bars read "AL 16 (2)" (used, then days left in the year); the line under the name has no brackets; details read "16 days (2 left)". The CEO list narrows to the department; the HOD has no Department filter | Pass in headless Edge, 29 Dec. Not yet checked by you |

## Module 12: Admin console

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 12.1 | SA | Admin dashboard, then User Management | Dashboard: totals and new registrations. User Management (`/admin/users`): the staff list | Pass on 21 Dec; layout changed 22 Dec, checked on made-up data only |
| 12.2 | SA | Deactivate a test employee; try to sign in as them; Activate | Sign-in refused, then works | Pass |
| 12.3 | SA | User Management → Reporting Structure → Change: change a test employee's role (then change it back) | Saved; a new Supervisor gets the department's staff under them | Not yet checked by you (B100 fixed 22 Dec; checked on a preview copy) |
| 12.4 | AH | Try to deactivate someone | No button, or refused (403) | Pass |
| 12.5 | SA | Sidebar "Activations" (`/admin/activations`), press Approve on a new registration | It moves from "Waiting for your approval" to "Approved, not activated yet"; the activation link is e-mailed (until 26 Dec: a code) | Pass on 21 Dec; page new 22 Dec, checked on made-up data only |
| 12.7 | SA, AH | User Management → Reporting Structure. SA: put someone with waiting requests under another supervisor, then back to nobody; try to pick someone who reports to them | The dialog says where the waiting requests go; they move there; people below them are not offered. AH: no Change button | Not yet checked by you (checked on a preview copy) |
| 12.6 | New account | Before the approval, try to sign in | "Invalid credentials or disabled account" | Pass |
| 12.8 | SA, AH | Sign in; press the name at the bottom of the menu; under Notification Email save your address with the code of the app | A yellow bar on every admin page until it is saved; then "Notifications on" and an e-mail to the address | Not yet checked by you |
| 12.9 | SA, AH | Use the same address for both accounts, then deactivate and activate a test employee as SA | Two e-mails each time: `[Superadmin] …` and `[HR Admin] …`, with different text | Not yet checked by you |
| 12.10 | SA | My Profile → Notification Email: change the address with a wrong code, then with the right one | "Invalid code…", nothing changed; then saved, and the old address is told | Not yet checked by you |
| 12.11 | AH | My Profile → Reset Password; then Authenticator Setting → "Move to a New Phone"; sign out and in | The old password and the old phone no longer work | Not yet checked by you |

## Module 13: Payroll

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 13.1 | AH | Upload one payslip for ST | Success | Pass |
| 13.2 | AH | Bulk upload for three employees, then repeat | Uploaded; the repeat replaces, no duplicates | Pass after the fix of 22 Dec (B93): "Successfully uploaded and distributed 3 payroll document(s)." Failed on 21 Dec: one saved |
| 13.3 | SA | Open the upload page | Read only | Pass |
| 13.4 | ST | My Payslips, choose year, open the file | Own payslips and EA forms only | Pass |
| 13.5 | ST, SV, HR | Open another employee's payslip address; open `/UploadPayslips` | 403; back to the dashboard with a message | Pass |
| 13.6 | SV, CEO | Look for "Performance Summary" in the sidebar; open `/admin/performance` | No link; back to the dashboard with "Access denied. HR Admin or Superadmin required." | Not yet checked by you (changed 28 Dec) |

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
| 15.1 | Signed out | Open `/calendar` | Month view with leave, activities, outstation, holidays | Pass |
| 15.2 | Signed out | Click a day | Absence list for that day | Pass |

## Module 16: Scheduled jobs (run by command; they change data and write e-mails)

| # | Steps | Expected | Result |
| --- | --- | --- | --- |
| 16.1 | `php artisan schedule:list` | Four jobs: medical checks hourly; reminders, balance maintenance 08:00; cash advance 08:15 | Pass |
| 16.2 | With an MC request over 48 hours old and no slip, run `php artisan hrms:medical-leave-checks` | Converted to Annual Leave (or Unpaid Leave); notified | Pass |
| 16.3 | Run it again | Nothing happens twice | Pass |
| 16.4 | Run `php artisan hrms:leave-reminders`, then `php artisan hrms:cash-advance-checks` | No errors; reminders in the mail log where due. Since 28 Dec an advance without a receipt is flagged once, the day after its deadline | Pass before the change of 28 Dec |

## Module 17: History reports

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 17.1 | SA | `/superadmin/history`; try each tab and filter | Records filter correctly | Pass |
| 17.2 | SA | Export PDF | PDF matches the filtered table | Pass |
| 17.3 | AH | Open the same address | Refused (403) | Pass |

## Module 18: Performance and AI insights

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 18.1 | SA | `/admin/performance`; change period, department, category, employees | Charts and table update | Pass |
| 18.5 | SA | `/admin/performance`: Quarterly + Claims Approved, scroll below the line chart; then try other categories and periods; untick everyone | One bar per ticked employee, highest first, each the person's total for the period (matches the table below), same colour as their line, "Highest: …" tag; follows every filter; with nobody ticked both charts show the same message | Not yet checked by you (redesigned 22 Dec; drawn with local data, not clicked through) |
| 18.2 | SA | Export PDF | PDF downloads | Pass |
| 18.3 | SV | Team → Analyze a direct report, then Refresh | Review with strengths and areas to watch; refresh limited to once a minute | Pass |
| 18.4 | SA | With a real `GEMINI_API_KEY`, refresh a review | A Gemini result, not only the local analysis (never tested yet) | Not tested: it would send staff data to Google. Needs your approval and a real key |

## Module 19: Manage Leave and balances

| # | Role | Steps | Expected | Result |
| --- | --- | --- | --- | --- |
| 19.1 | ST | Emergency Leave within the balance | No popup; approved | Pass |
| 19.2 | ST | Emergency Leave longer than the balance; press Cancel on the popup | Popup explains the split; nothing saved | Pass |
| 19.3 | ST | Same, press OK | EL part approved; Unpaid Leave part pending | Pass |
| 19.4 | ST | With 0 EL left, apply again | Whole request is Unpaid Leave | Pass |
| 19.5 | ST | Annual Leave longer than the balance | "Insufficient Annual Leave balance for …" | Pass |
| 19.6 | SA | Manage Leave → Add Holiday inside approved leave | Affected leave listed with old → new days | Pass |
| 19.7 | SA | "Recalculate selected" | Days and balance update; staff notified | Pass |
| 19.8 | SA | Edit and delete that holiday; Remove a Google holiday, then Restore | Each works; preview offered | Pass, including Remove and Restore of a Google holiday |
| 19.9 | SA | Staff Leave Quota: Adjust (add, deduct, correct), View History | New allocation shown; history lists the reason | Pass |
| 19.10 | SA | Deduct below used days without ticking "Allow negative remaining" | Refused (never allowed for EL) | Pass |
| 19.11 | AH | Open Manage Leave | Refused (403) | Pass |
| 19.12 | AH | Open `/admin/leave-balance` | Maintenance page opens (do not run it on data you want to keep) | Pass |

## Automated pre-run, 16 December 2026

Every row was run as HTTP requests against `hrms_db_laravel` (`tests/Feature/ChecklistRunTest.php`, everything rolled back afterwards, e-mail and Google/Gemini faked). Result: **0 failures**; 17.2, 18.2 and 18.4 are not tested, and the rows marked "Check by hand" are only partly covered. Known issues still present: B41 (8.2), B48 (8.8), B6 (5.8).

Rerun from `hrms-laravel/`: `php artisan test --filter=ChecklistRunTest`.

## Browser run, 21 December 2026

Every row except 12.3 and 18.4 was run in Google Chrome on this PC, signing in as each role and clicking the real buttons (module 16 by command). Result: **100 pass, 5 fail, 2 not run**.

- It used a **copy** of the database (`hrms_browser_test`), a separate upload folder and a separate mail log. `hrms_db_laravel` was not changed.
- Test passwords were set in the copy only.
- PHP was given a certificate file for this run (`curl.cainfo`), so Google holidays worked. Your own `php.ini` still needs it.
- Gemini was switched off, so reviews used the local analysis.
- Not covered: a real phone or GPS, real e-mail delivery, other browsers.

## Recheck, 22 December 2026

After the fixes for B93 to B97, rows 3.3, 4.7, 7.2, 7.9 and 13.2 were run again in Chrome on the same copy, plus a new line typed in the Edit claim window (B96). All passed. The copy database and test files were deleted afterwards. Result now: **104 pass, 1 fail (7.1, B98), 2 not run**.

## Failures

| Test # | What happened | Screenshot / message |
| --- | --- | --- |
| 13.2 | **Fixed 22 Dec.** Ticked three employees with a file each; one payslip was saved (B93) | "Successfully uploaded and distributed 1 payroll document(s)." |
| 4.7 | **Fixed 22 Dec.** "Export to PDF" on Attendance makes no file (B94) | "PDF export library is still loading. Please try again in a moment." |
| 7.1 | Mileage claims cannot be made at `localhost:8000`: distance stays 0.00 (B98) | "Oops! Something went wrong." / `RefererNotAllowedMapError` |
| 7.9 | **Fixed 22 Dec.** Submitting a meal, purchase or medical claim without a receipt does nothing and says nothing (B97) | No message |
| 3.3 | **Fixed 22 Dec.** Welcome message missing after onboarding (B95) | No message |
