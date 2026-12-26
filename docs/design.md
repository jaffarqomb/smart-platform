# Design: Smart Platform, Version 1 pilot

Status: Approved by the project owner, 2026-12-25, including the build order (section 10). Questions still open are listed in section 9. Source of truth for intent: [docs/intent.md](./intent.md). Where this document and the intent disagree, the intent wins and this document must be corrected.

Scope: the Version 1 pilot only. Everything the intent places in Phase 2 or later (BHD margin and profitability, pay rates and overtime cost, TOIL and financial benefit summaries, automated overload alerts, decision support beyond the 75% warning and the combined workload view, automatic BHD-to-hours conversion, real-time chat, leave management, Arabic) is excluded. No design is given for it.

No application code is included in this document. Test criteria are written as Pest test names and Given/When/Then statements.

---

## 0. Stack and installed packages

Checked against `composer.json` and `composer.lock` on this branch.

| Component | Required in composer.json | Locked version | Status |
| --- | --- | --- | --- |
| Laravel framework | ^13.17 | v13.49.0 | Installed |
| Livewire | ^4.4.12 | v4.4.13 | Installed |
| Flux (free edition) | ^2.13.1 | v2.22.0 | Installed. Not Flux Pro. |
| Filament | ^5.0 | v5.12.7 | Installed. Admin panel already exists at `/admin`. |
| Pest | ^5.5 (dev) | v5.5.0 | Installed. `pestphp/pest-plugin-laravel` ^5.0 is in require-dev. |
| Laravel Fortify | ^1.45.0 | v1.45.0 | Installed. Login, 2FA and passkeys are present. |
| openspout | not required directly | v4.33.1 | Present in the lock file only (transitive). Use for XLSX only if it is declared, see gap G3. |

Package gaps (no dependency changes are proposed here):

- G1. **Flux Pro is not installed.** The free stub set has no date picker and no tabs component. Screens below use `flux:input type="date"` and sectioned cards instead.
- G2. **No Pest browser plugin** (`pestphp/pest-plugin-browser` is absent). Acceptance tests are feature and Livewire tests. Browser-level checks are not part of this design.
- G3. **No XLSX writer is declared.** The intent allows "CSV/Excel". This design delivers CSV in the pilot. Excel needs an approved dependency or the transitive openspout package to be declared.
- G4. **No Sanctum, no spatie/laravel-permission.** Consistent with the no-API decision and with Laravel Policies. Nothing here requires them.
- G5. **Partly checked against framework documentation (2026-12-25).** Confirmed for the installed major versions: Livewire public properties reach the browser and `#[Locked]` blocks client changes; Filament's `canAccessPanel` and `strictAuthorization()`; Laravel's `lockForUpdate()` inside a transaction. Everything else must be checked when its feature is built.

Configuration the design needed (not dependencies):

- C1. `config/app.php` `timezone` is set to `Asia/Bahrain` (D12): done on `feat/foundation-auth-timezone`, not merged yet.
- C2. Fortify registration is turned off (R1.2): done on `feat/foundation-auth-timezone`, not merged yet.
- C3. `User` implements Filament's panel-access contract, `management` only (R2): done on `feat/foundation-auth-timezone`, not merged yet.

---

## 1. Unresolved-rules register

The intent (Q numbers kept as in the intent) and this design's own open questions (D numbers) are listed in section 9. This section records how the pilot behaves while each overtime and pay question is still open. Every interim behaviour is marked **INTERIM** and is set by a configuration value where noted. No rate, multiplier, threshold or eligibility value is guessed.

| Ref | Question (owner) | Pilot behaviour until answered | Where the answer plugs in | Blocks |
| --- | --- | --- | --- | --- |
| Q2 | Ramadan hours, eligibility, rate (HR/Mgmt) | **INTERIM:** the platform does not classify any hour as overtime automatically. Overtime exists only through approved requests (R11–R13). No Ramadan threshold exists. | An overtime classification setting, Phase 2 or a later pilot change | Overtime hours in Ramadan |
| Q4 | Double counting across daily, weekly, weekend and holiday rules (HR/Mgmt) | **INTERIM:** each time entry carries at most one overtime request link. An entry is counted once, either as regular or as overtime, and is exported once with its work date; overtime-linked entries are held for now (R16.8). Overlap between rules is never computed. | The export category rule (R16) | Overtime hours, export totals |
| Q5 | Eligibility of Team Leads, Account Managers and part-time creatives; who endorses a Team Lead (HR/Mgmt) | **INTERIM, while waiting:** only full-time Creative Team members can submit overtime requests (confirmed policy). Team Leads and Account Managers are blocked until HR/Management confirms their eligibility. Freelancers are excluded (confirmed policy). The eligible-role list is a configuration value, not code. | Eligibility setting (R11) | Overtime requests for Team Leads and Account Managers. Endorsement by a Team Lead for a Team Lead is "Management only", because no other endorser exists. |
| Q7 | Unapproved emergency or retroactive overtime (HR/Mgmt) | **INTERIM, while waiting:** requests are advance only (`work_date >= today()` in `Asia/Bahrain`, submitted before the work starts). A back-dated request is refused by validation. Excess or weekend hours logged without an `overtime_request_id` are still accepted as ordinary time entries and count toward the 75% warning; they are not classified as approved overtime. | Request validation (R11.2) | Recording emergency work as overtime |
| Q8 | Do rejected overtime hours still count to project hours and cost? (Mgmt/Finance) | **INTERIM:** rejected overtime hours remain logged time. They count toward the 75% warning (logged hours count from the moment they are logged) and they are excluded from the overtime export. Setting `count_rejected_overtime_toward_budget` is provided and defaults to on. | Budget usage rule (R9) | Project hour totals, budget warning |
| Q29 | Rolled-over retainer hours: is the 75% warning based on the month alone or on the total including roll-over? (Mgmt/AM) | **INTERIM, while waiting:** each retainer period's warning uses that month's effective hour budget (R5.5). Setting `retainer_warning_basis`, labelled on screen as interim, with values `month_only` or `total_with_rollover`; default `total_with_rollover`. | Effective hour budget (R5.5) | Retainer warnings in the pilot |
| D29 | Fixed-fee billing schedule: upfront, on completion or by milestone (Finance/Mgmt) | **INTERIM, while waiting:** fixed-fee BHD project values are held and left out of the monthly CSV. Finance takes them from the project screen for invoicing (R16.9). | Export rule (R16) | Fixed-fee values in the export |
| Q9–Q12, Q1 | Rates, TOIL, bonuses, allowances, overhead, pay rates | **Not in the pilot.** No pay-rate, rate-card, overtime-cost, TOIL or allowance table exists. See R20. | Phase 2 | Phase 2 margin, TOIL, financial summaries |
| Q18 | Completion percentage | **Not in the pilot.** No completion percentage is shown or stored. Hours are compared with the budget only. | Phase 2 | Hours against progress |
| Q19 (Phase 2 part) | Retainer revenue assignment | **Not in the pilot.** Retainer BHD values are stored per month (see D8). | Phase 2 margin | Margin |
| Q20, Q21, Q22, Q23 | Freelancer cost, buffer time, unbilled valuation, metric target | **Not in the pilot.** | Phase 2 or metrics | Margin, deadline alerts, metric 1 |

Rule for all interim settings: they are stored as configuration values with the default shown, a change of value never changes historical records, and each change is written to the audit log (R22). No interim setting may be read by the overtime definition, which the intent keeps separate from alert thresholds.

---

## 2. Requirements

Each requirement cites its intent section. Acceptance criteria are Pest test names (Given/When/Then, intent-level). Items marked **Gap** are not answered by the intent and are listed in section 9.

### R1. Accounts, roles and closed access

Intent: Users and roles; Out of scope (client access, multi-agency).

Requirements:

- R1.1 Six roles exist: Management/Founders, Account Manager, Team Lead, Creative, Finance/HR, Freelancer. Each user has exactly one primary role, stored in `users.role` (`management`, `account_manager`, `team_lead`, `creative`, `finance_hr`, `freelancer`). There is no `role_user` pivot table (D9).
- R1.2 Self-service registration is off. Accounts are created by Management.
- R1.3 Login uses the existing Fortify login. Two-factor authentication and passkeys are available as configured. Only one login path may grant access to the application (D16).
- R1.5 Two-factor authentication is mandatory for Management. A Management user who has not confirmed it can reach only the page for setting it up (D16).
- R1.4 Clients have no accounts and no routes.

Acceptance criteria:

- `it('does not offer registration to a guest')`: Given a guest, when they request the registration page, then they receive not found.
- `it('sends a Management user without two-factor to set it up')`: on `/dashboard` and `/admin`; other roles are not affected.
- `it('creates a user only through Management')`: Given a Creative, when they try to create a user, then the request is forbidden.
- `it('gives every role access to its own home page and no other')`: Given each role, when they sign in, then they see only the screens in section 7 for that role.
- `it('rejects an unauthenticated request to any project or time route')`: Given a guest, when they call any project, task, time, overtime or export route, then they are redirected to login.

### R2. Admin panel access

Intent: Users and roles; Finance/HR needs exports; Management needs reference data.

Requirements:

- R2.1 Only `management` may access the Filament panel at `/admin` (`canAccessPanel`). `account_manager`, `team_lead`, `creative`, `finance_hr` and `freelancer` are refused with `403` and use the daily-work screens. Finance/HR is view and export only (intent), and works from `/exports/monthly`.
- R2.2 The panel gate is an explicit rule on the user model, not an accident of the default.

Acceptance criteria:

- `it('lets Management into the admin panel')`.
- `it('refuses Account Managers, Team Leads, Creatives, Finance/HR and Freelancers at the admin panel with 403')`.

### R3. Departments and team membership

Intent: Teams; Users and roles (departments such as Design, Video/Motion, Copywriting/Content, Digital/Social, each with a Team Lead).

Requirements:

- R3.1 A department has one Team Lead.
- R3.2 Each Creative and each Team Lead belongs to exactly one department (Gap, D6 for multiple departments).
- R3.3 Management, Account Managers and Finance/HR have no department.
- R3.4 Freelancers have no department (Gap, D7).
- R3.5 The Team Lead is not counted in the creative team (intent), so department headcount for the team view excludes the Team Lead.

Acceptance criteria:

- `it('assigns one Team Lead per department')`.
- `it('lets a Team Lead see only people and work in their own department')`.
- `it('does not count the Team Lead as a creative in the department roster')`.

### R4. Clients and projects

Intent: Project tracking; Budgets.

Requirements:

- R4.1 A project belongs to one client and one Account Manager.
  - Being a project's Account Manager is a relationship on the record, separate from the user's role: `projects.account_manager_user_id` may reference a user whose role is `account_manager` or `management` (D9).
- R4.2 A project is either fixed-fee or monthly retainer.
- R4.3 A project records a deadline and a status (active, complete, archived). Completion is recorded by the Account Manager after client approval.
- R4.4 The BHD value and the planned hours are entered separately. The platform never converts one into the other (intent: no automatic conversion).
- R4.5 Only the Account Manager of the project or Management may create or edit project fields.

Acceptance criteria:

- `it('creates a fixed-fee project with a BHD value and planned hours as separate fields')`.
- `it('never derives planned hours from the BHD value')`.
- `it('lets only the owning Account Manager or Management edit a project')`.
- `it('refuses a second Account Manager on the same project')`.

### R5. Budget periods and retainers

Intent: Budgets; Monthly retainers; Q29 (open).

Requirements:

- R5.1 Every project has one or more budget periods. A fixed-fee project has one period covering its life. A retainer has one period per calendar month.
- R5.2 A period holds the base hour budget and, for a fixed-fee project, the BHD value. For a retainer, a monthly BHD value is recorded only if the Account Manager enters one (D8).
- R5.3 For a retainer, the Account Manager chooses what happens to unused hours: expire at month-end (default) or roll over, with an optional cap in hours or an optional expiry date.
- R5.4 Going over a period's hours requires a scope change (R6).
- R5.5 A budget period's **effective hour budget** is `base_hours` + rolled-over hours carried into the period + the hours of billed scope changes assigned to it. Rolled-over hours are zero for a fixed-fee project and for a retainer whose unused hours expire. Hours roll over only from the calendar month directly before: if a paused retainer missed a month, its earlier unused hours expire (D34). It is computed, not stored. Every requirement uses this one effective hour budget for percentages and the 75% warning. Its formula is chosen by the setting `retainer_warning_basis`, labelled on screen as interim while Q29 is open: `total_with_rollover` (default) is the sum above; `month_only`, if Management chooses it, leaves the rolled-over hours out.
- R5.6 A fixed-fee project's period is created with the project. For an active retainer, a daily scheduled task creates the current month's period if it is missing, copying `base_hours` and the unused-hours settings from the latest earlier period. Months missed while a retainer was paused are not created afterwards. `value_bhd` is left empty for the Account Manager to enter (D8, D32).

