# Panel revisions — evidence pack

Every item the panel raised, what was built for it, where to see it, and how to verify it. Demo accounts (password `password`): `hr.admin@example.com`, `system.admin@example.com` (Admins), `trainer.one@example.com` (Trainer), `employee.one@example.com`…(Employee). Tests run with `cd backend && php artisan test`; a fresh demo is `php artisan migrate:fresh --seed` on SQLite.

| # | Panel said | What was built | Where to see it | Endpoints | Tests | Commit |
|---|---|---|---|---|---|---|
| 1 | Admin security: email + password hardening | Strong password rules (12+, mixed, not last 5), emailed sign-in code with modes (`PDMS_LOGIN_OTP`: `admins`/`bound`/`all`/`off`), email change needs password + code to the new address, password change signs out other devices, `POST /register` removed, sign-in lockout (5 free → 5m/10m/24h), Admin user management | Sign-in (code step), `/settings`, `/users` | `POST /login`, `POST /login/otp`, `/users/*`, `PUT /settings/*` | `AdminSecurityTest`, `LoginOtpTest`, `LoginLockoutTest`, `SettingsTest` | `38d002b`, `6c21a29` |
| 2 | Proficiency level → dropdown | Level inputs are 5-fixed-level dropdowns everywhere; the competency form is a 5-row level editor (level names) | `/competencies` → competency form & assess | `POST/PUT /competencies` | `CompetencyManagementTest` | `6f60a9b` |
| 3 | Add "Work Ethics" category | Seeded category + 6 competencies; additive seeder (no reset) — reruns are no-ops | `/competencies` → Work Ethics category | `GET /competency-categories` | `CompetencyManagementTest` | `6f60a9b` |
| 4 | Criteria basis for levels | Every competency carries written criteria per level (`proficiency_levels`); the assessor sees them while picking and must note evidence | `/competencies` → assess panel shows criteria | `GET/PUT /competencies/{id}` | `CompetencyCriteriaTest` | `6f60a9b` |
| 5, 7 | Archive on all modules; Delete → Archive | `Archivable` on every model: `archived_at/archived_by/archive_reason`, `POST {id}/archive` + `/restore`, "Archived" views; delete endpoints removed | Every module page → Archived tab | `POST /{module}/{id}/archive|restore` | `ArchiveTest` + 21 per-module archive suites | `a81fdf8` |
| 6 | Trainer account | `Trainer` role + profile (specialization), training/course assignments, trainer dashboard & schedule, attendance marking, exam builder + grading | `/training`, `/learning`, `/exams/{id}/builder`; sign in as `trainer.one@example.com` | `/trainings/*`, `/sessions/*`, `/exams/*`, `/attempts/*` | `TrainerManagementTest` | `5a01c2c` |
| 8 | Vacant positions + qualifications | Positions carry `headcount/vacancies/vacant_since/education_requirement/experience_years_required`; `position_qualifications` (7 types, required/weight); per-employee fit via `PositionFitService` (met/unmet/manual_check, "Meets requirements n/m — fit X%"); add-to-pool auto-opens the succession position (urgency from vacancy age) | `/succession` → Vacancies tab; position card staffing edit | `GET /job-positions/vacant`, `/qualified-employees`, `/qualifications`, `POST /successor-candidates`, `/position-qualifications/*` | `VacancyTest` | `e183322` |
| 9 | Exams in Training Mgmt, automatic checking | Exams attach to trainings (Learning is modules only); MC/multi-select/TF/short-answer; auto-score on submit (short answers queue for grading); eligibility = attended; published exam gates the training certificate; "Generate with AI" drafts questions from the training's topic (Gemini, always unpublished) | `/training` → "Sessions & exams" → New exam / Generate with AI; `/exams/{id}/take` | `POST /exams`, `/exam-questions`, `POST /exams/{id}/attempts`, `POST /attempts/{id}/submit` | `ExamEngineTest` | `5a01c2c` |
| 10 | Skills in Competency Management | Skills under competencies; employees rated per skill; competency level suggested from skill ratings | `/competencies` → competency → skills | `/skills`, `/employees/{id}/skills` | `SkillsTest`, `CombinedCompetencyDataTest` | `6f60a9b` |
| 11 | Succession basis from HR2 | `integration_clients` (bearer tokens, abilities) → `POST /integrations/hr2/workforce-records` (outside sanctum, 120/min, audited, idempotent upsert); Admin CSV import preview→commit; `ReadinessService` basis (competency 40 / performance 25 / workforce 20 / tenure 15, `partial` when no HR2 data); expandable basis + recalculate + reasoned override | `/succession` candidate → "Readiness basis"; `/users` → Integration clients; Vacancies → "Import workforce data" | above + `GET /workforce-records`, `POST /workforce-records/import*`, `/integration-clients`, `POST /successors/{id}/recalculate-readiness` | `Hr2ReadinessTest` | `e183322` |
| ML | No training sets, no accuracy basis, 2 objectives unmet | `rubix/ml` committed models + datasets; `MlPredictor` serves them; `ml_predictions` logs every suggestion with a followed-flag; AI Models page is the accuracy basis | `/ai-models` (Admin, `fa-brain`) | `GET /ai-models`, `/ai-models/predictions`; `pdms:ml-*` commands | `MlDatasetTest`, `MlPipelineTest` | `c7e427e`, `d762398` |

