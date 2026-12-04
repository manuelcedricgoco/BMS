# BMS — System Audit Report

Date: 2026-12-04 · Branch: `update` (base: `main` @ `a19923e`)

This report covers a full audit of the Barangay Management System covering functionality, business logic,
architecture, security, database/API, UI/UX, responsiveness, performance and
code quality. It lists what was found, what was fixed, how the fixes were
verified, and what is still recommended.

---

## 1. Executive summary

The system is a plain PHP 8 + PDO/MySQL application, server-rendered with Tailwind CSS.
Its foundations were sound: prepared statements everywhere, CSRF tokens on
every POST, level-based permissions checked on the server, and output escaping in
most templates. The audit still found:

- **1 critical functional defect**: global search always returned HTTP 500.
- **8 high-severity issues**, including:
  - stored XSS that let a public registrant run script in an admin's session;
  - deactivated or demoted users keeping their access;
  - brute-force limits that could be bypassed by dropping a cookie;
  - `.env` and `.git` being downloadable;
  - certificates printable before approval;
  - five list pages with no pagination, so older records could not be reached.
- **Many medium and low issues**: missing validation that produced 500 errors,
  evacuation capacity not enforced, formula injection in exports, publicly
  reachable ID uploads, no security headers, no idle timeout, and others.

All of these were fixed without changing the intended behaviour or deleting data.
The only database change is one additive, index-only migration. Every fix was
checked with an end-to-end test harness of 56 checks, run against both PHP's
built-in server and Apache with `.htaccess` in a sub-folder like XAMPP. Every
page was also crawled as Super Admin, Staff and Citizen, and checked in a
headless browser at phone, tablet and desktop widths.

## 2. Git / branch handling

- Work was done on `update`, created from the latest `main` (`a19923e`). No
  `update` branch existed on the remote.
- Nothing was committed to, pushed to or merged into `main`. No force-push was used.
- `.env`, logs, uploaded files and local test artefacts are excluded by
  `.gitignore` and were not committed.

## 3. Repository and architecture overview

| Area | Location |
|---|---|
| Bootstrap (env, DB, session, headers, error handling) | `includes/bootstrap.php`, `config/`, `includes/error-handling.php` |
| Auth, sessions, throttling | `includes/auth.php` |
| Permissions (level-based, lower = more privilege) | `includes/permissions.php` |
| Helpers (escaping, pagination, validation) | `includes/functions.php` |
| Upload pipeline | `includes/uploads.php` |
| Staff modules | `modules/<module>/index.php` (+ `view.php`, `print.php`) |
| Citizen portal | `citizen/` |
| Schema and migrations | `database/` |
| Front end | `assets/css/tailwind.build.css` (compiled), `assets/css/style.css`, `assets/js/app.js` |

**Request flow:** page → `bootstrap.php` → `requirePermission()` / `requireCitizen()`
→ POST handler (CSRF → validate → write → audit log → flash → redirect) → render.
This is classic Post/Redirect/Get, applied consistently.

## 4. Functionality and business-logic issues fixed

