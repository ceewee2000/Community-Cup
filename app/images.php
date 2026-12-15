<?php
// Images (driver photos, community logos) are downloaded once and stored on our own server in uploads/.
declare(strict_types=1);

const IMAGE_MAX_BYTES = 3 * 1024 * 1024;
const IMAGE_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

function uploads_dir(): string
{
    return dirname(__DIR__) . '/uploads';
}

/** URL for an image stored as "uploads/..." or a full https URL. */
function image_url(?string $stored): ?string
{
    if ($stored === null || $stored === '') {
        return null;
    }
    return preg_match('~^https?://~i', $stored) ? $stored : base_url($stored);
}

function is_local_image(?string $stored): bool
{
    return $stored !== null && strpos($stored, 'uploads/') === 0;
}

/** Save image bytes after checking they really are an image. Returns "uploads/<dir>/<name>.<ext>" or null. */
function save_image_bytes(string $bytes, string $dir, string $name): ?string
{
    if ($bytes === '' || strlen($bytes) > IMAGE_MAX_BYTES) {
        return null;
    }
    $info = @getimagesizefromstring($bytes);
    if (!$info || !isset(IMAGE_TYPES[$info[2]])) {
        return null;
    }
    $dir = preg_replace('/[^a-z0-9_-]/i', '', $dir);
    $name = preg_replace('/[^a-z0-9_-]/i', '', $name);
    $path = uploads_dir() . '/' . $dir;
    if (!is_dir($path) && !@mkdir($path, 0755, true)) {
        return null;
    }
    // short hash in the name so browsers load a new picture after a change
    $file = $name . '-' . substr(sha1($bytes), 0, 8) . '.' . IMAGE_TYPES[$info[2]];
    if (@file_put_contents($path . '/' . $file, $bytes) === false) {
        return null;
    }
    return 'uploads/' . $dir . '/' . $file;
}

/** Download an https image once and store it. Returns the local path or null. */
function store_image_from_url(string $url, string $dir, string $name): ?string
{
    if (!preg_match('~^https://~i', $url)) {
        return null;
    }
    $ch = curl_init($url);
    $bytes = '';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'CommunityCup/1.0 (image cache)',
        CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$bytes) {
            $bytes .= $chunk;
            return strlen($bytes) > IMAGE_MAX_BYTES ? 0 : strlen($chunk); // abort when too big
        },
    ]);
    curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return $status === 200 ? save_image_bytes($bytes, $dir, $name) : null;
}

/** Store an uploaded file from a form field. Returns the local path or null. */
function store_uploaded_image(?array $file, string $dir, string $name): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return null;
    }
    return save_image_bytes((string)file_get_contents($file['tmp_name']), $dir, $name);
}

/** Delete a stored local image (e.g. after replacing it). */
function delete_local_image(?string $stored): void
{
    if (is_local_image($stored) && strpos($stored, '..') === false) {
        @unlink(dirname(__DIR__) . '/' . $stored);
    }
}

/** Fetch all remote driver photos and logos that are not stored locally yet. Returns [done, failed]. */
function localize_all_images(): array
{
    $done = $failed = 0;
    foreach (q("SELECT id, avatar_url FROM drivers WHERE avatar_url LIKE 'https://%'")->fetchAll() as $d) {
        if ($p = store_image_from_url($d['avatar_url'], 'drivers', 'd' . $d['id'])) {
            q('UPDATE drivers SET avatar_url = ? WHERE id = ?', [$p, $d['id']]);
            $done++;
        } else {
            $failed++;
        }
    }
    foreach (q("SELECT id, logo_url FROM communities WHERE logo_url LIKE 'https://%'")->fetchAll() as $c) {
        if ($p = store_image_from_url($c['logo_url'], 'logos', 'c' . $c['id'])) {
            q('UPDATE communities SET logo_url = ? WHERE id = ?', [$p, $c['id']]);
            $done++;
        } else {
            $failed++;
        }
    }
    return [$done, $failed];
}
