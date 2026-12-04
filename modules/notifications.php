<?php
declare(strict_types=1);
// The header badge polls this endpoint every minute; that background poll
// must not count as user activity or it would defeat the idle timeout.
if (($_GET['poll'] ?? '') === '1') {
    define('SKIP_ACTIVITY_TOUCH', true);
}
define('IS_AJAX_REQUEST', true);
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$user = currentUser();
$action = inputStr('action', 'list');

if ($action === 'list') {
    $items = getNotificationsForUser((int)$user['id'], (int)$user['level'], 10);
    $out = array_map(function ($n) {
        return [
            'id' => (int)$n['id'],
            'title' => $n['title'],
            'message' => $n['message'],
            'link' => $n['link'] ? url($n['link']) : null,
            'icon' => $n['icon'],
            'is_read' => (bool)$n['is_read'],
            'time_ago' => timeAgo($n['created_at']),
        ];
    }, $items);
    jsonResponse([
        'ok' => true,
        'unread' => unreadNotificationCount((int)$user['id'], (int)$user['level']),
        'notifications' => $out,
    ]);
}

if ($action === 'mark_read') {
    csrfVerify();
    $id = inputInt('id', 0);
    if ($id) {
        markNotificationRead($id, (int)$user['id']);
    }
    jsonResponse(['ok' => true, 'unread' => unreadNotificationCount((int)$user['id'], (int)$user['level'])]);
}

if ($action === 'mark_all_read') {
    csrfVerify();
    markAllNotificationsRead((int)$user['id'], (int)$user['level']);
    jsonResponse(['ok' => true, 'unread' => 0]);
}

jsonResponse(['ok' => false, 'message' => 'Unknown action.'], 400);
