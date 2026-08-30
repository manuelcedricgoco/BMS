# CHANGELOG — UI & Bug Fix Pass (Phase 5)

Run `database_migration_phase5_notifications.sql` against your existing database before deploying this update (adds `notifications` and `notification_reads` tables). Then rebuild CSS if you customize further: `npm install -D tailwindcss@3 && npx tailwindcss -i input.css -o assets/css/tailwind.build.css --minify`.

## 1. Notification system — was completely non-functional, now real
**Root cause:** the bell in `includes/header.php` was a static `<button>` with no click handler, no dropdown, and no backend. There was no `notifications` table in the schema at all, so there was nothing to display even if the UI existed.

**Fix:**
- `database_migration_phase5_notifications.sql` — new `notifications` table (personal + role-broadcast notifications) and `notification_reads` (per-user read-state for broadcasts).
- `includes/notifications.php` — `notify()`, `notifyUser()`, `notifyRole()`, `getNotificationsForUser()`, `unreadNotificationCount()`, `markNotificationRead()`, `markAllNotificationsRead()`.
- `modules/notifications.php` — new CSRF-protected AJAX endpoint (`?action=list`, `mark_read`, `mark_all_read`).
- Real triggers wired into actual events (no fake data): `register.php` (new pending account), `modules/certificates/index.php` (new certificate request), `modules/blotter/index.php` (new blotter case) — each respects the same role-level model already used by `includes/permissions.php`.
- `includes/header.php` + `assets/js/app.js` — working dropdown: loads from the endpoint, shows an unread badge, empty state, click-to-navigate-and-mark-read, "mark all read", and a 60s background refresh.

## 2. Profile picture not displaying
**Root cause:** two separate bugs.
1. `includes/header.php` never read `$user['profile_image']` — it unconditionally rendered the initials avatar.
2. `profile.php` saved a new upload to the database correctly, but never updated `$_SESSION['user']['profile_image']`, so the session (which the header reads) stayed stale until the next login.

**Fix:** header now renders the actual uploaded image when present, with the initials avatar as a clean fallback (never a broken image icon — this was already guarded by `!empty()` checks). `profile.php` now updates the session immediately after a successful upload.

## 3. Barangay logo — now manageable from Settings
**Root cause:** `system_settings.barangay_logo` already existed in the schema but had no upload UI and was never read anywhere; the sidebar logo icon was hardcoded.

**Fix:** `modules/settings.php` gained a Barangay Logo card — upload with live client-side preview, replace, and remove (with a confirmation dialog, no accidental deletes), reusing the existing `secureUpload()`/`deleteUpload()` helpers so validation and storage rules stay consistent with profile photos. `includes/sidebar.php` now renders the saved logo, falling back to the default shield icon when none is set — no code edits needed when the barangay's logo changes.

## 4. Sidebar scrollbar / "broken" scroll look
**Root cause:** not a broken layout — the flex/overflow structure in `includes/header.php` (`h-screen overflow-hidden` shell, independently scrolling `<nav>` and `<main>`) was already correct. What you were seeing was the browser's default OS scrollbar (wide gray track with arrow buttons) rendering directly against the dark sidebar with no styling.

**Fix:** `assets/css/style.css` adds slim, on-brand scrollbars (`scrollbar-width: thin` + WebKit scrollbar rules) scoped to `#sidebar nav`, `main`, and the new notification list, plus `overflow-x: hidden` on `<main>` so a stray wide element can't push a horizontal scrollbar. This is scoped, not global, so the public landing page and login screen (which use their own scroll) are untouched.

## 5. Responsive touch-ups
- Settings page's two-column field rows now stack on small screens (`grid-cols-1 sm:grid-cols-2`) instead of forcing two columns on phones.
- Notification panel is a centered sheet under the header on mobile and a normal anchored dropdown from `sm:` up.
- Header profile block gracefully collapses to just the avatar on narrow screens (existing `hidden sm:block` pattern, now applied consistently with the notification bell).

## 6. CSS rebuild
`assets/css/tailwind.build.css` was a static pre-built file and was missing utility classes used by the new notification/profile dropdown markup (`min-w-[16px]`, `top-16`, `w-52`, `max-h-80`, etc.). Rebuilt with the Tailwind CLI against `tailwind.config.js`'s existing `content: ["**/*.php"]` scan, so it now covers every class actually used across the app, including the new markup.

## Not changed
Per the "maintain existing functionality" requirement: no database columns were renamed or removed, no existing routes/permissions changed, and no working CRUD logic was replaced. The two new tables are additive only.

---

# CHANGELOG — Follow-up fixes (dropdown overlap + entry loader)

## 7. Profile/notification dropdowns overlapping (z-index bug)
**Root cause:** each dropdown (bell, profile) closed itself on outside-click via its own `document.addEventListener('click', ...)`, and each trigger button called `e.stopPropagation()`. Because `stopPropagation()` halts an event before it reaches `document` at all, clicking the profile button also silently prevented the *notification* panel's outside-click listener from ever firing — so if both were opened in sequence, both stayed open and visually overlapped (the garbled white-box-on-white-box look, with "Edit Profile"/"Change Password" hidden underneath).

**Fix:** replaced the two independent open/close systems in `assets/js/app.js` with a single shared dropdown registry (`registerDropdown()`). Opening any dropdown now explicitly closes every other one first, one shared outside-click listener closes whichever is open, and Escape also closes them. Also bumped both panels to `z-[60]` (above the sidebar's `z-40`) as a safety margin, and rebuilt `tailwind.build.css` to include the new class.

## 8. Loading animation showing on every navigation
**Root cause:** `includes/header.php` unconditionally rendered the full-screen "Loading your portal..." overlay on every single page load, since it's included on every page — not just the first one after login.

**Fix:** `includes/auth.php` now sets a one-shot `$_SESSION['show_entry_loader']` flag only on a successful login. `includes/header.php` reads and immediately clears that flag; the loader markup is only rendered at all when the flag was set, so it shows exactly once — right after logging in — and never again on subsequent sidebar clicks, form submits, or reloads.
