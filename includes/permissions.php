<?php
declare(strict_types=1);

/**
 * Permission model
 * ------------------
 * The existing schema does not include a granular permissions table —
 * only `roles(level)` where a LOWER number = HIGHER privilege
 * (1 = Super Admin ... 5 = Staff). Rather than inventing new tables,
 * authorization here is level-based. If a future `role_permissions`
 * table is added, swap the body of userHasPermission() to query it —
 * every call site in this codebase already funnels through this
 * single function.
 */

// Minimum role level required per permission key (lower = stricter)
const PERMISSION_LEVELS = [
    'residents.view'    => 5, 'residents.create' => 4, 'residents.edit' => 4, 'residents.delete' => 2,
    'households.view'   => 5, 'households.create' => 4, 'households.edit' => 4, 'households.delete' => 2,
    'puroks.view'       => 5, 'puroks.create' => 3, 'puroks.edit' => 3, 'puroks.delete' => 2,
    'announcements.view'=> 5, 'announcements.create' => 3, 'announcements.edit' => 3, 'announcements.delete' => 2,
    'users.view'        => 2, 'users.create' => 1, 'users.edit' => 1, 'users.delete' => 1,
    'roles.view'        => 1,
    'settings.view'     => 1, 'settings.edit' => 1,
    'auditlogs.view'    => 2,
    'certificates.view' => 5, 'certificates.create' => 5, 'certificates.process' => 3, 'certificates.approve' => 2,
    'assistance.view'   => 5, 'assistance.create' => 5, 'assistance.approve' => 2,
    'events.view'       => 5, 'events.create' => 3, 'events.edit' => 3, 'events.delete' => 2,
    'officials.view'    => 5, 'officials.create' => 2, 'officials.edit' => 2, 'officials.delete' => 2,
    'blotter.view'      => 4, 'blotter.create' => 4, 'blotter.edit' => 3, 'blotter.delete' => 2,
    'incidents.view'    => 4, 'incidents.create' => 4, 'incidents.edit' => 3, 'incidents.delete' => 2,
    'disasters.view'    => 4, 'disasters.create' => 3, 'disasters.edit' => 3, 'disasters.delete' => 2,
    'businesses.view'   => 5, 'businesses.create' => 4, 'businesses.edit' => 4, 'businesses.delete' => 2,
    'facilities.view'   => 5, 'facilities.create' => 3, 'facilities.edit' => 3, 'facilities.delete' => 2,

    // Feature additions (Phase 1: Global Search, Advanced Dashboard, Resident 360, Reports)
    'reports.view'      => 4, 'reports.export' => 4,
];

function userHasPermission(string $permission): bool
{
    $user = currentUser();
    if (!$user) return false;
    // Super Admin (level 1) always passes
    if ((int)$user['level'] === 1) return true;
    $required = PERMISSION_LEVELS[$permission] ?? 1;
    return (int)$user['level'] <= $required;
}

function requirePermission(string $permission): void
{
    requireLogin();
    if (!userHasPermission($permission)) {
        http_response_code(403);
        include __DIR__ . '/../modules/403.php';
        exit;
    }
}
