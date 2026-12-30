# Phone view audit (29 Dec 2026)

Every page was opened in a phone-sized browser (390 × 844, Edge in phone mode) with a copy of the local data, signed in as Staff, Finance, HR, HOD, CEO, Superadmin and HR Admin. Each page was scrolled top to bottom and photographed, and measured for: content past the screen edge, tables that must be scrolled sideways, text under 12px, buttons under 32px, and input boxes under 16px (iPhones zoom in when one is tapped).

No page breaks the screen width (nothing makes the whole page slide sideways) and no page has script errors. The problems are inside the pages.

**Score:** 5 = easy to use on a phone, 1 = very hard. **Priority** also weighs how often the page is used on a phone.

| # | Priority | Page | Who uses it | Score | Remark |
|---|---|---|---|---|---|
| 1 | High | Claims: history | Staff | 2 | The form is fine. In Claim History, the **Export to PDF button is cut off on the left and cannot be reached**. The table shows only Type and Remarks; amount, status and the View button need sideways scrolling, and the card's right edge is cut. |
| 2 | High | Audit & Amendments | Superadmin | 2 | The Approve/Reject buttons are at the far right of a 1,100px table, out of sight. The status filter ("All R…") and the module tabs (1,650px wide) also scroll sideways. |
| 3 | High | Executive Approvals | HR Admin | 2 | Same layout as Audit & Amendments: the action buttons are off screen to the right, and the tabs and filter scroll sideways. |
| 4 | High | Leave: history | Staff | 3 | The balance cards and the apply form are good. In Leave History only Leave Type and Date Range show; **status and the Cancel / Edit / Upload MC buttons are off screen**. "Annual Leave (AL)" wraps over 3 lines, so each row is tall. |
| 5 | Medium | Attendance | Staff | 4 | The clock-in card and the history cards are built for phones and read well. But "All Months" lists every day at once: **126 records = 30 screens of scrolling**. The late-remark example text is cut off. |
| 6 | Medium | HR Employee Directory | HR | 2 | Each row is about 160px tall but shows only the name and e-mail; department and View Profile need sideways scrolling. 7 staff fill 2 screens. |
| 7 | Medium | Finance Payouts | Finance | 3 | Four summary cards fill the first full screen. The tab labels wrap into 4-line stacks. The staff table hides Department and the payout button off screen. |
| 8 | Medium | Upload Payslips | HR Admin | 3 | The employee list reads fine, but the file picker for each person is in a column off screen, so each row has to be scrolled sideways to attach a PDF. |
| 9 | Medium | Global History & Reports | Superadmin | 2 | 12+ screens long; only ID, name and department are visible, while dates, type and status are off screen. Mostly a desktop report, so lower priority. |
| 10 | Medium | User Management / Employee Directory | Superadmin, HR Admin | 3 | Names and roles read fine; status and the Enable/Disable buttons are off screen. |
| 11 | Medium | Activity Log | Staff | 3 | The form is good. In the history table titles and locations are cut ("Glosev Training …") and status is off screen. |
| 12 | Low | Manage Leave (holidays, quotas) | Superadmin | 3 | Holiday names wrap over 3 to 4 lines; edit/delete is off screen; 4 screens long; 63 of 68 buttons are smaller than 32px. |
| 13 | Low | Reporting Structure | Superadmin | 3 | The supervisor column is cut ("Haris Farh…"); 47% of the text is under 12px. |
| 14 | Low | Performance Summary | Superadmin, HR Admin | 3 | Charts draw correctly. The staff tick-list is long, and the rotated names under the bar chart overlap. 5 screens long. |
| 15 | Low | Leave balance maintenance | Superadmin (by URL only) | 1 | Has no phone layout at all (no viewport tag), so it shows as a shrunken desktop page with tiny text. It is not in any menu. |
| 16 | Low | Dashboard | Everyone | 4 | The cards read well. The Team Activity absences table needs sideways scrolling and names wrap to 2 to 3 lines. |
| 17 | Low | Team (HOD, CEO) | HOD, CEO | 4 | The cards, Who's In Today and Team Ranking work well. Names in Who's In are cut ("Tech St…", so Tech Staff and Tech Staff 2 look the same); the Members table hides the Role column. |
| 18 | Low | My Profile | Staff | 4 | Good. The "Add Asset" button shows "+ + Add Asset" (two plus signs); the assets table scrolls a little. |
| 19 | Low | Onboarding | New staff | 4 | All fields stack cleanly. The boxes inside boxes make the inputs narrow; 3 screens long. |
| 20 | Low | Sign up | Public | 4 | Fine, except that the "Must be a @glosev.com or @gmail.com address" hint breaks into three columns. |
| 21 | Low | Admin dashboard | Superadmin, HR Admin | 4 | Cards stack fine. The yellow "set your e-mail" banner takes about 100px at the top of every admin page (only while that admin has no confirmed e-mail). |
| 22 | — | Staff Availability (calendar / TV) | Everyone | 4 | Reads well; the date strip scrolls sideways, as designed. |
| 23 | — | Approval Hub | HOD, CEO | 5 | Built for phones: each request is a card with View, Approve and Reject. The buttons are a little small (about 28px). |
| 24 | — | My Payroll | Staff | 5 | Clean and simple. |
| 25 | — | Account Activations, Admin My Profile | Superadmin | 5 | Clean, everything stacks. |
| 26 | — | Login, Forgot password, Admin login, Authenticator code | Everyone | 5 | Clean. |
| 27 | — | Pop-ups (time correction, leave details, claim details, edit contact) | Staff | 5 | Fit the screen, with clear buttons. |