Acceptance criteria:

- `it('creates one budget period per calendar month for a retainer')`.
- `it('creates the next retainer month once, copying hours but not the BHD value')`: running the task twice creates one period.
- `it('defaults a retainer to expiring unused hours at month-end')`.
- `it('applies a roll-over cap when one is set')`.
- `it('expires unused hours when the retainer missed a month in between')`.
- `it('computes the effective hour budget as base plus rolled-over plus billed scope change hours')`: 40h base, 10h rolled over and 10h billed give 60h, and the warning is raised at 45h.
- `it('leaves rolled-over hours out when the retainer warning basis is month_only')`: the same period gives 50h.
- `it('does not let a logged hour above the budget through without a scope change')`: Given a period at its budget, when a Creative logs more hours to it, then the entry is saved and the period is flagged for a scope change request (the platform warns, it does not block; see D10).

### R6. Scope changes

Intent: Scope changes.

Requirements:

- R6.1 A scope change is logged as a formal request before work on it starts. It holds a description, planned hours, and, if billable, a BHD amount.
- R6.2 Management decides: bill, absorb, refuse, or defer (move to another project).
- R6.3 "Bill" requires that client approval is recorded first. It sets `status = 'billed'` and the target `budget_period_id`, so only the approved extra hours (`planned_hours`) are added to that period's effective hour budget (R5.5); `base_hours` does not change. The billed BHD amount stays only in `scope_changes.amount_bhd` and is never added to `budget_periods.value_bhd`, so R16.11 exports and stamps it once.
- R6.4 "Absorb" approves the hours as non-billable. Absorbed hours count toward logged hours and the warning but add no BHD.
- R6.5 "Defer" records the target project.
- R6.6 Account Managers create scope changes and record client approval on their own projects. Management decides.
- R6.7 Hours can be logged on a task linked to a `requested` scope change (D11). Each such entry sends an in-app warning (D14) to Management, the project's Account Manager and the Team Lead of the entry's `department_id` (none when it is null). Creatives and Freelancers never receive it, and the response to the logger carries no scope warning.
- R6.8 When Management refuses a scope change, or the Account Manager records that the client declined it, its status becomes `refused` and `refused_at` is set. No time entry may have a `work_date` after the Bahrain date of the refusal on a task linked to a refused scope change, whether the entry is newly created, edited while pending, resubmitted after return, or created as a replacement via Void & Replace. Work dated on or before that date (`work_date <= DATE(refused_at)` in `Asia/Bahrain`) is allowed.

Acceptance criteria:

- `it('refuses to bill a scope change without a recorded client approval')`.
- `it('adds billed hours to the chosen budget period only after approval')`: the period's effective hour budget rises by `planned_hours`, while its `base_hours` and `value_bhd` do not change and `amount_bhd` stays on the scope change.
- `it('records absorbed hours as non-billable')`.
- `it('warns decision-makers when hours are logged on a requested scope change')`: the entry is saved; Management, the project's Account Manager and the logging department's Team Lead are warned; the Creative's screen and action response show no scope warning, and a Freelancer gets none.
- `it('accepts work done up to the refusal date and refuses later work')`: the scope change is refused on Tuesday. On Wednesday, Monday's and Tuesday's work are accepted and Wednesday's is refused, each checked for a new entry, a pending edit, a resubmission and a Void & Replace replacement.
- `it('sets refused_at when the client declines')`.
- `it('lets only Management decide a scope change')`.

### R7. Tasks

Intent: Project tracking step 1 and step 3; Teams.

Requirements:

- R7.1 A task belongs to one project. It holds a title, a short status note history, a due date, planned hours, a status (to do, in progress, blocked, done), and an optional link to external files (no file storage).
- R7.2 A task is assigned to a department or to a person. A department task can be taken by a person later (Gap, D5).
- R7.3 Account Managers assign tasks on their own projects. Management assigns anywhere. Team Leads rebalance tasks only within their department, and can create a task under their own department when it is helping another (R7.5).
- R7.4 Freelancers see only their own assigned tasks and their planned hours.
- R7.5 Task-department invariant (D4): when `task.department_id` is not null, an internal assignee must belong to that department (`assignee.department_id === task.department_id`). A freelancer (no department) can be assigned only to a task with no department. For short-notice help across departments, an Account Manager, Management or the helping department's Team Lead creates a separate task under the helping department; nobody is assigned to another department's task.
- R7.6 Department transfer: when a user moves to a new department, every task assigned to them in the old department with `status != 'done'` is unassigned (`assignee_user_id = null`) in the same transaction. The task stays in the old department's queue, and the old Team Lead is notified in the app (D14). Time entries keep their `department_id`.

Acceptance criteria:

- `it('lets an Account Manager create a task only on their own project')`.
- `it('lets a Team Lead move a task only within their department')`.
- `it('refuses an assignee from another department on a department task')`: `assignee.department_id` must equal `task.department_id`, and a freelancer is refused on any department task.
- `it('unassigns incomplete tasks in the old department when a user transfers')`: tasks that are not `done` have no assignee and stay in the old department, `done` tasks are unchanged, and the old Team Lead is notified.
- `it('shows a Freelancer only their own assigned tasks')`.
- `it('stores short status notes, not chat threads')`.

### R8. Daily time logging

Intent: Time logging and approval; Project tracking step 3.

Requirements:

