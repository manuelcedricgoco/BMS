# Remediation Changelog

All 18 items from the security/QA review have been implemented. Summary below; see inline comments in each file for rationale.

## Phase 1 — Critical security
1. **Public registration restricted** — `PUBLIC_REGISTRATION_ENABLED` env flag (default true) can fully close `register.php`; per-IP rate limiting (5 attempts / 15 min) added on top.
2. **Admin approval required** — self-registered accounts are created with `status='Pending'` and cannot log in until an admin approves them in Users (new Approve/Reject actions).
3. **Unique email constraint** — `ADD UNIQUE KEY email (email)` on `users`, in both the base schema and `database_migration_phase1-4.sql` for existing installs.
4. **Certificate status transitions fixed** — server now validates the current record exists and that the requested transition is a legal next step in the flow (no skipping stages, no acting on terminal requests).
5. **Assistance status transitions fixed** — same treatment: `Pending → Approved|Rejected`, `Approved → Distributed` only.
6. **Logout is POST + CSRF** — `logout.php` rejects GET, sidebar logout is now a form with a CSRF token.

## Phase 2 — Broken functionality
7. **Incident Report editing** added (modal reused for create/edit, existence check before update).
8. **Barangay Official editing** added (same pattern), plus `officials.delete` permission now also gates a real permanent-delete path where applicable.
9. **Permission ↔ functionality audit** — found `users.delete` was defined but unused; implemented a real (restricted to inactive/rejected accounts, self-delete blocked) delete action for it.
10. **Existence checks before every status change** — added a shared `recordExists()` helper (`includes/functions.php`) and applied it to every module that changes status or deletes a record by id (residents, households, puroks, businesses, facilities, events, disasters, evacuation centers/records, blotter, incidents, announcements, officials, users).

## Phase 3 — Database integrity
11. **Transactions on multi-query operations** — wrapped in `beginTransaction()/commit()/rollBack()`: evacuation center delete, evacuation check-in/check-out, blotter case delete, incident report delete.
12. **Delete dependency checks** — puroks now explicitly reports which linked tables (residents/households/businesses) block deletion instead of surfacing a raw FK error; facilities/disasters check their evacuation links before deleting.
13. **Guaranteed-unique code generation** — `generateUniqueCode()` now throws instead of silently returning a colliding code if it exhausts its attempts; combined with #14 the DB is the final backstop.
14. **UNIQUE constraints added** — `users.email`, `puroks.purok_number`, `businesses.permit_number` (the generated-code columns already had them).

## Phase 4 — Production improvements
15. **DB credentials via environment** — new `config/env.php` loader + `.env.example`; `config/database.php` now reads `DB_HOST/PORT/NAME/USER/PASS/CHARSET` from the environment.
16. **Secure cookies for HTTPS** — `isHttps()` in `includes/auth.php` detects TLS (including behind a reverse proxy via `X-Forwarded-Proto`, or forced via `APP_FORCE_HTTPS`) and sets the session cookie `secure` flag accordingly.
17. **Secure file uploads implemented** — new `includes/uploads.php`: real MIME sniffing via `finfo`, extension whitelist, random server-chosen filenames, size caps, and reliance on `assets/uploads/.htaccess` to block script execution. Wired into `profile.php` (profile picture) as the reference implementation; the same `secureUpload()` helper is ready to reuse for incident attachments.
18. **Centralized error handling & logging** — `includes/error-handling.php` installs a global error/exception handler and shutdown function. Nothing with a stack trace ever reaches the browser; full detail is logged to `storage/logs/app-YYYY-MM-DD.log` alongside a short reference id shown to the user.

## New/changed files worth knowing about
- `.env.example`, `.gitignore` — copy `.env.example` to `.env` and fill in real values before deploying.
- `database_migration_phase1-4.sql` — run this against an **existing** database. Fresh installs from `database_barangay_management_system.sql` already include all schema changes.
- `storage/logs/` — application error log destination; must be writable by the web server user.
