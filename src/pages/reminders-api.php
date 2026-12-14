<?php
// POST /reminders/api.php  (JSON) : sign up a rig for reserve repack reminders from My Rig.
// New address: saved unconfirmed, confirm email sent. A known address is never changed here: only its emailed link does that. Known, confirmed address: a one-time sign-in link is
// emailed that adds the rig when the owner presses the button, so nobody can change someone else's reminders.
require '/home/skymanuals/reminders/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false, 'msg' => 'POST only']);
// Only My Rig on this site posts here, as JSON (a form on another site can't send that content type without asking first).
if (!rm_same_origin() || stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) out(403, ['ok' => false, 'msg' => 'Please use My Rig on skymanuals.com.']);
$in = json_decode(file_get_contents('php://input', false, null, 0, 8192), true);
if (!is_array($in)) out(400, ['ok' => false, 'msg' => 'Bad request.']);
if (!empty($in['website'])) out(200, ['ok' => true, 'msg' => 'Check your email to confirm.']);  // honeypot

$name = rm_clean_text($in['name'] ?? '', 60);
$email = strtolower(trim((string)($in['email'] ?? '')));
$repack = (string)($in['repack'] ?? '');
$label = rm_clean_text($in['label'] ?? '', 40);
$parts = rm_parts_clean($in['parts'] ?? []);
if (!$parts) $parts = rm_parse_gear_text((string)($in['rig'] ?? ''));
if ($name === '') out(400, ['ok' => false, 'msg' => 'Please enter your first name.']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) out(400, ['ok' => false, 'msg' => 'Please enter a valid email address.']);
if (!rm_valid_date($repack)) out(400, ['ok' => false, 'msg' => 'Please enter the date of your last reserve repack (within the last two years).']);
if ($label === '') $label = 'My rig';
if (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '')) out(429, ['ok' => false, 'msg' => 'Too many sign-ups from here. Please try again in an hour.']);

$db = rm_db();
$st = $db->prepare('SELECT * FROM subs WHERE email = ?');
$st->execute([$email]);
$s = $st->fetch(PDO::FETCH_ASSOC);
$now = gmdate('c');

if ($s && $s['confirmed'] && !$s['unsubscribed']) {
    if (rm_mail_budget_ok($s)) { rm_send_manage_link($s, ['l' => $label, 'p' => $parts, 'd' => $repack]); rm_log($s['id'], 'add-rig link sent'); }
    out(200, ['ok' => true, 'msg' => "This email already has reminders. We emailed you a sign-in link (it works once, within 24 hours): open it to add \"$label\" (or update it if it's already there)."]);
}
if ($s) {   // never confirmed, or unsubscribed: change nothing here. The emailed confirm link carries the rig, added only after the owner presses the button.
    if (!rm_mail_budget_ok($s)) out(429, ['ok' => false, 'msg' => 'We already sent a few confirmation emails today. Please check your inbox and spam folder.']);
    if (!rm_send_confirm($s, ['l' => $label, 'p' => $parts, 'd' => $repack])) { rm_log($s['id'], 'confirm FAILED'); out(500, ['ok' => false, 'msg' => 'We could not send the email just now. Please try again later.']); }
    rm_log($s['id'], 'confirm sent (rig waits for the button)');
    out(200, ['ok' => true, 'msg' => 'Almost done! Check your email and tap the link to confirm your reminders.']);
} else {
    $db->prepare('INSERT INTO subs (email, name, repack, token, created) VALUES (?, ?, \'\', ?, ?)')
       ->execute([$email, $name, bin2hex(random_bytes(20)), $now]);
}
$st->execute([$email]);
$s = $st->fetch(PDO::FETCH_ASSOC);
if (rm_upsert_rig($s['id'], $label, $parts, $repack) === false) out(400, ['ok' => false, 'msg' => 'That is the most rigs we can track for one email.']);
if (!rm_mail_budget_ok($s)) out(429, ['ok' => false, 'msg' => 'We already sent a few confirmation emails today. Please check your inbox and spam folder.']);
if (!rm_send_confirm($s)) { rm_log($s['id'], 'confirm FAILED'); out(500, ['ok' => false, 'msg' => 'We could not send the email just now. Please try again later.']); }
rm_log($s['id'], 'confirm sent');
out(200, ['ok' => true, 'msg' => 'Almost done! Check your email and tap the link to confirm your reminders.']);
