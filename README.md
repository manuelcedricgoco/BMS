# Barangay 7 Lumang Bayan Management System

A PHP + MySQL/MariaDB barangay management system built on your existing
`database/schema.sql` schema, with Tailwind CSS, SweetAlert2, Chart.js
and Font Awesome for the front end.

## What's fully built and working

- **Public landing page** (`index.php`) — dynamic announcements, events, and stats
  pulled live from the database.
- **Authentication**: login (`login.php`), registration (`register.php`), logout
  (`logout.php`) — password hashing, session regeneration, per-username+IP rate
  limiting, login activity logging.
- **Portal shell**: responsive collapsible sidebar, mobile off-canvas nav, header,
  branded loading screen, staggered entrance animations (`includes/`).
- **Dashboard** (`dashboard.php`) — live summary cards and Chart.js charts (residents
  by purok/gender, certificate status) driven entirely by real queries.
- **Full CRUD modules**, each with search/filter, add/edit modals, confirmation
  modals for destructive actions, empty states, flash messages, CSRF protection,
  and permission checks:
  - Puroks (`modules/puroks`)
  - Residents, incl. a detailed profile page (`modules/residents`)
  - Households (`modules/households`)
  - Announcements with Draft → Publish → Unpublish workflow (`modules/announcements`)
  - Users + role assignment, activate/deactivate (`modules/users`)
  - Roles (read-only view, see note below) (`modules/roles`)
  - Certificate Requests with the full status pipeline (`modules/certificates`)
  - Assistance Records with Pending → Approved → Distributed pipeline (`modules/assistance`)
  - Events (`modules/events`)
  - Barangay Officials (`modules/officials`)
  - Login Activity viewer, Audit Log viewer, System Settings (`modules/*.php`)
- **Security implemented everywhere above**: PDO prepared statements throughout,
  `password_hash()`/`password_verify()`, CSRF tokens on every state-changing form,
  `htmlspecialchars()` output escaping via the `e()` helper, session hardening
  (httponly, regenerate-on-login), rate-limited login, `.htaccess` blocking script
  execution in `assets/uploads/`, and every write path in every module above
  re-checks permission with `requirePermission()` server-side (never just hidden
  buttons).

## Update: remaining modules built

Blotter Cases/Hearings, Incident Reports, Disaster Records + Evacuation
Centers/Records, Businesses, and Facilities are now implemented, following the
exact pattern below:

- `modules/blotter/index.php` — case list, filters, status pipeline
  (Open → Under Investigation → Scheduled for Hearing → Settled/Referred/Closed).
- `modules/blotter/view.php` — case detail page with a Hearings tab (schedule,
  track, and update hearing status) and editable remarks, mirroring the
  `modules/residents/view.php` detail-page pattern.
- `modules/incidents/index.php` — incident log with status pipeline
  (Reported → Ongoing → Resolved → Closed), reporter/assignee lookups.
- `modules/disasters/index.php` — a single page with three tabs (query param
  `?tab=`): Disaster Records, Evacuation Centers, and Evacuation Records
  (household check-in/out, with live occupancy counts on the linked center).
- `modules/businesses/index.php` — permit-tracking CRUD (Active/Expired/Revoked/Pending).
- `modules/facilities/index.php` — facility CRUD; blocks deletion of a facility
  still linked to an evacuation center.

Permission keys for all five were added to `includes/permissions.php`
(`PERMISSION_LEVELS`), and sidebar links were added to `includes/sidebar.php`
under two new groups, "Peace & Safety" and "Economy & Assets" — so visibility
still funnels through the same `userHasPermission()` check as everything else.

Every module follows one consistent, copy-adaptable shape, which is why
extending the app further (attachments, richer disaster reporting, etc.)
stays mechanical:

```
modules/<name>/index.php
    require bootstrap.php, requirePermission()/requireLogin()
    if POST: csrfVerify() -> validate -> prepared statement -> auditLog() -> flash() -> redirect
    if GET:  build $where/$params from filters -> paginate() -> prepared SELECT
    require header.php -> render table + modal form -> require footer.php
```

