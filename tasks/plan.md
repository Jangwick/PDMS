# Implementation Plan: Module-connected KPIs with AI advice

Date: 2026-10-02 · Status: Phases 6–7 implemented, awaiting sign-off · Tasks tracked in `tasks/todo.md`

## Overview

Today a KPI is a name and a target, and every value is typed in by an Admin
(`KpiController::addMeasurement`). Nothing links a KPI to Goals, Competency,
Learning or Training. This plan lets an Admin pick a **source** when creating a
KPI so each employee's value is calculated from that module's records, and adds
an **AI note** per employee KPI that explains the result and suggests a next
step. Manual KPIs keep working for things the system cannot measure
(revenue, uptime, etc.).

### Confirmed intent (from interview, 2026-10-02)

- Outcome: per-KPI data source; value per employee calculated automatically; manual KPIs stay.
- AI in v1: "explain and advise" note only. Suggest / predict / chat are later phases.
- Users: Admin creates KPIs and sees everyone; Employee sees only their own values and notes.
- Success: mark a training attendance or update a goal and the KPI changes with nobody typing a measurement.
- Constraint: demo data, low cost, Vercel has no cron or queue worker.
- Out of scope for v1: one overall score, Succession/Recognition as sources, changing `AiEngineService`.

## Architecture Decisions

1. **One column, not a framework.** `kpis.source` (string, default `manual`).
   The list of sources lives in one constant, `Kpi::SOURCES`
   (`key => [label, module, unit]`), used for validation and sent to the
   frontend in the `/kpis` response. No source classes, interfaces or registry.

