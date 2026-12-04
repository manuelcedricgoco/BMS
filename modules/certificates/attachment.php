<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

/**
 * Permission-checked download of a certificate request's supporting document.
 *
 * Citizen uploads (IDs, proofs of residency, ...) are personal data, so they
 * are never linked to directly. Access is granted only to:
 *  - the citizen account linked to the request's resident, or
 *  - staff with the certificates.view permission.
 */
requireAnyLogin();

$id = inputInt('id', 0);
$stmt = db()->prepare("SELECT id, resident_id, attachment_path FROM certificate_requests WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$req = $stmt->fetch();

$allowed = false;
if ($req) {
    $allowed = isCitizen()
        ? currentCitizenResidentId() !== null && (int)$req['resident_id'] === currentCitizenResidentId()
        : userHasPermission('certificates.view');
}

$path = ($allowed && $req) ? resolveUploadPath($req['attachment_path'] ?? null) : null;
if (!$path) {
    http_response_code(404);
    exit('Document not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
    $mime = 'application/octet-stream';
}

auditLog('Certificates', 'ViewAttachment', (int)$req['id']);

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="request-' . (int)$req['id'] . '-document.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
header('Cache-Control: private, no-store');
readfile($path);