To add e.g. Blotter Cases: copy `modules/certificates/index.php` (it already has
the "status pipeline with confirm buttons" pattern you'll want), swap the table/
columns for `blotter_cases`, and add the sidebar link in `includes/sidebar.php`.
For a detail page with tabs (Case Details / Hearings / Attachments / Activity),
copy `modules/residents/view.php` as the starting point.

## Why the CSS wasn't rendering (fixed)

Every page loaded Tailwind from `cdnjs.cloudflare.com` as a `<script>` (the
Tailwind "Play CDN") that generates utility classes in the browser at runtime.
If the machine viewing the page has no internet access at that moment — common
on a local XAMPP box, especially on a school/office network — that script
never runs, so **none** of the `bg-*`, `text-*`, `rounded-*`, `flex`, etc.
classes exist, and the browser falls back to unstyled default HTML. That's
exactly what the screenshot shows: plain black-on-white text and default
input/button rendering, no colors or spacing.

This is fixed by compiling Tailwind once, locally, into a static file instead
of depending on a CDN script at request time:

- `assets/css/tailwind.build.css` — generated by running the real Tailwind CLI
  (not the Play CDN) against every `.php` file in this project, so it only
  contains the utility classes actually used, plus the `brand` color palette.
- `login.php`, `register.php`, `index.php`, and `includes/header.php` now link
  this file directly and no longer load `tailwind.min.js` or contain the
  inline `tailwind.config` script — one less network dependency, and the site
  now renders identically with or without internet access.
- Font Awesome (`all.min.css`) still loads from cdnjs — vendoring icon fonts
  locally is a reasonable next step if you also need the icons to work
  fully offline, but wasn't done here since it's a separate, non-blocking
  concern from the Tailwind issue in the screenshot.

**If you add new Tailwind classes to any `.php` file later**, they won't
appear in `tailwind.build.css` until you rebuild it:
```
npm install -D tailwindcss@3.4.1
npx tailwindcss -i ./input.css -o assets/css/tailwind.build.css --minify
```
using a `tailwind.config.js` with `content: ["**/*.php"]` and brand colors
matching what was previously inline (see the file for the exact palette).

## Permissions model — a deliberate deviation from the spec

The prompt describes granular per-module checkboxes (Residents → View/Create/
Edit/Delete). **The existing schema has no `role_permissions` table** — only
`roles.level`, where a lower number is a higher privilege. Inventing a new table
would have violated your own rule #5 ("do not invent database fields when
existing fields can already be used"), so authorization here is level-based:
see `includes/permissions.php`, specifically `PERMISSION_LEVELS`. Every
permission check in every module funnels through `userHasPermission()`, so if
you later add a `role_permissions` table, you only need to change the body of
that one function — no call site changes.

## Setup

1. Copy this whole folder into `htdocs/barangay_management_system/`
   (Apache with `AllowOverride All`, so the bundled `.htaccess` files apply).
2. Create the database and import `database/schema.sql`. It already contains
   the phase 1–4 base changes, so on a **fresh install** apply only these, in
   order:
   1. `database/migration_phase4_citizen_portal.sql`
   2. `database/migration_phase5_notifications.sql`
   3. `database/migration_phase6_official_user_link.sql`
   4. `database/migration_phase7_security_indexes.sql` (indexes for login /
      registration throttling — additive, safe on a live database)

   On an **existing** database created from an older dump, apply only the
   migrations you have not run yet (`migration_phase1-4.sql` first if your
   dump predates it). All migrations are additive; each documents its rollback.
   The `database/database_*.sql` files are byte-for-byte copies of the files
   above, kept for backwards compatibility.
3. Copy `.env.example` to `.env` and set the database credentials and
   `APP_ENV`. Never commit `.env`.
4. Visit `http://localhost/barangay_management_system/`.
5. Log in with the seeded `admin` account. If you don't know its password,
   reset it via SQL with a hash from PHP's
   `password_hash('yourpassword', PASSWORD_DEFAULT)`:
   `UPDATE users SET password = '$2y$10$...' WHERE username='admin';`
6. If you change Tailwind classes in PHP files, rebuild the stylesheet:
   `npx tailwindcss@3 -c tailwind.config.js -i input.css -o assets/css/tailwind.build.css --minify`

## Notes

- Public staff registration (`register.php`) creates accounts with
  `status = Pending` and the lowest staff role (`DEFAULT_REGISTRATION_ROLE_NAME`);
  an administrator must approve them in **Users**. Set
  `PUBLIC_REGISTRATION_ENABLED=false` to close it.
- Citizen portal registration (`citizen/register.php`) verifies the resident
  code, last name and birth date, and also requires approval.
- Uploads go through `includes/uploads.php` (extension + MIME checks,
  random names). Citizen supporting documents are stored outside the web
  root in `storage/uploads/` and are only served through
  `modules/certificates/attachment.php` after an ownership/permission check.
- Sessions expire after `SESSION_IDLE_TIMEOUT` seconds of inactivity
  (default 1800). Deactivated or demoted users lose access on their next
  request.
- Login is locked for 5 minutes after 5 failed attempts per username or 20
  per IP address; this is stored in the database, so clearing cookies does
  not reset it.
- See `docs/AUDIT_REPORT.md` for the latest audit findings and fixes.