- R8.1 Each time entry is for one task and one work date. The person enters the real minutes worked (`minutes_worked`), and the entry also holds the rounded `hours` (R8.5). On an ordinary entry both are above zero; only an adjustment entry (R10.9) may be negative.
- R8.2 Entries are logged daily. Weeks run Sunday through Saturday in `Asia/Bahrain` (D1, D12). The `work_date` window depends on where the entry is in its life:
  - **New ordinary entry** (`adjusts_time_entry_id` and `replaces_time_entry_id` both null), with all dates in `Asia/Bahrain`, `current_week_start` the Sunday that opens today's week and `previous_week_start = current_week_start - 7 days`:
    - On Sunday (`00:00:00` to `23:59:59`): `previous_week_start <= work_date <= today()`. A Saturday or other prior-week entry belongs to the week of its `work_date` and joins that completed week's review.
    - Monday to Saturday: `current_week_start <= work_date <= today()`.
  - **Resubmitting a returned ordinary entry** (same record, `returned` to `pending`): `task_id` cannot change; `minutes_worked` and note can. `work_date` may stay or move within the entry's original week: `original_week_start <= work_date <= min(original_week_end, today())`.
  - **Void & Replace** (`replaces_time_entry_id` set): `work_date` is within the voided entry's original week and `<= today()` (R10.12).
  - **Adjustment** (`adjusts_time_entry_id` set): exempt from the current week; `adjustment.work_date === parent.work_date`.
  - **Editing a pending ordinary entry** (`pending` to `pending`): `minutes_worked`, `note`, the assigned `task_id` (R8.4, R15.2; a new task that has a department must match the entry's `department_id`) and `work_date` can change. `work_date` stays within the entry's original week: `original_week_start <= work_date <= min(original_week_end, today())`.
  - **Editing a pending adjustment**: `minutes_worked`, `hours` (R10.10) and `note` only.
- R8.3 A logged entry counts toward the 75% warning immediately, before approval. A `voided` entry counts toward nothing.
- R8.4 Creatives can log ordinary entries only to tasks assigned directly to them, or to their department's tasks (`task.department_id === user.department_id`), on projects they work on (D4). Freelancers log only to their own tasks. Team Leads and Account Managers log to tasks assigned to them. Management does not log time (D22). The rule is checked when an entry is created and when its `task_id` changes; keeping the same task on a pending edit or resubmission is not re-checked, so a transfer does not strand an open entry. Void & Replace has its own rule (R10.12), as does approved overtime after a transfer (R15.4).
- R8.5 On an ordinary entry the platform works out `hours` from `minutes_worked`, in 15-minute steps (0.25 h), always rounded up: 25 minutes is 0.50 h (D3). The person never enters `hours`. Budgets, percentages and warnings use `hours`; payroll uses `minutes_worked` (Q30, R16.12). Adjustments are the one exception: their `hours` are entered, not worked out, because rounding depends on the whole entry and not on the change. For example, correcting 25 minutes to 20 changes the minutes by -5 and the hours by 0, since both round to 0.50 h. The form suggests the figure and the approver checks it (R10.9).
- R8.6 Time is combined per person, per task, per day (D3). A person has at most one ordinary, non-voided entry for the same task, `work_date` and `overtime_request_id` (no request counts as one value, so regular and overtime-linked time stay separate). Adjustments are exempt. More work on the same task and day goes into the existing entry: edit it while `pending`, resubmit it if `returned`, ask the approver to return it if `approved`, or add an adjustment once exported. The rule is checked on creation, on a pending edit that changes the task or date, on resubmission that changes the date, and on Void & Replace, inside a transaction that locks the logger's user row. If a Void & Replace target already has an entry for that day, it is refused: the logger adds the time to that entry and cancels the returned one.

Acceptance criteria:

- `it('saves a time entry against a task with a work date and hours')`.
- `it('counts a logged entry toward the budget warning before it is approved')`.
- `it('refuses a Freelancer time entry on a task that is not theirs')`.
- `it('refuses negative or zero minutes on an ordinary entry')`: adjustment entries follow R10.9 and R10.10 instead.
- `it('dates a new entry by the Bahrain day and week')`: Given `$this->travelTo('2026-12-26 22:00:00 UTC')`, when a Creative opens the time log, then the default `work_date` is Sunday `2026-12-27` and it belongs to the Sunday to Saturday approval week that starts that day. That instant is Saturday 22:00 UTC and Sunday 01:00 in Bahrain. Run it once under `UTC` first: it should fail, which shows it tests the timezone and not date arithmetic.
- `it('refuses a future work date on a new ordinary entry')`: on a Sunday, logging the coming Thursday is refused.
- `it('refuses a new ordinary entry outside the current week')`: in April, logging 18 March is refused.
- `it('accepts Saturday work logged on Sunday')`: frozen at `2026-12-27 23:30:00 Asia/Bahrain`, logging `work_date = '2026-12-26'` is accepted and belongs to the 20 to 26 December week.
- `it('refuses last Saturday from Monday')`: frozen at `2026-12-28 00:05:00 Asia/Bahrain`, logging `work_date = '2026-12-26'` is refused.
- `it('refuses the Saturday two weeks back on Sunday')`: frozen at `2026-12-27 12:00:00 Asia/Bahrain`, logging `work_date = '2026-12-19'` is refused.
- `it('limits resubmission of a returned entry to its original week')`: Given an entry for Thursday 2026-12-24, returned on Sunday 2026-12-27, resubmitting with 2026-12-24 or 2026-12-23 is accepted; 2026-12-16 and 2026-12-28 are refused.
- `it('refuses a task change on resubmission')`.
- `it('voids and replaces a returned entry logged to the wrong task')`: Given that returned entry, Void & Replace marks the old row `voided`, removes its hours from budget and 75% totals, and creates a `pending` row on the correct task for 2026-12-24 with `replaces_time_entry_id` set.
- `it('refuses a second replacement or a resubmission of a voided entry')`.
- `it('rounds real minutes up to the next 15 minutes and keeps both')`: 5 minutes gives 0.25 h, 15 gives 0.25 h, 25 gives 0.50 h and 480 gives 8.00 h.
- `it('refuses a second entry for the same person, task and day')`: checked for a new entry, a pending edit and a Void & Replace; a voided entry does not count, and an overtime-linked entry may sit beside a regular one.

### R9. The 75% hour-budget warning

Intent: Decision support; Budgets; Monthly retainers; Metric 2.

Requirements:

- R9.1 A warning is raised when a budget period's logged hours reach 75% of its effective hour budget (R5.5).
- R9.2 A warning is raised once per period. It is cleared if usage falls back below 75% (for example after a reversed entry). A later crossing raises a new warning. **INTERIM** on the re-raise rule (D13).
- R9.3 Recipients: Management (all projects), Account Managers (all projects), Team Leads (projects their department works on). Creatives, Freelancers and Finance/HR do not receive it.
- R9.4 Team Leads see overall budget consumption as a rounded percentage, with the 75% warning on their department's projects. Creatives see the plain rounded percentage, including values above 75%, without the warning alert or badge. For these two roles the UI never renders the project-wide total used hours or total project hour budget fields, and Team Leads do not see other departments' hours.
- R9.5 Delivery in the pilot is in-app on the dashboard. No email or push (D14).
- R9.6 Retainer warnings use each period's effective hour budget (R5.5), including the Q29 interim setting.

Acceptance criteria:

- `it('raises the warning when logged hours reach 75 percent of the period total')`.
- `it('raises the warning only once per period while usage stays above 75 percent')`.
- `it('counts pending hours toward the warning')`.
- `it('does not show the warning to a Creative')`.
- `it('does not show a Team Lead the hours of another department behind the percentage')`.
- `it('omits total used hours and total project hour budget from component state for Team Leads and Creatives')`: with a 160-hour budget, 37 Design hours and 51 Video hours logged (88 used, 55%), the Design Team Lead's component data contains 37 and 55% and not 88, 160 or the 75% warning badge; a Creative's page and component data contain neither 88 nor 160.
- `it('shows the 75% warning badge to a Team Lead at or above threshold without revealing totals')`: Given a 160-hour project budget with 45 Design hours and 83 Video hours logged (128 total used, 80%), when the Design Team Lead views the project, then their component data contains 45 (department subtotal), 80% and the 75% warning badge, and does not contain 128 (total used) or 160 (total budget).
- `it('raises the 75% warning against the effective budget including rolled-over hours')`: 40h base plus 10h rolled over gives 50h; at 30h (75% of base) there is no warning, and at 37.5h there is one.
- `it('shows a Creative a percentage above 75 without the warning badge')`.
- `it('uses the interim retainer basis set in configuration')`.

### R10. Hour approval

Intent: Time logging and approval of regular hours (Q28 closed).

Requirements:

- R10.1 Approval is per entry, and the weekly review is a view that groups entries by week (see D1). An entry is approved by exactly one approver.
- R10.2 Creatives' entries are approved by the Team Lead of the department recorded on the entry (`time_entries.department_id`), even if the Creative has since transferred.
- R10.3 Freelancers' entries are approved strictly by the user in `projects.account_manager_user_id` of the task's project, whether that user's role is `account_manager` or `management`. No other user can approve them.
- R10.4 Team Leads' and Account Managers' entries are approved by Management.
- R10.5 Approvers cannot approve their own entries.
- R10.6 An approved entry is locked for the logger. Before export finalisation, its approver can return it with a reason, and the logger resubmits it (R8.2) or uses Void & Replace (R10.12). Once it is stamped with an `export_batch_id` it is permanently immutable: no edit, return or delete. Finalise and Return lock the same row, so only one of them can win (R10.15, R16.8). The lock comes from the stamp, not from the calendar month ending (D2).
- R10.7 Finance/HR cannot edit any entry (intent).
- R10.8 Finance/HR sees approved hours only. Pending or returned entries are never shown to them.
- R10.9 A correction after export is a new, append-only adjustment entry whose `adjusts_time_entry_id` points to an ordinary entry, never to another adjustment (the parent has `adjusts_time_entry_id` null). The original logger or their approver may create it. Every column has one source:

  | Source | Columns |
  |---|---|
  | Parent entry | `user_id`, `task_id` (and so the project), `department_id`, `work_date`, `overtime_request_id` |
  | Creator | `created_by_user_id` = `auth()->id()` |
  | Input | `adjusts_time_entry_id` (an ordinary entry only); `minutes_worked` and `hours` (in 0.25 h steps), each a signed change, not both zero, neither net below zero under R10.10; the form suggests the `hours` and the approver checks them; `note` (required, not blank) |
  | System | new `id`, `status = 'pending'`, `version = 1`, `logged_at = now()`; `export_batch_id`, `replaces_time_entry_id`, `approved_by_user_id`, `approved_at` and `return_reason` are null |

  The form request does not accept `user_id`, `task_id`, `overtime_request_id` or any other parent or system column from the user.
- R10.10 An adjustment is saved, edited, resubmitted, returned or voided inside a database transaction that takes `lockForUpdate()` on the parent entry and enforces `parent.hours + sum(approved and pending adjustments of the parent) + new_adjustment.hours >= 0`, where the sum leaves out the row being changed and `new_adjustment.hours` is what that row will count after the change (0 if it is returned or voided). The same check applies to `minutes_worked`. A change that would break either is refused. Voided adjustments are not counted.
- R10.11 An adjustment takes the original entry's `work_date`, so it counts against that project or retainer period: the 75% state is recalculated against the effective hour budget (R5.5, R9.2) and roll-over is updated if enabled. Finance receives it in the next unfinalised export batch, unless it is linked to an overtime request, in which case it is held (R16.8).
- R10.12 Void & Replace applies to a returned ordinary entry logged to the wrong task. The logger runs it in one transaction with `lockForUpdate()` on the returned entry. The old entry becomes `voided`, which is final: it is excluded from budget totals, 75% warnings, edits, resubmission, approval and export. A new ordinary `pending` entry is created with `replaces_time_entry_id` pointing to it, with the corrected task, hours and note (R8.2). R15.2 applies to the new entry.
  - Task choice (exempt from R8.4's current-department rule, so it still works after a transfer): when the voided entry has a `department_id`, the logger may choose any task of that department (`task.department_id === voided_entry.department_id`) that is not `done`, on any active project, so a wrong-project entry can be fixed and the same Team Lead still approves it. When it has none, the logger may choose any such task assigned to them; a freelancer's replacement is approved by the replacement project's Account Manager (R10.3).
  - Overtime link: when the voided entry has an `overtime_request_id`, the replacement keeps it, and the replacement task must be on the request's project (R15.2). This narrows the any-active-project choice above. A replacement on another project is refused; what should happen to retroactive overtime in that case is open (D2).
- R10.13 Nobody may approve an adjustment they created (`approved_by_user_id !== created_by_user_id`), whoever's entry it adjusts. If the logger created it, their normal approver approves (R10.2 to R10.4). If a Team Lead or Account Manager created it, Management approves. If a Management user created it, a different Management user approves.
- R10.14 A time entry changes status only as listed below. Every other transition is refused. The owner is the logger (`user_id`) of an ordinary entry and the creator (`created_by_user_id`) of an adjustment. The approver is set by R10.2 to R10.5 and R10.13. Stamped means `export_batch_id` is set.

  | From | To | Who and condition |
  |---|---|---|
  | (new) | `pending` | Logger (ordinary entry, including a Void & Replace replacement); logger or their approver (adjustment) |
  | `pending` | `pending` | Owner edit (R8.2) |
  | `pending` | `voided` | Owner cancel |
  | `pending` | `approved` | Approver |
  | `pending` | `returned` | Approver, with a reason |
  | `returned` | `pending` | Owner resubmits (R8.2) |
  | `returned` | `voided` | Owner: Void & Replace (ordinary entry, R10.12) or Void/Cancel |
  | `approved`, not stamped | `returned` | Approver, with a reason |
  | `approved`, stamped | none | Terminal |
  | `voided` | none | Terminal |

- R10.15 Optimistic locking. Every entry starts at `version = 1`, and every edit or transition increments it. The review UI captures `version` when it loads the entry (a `#[Locked]` Livewire property). Approve and Return each run in a database transaction that takes `lockForUpdate()` on the entry, then check `version === expectedVersion`; Return also checks `export_batch_id IS NULL`. If either check fails (for example, the owner edited `hours`, `task_id`, `work_date` or `note` while it was `pending`, or Finalise stamped the row), the action is refused, the entry is left as it is, and the approver is asked to review it again. Finalise's stamp also increments `version` (R16.8).

Acceptance criteria:

- `it('routes a Creative entry to their department Team Lead')`.
- `it('routes a Freelancer entry to the Account Manager of the task project')`.
- `it('lets a founder who is the project Account Manager approve freelancer hours')`: a `management` user set as `projects.account_manager_user_id` approves a freelancer entry on that project, and another Account Manager is refused.
- `it('routes entries by the department that did the work across a transfer')`: a Creative logs 5.00h on Monday in Design, transfers to Video mid-week and logs on Wednesday. Monday's entry goes to the Design Team Lead and Wednesday's to the Video Team Lead. After Monday's entry is exported, the logger adds a -2.00h adjustment in April: it has `department_id` = Design, the Design Team Lead approves it, and the Design subtotal drops from 5.00h to 3.00h.
- `it('lets a transferred Creative void and replace within the original department')`: after moving from Design to Video, the logger replaces a returned Design entry with a different Design task on another project. The replacement keeps `department_id` = Design.
- `it('keeps a replacement of an overtime-linked entry on the request project')`: a returned entry with an `overtime_request_id` can be replaced with a task on the same project and keeps the link; a task on another project is refused and the entry stays `returned`.
- `it('routes a Team Lead entry to Management')`.
- `it('refuses an approval of an entry by its own logger')`.
- `it('refuses an edit to an approved entry by Finance/HR')`.
- `it('returns an approved entry to the logger with a reason')`.
- `it('refuses to return or edit an exported entry')`.
- `it('accepts an adjustment that brings the net to 0.00 hours')`: Given an exported 5.00h entry, an adjustment of -5.00h is saved.
- `it('refuses an adjustment that takes the net below zero')`: Given an exported 5.00h entry, an adjustment of -5.25h is refused.
- `it('refuses an adjustment that changes neither minutes nor hours')`.
- `it('copies overtime_request_id and the other parent columns onto an adjustment')`.
- `it('refuses an adjustment without a note')`, for a missing and a blank note.
- `it('ignores a tampered user_id on an adjustment')`: the saved row has the parent's `user_id`.
- `it('refuses an adjustment of an adjustment')`.
- `it('counts an adjustment in the period of the original work date')`.
- `it('accepts a late adjustment on the original work date')`: an adjustment submitted in April for an exported 18 March 2026 entry is saved with `work_date` 2026-03-18.
- `it('includes pending adjustments in the net-hours check')`: Given an exported 5.00h entry, two pending negative adjustments are summed: a net of 0.00h is accepted and a total of -5.25h is refused.
- `it('refuses a Team Lead approving an adjustment they created')`: Given a Team Lead's adjustment on Ahmed's entry, the Team Lead is refused and Management can approve it.
- `it('shows Finance/HR no entry that is not approved')`.
- `it('refuses a disallowed status transition')`, with a Pest dataset (R10.14). Each case is refused and leaves the row unchanged:
  - `voided` to `pending`, `approved` or `returned`
  - `approved` (stamped) to `returned`, `pending` or `voided`
  - `approved` (not stamped) to `voided` or `pending`
  - `returned` to `approved`
  - `pending` to `approved` by the entry's logger
  - `pending` to `approved` on an adjustment by its creator
- `it('refuses an approval when the entry changed after the approver loaded it')`: load the review component on a `pending` 6h entry (`version = 1`), update the entry to 9h (`version = 2`), then call approve. The approval is refused and the entry stays `pending` at 9h.
- `it('refuses a change that would take the net below zero')`: Given an exported 5.00h entry with pending adjustments of +3.00h and -7.00h, cancelling or returning the +3.00h one is refused.
- `it('refuses a return from a screen loaded before finalise')`: the approver loads an approved entry at `version = 3`, Finalise bumps it to `4`, and Return with `expectedVersion = 3` is refused; the entry stays `approved` and stamped.
- `it('locks the same time entry row in finalise and return')`: run on the production database engine, because SQLite (`:memory:`) ignores `lockForUpdate()` and would prove nothing.

### R11. Overtime requests

Intent: Overtime; Confirmed overtime policy (items 1–4).

Requirements:

- R11.1 A request captures the person, the project, the work date, the requested hours, a reason category (client delay, internal rework, other) and a free-text reason.
- R11.2 A request is raised before the work starts. While Q7 is open, validation refuses a `work_date` earlier than `today()` in `Asia/Bahrain`. No start time is captured, so a request dated today cannot be checked against the time the work began.
- R11.3 Eligible roles are full-time Creatives only (confirmed). Freelancers cannot raise requests (confirmed). Team Leads and Account Managers are blocked from raising them until HR/Management confirms their eligibility (Q5 interim, configurable). "Full-time" is read from `users.is_full_time`, set by Management and off by default (D33).
- R11.4 The platform does not compute overtime from logged hours in the pilot. The confirmed definition (8h/day, 40h/week, Friday/Saturday, public holidays) is recorded in the intent and is not implemented as a rule here (see section 1, Q2 and Q4).

Acceptance criteria:

- `it('lets a full-time Creative raise an overtime request with project, date, hours and reason')`.
- `it('refuses an overtime request from a Freelancer')`.
- `it('refuses an overtime request from a Creative who is not full-time')`.
- `it('refuses an overtime request from a Team Lead while the eligibility setting is off')`.
- `it('refuses a back-dated overtime request')`: `work_date` yesterday in Bahrain is refused; today and tomorrow are accepted.
- `it('refuses an overtime request from a Team Lead or an Account Manager')`.
- `it('accepts weekend hours without a request as an ordinary entry counted toward the warning')`.
- `it('does not derive overtime hours from logged time')`.

### R12. Team Lead endorsement

Intent: Overtime approval route; Q6 and Q27 (closed).

Requirements:

- R12.1 Each request goes first to the Team Lead of the department recorded on the request (`overtime_requests.department_id`, copied from the requester's `department_id` at submission and never changed), even if the requester has since transferred.
- R12.2 The Team Lead may endorse, or decline with a reason. A declined request still goes to Management, marked "not endorsed" with the reason.
- R12.3 If the Team Lead has not responded when Management decides, the endorsement is recorded as "skipped". The platform does not define "away" and has no absence waiting period (Gap, D15).
- R12.4 An endorsement after Management has decided is refused.

Acceptance criteria:

- `it('sends a request to the requester Team Lead first')`.
- `it('requires a reason when a Team Lead declines')`.
- `it('passes a declined request to Management marked not endorsed with the reason')`.
- `it('records the endorsement as skipped when Management decides before the Team Lead responds')`.
- `it('refuses an endorsement by a Team Lead of another department')`.
- `it('keeps a request with the submitting department after a transfer')`: Ahmed submits a request in Design and moves to Video. The Video Team Lead cannot endorse it; the Design Team Lead can.
- `it('refuses an endorsement after Management has decided')`.

### R13. Management decision on overtime

Intent: Overtime; Confirmed overtime policy item 2 (approval before work); Decision support row "Decide on overtime requests".

Requirements:

- R13.1 Management alone decides approve or reject, at any time and without waiting. Management may approve fewer hours than requested; the approved hours are recorded.
- R13.2 A request is decided before the work (confirmed policy). What happens to a request still `pending` after its `work_date` is open (Q7).
- R13.3 The decision records the decider, the time and a note.
- R13.4 A rejected request keeps its logged time (interim Q8).

Acceptance criteria:

- `it('lets only Management approve or reject an overtime request')`.
- `it('records approved hours that can be less than the requested hours')`.
- `it('keeps time logged against a rejected request in logged hours')`.

### R14. Overtime visibility

Intent: Overtime; Users and roles.

Requirements:

- R14.1 Creatives see their own requests and their status only.
- R14.2 Team Leads see requests whose `department_id` is their department (for endorsement and for the department view).
- R14.3 Management sees all requests with requester, project, reason, endorsement state (endorsed, declined, skipped) and decision, and sees overtime hours by person and project.
- R14.4 Finance/HR sees approved overtime only: requester, project, work date, approved hours. Reasons and endorsement text are not shown (D17).
- R14.5 Account Managers: do not see overtime on their projects (D18).

Acceptance criteria:

- `it('shows a Creative only their own overtime requests')`.
- `it('shows a Team Lead only requests from their department')`.
- `it('shows Finance/HR approved overtime hours and no pending request')`.
- `it('shows Management overtime hours by person and by project')`.

### R15. Linking overtime to time

Intent: Overtime; Monthly export (approved overtime hours).

Requirements:

- R15.1 An overtime request can have time entries linked to it, each entry with a work date and hours.
- R15.2 The linked entry's project must match the request's project (application rule).
- R15.3 An entry is linked to at most one request, and the request's approved hours cap the linked time (**INTERIM**, D19). The cap compares `minutes_worked`, because rounding never creates overtime (Q30).
- R15.4 **INTERIM (D30):** an employee who transfers can still log against their own approved request from the old department. The entry is accepted when its task is on the request's project (R15.2), belongs to the request's department (`task.department_id === overtime_request.department_id`) and is not `done`. This is exempt from R8.4's current-department rule, at creation and on a pending edit. The entry copies `department_id` from the request, so the old department's Team Lead approves it. All other date, cap and refusal rules still apply.
- R15.5 Management's review list shows entries where `time_entry.user.department_id !== overtime_request.department_id`. It is worked out when the list is read; there is no flag column.

Acceptance criteria:

- `it('links time entries to an approved overtime request on the same project')`.
- `it('accepts approved overtime logged after a transfer')`: after moving from Design to Video, Ahmed logs on a Design task on the request's project. The entry has `department_id` = Design, the Design Team Lead approves it, and it appears on Management's review list.
- `it('refuses the post-transfer exemption without an approved request')`: the same entry is refused with no `overtime_request_id`, with a request that is not approved, or on a task of another project or department.
- `it('refuses a link to a request on a different project')`.
- `it('holds an entry linked to a request out of the export')` (R16.8).

### R16. Monthly export for Finance

Intent: Monthly export for Finance (Q26 closed).

Requirements:

- R16.1 The export is generated on demand for a calendar month, by Management or Finance/HR, as a draft preview or as Finalise & Export Month.
- R16.2 Included: approved regular hours and approved freelancer hours (approved overtime hours are held by R16.8 until HR/Management confirms the overtime payout policy), by person and project; BHD project values (fixed-fee values are held, R16.9) and billable scope change amounts.
- R16.3 Excluded: pay rates, overtime costs, margins, pending or unapproved hours and rows, all overtime requests and overtime-linked entries (R16.8), rejected overtime, and any BHD figure for a project not included in the period.
- R16.4 Each entry appears once, in one category, with its work date (interim Q4). Across finalised batches, every approved record that is not held is exported exactly once.
- R16.5 Each finalisation is recorded as an export batch with the requester, the period end, the time, the row count and `frozen_csv`, the exact CSV produced from the claimed rows.
- R16.6 Format: CSV in the pilot (G3). While the overtime hold applies, the file has no overtime column (not a `0.00` one) and starts with a metadata line above the headers: "NOTE: Overtime requests and overtime-linked time entries are excluded from this file pending HR/Management confirmation."
- R16.7 A draft CSV download creates no batch, stamps nothing and locks nothing. It uses the same row filter and metadata line as Finalise.
- R16.8 **INTERIM (D19, D30):** while the overtime policy questions are open (which figure is paid when worked and approved hours differ, either way; unlinked excess hours; overtime across a transfer), for hours, Finalise & Export Month claims only `time_entries` where `status === 'approved'`, `export_batch_id IS NULL`, `overtime_request_id IS NULL` and `work_date <= period_end`, so late-approved entries from earlier months are included. All `overtime_requests` and all linked `time_entries` (`overtime_request_id IS NOT NULL`, adjustments included) stay unstamped (`export_batch_id = NULL`). It runs in one database transaction, locks each row it claims with `lockForUpdate()`, then sets `export_batch_id = $batch->id` and `version = version + 1` on each. In the same transaction it writes the CSV of the claimed rows to `export_batches.frozen_csv`, which is never changed afterwards. The hold does not catch excess hours logged without a request link: they export as regular hours. Holding overtime falls short of the intent, which has Finance include approved overtime hours in the monthly export.
- R16.11 In the same transaction as R16.8, with `lockForUpdate()`, Finalise claims and stamps billable amounts (`export_batch_id = $batch->id`), with dates taken in `Asia/Bahrain`:
  - `budget_periods` where `export_batch_id IS NULL`, the project's `budget_model` is `retainer`, `value_bhd IS NOT NULL` and `period_start <= batch.period_end`. A period with no value yet stays unstamped, so the value can still be entered and billed later (D8). `fixed_fee` periods stay unstamped (R16.9).
  - `scope_changes` where `export_batch_id IS NULL`, `status = 'billed'`, `amount_bhd IS NOT NULL`, `client_approved_at IS NOT NULL` and both `DATE(decided_at)` and `DATE(client_approved_at)` are on or before `batch.period_end`.
  - A scope change's `amount_bhd` is exported from its own row only. Billing it does not add to the period's `value_bhd`.
- R16.9 **INTERIM (D29):** `budget_periods.export_batch_id` and `scope_changes.export_batch_id` exist. While the fixed-fee billing timing is open, `fixed_fee` `budget_periods` remain unstamped (`export_batch_id = NULL`) and their BHD project values are left out of the CSV. Once a `budget_period` or `scope_change` is stamped (`export_batch_id IS NOT NULL`), it cannot be deleted and its billing facts are permanently locked: `value_bhd` on a period; `amount_bhd`, `status`, `decided_at` and `client_approved_at` on a scope change. `base_hours` and the roll-over settings on a period stay editable. Leaving fixed-fee values out is a shortfall against intent line 23, which has Finance export BHD project values monthly. Until then Finance takes fixed-fee project values from the project screen for invoicing.
- R16.10 A finalised file is downloaded by batch, from `/exports/batches/{exportBatch}/download`. It streams `frozen_csv` as stored and never re-reads users, departments, projects or time entries, so later approvals and renames do not alter it.
- R16.12 People are paid for real time (confirmed by HR/Management, as reported by the project owner on 2026-12-25, Q30). In the export, every hours figure is the total of `minutes_worked`, in whole minutes so that nothing is rounded again. The rounded `hours` are used only for project budgets, percentages and warnings, and do not appear in the file. This applies to the draft preview and to Finalise.

Acceptance criteria:

- `it('exports only approved hours for the chosen month')`.
- `it('exports each entry once with its work date')`.
- `it('excludes pending and rejected rows')`.
- `it('omits fixed-fee project values from the export while the billing schedule is open')`.
- `it('stamps the April retainer period only and locks its amount')`: April Finalise stamps the April retainer period (with a `value_bhd`) with `$batch->id`, and leaves a fixed-fee period (`period_start = 2026-04-01`) and a May retainer period (`period_start = 2026-05-01`) with `export_batch_id === null`. Editing `value_bhd` on the stamped row is refused; editing `base_hours` succeeds.
- `it('claims a billed scope change once, in the month both approvals are in')`: Finalise April, then May. A scope change approved by the client and decided by Management in April is in April's export only, and editing its `amount_bhd` afterwards is refused. One decided on 2026-04-28 with `client_approved_at` 2026-05-03 is held out of April and claimed once in May. The second case is seeded directly: R6.3 requires client approval before a bill decision, so the app cannot currently produce it.
- `it('excludes any pay-rate, cost or margin column')`.
- `it('records each finalisation with requester, period end and row count')`.
- `it('leaves rows unlocked after a draft preview')`.
- `it('exports real minutes and never the rounded hours')`: 8 real hours across six tasks (455 minutes and five of 5 minutes) are recorded as 9.00 h and exported as 480 minutes, in both the draft preview and the finalised file.
- `it('exports nothing twice when Finalise is clicked twice')`.
- `it('includes a late-approved prior-month entry in the next batch')`.
- `it('holds overtime-linked entries and overtime requests out of the export')`: Ahmed has 160.00h of approved ordinary entries on one project, and an approved 10.00h `overtime_request` with 6.00h of approved linked entries. All were worked in full 15-minute steps. Finalise stamps the 160.00h, writes one row for Ahmed with 9600 regular minutes, no overtime column and the metadata line above the headers, and leaves the 6.00h entries and the request with `export_batch_id === null`.
- `it('re-downloads a finalised file byte for byte')`: finalise April (`$batch`), then approve a late March entry and rename the employee and the project. `/exports/batches/{$batch->id}/download` returns the same bytes as the original export.
- `it('refuses a batch download to a Team Lead')`: `GET /exports/batches/{$batch->id}/download` returns 403.
- `it('refuses an export to Creatives, Team Leads, Account Managers and Freelancers')`.

### R17. Visibility of hours and BHD figures

Intent: Users and roles, "Must not see" column. This requirement is the isolation rule (section 6).

Requirements:

- R17.1 BHD values and BHD scope amounts: Management and Finance/HR see all; an Account Manager sees their own projects only; nobody else sees them.
- R17.2 Hour budgets: Management and Account Managers see all projects. Team Leads, on projects their department works on, and Creatives, on projects they work on, see a rounded consumption percentage only: no project total hours, no project hour budget and no BHD figure. Freelancers see none; Finance/HR sees approved totals only.
- R17.3 Logged hours by person: the logger; their Team Lead or Account Manager (see section 4 matrix); Management. Creatives never see colleagues' individual hours.
- R17.4 What Team Leads and Creatives see of a project's hours: the rounded percentage. Team Leads also see their own department's tasks and department hour subtotal, and the 75% warning badge. Creatives see estimated hours on their own assigned tasks only, and their own logged hours. Neither sees project total used hours, the total hour budget or BHD figures.
- R17.5 Freelancers see no project totals and no colleague names.

Acceptance criteria (negative tests, each named for the leak it blocks):

- `it('hides a BHD value from a Creative on a project they work on')`.
- `it('hides a BHD value from an Account Manager on another Account Manager project')`.
- `it('hides a BHD value from a Team Lead')`.
- `it('hides colleague hours from a Creative')`.
- `it('hides colleague task estimated hours from a Creative')`: Given two Creatives with tasks on one project, when one views it, then the other's task name and status are shown and its estimated hours are absent from the page and the component data.
- `it('hides the 75 percent warning from a Creative')`.
- `it('hides the 75 percent warning from Finance/HR')`.
- `it('hides project totals from a Freelancer')`.
- `it('hides another department hours from a Team Lead')`.
- `it('does not place a forbidden figure in a Livewire component property or a rendered attribute')`: the figure is never loaded into component state for a role that may not see it (Livewire public properties are sent to the browser).

### R18. Corrections and audit trail

Intent: Time logging (Finance/HR cannot edit; corrections go to the person and their manager or Team Lead).

Requirements:

- R18.1 Corrections to approved entries follow R10.6.
- R18.2 Every approval, return, overtime decision, scope change decision, budget-period change and export is written to an audit record.

Acceptance criteria:

- `it('writes an audit record when an entry is approved and when it is returned')`.
- `it('writes an audit record for each overtime and scope change decision')`.
- `it('does not let any role delete an audit record')`.

### R19. Dashboards and workload view

Intent: Teams (combined workload view); Decision support.

Requirements:

- R19.1 Management sees each person's combined planned hours across all active projects.
- R19.2 Team Leads see the same, for people in their department.
- R19.3 The workload view shows planned hours from tasks, deadlines and logged hours. It does not warn about overload in the pilot (Phase 2).
- R19.4 Each role has one home screen listing what it can act on (section 7).

Acceptance criteria:

- `it('sums each person planned hours across active projects in the workload view')`.
- `it('limits a Team Lead workload view to their department')`.
- `it('does not show the workload view to Account Managers, Creatives or Freelancers')` (D20).

### R20. Scope exclusions enforced in the schema

Intent: Out of the pilot; Phase 2 items.

Requirements:

- R20.1 No table or column holds pay rates, overtime cost, margin, TOIL, bonus, commission, allowance or leave pay.
- R20.2 No screen or export shows margin or cost.
- R20.3 No client role, client login or client-facing route exists. The `clients` table is reference data only (R4.1).

Acceptance criteria:

- `it('has no pay rate, cost, margin or TOIL column in any pilot table')`.
- `it('has no route for a client')`.

### R21. Mobile-responsive web

Intent: Native mobile apps are not planned; a mobile-responsive web interface is enough.

Acceptance criteria:

- `it('renders the daily time log on a narrow viewport without horizontal scrolling')`: measured by manual device check, since the Pest browser plugin is absent (G2). Mark as a manual check, not an automated test.

### R22. Configurable interim settings

Intent: Q2, Q4, Q5, Q7, Q8, Q29 (interim); intent: workload alert settings kept separate from overtime policy.

Requirements:

- R22.1 Interim settings are stored with defaults in section 1 and can be changed by Management.
- R22.2 A change is audited (R18.2).
- R22.3 No interim setting changes how overtime is defined. Workload alert thresholds (Phase 2) live in separate settings.

Acceptance criteria:

- `it('audits a change to an interim setting')`.
- `it('does not change overtime classification when a workload threshold changes')`.

---

## 3. Entity-relationship model (3NF)

Notes on normal form:

- Hours are stored once, on the time entry. The project of an entry is reached through its task. Project is not stored on the entry (3NF: no transitive dependency).
- The department of a person is stored once, on the user. The Team Lead of a department is stored once, on the department.
- `time_entries.department_id` records which department did the work. It is a historical fact about the entry, not a copy of `users.department_id` (which changes on transfer), so it does not break 3NF. It is set at creation and never changed:
  - New ordinary entry: the logger's `department_id` at creation (null for freelancers and Account Managers). An entry linked to an overtime request copies the request's `department_id` instead (R15.4).
  - Adjustment (`adjusts_time_entry_id` set): the parent's `department_id`, never the logger's or creator's current department.
  - Replacement (`replaces_time_entry_id` set): the voided entry's `department_id` (null for freelancers).
- Every Team Lead query on time entries and every `TimeEntryPolicy` method compares `$teamLead->department_id === $timeEntry->department_id`, on the entry itself.
- Used hours, percentages, budget totals and warning state are derived from the base facts, except the warning itself, which is a dated event (`budget_alerts`) so that metric 2 (time to notice) can be measured.
- Approval facts live on the time entry and the overtime request, since each approval is a fact about that single row.
- Retainer and fixed-fee budgets share one table (`budget_periods`), so the shape of a budget is not duplicated.
- The month of a retainer entry is derived from the entry's work date. The entry does not store a month.

```mermaid
erDiagram
    DEPARTMENTS ||--o{ USERS : "has members"
    USERS |o--o| DEPARTMENTS : "leads (team_lead_user_id)"
    CLIENTS ||--o{ PROJECTS : "owns"
    USERS ||--o{ PROJECTS : "manages as Account Manager"
    PROJECTS ||--o{ BUDGET_PERIODS : "has"
    PROJECTS ||--o{ TASKS : "contains"
    PROJECTS ||--o{ SCOPE_CHANGES : "receives"
    SCOPE_CHANGES }o--o| BUDGET_PERIODS : "billed into"
    SCOPE_CHANGES }o--o| PROJECTS : "deferred to"
    SCOPE_CHANGES |o--o{ TASKS : "tasks created for"
    USERS ||--o{ SCOPE_CHANGES : "requests"
    USERS ||--o{ SCOPE_CHANGES : "decides (decided_by)"
    DEPARTMENTS |o--o{ TASKS : "assigned to department"
    USERS |o--o{ TASKS : "assigned to person"
    USERS ||--o{ TASKS : "creates"
    TASKS ||--o{ TASK_NOTES : "has status notes"
    USERS ||--o{ TASK_NOTES : "writes"
    TASKS ||--o{ TIME_ENTRIES : "receives"
    DEPARTMENTS |o--o{ TIME_ENTRIES : "did the work"
    DEPARTMENTS |o--o{ OVERTIME_REQUESTS : "submitted from"
    USERS ||--o{ TIME_ENTRIES : "logs"
    USERS |o--o{ TIME_ENTRIES : "approves (approved_by)"
    OVERTIME_REQUESTS |o--o{ TIME_ENTRIES : "covers"
    USERS ||--o{ OVERTIME_REQUESTS : "raises"
    PROJECTS ||--o{ OVERTIME_REQUESTS : "concerns"
    USERS |o--o{ OVERTIME_REQUESTS : "endorses (endorsed_by)"
    USERS |o--o{ OVERTIME_REQUESTS : "decides (decided_by)"
    BUDGET_PERIODS ||--o{ BUDGET_ALERTS : "raises"
    USERS ||--o{ EXPORT_BATCHES : "finalises"
    EXPORT_BATCHES |o--o{ TIME_ENTRIES : "locks"
    EXPORT_BATCHES |o--o{ OVERTIME_REQUESTS : "locks"
    EXPORT_BATCHES |o--o{ BUDGET_PERIODS : "locks billing"
    EXPORT_BATCHES |o--o{ SCOPE_CHANGES : "locks billing"
    TIME_ENTRIES |o--o{ TIME_ENTRIES : "adjusts"
    TIME_ENTRIES |o--o| TIME_ENTRIES : "replaces"
    USERS |o--o{ TIME_ENTRIES : "creates (created_by)"
    USERS ||--o{ AUDIT_EVENTS : "acts"

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        string role "management, account_manager, team_lead, creative, finance_hr, freelancer"
        bigint department_id FK "nullable"
        boolean is_full_time "default false, D33"
        timestamp two_factor_confirmed_at "nullable, existing Fortify column"
        timestamp created_at
        timestamp updated_at
    }
    DEPARTMENTS {
        bigint id PK
        string name UK
        bigint team_lead_user_id FK "nullable"
    }
    CLIENTS {
        bigint id PK
        string name
    }
    PROJECTS {
        bigint id PK
        bigint client_id FK
        bigint account_manager_user_id FK
        string name
        string budget_model "fixed_fee or retainer"
        date deadline
        string status "active, complete, archived"
        timestamp completed_at "nullable"
    }
    BUDGET_PERIODS {
        bigint id PK
        bigint project_id FK
        bigint export_batch_id FK "nullable"
        date period_start
        date period_end
        decimal base_hours "5,2"
        decimal value_bhd "3 dp, nullable"
        string unused_hours_policy "expire or roll_over, retainers only"
        decimal rollover_cap_hours "nullable"
        date rollover_expires_on "nullable"
    }
    SCOPE_CHANGES {
        bigint id PK
        bigint project_id FK
        bigint export_batch_id FK "nullable"
        bigint requested_by_user_id FK
        string description
        decimal planned_hours "5,2"
        decimal amount_bhd "3 dp, nullable"
        string status "requested, billed, absorbed, refused, deferred"
        timestamp refused_at "nullable, set on refusal or client decline"
        bigint budget_period_id FK "nullable, set when billed"
        bigint deferred_to_project_id FK "nullable"
        timestamp client_approved_at "nullable"
        bigint decided_by_user_id FK "nullable"
        timestamp decided_at "nullable"
        string decision_note "nullable"
    }
    TASKS {
        bigint id PK
        bigint project_id FK
        bigint scope_change_id FK "nullable"
        bigint department_id FK "nullable"
        bigint assignee_user_id FK "nullable"
        bigint created_by_user_id FK
        string title
        string external_link "nullable"
        decimal planned_hours "5,2"
        date due_date
        string status "todo, in_progress, blocked, done"
    }
    TASK_NOTES {
        bigint id PK
        bigint task_id FK
        bigint author_user_id FK
        string body
        timestamp created_at
    }
    TIME_ENTRIES {
        bigint id PK
        bigint task_id FK
        bigint user_id FK
        bigint department_id FK "nullable, set at creation, immutable"
        bigint overtime_request_id FK "nullable"
        bigint adjusts_time_entry_id FK "nullable, set on adjustments only"
        bigint replaces_time_entry_id FK,UK "nullable, unique, set on replacements only"
        bigint created_by_user_id FK "not null: logger, or adjustment creator"
        bigint export_batch_id FK "nullable"
        date work_date
        integer minutes_worked "signed, real time"
        decimal hours "4,2, rounded up from minutes_worked (R8.5)"
        string note "nullable"
        string status "pending, approved, returned, voided"
        integer version "unsigned, default 1, +1 per edit or transition"
        bigint approved_by_user_id FK "nullable"
        timestamp approved_at "nullable"
        string return_reason "nullable"
        timestamp logged_at
    }
    OVERTIME_REQUESTS {
        bigint id PK
        bigint user_id FK
        bigint department_id FK "nullable, copied from requester at submission, immutable"
        bigint project_id FK
        date work_date
        decimal requested_hours "5,2"
        string reason_category "client_delay, internal_rework, other"
        string reason_text
        string status "pending, approved, rejected"
        decimal approved_hours "5,2, nullable"
        bigint export_batch_id FK "nullable"
        string endorsement "pending, endorsed, declined, skipped"
        bigint endorsed_by_user_id FK "nullable"
        string endorsement_reason "nullable"
        timestamp endorsed_at "nullable"
        bigint decided_by_user_id FK "nullable"
        timestamp decided_at "nullable"
        string decision_note "nullable"
        timestamp requested_at
    }
    BUDGET_ALERTS {
        bigint id PK
        bigint budget_period_id FK
        string level "warning_75"
        timestamp raised_at
        timestamp cleared_at "nullable"
    }
    EXPORT_BATCHES {
        bigint id PK
        bigint finalised_by_user_id FK
        date period_end
        timestamp finalised_at
        integer row_count
        longtext frozen_csv "NOT NULL, written at finalisation, immutable"
    }
    AUDIT_EVENTS {
        bigint id PK
        bigint actor_user_id FK "nullable for system"
        string event_type
        string subject_type
        bigint subject_id
        json details "no pay or margin fields"
        timestamp created_at
    }
    INTERIM_SETTINGS {
        string key PK
        string value
        bigint changed_by_user_id FK
        timestamp changed_at
    }
```

Constraints the diagram does not show (enforced in the application and tested):

- `time_entries.minutes_worked` and `hours` are both above zero on ordinary entries and not both zero on adjustments. `hours` is in steps of 0.25 (R8.5). One ordinary entry per person, task and day (R8.6).
- `time_entries.note` is required on adjustments (R10.9).
- `adjusts_time_entry_id` points only to an ordinary entry, and the net of an entry and its adjustments is never below zero (R10.9, R10.10).
- `replaces_time_entry_id` is unique and points to a `voided` entry. There is no reverse column.
- `created_by_user_id` is `NOT NULL` on every time entry: the logger on an ordinary entry, the creator on an adjustment (R10.13).
- `time_entries.department_id` is set at creation by the source rules above and is never updated.
- `export_batches.frozen_csv` is a deliberate denormalisation: it stores a finished copy of the file so that historical payroll exports cannot drift when a user, department or project is renamed. It is `NOT NULL`. The batch row is needed before rows can be stamped, so it is inserted with an empty value and filled before the same transaction commits (R16.8).
- `version` is `unsignedInteger`, default 1, and is incremented on every edit or transition (R10.15).
- A time entry or overtime request with an `export_batch_id` is never changed after it is stamped (R10.6). On `budget_periods` and `scope_changes` the stamp locks only the billing facts (R16.9).
- A time entry linked to an overtime request must have a task on the request's project (R15.2).
- `budget_periods`: one period per calendar month for retainers, unique on (project, period_start).
- `budget_alerts`: at most one open (`cleared_at` null) warning per budget period.
- `overtime_requests.approved_hours` is set only when status is approved.
- `scope_changes.budget_period_id` is set only when status is billed.
- `scope_changes.refused_at` is set exactly when status is `refused` (R6.8).
- In-app notices (R6.7, R7.6) use Laravel's standard `notifications` table (database channel), not shown in the diagram.
- `INTERIM_SETTINGS` holds only the keys listed in section 1 and R22; there is no key for a rate, multiplier or pay value.
- `INTERIM_SETTINGS` is a key-value table so that interim answers do not need schema changes. It is not a place to store pay rules.

---

## 4. Roles and permissions (Laravel Policies)

Authorization uses Laravel Policies and Gates only. Policies to build: `ProjectPolicy`, `BudgetPeriodPolicy`, `ScopeChangePolicy`, `TaskPolicy`, `TimeEntryPolicy` (including the approve ability), `OvertimeRequestPolicy` (including endorse and decide), `BudgetAlertPolicy`, `MonthlyExportPolicy` (Gate), `ExportBatchPolicy` (download), `UserPolicy`, `DepartmentPolicy`, `AuditEventPolicy` (view only), and `InterimSettingPolicy`.

Legend: **A** = all records; **O** = own records (the actor's project, the actor's department, the actor's own rows, as stated); **—** = no access; **Agg** = aggregate only, no row detail.

### 4.1 Matrix

| Capability | Management | Account Manager | Team Lead | Creative | Finance/HR | Freelancer |
| --- | --- | --- | --- | --- | --- | --- |
| Create and edit projects | A | O (own) | — | — | — | — |
| See project list | A | A | Dept projects | Projects they work on | A (no hours beyond approved) | Projects with own tasks (name only) |
| See BHD project value | A | O (own) | — | — | A | — |
| Set budget periods (hours, retainer policy) | A | O (own) | — | — | — | — |
| See hour budgets | A | A | Percentage only | Percentage only (no 75% badge) | Approved totals only | — |
| Create scope change | A | O (own) | — | — | — | — |
| Record client approval | A | O (own) | — | — | — | — |
| Decide scope change | A | — | — | — | — | — |
| See scope change BHD | A | O (own) | — | — | A | — |
| Create and assign tasks | A | O (own project) | Own dept: create helper tasks, rebalance | — | — | — |
| See tasks | A | A | Dept tasks | Tasks on projects they work on | — | Own tasks |
| Update task status | A | O | Dept tasks | Assigned tasks | — | — (D21) |
| Log time | — (D22) | Yes (own) | Yes (own) | Yes (own) | — | Yes (own tasks) |
| See individual logged hours | A | Own projects (D23) | Entries with own dept | Own only | Approved only | Own only |
| Approve regular hours | Team Lead/AM entries; freelancer entries on projects they manage | Freelancer entries on own projects | Creative entries with own dept | — | — | — |
| See 75% warning | A | A | Dept projects (percentage only) | — | — | — |
| Raise overtime request | — | Off by default (Q5) | Off by default (Q5) | Full-time only | — | — |
| Endorse overtime | — | — | Own dept requests | — | — | — |
| Decide overtime | A | — | — | — | — | — |
| See overtime requests | A | — (D18) | Dept | Own | Approved only | — |
| See workload view | A | — (D20) | Dept | — | — | — |
| Export monthly file | A | — | — | — | A | — |
| Manage users, departments, interim settings | A | — | — | — | — | — |
| Admin panel (`/admin`) | Yes | — | — | — | — | — |
| See audit events | A | — | — | — | — | — |

Notes on the matrix:

- Management is the only role with **A** on overtime decisions and scope change decisions.
- "Approved only" for Finance/HR means no Finance screen or export can show a time entry that is pending, returned or voided, or an overtime request that is pending or rejected (R10.8, R14.4, R16.3).
- Management does not log time in the V1 pilot (D22).
- A Team Lead who is also a Creative is not in scope (one primary role per user, D9).

### 4.2 Policy rules in plain statements

- `ProjectPolicy::view`: Management, Finance/HR: any project. Account Manager: any project (they may see hours and budgets of other Account Managers' projects; BHD is governed separately). Team Lead: a project where at least one task belongs to their department. Creative: a project where at least one task is assigned to them or their department. Freelancer: a project where they hold at least one task, shown with name only.
- `ProjectPolicy::viewBhd`: Management, Finance/HR, or the project's Account Manager. No other role.
- `TimeEntryPolicy::view` for a Team Lead: `$teamLead->department_id === $timeEntry->department_id`.
- `TimeEntryPolicy::approve`: a Creative's entry needs the Team Lead with `$teamLead->department_id === $timeEntry->department_id`; a Freelancer's needs the project's `account_manager_user_id`; a Team Lead's or Account Manager's needs Management. Nobody approves their own entry. An adjustment is also refused to its creator, and routes as in R10.13.
- `OvertimeRequestPolicy::endorse`: `$teamLead->department_id === $overtimeRequest->department_id` (not the requester's current department), and no decision exists.
- `OvertimeRequestPolicy::decide`: actor is Management, and the request is pending.
- `ScopeChangePolicy::decide`: actor is Management.
- `MonthlyExportPolicy`: actor is Management or Finance/HR.
- `ExportBatchPolicy::download`: Management and Finance/HR only; every other role gets 403. Batch ids are sequential and easy to guess, so the route is authorised against this policy on every request.
- `UserPolicy`: Management only.

---

## 5. Single-agency data isolation

The intent is for one agency and no use by another agency (Not planned: multiple agencies). The design therefore has **no `agency_id` column and no tenancy package**. The isolation that is needed is between roles, departments and projects inside the one agency. It is enforced in five layers. A failure in one layer must not expose data, so each layer is tested on its own.

1. **Closed access.** Registration is turned off (C2). Accounts come from Management only (R1). Guests reach only the login page.
2. **Query scoping.** Each model that holds hours or money exposes a scope named for the viewer (for example "visible to this user"). Controllers and Livewire components never query the base model for a list; they use the scope. The scope is the single place that decides which rows a role sees (R17). Tests cover each role against each scope.
3. **Policies.** Every write and every single-record read goes through a policy (section 4). A query scope alone is not sufficient for single-record routes.
4. **Component state.** Livewire public properties and rendered attributes are sent to the browser. A figure a role may not see is never loaded into a component property, a view model, a JSON payload or an HTML attribute for that role. Restricted figures are omitted at the data-building step, not hidden in the view (R17.1–R17.5).
5. **Exports and downloads.** A draft preview is generated per request. A finalised file is served from `export_batches.frozen_csv` (R16.10). Neither is stored in a public folder. The preview route requires `MonthlyExportPolicy` and the batch download requires `ExportBatchPolicy::download`. Each export records who generated it (R16.5).

Isolation boundaries by role:

- Finance/HR is isolated from every pending, returned or voided time entry, every pending or rejected overtime request, and from every task and draft discussion (intent, Finance row "must not see").
- Team Leads are isolated to their department's people and tasks, and to time entries carrying their `department_id`, and see project-level consumption only as a rounded percentage.
- Creatives are isolated from colleagues' individual hours and overtime, the 75% warning, and every BHD figure.
- Freelancers are isolated to their own tasks and their own entries, with no project totals.
- Account Managers are isolated from other Account Managers' BHD figures.
- Management has no isolation.

Known residual risks (to be reviewed in the security pass):

- Hiding project total hours and colleagues' task estimates from Team Leads and Creatives prevents calculating an individual's hours from a single screen. **Accepted residual risk (D24):** over time, a viewer can deduce the total hour budget from how the percentage shifts before and after logging their own hours, if nobody else logs in between, and later shifts then reveal external hours, which may belong to one person. The acceptance assumes several contributors normally log concurrently.
- A Freelancer on a small project can infer project hours from a fixed budget shown in the task. Freelancers see no budget (R17.5), so there is no direct leak.

---

## 6. Filament panel and existing auth

- The existing admin panel at `/admin` is kept for `management` only (R2). It holds reference data (users, departments, clients, interim settings, audit view). Daily work is in Livewire, not Filament: projects (`/projects`) and the monthly export (`/exports/monthly`) are on the main site because other roles use them. The main menu links Management to the panel, and the panel menu links back to projects.
- `User::canAccessPanel` lets only `management` pass; every other role, `finance_hr` included, gets `403` (C3, done on `feat/foundation-auth-timezone`, not merged yet).
- The panel's own `->login()` is removed, so guests are sent to the Fortify login, which is the only login path (done on `feat/foundation-auth-timezone`, not merged yet). Two-factor is mandatory for Management (R1.5, D16).
- By default Filament allows an action when the policy or policy method is missing. The panel therefore uses `->strictAuthorization()`, and `AuditEventPolicy` explicitly denies create, update and delete (R18.2).

---

## 7. API and Livewire endpoints

### 7.1 No REST API in the pilot

The intent names no API consumer, no mobile app and no integration. The pilot therefore has **no JSON API**: no API routes, no tokens, no versioned API resources. The "API" requirement in the brief is met by server-rendered Livewire routes and actions, plus one file download. If an integration is later requested, it will be a separate design with its own versioning and token approach. (Gap D25: confirm there is no integration with the existing payroll or invoicing tools.)

### 7.2 Routes (web, auth and verified)

All routes use the existing `auth` and `verified` middleware. Each route is also guarded by a policy in the component (R17, section 4).

| Route (path) | Kind | Who | Purpose |
| --- | --- | --- | --- |
| `/dashboard` | Livewire page, existing route | All roles | Role home: warnings, what needs action, own tasks or workload |
| `/projects` | Livewire page | Management, AM, Team Lead, Creative, Freelancer (their scope), Finance/HR (list) | Project list within scope |
| `/projects/create` | Livewire page | Management, AM | Create project |
| `/projects/{project}` | Livewire page | Per ProjectPolicy | Project detail: budget periods, tasks, hours (per scope), BHD (if allowed) |
| `/projects/{project}/budget-periods` | Livewire component on project page | Management, owning AM | Set period hours, BHD value, retainer policy |
| `/projects/{project}/scope-changes` | Livewire component | Management, owning AM; Management decides | Log, record client approval, decide |
| `/projects/{project}/tasks` | Livewire component | Per TaskPolicy | Create, assign, rebalance, update status |
| `/my-tasks` | Livewire page | Creative, Freelancer | Own assigned tasks and planned hours |
| `/time/log` | Livewire page | Creative, Freelancer, Team Lead, AM | Daily log (task, date, real minutes, note) |
| `/time/approvals` | Livewire page | Team Lead (dept), AM (freelancers), Management (TL and AM) | Weekly review view; approve or return per entry |
| `/overtime` | Livewire page | Creative (own), Team Lead (endorse), Management (decide) | Own requests; endorsement queue; decision queue |
| `/overtime/{request}` | Livewire page | Per OvertimeRequestPolicy | Request detail with endorsement and decision |
| `/workload` | Livewire page | Management (all), Team Lead (dept) | Combined planned hours per person |
| `/exports/monthly` | Livewire page with month input | Management, Finance/HR | Choose month, see row count, generate |
| `/exports/monthly/{month}/preview` | HTTP file download | Management, Finance/HR | Draft preview of unfinalised rows (policy-checked, not stored) |
| `GET /exports/batches/{exportBatch}/download` | HTTP file download | Management, Finance/HR | Stream the frozen CSV of a finalised batch (`ExportBatchPolicy::download`) |
| `/admin` | Filament panel, existing | Management (R2) | Reference data, users, departments, clients, interim settings, audit view |

### 7.3 Livewire actions (server-side, validated and authorized)

Each action authorizes via policy before mutating state and validates input. No action returns a restricted figure to a role that may not see it.

- `LogTimeEntry`: save a time entry (task, work date, real minutes, note, and optionally `overtime_request_id`, which must be the logger's own request; R15.2 to R15.4). Authorized by TimeEntryPolicy::create. Returns the new hours and whether a warning was raised.
- `ApproveTimeEntry`, `ReturnTimeEntry`: per entry, by the approver (R10). Both take the `version` the review screen loaded (R10.15). Return requires a reason.
- `UpdateTimeEntry`, `CancelTimeEntry`: the owner, on a `pending` entry (R8.2, R10.14); `CancelTimeEntry` also covers Void/Cancel on a `returned` entry.
- `ResubmitTimeEntry`, `VoidAndReplaceTimeEntry`: the logger, on a returned entry (R8.2, R10.12).
- `CreateAdjustment`: the logger or their approver (R10.9, R10.10).
- `RaiseOvertimeRequest`: creates a request (R11). Refuses a back-dated `work_date` (R11.2).
- `EndorseOvertimeRequest`: endorse or decline with reason (R12).
- `DecideOvertimeRequest`: approve (with approved hours) or reject, by Management (R13).
- `CreateScopeChange`, `RecordClientApproval`, `RecordClientDecline`, `DecideScopeChange`: R6.
- `CreateTask`, `AssignTask`, `UpdateTaskStatus`, `AddTaskNote`: R7. `CreateTask` and `AssignTask` enforce R7.5.
- `TransferUserDepartment`: Management, from the admin panel. Changes the department, unassigns tasks and notifies the old Team Lead (R7.6).
- `SetBudgetPeriod`, `SetRetainerPolicy`: R5.
- `GenerateMonthlyExport`: builds a draft CSV and an audit record; stamps nothing (R16.7).
- `FinaliseMonthlyExport`: creates the export batch, stamps the claimed rows, stores `frozen_csv` and writes an audit record, in one transaction (R16.8).
- `SetInterimSetting`: Management only, audited (R22).

---

## 8. Screens

Built with Livewire 4 components and Flux 2.22 components. Filament is used only in the admin panel. Flux components named below are present in the installed stub set (checked for `table`, `card`, `badge`, `modal`, `select`, `input`, `textarea`, `toggle`, `radio`, `progress`, `callout`, `toast`, `navlist`, `sidebar`, `field`, `tooltip`, `button`, `heading`). There is no date picker or tabs in the free set (G1); date fields use `input type="date"` and sections use cards.

Responsive: every screen works at a narrow width (R21). Flux `sidebar` collapses to a menu.

| # | Screen | Roles | Shows | Key Flux components | Notes |
| --- | --- | --- | --- | --- | --- |
| S1 | Login | Guest | Fortify login, 2FA challenge | `card`, `input`, `button`, `callout` | Single login path (D16) |
| S2 | Management dashboard | Management | Warnings at 75%, overtime awaiting decision, entries awaiting approval, workload summary, post-transfer overtime review list (R15.5) | `card`, `progress`, `badge`, `table` | No restrictions |
| S3 | Account Manager dashboard | AM | Warnings on all projects, own projects' BHD, scope changes awaiting client approval, retainer months | `card`, `progress`, `badge`, `table` | BHD only on own projects |
| S4 | Team Lead dashboard | TL | Department tasks, entries awaiting approval, overtime awaiting endorsement, rounded percentage and 75% warning badge on dept projects, own department hour subtotal, workload | `card`, `badge`, `table`, `progress` | No project total used hours or total hour budget, no BHD |
| S5 | Creative home | Creative | Own tasks with own estimated hours, log today, own logged hours, rounded project percentage (including above 75%), own overtime status | `card`, `table`, `badge`, `progress` | No project total used hours or total hour budget, no warning badge, no BHD, no colleague hours |
| S6 | Freelancer home | Freelancer | Own tasks with planned hours, log hours | `table`, `input`, `button` | No project totals |
| S7 | Finance/HR home | Finance/HR | Month selector, export button, row count | `card`, `input type=date`, `button`, `callout` | Approved-only figures |
| S8 | Project list | Per scope | Name, client, deadline, status; BHD column only where allowed | `table`, `badge` | BHD column is omitted for roles not permitted (R17.1) |
| S9 | Project detail | Per scope | Budget periods, base hours, logged hours (per scope), tasks, scope changes. Team Leads and Creatives get the rounded percentage in place of budget and total hours | `card`, `table`, `progress`, `badge`, `modal` | Restricted cells omitted (R17.4) |
| S10 | Create / edit project | Management, AM | Fields: client, name, budget model, deadline; BHD value and planned hours entered separately | `field`, `input`, `select`, `textarea`, `button` | — |
| S11 | Budget periods editor | Management, owning AM | Periods, base hours, BHD (fixed-fee and entered retainer months), unused policy, cap, expiry | `table`, `input`, `select`, `toggle`, `modal` | Interim policy defaults (R5.3) |
| S12 | Scope change list and form | AM (own), Management | Request, hours, BHD, client approval, decision | `table`, `modal`, `textarea`, `badge`, `callout` | Decision controls for Management only |
| S13 | Task board | AM, TL (dept), Management | Tasks, status, assignee or department, due date | `table`, `select`, `badge` | TL sees dept tasks only |
| S14 | My tasks | Creative, Freelancer | Own tasks, status, planned hours, notes | `table`, `badge`, `textarea` | Freelancer may not change status (D21) |
| S15 | Daily time log | Creative, Freelancer, TL, AM | Task picker, date, real minutes, note, rounded hours, today's total, last 7 days | `select`, `input`, `textarea`, `button`, `toast` | Rounding per R8.5 |
| S16 | Weekly approval view | TL, AM (freelancers), Management | Week selector, entries grouped by person and day, approve or return | `table`, `button`, `modal`, `badge` | Approve is per entry, not per week (D1) |
| S17 | Overtime: my requests | Creative | Request form (project, date, hours, category, reason), status | `input`, `select`, `textarea`, `table`, `badge` | Full-time Creatives only |
| S18 | Overtime: endorsement queue | TL | Department requests: endorse or decline with reason | `table`, `modal`, `textarea`, `badge` | Declined shown as "not endorsed" downstream |
| S19 | Overtime: decision queue | Management | Requests with requester, project, reason, endorsement state (endorsed, declined, skipped), approved hours | `table`, `badge`, `input`, `modal`, `callout` | — |
| S20 | Overtime totals | Management | Overtime hours by person and by project | `table`, `progress` | No BHD, no cost (R20) |
| S21 | Workload view | Management (all), TL (dept) | Planned hours per person across active projects, logged hours | `table`, `progress` | No overload warnings in pilot |
| S22 | Monthly export | Management, Finance/HR | Month picker, row count, draft preview download, Finalise & Export Month, batch history with per-batch download | `input type=date`, `table`, `button`, `toast` | Shows only approved rows; no fixed-fee BHD values (R16.9). Banner: "NOTE: Overtime requests and overtime-linked time entries are excluded from this file pending HR/Management confirmation." |
| S23 | Admin panel (Filament) | Management | Users, departments, clients, interim settings, audit events | Filament resources and pages | Policy-gated (section 6) |
| S24 | Warnings on dashboard | Per R9 | Budget warnings (dismissible per session, not per record) | `callout`, `badge`, `toast` | In-app only (D14) |

---

## 9. Open questions, assumptions and gaps

The intent's question numbers are kept. New design questions use the prefix **D**. Items marked **Blocks build** must be answered before the affected part of the pilot is built. Every other item has an interim behaviour (section 1 or the requirement cited).

### 9.1 Open questions from the intent (still open)

| Q | Question | Owner | Interim in this design | Blocks |
| --- | --- | --- | --- | --- |
| Q1 | Overtime rates | HR/Mgmt | None; not in pilot | Phase 2 |
| Q2 | Ramadan hours and overtime | HR/Mgmt | No automatic classification; requests only (section 1) | Overtime classification |
| Q4 | Double counting | HR/Mgmt | Each entry counted once with its work date (section 1, R16.4) | Export totals |
| Q5 | Eligibility of TLs and AMs; TL endorsement | HR/Mgmt | Creatives only; TLs and AMs blocked (R11.3) | Requests from TLs and AMs |
| Q7 | Emergency overtime without approval | HR/Mgmt | Advance requests only; back-dated ones refused (R11.2) | Recording emergency work as overtime |
| Q8 | Rejected overtime and project hours | Mgmt/Finance | Logged time stays; counts toward warning; setting on (R13.4) | Budget and warning |
| Q9, Q10, Q11, Q12 | TOIL, pay, bonuses, allowances, overhead | HR/Mgmt, Finance | Not in pilot (R20) | Phase 2 |
| Q18 | Completion percentage | Mgmt/AM | Not shown | Hours-vs-progress |
| Q19 (Phase 2 part) | Retainer revenue assignment | Finance/Mgmt | Monthly BHD value optional (D8) | Phase 2 margin |
| Q20, Q21, Q22, Q23 | Freelancer cost, buffer, valuation, metric target | Finance/Mgmt | Not in pilot | Phase 2 and metric 1 |
| Q29 | Retainer warning basis with roll-over | Mgmt/AM | Setting `retainer_warning_basis`, default total with roll-over (section 1) | Retainer warnings |

### 9.2 Design questions (D) that the intent does not answer

**Blocks build** marks items the build cannot start without.

- **D1. Weekly approval unit. Resolved (2026-12-25),** confirmed by Management/HR. The approval week runs Sunday through Saturday, matching the Sunday to Thursday workweek and the Friday and Saturday weekend. Friday and Saturday hours belong to the week that just ended. Approval stays per entry.
- **D2. Edits to approved entries. Resolved (2026-12-25).** Locked for the logger; the approver may return them before export finalisation; a returned entry is resubmitted or voided and replaced. Exported entries are immutable and are corrected by adjustments, created by the logger or their approver and never approved by their creator (R10.6, R10.9 to R10.13).
  - **Open (waiting on HR/Management):** the fallback for a cross-project retroactive overtime correction, where an overtime-linked entry was logged against the wrong project. Until answered, Void & Replace refuses another project (R10.12).
- **D3. Hour granularity. Resolved (2026-12-25)** by the project owner. Time is recorded in 15-minute steps (0.25 h). Each person's time is combined per task per day, then always rounded up to the next 15 minutes, so that small work stays visible in project budgets (R8.5, R8.6).
  - **Q30. Resolved,** confirmed by HR/Management, as reported by the project owner on 2026-12-25. People are paid for the real time worked, not the rounded hours, and an extra hour that comes only from rounding never counts as overtime (R16.12).
- **D4. Creative task scope. Resolved (2026-12-25).** Creatives log only to tasks assigned to them or their department (R8.4). A department task takes only that department's people; help across departments gets its own task (R7.5). A transfer unassigns incomplete tasks (R7.6). Void & Replace keeps the original department (R10.12). New entries get a Sunday grace window: on Sunday (`Asia/Bahrain`) they may be dated in the week that just ended; Monday to Saturday, only in the current week up to today (R8.2). HR is to be informed.
- **D5. Department tasks.** A task assigned to a department can be picked up by a person. Needed: whether the pick-up is a claim, and whether it is recorded. Interim: the task keeps both fields and the assignee wins when set.
- **D6. People in more than one department.** Interim: one department per person.
- **D7. Freelancer department.** Interim: no department. Needed: whether freelancers belong to a department for any reason (intent silent).
- **D8. Monthly BHD value for retainers. Resolved,** approved by the project owner (2026-12-25). Optional: the Account Manager enters it each month, and it is exported only when entered (R5.2, R16.11).
- **D9. One role per user. Resolved (2026-12-25).** One primary role in `users.role`, no `role_user` pivot. A project's Account Manager is a record relationship and may be a `management` user, who then approves its freelancer entries (R4.1, R10.3).
- **D10. Enforcement of budget overrun.** The intent says the warning comes before an overrun and "passing 100% is the overrun itself". It does not say whether logging past the budget is blocked. Interim: warned, not blocked (R5.5). Needed: confirm.
- **D11. Logging against a pending scope change. Resolved (2026-12-25).** Allowed, with a warning to decision-makers (R6.7). After a refusal, only work dated on or before the refusal date can be logged (R6.8). Tasks keep their statuses (`todo`, `in_progress`, `blocked`, `done`).
- **D12. Timezone and week. Resolved (2026-12-25).** `config/app.php` `timezone` is `Asia/Bahrain` (Option A; done on `feat/foundation-auth-timezone`, not merged yet). Stored timestamps, `today()`, the Sunday to Saturday approval week and export cutoffs all use it. Safe because Bahrain has no daylight saving time and there is no existing data. What this gives up: stored database timestamps are Bahrain local time (UTC+3), not UTC, which matters if an external system ever reads the database directly.
- **D13. Re-raising the 75% warning** after usage drops and rises again. Interim: re-raised once it has been cleared (R9.2).
- **D14. Warning channel.** Intent does not say how warnings reach people. Interim: in-app dashboard only.
- **D15. Absent Team Lead.** Intent says "away or not responded" without defining away, and gives no waiting period. Interim: Management may decide at any time, recorded as skipped (R12.3). Needed: a definition of "away" if it matters for reporting.
- **D16. Login path. Resolved,** approved by the project owner (2026-12-25). Fortify is the only login (section 6), and two-factor is mandatory for Management (R1.5).
- **D17. Finance/HR overtime detail. Resolved,** approved by the project owner (2026-12-25). Approved rows only, without reasons (R14.4).
- **D18. Account Manager visibility of overtime on their projects. Resolved,** approved by the project owner (2026-12-25). None (R14.5).
- **D19. Linked hours versus approved hours. Open (HR/Management).** Which figure is paid when worked and approved overtime hours differ, either way? Should linked hours be capped at the approved number or only warned about? How are unlinked hours past the approved number treated? Until answered, linked entries and overtime requests are held out of the export (R16.8).
- **D20. Workload view for Account Managers.** Intent lists the view for Management and Team Leads only. Interim: not shown to Account Managers (R19).
- **D21. Freelancer status updates.** Intent lists freelancers as viewing tasks and logging hours, not updating status. Interim: no status change for freelancers.
- **D22. Management logging time.** Kept for the V1 pilot: Management users do not log time entries. The intent is silent on Management.
- **D23. Account Manager sight of individual hours. Resolved,** approved by the project owner (2026-12-25). Per person on their own projects only.
- **D24. Aggregate visibility for Team Leads and Creatives (Resolved — Accepted Risk, 2026-12-25).** Decided by the project owner. Two-contributor threshold dropped.
  - **Team Leads:** See their own department's tasks and hour subtotal, plus overall project budget consumption rounded to the nearest whole percentage and the 75% warning badge when reached. Never see project-wide total used hours or total project hour budget fields.
  - **Creatives:** See their own logged hours, their own assigned tasks' estimated hours, colleagues' task names and statuses, and the same plain rounded percentage (including values above 75%, without the 75% warning alert or badge). Never see project-wide total used hours, total project hour budget fields, or colleagues' task estimates.
  - **Accepted Risk 1 (Single-department project, no AM/freelancer hours):** When only one department logs time, the Team Lead's department subtotal equals total project hours used (`subtotal ÷ percentage = approximate total hour budget`), which leaks no external hours.
  - **Accepted Risk 2 (AM/freelancer on a single-department project, or differential inference over time):** Because freelancers (D7) and Account Managers have no department, their hours raise the project total without appearing in any department subtotal. If an Account Manager or freelancer logs hours on an otherwise single-department project, or if a Team Lead or Creative tracks percentage shifts before and after logging hours with no concurrent external activity, they can deduce the total hour budget and external hours (which may belong to one person) across multiple snapshots.
  - **Reason:** Team Leads and Creatives need budget pacing visibility to manage work and deadlines, keeping one consistent rule avoids fragile edge-case logic, and we assume multiple contributors normally log concurrently.
- **D25. Integrations.** Confirm there is no API, webhook, or import into the existing payroll or invoicing tool. Interim: none.
- **D26. Historical data.** The intent says start with active and new projects and current staff. Needed: confirm no historical import is in the pilot. Interim: none.
- **D27. User provisioning. Resolved,** approved by the project owner (2026-12-25). Management creates the account in `/admin`; the person receives an emailed link to set a password, and using it also marks the email as verified, because every route requires a verified email. Needs a real mail service: `MAIL_MAILER` is `log` today, so no email is delivered.
- **D28. Audit retention.** Intent does not say how long records are kept. Interim: kept indefinitely in the pilot.

- **D29. Fixed-fee billing schedule. Open (Finance/Management).** Upfront, on completion or by milestone stage. While waiting, the CSV omits fixed-fee BHD project values and Finance takes them from the project screen (R16.9). This falls short of intent line 23.
- **D30. Approved overtime across a transfer. Open (Management).** "Ahmed has approved overtime in Design and transfers to Video before working it. Can he still work and claim that approved overtime, or is it cancelled so Video must submit a new request?" While open, R15.4 applies; keep or remove it once answered. The overtime export hold is active while waiting on HR/Management: Finalise claims only entries with `overtime_request_id IS NULL`, and `overtime_requests` stay unstamped (R16.8), so post-transfer overtime is not exported yet.
- **D31. Production database. Resolved,** approved by the project owner (2026-12-25): MySQL 8. The project runs on SQLite, which ignores `lockForUpdate()`, so the locks in R10 and R16 need another engine in production. The locking tests run on MySQL.
- **D32. Next retainer month.** The intent does not say who opens each month. Default approved by the project owner (2026-12-25): R5.6.
- **D33. Full-time status.** The confirmed policy depends on it, but no field recorded it. Default approved by the project owner (2026-12-25): `users.is_full_time`, set by Management.
- **D34. Unused hours after a pause. Resolved,** decided by the project owner (2026-12-26): when a retainer is paused long enough to miss a calendar month, its unused hours from before the pause expire, even if they are set to roll over (R5.5).

### 9.3 Assumptions made

- A1. Single agency means no tenant key and no multi-agency code path (R1, section 5).
- A2. One role per user (D9) and, for Creatives and Team Leads, one department (D6).
- A3. A task is required for every time entry, so the project is derived through the task (section 3).
- A4. Approval is per entry; the weekly view is a grouping and does not create a separate approval record.
- A5. Hours are decimal, with BHD at 3 decimal places (the BHD unit convention).
- A6. No file storage; tasks hold an external link only (intent).
- A7. Logged hours count toward the warning whether pending or approved (intent).
- A8. Finance/HR exports only approved rows (intent) and the export contains no BHD figure outside project values and billable scope change amounts (intent).
- A9. Freelancers see their own tasks and their planned hours, and project names only for the projects where they hold tasks (R7.4, R17.5). The name visibility is an assumption.
- A10. Superseded by D24: Creatives no longer see total planned or logged hours on a project, only the rounded percentage, their own task estimates and their own logged hours.

### 9.4 Package and configuration gaps (summary)

- G1 Flux Pro not installed; no date picker or tabs in the free set.
- G2 No Pest browser plugin; responsive checks are manual.
- G3 No XLSX writer declared; pilot ships CSV.
- G4 No Sanctum and no permission package; not needed.
- G5 Framework behaviour partly checked against documentation; the rest is checked per feature.
- C1 Bahrain timezone (D12): done on `feat/foundation-auth-timezone`, not merged yet.
- C2 Registration off (R1.2): done on `feat/foundation-auth-timezone`, not merged yet.
- C3 Panel-access rule (section 6): done on `feat/foundation-auth-timezone`, not merged yet.

No dependency has been added or changed in producing this document.

### 9.5 Decisions approved with this plan

Approved by the project owner on 2026-12-25. These settle the matching D items in 9.2, including any still worded there as interim.

| Ref | Approved default |
| --- | --- |
| D5 | Anyone in the department can take a department task; they become its assignee. No separate claim record. |
| D6, D7 | One department per person. Freelancers have none. |
| D10 | Logging past the budget warns and flags a scope change. It never blocks. |
| D13, D14 | The 75% warning can be raised again after it clears. Notices appear in the app only. |
| D15 | "Away" is not defined. Management may decide at any time, recorded as "skipped". |
| D20, D21 | Account Managers do not see the workload view. Freelancers do not change task status. |
| D25, D26 | No integrations and no historical import. |
| D28 | Audit records are kept indefinitely. |
| D32, D33 | As described in 9.2 (next retainer month; full-time status). |

D8, D16, D17, D18, D23, D27, D31 and D34 are recorded as resolved in 9.2. Q30 is resolved under D3: real minutes are stored alongside rounded hours, and pay uses the real minutes.

**For HR, Management or Finance.** Nothing here is answered by this design: Q2, Q4, Q5, Q7, Q8, Q29, D2 (open part), D19, D29 and D30. Each has an interim behaviour, so none of them stops the build.

---

## 10. Build order

Each step is one feature, built with `/feature` on its own branch from `main`. The project owner merges each step before the next one starts, because the next branch is cut from `main`. Each step includes its own screens, policies, audit records and tests.

| Step | Feature | Requirements | Needs | Waiting on |
| --- | --- | --- | --- | --- |
| 1 | Foundation: roles, admin lock, registration off, Bahrain time | R1 (part), R2 | — | Built; needs review and merge |
| 2 | Departments, user accounts, audit trail, interim settings | R1, R3, R18, R22 | 1 | A mail service before launch (D27) |
| 3 | Clients, projects, budget periods and retainers | R4, R5, R17 (BHD) | 2 | — |
| 4 | Tasks, department transfers, in-app notices | R7 | 3 | — |
| 5 | Scope changes | R6 except R6.7 and the R6.8 date check | 4 | — |
| 6 | Daily time log | R8, R6.7, R6.8, R17 (hours) | 5 | — |
| 7 | 75% hour-budget warning | R9 | 6 | — |
| 8 | Weekly approval, returns, Void & Replace | R10 except adjustments | 6 | — |
| 9 | Overtime requests, endorsement, decision, linking | R11 to R15 | 8 | — |
| 10 | Monthly export, then adjustments to exported entries | R16, R10.9 to R10.13 | 5, 8, 9 | — |
| 11 | Workload view and role home screens | R19, R21 | 7, 9, 10 | — |

R20 (nothing from Phase 2 in the schema) is checked in every step.

The locking tests in steps 8 and 10 need a MySQL 8 test database (D31).
