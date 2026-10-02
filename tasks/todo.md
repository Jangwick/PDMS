# PDMS Implementation Todo

## Phase 0 — Project Scaffold
- [x] 0.1 Install Composer locally
- [x] 0.2 Create Laravel backend with SQLite
- [x] 0.3 Create React frontend with Vite + Tailwind
- [x] 0.4 Configure CORS and health endpoint

## Phase 1 — Foundation
- [x] 1.1 Migrations & seed data (roles, users, departments, competencies, job positions)
- [x] 1.2 Auth API with role-based login (Sanctum)
- [x] 1.3 RBAC enforcement (Spatie permissions, policies, ProtectedRoute)
- [x] 1.4 React layout shell (sidebar, topbar, main layout)

## Phase 2 — Performance & Competency
- [x] 2.1 Goal & KPI CRUD APIs
- [x] 2.2 Goal & KPI UI (list, create, progress update)
- [x] 2.3 Performance reviews & 360° feedback (API + list UI)
- [x] 2.4 Competency framework & profiles (API + backend models)

## Phase 3 — Learning, Training & Recognition
- [x] 3.1 Learning portal (API)
- [x] 3.2 Training management (API + list UI)
- [x] 3.3 Social recognition feed (API)

## Phase 4 — Succession, AI & Analytics
- [x] 4.1 Succession planning (API)
- [x] 4.2 AI engine service (rule-based)
- [x] 4.3 Analytics & reports (dashboard API + UI)

## Phase 5 — Notifications, Security & Polish
- [x] 5.1 Notification system (API)
- [x] 5.2 Audit logs & security hardening (AuditLogMiddleware, throttled login)
- [ ] 5.3 Final integration & manual QA

## Phase 6 — Module-connected KPIs (details in `tasks/plan.md`)
- [x] 6.1 KPI source field (API): `kpis.source`, `Kpi::SOURCES`, validation, block manual measurement on sourced KPIs
- [x] 6.2 KPI source picker (UI): form select, locked unit, "Auto" badge
- [ ] Checkpoint A: tests pass, build clean, manual KPIs unchanged, human review
- [x] 6.3 `KpiCalculator` with Goals sources, one measurement per KPI + employee + period
- [x] 6.4 Competency, Learning and Training sources
- [x] 6.5 Recalculate on module writes, backfill on KPI create/re-source, bump API cache version
- [x] 6.6 Employees see only their own KPI values
- [x] 6.7 Per-employee values in KPI details, queries invalidated after module changes
- [ ] Checkpoint B: change in a module updates the KPI with no typing, human review

