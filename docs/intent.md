# Intent: Smart Platform

Status: draft from stakeholder interview, 2026-12-25. Overtime section updated the same day. Awaiting review.

This document says what the platform is for and why. It contains no design. The only settled overtime rules are those under [Confirmed overtime policy](#confirmed-overtime-policy). Every other overtime or pay rule is listed under [Open questions](#open-questions) until HR/Management confirms it.

## Problem

The agency runs projects, staff workload and finances on disconnected spreadsheets, WhatsApp messages and manual timesheets. Management cannot see project profitability, team overload or overtime cost until the end of the month, when it is too late to act.

**Reference example (last month).** A client campaign was tracked across WhatsApp and Excel. Unlogged scope changes and late client feedback led to two team members working 15 hours of unplanned weekend overtime. Nobody noticed the project was over budget until payroll. The result was roughly BHD 400 of unbilled labor (estimate), a reduced margin on that client, and financial decisions delayed into the next month.

## Users and roles

This is an internal platform for one agency. Clients have no access. Headcounts are estimates.

| Role | People | Main use | Must not see |
|---|---|---|---|
| Management / Founders | 2–3 | Project profitability, overload alerts, overtime and scope change decisions, agency financials | No restrictions |
| Account Managers | 3–5 | Create and track projects, log scope changes, assign tasks, monitor hours against budget and deadline | Salaries, hourly pay rates, overhead and payroll totals |
| Team Leads | Unknown | Oversee a department, receive overload alerts, rebalance tasks, possibly review overtime requests before Management (Q6) | Not defined (Q14) |
| Creative / Execution Team | 8–15 | View assigned tasks, update status, log daily hours, request overtime | Client project budgets, margins, billing rates, other people's pay and overtime earnings |
| Finance / HR | 1–2 | Review approved hours and overtime at month-end, export figures for payroll and invoicing | Internal creative task discussion and draft work |
| Freelancers / Contractors | 2–5, occasional | View their own assigned tasks and log hours on them | Other projects, staff lists, client budgets, any financial or overtime data beyond their own logged hours |

Staff are organized in departments (e.g. Design, Video/Motion, Copywriting/Content, Digital/Social), each with a Team Lead. People regularly work on several projects at once.

**Assumption to confirm:** creatives may see a project's *hour* budget to track progress, but never its BHD value.

## Goals

**Priority.** Project and task tracking, daily time logging and overtime approval come first, because every alert and decision depends on that data.

**Timeline.** An internal MVP ready for pilot testing within 4–6 weeks.

**Principle.** The platform shows, warns and recommends. People decide.

### Project tracking

Follow each project from approved quote to final reconciliation:

1. **Brief and setup** (Account Manager): create the project, set budget and deadline, break the brief into tasks.
2. **Allocation and kickoff** (Account Manager / Management): assign tasks and review workload where deadlines conflict.
3. **Execution and time tracking** (Creative Team): do the work, update status, log hours daily.
4. **Client review and delivery** (Account Manager): review deliverables, record client feedback, mark complete once approved.
5. **Reconciliation** (Finance / Management): check hours, approved overtime and billable scope changes. The invoice itself is issued in Finance's existing tool.

Budgets are fixed fees or monthly retainers in BHD, converted into an hour budget.

Every scope change is logged as a formal request **before** work on it starts. Management then decides to:

- **Bill it:** add budget and hours, after client approval.
- **Absorb it:** approve the hours as non-billable, accepting the lower margin.
- **Refuse or defer it:** decline it or move it to a separate project.

### Teams

- Show each person's combined workload across all active projects.
- Let Account Managers assign tasks to a department or a person, and let Team Leads and Management rebalance them.
- Warn Management and the relevant Team Lead about possible overload:
  - planned work above 8 hours a day or 40 hours a week
  - overtime on consecutive days, or hours logged on a Friday or Saturday
  - two or more high-priority tasks due the same day without enough buffer

These thresholds are **configurable workload alert settings**. Some currently match the overtime policy, but they are separate from it: changing an alert setting must not change what counts as overtime.

### Overtime

- Capture overtime requests with the person, project and reason (e.g. client delay or internal rework).
- Route requests to Management for approval before the work is done.
- Give Management live visibility of overtime hours by person and project.
- Give Finance/HR a verified monthly record.

#### Confirmed overtime policy

Confirmed as policy by the project stakeholder on 2026-12-25. No contract clause has been cited.

1. **Definition.** Overtime is work beyond 8 hours a day or 40 hours a week, and any work on a weekend (Friday/Saturday) or a Bahrain public holiday. How this changes during Ramadan is open (Q2).
2. **Approval.** Management must approve overtime before the extra hours are worked. Unapproved emergency overtime is open (Q7).
3. **Eligibility.** All full-time Creative Team members are eligible.
4. **Freelancers.** Freelancers are excluded from internal overtime rules. They bill strictly at their agreed project or hourly contract rate.

Rates, time off in lieu and eligibility for other roles are not confirmed.

### Financial benefits

**Agency (Management and Finance).** The platform calculates and displays:

- project profit and margin: revenue minus internal labor, approved overtime and freelancer costs
- billable against unbilled hours, and the effect on margin per client

**Staff.** The platform records approved items and exports them; it does not calculate payroll:

- approved overtime hours and time-off-in-lieu (TOIL) balances
- bonuses and commissions
- fixed allowances and leave pay

Finance/HR gets a monthly CSV/Excel export. The existing external payroll process remains the place where people are paid.

### Decision support

| Decision | When | What Management sees | What the platform does |
|---|---|---|---|
| Catch budget and scope bleed | Daily, or when triggered | Hours used against completion, unbilled scope changes | Warns at 75% of the hour budget or when a scope change is logged; recommends billing, absorbing or moving the deadline |
| Rebalance workload | Daily / weekly | Planned and logged hours, deadlines, consecutive overtime days | Warns on overload; highlights people in the same department with spare capacity |
| Decide on overtime requests | Real time | Requester, project, reason, remaining margin in BHD | Shows projected margin impact so Management can approve, convert to TOIL or push back on the deadline |
| Evaluate profitability | Monthly | Margin per client, project type and department | Shows figures and trends, such as clients with repeated unbilled rework or overtime |

## Out of scope

### Out of V1

- Client access or a client portal
- Use by more than one agency
- Salary payouts, WPS transfers and payroll deductions
- File storage and draft review (tasks hold links to external files)
- Issuing invoices (V1 exports verified billing figures)
- Quotes and sales pipeline (projects start after the quote is approved)
- Native mobile apps (a mobile-responsive web interface is enough)
- Importing historical spreadsheets (start with active and new projects and current staff)
- Biometric attendance

### Later

- Real-time task chat (V1 has only short status notes and scope change descriptions)
- Annual and sick leave management (V1 tracks only TOIL balances)
- Arabic interface (V1 is in English, without blocking later localization)

## Success metrics

Measured six months after launch. Baselines are estimates and should be measured before or during the pilot.

| # | Metric | Today | Target |
|---|---|---|---|
| 1 | Unbilled labor per month | About BHD 400–600, partly unknown | Down at least 70%, to under BHD 150 (Q23) |
| 2 | Time to notice a budget problem | Often 2–3 weeks, at month-end | Same day, with an automatic warning at 75% of allocated hours |
| 3 | Overtime approved by Management before the work | About 30–40% | 95% or more |
| 4 | Hours logged on the day worked | About 40–50% | 90% or more |
| 5 | Finance time on month-end reconciliation | 2–3 working days | Under 2 hours |

Metric 2 depends on metric 4: alerts are only as current as the hours logged. The 75% warning comes before an overrun; passing 100% is the overrun itself.

## Open questions

"Stated" means it was said in the interview but not confirmed as policy. "Current habit" means it happens today without a formal rule. Neither should be built as a rule until its owner confirms it. HR/Management holds the written employment contracts.

Question numbers are kept stable. Q3 (what counts as overtime) is closed: see [Confirmed overtime policy](#confirmed-overtime-policy).

### Overtime and pay rules (resolve first)

| # | Question | What we heard | Owner | Blocks |
|---|---|---|---|---|
| Q1 | What are the overtime rates for weekdays, weekends and public holidays? | Not sure | HR / Management | Overtime cost, live margin |
| Q2 | What are the reduced Ramadan hours, who is eligible, and how is overtime calculated then? | Stated, unconfirmed: hours past the reduced threshold count. Threshold, eligibility and rate unknown | HR / Management | Overtime hours and cost in Ramadan |
| Q4 | When hours pass both the daily and weekly limits, or fall on a weekend or holiday as well, how is double counting avoided? | Not discussed | HR / Management | Overtime hours |
| Q5 | Are Team Leads, Account Managers and any part-time creatives eligible? | Not sure for Team Leads and Account Managers; part-time staff not discussed | HR / Management | Overtime requests |
| Q6 | Does a Team Lead review requests before Management, or do they go straight to Management? | Stated: either route. Management's approval is confirmed as required | Management | Approval flow |
| Q7 | What happens to emergency overtime worked without approval? | Current habit: Management reviews it afterwards and approves or rejects it | HR / Management | Approval flow |
| Q8 | If overtime is rejected after it was worked, do those hours still count toward project hours and cost? | Not discussed | Management / Finance | Project hours, margin |
| Q9 | When is overtime paid and when is it given as TOIL, and who chooses? | Current habit: depends on the situation | HR / Management | Overtime approval, export |
| Q10 | How is TOIL earned, does it expire, who approves using it, and how does it affect project margin? | Not discussed | HR / Finance | TOIL balances, margin |
| Q11 | What are the rules for bonuses, commissions, allowances and leave pay, and who approves each? | Stated: occasional bonuses and commissions; allowances and leave pay are contract items | HR / Management | Staff records, export |

### Money and access

| # | Question | Owner | Blocks |
|---|---|---|---|
| Q12 | What goes into internal labor cost: salary only, or also allowances and overhead? | Finance | Margin |
| Q13 | How is a BHD budget converted to hours? The example (BHD 2,000 for 80 hours) is not a confirmed rate. | Management / Finance | Hour budgets, 75% alert |
| Q14 | What can Team Leads see and approve? In particular, do they see BHD margin in overtime requests? How many are there, and are they counted in the 8–15 creatives? | Management | Access, approval flow |
| Q15 | Can Account Managers see a project's BHD budget and margin? They set budgets, but were described as seeing hour budgets. | Management | Access |
| Q16 | Can Finance/HR see project margin? It was first limited to hours, pay rates and billing summaries, then given access to profit and margin. | Management | Access |
| Q17 | Can creatives see hour budgets? This document assumes yes, without BHD. | Management | Access |

### Projects and measurement

| # | Question | Owner | Blocks |
|---|---|---|---|
| Q18 | How is a project's completion percentage measured? | Management / Account Managers | Budget warnings |
| Q19 | Do unused retainer hours roll over, and how is retainer revenue assigned to months and projects? | Finance / Management | Retainer budgets, margin |
| Q20 | How are freelancer costs recorded when they bill per project rather than per hour? | Finance | Margin, export |
| Q21 | How much time counts as "enough buffer" between same-day deadlines? | Management / Team Leads | Deadline alert |
| Q22 | Is unbilled labor valued at internal cost or at billing rate? | Finance / Management | Metric 1 |
| Q23 | Which target governs metric 1? A 70% cut from BHD 400–600 gives BHD 120–180, which does not always meet "under BHD 150". | Management | Metric 1 |
| Q24 | Does the 4–6 week pilot include margin reporting and decision support, or only the priority areas? | Management | Pilot scope |