2. **Reuse `kpi_measurements` for calculated values.** A calculated value is
   written as an ordinary measurement row, one per KPI + employee + period
   (period start derived from the KPI's `frequency`), updated in place during
   the period. Consequences:
   - the existing card, history list and `latestMeasurement` keep working;
   - history builds up period by period, which Phase 9 (predictions) needs;
   - `AiEngineService::kpiScore()` keeps working unchanged.

3. **Calculate on write, not on read and not on a schedule.** Vercel cannot run
   a scheduler, and calculating inside `GET /kpis` would make a cached list
   endpoint slow and impure. Model observers on the module tables recalculate
   only the affected employee's KPIs. Creating or re-sourcing a KPI backfills
   everyone in its department scope.

4. **Numbers are deterministic PHP; the LLM only writes prose.** This keeps the
   reasoning of ADR-004 (scores must be reproducible and explainable) and adds
   an LLM strictly for narrative. Recorded as ADR-005.

5. **AI = Gemini (`gemini-3.8-flash`) through the Interactions API, called from
   Laravel's HTTP client.** Changed from Claude at the owner's request on
   2026-10-02. The key stays server-side (`PDMS_GEMINI_API_KEY`); the model id
   is read from `PDMS_GEMINI_MODEL`. The note is generated only when a person
   clicks, stored on the measurement row, and cleared when the value or the
   target changes.

6. **Send facts, not identities.** The prompt contains the KPI, the value, the
   target, the underlying module records and the catalog of available
   courses/trainings. No names or emails.

### What changed during implementation

- **Source and frequency are fixed at creation** for a sourced KPI. Changing either is rejected (422), so one KPI's history is always one formula over one series of periods.
- **Periods start lazily.** `kpis.calculated_at` marks the last full calculation; the first read or change in a new period recalculates everyone, so the Admin's team average is never empty after a period boundary.
- **Calculation is set-based.** A query to Supabase takes about 93 ms from the dev machine, so a per-employee loop would take around 10 seconds per KPI; the calculator now uses a fixed handful of queries for all employees.
- **Scope changes are honoured.** Narrowing a KPI's department, or an employee moving department, removes their current value from KPIs that no longer apply.
- **Competency unit is `/ 5`**, not `level`, so a card reads "3.5 / 5".
- **Freshness (task 6.7):** the KPI queries use `staleTime: 0` and refetch when the tab opens, instead of invalidating from four module pages. KPI writes and recalculations flush the server's list cache through `CacheApiResponse::flush()`.
- **Added:** `POST /kpis/{id}/recalculate` and a "Recalculate" button (manual catch-up), and a team average on the Admin's card for sourced KPIs.
- **Added:** adding a lesson, or deleting a lesson, course module, course, training, training session or competency, recalculates that module for everyone, because those changes move other employees' values without touching their own records.
- **AI notes also work on manual KPIs** (they just have no module records to cite).
- **Verified with a real key:** notes were generated through the service, through the UI on a scratch database, and through the real local backend. Gemini returned 503 ("high demand") several times during testing, so the service retries twice and uses `thinking_level: low`.

### v1 sources

| Key | Module | Value | Unit |
|---|---|---|---|
| `goals.progress` | Goals | weighted average of each goal's latest `progress_percent` (active + completed goals) | % |
| `goals.completed` | Goals | completed goals ÷ goals that are active or completed | % |
| `competency.avg_level` | Competency | average `proficiency_level` across assessed competencies | / 5 |
| `learning.courses_completed` | Learning | completed enrollments ÷ enrollments not dropped | % |
| `learning.lessons_completed` | Learning | completed lessons ÷ lessons in enrolled, not-dropped courses | % |
| `training.attendance_rate` | Training | (present + late) ÷ attendance records not excused | % |

No records for an employee means no value and no measurement row ("No data yet"), never 0.

**Changed from the interview summary:** "average training evaluation rating" is
left out. `evaluations.rating` looks like the attendee rating the *training*,
not a rating of the employee, so it is not a performance measure. See Open
Questions.

## Dependency graph

```
kpis.source column + Kpi::SOURCES
    ├── source picker UI
    └── KpiCalculator (formulas)
            └── recalculation on module writes + backfill
                    ├── employee-only visibility
                    │       └── per-employee values in KPI details UI
                    └── ai_insight column + KpiInsightService
                            └── insight endpoint
                                    └── "Explain with AI" UI
```

## Task List

### Phase 6: Module-connected KPIs

#### Task 6.1: KPI source field (API)

**Description:** Add `source` to KPIs so the backend knows where a KPI's number comes from. Nothing is calculated yet.

**Acceptance criteria:**
- [ ] New migration adds `kpis.source` (string, default `manual`); existing KPIs become `manual`.
- [ ] `POST/PUT /kpis` accept `source`, reject unknown keys, and set `unit` from the source when it is not `manual`.
- [ ] `GET /kpis` includes a `sources` list; `POST /kpis/{kpi}/measurements` returns 422 for a sourced KPI.

**Verification:**
- [ ] `php artisan test --filter=KpiManagementTest`
- [ ] Manual: create a KPI with `source=goals.progress` via the API and read it back.

**Dependencies:** None

**Files likely touched:** new migration, `app/Models/Kpi.php`, `app/Http/Controllers/KpiController.php`, `tests/Feature/KpiManagementTest.php`

**Estimated scope:** M

#### Task 6.2: KPI source picker (UI)

**Description:** Let an Admin choose the source in the KPI form and show which KPIs are automatic.

**Acceptance criteria:**
- [ ] KPI form has a "Data source" select (Manual, then sources grouped by module) fed by the API's `sources` list.
- [ ] Choosing a source fills and locks the unit field.
- [ ] Cards and details show an "Auto · <module>" badge and hide "Record measurement" for sourced KPIs.

**Verification:**
- [ ] `npm run build`
- [ ] Browser: create a sourced KPI as Admin; confirm badge and no Record button.

**Dependencies:** 6.1

**Files likely touched:** `KpiForm.jsx`, `KpiPanel.jsx`, `KpiCard.jsx`, `KpiDetails.jsx`

**Estimated scope:** M

#### Checkpoint A (after 6.1–6.2)
- [ ] Backend tests pass, frontend builds
- [ ] Manual KPIs behave exactly as before
- [ ] Review with human before proceeding

#### Task 6.3: KpiCalculator with the Goals sources

**Description:** Create `App\Services\KpiCalculator` with `valueFor(Kpi, Employee): ?float` and `recalculate(Kpi, ?Employee)`. Implement the two Goals formulas first because they carry the most judgement (weights, goals with no updates, draft/cancelled goals).

**Acceptance criteria:**
- [ ] `goals.progress` and `goals.completed` return the values defined in the sources table; no goals returns `null`.
- [ ] `recalculate` writes one measurement per KPI + employee + current period and updates it in place on a second call.
- [ ] A `manual` KPI is never touched by the calculator.

**Verification:**
- [ ] `php artisan test --filter=KpiCalculatorTest` (fixed fixtures, expected numbers)

**Dependencies:** 6.1

**Files likely touched:** `app/Services/KpiCalculator.php`, `tests/Feature/KpiCalculatorTest.php`

**Estimated scope:** S

#### Task 6.4: Competency, Learning and Training sources

**Description:** Add the remaining four formulas to `KpiCalculator`.

**Acceptance criteria:**
- [ ] `competency.avg_level`, `learning.courses_completed`, `learning.lessons_completed`, `training.attendance_rate` match the sources table.
- [ ] Dropped enrollments and excused absences are excluded as specified.
- [ ] Each returns `null` when the employee has no records.

**Verification:**
- [ ] `php artisan test --filter=KpiCalculatorTest`

**Dependencies:** 6.3

**Files likely touched:** `app/Services/KpiCalculator.php`, `tests/Feature/KpiCalculatorTest.php`

**Estimated scope:** S

#### Task 6.5: Recalculate when module data changes

**Description:** Make the values update themselves. An observer on the module models recalculates the affected employee's active KPIs for that module; creating or re-sourcing a KPI backfills every employee in its department scope (all employees when the KPI is organisation-wide).

**Acceptance criteria:**
- [ ] Saving a `GoalUpdate`, `Goal`, `EmployeeCompetency`, `Enrollment`, `Progress` or `Attendance` updates that employee's matching KPI measurements.
- [ ] Creating a sourced KPI immediately produces measurements for employees who have data.
- [ ] A recalculation bumps `api:cache_version` so `GET /kpis` is not served stale.

**Verification:**
- [ ] Feature test: `POST /training-sessions/{id}/attendance` changes the `training.attendance_rate` measurement.
- [ ] `php artisan test`

**Dependencies:** 6.4

**Files likely touched:** new `app/Observers/KpiSourceObserver.php`, `app/Providers/EventServiceProvider.php`, `app/Http/Controllers/KpiController.php`, `app/Services/KpiCalculator.php`, test file

**Estimated scope:** M

#### Task 6.6: Employees see only their own values

**Description:** Today `GET /kpis` and `GET /kpis/{kpi}` return every employee's measurements to anyone logged in. Scope measurements to the caller's own employee record unless they are Admin.

**Acceptance criteria:**
- [ ] Employee role: `latest_measurement` and `measurements` contain only their own rows.
- [ ] Admin: unchanged, sees all.
- [ ] Existing "employee can view KPIs but cannot manage them" test still passes.

**Verification:**
- [ ] `php artisan test --filter=KpiManagementTest` with a new two-employee visibility test

**Dependencies:** 6.1

**Files likely touched:** `app/Http/Controllers/KpiController.php`, `tests/Feature/KpiManagementTest.php`

**Estimated scope:** S

#### Task 6.7: Per-employee values in KPI details, kept fresh

**Description:** Show each employee's current value against target in KPI details, and make the KPI tab refetch after module changes (React Query's global `staleTime` is 5 minutes).

