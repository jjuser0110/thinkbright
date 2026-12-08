# Thinkbright – spec gap report

Audit date: 2026-12-08 · branch `feature/tuition-management` · read-only audit (only this file was written).

## State of the checkout

- Current branch: `feature/tuition-management` (last commit `10ffeb3 Add parent notifications for bills and comments`).
- Uncommitted work is still there: 25 modified files (menu sections, list/form styling, `FeeBreakdown.php` per-day cap, `BillByDaysTest.php`, translations). I did not touch them.
- Tests: `php artisan test` → **60 passed (383 assertions)**, 19 s, including the uncommitted changes.

## Section by section

| # | Spec section | Status | Where it lives | What is missing |
|---|---|---|---|---|
| 1 | Branches & roles (super admin, branch admin, teacher, parent, driver with no login) | **Partial** | `Branch`, `BranchScope`, `BelongsToBranch`, `BranchContext`, `EnsureUserIsAdmin/Superadmin`, `KeepParentsInParentArea`, `routes/branch.php`; roles in `users.role` (`superadmin`, `admin`, `teacher`, `parent`) | No **driver** at all (no role, no table). Spec says drivers have no login, so a separate `drivers` table (name, phone, vehicle, branch) fits better than a user role. |
| 2 | Parent phone login, first password = last 6 digits, forced change | **Partial** | `ParentAccountController`, `User::phoneUsername`, `LoginController` (username), `ParentLoginTest` | First password is a **random** short code, not the last 6 digits of the phone. No **forced password change** on first login (no `must_change_password` flag, no middleware). |
| 3 | Student enrolment services (1-to-1, daycare, lunch, transport) with totals | **Mostly done** | `students.daycare/bath_lunch/transport` + fees, `OneToOneClass`, `DaycareEnrolmentController`, `FeeSettingController`, `FeeBreakdown` | Confirm the student page shows a per-student **monthly total** of all services; "lunch" is stored as "bath & lunch" (one combined service) – confirm this is right. |
| 4 | Class & timetable (1 teacher : 1 student per lesson, fixed/custom schedules, Saturday shows next week) | **Partial** | `OneToOneClass` (fixed weekday + time), `ClassClash`, `ClassSessions`, `StudentTimetable`, `OneToOneTimetableController`, `DaycareTimetable`, `MakeupLesson` (one-off dates) | No **custom schedule** (a class with different dates/times rather than one weekday). No "**on Saturday, show next week**" rule – timetable always shows the current week. |
| 5 | 1-to-1 rules (RM220/month ÷4, 5th week, 1h30 lessons, cancellation / replacement with deduction and replacement month) | **Partial** | `FeeBreakdown::oneToOne` (fee ÷ setting "1-to-1 lessons" = 4, cap at 4, minus cancelled), `MakeupLesson` (reasons: teacher leave / student absent; plans: make-up, cover, cancel), `MakeupLessonTest`, `OneToOneTimesPerWeekTest` | 5th week: today simply **not charged** (cap 4) – spec handling needs confirming. **1h30** length not enforced/defaulted. No **deduction month** / **replacement month** fields: a cancelled lesson reduces the bill only in the month it was missed, and a make-up is not tied to the month it counts for. |
| 6 | Transport assignments & daily driver list | **Missing** | Only `students.transport` flag + fee, school `transport_fee`, a count on the dashboard | No student→driver assignment, pickup/drop points/times, or **daily driver list** (who to pick up today, minus students on leave). |
| 7 | Lunch daily counts & people list (student paid, teacher free, feeds expenses) | **Missing** | `students.bath_lunch` flag + fee; `Food` / `FoodType` record food purchases (an expense) | No **daily lunch count / name list** (students with lunch present today + teachers). Teacher lunches (free) not tracked. Food purchases are separate from any head count. |
| 8 | Teacher HR (salary types incl. commission-only, allowances/deductions/contributions, AL/MC per teacher with yearly reset & probation, absence deduction, 50% teaching + 10% handling commission) | **Partial** | `users.basic_salary`, `allowances`, `epf/socso/eis/income_tax/employer_*`, `no_of_annual_leave`, `no_of_sick_leave`, `max_one_to_one`; `LeaveApplication` (+ MC upload), `User::leaveBalance` (counts by calendar year, so it resets yearly), `MyLeaveController`, `MySalaryAndMcTest` | No **salary type** (monthly / commission-only). No **probation** (start date, no-AL-during-probation rule). No **absence/unpaid-leave deduction**. Commission is one **% per class** (`one_to_one_classes.commission_percent`), not the spec's **50% teaching + 10% handling** split (who is the "handling" teacher?). |
| 9 | Payroll & payslip (mark paid → payslip + expense + bank debit) | **Partial** | `Salary` model/table, `SalaryController` (+ `prefill` with basic + commission, `pdfDetails` payslip), `MySalaryController` (teacher sees own payslip) | No **paid status**. Marking paid does not create an **expense** nor a **bank debit** transaction. |
| 10 | Monthly billing & receipts (copy-friendly read-only month view, click-through to edit source) | **Partial** | `AccountMonth`, `Account`, `AccountMonthController` (cell edit, apply fees, sync), `ReceiptController` (PDF), parent receipt download, `MonthlyAccountTest`, `ReceiptPageTest`, `BillByDaysTest` | The month page is an **editable grid**, not a read-only copy-friendly view; no click-through from a figure to its source (attendance, 1-to-1 class, fee setting). |
| 11 | Income incl. irregular extra earnings | **Done** | Bills (`accounts.paid`), `ExtraReceived` (+ routes/views) | – (could add a category/source later). |
| 12 | Expenses by category | **Partial** | `Payment` (title, description, amount, month/year), `Food` | No **category** (rent, utilities, food, salary…); salaries and food live in their own tables, not one expense list. |
| 13 | Bank accounts & transactions (debit/credit, linked to salary/expenses) | **Partial** | `Bank`, `BankAccount`, `Transaction` (deposit/withdraw, recalculate balance), `TransactionController` | Transactions are **not linked** to salaries, payments or bills (no `source_type/source_id`). |
| 14 | Dashboard of today's activities (no finance) | **Partial / conflicts** | `DashboardController` (today's timetable, counts, teacher view) | Admin dashboard **shows money** (billed, collected, unpaid, branch performance totals; `DashboardMoneyTest`) – the spec says no finance. Missing today's lunch count, transport list, leave/absences summary. |
| 15 | Reports tab with filters, cross-branch for super admin | **Partial** | `BranchPerformance` + `branches/performance` (per branch per month money summary) | No **Reports** menu with filtered reports (students, attendance, 1-to-1 lessons, payroll, income/expense by category, date range). |
| 16 | Activity log (who / what / which record / when; super admin view) | **Missing** | – | No audit table, no model events, no page. |

