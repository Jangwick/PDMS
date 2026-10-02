# ADR-005: Sourced KPIs are calculated by rules; an LLM only writes the note

## Status

Accepted. Narrows ADR-004: scoring stays rule-based, but an external LLM is now used for explanatory text.

## Date

2026-10-02

## Context

KPIs were typed in by hand and had no link to Goals, Competency, Learning or Training. We wanted each KPI to be able to take its value from one of those modules, and to give employees and admins a short explanation of a result with a suggested next step.

ADR-004 rejected an external LLM because scores must be deterministic, free and testable. Those reasons still hold for the numbers. They do not hold for a paragraph of advice, which rules produce badly.

Two constraints shaped the design: the app runs on Vercel, where there is no scheduler or queue worker, and each query to the remote database costs tens of milliseconds, so per-employee loops are expensive.

## Decision

1. **A KPI has a `source`.** `manual`, or one of the keys in `Kpi::SOURCES` (`goals.progress`, `training.attendance_rate`, ...). For a sourced KPI the source and the frequency are fixed at creation, so its history is always one formula over one series of periods.
2. **Values are calculated in PHP** by `App\Services\KpiCalculator`, set-based (a fixed number of queries for all employees), and stored as ordinary `kpi_measurements` rows: one per KPI, employee and period. `measured_at` is the period start. The row of the current period is the employee's current value; rows of earlier periods are history. No records means no row, never zero.
3. **Calculation runs when module data is saved**, through `App\Observers\KpiSourceObserver`, for the affected employee only. Changes that move everyone's value (a lesson added; a lesson, course, training, training session or competency deleted) recalculate the whole module. An employee changing department is recalculated across all sourced KPIs.
4. **A period starts lazily.** `kpis.calculated_at` records the last full calculation. The first read or change after a period begins recalculates the KPI for everyone it applies to (`KpiCalculator::ensureCurrent`), which also drops rows of employees it no longer applies to. `POST /kpis/{id}/recalculate` does the same on demand.
5. **The LLM writes prose, never numbers.** `App\Services\KpiInsightService` sends the Gemini Interactions API (`gemini-3.1-flash-lite` by default, chosen for its free-tier allowance of 500 requests a day against 20 for the larger Flash models) the KPI, the value, the target and the module records behind it, and stores the returned note on the measurement. It runs only when a person asks, is reused until the value or the target changes, and the endpoint is rate limited.
6. **No identities are sent, and nothing is kept.** The prompt carries job title and department but no name, email or employee code, and the request sets `store: false`.

## Alternatives considered

### Calculate on every read
- **Pros:** Always current, no observers.
- **Cons:** Makes the cached `GET /kpis` slow on every request and keeps no history, which predictions later need.
- **Rejected.** Only the first read of a period calculates.

### Scheduled recalculation
- **Pros:** Simple mental model, a row for every period even if nobody opens the app.
- **Cons:** Vercel cannot run it.
- **Rejected.** A period in which nobody reads or changes a KPI has no rows.

### Let the LLM produce the score
- **Pros:** Could weigh qualitative evidence.
- **Cons:** Not reproducible, not explainable to the employee, and these numbers feed performance reviews.
- **Rejected.**

### Claude through the Anthropic SDK
- **Pros:** Stronger writing; an official PHP SDK.
- **Cons:** A new dependency, and the project owner chose Gemini.
- **Rejected.** The call is one HTTP request, so Laravel's HTTP client is enough and no SDK is installed.

### Self-hosted model
- **Pros:** No employee data leaves the server.
- **Cons:** Needs a machine to run on and gives weaker advice. The system currently holds demo data only.
- **Rejected for now.** Revisit before real staff data is loaded.

## Consequences

- Each save in Goals, Competency, Learning or Training does a few extra queries when sourced KPIs exist for that module. A failed recalculation is logged and never blocks the save.
- `GET /kpis`, `GET /kpis/{id}` and the insight endpoint can write, once per KPI per period.
- The AI note needs `PDMS_GEMINI_API_KEY` on the server. The `PDMS_` prefix is deliberate: a machine-wide `GEMINI_API_KEY` would override the value in `.env`. Without a key the rest of the feature works and the button reports that AI notes are not set up.
- Gemini is sometimes briefly overloaded (HTTP 503). The service retries twice, then tells the user it is busy.
- Employees write their own goal titles, which reach the prompt as data. The system instruction tells the model not to follow instructions found there; that is a mitigation, not a guarantee, and the note is advisory only.
- Before real staff data is loaded, check the data-use terms of the Gemini plan in use.
- `AiEngineService` is unchanged. Its 40% KPI component now also sees calculated measurements, so a goals-sourced KPI counts goals a second time there. Listed as an open question in `tasks/plan.md`.
- Tests fake the HTTP call (`Http::fake`), so the suite stays offline and deterministic.
