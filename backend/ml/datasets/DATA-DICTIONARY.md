# PDMS ML datasets — data dictionary

Every CSV in this directory obeys one contract: the exact header below, in
this order. `pdms:ml-import` rejects anything else.

```
employee_code,cycle,source,competency_avg,position_fit,skills_avg,goal_completion_pct,kpi_attainment_pct,trainings_attended,exams_passed,exams_taken,courses_completed,recognitions_received,attendance_rate,late_count,unexcused_absences,leave_days,tenure_months,department,position_level,readiness_level,next_performance_band
```

`App\Services\Ml\FeatureBuilder::forEmployee(Employee, ?CarbonInterface $asOf)`
computes the 17 features. `php artisan pdms:ml-dataset` calls it with
`$asOf` = the closed performance cycle's end date, so a row describes the
employee at that point in time: events count only when their timestamp is
on or before `$asOf`, and the workforce window is the 12 months ending at
`$asOf` (the same window `ReadinessService` uses). Values with no history
table (competency level, skill level, goal status, position fit) are the
current snapshot — honest limitation, noted here.

## Meta columns

| column | type | source |
|---|---|---|
| `employee_code` | string | `employees.employee_code`; `SYN-nnnnn` for synthetic rows |
| `cycle` | string | `performance_cycles.name`; `synthetic-v1` for synthetic rows |
| `source` | string | `real` (from the database), `synthetic` (generated), or whatever an imported file carries |

## Features (17)