**Acceptance criteria:**
- [ ] KPI details list one row per employee for the current period with value, target and % of target.
- [ ] Mutations in Goals, Competency, Learning and Training invalidate the `['kpis']` and `['kpi-details']` queries.
- [ ] Employee view shows only their own row.

**Verification:**
- [ ] `npm run build`
- [ ] Browser: mark attendance, open Performance → KPIs, value has changed without a manual refresh.

**Dependencies:** 6.5, 6.6

**Files likely touched:** `KpiDetails.jsx`, plus the mutation `onSuccess` handlers in the Goals, Competency, Learning and Training pages

**Estimated scope:** M

#### Checkpoint B (after 6.3–6.7)
- [ ] All backend tests pass, frontend builds
- [ ] Success criterion met end to end: change in a module → KPI changes, no typing
- [ ] Review with human before starting AI work

### Phase 7: KPI AI advice

#### Task 7.1: Gemini client and insight service

**Description:** Add `App\Services\KpiInsightService::explain(KpiMeasurement): string`. It gathers the module facts behind the value plus the catalog of available courses/trainings, sends them to the Gemini Interactions API through Laravel's HTTP client (no SDK), and returns a short note (why above/below target, one or two concrete next steps). Originally planned with Claude and the Anthropic SDK; changed at the owner's request.

**Acceptance criteria:**
- [ ] `config/services.php` reads `PDMS_GEMINI_API_KEY` and `PDMS_GEMINI_MODEL` (default `gemini-3.8-flash`).
- [ ] Prompt contains no employee name or email; provider errors, an unfinished response and an empty response are handled, not echoed.
- [ ] Migration adds nullable `kpi_measurements.ai_insight` and `ai_insight_at`; the calculator clears them when the value changes.

**Verification:**
- [ ] `php artisan test --filter=KpiInsightServiceTest` with the client faked (no real API calls in tests)
- [ ] One real call from `php artisan tinker` with a key, output read by a human

**Dependencies:** 6.5

**Files likely touched:** `composer.json`, `config/services.php`, new migration, `app/Services/KpiInsightService.php`, `app/Models/KpiMeasurement.php`, test file

**Estimated scope:** M

#### Task 7.2: Insight endpoint

**Description:** `POST /kpis/{kpi}/employees/{employee}/insight` returns the stored note, or generates and stores one. `refresh=1` forces a new one.

**Acceptance criteria:**
- [ ] Admin may request any employee; an Employee only their own (403 otherwise).
- [ ] A second call without `refresh` returns the stored note and makes no API call.
- [ ] Route is throttled; missing key returns 503 with a clear message; upstream failure returns 502.

**Verification:**
- [ ] `php artisan test --filter=KpiInsightTest`

**Dependencies:** 7.1, 6.6

