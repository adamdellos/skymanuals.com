<?php
// POST /reminders/api.php  (JSON) : sign up for reserve repack reminders from My Rig.
// New address: saved unconfirmed, confirm email sent. Known address: a private "manage" link is
// emailed instead, so nobody can change someone else's reminders by typing their address.
require '/home/skymanuals/reminders/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false, 'msg' => 'POST only']);
$in = json_decode(file_get_contents('php://input', false, null, 0, 8192), true);
if (!is_array($in)) out(400, ['ok' => false, 'msg' => 'Bad request.']);
if (!empty($in['website'])) out(200, ['ok' => true, 'msg' => 'Check your email to confirm.']);  // honeypot

$name = trim(preg_replace('/\s+/', ' ', (string)($in['name'] ?? '')));
$email = strtolower(trim((string)($in['email'] ?? '')));
$repack = (string)($in['repack'] ?? '');
$rig = trim(preg_replace('/\s+/', ' ', (string)($in['rig'] ?? '')));
if ($name === '' || mb_strlen($name) > 60 || preg_match('/[<>\r\n]|https?:/i', $name)) out(400, ['ok' => false, 'msg' => 'Please enter your first name.']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) out(400, ['ok' => false, 'msg' => 'Please enter a valid email address.']);
if (!rm_valid_date($repack)) out(400, ['ok' => false, 'msg' => 'Please enter the date of your last reserve repack (within the last two years).']);
if (mb_strlen($rig) > 300 || preg_match('/[<>]/', $rig)) $rig = '';
if (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '')) out(429, ['ok' => false, 'msg' => 'Too many sign-ups from here. Please try again in an hour.']);

$db = rm_db();
$st = $db->prepare('SELECT * FROM subs WHERE email = ?');
$st->execute([$email]);
$s = $st->fetch(PDO::FETCH_ASSOC);
$now = gmdate('c');

if ($s && $s['confirmed'] && !$s['unsubscribed']) {
    if (rm_mail_budget_ok($s)) { rm_send_manage_link($s); rm_log($s['id'], 'manage link sent'); }
    out(200, ['ok' => true, 'msg' => "You're already signed up. We emailed you a private link to update your date or rig."]);
}
if ($s) {   // unconfirmed or previously unsubscribed: refresh details, ask to confirm again
    $db->prepare('UPDATE subs SET name = ?, rig = ?, repack = ?, confirmed = 0, unsubscribed = 0, sent = \'\', updated = ? WHERE id = ?')
       ->execute([$name, $rig, $repack, $now, $s['id']]);
} else {
    $db->prepare('INSERT INTO subs (email, name, rig, repack, token, created) VALUES (?, ?, ?, ?, ?, ?)')
       ->execute([$email, $name, $rig, $repack, bin2hex(random_bytes(20)), $now]);
}
$st->execute([$email]);
$s = $st->fetch(PDO::FETCH_ASSOC);
if (!rm_mail_budget_ok($s)) out(429, ['ok' => false, 'msg' => 'We already sent a few confirmation emails today. Please check your inbox and spam folder.']);
if (!rm_send_confirm($s)) { rm_log($s['id'], 'confirm FAILED'); out(500, ['ok' => false, 'msg' => 'We could not send the email just now. Please try again later.']); }
rm_log($s['id'], 'confirm sent');
out(200, ['ok' => true, 'msg' => 'Almost done! Check your email and tap the link to confirm your reminders.']);