| column | type | range | source field / rule |
|---|---|---|---|
| `competency_avg` | float 2dp | 0–5 | avg `employee_competencies.proficiency_level`; 0 when none |
| `position_fit` | int | 0–100 | `PositionFitService::score($employee, $employee->jobPosition)['fit_percent']`; 0 when no position or no qualifications on it |
| `skills_avg` | float 2dp | 0–5 | avg `employee_skills.level`; 0 when none |
| `goal_completion_pct` | float 2dp | 0–100 | `goals` with status `active`/`completed` (KpiCalculator's denominator): `completed / total × 100`; 0 when none |
| `kpi_attainment_pct` | float 2dp | ≥0 | mean of `Kpi::attainment()` over the employee's latest `kpi_measurements` per active KPI with `measured_at ≤ asOf`; 0 when none |
| `trainings_attended` | int | ≥0 | `attendance` rows with status `present`/`late` whose `training_sessions.start_time ≤ asOf` |
| `exams_passed` | int | ≥0 | `exam_attempts` with `submitted_at ≤ asOf` and `passed = true` |
| `exams_taken` | int | ≥0 | `exam_attempts` with `submitted_at ≤ asOf` (any result) |
| `courses_completed` | int | ≥0 | `enrollments` status `completed` with `completed_at ≤ asOf` (or null) |
| `recognitions_received` | int | ≥0 | `recognitions` where `to_employee_id` is the employee, status `approved`, `COALESCE(approved_at, recognized_at, created_at) ≤ asOf` |
| `attendance_rate` | float 2dp | 0–100 | avg `workforce_records.attendance_rate` over the 12 months before `asOf`, all sources; 0 when no HR2 data |
| `late_count` | int | ≥0 | sum `workforce_records.late_count` over the same window |
| `unexcused_absences` | int | ≥0 | sum `workforce_records.unexcused_absences` over the same window |
| `leave_days` | int | ≥0 | sum `workforce_records.leave_days` over the same window |
| `tenure_months` | int | ≥0 | `employees.hire_date → asOf` in whole months; 0 when no hire date |
| `department` | string | categorical | `departments.name`, `Unknown` when unset |
| `position_level` | string | categorical | `job_positions.level` (`Junior`/`Mid`/`Senior`), `Unknown` when unset |

## Labels

| column | classes | source |
|---|---|---|
| `readiness_level` | `ready`, `high_potential`, `not_ready`, or empty | `successor_pools.readiness_level` on the row whose `COALESCE(basis_calculated_at, updated_at)` is closest to but **not after** the cycle end. Empty when no pool row predates the cycle end — unlabelled rows are kept, that's honest. |
| `next_performance_band` | `needs_attention`, `on_track`, `strong`, or empty | the employee's `performance_reviews.overall_score` in the chronologically next cycle (by `end_date`), banded: `<60 needs_attention`, `60–79 on_track`, `≥80 strong`. Empty when no later cycle or no scored review. |

Rows can be unlabelled in either column — the trainer ignores unlabelled
targets. `pdms:ml-import` accepts the class sets above plus the empty label.

## Files

| file | produced by | content |
|---|---|---|
| `employee-features.csv` | `php artisan pdms:ml-dataset` | one row per employee (hired by then) per **closed** performance cycle, `source=real` |
| `synthetic-v1.csv` | `php artisan pdms:ml-synthesize --rows=3000 --seed=42` | generated rows, `source=synthetic`, `cycle=synthetic-v1`, codes `SYN-nnnnn` |
| imported `*.csv` | `php artisan pdms:ml-import <file>` | external data, validated against this contract |

All commands write to `PDMS_ML_DATASETS_DIR`, default `ml/datasets/` (tests
point it at a temp dir).

## Synthetic generative rules (`pdms:ml-synthesize`)

Deterministic: `mt_srand($seed)`, one fixed draw order per row, so the same
`--seed` always writes the same file (verified in `MlDatasetTest`).

Each row draws a latent **quality** `q ~ N(0.60, 0.20)` clipped to
[0.03, 0.99] — the single hidden variable behind every feature, mimicking
"how good an employee is". `N(μ, σ)` = Box–Muller on the seeded stream.

| feature | rule |
|---|---|
| `competency_avg` | clip(1 + 4q + N(0, 0.35), 1, 5) |
| `position_fit` | clip(100q + N(0, 12), 0, 100), int |
| `skills_avg` | clip(1 + 4q + N(0, 0.40), 1, 5) |
| `goal_completion_pct` | clip(100q + N(0, 14), 0, 100) |
| `kpi_attainment_pct` | clip(35 + 75q + N(0, 15), 0, 160) |
| `trainings_attended` | max(0, round(5q + N(0, 1.5))) |
| `exams_taken` | max(0, round(1 + 3q + N(0, 0.8))) |
| `exams_passed` | binomial(`exams_taken`, p = clip(0.35 + 0.55q, 0.05, 0.95)) |
| `courses_completed` | max(0, round(4q + N(0, 1.2))) |
| `recognitions_received` | max(0, round(3q − 0.6 + N(0, 0.9))) |
| `attendance_rate` | clip(76 + 23q + N(0, 3.5), 70, 99.5) |
| `late_count` | max(0, round(16(1−q) + N(0, 2.5))) — inversely related to q |
| `unexcused_absences` | max(0, round(4(1−q) − 0.7 + N(0, 0.9))) |
| `leave_days` | max(0, round(6 + 3(1−q) + N(0, 4))) |
| `tenure_months` | int, uniform 3–96 (min 1) — independent of q |
| `department` | weighted pick: Operations 20, Production 25, Quality 12, Maintenance 10, Warehouse 10, HR 8, Sales 10, Admin 5 |
| `position_level` | seniority = 0.25q + 0.35·min(tenure/72, 1) + 0.40·U(0,1); >0.62 Senior, >0.38 Mid, else Junior |

**`readiness_level`** mirrors `ReadinessService` (fit 40 / performance 25 /
workforce 20 / tenure 15; ≥80 ready, ≥60 high_potential, else not_ready):

```
performance = 0.6·goal_completion_pct + 0.4·min(kpi_attainment_pct, 100)
tardiness   = late_count/264 ≤ .05 → 100, ≤ .10 → 80, ≤ .20 → 50, else 20
unexcused   = 0 → 100, 1–2 → 50, more → 0
workforce   = 0.6·attendance_rate + 0.25·tardiness + 0.15·unexcused
tenure      = months ≥36 → 100, ≥18 → 60, else 30   (vs a 3-year requirement)
score       = 0.40·position_fit + 0.25·performance + 0.20·workforce + 0.15·tenure
level       = score ≥80 ready, ≥60 high_potential, else not_ready
noise       = 10% of rows get a random other class
```

**`next_performance_band`** — the performance-ish features plus noise:

```
score = clip(0.45·goal_completion_pct + 0.35·min(kpi_attainment_pct, 100)
             + 0.20·attendance_rate + N(0, 8), 0, 110)
band  = score <60 needs_attention, <80 on_track, else strong
```

Class mix at seed 42, 3000 rows: all three classes of each label are
present and well above 5% (see the command's reported balance).

## Workflow

1. `php artisan pdms:ml-dataset` — real rows from the live records.
2. `php artisan pdms:ml-synthesize --rows=3000 --seed=42` and/or
   `php artisan pdms:ml-import <file>` — add clearly-labelled synthetic
   rows and/or external labelled data.
3. `php artisan pdms:ml-train {m1|m2} --dataset=<file>` — training is done
   locally only; models and `*.metrics.json` are committed under `ml/models/`
   so the hosted app predicts without training.