**Files likely touched:** `routes/api.php`, `app/Http/Controllers/KpiController.php`, `tests/Feature/KpiInsightTest.php`

**Estimated scope:** S

#### Task 7.3: "Explain with AI" in the KPI details

**Description:** Add the button and the note to each employee row.

**Acceptance criteria:**
- [ ] Button shows a loading state, then the note labelled "AI-generated", with a Regenerate action.
- [ ] Errors show the API's message; the rest of the dialog keeps working.
- [ ] Rows with no data yet have no button.

**Verification:**
- [ ] `npm run build`
- [ ] Browser, as Admin and as Employee: generate, reopen (served from storage), regenerate.

**Dependencies:** 7.2, 6.7

**Files likely touched:** `KpiDetails.jsx`, `KpiPanel.jsx`

**Estimated scope:** S

#### Task 7.4: Docs, demo data and deployment

**Description:** Record the decision and make the feature demo-ready.

**Acceptance criteria:**
- [ ] `docs/ADRs/ADR-005-llm-for-kpi-narrative.md` (numbers stay rule-based; LLM for prose only); `docs/API.md` and `docs/DATABASE.md` updated.
- [ ] `PDMS_GEMINI_API_KEY` / `PDMS_GEMINI_MODEL` added to `.env.example`, `.env.vercel` and the AGENTS.md deploy steps.
- [ ] Seeder adds a few sourced demo KPIs; migrations run against Supabase from the local machine.

**Verification:**
- [ ] `php artisan migrate:fresh --seed` on SQLite, then `php artisan test`
- [ ] Deployed app: sourced KPI shows values and an AI note

**Dependencies:** 7.3

**Files likely touched:** docs, `.env.example`, `.env.vercel`, `AGENTS.md`, `database/seeders/KpisSeeder.php`

**Estimated scope:** M

#### Checkpoint C: v1 complete
- [ ] All tests pass, frontend builds
- [ ] Every line of "Confirmed intent" is demonstrably true
- [ ] Human sign-off

### Later phases (outline only; break down when v1 is signed off)

- **Phase 8, Suggest KPIs and targets.** Admin picks a department; the model returns
  proposals as structured output restricted to `Kpi::SOURCES`, with targets
  based on the department's current values; Admin accepts into the existing form.
- **Phase 9, Predict the outcome.** Projection is plain arithmetic on the
  measurement history from decision 2 (trend to period end, at-risk flag). The
  LLM only narrates it. Needs at least three periods of history to be meaningful.
- **Phase 10, Chat about KPIs.** Admin-only question box using model tool use
  over a small set of read-only query tools. Largest and riskiest phase; do last.

## Risks and Mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| A formula does not match what the business means (e.g. how goal weights count) | High | Formulas are written down in the sources table for review at Checkpoint A; fixed-fixture tests in 6.3–6.4 |
| KPI tab shows old values: `cache.api` on `GET /kpis` (60 s) plus React Query `staleTime` (5 min) | High | 6.5 bumps the cache version; 6.7 invalidates the queries |
| `cache.api` is attached only to GET routes, so its "clear on write" branch never runs for any list | Med | Fixed 2026-10-02: `FlushApiCacheOnWrite` runs on the whole API group and clears the cache after every write (`ApiCacheInvalidationTest`) |
| Backfill for an organisation-wide KPI runs one calculation per employee inside the request | Low at demo size | Acceptable for tens of employees; move to a queued job if the organisation grows |
| Goals counted twice in `AiEngineService` (60% goals + a goals-sourced KPI inside the 40% KPI part) | Med | Left as is for v1; see Open Questions |
| AI cost or abuse | Low | Generated on click only, stored and reused, route throttled, model switchable by env |
| Gemini briefly overloaded (503) | Med | Two retries, then a clear "busy, try again" message; nothing is stored on failure |
| Local Apache with `DB_PERSISTENT=true` fills the 15-session Supabase pool, taking the local app and production down | High | Happened on 2026-10-02; fixed by restarting Apache. Decide whether to keep persistent connections locally |
| AI note states something untrue | Med | Prompt is limited to supplied facts; note is labelled AI-generated; numbers always come from PHP |
| Real employee data later | Med | Prompt already excludes names/emails; revisit provider terms before going live with real staff |

## Open Questions

1. **Training evaluation rating:** is `evaluations.rating` the employee rating the training (my reading), or a trainer rating the employee? If the second, it becomes a seventh source.
2. **Counting window:** v1 uses all of an employee's current records. Should attendance and course completion count only records inside the KPI's period (this month, this quarter)?
3. **Double counting in the existing rule-based score:** leave `AiEngineService` alone, or exclude goals-sourced KPIs from its 40% KPI part?
4. **Who a KPI applies to:** v1 uses the existing department field (or everyone). Is per-job-position targeting needed?
