# Open bugs and fix plan

As of 16 December 2026, Laravel HRMS. IDs match `MIGRATION_PLAN.md`. Fixed items are not listed.

**Where these come from:** almost all were copied from the Java system on purpose, so that behaviour stayed the same. They come from reading the code and from automated tests. Browser testing may find more.

**Columns:** *Decide?* = **Yes** when the fix changes a rule or who can do something, so it needs your approval first. *Size*: S = one place, M = a few files, L = new screen or process.

## Summary

| Wave | What | Items | Needs your decision |
| --- | --- | --- | --- |
| 0 | Safe fixes: messages, display, error text | 15 | No |
| 1 | Access and permission risks | 6 | Yes, all |
| 2 | Money and leave accuracy | 12 | Yes, mostly |
| 3 | Missing or broken features | 10 | Some |
| 4 | Reporting, speed and minor | 22 | Some |

**Fixed on 16 December 2026 at your request** (removed from the tables below): P1 payouts are Finance department only; P3 and B9, B16, B46 only the applicant's own supervisor decides, nobody approves their own application, CEO-level applications go to HR; P4 attendance corrections are Superadmin only; N1 no internal error text; N2 payouts are recorded under the Finance staff member. Details: `MIGRATION_PLAN.md`, "Rules changed on 16 December 2026".

Recommended order: **1 before go-live**, then 0 (quick), then 2, 3 and 4. Each fix gets an automated test, is noted in the migration plan under "Logic changed on request", and is re-checked with the matching row of the browser checklist.

## Wave 1: access and permission risks

| ID | Severity | Bug | Fix plan | Decide? | Size |
| --- | --- | --- | --- | --- | --- |
| P6 | High | Any signed-in user can open payslips, receipts and MC slips by address | Per-folder rules: owner, their approver, HR, Finance for payouts | Yes | M |
| P8 | High | The public calendar shows names and leave types, including medical | Require login, or show only "On leave" when signed out | Yes | S |
| P9 | High | Any HR department member or role 3/4 can upload or overwrite anyone's payslip | Restrict to HR Admin | Yes | S |
| P5 | High | Any signed-in staff can open the user-management list | Restrict to admins | Yes | S |
| P10 | High | The performance page is open to anyone in HR or with role 3 or 4 | Restrict to HR Admin, Superadmin, CEO | Yes | S |
| P7 | High | Distance, WFH/Outstation and edited claim amounts are self-declared | Recalculate edited amounts on the server; require approval for WFH/Outstation | Yes | L |

## Wave 2: money and leave accuracy

| ID | Bug | Fix plan | Decide? | Size |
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

## Wave 3: missing or broken features

| ID | Bug | Fix plan | Decide? | Size |
| --- | --- | --- | --- | --- |
| B6 | Leave cancellation requests have no screen; they stay `PENDING_CANCELLATION` and still use balance | Add an approve/reject list on the approvals page | Yes (who approves) | L |
| B17 | Past approved leave cannot be amended; a late MC check expires it | Allow amending `COMPLETED` leave; keep MC verification open | Yes | M |
| B3 | A password-reset flag sends the user to a page that does not exist; no "forgot password" | Build reset by e-mail link | Yes | L |
| B36 | Claims page shows only the 10 newest | Add page links | No | S |
| B35 | The "incomplete cash advance" banner never appears | Test for `INCOMPLETE` | No | S |
| B11 | The dashboard payslip upload form does nothing | Remove it, or point it at the upload page | No | S |
| B47 | Claim amendment offers types the database refuses | Offer only valid types | No | S |
| B48 | HR Admin sees bank approve/reject buttons that answer 403 | Hide them from HR Admin | No | S |
| B60 | HR staff cannot open Team | Add HR to the access list, if intended | Yes | S |
| B74 | A Superadmin staff account has no menu link to the HR directory | Add the link | No | S |

## Wave 0: safe fixes (no rule changes)

| ID | Bug | Fix plan | Size |
| --- | --- | --- | --- |
| B41 | After rejecting, the page says "approved successfully" | Compare the right action word | S |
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
| B65 | "Pending Activations" is always 0 | Count accounts awaiting activation, or remove | Yes |
| B66 | Dashboard CEO approve actions have no button | Remove the unused actions | No |
| B70 | Payslip upload accepts any file type | Accept PDF only | Yes |
| B75 | PDF export needs a public CDN | Serve the library locally | No |
| B81 | Unused date range and status filter in history | Preselect the filter or remove | No |
| B54 | HR payslip section on the dashboard is commented out | Remove it | No |
| S18 | Registration reveals that an e-mail is already registered | Kept by your decision | Yes |

## Open questions

- Should **clock-out** require a detected location, as clock-in now does?
- Should statutory numbers have a format check on the server?
- For B6: who approves a cancellation request?

## Action needed from you (not code)

- **Rotate the real API keys and passwords.** The Java repository tracks a built file that contains them.
- On real data, review the branch's scripts for over-limit Emergency Leave before running any (three 2026 rows in the development copy).
