<?php
// /reminders/ moved to /myrig/. Old links (reminder emails, bookmarks) keep working: same query string, and a device
// that was signed in here stays signed in (its cookie only reached /reminders/; it now covers the whole site).
$q = (string)($_SERVER['QUERY_STRING'] ?? '');
$sid = (string)($_COOKIE['smrm'] ?? '');
if (preg_match('/^[a-f0-9]{40}$/', $sid)) {
    // the server still checks this session id and its 24-hour expiry on every request
    setcookie('smrm', $sid, ['expires' => time() + 24 * 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    setcookie('smrm', '', ['expires' => time() - 3600, 'path' => '/reminders/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Location: /myrig/' . ($q !== '' ? '?' . $q : ''), true, $_SERVER['REQUEST_METHOD'] === 'POST' ? 307 : 301);
