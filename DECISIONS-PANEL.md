# DECISIONS-PANEL.md

Decisions made while building the panel revisions (`docs/prompts/panel-revisions-devin.md`), where a step offered more than one sane choice. Each entry says what was picked and why.

## Phase 1 — Archive everywhere

1. **Mechanism: custom `Archivable` trait + global scope, not `SoftDeletes`.** The spec's behavior (hide everywhere, explicit views, restore) is exactly a SoftDeletes-style global scope — but `deleted_at`/`restore()`/`withTrashed()` collides semantically with real deletes that remain elsewhere (notifications, certificate revocations) and with the panel's own vocabulary ("archived", not "deleted"). `Archivable` reimplements only what we need: `not_archived` global scope, `withArchived()`, `onlyArchived()`, `archive($by, $reason)`, `restore()`, `isArchived()`, plus the extra columns `archived_by` + `archive_reason` that SoftDeletes doesn't have.

2. **Editing an archived row answers 404, not 422.** Route model binding goes through the global scope, so an archived row is invisible to `show`/`update`/`PUT`/`PATCH` uniformly — the same "it doesn't exist" the spec wants for show. The spec's explicit 422-with-message is implemented where it names it: creating children under an archived parent (POST module/material/lesson under an archived course/module, POST session under an archived training, enroll into an archived course or for an archived employee, competency under an archived category, candidate under an archived position) returns `422` with the spec's message. To get that 422, those endpoints resolve their parents with `withArchived()` explicitly — otherwise the scope would have turned them into 404s.

3. **Restore is idempotent.** Restoring a row that isn't archived succeeds quietly rather than 422ing. Archiving an already-archived row 404s (it's invisible to the archive endpoint), consistent with rows being invisible rather than "special".

4. **Archive and restore are both Admin-only.** The spec says restore is Admin-only and archive takes "the same permissions the resource's delete used" — every module's destroy already required `requireManagerOrHigher` (Admin), so both endpoints share it via the `HandlesArchive` trait.

5. **Employee archive deactivates the linked user; nothing else cascades.** Spec's cascade list is honored literally: course → modules/lessons/materials/enrollments, training → sessions, category → competencies. An archived employee's historical goals/reviews/feedback/enrollments stay visible — they're org records, not children in the spec's sense. The user's Sanctum tokens also die naturally (token resolution respects the user scope). `AuthController::login` looks past the scope and returns `403 "This account is deactivated."` *after* the password check, so a wrong password can't reveal that an account exists and is deactivated.

6. **Cascade hiding is implemented with `whereHas`, not by touching children.** Archiving a course does not stamp `archived_at` on its modules — child rows are excluded at query time by either (a) the parent route binding 404ing (nested reads like `GET /courses/{id}/modules`), or (b) `whereHas('<parent>')` on flat child lists (enrollments, sessions, competency profiles, successors, reviews). This keeps restore trivial — unarchive the parent and the whole tree is back, nothing to un-stamp.

7. **`whereHas` is also the display rule for eager-loaded parents.** Any list that eager-loads an archivable relation filters `whereHas` on it, so no row can render with a null `employee`/`course`/`category`/`position`. Exception: display-only relations like `creator`/`approver` (a course doesn't stop existing because the admin who created it was deactivated) — those keep their nullable `with()`.

8. **`exists`/`unique` validation rules still see archived rows.** Laravel's `exists:`/`unique:` rules query the raw table, ignoring the scope. Kept deliberately: an archived department's `code` stays reserved (archiving is meant to be reversible), and archiving is not a way to free up unique names.

9. **Raw report queries exclude archived explicitly.** `ReportController` uses `DB::table()` for chart aggregations, which bypasses the global scope; every such query now carries `->whereNull('<table>.archived_at')`, including the `employees` joins (an archived employee's goals/reviews/recognitions don't count toward their old department). `getAveragePerformanceScore` was already Eloquent — scope covers it. No other raw queries exist in `app/`.

10. **`?archived` on combined endpoints applies to every paginated list in the payload** (`/combined/recognition-data` etc. return several lists). Lookup arrays in those payloads (employees, categories, badges) always stay active-only — they're pickers, and pickers should never offer archived rows.

11. **`DELETE /successors/candidate/{id}` kept but archives internally.** Spec literally keeps the route while its handler archives the `successor_pools` row — "removed from the candidate pool" is an archive event, and the row can be restored from the successors Archived view.

12. **`users` got the columns + trait but no public endpoints yet.** Phase 2 ships the `/users` page which needs them; for Phase 1 a user is only ever archived as a side-effect of archiving their employee (deactivation), and restored the same way.

13. **Cache interplay verified, no change needed.** `CacheApiResponse` keys on `md5(fullUrl())` so `?archived=` variants are distinct cache entries; `FlushApiCacheOnWrite` bumps the version on every POST, so archive/restore invalidates lists immediately.

## Phase 2 � Admin account security

14. **Admin OTP is unconditional, not a mode.** The spec says "whatever `PDMS_LOGIN_OTP` says" � `otpDestination()` checks `hasRole('Admin')` first and returns `otp_email ?: email`; the mode (`off|bound|all|admins`, default `admins`) then governs only non-admins. `'admins'` as a mode means "nobody else" since admins are already covered unconditionally.

15. **Email change reuses `LoginChallenge` with `purpose='email_change'`** rather than a new table � same 6-digit code, hashing, expiry, resend discipline. Challenges are scoped by `purpose` so a login code can't confirm an email change and vice versa; only the new address receives the code, and `pending_email` uniqueness is re-checked at confirm time (the address could be taken between request and confirm).

16. **Token revocation is per-model `each->delete()`, never mass `tokens()->delete()`.** `PersonalAccessToken::findToken` caches lookups for 60s keyed by token hash, cleared only by the `deleted` model event � a mass delete fires no events and leaves tokens working for up to a minute. This is why every sign-out-others / reset path iterates models.

17. **Admin-set passwords skip `confirmed` but keep the full policy.** `PasswordPolicy::rule($for, required:, confirmed:)` � admin creation/reset forms have no confirmation field; the policy itself (length, complexity, name/email, history) still applies. An Admin-provided password on `/users` create does NOT set `must_change_password` (only a generated temporary does); an Admin-set password through `PUT /employees/{id}` records history and revokes tokens.

18. **`must_change_password` is a response flag, not a middleware.** The token is issued on sign-in with `must_change_password: true` and the SPA gates entry on it. A determined user could use the token directly � accepted for the prototype; the flag's purpose is to force the password rotation UX, not to sandbox the account.

19. **Self-deactivation refused (422).** `POST /users/{id}/archive` on your own account can't soft-lock the admin out. Everything else (reset, unlock, otp-email) deliberately works on deactivated accounts via `withArchived()` so an Admin can fix a deactivated account without restoring it first.

20. **Unlock fires without a confirm dialog** (frontend): it's reversible and harmless; ConfirmDialog is reserved for destructive-ish actions (archive, reset).
