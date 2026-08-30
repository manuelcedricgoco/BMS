<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
requireAnyLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Method not allowed.');
}
csrfVerify();

logoutUser();
redirect('login.php');