## Proposed build order (small, testable phases)

Each phase = one branch-sized change with its own feature test.

1. **Activity log** (16) – `activity_logs` table (user_id, branch_id, action, subject_type, subject_id, changes JSON, ip, created_at); a model trait recording created/updated/deleted; super-admin page with filters. Do it first so every later phase is logged.
2. **Parent first login** (2) – `users.must_change_password` boolean; first password = last 6 digits of phone; middleware that sends a flagged user to the change-password page.
3. **Dashboard without money** (14) – move money widgets to Reports / Branch Performance; add today's lessons, absences, leave. Update `DashboardMoneyTest`.
4. **Expense categories** (12) – `expense_categories` table + `payments.category_id`; seed Rent, Utilities, Food, Salary, Other.
5. **Bank links** (13) – `transactions.source_type/source_id` (morph), shown as a link in the transaction list.
6. **Payroll paid flow** (9) – `salaries.paid_at`, `bank_account_id`; "Mark paid" creates the expense (Salary category) + bank debit in one DB transaction; undo removes both.
7. **Teacher HR** (8) – `users.salary_type` (monthly / commission_only), `join_date`, `probation_end_date`; absence deduction line on the payslip; commission split (`teaching_percent` 50, `handling_percent` 10 as settings, `one_to_one_classes.handling_teacher_id`).
8. **1-to-1 tracking** (5) – `makeup_lessons.deduct_year_month`, `replacement_year_month`; billing uses them; default 90-min lesson length; settle 5th-week rule.
9. **Timetable rules** (4) – Saturday/Sunday shows next week; optional custom (date-list) schedule for a class.
10. **Lunch** (7) – daily lunch list = students with lunch present today + teachers (free) from attendance; daily counts saved, feeding the Food expense report.
11. **Transport** (6) – `drivers` table (no login), `transport_assignments` (student, driver, pickup/drop place, time, AM/PM); printable daily driver list excluding students on leave.
12. **Monthly account view** (10) – read-only copy-friendly table (plain text / copy button) with links to the source of each figure; keep the editable grid behind "Edit".
13. **Reports tab** (15) – filters (branch, month range, teacher, student); super admin can pick "All branches".