| # | Issue | Fix |
|---|---|---|
| F1 | **Global search: HTTP 500 on every query.** A named placeholder was reused while native prepares were on (`SQLSTATE[HY093]`). | Each placeholder now has a unique name and LIMIT is bound as an int (`modules/search.php`). Result links now open pages that exist. |
| F2 | **Certificates printable in any status** (Pending, Rejected…). | `print.php` and the list only allow printing for Approved / Ready for Pickup / Released. |
| F3 | **No pagination UI** in blotter, incidents, businesses, facilities and households. Rows after the first page could not be reached. | Added `paginationLinks()` helper ("Showing X–Y of Z", Prev/Next, page window) and used it in every list. |
| F4 | **Resident classification fields not editable** (PWD, senior, 4Ps, solo parent, voter status, etc.), so dashboard and report counts were always 0. | Added the fields to the resident form, with validation. |
| F5 | Archived residents, households and puroks **could not be restored**; puroks had a delete backend with no UI. | Added "Archived" filters with Restore, and a guarded permanent-delete button for puroks. |
| F6 | **Evacuation capacity not enforced**: check-in allowed negative counts, over-capacity, double check-ins and Closed centres. | Check-in now runs in a transaction with a row lock: count must be 1–100, capacity is checked, duplicates are blocked, and the centre is set to Full automatically. Check-out reopens it. Centres with occupants cannot be deleted. |
| F7 | **Reports used today's certificate fee** instead of the amount actually charged. | Reports use `certificate_requests.amount`. |
| F8 | **Last Super Admin could be demoted or deactivated**, and admins could change their own role. | Both are blocked on the server. |
| F9 | Invalid input (dates like 2026-02-31, bad enums, duplicate permit numbers, missing foreign keys) caused **500 pages**. | Server-side validation in every module. A global POST safety net turns any remaining DB error into a friendly flash message with a reference ID. |
| F10 | Blotter: complainant could equal respondent; hearings could be added to closed cases or to case IDs that don't exist. | Validated. |
| F11 | Households: head could live in another purok, and the head's `household_id` wasn't synced. | Validated and synced. Archiving is blocked during an active evacuation. |
| F12 | Assistance amount and remarks could not be entered. | Fields, validation, search and status filter added. |
| F13 | Citizens could submit duplicate in-progress requests of the same type. | Blocked. |
| F14 | Dashboard showed counts for modules the user can't access, and "upcoming" events included past ones. | Cards are filtered by permission and link to their module; events use `>= CURDATE()`. |
| F15 | Login page never showed flash messages (registration success, session expired). | Rendered. |
| F16 | Error page "Return home" link broke in sub-folder installs; `appBaseUrl()` broke when the URL folder differed from the disk folder (Apache Alias, or `localhost/bms` vs a `BMS` folder on Windows). | `appBaseUrl()` now derives the base from `SCRIPT_FILENAME`, with the old method as a fallback. |
| F17 | Officials could not be reactivated; term dates were not validated. | Fixed. |

## 5. System flow review

- **Certificates:** Pending → Under Review → Approved → Ready for Pickup →
  Released (or Rejected). Stages cannot be skipped, approval needs
  `certificates.approve`, and printing needs an approved status. Citizens
  submit through the portal with an optional private attachment.
- **User onboarding:** public staff and citizen registrations start as
  Pending and need admin approval. Approval now notifies the user. The
  Citizen role can only be assigned to accounts linked to a resident.
- **Evacuation:** disaster → centre (capacity) → household check-in/out.
  Occupancy is now always consistent with the records.
- **Not implemented (reported, not invented):** the
  `migration_phase6_official_user_link.sql` column has no application code
  that uses it. Events never auto-complete after their date. Both are listed
  under optional recommendations.

## 6. Security audit

| ID | Severity | Finding | Fix |
|---|---|---|---|
| S1 | **HIGH** | **Stored XSS.** Records were passed to `onclick='fn(<?= json_encode(...) ?>)'` without the right escaping. A public registrant's `full_name` could run script on the admin Users page, and the same pattern existed in 10 modules. | New `jsonAttr()` (`JSON_HEX_*`) plus `e()` for a safe double-quoted attribute. Verified with `"` and `&quot;` payloads. |
| S2 | **HIGH** | **Stale session privileges.** Role and status were cached at login, so deactivated or demoted users kept access until logout. | The user row is reloaded on every request; inactive or deleted users are logged out right away. |
| S3 | **HIGH** | **Brute-force limits kept in the session**, so dropping the cookie reset them. This also allowed guessing resident identity on citizen registration. | Limits are now stored in the database: login allows 5 failures per username or 20 per IP in 5 minutes; registration attempts are throttled per IP. |
| S4 | **HIGH** | **No root `.htaccess`**: `.env`, `.git/`, SQL dumps and logs could be downloaded on Apache/XAMPP. | Root `.htaccess` denies dotfiles, `.git`, `*.sql/.log/.md/.ini/...`, build files and directory listing. Verified on Apache 2.4 (all return 403/404). |
| S5 | MEDIUM | **Citizen ID documents in the public `assets/uploads/`**, and that folder had no `.htaccess` to stop script execution. | New uploads go to `storage/uploads/` (outside the web root) and are served by `attachment.php` after an owner/permission check (IDOR tested). `assets/uploads/.htaccess` turns off PHP and blocks scriptable types. |
| S6 | MEDIUM | CSV/XLS **formula injection** (`=HYPERLINK(...)` in a name). | `spreadsheetSafe()` applied to all export cells. |
| S7 | MEDIUM | **No security headers.** | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, a CSP (`frame-ancestors`, `object-src`, `base-uri`, `form-action`), HSTS on HTTPS, and `X-Powered-By` removed. |
| S8 | MEDIUM | **No idle session timeout**; session strict mode was off. | `SESSION_IDLE_TIMEOUT` (default 30 min), `use_strict_mode`, `use_only_cookies`. Background notification polling does not keep a session alive. |
| S9 | MEDIUM | Notification JSON fields inserted into the DOM unescaped; notification links could navigate off-site. | Escaped; only app-relative links are followed. |
| S10 | LOW | **Username enumeration by timing.** Unknown users skipped `password_verify`. | A dummy hash is always verified. Hashes are upgraded with `password_needs_rehash`. |
| S11 | LOW | LIKE wildcards (`%`, `_`) in searches were not escaped. | `likeParam()`. |
| S12 | LOW | Session ID not rotated after a password change; failed password changes not audited. | Fixed. |
| S13 | INFO | CDN scripts (SweetAlert2, Chart.js, Font Awesome) have no SRI, and the CSP has no `script-src` because pages use inline scripts. | Recommendation R-O1. The app now degrades gracefully when the CDN is unreachable. |
| S14 | INFO | `.htaccess` rules only apply on Apache. | nginx deployments need equivalent `location` denies (R-R3). |

