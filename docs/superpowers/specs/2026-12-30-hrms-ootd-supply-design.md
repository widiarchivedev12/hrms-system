# HRMS OOTD Supply Design

Date: 30 December 2026
Status: approved 30 December 2026
Visual flows (in Indonesian): [Konsep dan alur HRMS OOTD Supply](https://claude.ai/artifact/23v2KCKqkSYaTzQXFs7Qoj)

**[proposed]** marks a decision that Claude originally proposed and that was approved together with this design. The marks are kept so HR and the owner can easily review those decisions again.

## 1. Purpose

OOTD Supply has five divisions: Creative, Marketing, Management, Operational, and Warehouse. HR and the owner handle attendance, leave, and salaries in Excel. The most troublesome parts are KPI, payroll, and attendance.

This application records attendance once, then uses it for leave balances, salaries, and KPI. HR's work shifts from copying data to checking results.

**Successful if**
- A month's attendance recap is available without manual copying.
- The system calculates the month's salaries, and HR only checks them and enters BPJS (Indonesian social security) and tax.
- Every employee has a monthly KPI score calculated the same way.

**A failure if**
- HR still has to maintain the same Excel files in parallel.
- Nobody can explain where a salary figure came from.
- Employees can see other employees' salaries.

**Out of scope:** recruitment, automatic BPJS and PPh 21 (income tax) calculation, a special role for division heads, Android/iOS apps, WhatsApp notifications, and salary transfers to banks.

## 2. Approach

| Option | Advantages | Disadvantages |
|---|---|---|
| **A. One application, all Livewire + Flux (chosen)** | Consistent look, one coding style | HR tables, filters, and exports must be built by hand |
| B. Filament for HR/owner, Flux for employees | HR data pages are finished sooner | Two visual styles and two ways of writing code |

A was chosen because a Flux UI was explicitly wanted, and the attendance recap, payroll, and KPI need custom work either way.

## 3. Technology

- Laravel 13, Livewire 4, free Flux 2, Tailwind, MySQL. Start from the official Livewire starter kit, which already includes login. Self-registration is turned off because HR creates the accounts. **[proposed]**
- Free Flux already has tables, forms, modals, and toasts. Calendar, date picker, and charts are not included, so use the browser's native date input and show summaries as numbers and tables. **[proposed]**
- Indonesian interface, Asia/Jakarta time zone, rupiah stored as integers.
- The server must use **HTTPS**, because browsers only allow camera and location access on secure connections. Localhost is exempt for development.
- Recaps export to Excel and payslips to PDF. The choice of packages is left to the builder.

## 4. Roles and permissions

| | Employee | HR | Owner |
|---|---|---|---|
| Clock in/out and request leave/overtime | Yes | Yes | No |
| View attendance, payslips, and KPI | Own only | All | All |
| Manage employees, divisions, schedules | No | Yes | Yes |
| Approve leave/overtime | No | Yes | Yes |
| Calculate and check payroll | No | Yes | View |
| Give final approval to payroll and KPI | No | No | Yes |
| Set the bonus for each grade | No | No | Yes |

- Nobody can approve their own request. HR requests are approved by the owner or another HR user. **[proposed]**
- Permissions are checked on the server for every page, action, and file, not just hidden from the menu.
- Employees who leave are deactivated, not deleted, so their history remains. **[proposed]**

## 5. Phase 1: employees, attendance, leave

### Main data
- **Division:** name, active status.
- **Employee:** account, employee number, name, division, position, join/leave date, status.
- **Work location:** name, coordinates, radius.
- **Shift:** name, start time, end time, late tolerance.
- **Schedule:** weekly pattern per division, which can be overridden per employee per date for Warehouse shifts.
- **Holiday:** date, description.
- **Attendance:** employee, work date, clock-in/out time, location, selfie, minutes late, status, notes.
- **Request:** type, dates, reason, proof, status, decided by, decision note.
- **Leave balance:** employee, year, quota, used, adjustment.

### Attendance rules
1. The employee taps clock in/out, and the browser takes the location and a selfie from the camera. The server's time is used.
2. The server calculates the distance to the work location. Inside the radius: recorded. Outside the radius: the employee must give a reason, and the status is "needs review" until HR decides.
3. If camera or location permission is denied, show instructions for enabling it. HR can record attendance manually with a reason. **[proposed]**
4. Lateness is measured from the shift start plus the tolerance. Once past the tolerance, minutes are counted from the shift start. **[proposed]**
5. A shift that crosses midnight is recorded on the date the shift starts. **[proposed]**
6. Not clocking in on a work day without an approved request counts as **absent** (alpa). A request approved later corrects this status as long as the month is not closed.
7. Forgetting to clock out is marked "needs review", not absent. **[proposed]**

Browser locations can be faked. Selfies and HR review reduce the risk but do not remove it.

### Leave and overtime rules
- The initial annual leave quota is 12 days per calendar year. Unused days do not carry over to the next year, and HR can adjust the balance with a note. **[proposed for unused days]**
- Only work days reduce the balance. The balance goes down on approval and is restored on cancellation.
- Sick leave requires proof.
- The system refuses requests that overlap another request or exceed the balance, and explains why.
- Approved permission, sick leave, and annual leave are not deducted as absence. Meal/transport allowance is only paid for days present. **[proposed]**
- Overtime is requested with a date and number of hours. Only approved hours count.

### Excel import
HR downloads a template, fills in employee data, and uploads it. The system shows a preview and any rows with errors. Data is saved only once every row is valid.

### Done when
Employees can clock in and request leave from their phones, HR can decide requests, and each division's monthly recap can be viewed and exported.

## 6. Phase 2: payroll

### Main data
- **Employee salary:** base salary, fixed allowance, meal/transport rate, and effective date. A salary change adds a new row instead of overwriting.
- **Cash advance (kasbon):** amount, monthly installment, remaining balance.
- **Payroll period:** month, status, who checked and who approved.
- **Payslip:** one per employee per period, with the details of every component and where its figure came from.

### Period status
`Draft → Checked by HR → Approved by owner (locked)`

The owner can return it to Draft with a note. Once locked, figures cannot be changed. Corrections are entered as adjustment lines in the following month.

### Calculation

```
Earnings   = base salary + fixed allowance
           + days present x meal/transport rate
           + approved overtime hours x overtime rate
           + KPI bonus + adjustments
Deductions = days absent x absence deduction
           + late deduction
           + cash advance installment
           + BPJS + tax (entered by HR)
Net salary = Earnings - Deductions
```

- Periods follow calendar months. **[proposed]**
- The late deduction applies per occurrence, with an initial value of Rp0 until decided. **[proposed]**
- For employees who join or leave mid-month, base salary and fixed allowance are prorated by work days. **[proposed]**
- Payslips store a copy of the figures at calculation time. Rate changes do not alter old payslips.
- The attendance recap must be closed before salaries are calculated, and cannot be closed while any attendance still "needs review".
- Negative net salary, missing base salary, and large differences from the previous month are flagged for HR. A negative salary cannot be approved. **[proposed]**
- Cash advance balances go down when the period is approved, not when the draft is calculated.
- Employees see their payslip only after the period is approved.

**HR must verify:** overtime rates, deductions, and BPJS are subject to government regulations. The flat-rate overtime formula above is a simplification, so check it against current rules before using it for real salaries.

### Done when
One month of payroll can be calculated, checked, returned, approved, and viewed by employees as PDF. The result matches HR's Excel calculation for the same month.

## 7. Phase 3: KPI and bonus

### Scoring
Weights: work targets 70%, attendance 20%, work attitude 10%. Every score is limited to 0-100.

- **Work targets:** 2-3 indicators per division. Each indicator has a weight, a target, and a direction: "higher is better" or "lower is better".
  - Higher is better: `result / target x 100`
  - Lower is better: `target / result x 100`; a result of 0 scores 100
- **Attendance:** `(required days - absent days - 0.25 x times late) / required days x 100`. Approved leave days are not required days. The 0.25 value is configurable. **[proposed]**
- **Work attitude:** a score of 1-5 multiplied by 20, with a mandatory note.
- Employees with no required days in a month are not scored. **[proposed]**
- Weights must total 100% before scoring opens.

The grade is based on the score before rounding: **A** 90 and above, **B** 75 to below 90, **C** 60 to below 75, **D** below 60. The display uses one decimal place.

The flow: HR sets targets at the start of the month and enters results at the end, then the owner approves. After that the score is locked and visible to the employee. Weights and indicators are copied into that month's assessment, so later changes do not alter old scores.

### Bonus
- KPI only adds a bonus and never reduces base salary.
- The owner sets the bonus amount for each grade and the month it takes effect. Before that, scores are only recorded. A trial of 2-3 months is recommended.
- This month's KPI bonus is paid with the **following month's** salary, so payroll does not wait for scoring to finish. **[proposed]**

### Done when
One month of assessments for the five divisions can be entered, approved, and viewed by employees, and the bonus appears on payslips once its effective month is reached.

## 8. Interface

- **Employees, phone first:** Home with the clock button, Requests, Payslips, My KPI.
- **HR and owner, laptop first:** Overview, Employees, Attendance, Requests, Payroll, KPI, Settings.
- The HR home page shows what needs action: pending requests, attendance needing review, and this month's payroll status.
- Black, white, and red follow the OOTD Supply brand.

## 9. Data security

- Selfies, leave proofs, and payslips are kept in private storage and only opened after a permission check.
- Selfies are deleted automatically after 90 days. The period is configurable. **[proposed]**
- Employees are told why location and photos are collected before they first clock in. Location is only taken when clocking in or out. **[proposed]**
- Salary changes, manual attendance, decisions, and approvals are logged: who, when, old value, and new value.
- The database is backed up daily. **[proposed]**

## 10. Testing

Automated tests are required for: each role's permissions, distance and lateness, shifts crossing midnight, leave balances, every salary component, period locking, KPI formulas, and grade boundaries. Payroll is also compared with one month of Excel data before real use.

## 11. Settings awaiting a decision

These do not block development, because they are settings that can be filled in later.

| Decision | Initial value for development | Needed before |
|---|---|---|
| Clock-in area radius | 100 meters | Phase 1 goes live |
| Late tolerance | 10 minutes | Phase 1 goes live |
| Working hours and shifts per division | Monday-Friday 08:00-17:00 | Phase 1 goes live |
| Meal/transport, overtime, and deduction rates | Rp0 | Phase 2 goes live |
| Work targets per division | Examples from the presentation | Phase 3 goes live |
| Bonus per grade and effective month | Rp0, not active | The bonus takes effect |

Hosting must also be chosen before employees start using phase 1.

## 12. Left to the builder

Folder structure and class names, PDF and Excel packages, detailed page layout, and how summaries are displayed, as long as the rules above are met.

Each phase has its own implementation plan. Phase 1 comes first.