## Schema changes needed (summary)

`activity_logs` (new) · `users.must_change_password`, `salary_type`, `join_date`, `probation_end_date` · `expense_categories` (new) + `payments.category_id` · `transactions.source_type/source_id` · `salaries.paid_at`, `bank_account_id` · `one_to_one_classes.handling_teacher_id` (+ optional `duration_minutes`) · `makeup_lessons.deduct_year_month`, `replacement_year_month` · `drivers`, `transport_assignments` (new) · optional `lunch_counts` (new) · optional custom-schedule table for 1-to-1 dates.

## Notes from the full spec text (added after reading the root message)

- **Dashboard / Reports**: the spec says *all* financial information belongs under a Report tab, so money comes off the dashboard for everyone (answers old question 8). Reports must cover billing, payments & outstanding, income & extra, expenses, lunch, transport, payroll, detailed records and a monthly summary.
- **Branch admin "no salary"**: likely means branch admins cannot see/manage salaries (only super admin) – confirm.
- **1-to-1 cancellation flow**: the *parent* submits the absence request; admin picks cancel (fee deducted from **next** month's bill) or replace (class arranged **next** month); each record keeps absent month, type, deduct yes/no, arranged yes/no, and the month it applies to. Today parents can only file a general student leave and `MakeupLesson` has no target month – phase 8 should add a parent request form plus those fields.
- **Transport**: drivers *or teachers* can be assigned; assignment has school/area, pickup time (preset or custom, adjustable per day), and the week/day it applies to. Dashboard must show today's transport list.
- **Lunch**: takeaway, no inventory; daily count + name list (students paid, teachers free); counts feed lunch expenses.
- **Expenses** categories named in spec: teacher salaries, lunch, transport, driver-related, other.
- **Monthly account**: also remove empty space between name and number columns (part of the uncommitted styling work may already cover this).

## Questions to confirm with the user

1. **5th week**: when a month has 5 lessons of a weekly class, is the 5th free, charged extra (RM55), or used as a replacement slot?
2. **Commission**: is 50% teaching + 10% handling a share of the RM220 fee? Who is the "handling" teacher – the one who registered the student, or the class owner? Does it replace the current per-class %?
3. **Commission-only teachers**: no basic salary, and still get EPF/SOCSO?
4. **Absence deduction**: per day = basic ÷ working days (26? 30? setting)? Does it apply to unpaid leave only, or also AL/MC beyond balance?
5. **Probation**: no AL during probation, or reduced? Does unused AL carry over at yearly reset?
6. **Lunch**: is "lunch" the same thing as the existing "bath & lunch" service? Should the daily lunch count create an expense automatically, or only be a report next to Food purchases?
7. **Transport**: one driver per student, or AM/PM can differ? Need pickup addresses/times?
8. ~~Dashboard money~~ – answered by the spec: all finance moves to the Report tab. New question: does "Branch Admin: no salary" mean branch admins cannot see payroll?
9. **Saturday rule**: from Saturday morning (or Friday night) show next week? Also for parents?
10. **Parent password**: if two parents share the last 6 digits (different numbers), fine as long as the username is the full phone?