Already good: PDO prepared statements everywhere (no SQL injection found),
CSRF on every state-changing request, `password_hash` (bcrypt), session ID
regenerated at login, authorization checked on the server in every handler,
and an audit log for writes.

## 7. Database and API review

- **Migration `database/migration_phase7_security_indexes.sql`** (new, additive,
  safe on live data). It adds indexes so the throttling queries stay fast:
  `login_activity(attempted_username, login_status, created_at)`,
  `login_activity(ip_address, login_status, created_at)` and
  `audit_logs(module, action, ip_address, created_at)`. Rollback statements are
  included. No tables or columns were changed or dropped, and no data was modified.
- **Install order clarified in the README.** `schema.sql` already contains
  phases 1–4, so a fresh install runs phase 4 (citizen portal), 5, 6 and 7.
  Running `migration_phase1-4.sql` on a fresh `schema.sql` fails with a duplicate
  key. `database/database_*.sql` are identical copies of the migration files.
- **AJAX endpoints** (`modules/search.php?ajax=1`, `modules/notifications.php`)
  require login, return JSON with escaped content, and respond to errors with
  JSON instead of an HTML page.
- Integrity checks that the schema doesn't enforce, such as purok membership,
  active-resident links, centre capacity and the single in-progress request
  rule, are now enforced in application code.

## 8. UI/UX improvements (kept in the existing design language)

- Status chips and search/status filters on Certificates and Assistance;
  in-progress requests listed first.
- Clickable dashboard cards, filtered by permission.
- Pending-approval banner and ordering on Users.
- Archived views with Restore buttons.
- Officials cards show term and contact.
- Modals close on Escape and backdrop click, get `role="dialog"` and focus their first field.
- Visible keyboard focus rings; `aria-label`s on icon-only buttons; `<label for>` on login fields.
- Citizen portal navigation highlights the current page (`aria-current`).
- `maxlength`, `pattern` and `type="tel"/"email"` hints that match the server-side rules.
- Charts show a short notice instead of a JavaScript error when Chart.js can't load.

## 9. Responsive design

Checked automatically at 375×740 (phone), 768×1024 (tablet) and 1366×800
(desktop) on 32 pages across public, Super Admin and Citizen views.

- **Fixed:** login and both registration pages scrolled 128px sideways at every
  width because of decorative background blobs. They are now `position: fixed`,
  and the body no longer uses `overflow: hidden`, which also stopped long
  registration forms from scrolling on touch devices.
- **Fixed:** long modal forms could run past short phone screens. Modal cards
  are now capped to the viewport height and scroll inside.
- **Result:** no horizontal overflow and no console errors on any tested page and size.