## Phase 7 — KPI AI advice (details in `tasks/plan.md`)
- [x] 7.1 `KpiInsightService` (Gemini Interactions API over Laravel's HTTP client), `ai_insight` columns
- [x] 7.2 Insight endpoint (auth, reuse stored note, throttle, error mapping)
- [x] 7.3 "Explain with AI" in KPI details
- [x] 7.4 ADR-005, API/DB docs, env vars, demo seed data, Supabase migration
- [ ] Checkpoint C: v1 complete, human sign-off
- [x] `PDMS_GEMINI_API_KEY` set in `backend/.env`; a real AI note confirmed through the local backend
- [x] Review findings fixed: lazy period start, fixed frequency, department scope, missed deletes, per-row AI button state
- [ ] Add `PDMS_GEMINI_API_KEY` in Vercel (`vercel env add PDMS_GEMINI_API_KEY production`, then redeploy). Until then the hosted AI notes and question box answer "not set up yet" and KPI suggestions use plain wording
- [ ] Decide on `DB_PERSISTENT` locally: with Apache it filled the 15-session Supabase pool on 2026-10-02
- [x] Deployed to Vercel on 2026-10-02 from `main` (`c14ad01`) with `vercel --prod`: https://pdms-chi.vercel.app. Health, database, the new bundle and the new routes were checked without signing in (21 checks)
- [ ] Signed-in check of the hosted site (KPI tab, certificates, exports) after the key below is added
- [ ] `main` is ahead of GitHub: the 2026-10-02 commits are not pushed (`git push origin main`)

## Phase 8a — Course certificates (2026-10-02)
- [x] Learner view: open an enrolled course, mark lessons complete, see progress (`CourseProgress.jsx`)
- [x] Finishing the last lesson completes the course and notifies the employee (the certificate is granted by an Admin, see Phase 8d)
- [x] Archon Nell branded certificate page with Print / Save as PDF (`/certificates/:enrollmentId`)
- [x] Ownership checks on complete-lesson, progress and certificate; employees list only their own enrollments
- [ ] Print one certificate from a real browser and check the PDF (layout rules verified, printed output not seen)
- [ ] Decide who signs: the certificate shows "Archon Nell Incorporated / Learning & Development" with no personal signature

## Phase 8b — Training certificates (2026-10-02)
- [x] Certificate earned by attending (present or late) a session marked completed; employee notified once
- [x] Same branded certificate page, training wording (`/certificates/training/:attendanceId`)
- [x] "My training certificates" list on the Training page; certificate link per attendee for Admins
- [x] Fixed: training list never loaded session attendees, so the roster was always empty
- [x] Training session times are saved as instants; seeded sessions were re-read as office time (migration `2026_10_02_000010`) and the certificate's UTC workaround is gone

## Phase 8c — Certificates of competency (2026-10-02)
- [x] Admin can grant a certificate for an assessment at level 4 or 5, and revoke it; never automatic
- [x] Changing the assessed level clears the certificate
- [x] Grant / Certificate / Revoke on each assessment card; certificate page `/certificates/competency/:assessmentId`
- [ ] Confirm level 4 (Advanced) is the right bar (`EmployeeCompetency::CERTIFIABLE_LEVEL`, `certifiableLevel` in `lib/competencies.js`)

## Phase 8d — Admin-granted course certificates (2026-10-02)
- [x] Certificate button (enrollment card and course card, Admin only) opens a modal of everyone enrolled with their progress
- [x] Grant is enabled only for employees who completed the course; View certificate and Revoke after granting
- [x] Employees see "Certificate pending approval" until granted, then the certificate link
- [ ] Enrollments completed before this change have no certificate until an Admin grants one

## Phase 8e — Training sessions modal (2026-10-02)
- [x] Session dropdowns on the training card replaced by a "Sessions & attendees" modal with one attendee table per session
- [x] Same for succession "Candidates" (`SuccessionCandidates.jsx`) and audit log row details
- [x] Course "Modules & lessons" went back to opening under the card on request (2026-10-02): the card expands into its modules, and each module into its lessons
- [x] Fixed: changing a candidate's readiness crashed the Succession page (`readinessLevels` was never imported)

## Phase 8f — Deletes and edits not showing (2026-10-02)
- [x] Root cause: list responses are cached for 60-120 s and nothing cleared the cache on writes, so a deleted row stayed on screen and a second delete returned 404
- [x] `FlushApiCacheOnWrite` on the whole API group clears the cache after every write; per-controller flushes removed
- [x] Frontend: any successful write marks all cached queries stale, so other pages reload instead of staying "fresh" for 5 minutes
- [x] Failed requests stopped before the controller (404, expired login) are now written to the audit log

## Phase 8g — Demo data for the KPI tab (2026-10-02)
- [x] `KpiDemoSeeder`: additive, repeatable sample activity for the `@example.com` accounts (`KpiDemoSeederTest`)
- [x] Run once on the shared Supabase database, in one transaction. Rows it created, in case it has to be undone:
  `kpis` 16-20, `kpi_measurements` 3-498, `goal_updates` 2-31, `progress` 1-29, `attendance` 22-68, `employee_competencies` 2-70
- [x] Live check through the app: `GET /kpis` lists 20 KPIs with values; an AI note generated for Goal Progress
- [ ] KPI history before October 2026 is sample data, not calculated from records; the AI notes quote it as the trend
- [x] "Lower is better" KPIs: `kpis.direction` (migration `2026_10_02_000009`), a "Better when" field on the KPI form, and progress, colours, forecast and AI notes that follow it

## Phase 8h — Employee access audit (2026-10-02)
- [x] Probed every API route as an employee: writes were already refused (103 of 116; the rest are their own data), but 19 read routes returned other employees' records
- [x] Closed: assessments, reviews inside a cycle, attendance and evaluations, course enrollments, AI analysis, feedback, career plans, succession candidates, the `/combined/*` payloads; an employee can no longer submit a training evaluation in someone else's name
- [x] `EmployeeAccessTest` sweeps every GET route as an employee (see "Access rules" in `docs/API.md`)
- [x] Supabase: RLS is on for all 52 tables with no policies (public Data API closed); the app connects as `postgres`, so per-row rules are the controllers' job
- [ ] Decide: should employees see colleagues' email addresses in the directory, the Succession page at all, and organisation-wide report totals?
- [x] `POST /career-plans` saves: the controller and model now use the table's own columns (`objectives`, `target_job_position_id`, `status`, `progress`)

## Phase 8i — Dated sessions and Admin-granted certificates everywhere (2026-10-02)
- [x] Training: certificates are no longer automatic. Eligible = marked Present or Late and the session's end has passed; the Admin grants per attendee in the sessions modal (`TrainingCertificateTest`)
- [x] 62 certificates already earned on the shared database were kept as granted (migration `000006`)
- [x] Learning: courses have a start date, an end date and a daily time slot; one session per day is shown automatically; certificates open once the last session is over (`CourseCertificateTest`)
- [x] The Grant button only appears for employees who completed, after the end; everyone else gets the reason in words
- [x] Attendance summary (Training) and progress summary (Learning) as CSV downloads
- [x] Fixed on the way: session times were saved without a time zone (9:00 AM read back as 5:00 PM); adding a session with Capacity left empty crashed
- [x] Course pop-up with two tabs, "Modules & lessons" and "Sessions"; Sessions splits into Today / Upcoming / Past, as does the Training sessions modal
- [x] Course attendance: an Admin logs Present / Late / Absent / Excused per enrolled employee for each daily session that has started (`course_attendances`, `CourseAttendanceTest`); the enrolled-employees list and its CSV show sessions attended
- [ ] Course attendance is a record only: it does not block or grant certificates (those still depend on completing every lesson)
- [x] Local Apache: about 2% of parallel requests ran without `.env` and signed the user out; fixed in `bootstrap/app.php` (measured 9 in 400 before, 0 in 2,000 after)
- [x] Sessions saved before this change displayed 8 hours late: corrected in the database by migration `2026_10_02_000010`
- [ ] `PDMS_TIMEZONE` defaults to `Asia/Manila`; set it on Vercel if the office is elsewhere
- [x] Course duration is no longer typed: it is the length of the daily session (`Course::dailyMinutes`); certificates state the total over all days

## Phase 8j — Finishing the open tasks (2026-10-02)
- [x] Employees page is view only: no Add, Edit, row selection or bulk status change (search, filters, 10 per page, Export CSV and View stay)
- [x] The 22 tests written for the old Manager / HR Admin / System Admin roles use Admin and Employee; the suite is green (148 tests)
- [x] CSV export of one course session's attendance list, and of the whole Reports page
- [x] Phase 8, suggest KPIs and targets: `POST /kpis/suggestions`, "Suggest KPIs" on the KPI tab; numbers from PHP, wording from the model, accepted through the normal KPI form
- [x] Phase 9, predict the outcome: `KpiForecast` (straight line through the last six values, needs three), "At risk / On course" on each employee's current value, included in the AI note
- [x] Phase 10, chat about KPIs: `POST /kpis/ask`, "Ask AI" on the KPI tab, Admin only, read only, names never sent to the model
- [x] Hosted AI not answering (2026-10-02): the Gemini key's free tier allows 20 requests a day and it was used up; the app now says so instead of "busy". A slow call was also cut off by PHP's 30-second limit on the hosted server; the limit is raised for AI calls
- [ ] Hosted requests occasionally hang until the platform's 300-second limit (seen 2026-10-02 at 23:04 and 23:46 on the notification calls, and on the first request after a deploy); cause not found yet. Suspects: the 15-session database pool shared with local Apache, and the hosted server running only two PHP threads
- [x] AI switched to `gemini-3.1-flash-lite` (2026-10-03): 500 requests a day and 15 a minute on the free tier instead of 20 a day, and answers in about 2 seconds
- [ ] 500 AI requests a day is still a free-tier ceiling shared by the local and the hosted app; a paid Gemini plan removes it
- [x] Course certificates need the course to be over, every lesson done and every session attended; the list of enrolled employees states what is missing
- [x] Goals page shows the KPIs calculated from goals, with the live team average (or the employee's own value)
- [x] Badges and recognition categories can be granted to an employee (an approved recognition); they show on the employee's profile and dashboard, and the count on each card opens the list of recipients
- [x] Modules take learning materials: files by drag and drop (up to 4 MB, stored in the database) and video links; the order field is gone
- [x] Goals (2026-10-03): urgency is a Low / Medium / High choice; a goal can name the other employees involved and be broken into tasks given to them, and ticking tasks sets the goal's progress
- [x] Emailed sign-in code (2026-10-03): `PDMS_LOGIN_OTP=bound` locally, codes sent through Gmail; the System Admin account has the owner's Gmail attached and keeps its sign-in email and password
- [x] Job positions are the company's own 18 (2026-10-03), listed in its order; the 15 old ones were renamed in place so employees kept their position, 3 were added
- [ ] Departments, demo KPIs, courses and succession notes still describe the earlier software-company set
- [x] Sign-in lockout (2026-10-03): five free failed attempts, then 5 minutes, 10 minutes and 24 hours; `php artisan pdms:unlock <email>` lifts it
- [ ] Anyone who knows an account's email can lock it for a day by failing eight times on purpose; unlocking is a command, there is no Admin screen for it
- [ ] Sign-in codes on the hosted site: add `MAIL_*` and `PDMS_LOGIN_OTP=bound` in Vercel, then redeploy (until then the hosted site signs in with the password alone)
- [ ] There is no screen to attach a verification email; it is done with `php artisan pdms:otp-email`
- [ ] Goal KPIs are still counted for the goal's owner only; involved employees do not get a share of the goal in their own KPI
- [ ] Material files live in the database (4 MB each); move to object storage if larger files are needed
- [ ] Video links open in a new tab; they are not played inside the app
- [ ] The chat sends every active KPI's current values in one prompt (capped at 40 KPIs); move to model tool use if the organisation outgrows that
- [ ] The forecast treats values as evenly spaced; hand-entered KPIs with irregular dates get a rough trend
- [ ] AI answers can take 10 to 30 seconds when the model is busy; nothing is queued or streamed
- [ ] `EmployeeForm.jsx` is no longer used by any page (left in place)

## Verification
- [x] Backend `php artisan serve` starts
- [x] `php artisan test` passes
- [x] `php artisan route:list` loads 129 routes
- [x] Frontend `npm run build` succeeds
- [x] Login, employees, goals, KPIs, dashboard, AI analyze tested via API