## Problems shared by many pages

1. **Tables that hide their last columns.** On almost every page with a table, status and the action buttons are in the last columns, so on a phone they sit off screen to the right. The Approval Hub and Attendance history already show the better pattern: one card per row on phones.
2. **iPhone zoom on tap.** Most input boxes use text smaller than 16px, so Safari on iPhone zooms in when one is tapped (for example 2 on Login, 7 on Sign up, 9 on Team, 4 on Global History).
3. **Small buttons.** Many buttons and links are under 32px tall (Manage Leave 63 of 68, Claims 29 of 49, Executive Approvals 21 of 29).

## Not covered

- Tested in Edge's phone mode, not on a real iPhone or Android phone.
- Google Maps was switched off for the test, so the map on the mileage claim form showed Google's error box.
- For pages longer than 10 screens (Attendance, Global History), only the first 10 screens were photographed.
- The Update Bank pop-up was not photographed separately (the Edit Contact pop-up stayed on top).

## After the fixes (29 Dec 2026)

All the suggestions were carried out on phones only (see "Phone layout" in `docs/MIGRATION_PLAN.md`). The same pages were measured again in the same way.

- **Tables scrolled sideways:** none left, except the strips meant to scroll (the calendar date strip, the Finance and Approval Hub tab bars, and the Performance chart box).
- **Inputs that make an iPhone zoom:** 0 on every page (they were on 27 pages before).
- **JS errors:** none.
- **Desktop:** all 95 desktop screenshots (1366 × 900) were compared pixel by pixel with the code before the change. The only differences are things that move by themselves: the clocks, the authenticator QR code, the map and an animated dot, plus the browser's saved-password fill on Login in the "before" run.

| Page | Score before | Score after | Small buttons before → after | Screens before → after | What changed |
|---|---|---|---|---|---|
| Claims: history | 2 | 4 | 28 → 9 | 3.9 → 6.3 | Export/Filter bar wraps; each claim is a card with amount, status and View. |
| Audit & Amendments | 2 | 4 | 15 → 0 | 1.5 → 4.1 | Each request is a card with Approve/Reject at the bottom; the status filter wraps. |
| Executive Approvals | 2 | 4 | 21 → 0 | 1.6 → 3.9 | Same as Audit & Amendments; the KPI tabs sit in a 2-column grid. |
| Leave: history | 3 | 5 | 8 → 1 | 2.4 → 3.5 | Cards with dates, days, status, and Details/Cancel side by side. |
| Attendance | 4 | 5 | 2 → 2 | 30.3 → 4.9 | 15 cards, then "Show more"; PDF export still has every row. |
| HR Employee Directory | 2 | 4 | 1 → 1 | 2.1 → 3.6 | Cards with department and View Profile. |
| Finance Payouts | 3 | 4 | 1 → 1 | 1.7 → 1.9 | Summary cards in 2 columns; tabs in one scrolling line; staff as cards. |
| Upload Payslips | 3 | 4 | 1 → 0 | 2.2 → 3.3 | The file picker sits inside each person's card. |
| Global History & Reports | 2 | 3 | 1 → 0 | 12.3 → 14.8 | Compact tables: fewer columns, dates and status on one line. Still a long report. |
| User Management | 3 | 4 | 10–11 → 0 | 1.8–2.1 → 4.5–4.9 | Cards with status and Enable/Disable. |
| Activity Log | 3 | 4 | 2 → 2 | 2.8 → 8.3 | Cards with the full title, location and status. |
| Manage Leave | 3 | 4 | 63 → 0 | 3.8 → 10.6 | Each holiday is a card with "Affected leave" and "Remove"; longer, but nothing is hidden. |
| Reporting Structure | 3 | 4 | 10 → 0 | 2.3 → 5.5 | Cards with the full supervisor name. |
| Performance Summary | 3 | 4 | 3 → 1 | 4.7 → 8.3 | The bar chart lies on its side, one bar per name; staff as cards. |
| Leave balance maintenance | 1 | 4 | 0 → 0 | 1 → 1 | Viewport tag added, so it now uses the phone width. |
| Dashboard | 4 | 5 | 1 → 1 | 2.7 → 4.5 | Absences as cards; the date line wraps cleanly. |
| Team (HOD, CEO) | 4 | 5 | 6–12 → 3 | 3.4–5.3 → 4–7.9 | All five tables as cards; Who's In names wrap to 2 lines. |
| My Profile | 4 | 5 | 4 → 4 | 2.9 → 3 | Assets as cards; one plus sign on "Add Asset" (on phones). |
| Sign up | 4 | 5 | 2 → 2 | 1.7 → 1.7 | The e-mail hint reads as one sentence. |
| Admin dashboard and other admin pages | 4 | 5 | — | — | The e-mail banner shows a short line on phones. |

Pages with cards are longer, because everything that used to be hidden off screen to the right is now shown.

Still open: the "+ + Add Asset" double plus on desktop (desktop was kept unchanged on purpose); the Claims page still has 9 small taps: the One-Way / Round Trip switch (28px), the top-bar logout button (30px), the distance box, and the links Google puts inside the map; the check was made in Edge's phone mode, not on a real phone.