## 10. Performance and code quality

- Indexes added for the new throttling queries.
- Lists are paginated with `LIMIT/OFFSET`; the household member count only counts active residents.
- Repeated code consolidated into shared helpers: `jsonAttr`, `likeParam`,
  `isValidDate/Time/Phone`, `spreadsheetSafe`, `paginationLinks`,
  `resolveUploadPath`, `endSession`.
- `php -l` is clean on all 54 PHP files.

## 11. Testing performed

| Test | Result |
|---|---|
| `php -l` on every PHP file; `app.js` parse | ✅ clean |
| End-to-end harness, 56 checks: workflows, validation, permissions, XSS, IDOR, throttling, session invalidation, exports, pagination, search, evacuation capacity | ✅ 56/56 on PHP built-in server **and** on Apache 2.4 + mod_php in a `/bms` sub-folder |
| Crawl of ~70 URLs as Super Admin, Staff (level 5) and Citizen | ✅ no 500s, no PHP warnings, empty app error log; Staff sees only links it may open (no 403 links in its sidebar) |
| `.htaccess` probe on Apache (`.env`, `.git/*`, `*.sql`, logs, `includes/`, uploads, PHP in uploads) | ✅ all 403/404 |
| Headless Chromium at phone, tablet and desktop: horizontal overflow and console errors | ✅ none after fixes |
| Local asset 404 check (sub-folder install) | ✅ none |

Notes on the test environment: it used a throwaway MariaDB database built from
`schema.sql` plus migrations. CDN assets were blocked there, so icons and charts
could not be checked visually; the CDN fallbacks were tested instead. The
repository has no automated test suite of its own (R-O4).

## 12. Recommendations

**Required before or at deployment**

- **R-R1** Serve the site over HTTPS and set `APP_FORCE_HTTPS=true`.
- **R-R2** Run `database/migration_phase7_security_indexes.sql` (plus any
  earlier migrations not yet applied) on the production database.
- **R-R3** Use Apache with `AllowOverride All` so the `.htaccess` files apply.
  On nginx, add equivalent rules to deny dotfiles, `/database`, `/includes`,
  `/config`, `/storage` and script execution in `/assets/uploads`.
- **R-R4** Make `storage/` writable by the web-server user (uploads and logs) and keep it outside public access.
- **R-R5** Change the seeded `admin` password on first login.

**Optional improvements**

- **R-O1** Self-host or SRI-pin the CDN libraries. Then move inline scripts to files so a strict `script-src` CSP can be added.
- **R-O2** Implement the phase-6 official ↔ user account link, or drop the migration.
- **R-O3** Mark past events as Completed, either automatically or with a one-click action.
- **R-O4** Add an automated test suite (PHPUnit for helpers, HTTP smoke tests like the harness used here) and run it in CI.
- **R-O5** Move existing pre-audit attachments from `assets/uploads/certificates/`
  into `storage/uploads/certificates/` and update their `attachment_path`.
  The new `.htaccess` already blocks direct access to them, and the gated
  download handles both locations.
- **R-O6** Add database constraints (CHECKs, foreign keys) that mirror the new
  application-level rules once existing data has been reviewed.

## 13. Area ratings (after fixes)

| Area | Before | After | Notes |
|---|---|---|---|
| Functionality | Fair | Good | Search, printing gate, pagination and classification fields work |
| Business logic | Fair | Good | Workflow, capacity and integrity rules enforced on the server |
| Authentication | Fair | Good | DB-backed throttling, timing-safe, idle timeout, rehash |
| Authorization | Fair | Good | Live role/status per request; last-admin protection; IDOR-safe downloads |
| Input validation | Weak | Good | Every module validates; no 500s from bad input |
| Output encoding / XSS | Fair | Good | Attribute-safe JSON; escaped JS rendering |
| Data protection | Weak | Good | Private uploads, `.htaccess` hardening, export sanitising |
| Database | Good | Good | Additive indexes only; install order documented |
| UI/UX | Good | Good+ | Filters, restore, accessible modals, clearer navigation |
| Responsiveness | Fair | Good | No overflow at phone, tablet or desktop |
| Code quality / maintainability | Fair | Good | Shared helpers; consistent PRG + validation pattern |