## The two unmet objectives

> The prompt left the exact objective texts as placeholders (`Objective A: …`, `Objective B: …`) and they were never pasted. Per the spec's own fallback ("if the objectives differ from these models, keep the engine and change the target variables"), the two objectives are evidenced by the two models built for them. Replace the labels below with the verbatim wording when provided — the evidence stays the same.

### Objective A — succession readiness prediction (M1)

- **Model:** `m1` readiness classifier — Random Forest, `ml/models/m1-v1.rbx`, chosen over logistic regression by 5-fold CV macro F1 (0.786 vs 0.509).
- **Accuracy basis:** held-out 20% of 3000 labelled rows — **accuracy 0.787, macro F1 0.774** (`ml/models/m1-v1.metrics.json`; live on `/ai-models`).
- **Dataset:** `ml/datasets/synthetic-v1.csv` (3000 rows, seed 42, generative rules in `DATA-DICTIONARY.md`) + `employee-features.csv` (46 real rows from `pdms:ml-dataset`).
- **Where it acts:** `ReadinessService` basis — the ML class is the suggested level (`basis.ml`, `rule_level` kept alongside); Admin decision stays the record of truth and feeds `ml_predictions.followed`.
- **Commands:** `php artisan pdms:ml-dataset`, `pdms:ml-synthesize`, `pdms:ml-import <file>`, `pdms:ml-train m1`.

### Objective B — next-cycle performance prediction (M2)

- **Model:** `m2` performance-band classifier — Random Forest, `ml/models/m2-v1.rbx` (CV F1 0.743 vs 0.596).
- **Accuracy basis:** **accuracy 0.742, macro F1 0.745** on held-out rows (`m2-v1.metrics.json`; on `/ai-models` with confusion matrix and per-class scores).
- **Where it acts:** `GET /ai/analyze/{employee}` returns an `ml` block — predicted band, probabilities, model version, accuracy; `needs_attention` flags attention risk and moves training/course recommendations to the front.
- **Commands:** `pdms:ml-train m2` on the same dataset (label `next_performance_band`).

## Verify the demo yourself

```powershell
cd C:\xampp\htdocs\PDMS\backend
# fresh throwaway SQLite (never migrate:fresh on the shared DB)
php artisan migrate:fresh --seed        # with DB_CONNECTION=sqlite, DB_DATABASE=<fresh file>
php artisan serve
```

A fresh seed yields: 4 roles incl. Trainer, Work Ethics + criteria + skills, trainings with sessions and attendance, one published exam with a graded attempt, KPIs, recognitions, **2 vacant positions with 8 qualifications**, **312 workforce records**, and the committed M1/M2 metrics on `/ai-models`.

Emailed sign-in codes: `PDMS_LOGIN_OTP=off` locally means password-only. With `bound`/`all`/`admins`, set `MAIL_MAILER=log` and read the code in `storage/logs/laravel.log`.
