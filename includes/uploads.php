<?php
declare(strict_types=1);

/**
 * Secure file upload handling.
 *
 * Rules enforced regardless of caller:
 *  - Real content is sniffed with finfo (fileinfo), never trusted from the
 *    client-supplied MIME type or the original filename's extension alone.
 *  - Only an explicit whitelist of (extension => allowed MIME types) is
 *    accepted per call.
 *  - Stored filename is always a random, non-guessable name chosen by the
 *    server — the user's original filename is never used on disk, which
 *    rules out path traversal, overwrite, and double-extension tricks
 *    (e.g. "shell.php.jpg").
 *  - Files are written under assets/uploads, which is configured (see
 *    assets/uploads/.htaccess) to refuse to execute scripts, so even a
 *    file that slipped past validation can't run as code.
 *  - PHP's own upload error codes and upload_max_filesize are always
 *    respected in addition to an app-level size cap passed by the caller.
 */

class UploadRejected extends RuntimeException {}

const UPLOAD_PROFILE_IMAGE_TYPES = [
    'jpg' => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png' => ['image/png'],
    'webp' => ['image/webp'],
];

const UPLOAD_ATTACHMENT_TYPES = [
    'jpg' => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png' => ['image/png'],
    'webp' => ['image/webp'],
    'pdf' => ['application/pdf'],
];

/**
 * Validate and move an uploaded file into assets/uploads/{$subdir}.
 *
 * @param array $file One entry of $_FILES, e.g. $_FILES['profile_image'].
 * @param array $allowedTypes Map of allowed extension => list of acceptable MIME types.
 * @param string $subdir Subdirectory under assets/uploads/ to store into (created if missing).
 * @param int $maxBytes Maximum accepted size in bytes.
 * @param bool $private Store under storage/uploads (outside the public web root,
 *                      denied by storage/.htaccess) instead of assets/uploads. Use
 *                      for personal documents that must only be served through a
 *                      permission-checked endpoint.
 * @return string The path stored in the DB, relative to the app root (e.g. "assets/uploads/profiles/ab12cd34.jpg").
 * @throws UploadRejected with a user-safe message if the file fails validation.
 */
function secureUpload(array $file, array $allowedTypes, string $subdir, int $maxBytes = 5 * 1024 * 1024, bool $private = false): string
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new UploadRejected('Invalid upload.');
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            throw new UploadRejected('No file was selected.');
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new UploadRejected('The file is too large.');
        default:
            throw new UploadRejected('The file could not be uploaded. Please try again.');
    }

    if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
        throw new UploadRejected('The file must be smaller than ' . round($maxBytes / (1024 * 1024), 1) . ' MB.');
    }

    // is_uploaded_file() confirms this came from an actual HTTP upload,
    // guarding against local-file-inclusion via a forged $_FILES array.
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new UploadRejected('Invalid upload.');
    }

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if ($ext === '' || !array_key_exists($ext, $allowedTypes)) {
        throw new UploadRejected('That file type is not allowed.');
    }

    // Sniff the real content type from the file bytes — never trust
    // $file['type'], which is fully client-controlled.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedType = $finfo->file($file['tmp_name']);
    if ($detectedType === false || !in_array($detectedType, $allowedTypes[$ext], true)) {
        throw new UploadRejected('The file content does not match its extension.');
    }

    $subdir = trim(preg_replace('/[^a-z0-9_\/-]/i', '', $subdir), '/');
    $baseRel = $private ? 'storage/uploads/' : 'assets/uploads/';
    $destDir = __DIR__ . '/../' . $baseRel . $subdir;
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
        throw new UploadRejected('Could not save the file. Please try again.');
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $destDir . '/' . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        throw new UploadRejected('Could not save the file. Please try again.');
    }
    @chmod($destPath, 0644);

    return $baseRel . $subdir . '/' . $storedName;
}

/**
 * Resolve a stored upload path (as saved in the DB) to an absolute file path,
 * but only if it really lives inside one of the two upload roots. Returns
 * null for anything else (missing file, "../" tricks, arbitrary paths).
 */
function resolveUploadPath(?string $relativePath): ?string
{
    if (!$relativePath) return null;
    $full = realpath(__DIR__ . '/../' . $relativePath);
    if ($full === false || !is_file($full)) return null;
    foreach (['assets/uploads', 'storage/uploads'] as $root) {
        $base = realpath(__DIR__ . '/../' . $root);
        if ($base && str_starts_with($full, $base . DIRECTORY_SEPARATOR)) {
            return $full;
        }
    }
    return null;
}

/** Delete a previously stored upload given the relative path saved in the DB. Safe no-op if missing or outside the upload roots. */
function deleteUpload(?string $relativePath): void
{
    $full = resolveUploadPath($relativePath);
    if ($full) {
        @unlink($full);
    }
}
