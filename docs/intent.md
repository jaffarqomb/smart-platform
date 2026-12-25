# Intent: Smart Platform

Status: Approved, 2026-12-25. Based on a stakeholder interview the same day. Updated after approval with decisions on pilot scope (Q24–Q26), the overtime approval route (Q6, Q27), access for every role (Q14–Q17), approval of regular hours (Q28), hour budgets (Q13), retainers (Q19), and narrowing Team Lead and Creative project budget visibility to rounded percentage only (D24, 2026-12-25). Clarified on 2026-12-25 that Finance/HR's view-and-export-only role includes Finalise & Export Month. Accepted exception to D24 (2026-12-25): Team Leads and Creatives aren't shown total used hours or total project hour budgets, but someone on a single-department project or watching how the percentage changes after logging their own hours could still work out the total budget or a colleague's hours, and we accept this so they can pace their work and manage deadlines. Accepted by the project owner (2026-12-25) for the Version 1 pilot, until HR/Management confirms the overtime payout rules: a temporary hold on overtime in the monthly export (see [Monthly export for Finance](#monthly-export-for-finance)).

This document says what the platform is for and why. It contains no design. The only settled overtime rules are those under [Confirmed overtime policy](#confirmed-overtime-policy) and [Overtime approval route](#overtime-approval-route). Every other overtime or pay rule is listed under [Open questions](#open-questions) until HR/Management confirms it.

## Problem

The agency runs projects, staff workload and finances on disconnected spreadsheets, WhatsApp messages and manual timesheets. Management cannot see project profitability, team overload or overtime cost until the end of the month, when it is too late to act.

**Reference example (last month).** A client campaign was tracked across WhatsApp and Excel. Unlogged scope changes and late client feedback led to two team members working 15 hours of unplanned weekend overtime. Nobody noticed the project was over budget until payroll. The result was roughly BHD 400 of unbilled labor (estimate), a reduced margin on that client, and financial decisions delayed into the next month.

## Users and roles

This is an internal platform for one agency. Clients have no access. Headcounts are estimates, except Team Leads.

| Role | People | Main use | Must not see |
| --- | --- | --- | --- |
| Management / Founders | 2–3 | Project profitability, workload and overload, overtime and scope change decisions, agency financials. Approve project hours logged by Team Leads and Account Managers | No restrictions |
| Account Managers | 3–5 | Create and track projects, set hour budgets, log scope changes, assign tasks, monitor hours against budget and deadline, approve freelancer hours on their projects. On their own projects, see and enter the BHD project value and BHD scope change amounts. On other Account Managers' projects, see tasks, hour budgets and logged hours | Project profit or margin, in the pilot or Phase 2; any BHD figure on other Account Managers' projects; salaries, hourly pay rates, overhead and payroll totals |
| Team Leads | 4 (not counted in the creative team) | Oversee their department's tasks and logged hours, approve its regular hours, see overall project budget consumption as a rounded percentage and 75% warnings for projects their department works on, rebalance tasks, review overtime requests before Management decides | Being shown total used hours and total project hour budgets (they may still work them out: see the accepted exception in Status); other departments' tasks and logged hours; any BHD figure, including margins, billing rates and overtime costs, in the pilot or Phase 2 |
| Creative / Execution Team | 8–15 | View assigned tasks (including estimated hours on their own assigned tasks only), update status, log daily hours, request overtime. On projects they work on, see overall project budget consumption as a plain rounded percentage (including values above 75%, without receiving the 75% warning alert or badge), and colleagues' task names and statuses. See their own logged hours and the status of their overtime requests | Being shown total used hours and total project hour budgets (they may still work them out: see the accepted exception in Status); colleagues' task estimated hours; colleagues' individual logged hours and overtime; the 75% warning alert or badge; any BHD figure, including project budgets, margins, billing rates and other people's pay |
| Finance / HR (one combined role) | 1–2 | See approved hours, approved overtime, and BHD project values and scope change amounts for all projects, and export them monthly to prepare payroll and invoices. See pay rates. In Phase 2, see profit margin per project and client. View and export only. Export includes clicking Finalise & Export Month, which locks the exported rows for payroll and invoicing; draft CSV previews can be downloaded freely and lock nothing | Hours and overtime requests that are pending or not approved; internal creative task discussion and draft work |
| Freelancers / Contractors | 2–5, occasional | View their own assigned tasks and the planned hours for those tasks, log hours on them, see their own logged hours | Project hour totals; colleagues' tasks; other projects; staff lists; any BHD figure |

Staff are organized in departments (e.g. Design, Video/Motion, Copywriting/Content, Digital/Social), each with a Team Lead. People regularly work on several projects at once.

The 75% hour-budget warning alert and badge go only to Management, Account Managers and Team Leads, because they can act on it. Creatives see the plain percentage number, without the alert or badge.

Margin is hidden from Account Managers because, on a project with only one or two people, margin and hours together could reveal someone's pay.

Finance/HR cannot edit timesheets. Corrections go back to the person who logged the hours and their manager or Team Lead, to keep a clean audit trail.

## Goals

**Principle.** The platform shows, warns and recommends. People decide.

### Phases

The goals below describe the whole platform. They are delivered in two phases.

**Version 1 pilot, ready within 4–6 weeks.** Limited strictly to:

- project and task tracking, including retainers, scope change requests and a combined workload view
- daily time logging, and approval of logged hours
- overtime requests and approval
- a basic warning when a project reaches 75% of its hour budget
- a simple [monthly export for Finance](#monthly-export-for-finance)

The pilot tracks progress in hours. The only BHD figures it shows or exports are project values and scope change amounts. It shows no pay rates, overtime cost or margin.

**Phase 2, once HR confirms the exact overtime rates:**

- BHD margin and profitability reporting
- financial benefit summaries
- full decision support, including automated overload alerts

The core comes first because every later alert and decision depends on its data.

### Project tracking

Follow each project from approved quote to final reconciliation:

1. **Brief and setup** (Account Manager): create the project, set budget and deadline, break the brief into tasks.
2. **Allocation and kickoff** (Account Manager / Management): assign tasks and review workload where deadlines conflict.
3. **Execution and time tracking** (Creative Team): do the work, update status, log hours daily.
4. **Client review and delivery** (Account Manager): review deliverables, record client feedback, mark complete once approved.
5. **Reconciliation** (Finance / Management): check approved hours, approved overtime and billable scope changes. The invoice itself is issued in Finance's existing tool.

#### Budgets

Projects are fixed-fee or monthly retainers. The Account Manager enters the BHD value and the planned hours **separately**, for new projects and for billed scope changes. The pilot has no automatic conversion between BHD and hours.

#### Monthly retainers

- Each month has its own hour budget and its own 75% warning, which resets monthly.
- Going over the month's hours requires a scope change request, as on a fixed-fee project.
- Client contracts vary, so the Account Manager chooses what happens to unused hours for each retainer:
  - **Expire at month-end** (default)
  - **Roll over**, with an optional cap or expiry

#### Scope changes

Every scope change is logged as a formal request **before** work on it starts. Management then decides to:

- **Bill it:** add budget and hours, after client approval.
- **Absorb it:** approve the hours as non-billable, accepting the lower margin.
- **Refuse or defer it:** decline it or move it to a separate project.

### Time logging and approval of regular hours

Hours are logged daily and approved weekly:

| Hours logged by | Approved by |
| --- | --- |
| Creatives | Their department's Team Lead |
| Freelancers | The project's Account Manager |
| Team Leads and Account Managers | Management |

- Logged hours count toward the 75% warning **as soon as they are logged**, so warnings are not delayed by weekly approval.
- Finance/HR sees hours only once they are approved, for month-end.
- This covers regular hours. Overtime follows its own [approval route](#overtime-approval-route).
- **Sunday grace window.** On Sunday (00:00:00 to 23:59:59 Bahrain time), a new entry can be dated anywhere in the Sunday to Saturday week that just ended, or that Sunday itself, so Saturday work can still be logged and is reviewed with its own week. From Monday to Saturday, a new entry can be dated only within the current week, up to today. We will inform HR of this rule.
- **15-minute steps.** Time is recorded in 15-minute steps. Each person's time is combined per task per day, then always rounded up, so that small work stays visible. The real minutes are kept as well (project owner, 2026-12-25). Whether people are paid for real or rounded hours is open (Q30).

### Monthly export for Finance

The pilot gives Finance/HR a simple monthly CSV/Excel file to prepare payroll and invoices.

**Included:**

- approved regular hours, approved overtime hours and approved freelancer hours, by person and project
- BHD project values and billable scope change amounts

**Excluded until Phase 2:** pay rates, overtime costs and margins.

**Temporary overtime hold (Version 1 pilot), accepted by the project owner on 2026-12-25.** Until HR/Management confirms the overtime payout rules, approved overtime requests and the time entries linked to them are left out of the monthly CSV rather than paid wrongly. They go into the next export after that confirmation. The hold covers only linked entries: extra hours logged without a link to a request still export as regular hours.

### Teams

- Let Account Managers assign tasks to a department or a person. Let Management rebalance any tasks, and Team Leads rebalance within their own department.
- **Pilot:** show Management each person's combined workload across all active projects, and show Team Leads the same for their own department. They use this view, together with overtime request endorsements, to spot burnout manually.
- **Phase 2:** automatically warn Management and the relevant Team Lead about possible overload:
  - planned work above 8 hours a day or 40 hours a week
  - overtime on consecutive days, or hours logged on a Friday or Saturday
  - two or more high-priority tasks due the same day without enough buffer (Q21)

The Phase 2 thresholds are **configurable workload alert settings**. Some currently match the overtime policy, but they are separate from it: changing an alert setting must not change what counts as overtime.

### Overtime

- Capture overtime requests with the person, project and reason (e.g. client delay or internal rework).
- Get a decision on each request before the work is done.
- Give Management live visibility of overtime hours by person and project.
- Let Finance/HR see approved overtime hours and include them in the monthly export. In the Version 1 pilot this is held until HR/Management confirms the overtime payout rules, as accepted by the project owner on 2026-12-25 (see [Monthly export for Finance](#monthly-export-for-finance)).

#### Confirmed overtime policy

Confirmed as policy by the project stakeholder on 2026-12-25. No contract clause has been cited.

1. **Definition.** Overtime is work beyond 8 hours a day or 40 hours a week, and any work on a weekend (Friday/Saturday) or a Bahrain public holiday. How this changes during Ramadan is open (Q2).
2. **Approval.** Management must approve overtime before the extra hours are worked. Unapproved emergency overtime is open (Q7).
3. **Eligibility.** All full-time Creative Team members are eligible.
4. **Freelancers.** Freelancers are excluded from internal overtime rules. They bill strictly at their agreed project or hourly contract rate.

Rates, time off in lieu and eligibility for other roles are not confirmed.

#### Overtime approval route

Each request goes to the person's Team Lead first. Management always makes the final decision.

| Team Lead | What happens next |
| --- | --- |
| Endorses | Goes to Management |
| Declines to endorse | Still goes to Management, marked "not endorsed" with the Team Lead's reason |
| Is away or has not responded yet | Management can approve or reject directly, with no waiting period. The record shows the endorsement was "skipped" |

### Financial benefits (Phase 2)

**Agency (Management and Finance/HR).** The platform calculates and displays:

- project profit and margin: revenue minus internal labor, approved overtime and freelancer costs
- billable against unbilled hours, and the effect on margin per client

**Staff.** The platform records approved items and adds them to the monthly export; it does not calculate payroll:

- time-off-in-lieu (TOIL) balances
- bonuses and commissions
- fixed allowances and leave pay

The existing external payroll process remains the place where people are paid.

### Decision support

In the pilot, this is limited to the 75% hour-budget warning, the combined workload view, and approving overtime without BHD figures. The rest is Phase 2.

| Decision | When | What Management sees | What the platform does |
| --- | --- | --- | --- |
| Catch budget and scope bleed | Daily, or when triggered | Hours used against completion, unbilled scope changes | Warns at 75% of the hour budget (pilot) or when a scope change is logged; recommends billing, absorbing or moving the deadline |
| Rebalance workload | Daily / weekly | Planned and logged hours across projects, deadlines (pilot); consecutive overtime days (Phase 2) | Shows the combined workload (pilot); warns on overload and highlights people in the same department with spare capacity (Phase 2) |
| Decide on overtime requests | Real time | Requester, project, reason, and whether the Team Lead endorsed, declined or was skipped (pilot); remaining margin in BHD (Phase 2, Management only, never Team Leads) | Lets Management approve or reject (pilot); shows projected margin impact and allows conversion to TOIL (Phase 2) |
| Evaluate profitability | Monthly | Margin per client, project type and department | Shows figures and trends, such as clients with repeated unbilled rework or overtime |

## Out of scope

### Out of the Version 1 pilot, planned for Phase 2

- BHD margin, profitability and overtime cost reporting
- Pay rates, overtime costs and margins in the Finance export
- Financial benefit summaries, including TOIL balances, bonuses, commissions, allowances and leave pay
- All three automated overload alerts (capacity, consecutive overtime and weekend work, clashing deadlines)
- Other decision support beyond the 75% hour-budget warning and the combined workload view

### Not planned

- Client access or a client portal
- Use by more than one agency
- Salary payouts, WPS transfers and payroll deductions
- File storage and draft review (tasks hold links to external files)
- Issuing invoices (the platform only exports verified billing figures)
- Quotes and sales pipeline (projects start after the quote is approved)
- Native mobile apps (a mobile-responsive web interface is enough)
- Importing historical spreadsheets (start with active and new projects and current staff)
- Biometric attendance

### Later, no phase set

- Automatic conversion between BHD budgets and hours
- Real-time task chat (the pilot has only short status notes and scope change descriptions)
- Annual and sick leave management
- Arabic interface (English first, without blocking later localization)

## Success metrics

Measured six months after launch. Baselines are estimates and should be measured before or during the pilot.

| # | Metric | Today | Target |
| --- | --- | --- | --- |
| 1 | Unbilled labor per month | About BHD 400–600, partly unknown | Down at least 70%, to under BHD 150 (Q23) |
| 2 | Time to notice a budget problem | Often 2–3 weeks, at month-end | Same day, with an automatic warning at 75% of allocated hours |
| 3 | Overtime approved by Management before the work | About 30–40% | 95% or more |
| 4 | Hours logged on the day worked | About 40–50% | 90% or more |
| 5 | Finance time on month-end reconciliation | 2–3 working days | Under 2 hours |

Metrics 2 to 5 can be measured from the pilot. Metric 1 in BHD depends on Phase 2.

Metric 2 depends on metric 4: alerts are only as current as the hours logged. The 75% warning comes before an overrun; passing 100% is the overrun itself.

## Open questions

"Stated" means it was said in the interview but not confirmed as policy. "Current habit" means it happens today without a formal rule. Neither should be built as a rule until its owner confirms it. HR/Management holds the written employment contracts.

Question numbers are kept stable. Closed so far:

- **Q3** (what counts as overtime): see [Confirmed overtime policy](#confirmed-overtime-policy).
- **Q6** (approval route) and **Q27** (declined or missing endorsement): see [Overtime approval route](#overtime-approval-route).
- **Q13** (BHD budgets and hours): see [Budgets](#budgets).
- **Q14** (Team Leads), **Q15** (Account Managers), **Q16** (Finance/HR) and **Q17** (creatives and freelancers): see [Users and roles](#users-and-roles).
- **Q24** (pilot scope): see [Phases](#phases).
- **Q25** (overload alerts): see [Teams](#teams).
- **Q26** (monthly export): see [Monthly export for Finance](#monthly-export-for-finance).
- **Q28** (approval of regular hours): see [Time logging and approval of regular hours](#time-logging-and-approval-of-regular-hours).

Q19 is settled for the pilot (see [Monthly retainers](#monthly-retainers)); only its Phase 2 part remains below.

### Overtime and pay rules (resolve first)

| # | Question | What we heard | Owner | Blocks |
| --- | --- | --- | --- | --- |
| Q1 | What are the overtime rates for weekdays, weekends and public holidays? | Not sure | HR / Management | Phase 2: overtime cost, live margin |
| Q2 | What are the reduced Ramadan hours, who is eligible, and how is overtime calculated then? | Stated, unconfirmed: hours past the reduced threshold count. Threshold, eligibility and rate unknown | HR / Management | Overtime hours and cost in Ramadan |
| Q4 | When hours pass both the daily and weekly limits, or fall on a weekend or holiday as well, how is double counting avoided? | Not discussed | HR / Management | Overtime hours, monthly export |
| Q5 | Are Team Leads, Account Managers and any part-time creatives eligible? If Team Leads are, who endorses their requests? | Not sure for Team Leads and Account Managers; the rest not discussed | HR / Management | Overtime requests |
| Q7 | What happens to emergency overtime worked without approval? | Current habit: Management reviews it afterwards and approves or rejects it | HR / Management | Approval flow |
| Q8 | If overtime is rejected after it was worked, do those hours still count toward project hours and cost? | Not discussed | Management / Finance | Project hours, margin |
| Q9 | When is overtime paid and when is it given as TOIL, and who chooses? | Current habit: depends on the situation | HR / Management | Phase 2: TOIL conversion, export |
| Q10 | How is TOIL earned, does it expire, who approves using it, and how does it affect project margin? | Not discussed | HR / Finance | Phase 2: TOIL balances, margin |
| Q11 | What are the rules for bonuses, commissions, allowances and leave pay, and who enters and approves each? Finance/HR has view and export access only. | Stated: occasional bonuses and commissions; allowances and leave pay are contract items | HR / Management | Phase 2: staff records, export |
| Q30 | Time is rounded up to 15-minute steps, so someone who works exactly 8 hours could have 9 on their timesheet. Are they paid for the hours worked or recorded, and can an extra hour that comes only from rounding count as overtime? | Not discussed | HR / Management | Finalising the first monthly export |

### Money

| # | Question | Owner | Blocks |
|---|---|---|---|
| Q12 | What goes into internal labor cost: salary only, or also allowances and overhead? Who enters and updates pay rates? | Finance / Management | Phase 2: margin |

### Projects and measurement

| # | Question | Owner | Blocks |
| --- | --- | --- | --- |
| Q18 | How is a project's completion percentage measured? | Management / Account Managers | Comparing hours used with progress |
| Q19 | How is retainer revenue assigned to months and projects, including when hours roll over? | Finance / Management | Phase 2: margin |
| Q20 | How are freelancer costs recorded when they bill per project rather than per hour? | Finance | Phase 2: margin, export |
| Q21 | How much time counts as "enough buffer" between same-day deadlines? | Management / Team Leads | Phase 2: deadline alert |
| Q22 | Is unbilled labor valued at internal cost or at billing rate? | Finance / Management | Metric 1 |
| Q23 | Which target governs metric 1? A 70% cut from BHD 400–600 gives BHD 120–180, which does not always meet "under BHD 150". | Management | Metric 1 |
| Q29 | When unused retainer hours roll over, is the next month's 75% warning based on that month's hours alone or on the total including rolled-over hours? | Management / Account Managers | Retainer warnings in the pilot |
