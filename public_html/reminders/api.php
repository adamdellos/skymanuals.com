<?php define('RM_GEAR', '{"names":{"container":"Container","main":"Main canopy","reserve":"Reserve canopy","aad":"AAD","altimeter":"Altimeter"},"opts":{"container":[["aerodyne-icon","Aerodyne Icon"],["jump-shack-racer","Jump Shack Racer"],["mirage-g4","Mirage G4"],["mirage-g3","Mirage G3"],["peregrine-glide","Peregrine Glide"],["peregrine-falkyn","Peregrine Falkyn"],["rigging-innovations-curv","Rigging Innovations Curv"],["rigging-innovations-telesis-2","Rigging Innovations Telesis 2"],["sun-path-javelin-odyssey","Sun Path Javelin Odyssey"],["upt-vector-3-micron","UPT Vector 3 / Micron"],["velocity-infinity","Velocity Infinity"],["wings","Wings"]],"main":[["performance-designs-main","Performance Designs main"],["aerodyne-main-karma-pilot-and-others","Aerodyne main (Karma, Pilot and others)"]],"reserve":[["performance-designs-reserve-pd-reserve-optimum","Performance Designs reserve (PD Reserve, Optimum)"],["aerodyne-smart-reserve","Aerodyne Smart reserve"]],"aad":[["cypres-2","Cypres 2"],["cypres-2-expert-25","Cypres 2 Expert 25"],["mars-m2","MarS m2"],["mars-m2-multi","MarS m2 Multi"],["vigil-2","Vigil 2+"],["vigil-cuatro","Vigil Cuatro"],["vigil-2-multi","Vigil 2+ Multi"],["vigil-2-xtreme","Vigil 2+ Xtreme"]],"altimeter":[["alti-2-atlas","Alti-2 Atlas"],["alti-2-juno","Alti-2 Juno"],["alti-2-n3","Alti-2 N3"],["alti-2-neptune-2","Alti-2 Neptune 2"],["l-b-alfa","L&B Alfa"],["l-b-ares-ii","L&B Ares II"],["l-b-echo","L&B Echo"],["l-b-optima-i","L&B Optima I"],["l-b-optima-ii","L&B Optima II"],["l-b-protrack-i","L&B Protrack I"],["l-b-protrack-ii","L&B Protrack II"],["l-b-quattro","L&B Quattro"],["l-b-solo-i","L&B Solo I"],["l-b-solo-ii","L&B Solo II"],["l-b-viso-ii","L&B Viso II"],["parasport-altixl","Parasport AltiXL"],["parasport-aloxsl","Parasport AloXsl"],["parasport-altitron","Parasport Altitron"],["parasport-neoxs","Parasport NeoXs"]]}}'); ?>
<?php
// POST /reminders/api.php  (JSON) : sign up a rig for reserve repack reminders from My Rig.
// New address: saved unconfirmed, confirm email sent. Known, confirmed address: a private link is
// emailed that adds the rig when the owner presses the button, so nobody can change someone else's reminders.
require '/home/skymanuals/reminders/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false, 'msg' => 'POST only']);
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
    out(200, ['ok' => true, 'msg' => "This email already has reminders. We emailed you a private link: open it to add \"$label\" (or update it if it's already there)."]);
}
if ($s) {   // never confirmed, or unsubscribed: start fresh and ask to confirm again
    $db->prepare('UPDATE subs SET name = ?, confirmed = 0, unsubscribed = 0, updated = ? WHERE id = ?')->execute([$name, $now, $s['id']]);
    if ($s['unsubscribed']) $db->prepare('DELETE FROM rigs WHERE sub_id = ?')->execute([$s['id']]);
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
