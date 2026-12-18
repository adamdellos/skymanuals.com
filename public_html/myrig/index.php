<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /myrig/ : a jumper's page (own rigs, riggers' records, reminders). Sign-in comes only from the session cookie; email links are
// one-time sign-in links (?k=), or unsubscribe-only (?t=...&a=unsub). See the top of this file.
// Links only show a button; changes happen on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/myrigger.php';
require '/home/skymanuals/reminders/gearlog.php';    // My gear: inventory, which rig each piece is in, jump counts, history   // loads riggers.php, locator.php and lib.php too; riggers' records are joined by email
const MR_UNC = '[{"id": "az-desert-skies-rigging", "business": "Desert Skies Rigging (Pin Check LLC)", "city": "Eloy", "state": "AZ", "dz": "Skydive Arizona (Eloy, AZ)", "lat": 32.80405, "lng": -111.58194, "services": ["reserve"], "note": "The \\"Pin Check Rigging Loft\\" on the Skydive Arizona field: reserve repacks and gear maintenance.", "phone": "", "website": "", "contact_url": "https://www.skydiveaz.com/facilities/", "source": "https://www.skydiveaz.com/facilities/", "checked": "2026-12-14"}, {"id": "az-western-parachute-service", "business": "Western Parachute Service", "city": "Phoenix area", "state": "AZ", "dz": "", "lat": 33.4484, "lng": -112.074, "services": ["reserve", "repair", "sales"], "note": "Parachute repacking and repair, custom sewing, new and used rigs. Sport, pilot bailout and military gear. No street address published; pin is approximate.", "phone": "602-617-4464", "website": "https://westernparachuteservice.com/", "contact_url": "", "source": "https://westernparachuteservice.com/", "checked": "2026-12-14"}, {"id": "az-rigger-please", "business": "Rigger Please LLC", "city": "Phoenix area", "state": "AZ", "dz": "", "lat": 33.4684, "lng": -112.074, "services": ["reserve", "inspect"], "note": "Reserve inspection and repack for sport and pilot rigs; repairs quoted per job. Contact through the website form. The site has not been updated in a while, so call ahead. No street address published; pin is approximate.", "phone": "", "website": "http://riggerpleasellc.com/", "contact_url": "http://riggerpleasellc.com/?page_id=12", "source": "http://riggerpleasellc.com/?page_id=18", "checked": "2026-12-14"}]';   // unclaimed rigging lofts (src/riggers-unclaimed.json), written by src/build.py, for "Add your rigger"
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // a sign-in or unsubscribe link can be in the address
// Changes come only from this site's own pages (the dev copy is a different origin, too).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !rm_same_origin(($_POST['List-Unsubscribe'] ?? '') === 'One-Click')) { http_response_code(403); header('Content-Type: text/plain'); exit('Please use the form on this page.'); }
$a = (string)($_GET['a'] ?? $_POST['a'] ?? '');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
// Who is signed in comes ONLY from this device's session cookie (24 hours from signing in, checked on the server).
// Links in emails never sign anyone in by themselves:
//   ?k=KEY  a sign-in link: works once, within RM_LINK_HOURS. Opening it shows a button; pressing it signs in.
//   ?t=TOKEN  an old-style or unsubscribe link: it can only turn emails off, or email a fresh sign-in link.
$k = (string)($_GET['k'] ?? $_POST['k'] ?? '');
// (a posted t only counts for unsubscribe and resend: a page from before this change still posts one in every form)
$old = (string)($_GET['t'] ?? (in_array($a, ['unsub', 'resend'], true) ? ($_POST['t'] ?? '') : ''));
$gate = '';   // when set, this page shows only this (a sign-in button, an old link, an unsubscribe)
$signinMsg = ''; $signinErr = '';
$hidden = function ($n, $v) { return '<input type="hidden" name="' . $n . '" value="' . rm_h($v) . '">'; };
// where a sign-in link takes you once you press the button
$after = function ($tok) use ($a) {
    $q = [];
    if ($a === 'repacked' && (int)($_POST['r'] ?? 0)) { $q['a'] = 'repacked'; $q['r'] = (int)$_POST['r']; }
    if (!empty($_POST['add']) && is_string($_POST['add'])) $q['add'] = $_POST['add'];
    $p = person_from($tok);
    $now = gmdate('c');
    if ($a === 'confirm' && $p && $p['s']) {
        $first = !$p['s']['confirmed'];
        rm_db()->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, confirmed_at = ? WHERE id = ?')->execute([$now, $p['s']['id']]);
        rm_log($p['s']['id'], 'confirmed');
        if ($first) { rm_send_welcome(rm_get_by_token($p['s']['token'])) ? rm_log($p['s']['id'], 'welcome sent') : rm_log($p['s']['id'], 'welcome FAILED'); }
        $q['ok'] = 'confirmed';
    }
    if ($a === 'yes' && $p && $p['via'] && $p['via']['email'] !== '') {
        rg_q('UPDATE rg_customers SET consent = 1, unsubscribed = 0, consent_at = ?, updated = ? WHERE id = ?', [$now, $now, $p['via']['id']]);
        rm_log(null, 'rigger customer ' . $p['via']['id'] . ' said yes');
        $q['ok'] = 'yes'; $q['cid'] = (int)$p['via']['id'];
    }
    if (($_POST['go'] ?? '') === 'my') {   // the dashboard sign-up link: signing in confirms the address
        if ($p && $p['s'] && !$p['s']['confirmed']) rm_db()->prepare('UPDATE subs SET confirmed = 1, confirmed_at = ? WHERE id = ?')->execute([$now, $p['s']['id']]);
        return '/my/';
    }
    return '/myrig/' . ($q ? '?' . http_build_query($q) : '') . (isset($q['r']) ? '#rig-' . $q['r'] : '');
};
$expired = function ($why, $k, $old) use ($hidden) {
    return '<h1>My Rig</h1><p class="callout rm-err">' . rm_h($why) . '</p>'
        . '<p>Sign-in links work once, within ' . RM_LINK_HOURS . ' hours. We can email a fresh one to the address this link was sent to.</p>'
        . '<form method="post" action="/myrig/">' . $hidden('a', 'resend') . ($k !== '' ? $hidden('k', $k) : '') . ($old !== '' ? $hidden('t', $old) : '')
        . '<button class="rm-btn ok">Email me a fresh sign-in link</button></form>'
        . '<p class="meta">Or <a href="/myrig/#signin">enter your email</a> to get one. Still stuck? <a href="/suggest/?topic=help&amp;from=/myrig/">Get help</a>.</p>';
};
// the signed-in person's token on this device, or ''
$t = rm_remembered();
if ($t === '' && isset($_COOKIE[RM_COOKIE])) rm_remember('');

if ($isPost && $a === 'signout') { rm_remember(''); header('Location: /myrig/?out=1', true, 303); exit; }
if ($isPost && $a === 'resend') {
    $row = rm_login_row($k);
    $tok = $row ? $row['token'] : (preg_match('/^[a-f0-9]{40}$/', $old) ? $old : '');
    $sent = $tok !== '' && rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 6, 3600, 'signin') && rm_send_fresh($tok);
    rm_log(null, 'fresh sign-in link ' . ($sent ? 'sent' : 'not sent'));
    if ($sent) $gate = '<h1>My Rig</h1><p class="callout">Done. Check your email (and spam folder) for a fresh sign-in link. It works once, within ' . RM_LINK_HOURS . ' hours.</p>';
    else $signinErr = 'We couldn\'t send a link from that one just now. Enter your email below and we\'ll send you a fresh one.';
} elseif ($isPost && $k !== '' && !isset($_POST['List-Unsubscribe'])) {   // (a mail app's one-click POST never signs in)
    $tok = rm_use_login($k);
    if ($tok !== '') { header('Location: ' . $after($tok), true, 303); exit; }
    $row = rm_login_row($k);
    if ($row && $row['token'] === $t) { header('Location: /myrig/', true, 303); exit; }   // already signed in here
    $gate = $expired($row && (int)$row['used'] ? 'That sign-in link was already used.' : 'That sign-in link has expired or doesn\'t work.', $k, '');
} elseif ($k !== '') {
    $row = rm_login_row($k);
    if ($row && $row['token'] === $t && !rm_login_ok($row)) { header('Location: /myrig/', true, 303); exit; }   // used here already, still signed in
    if (rm_login_ok($row) && ($pp = person_from($row['token']))) {
        $lbl = ['confirm' => 'Confirm my reminders', 'yes' => 'Yes, send me reminders', 'repacked' => 'Sign in and set my repack date'][$a] ?? (!empty($_GET['add']) ? 'Sign in to add this rig' : 'Sign me in');
        $nm = $pp['s'] ? $pp['s']['name'] : ($pp['via']['first'] ?? '');
        $gate = '<h1>' . ($a === 'confirm' ? 'Confirm your reminders' : ($a === 'yes' ? 'Repack reminders from your rigger' : 'Sign in')) . '</h1>'
            . '<p>Hi ' . rm_h($nm) . '. Press the button to ' . ($a === 'confirm' ? 'confirm your repack reminders and sign in' : ($a === 'yes' ? 'say yes to reminder emails and sign in' : 'sign in')) . ' on this device.</p>'
            . '<form method="post" action="/myrig/">' . $hidden('k', $k) . $hidden('a', $a) . ((int)($_GET['r'] ?? 0) ? $hidden('r', (int)$_GET['r']) : '')
            . (!empty($_GET['add']) && is_string($_GET['add']) ? $hidden('add', $_GET['add']) : '') . (($_GET['go'] ?? '') === 'my' ? $hidden('go', 'my') : '')
            . '<button class="rm-btn ok">' . rm_h($lbl) . '</button></form>'
            . '<p class="meta">This link works once, within ' . RM_LINK_HOURS . ' hours. Once you press the button, this device stays signed in for 24 hours. On a shared computer, log out when you\'re done.</p>';
    } else {
        $gate = $expired($row && (int)$row['used'] ? 'That sign-in link was already used.' : 'That sign-in link has expired or doesn\'t work.', $k, '');
    }
} elseif ($old !== '') {
    // An unsubscribe link (or an old private link from before sign-in links). It never signs in.
    $us = rm_get_by_token($old);
    $uc = $us ? null : rg_customer_by_token($old);
    $ur = $uc ? rg_rigger($uc['rigger_id']) : null;
    if ($a === 'unsub' && $isPost && ($us || $uc)) {
        if ($us) { rm_db()->prepare('UPDATE subs SET unsubscribed = 1, updated = ? WHERE id = ?')->execute([gmdate('c'), $us['id']]); rm_log($us['id'], 'unsubscribed'); }
        else { rg_q('UPDATE rg_customers SET unsubscribed = 1, updated = ? WHERE id = ?', [gmdate('c'), $uc['id']]); rm_log(null, 'rigger customer ' . $uc['id'] . ' unsubscribed'); }
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }   // one-click unsubscribe from mail apps (RFC 8058)
        $gate = '<h1>My Rig</h1><p class="callout">Done. ' . ($us ? 'Your repack reminder emails are off.' : 'You won\'t get reminder emails from ' . rm_h($ur ? rg_first_name($ur) : 'your rigger') . '. They still keep your repack dates.') . '</p>'
            . '<p class="meta">Changed your mind? <a href="/myrig/#signin">Sign in</a> to turn them back on.</p>';
    } elseif ($a === 'unsub' && ($us || $uc)) {
        $gate = '<h1>Stop reminder emails?</h1><p>' . ($us ? 'Stop your reserve repack reminder emails from SkyManuals.com?' : 'Stop reminder emails from ' . rm_h($ur ? $ur['name'] : 'your rigger') . '? They still keep your repack dates.') . '</p>'
            . '<form method="post" action="/myrig/">' . $hidden('t', $old) . $hidden('a', 'unsub') . '<button class="rm-btn stop">Yes, stop these emails</button></form>';
    } else {
        $gate = $expired('Links in older emails no longer sign you in. For your security, each sign-in link now works once, within ' . RM_LINK_HOURS . ' hours.', '', $us || $uc ? $old : '');
    }
}
if ($gate === '' && $isPost && $a === 'signin') {
    $em = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!empty($_POST['website'])) $signinMsg = 'Check your email.';
    elseif (!filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($em) > 120) $signinErr = 'Please enter a valid email address.';
    elseif (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 6, 3600, 'signin') || !rm_rate_ok($em, 3, 86400, 'signin-to')) $signinErr = 'We already sent a few of these. Please check your inbox and spam folder, or try again later.';
    else {
        $ok = rm_send_signin($em);
        rm_log(null, 'sign-in links ' . ($ok ? 'sent' : 'not sent (no match)'));
        // the same answer either way, so nobody can test which addresses are signed up
        $signinMsg = 'If that email has repack reminders or a rigger who keeps records for it, we just emailed you a sign-in link. It works once, within ' . RM_LINK_HOURS . ' hours. Check your inbox (and spam folder).';
    }
}
$rid = (int)($_GET['r'] ?? $_POST['r'] ?? 0);
$cid = (int)($_GET['cid'] ?? $_POST['cid'] ?? 0);

// person_from() and person_recs() live in riggers.php: the homepage's My Rig (/reminders/me.php, which stays put) uses them too.
function own_rig($s, $rid) {
    if (!$s) return null;
    foreach (rm_rigs($s['id']) as $r) if ((int)$r['id'] === $rid) return $r;
    return null;
}
// Put one of the jumper's own rigs on a data card in the portal of a rigger who already keeps their records, linked to it.
function give_rig($s, $r, $x) {
    rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, repack, created) VALUES (?,?,?,?,?,?)',
         [$x['c']['id'], $x['r']['id'], $r['label'], json_encode(rg_card_from_parts(rm_rig_parts($r))), $r['repack'], gmdate('c')]);
    $ng = (int)rg_db()->lastInsertId();
    rg_link_rig($s, $r, $ng);
    rg_check_moves(rg_rig_email(rg_row('SELECT * FROM rg_rigs WHERE id = ?', [$ng])));
    rm_log($s['id'], 'rig ' . $r['id'] . ' shared as rigger rig ' . $ng);
    return $ng;
}
// The rigger a jumper picked for a rig already keeps their records here: put the rig in that rigger's portal too.
function give_to_named($s, $rig_id, $nid, $recs) {
    $n = mr_q('SELECT * FROM mr_named WHERE id = ? AND sub_id = ?', [(int)$nid, (int)$s['id']])->fetch(PDO::FETCH_ASSOC);
    $r = own_rig($s, (int)$rig_id);
    if (!$n || !$r || rg_linked_rig($s, $r)) return false;
    [$st, , $src] = mr_status($n, []);
    if ($st !== 'portal' || !$src) return false;
    foreach ($recs as $x) if ((int)$x['r']['id'] === (int)$src['id'] && rg_customer_on($x['c']) && count($x['rigs']) < RG_MAX_RIGS_PER_CUSTOMER) { give_rig($s, $r, $x); return true; }
    return false;
}
// After the jumper names a rigger: with just one rig that has no rigger yet, it is theirs; with more, ask which.
function mr_after_add($s, $nid, $recs) {
    if (!$nid) return '';
    $rigs = rm_rigs($s['id']); $map = mr_rig_map($s['id']);
    $free = array_values(array_filter($rigs, function ($r) use ($map, $s) { return !isset($map[(int)$r['id']]) && !rg_linked_rig($s, $r); }));
    if (count($rigs) === 1 && count($free) === 1) { mr_rig_assign($s['id'], $free[0]['id'], $nid); give_to_named($s, $free[0]['id'], $nid, $recs); return ' We set them as the rigger for ' . $free[0]['label'] . '.'; }
    return count($rigs) > 1 ? ' Tick which of your rigs they pack, under My riggers.' : '';
}
function rec_of($recs, $cid) { foreach ($recs as $x) if ((int)$x['c']['id'] === $cid) return $x; return null; }
// A My Rig sign-up for someone who came in through a rigger's link (the link was emailed to them, so the address is theirs).
function ensure_sub($p) {
    if ($p['s']) return $p['s'];
    if ($p['email'] === '') return null;
    $now = gmdate('c');
    rm_db()->prepare('INSERT INTO subs (email, name, repack, token, confirmed, created, confirmed_at) VALUES (?, ?, \'\', ?, 1, ?, ?)')
        ->execute([$p['email'], $p['via']['first'] ?: 'there', bin2hex(random_bytes(20)), $now, $now]);
    return rg_sub_by_email($p['email']);
}

$p = $gate === '' ? person_from($t) : null;
if (!$p && $t !== '' && $gate === '') { rm_remember(''); $t = ''; }
$s = $p ? $p['s'] : null;
if ($gate !== '') { $view = $gate; goto page_done; }   // a link page: nothing below runs
if ($p && $isPost && $a === 'signout_all') { rm_sign_out_everywhere($p); header('Location: /myrig/?out=all', true, 303); exit; }
$msg = ''; $err = ''; $view = '';
if (($_GET['ok'] ?? '') === 'confirmed') $msg = "You're signed in and all set. We'll email you 30 days, 7 days and 1 day before each repack is due.";
if (($_GET['ok'] ?? '') === 'yes') $msg = "You're signed in and all set. Your rigger will remind you 30 days, 7 days and 1 day before each reserve repack is due.";
$db = rm_db();

// Data card photos: one shared set per rig, seen by the jumper and the rigger who keeps it.
// A rigger record the person can see, by id, as [record, rig], or null.
function rec_rig($recs, $gid) {
    foreach ($recs as $x) foreach ($x['rigs'] as $g) if ((int)$g['id'] === (int)$gid) return [$x, $g];
    return null;
}
function photo_mine($p, $ph) {
    if (!$p || !$ph) return false;
    if ($ph['rg_rig_id'] > 0 && rec_rig(person_recs($p), $ph['rg_rig_id'])) return true;
    $r = $ph['rig_id'] > 0 && $p['s'] ? own_rig($p['s'], (int)$ph['rig_id']) : null;
    return $r && strcmp((string)$ph['created'], (string)$r['created']) >= 0;   // a photo older than the rig belonged to an earlier rig with that number
}
// a calendar file for a repack due date (nothing personal: just the date and rig name in the link)
if (isset($_GET['ics'])) {
    $d = (string)($_GET['d'] ?? '');
    if (!rm_valid_date($d)) { http_response_code(404); exit; }
    $due = rm_due($d); $end = (clone $due)->modify('+1 day');
    $l = trim(preg_replace('/[^\p{L}\p{N} .,\'&()\/-]/u', '', mb_substr((string)($_GET['l'] ?? ''), 0, 40)));
    $ics = implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SkyManuals.com//My Rig//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'BEGIN:VEVENT', 'UID:repack-' . $due->format('Ymd') . '-' . substr(sha1($l), 0, 8) . '@skymanuals.com', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART;VALUE=DATE:' . $due->format('Ymd'), 'DTEND;VALUE=DATE:' . $end->format('Ymd'),
        'SUMMARY:Reserve repack due' . ($l !== '' ? ': ' . str_replace([',', ';'], ['\\,', '\\;'], $l) : ''),
        'DESCRIPTION:Your reserve repack is due today (180 days since ' . $d . '). Book your rigger. https://www.skymanuals.com/myrig/',
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:Reserve repack due in 2 weeks', 'TRIGGER:-P14D', 'END:VALARM',
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:Reserve repack due tomorrow', 'TRIGGER:-P1D', 'END:VALARM',
        'END:VEVENT', 'END:VCALENDAR']) . "\r\n";
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="reserve-repack.ics"');
    echo $ics; exit;
}
if (isset($_GET['photo'])) {
    $ph = rg_photo((int)$_GET['photo']);
    if (photo_mine($p, $ph)) rg_photo_send($ph);
    http_response_code(404); exit;
}
if (!$p && $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $signinErr = 'That photo was too big to upload. Please go back and try a smaller one.';

// a rig waiting to be added (from the "add this rig" email)
$add = null;
if (!empty($_GET['add'])) {
    $j = json_decode(base64_decode(strtr($_GET['add'], '-_', '+/')), true);
    if (is_array($j)) $add = ['l' => rm_clean_text($j['l'] ?? '', 40), 'p' => rm_parts_clean($j['p'] ?? []), 'd' => rm_valid_date($j['d'] ?? '') ? $j['d'] : ''];
}

if ($p && $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $err = 'That photo was too big to upload. Please try a smaller one.';
if ($p && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $now = gmdate('c');
    $recs = person_recs($p);
    // one-click unsubscribe from mail apps (RFC 8058) posts List-Unsubscribe=One-Click
    if ($s && ($a === 'unsub' || isset($_POST['List-Unsubscribe']))) {
        $db->prepare('UPDATE subs SET unsubscribed = 1, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
        rm_log($s['id'], 'unsubscribed');
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }
        $msg = "Done. Your My Rig reminders are off. We won't email you about the rigs you look after yourself.";
    } elseif ($s && $a === 'confirm') {
        $first = !$s['confirmed'];
        $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, confirmed_at = ? WHERE id = ?')->execute([$now, $s['id']]);
        rm_log($s['id'], 'confirmed');
        if ($first) { rm_send_welcome(rm_get_by_token($s['token'])) ? rm_log($s['id'], 'welcome sent') : rm_log($s['id'], 'welcome FAILED'); }
        $msg = "You're all set. We'll email you 30 days, 7 days and 1 day before each repack is due. Bookmark skymanuals.com/myrig/ and sign in there any time to add rigs or update dates.";
    } elseif ($s && $a === 'name') {
        $name = rm_clean_text($_POST['name'] ?? '', 60);
        if ($name !== '') { $db->prepare('UPDATE subs SET name = ?, updated = ? WHERE id = ?')->execute([$name, $now, $s['id']]); $msg = 'Saved.'; }
        else $err = 'Please enter your first name.';
    } elseif ($a === 'repacked' || $a === 'date') {
        $r = own_rig($s, $rid);
        $d = (string)($_POST['repack'] ?? '');
        $lk = $r ? rg_linked_rig($s, $r) : null;
        if (!$r) $err = 'That rig is no longer on your list.';
        elseif ($lk) { $err = rg_first_name($lk['r']) . ' keeps the repack date for ' . $r['label'] . ': it updates here when they log a repack. Repacked by someone else? Use "Moved this rig to another rigger?" under ' . rg_first_name($lk['r']) . ' below.'; $a = ''; }
        elseif (!rm_valid_date($d)) $err = 'Please pick a real date, today or within the last two years.';
        else {
            $db->prepare('UPDATE rigs SET repack = ?, sent = \'\', updated = ? WHERE id = ?')->execute([$d, $now, $r['id']]);
            $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
            rm_log($s['id'], 'rig ' . $r['id'] . ' repack ' . $d);
            $msg = 'Saved. ' . $r['label'] . ' is now due by ' . rm_fmt(rm_due($d)) . '.';
            $a = '';
        }
    } elseif ($a === 'rename') {
        $r = own_rig($s, $rid);
        $l = rm_clean_text($_POST['label'] ?? '', 40);
        if ($r && $l !== '') {
            $db->prepare('UPDATE rigs SET label = ? WHERE id = ?')->execute([$l, $r['id']]);
            $lk = rg_linked_rig($s, $r);
            $new = rm_parts_clean($_POST['parts'] ?? []);
            $changes = [];
            if ($lk) {   // linked: one shared data card. Only the fields they changed go onto it, and the rigger is told.
                rg_sync_card($lk['g']['id']);
                $changes = rg_apply_jumper_parts($lk['g'], rm_rig_parts(own_rig($s, $r['id'])), $new);
                $new = rg_parts_from_card(rg_card(rg_row('SELECT * FROM rg_rigs WHERE id = ?', [$lk['g']['id']])), $new);
            }
            rm_save_parts($r['id'], $new);
            $msg = 'Saved ' . $l . '.' . ($changes ? ' ' . rg_first_name($lk['r']) . '\'s data card shows the same change, and we emailed them what changed.' : '');
        }
        else $err = 'Please give the rig a name.';
    } elseif ($a === 'link') {
        $r = own_rig($s, $rid);
        if (!$r) $err = 'That rig is no longer on your list.';
        elseif (!rg_link_rig($s, $r, (int)($_POST['g'] ?? 0))) $err = 'That rigger record is no longer available.';
        else { rm_log($s['id'], 'rig ' . $r['id'] . ' link ' . (int)($_POST['g'] ?? 0)); $msg = (int)($_POST['g'] ?? 0) ? 'Linked. ' . $r['label'] . ' now follows your rigger\'s repack dates.' : 'Unlinked ' . $r['label'] . '.'; }
    } elseif ($a === 'link_to') {
        // from a rigger's card: "this is my rig" joins it to one of the jumper's own rigs, so there is one shared card, not two
        $r = own_rig($s, $rid);
        $x = rec_of($recs, $cid);
        $gid = (int)($_POST['g'] ?? 0);
        $g = null;
        if ($x) foreach ($x['rigs'] as $gg) if ((int)$gg['id'] === $gid) $g = $gg;
        if (!$r || !$g) $err = 'That rig or rigger record is no longer on your list.';
        elseif (rg_linked_rig($s, $r)) $err = $r['label'] . ' is already linked to a rigger\'s record.';
        elseif (rg_q('SELECT COUNT(*) FROM rigs WHERE sub_id = ? AND rg_rig_id = ?', [$s['id'], $gid])->fetchColumn()) $err = 'That record is already linked to another of your rigs.';
        elseif (!rg_link_rig($s, $r, $gid)) $err = 'That rigger record is no longer available.';
        else {
            rm_log($s['id'], 'rig ' . $r['id'] . ' link ' . $gid . ' (from the rigger card)');
            $msg = 'Linked. ' . $r['label'] . ' and ' . rg_first_name($x['r']) . '\'s "' . $g['label'] . '" are now one shared data card: edit it under your rigs, and a repack they log updates it.';
        }
    } elseif ($a === 'rg_give') {
        // the jumper hands one of their own rigs to a rigger: a data card in that rigger's portal, linked to this rig
        $r = own_rig($s, $rid);
        $x = rec_of($recs, $cid);
        if (!$r || !$x) $err = 'That rig or rigger is no longer on your list.';
        elseif (rg_linked_rig($s, $r)) $err = 'That rig is already linked to a rigger\'s record.';
        elseif (count($x['rigs']) >= RG_MAX_RIGS_PER_CUSTOMER) $err = 'That rigger already keeps the most rigs we allow for one person.';
        else { give_rig($s, $r, $x); $msg = $r['label'] . ' is now in ' . rg_first_name($x['r']) . '\'s portal with your gear and repack date. Their reminders and pack log take it from here, and you get one email, not two.'; }
    } elseif ($a === 'photo_add') {
        $gid = (int)($_POST['g'] ?? 0);
        $r = $rid ? own_rig($s, $rid) : null;
        $lk = $r ? rg_linked_rig($s, $r) : null;
        $xg = $gid ? rec_rig($recs, $gid) : null;
        if (!$r && !$xg) $err = 'That rig is no longer on your list.';
        else {
            $err = rg_photo_add($_FILES['photo'] ?? null, $xg ? $gid : ($lk ? (int)$lk['g']['id'] : 0), $r ? $r['id'] : 0, 'jumper', $s ? $s['name'] : $p['via']['first']);
            if ($err === '') { $msg = 'Photo added.' . ($xg || $lk ? ' Your rigger sees it too.' : ''); rm_log($s ? $s['id'] : null, 'data card photo added'); }
        }
    } elseif ($a === 'photo_del') {
        $ph = rg_photo((int)($_POST['phid'] ?? 0));
        if ($ph && $ph['by_who'] === 'jumper' && photo_mine($p, $ph)) { rg_photo_del($ph); $msg = 'Photo removed.'; }
    } elseif ($a === 'remove') {
        $r = own_rig($s, $rid);
        if ($r) { rg_photos_drop(0, $r['id']); gl_rig_removed($s['id'], $r['id'], $r['label']); $db->prepare('DELETE FROM rigs WHERE id = ?')->execute([$r['id']]); rm_log($s['id'], 'rig ' . $r['id'] . ' removed'); $msg = 'Removed ' . $r['label'] . '.'; }
    } elseif ($a === 'add') {
        $l = rm_clean_text($_POST['label'] ?? '', 40);
        $g = rm_parts_clean($_POST['parts'] ?? []);
        $d = (string)($_POST['repack'] ?? '');
        if ($l === '') $err = 'Please give the rig a name, for example "Sport rig" or "Wingsuit rig".';
        elseif (!rm_valid_date($d)) $err = 'Please pick the last repack date, today or within the last two years.';
        elseif (!($s = ensure_sub($p))) $err = 'Your rigger has no email address for you yet, so we can\'t keep your own rigs. Ask them to add it.';
        elseif (rm_upsert_rig($s['id'], $l, $g, $d) === false) $err = 'That is the most rigs we can track for one email.';
        else {
            $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
            rm_log($s['id'], 'rig added');
            $msg = 'Saved ' . $l . '. It is due by ' . rm_fmt(rm_due($d)) . '.';
            $add = null;
        }
    } elseif ($a === 'rg_yes' || $a === 'rg_stop') {
        $x = rec_of($recs, $cid);
        if (!$x) $err = 'That rigger record is no longer available.';
        elseif ($x['c']['email'] === '') $err = 'Your rigger has no email address for you yet.';
        else {
            if ($a === 'rg_yes') rg_q('UPDATE rg_customers SET consent = 1, unsubscribed = 0, consent_at = ?, updated = ? WHERE id = ?', [$now, $now, $cid]);
            else rg_q('UPDATE rg_customers SET unsubscribed = 1, updated = ? WHERE id = ?', [$now, $cid]);
            rm_log(null, 'rigger customer ' . $cid . ($a === 'rg_yes' ? ' said yes' : ' unsubscribed'));
            $msg = $a === 'rg_yes' ? "You're all set. " . rg_first_name($x['r']) . " will remind you 30 days, 7 days and 1 day before each reserve repack is due."
                                    : "Done. You won't get reminder emails from " . rg_first_name($x['r']) . ". They still keep your repack dates.";
            $a = '';
        }
    } elseif ($a === 'rg_share' || $a === 'rg_unshare') {
        $x = rec_of($recs, $cid);
        if (!$x) $err = 'That rigger record is no longer available.';
        else {
            rg_q('UPDATE rg_customers SET share_history = ?, updated = ? WHERE id = ?', [$a === 'rg_share' ? 1 : 0, $now, $cid]);
            rm_log(null, 'rigger customer ' . $cid . ($a === 'rg_share' ? ' shared history' : ' stopped sharing history'));
            $msg = $a === 'rg_share' ? rg_first_name($x['r']) . ' can now see every rigger\'s pack log entries for your rigs that share a container serial number.' : rg_first_name($x['r']) . ' now sees only their own entries.';
        }
    } elseif ($a === 'rg_moved' || $a === 'rg_back') {
        $x = rec_of($recs, $cid);
        $g = null;
        if ($x) foreach ($x['rigs'] as $gg) if ((int)$gg['id'] === (int)($_POST['g'] ?? 0)) $g = $gg;
        if (!$g) $err = 'That rigger record is no longer available.';
        else {
            rg_q('UPDATE rg_rigs SET moved_at = ? WHERE id = ?', [$a === 'rg_moved' ? $now : '', $g['id']]);
            rg_check_moves(rg_rig_email($g));
            rm_log(null, 'rigger rig ' . $g['id'] . ($a === 'rg_moved' ? ' moved' : ' back'));
            $msg = $a === 'rg_moved' ? 'Got it. ' . rg_first_name($x['r']) . '\'s reminders for ' . $g['label'] . ' are paused, and we let them know (not who packs it now).' : rg_first_name($x['r']) . '\'s reminders for ' . $g['label'] . ' are back on.';
        }
    } elseif ($a === 'rg_track') {
        $x = rec_of($recs, $cid);
        $g = null;
        if ($x) foreach ($x['rigs'] as $gg) if ((int)$gg['id'] === (int)($_POST['g'] ?? 0)) $g = $gg;
        if (!$g) $err = 'That rigger record is no longer available.';
        elseif (!rm_valid_date($g['repack'])) $err = 'Your rigger has no recent repack date for this rig yet.';
        elseif (!($s = ensure_sub($p))) $err = 'Your rigger has no email address for you yet, so we can\'t keep your own rigs. Ask them to add it.';
        elseif (($nr = rm_upsert_rig($s['id'], $g['label'], [], $g['repack'])) === false) $err = 'That is the most rigs we can track for one email.';
        else {
            rg_link_rig($s, own_rig($s, $nr), (int)$g['id']);
            rm_log($s['id'], 'rig ' . $nr . ' added from rigger rig ' . $g['id']);
            $msg = 'Added ' . $g['label'] . ' to your rigs. Add your gear to it below; a repack ' . rg_first_name($x['r']) . ' logs keeps updating it.';
        }
    } elseif (in_array($a, ['gl_add', 'gl_move', 'gl_jumps', 'gl_count', 'gl_edit', 'gl_retire', 'gl_back'], true)) {   // My gear
        $gid = (int)($_POST['gid'] ?? 0);
        $fields = function () {
            return ['name' => rm_clean_text($_POST['name'] ?? '', 60), 'serial' => rm_clean_text($_POST['serial'] ?? '', 40),
                    'dom' => rm_clean_text($_POST['dom'] ?? '', 20), 'notes' => rm_clean_text($_POST['notes'] ?? '', 200)];
        };
        if (!$s) $err = 'Please sign in first.';
        elseif ($a === 'gl_add') {
            $f = $fields() + ['kind' => (string)($_POST['kind'] ?? ''), 'jumps' => max(0, min(100000, (int)($_POST['jumps'] ?? 0))), 'rig_id' => (int)($_POST['gr'] ?? 0)];
            if (!isset(GL_KINDS[$f['kind']])) $err = 'Pick what kind of gear it is.';
            elseif ($f['name'] === '') $err = 'Give it a name, like "Sabre3 170 (blue)".';
            elseif (!gl_own_rig($s['id'], $f['rig_id'])) $err = 'That rig is no longer on your list.';
            elseif (!gl_add($s['id'], $f)) $err = 'That is the most gear we keep for one person. Retire something first.';
            else { $msg = 'Added ' . $f['name'] . ' to your gear.'; rm_log($s['id'], 'gear added'); }
        } elseif ($a === 'gl_move') {
            $msg = gl_move($s['id'], $gid, (int)($_POST['gr'] ?? 0)) ? 'Moved. The change is in your gear history.' : 'Nothing to change.';
        } elseif ($a === 'gl_jumps') {
            $n = (int)($_POST['n'] ?? 0); $day = gl_date($_POST['day'] ?? '') ?: gmdate('Y-m-d');
            if ($n < 1 || $n > GL_MAX_JUMPS_AT_ONCE) $err = 'Enter between 1 and ' . GL_MAX_JUMPS_AT_ONCE . ' jumps.';
            else {
                $done = gl_jumps($s['id'], $rid, $n, $day, rm_clean_text($_POST['note'] ?? '', 60));
                $msg = $done ? 'Logged ' . $n . ' jump' . ($n === 1 ? '' : 's') . ': ' . implode(', ', array_map(function ($i) { return $i['name'] . ' now ' . $i['jumps']; }, $done)) . '.'
                             : 'Put a main, AAD or container from My gear in this rig first, so the jumps have something to count on.';
            }
        } elseif ($a === 'gl_count') {
            $msg = gl_set_count($s['id'], $gid, (int)($_POST['count'] ?? -1)) ? 'Count corrected.' : 'Nothing to change.';
        } elseif ($a === 'gl_edit') {
            $f = $fields();
            if ($f['name'] === '') $err = 'Give it a name.';
            else $msg = gl_edit($s['id'], $gid, $f) ? 'Saved.' : 'That gear is no longer on your list.';
        } else {
            $msg = gl_retire($s['id'], $gid, $a === 'gl_back') ? ($a === 'gl_back' ? 'Back in your gear.' : 'Retired. It stays in your gear history.') : 'Nothing to change.';
        }
    } elseif ($a === 'mr_rigs') {   // which of my rigs this rigger packs (ticked = theirs; unticking a rig only clears it if it was theirs)
        $nid = (int)($_POST['nid'] ?? 0);
        $tick = array_map('intval', (array)($_POST['rig'] ?? []));
        if (!$s || !mr_q('SELECT id FROM mr_named WHERE id = ? AND sub_id = ?', [$nid, $s['id']])->fetchColumn()) $err = 'That rigger is no longer on your list.';
        else {
            $map = mr_rig_map($s['id']); $gave = 0;
            foreach (rm_rigs($s['id']) as $r) {
                $rid2 = (int)$r['id']; $mine = isset($map[$rid2]) && (int)$map[$rid2]['nid'] === $nid;
                if (in_array($rid2, $tick, true) && !$mine) { mr_rig_assign($s['id'], $rid2, $nid); if (give_to_named($s, $rid2, $nid, $recs)) $gave++; }
                elseif (!in_array($rid2, $tick, true) && $mine) mr_rig_assign($s['id'], $rid2, 0);
            }
            rm_log($s['id'], 'rigs per rigger saved');
            $msg = 'Saved which rigs they pack.' . ($gave ? ' ' . $gave . ' rig' . ($gave === 1 ? ' is' : 's are') . ' now in their rigger portal too.' : '');
        }
    } elseif ($a === 'mr_assign') {   // the rigger for one rig, from the rig's own card
        $r = own_rig($s, $rid); $nid = (int)($_POST['nid'] ?? 0);
        if (!$r || !mr_rig_assign($s['id'], $rid, $nid)) $err = 'That rig or rigger is no longer on your list.';
        else { $msg = $nid ? 'Saved your rigger for ' . $r['label'] . '.' . (give_to_named($s, $rid, $nid, $recs) ? ' It is now in their rigger portal too.' : '') : 'Cleared the rigger for ' . $r['label'] . '.'; rm_log($s['id'], 'rig ' . $rid . ' rigger set'); }
    } elseif ($a === 'mr_pick' || $a === 'mr_invite' || $a === 'mr_remove') {   // "My rigger": name who packs your reserve
        $unc = json_decode(MR_UNC, true) ?: [];
        if (!($s = ensure_sub($p))) $err = 'We need an email address for you first.';
        elseif ($a === 'mr_remove') { mr_remove($s['id'], (int)($_POST['nid'] ?? 0)); $msg = 'Removed from your riggers.'; }
        elseif (mr_count($s['id']) >= MR_MAX_PER_JUMPER) $err = 'That is the most riggers we keep for one person. Remove one first.';
        elseif ($a === 'mr_pick') {
            $kind = (string)($_POST['kind'] ?? ''); $ref = (string)($_POST['ref'] ?? '');
            $f = in_array($kind, ['portal', 'listing', 'unclaimed'], true) && preg_match('/^[a-z0-9-]{1,80}$/', $ref) ? mr_lookup($kind, $ref, $unc) : null;
            if (!$f) $err = 'That rigger is no longer listed. Search again, or invite them below.';
            else {
                mr_add($s['id'], $kind, $ref, $f); rm_log($s['id'], "named rigger ($kind)");
                $msg = 'Saved: ' . $f['name'] . ' is your rigger.' . ($kind === 'portal' ? ' They can now add you to their customers.' : '') . mr_after_add($s, mr_named_id($s['id'], $kind, $ref), $recs);
            }
        } else {
            $nm = rm_clean_text($_POST['rname'] ?? '', 60);
            $em = rg_email($_POST['remail'] ?? '');
            $loft = rm_clean_text($_POST['rloft'] ?? '', 80);
            $me = rm_clean_text($_POST['myname'] ?? '', 60);
            if (!empty($_POST['website'])) $msg = 'Saved.';   // a bot filled the hidden field
            elseif ($nm === '') $err = 'Please enter your rigger\'s name.';
            elseif ($em === '') $err = 'Please enter your rigger\'s email address, so we can invite them.';
            elseif ($em === rg_norm_email($s['email'])) $err = 'That is your own email address. Please enter your rigger\'s.';
            elseif ($me === '') $err = 'Please enter your name, so your rigger knows who named them.';
            elseif (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 6, 3600, 'mr-ip')) $err = 'Too many from here in the last hour. Please try again later.';
            else {
                if ($s['name'] === '' || $s['name'] === 'there') { $db->prepare('UPDATE subs SET name = ?, updated = ? WHERE id = ?')->execute([$me, $now, $s['id']]); }
                [$iid, $how] = mr_invite($s, $em, $nm, $loft, $me);
                mr_add($s['id'], 'invite', $iid, ['name' => $nm, 'loft' => $loft, 'city' => '']);
                rm_log($s['id'], 'named rigger by email: ' . $how);
                $msg = ($how === 'sent' ? 'Saved, and we emailed ' . $nm . ' a free invitation to join. Nothing is set up for them unless they choose to sign up.'
                     : 'Saved to your riggers. We did not send an email this time' . ($how === 'cap' ? ' (we send only a few invitations a day; try again tomorrow if you like).' : '.'))
                     . mr_after_add($s, mr_named_id($s['id'], 'invite', $iid), $recs);
            }
        }
    }
    $p = person_from($t);
    $s = $p ? $p['s'] : null;
}

if (!$p) {
    $view = '<h1>My Rig</h1>'
        . ($signinMsg ? '<p class="callout">' . rm_h($signinMsg) . ' No email after a few minutes? <a href="/suggest/?topic=help&amp;from=/myrig/">Get help</a>.</p>' : '') . ($signinErr ? '<p class="callout rm-err">' . rm_h($signinErr) . ' <a href="/suggest/?topic=help&amp;from=/myrig/">Get help</a>.</p>' : '')
        . (isset($_GET['out']) ? '<p class="callout">' . ($_GET['out'] === 'all' ? 'Signed out everywhere. Every device that was signed in, and every sign-in link not used yet, no longer works.' : 'Signed out on this device.') . '</p>' : '')
        . '<p>Your reserve repack dates and reminders, your gear with its manuals and service bulletins, and your riggers, all in one place.</p>'
        . '<div class="rm-rig" id="signin"><h2>Already signed up? Sign in</h2><p>Enter the email you use for repack reminders, or the one your rigger has. We\'ll email you a sign-in link that opens your rigs: your own reminders and every rigger who keeps your repack records.</p>'
        . '<form method="post" action="/myrig/"><input type="hidden" name="a" value="signin">'
        . '<label>Email <input type="email" name="email" maxlength="120" autocomplete="email" required></label>'
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">Email me a sign-in link</button></form>'
        . '<p class="meta">No password. The link works once, within ' . RM_LINK_HOURS . ' hours. Press its button and that device stays signed in for 24 hours.</p></div>'
        . '<p><b>New here?</b> Pick your gear and repack date below. You\'ll see your manuals, the service bulletins that mention your gear, and when your repack is due. Nothing leaves this device until you choose "Send me reminders".</p>';
} else {
    $hid = '';   // forms carry no link or token: the session cookie says who you are
    $act = function ($x, $r = 0, $c = 0) use ($hid) { return '<form method="post" action="/myrig/">' . $hid . '<input type="hidden" name="a" value="' . $x . '">' . ($r ? '<input type="hidden" name="r" value="' . (int)$r . '">' : '') . ($c ? '<input type="hidden" name="cid" value="' . (int)$c . '">' : ''); };
    if ($s) mr_link_pending($s);   // a rigger added you and you said yes: their data cards now follow the rigs you gave them
    $rigs = $s ? rm_rigs($s['id']) : [];
    $today = gmdate('Y-m-d');
    $namedAll = $s ? mr_named($s['id']) : [];
    $rigMap = $s ? mr_rig_map($s['id']) : [];
    $nameOf = []; foreach ($namedAll as $n) $nameOf[(int)$n['id']] = $n['name'];
    // ---- My gear: what is in each rig, jump counts, swaps ----
    $gearAll = $s ? gl_items($s['id']) : [];
    $rigLabel = []; foreach ($rigs as $r0) $rigLabel[(int)$r0['id']] = $r0['label'];
    $gName = function ($i) { return rm_h($i['name']) . ' <span class="meta">(' . rm_h(strtolower(GL_KINDS[$i['kind']] ?? $i['kind'])) . ')</span>'; };
    $rigGear = function ($r) use ($act, $gearAll, $rigLabel, $gName, $today) {
        $in = array_values(array_filter($gearAll, function ($i) use ($r) { return (int)$i['rig_id'] === (int)$r['id']; }));
        $h = '<h4>Jumps and gear in this rig</h4>';
        if ($in) {
            $h .= '<table class="rg-log gl-in"><tr><th>Gear</th><th>Jumps</th></tr>';
            foreach ($in as $i) $h .= '<tr><td>' . $gName($i) . '</td><td>' . (in_array($i['kind'], GL_COUNTS, true) ? '<b>' . number_format((int)$i['jumps']) . '</b>' : '<span class="meta">&ndash;</span>') . '</td></tr>';
            $h .= '</table>';
            if (array_filter($in, function ($i) { return in_array($i['kind'], GL_COUNTS, true); }))
                $h .= $act('gl_jumps', $r['id']) . '<div class="gl-row"><label>Jumps made <input type="number" name="n" value="1" min="1" max="' . GL_MAX_JUMPS_AT_ONCE . '" inputmode="numeric" required></label>'
                    . '<label>On <input type="date" name="day" value="' . $today . '" max="' . $today . '"></label>'
                    . '<label>Note <span class="meta">(optional)</span> <input type="text" name="note" maxlength="60" placeholder="Boogie, demo at..."></label></div>'
                    . '<button class="rm-btn ok">Log jumps</button></form><p class="meta">Adds them to the main, AAD and container in this rig.</p>';
        } else $h .= '<p class="meta">No gear from <a href="#my-gear">My gear</a> in this rig yet. Add your main and AAD there to count jumps on them.</p>';
        $opts = '';
        foreach ($gearAll as $i) if ((int)$i['rig_id'] !== (int)$r['id']) $opts .= '<option value="' . (int)$i['id'] . '">' . rm_h($i['name'] . ' (' . strtolower(GL_KINDS[$i['kind']] ?? '') . ', ' . ($i['rig_id'] ? 'in ' . ($rigLabel[(int)$i['rig_id']] ?? 'another rig') : 'spare') . ')') . '</option>';
        if ($opts !== '') $h .= $act('gl_move') . '<input type="hidden" name="gr" value="' . (int)$r['id'] . '"><label class="mr-who">Swap in gear <select name="gid">' . $opts . '</select></label> <button class="rm-btn ghost">Put in this rig</button></form>';
        return $h;
    };
    // the rigger line on each of your own rigs: who packs it, and a picker
    $rigRigger = function ($r) use ($act, $namedAll, $rigMap, $nameOf) {
        $cur = isset($rigMap[(int)$r['id']]) ? (int)$rigMap[(int)$r['id']]['nid'] : 0;
        if (!$namedAll) return '<p class="meta">Rigger: not set. <a href="#my-riggers">Add your rigger</a> to say who packs this one.</p>';
        $o = '<option value="0">Not set</option>';
        foreach ($namedAll as $n) $o .= '<option value="' . (int)$n['id'] . '"' . ($cur === (int)$n['id'] ? ' selected' : '') . '>' . rm_h($n['name']) . '</option>';
        return $act('mr_assign', $r['id']) . '<label class="mr-who">Rigger for this rig <select name="nid">' . $o . '</select></label> <button class="rm-btn ghost">Save</button></form>';
    };
    // photo thumbnails and the upload form for one rig: $r = own rig id, $g = rigger rig id
    $photoBox = function ($photos, $r, $g, $cid, $who) use ($act, $hid) {
        $grid = rg_photo_grid($photos, function ($i) { return '/myrig/?photo=' . $i; }, function ($ph) use ($act, $r, $cid) {
            return $ph['by_who'] === 'jumper' ? $act('photo_del', $r, $cid) . '<input type="hidden" name="phid" value="' . (int)$ph['id'] . '"><button class="rg-link">Remove</button></form>' : ''; });
        $up = count($photos) < RG_PHOTO_MAX ? str_replace('<form method="post"', '<form method="post" enctype="multipart/form-data"', $act('photo_add', $r, $cid))
            . ($g ? '<input type="hidden" name="g" value="' . (int)$g . '">' : '') . '<label>Add a photo of the data card <input type="file" name="photo" accept="image/*" data-shrink required></label><button class="rm-btn">Upload photo</button></form>' : '';
        return '<details' . ($photos ? ' open' : '') . '><summary>Data card photos (' . count($photos) . ')</summary>' . $grid . $up
            . '<p class="meta">' . ($who !== '' ? rm_h($who) . ' sees these photos too. ' : 'Only you see these. Link this rig to your rigger\'s record to share them. ') . 'Photos you add, you can remove.</p></details>';
    };
    // manuals and service bulletins for one rig's gear. Only mandatory bulletins from the last 12 months are
    // flagged in red: an old one was almost always done at a repack long ago, and a red flag that never goes
    // away teaches people to stop looking.
    $mandNow = function ($b) { return $b[4] === 'mand' && !$b[5] && (string)$b[6] >= date('Y-m-d', strtotime('-1 year')); };
    $refsBox = function ($refs, $id) use ($mandNow) {
        $n = count($refs['sb']); $mand = count(array_filter($refs['sb'], $mandNow));
        $h = '<details class="rm-refs" id="' . $id . '"><summary>Manuals and service bulletins for this gear (' . count($refs['docs']) . ' manuals, ' . $n . ' bulletins' . ($mand ? ', ' . $mand . ' mandatory' : '') . ')</summary>';
        if ($refs['docs']) {
            $h .= '<h4>Manuals</h4><ul class="rm-list">';
            foreach ($refs['docs'] as $d) $h .= '<li><span class="meta">' . rm_h($d[0]) . '</span><br><a href="' . rm_h($d[2]) . '">' . rm_h($d[1]) . '</a></li>';
            $h .= '</ul>';
        }
        $h .= '<h4>Service bulletins that mention this gear</h4>';
        if (!$refs['sb']) $h .= '<p class="meta">None found for these models. Your rigger can confirm by serial number.</p>';
        else {
            $h .= '<ul class="rm-list">';
            foreach ($refs['sb'] as $b) {
                $tg = ($b[4] === 'mand' ? ($mandNow($b) ? '<span class="rm-tag mand">Mandatory</span>' : '<span class="rm-tag old">Mandatory in ' . rm_h(substr((string)$b[6], 0, 4)) . '</span>') : ($b[4] === 'adv' ? '<span class="rm-tag adv">Advisory</span>' : '')) . ($b[5] ? '<span class="rm-tag old">Superseded</span>' : '');
                $tt = $b[3] !== '' ? '<a href="' . rm_h($b[3]) . '">' . rm_h($b[2]) . '</a>' : rm_h($b[2]);
                $h .= '<li' . ($b[5] ? ' class="rm-sup"' : '') . '><span class="meta">' . rm_h($b[1]) . ' &middot; ' . rm_h($b[0]) . '</span><br>' . $tt . ' ' . $tg . '</li>';
            }
            $h .= '</ul>';
        }
        if ($refs['typed']) $h .= '<p class="meta">Gear typed in by hand (not picked from our lists) can\'t be matched to bulletins. Your rigger can check by serial number.</p>';
        return $h . '<p class="meta"><a href="/bulletins/">All service bulletins and FAA ADs</a></p></details>';
    };
    $sbBadge = function ($refs, $id) use ($mandNow) {
        $n = count($refs['sb']); $mand = count(array_filter($refs['sb'], $mandNow));
        return '<a href="#' . $id . '" class="rm-sbl">' . ($n ? $n . ' bulletin' . ($n === 1 ? '' : 's') . ($mand ? ' <span class="rm-tag mand">' . $mand . ' mandatory</span>' : '') : 'None found') . '</a>';
    };
    $cal = function ($repack, $label) { return rm_valid_date($repack) ? '<a class="rm-btn ghost" href="/myrig/?ics=1&amp;d=' . rm_h($repack) . '&amp;l=' . rawurlencode($label) . '">&#128197; Add to my calendar</a>' : ''; };
    $tel = function ($rr) { return $rr['phone'] !== '' ? ' &middot; <a href="tel:' . rm_h(preg_replace('/[^0-9+]/', '', $rr['phone'])) . '">' . rm_h($rr['phone']) . '</a>' : ''; };
    $recs = person_recs($p);
    $rgopts = []; $linkedG = [];
    foreach ($recs as $x) foreach ($x['rigs'] as $g) $rgopts[(int)$g['id']] = rg_first_name($x['r']) . ': ' . $g['label'];
    foreach ($rigs as $r) if (rg_linked_rig($s, $r)) $linkedG[(int)$r['rg_rig_id']] = $r['label'];
    $name = $s ? $s['name'] : $p['via']['first'];
    $chip = function ($days) { return $days === null ? '' : ($days < 0 ? '<span class="rm-due over">Overdue by ' . (-$days) . ' days</span>' : '<span class="rm-due' . ($days <= 30 ? ' warn' : '') . '">' . $days . ' days left</span>'); };
    $via = $p['via'];

    // gather every rig once: their own (synced from a linked rigger record) and rigger records not linked to one of theirs
    $own = [];
    foreach ($rigs as $r) {
        $lk = rg_linked_rig($s, $r);
        if ($lk) { rg_sync_card($lk['g']['id']); $r = own_rig($s, $r['id']); }   // pick up the rigger's latest data card
        $parts = rm_rig_parts($r);
        $gear = $parts ? rm_parts_text($parts) : $r['gear'];
        if ($lk) {   // shown straight from the rigger's data card, plus what it doesn't cover (the altimeter)
            $extra = array_diff_key($parts, array_flip(array_merge(array_keys(RG_PARTS), array_map(function ($p) { return $p . '_size'; }, array_keys(RG_PARTS)), array_map(function ($p) { return $p . '_other'; }, array_keys(RG_PARTS)), array_map(function ($p) { return $p . '_model'; }, array_keys(RG_PARTS)))));
            $gear = implode('; ', array_filter([rg_card_summary(rg_card($lk['g'])), $extra ? rm_parts_text($extra) : '']));
        }
        $own[] = ['r' => $r, 'lk' => $lk, 'parts' => $parts, 'gear' => $gear, 'refs' => rm_rig_refs($parts)];
    }
    $theirs = [];
    foreach ($recs as $x) foreach ($x['rigs'] as $g) if (!isset($linkedG[(int)$g['id']])) $theirs[(int)$g['id']] = rm_rig_refs(rg_parts_from_card(rg_card($g)));

    $view = '<h1>My Rig</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . '</p>' : '')
        . '<p>Hi ' . rm_h($name) . '. Everything about your rigs in one place: when each reserve is due, what to do next, your gear and its bulletins, and your riggers.</p>';
    // arrived from a rigger's email: "yes, remind me" or "stop" for that rigger, front and center
    if ($via && !$msg && ($a === 'yes' || $a === 'unsub')) {
        $x = rec_of($recs, (int)$via['id']);
        if ($x && $a === 'yes' && !rg_customer_on($x['c'])) $view .= '<div class="rm-rig rm-new"><p>Want a friendly email from ' . rm_h($x['r']['name']) . ' 30 days, 7 days and 1 day before each reserve repack is due?</p>' . $act('rg_yes', 0, $via['id']) . '<button class="rm-btn ok">Yes, send me reminders</button></form></div>';
        if ($x && $a === 'unsub' && rg_customer_on($x['c'])) $view .= '<div class="rm-rig rm-new"><p>Stop reminder emails from ' . rm_h($x['r']['name']) . '? They still keep your repack dates.</p>' . $act('rg_stop', 0, $via['id']) . '<button class="rm-btn stop">Yes, stop these emails</button></form></div>';
    }
    if ($s && !$s['confirmed'] && !$s['unsubscribed'] && !$msg) {
        $view .= '<p>Your repack reminders are <b>waiting for you to confirm</b>.</p>' . $act('confirm') . '<button class="rm-btn">Confirm my reminders</button></form>';
    }
    if ($add && !$msg) {
        $view .= '<div class="rm-rig rm-new"><h2>Add this rig?</h2>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($add['l']) . '" required></label>'
            . rm_gear_selects($add['p'])
            . '<label>Last reserve repack <input type="date" name="repack" value="' . rm_h($add['d']) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add this rig</button></form></div>';
    }

    // ---- 1. Am I good to jump? Every rig at a glance ----
    if ($own || $theirs) {
        $view .= '<h2>Am I good to jump?</h2><div class="rg-scroll"><table class="rm-glance"><tr><th>Rig</th><th>Reserve repack</th><th>Repacked by</th><th>Service bulletins</th></tr>';
        foreach ($own as $o) {
            $r = $o['r']; $lk = $o['lk']; $eol = $lk ? $lk['g']['aad_eol'] : '';
            $view .= '<tr><td><a href="#rig-' . (int)$r['id'] . '"><b>' . rm_h($r['label']) . '</b></a></td>'
                . '<td>' . $chip(rm_days_left($r['repack'])) . '<br><span class="meta">Due ' . rm_h(rm_fmt(rm_due($r['repack']))) . '</span>' . ($eol ? '<br><span class="meta">AAD: ' . rm_h($eol) . '</span>' : '') . '</td>'
                . '<td>' . ($lk ? rm_h($lk['r']['name']) . $tel($lk['r']) : (isset($rigMap[(int)$r['id']], $nameOf[(int)$rigMap[(int)$r['id']]['nid']]) ? rm_h($nameOf[(int)$rigMap[(int)$r['id']]['nid']]) . '<br>' : '') . '<span class="meta">You keep this date</span>') . '</td>'
                . '<td>' . $sbBadge($o['refs'], 'rig-' . (int)$r['id'] . '-refs') . '</td></tr>';
        }
        foreach ($recs as $x) foreach ($x['rigs'] as $g) {
            if (!isset($theirs[(int)$g['id']])) continue;
            $view .= '<tr><td><a href="#g-' . (int)$g['id'] . '"><b>' . rm_h($g['label']) . '</b></a></td>'
                . '<td>' . ($g['repack'] ? $chip(rg_days_left($g)) . '<br><span class="meta">Due ' . rm_h(rm_fmt(rm_due($g['repack']))) . '</span>' : '<span class="meta">No repack recorded yet</span>') . ($g['aad_eol'] ? '<br><span class="meta">AAD: ' . rm_h($g['aad_eol']) . '</span>' : '') . '</td>'
                . '<td>' . rm_h($x['r']['name']) . $tel($x['r']) . '</td>'
                . '<td>' . $sbBadge($theirs[(int)$g['id']], 'g-' . (int)$g['id'] . '-refs') . '</td></tr>';
        }
        $view .= '</table></div><p class="meta">In the US a reserve must have been packed by a certificated rigger within the last 180 days (FAA 14 CFR 105.43). Your AAD has its own service schedule in its manual.</p>';
    }

    // ---- 2. My rigs: what to do next, then the gear, its manuals and bulletins, photos and settings ----
    $view .= '<h2>My rigs</h2>';
    if (!$rigs) $view .= '<p>No rigs of your own yet.' . ($recs ? ' Add one below, or use "Add to my rigs" on a rig your rigger keeps.' : ' Add one below.') . '</p>';
    foreach ($own as $o) {
        $r = $o['r']; $lk = $o['lk']; $parts = $o['parts'];
        $hl = ($a === 'repacked' && (int)$r['id'] === $rid) ? ' rm-hl' : '';
        $sel = '';
        if ($rgopts) { $sel = '<option value="0">Not linked</option>'; foreach ($rgopts as $id => $l) $sel .= '<option value="' . $id . '"' . ($lk && (int)$r['rg_rig_id'] === $id ? ' selected' : '') . '>' . rm_h($l) . '</option>'; }
        $view .= '<div class="rm-rig' . $hl . '" id="rig-' . (int)$r['id'] . '"><h3>' . rm_h($r['label']) . ' ' . $chip(rm_days_left($r['repack'])) . '</h3>'
            . '<p>Last reserve repack: <b>' . rm_h($r['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($r['repack']))) . '</b></p>'
            . ($lk ? '<p class="rg-linked">Kept by ' . rm_h($lk['r']['name']) . ' as <b>' . rm_h($lk['g']['label']) . '</b>: a repack they log updates this rig.'
                . (rg_customer_on($lk['c']) ? ' ' . rm_h(rg_first_name($lk['r'])) . ' sends its reminders, so you get one email, not two.' : '') . '</p>'
                : $act('date', $r['id']) . '<label>Repacked? Set the new date <input type="date" name="repack" value="' . ($hl ? $today : rm_h($r['repack'])) . '" max="' . $today . '" required></label>'
                . '<button class="rm-btn ok">' . ($hl ? 'Save my new repack date' : 'Update date') . '</button></form>'
                . '<p class="meta">Repacked early, rode your reserve, or had it opened for an inspection? Set the new date: the 180 days start over and your reminders reset.</p>')
            . '<p>' . $cal($r['repack'], $r['label']) . '</p>'
            . ($lk ? '' : $rigRigger($r))
            . ($s ? $rigGear($r) : '')
            . '<h4>Makes and models <span class="meta">(for manuals and bulletins)</span></h4>' . ($o['gear'] ? '<p>' . rm_h($o['gear']) . '</p>' : '<p class="meta">No gear picked yet: add it under "Edit gear, rename or remove".</p>')
            . $refsBox($o['refs'], 'rig-' . (int)$r['id'] . '-refs')
            . $photoBox(rg_photos($lk ? $lk['g']['id'] : 0, $r['id']), $r['id'], 0, 0, $lk ? rg_first_name($lk['r']) : '')
            . '<details><summary>Edit gear, rename or remove</summary>'
            . $act('rename', $r['id']) . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($r['label']) . '" required></label>'
            . ($lk ? '<p class="meta">You and ' . rm_h(rg_first_name($lk['r'])) . ' share one data card for this rig. A change you save here shows on theirs too, and we email them what changed.</p>' : '')
            . rm_gear_selects($parts) . '<button class="rm-btn">Save</button></form>'
            . ($sel ? $act('link', $r['id']) . '<label>Your rigger\'s record for this rig <select name="g">' . $sel . '</select></label><button class="rm-btn">Save</button></form>' : '')
            . $act('remove', $r['id']) . '<button class="rm-btn stop">Remove this rig</button></form></details>'
            . (!$lk && $recs ? '<details><summary>Share this rig with your rigger</summary>' . implode('', array_map(function ($x) use ($act, $r) {
                    return $act('rg_give', $r['id'], $x['c']['id']) . '<button class="rm-btn">Show this rig in ' . rm_h(rg_first_name($x['r'])) . '\'s rigger portal</button></form>'; }, $recs))
                . '<p class="meta">Your riggers only see the rigs you choose to share. Sharing copies its name, gear and repack date onto a data card they keep.</p></details>' : '')
            . '</div>';
    }
    if (count($rigs) < RM_MAX_RIGS && !($add && !$msg) && ($s || $p['email'] !== '')) {
        $view .= '<details class="rm-rig"' . (!$rigs && !$recs ? ' open' : '') . '><summary><b>+ Add a rig</b></summary>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" placeholder="Sport rig, Wingsuit rig, Tandem 2..." required></label>'
            . rm_gear_selects([])
            . '<label>Last reserve repack <input type="date" name="repack" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add rig</button></form></details>';
    }

    // ---- 2b. My gear: everything you own, where it is, jump counts and the history of every change ----
    if ($s) {
        $view .= '<h2 id="my-gear">My gear</h2><p>Every main, reserve, AAD and container you own, which rig it is in, and its jump count. Swap a main between rigs and the history keeps track. Only you see this.</p>';
        $rigSel = function ($cur) use ($rigs) {
            $o = '<option value="0"' . (!$cur ? ' selected' : '') . '>Spare (not in a rig)</option>';
            foreach ($rigs as $rr) $o .= '<option value="' . (int)$rr['id'] . '"' . ((int)$cur === (int)$rr['id'] ? ' selected' : '') . '>' . rm_h($rr['label']) . '</option>';
            return $o;
        };
        if ($gearAll) {
            $view .= '<div class="rg-scroll"><table class="rg-log gl-list"><tr><th>Gear</th><th>In rig</th><th>Jumps</th><th></th></tr>';
            foreach ($gearAll as $i) {
                $meta = array_filter([$i['serial'] !== '' ? 'SN ' . $i['serial'] : '', $i['dom'] !== '' ? 'DOM ' . $i['dom'] : '']);
                $hist = '';
                foreach (gl_history($s['id'], $i['id'], 30) as $hl) $hist .= '<tr><td>' . rm_h($hl['day']) . '</td><td>' . rm_h($hl['what']) . '</td><td>' . (int)$hl['jumps'] . '</td></tr>';
                $view .= '<tr><td><b>' . rm_h($i['name']) . '</b><br><span class="meta">' . rm_h(GL_KINDS[$i['kind']] ?? $i['kind']) . ($meta ? ' &middot; ' . rm_h(implode(' &middot; ', $meta)) : '') . '</span>'
                    . ($i['notes'] !== '' ? '<br><span class="meta">' . rm_h($i['notes']) . '</span>' : '') . '</td>'
                    . '<td>' . $act('gl_move') . '<input type="hidden" name="gid" value="' . (int)$i['id'] . '"><select name="gr" aria-label="Rig for ' . rm_h($i['name']) . '">' . $rigSel($i['rig_id']) . '</select> <button class="rm-link">Move</button></form></td>'
                    . '<td>' . (in_array($i['kind'], GL_COUNTS, true) || (int)$i['jumps'] ? '<b>' . number_format((int)$i['jumps']) . '</b>' : '<span class="meta">&ndash;</span>') . '</td>'
                    . '<td><details><summary>History and edit</summary>'
                    . ($hist !== '' ? '<table class="rg-log gl-hist"><tr><th>Date</th><th>What</th><th>Jumps after</th></tr>' . $hist . '</table>' : '')
                    . $act('gl_count') . '<input type="hidden" name="gid" value="' . (int)$i['id'] . '"><label>Correct the jump count <span class="meta">(say, to what your AAD shows)</span> <input type="number" name="count" min="0" max="100000" value="' . (int)$i['jumps'] . '" inputmode="numeric"></label> <button class="rm-btn ghost">Save count</button></form>'
                    . $act('gl_edit') . '<input type="hidden" name="gid" value="' . (int)$i['id'] . '"><div class="rg-grid">'
                    . '<label>Name <input type="text" name="name" maxlength="60" value="' . rm_h($i['name']) . '" required></label>'
                    . '<label>Serial number <input type="text" name="serial" maxlength="40" value="' . rm_h($i['serial']) . '"></label>'
                    . '<label>Date of manufacture <input type="text" name="dom" maxlength="20" value="' . rm_h($i['dom']) . '" placeholder="2024-03"></label>'
                    . '<label>Notes <input type="text" name="notes" maxlength="200" value="' . rm_h($i['notes']) . '"></label></div><button class="rm-btn">Save</button></form>'
                    . $act('gl_retire') . '<input type="hidden" name="gid" value="' . (int)$i['id'] . '"><button class="rm-link">Retire (sold, worn out or gone)</button></form>'
                    . '</details></td></tr>';
            }
            $view .= '</table></div>';
        } else $view .= '<p class="meta">No gear added yet.</p>';
        $kinds = ''; foreach (GL_KINDS as $k => $l) $kinds .= '<option value="' . $k . '">' . rm_h($l) . '</option>';
        $view .= '<details class="rm-rig"' . (!$gearAll ? ' open' : '') . '><summary><b>+ Add gear</b></summary>' . $act('gl_add') . '<div class="rg-grid">'
            . '<label>What it is <select name="kind">' . $kinds . '</select></label>'
            . '<label>Name <input type="text" name="name" maxlength="60" placeholder="Sabre3 170 (blue)" required></label>'
            . '<label>Jumps on it so far <input type="number" name="jumps" min="0" max="100000" value="0" inputmode="numeric"></label>'
            . '<label>In rig <select name="gr">' . $rigSel(0) . '</select></label>'
            . '<label>Serial number <span class="meta">(optional)</span> <input type="text" name="serial" maxlength="40"></label>'
            . '<label>Date of manufacture <span class="meta">(optional)</span> <input type="text" name="dom" maxlength="20" placeholder="2024-03"></label></div>'
            . '<label>Notes <span class="meta">(optional)</span> <input type="text" name="notes" maxlength="200" placeholder="Relined at 600 jumps"></label>'
            . '<button class="rm-btn ok">Add gear</button></form></details>';
        $recent = gl_history($s['id'], 0, 15);
        $retired = gl_items($s['id'], true);
        if ($recent) {
            $view .= '<details><summary>Recent gear history</summary><div class="rg-scroll"><table class="rg-log gl-hist"><tr><th>Date</th><th>Gear</th><th>What</th><th>Jumps after</th></tr>';
            foreach ($recent as $hl) $view .= '<tr><td>' . rm_h($hl['day']) . '</td><td>' . rm_h($hl['name']) . '</td><td>' . rm_h($hl['what']) . '</td><td>' . (int)$hl['jumps'] . '</td></tr>';
            $view .= '</table></div></details>';
        }
        if ($retired) {
            $view .= '<details><summary>Retired gear (' . count($retired) . ')</summary><table class="rg-log">';
            foreach ($retired as $i) $view .= '<tr><td>' . rm_h($i['name']) . ' <span class="meta">' . rm_h(GL_KINDS[$i['kind']] ?? '') . ', ' . number_format((int)$i['jumps']) . ' jumps</span></td><td>'
                . $act('gl_back') . '<input type="hidden" name="gid" value="' . (int)$i['id'] . '"><button class="rm-link">Bring back</button></form></td></tr>';
            $view .= '</table></details>';
        }
    }

    // ---- 3. My riggers: who packs your reserve (you name them), then what each rigger keeps for you ----
    $view .= '<h2 id="my-riggers">My riggers</h2>';
    $unc = json_decode(MR_UNC, true) ?: [];
    $named = $namedAll;
    $recIds = array_map(function ($x) { return (int)$x['r']['id']; }, $recs);
    $nh = '';
    foreach ($named as $n) {
        [$st, $det, $src] = mr_status($n, $unc);
        if ($st === 'portal' && $src && in_array((int)$src['id'], $recIds, true)) continue;   // they already keep your records: shown below
        if ($st === 'portal' && $src && $s && ($cx = rg_row('SELECT * FROM rg_customers WHERE rigger_id = ? AND email = ?', [$src['id'], rg_norm_email($s['email'])]))) {
            $det = $cx['unsubscribed'] ? 'Has you as a customer (you stopped their reminder emails)' : 'Added you to their customers: check your email to say yes to repack reminders from them';
        }
        $contact = '';
        if ($src && $st === 'portal') $contact = ($src['phone'] !== '' ? '<a href="tel:' . rm_h(preg_replace('/[^0-9+]/', '', $src['phone'])) . '">' . rm_h($src['phone']) . '</a> &middot; ' : '') . '<a href="mailto:' . rm_h($src['email']) . '">' . rm_h($src['email']) . '</a>';
        elseif ($src && $st === 'listing') $contact = implode(' &middot; ', array_filter([$src['phone'] !== '' ? '<a href="tel:' . rm_h(preg_replace('/[^0-9+]/', '', $src['phone'])) . '">' . rm_h($src['phone']) . '</a>' : '',
            $src['show_email'] ? '<a href="mailto:' . rm_h($src['email']) . '">' . rm_h($src['email']) . '</a>' : '', $src['website'] !== '' ? '<a href="' . rm_h($src['website']) . '" target="_blank" rel="noopener">Website</a>' : '']));
        elseif ($src && $st === 'unclaimed') $contact = implode(' &middot; ', array_filter([$src['phone'] !== '' ? rm_h($src['phone']) : '', $src['website'] !== '' ? '<a href="' . rm_h($src['website']) . '" target="_blank" rel="noopener">Website</a>' : '',
            $src['contact_url'] !== '' ? '<a href="' . rm_h($src['contact_url']) . '" target="_blank" rel="noopener">Contact details</a>' : '']));
        $packs = '';
        if ($rigs) {
            $boxes = '';
            foreach ($rigs as $rr2) {
                if (rg_linked_rig($s, $rr2)) continue;   // kept by a rigger already: shown on the rig
                $on = isset($rigMap[(int)$rr2['id']]) && (int)$rigMap[(int)$rr2['id']]['nid'] === (int)$n['id'];
                $other = isset($rigMap[(int)$rr2['id']]) && !$on ? ' <span class="meta">(now ' . rm_h($nameOf[(int)$rigMap[(int)$rr2['id']]['nid']] ?? 'another rigger') . ')</span>' : '';
                $boxes .= '<label class="rg-check"><input type="checkbox" name="rig[]" value="' . (int)$rr2['id'] . '"' . ($on ? ' checked' : '') . '> ' . rm_h($rr2['label']) . $other . '</label>';
            }
            if ($boxes !== '') $packs = $act('mr_rigs') . '<input type="hidden" name="nid" value="' . (int)$n['id'] . '">' . $boxes . '<button class="rm-link">Save</button></form>';
        }
        $nh .= '<tr><td><b>' . rm_h($n['name']) . '</b>' . ($n['loft'] !== '' ? '<br><span class="meta">' . rm_h($n['loft']) . '</span>' : '') . ($n['city'] !== '' ? '<br><span class="meta">' . rm_h($n['city']) . '</span>' : '') . '</td>'
            . '<td>' . rm_h($det) . ($contact !== '' ? '<br>' . $contact : '') . '</td>'
            . '<td>' . $packs . '</td>'
            . '<td>' . $act('mr_remove') . '<input type="hidden" name="nid" value="' . (int)$n['id'] . '"><button class="rm-link">Remove</button></form></td></tr>';
    }
    if ($nh !== '') $view .= '<div class="rg-scroll"><table class="rg-log mr-list"><tr><th>Rigger</th><th>Status</th><th>Packs which rigs</th><th></th></tr>' . $nh . '</table></div>';
    $rq = trim((string)($_GET['rq'] ?? ''));
    $found = mb_strlen($rq) >= 2 ? mr_search(mb_substr($rq, 0, 60), $unc) : [];
    $view .= '<details class="rm-rig" id="add-rigger"' . ($rq !== '' || (!$named && !$recs) ? ' open' : '') . '><summary><b>+ Add your rigger</b></summary>'
        . '<p>Who packs your reserve? Find them here. If they use SkyManuals.com, they can add you to their customers and send your repack reminders.</p>'
        . '<form method="get" action="/myrig/#add-rigger" class="rg-search"><label>Rigger, loft, dropzone or town <input type="search" name="rq" value="' . rm_h($rq) . '" maxlength="60" minlength="2" required></label> <button class="rm-btn">Search</button></form>';
    if ($rq !== '') {
        if ($found) {
            $view .= '<div class="rg-scroll"><table class="rg-log mr-list"><tr><th>Rigger</th><th>Where</th><th></th></tr>';
            foreach ($found as $f) $view .= '<tr><td><b>' . rm_h($f['name']) . '</b>' . ($f['loft'] !== '' ? '<br><span class="meta">' . rm_h($f['loft']) . '</span>' : '') . '<br><span class="meta">' . rm_h($f['note']) . '</span></td><td>' . rm_h($f['city']) . '</td>'
                . '<td>' . $act('mr_pick') . '<input type="hidden" name="kind" value="' . rm_h($f['kind']) . '"><input type="hidden" name="ref" value="' . rm_h($f['ref']) . '"><button class="rm-btn ok">This is my rigger</button></form></td></tr>';
            $view .= '</table></div>';
        } else $view .= '<p class="callout">No rigger found for "' . rm_h($rq) . '". Try a last name, a loft or a town, or invite them below.</p>';
        $myname = $s && $s['name'] !== 'there' ? $s['name'] : '';
        $view .= '<h3>Not listed? Invite your rigger</h3><p>Give us their name and email and we\'ll send them one friendly invitation to join SkyManuals.com, free. Nothing is set up or published for them unless they choose to sign up.</p>'
            . $act('mr_invite') . '<div class="rg-grid">'
            . '<label>Rigger\'s name <input type="text" name="rname" maxlength="60" required></label>'
            . '<label>Rigger\'s email <input type="email" name="remail" maxlength="120" required></label>'
            . '<label>Loft or dropzone <span class="meta">(optional)</span> <input type="text" name="rloft" maxlength="80"></label>'
            . '<label>Your name <span class="meta">(we tell them who named them)</span> <input type="text" name="myname" maxlength="60" value="' . rm_h($myname) . '" required></label></div>'
            . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
            . '<button class="rm-btn ok">Save and invite my rigger</button></form>'
            . '<p class="meta">If they join, they see your name and email so they can add you to their customers. We invite an address once at most every ' . MR_INVITE_GAP_DAYS . ' days, and every invitation has a "don\'t email me again" link.</p>';
    }
    $view .= '</details>';
    if ($recs) {
        $view .= '<p class="meta">Your riggers keep the records below. Only you see them together: your riggers don\'t see each other, or your own rigs unless you share one.</p>';
        foreach ($recs as $x) {
            $c = $x['c']; $rr = $x['r']; $on = rg_customer_on($c);
            $info = '';
            if ($rr['loft'] !== '') $info .= '<tr><th>Loft</th><td>' . rm_h($rr['loft']) . '</td></tr>';
            if ($rr['city'] !== '') $info .= '<tr><th>Where</th><td>' . rm_h($rr['city']) . '</td></tr>';
            if ($rr['phone'] !== '') $info .= '<tr><th>Phone</th><td><a href="tel:' . rm_h(preg_replace('/[^0-9+]/', '', $rr['phone'])) . '">' . rm_h($rr['phone']) . '</a></td></tr>';
            $info .= '<tr><th>Email</th><td><a href="mailto:' . rm_h($rr['email']) . '">' . rm_h($rr['email']) . '</a></td></tr>';
            if ($rr['ratings'] !== '') $info .= '<tr><th>Ratings</th><td>' . rm_h($rr['ratings']) . '</td></tr>';
            $view .= '<div class="rm-rig"><h3>' . rm_h($rr['name']) . '</h3><table class="rg-info">' . $info . '</table>'
                . '<p>Reminder emails from ' . rm_h(rg_first_name($rr)) . ' are <b>' . ($on ? 'on' : 'off') . '</b>.</p>';
            foreach ($x['rigs'] as $g) {
                $card = rg_card($g);
                $view .= '<div class="rg-rec" id="g-' . (int)$g['id'] . '"><h4>' . rm_h($g['label']) . ' ' . $chip(rg_days_left($g)) . '</h4>'
                    . ($g['repack'] ? '<p>Last reserve repack: <b>' . rm_h($g['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($g['repack']))) . '</b></p>' : '<p class="meta">No repack recorded yet.</p>');
                if (isset($theirs[(int)$g['id']])) $view .= '<p>' . $cal($g['repack'], $g['label']) . '</p>';
                $rows = '';
                foreach (RG_PARTS as $pp => $pl) {
                    $q = $card[$pp] ?? [];
                    if (!$q) continue;
                    $rows .= '<tr><th>' . rm_h($pl) . '</th><td>' . rm_h(rg_part_text($q)) . '</td><td>' . (!empty($q['serial']) ? 'SN ' . rm_h($q['serial']) : '') . '</td><td>' . (!empty($q['dom']) ? 'DOM ' . rm_h($q['dom']) : '') . '</td></tr>';
                }
                if ($rows) $view .= '<div class="rg-scroll"><table class="rg-log">' . $rows . '</table></div>';
                if ($g['aad_eol']) $view .= '<p>AAD end of life or next service: <b>' . rm_h($g['aad_eol']) . '</b></p>';
                if (isset($theirs[(int)$g['id']])) $view .= $refsBox($theirs[(int)$g['id']], 'g-' . (int)$g['id'] . '-refs');
                $view .= $photoBox(rg_photos($g['id']), 0, $g['id'], $c['id'], rg_first_name($rr));
                $packs = rg_packs($g['id']);
                if ($packs) {
                    $view .= '<details><summary>Pack log (' . count($packs) . ')</summary><div class="rg-scroll"><table class="rg-log"><tr><th>Date</th><th>Place</th><th>Rigger</th><th>Remarks</th></tr>';
                    foreach ($packs as $pk) $view .= '<tr><td>' . rm_h($pk['day']) . '</td><td>' . rm_h($pk['place']) . '</td><td>' . rm_h($pk['by_name']) . '</td><td>' . rm_h($pk['remarks']) . '</td></tr>';
                    $view .= '</table></div></details>';
                }
                $pz = rg_rig_paused($g);
                $nw = $pz ? '' : rg_newer_elsewhere($g);
                if ($nw !== '') $view .= '<div class="callout"><p>Another of your riggers logged a newer repack of this rig on <b>' . rm_h($nw) . '</b>. ' . rm_h(rg_first_name($rr)) . '\'s reminders for it stay on until you tell us it moved.</p>'
                    . $act('rg_moved', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><button class="rm-btn">I moved this rig</button></form>'
                    . '<p class="meta">A one-off (a cutaway, a jump trip)? Leave it, and ' . rm_h(rg_first_name($rr)) . ' keeps reminding you.</p></div>';
                elseif ($pz) $view .= '<p class="rg-linked">You moved this rig to another rigger. ' . rm_h(rg_first_name($rr)) . '\'s reminders for it are paused.</p>'
                    . $act('rg_back', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><button class="rm-btn">' . rm_h(rg_first_name($rr)) . ' packs it again</button></form>';
                else $view .= '<details><summary>Moved this rig to another rigger?</summary><p class="meta">Pauses ' . rm_h(rg_first_name($rr)) . '\'s reminders for it. We tell them it moved, not who packs it now.</p>'
                    . $act('rg_moved', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><button class="rm-btn">I moved this rig</button></form></details>';
                if (isset($linkedG[(int)$g['id']])) $view .= '<p class="meta">In your rigs as <a href="#rig-' . (int)array_search($linkedG[(int)$g['id']], array_column(array_column($own, 'r'), 'label', 'id')) . '">' . rm_h($linkedG[(int)$g['id']]) . '</a>.</p>';
                else {
                    // the same rig may already be in their own list (they added it before the rigger did): one shared card, not two
                    $mine = '';
                    if ($s && $c['consent'] == 1) foreach ($own as $o) if (!$o['lk']) $mine .= '<option value="' . (int)$o['r']['id'] . '">' . rm_h($o['r']['label']) . '</option>';
                    if ($mine !== '') $view .= '<div class="callout"><p>Is this one of your own rigs? Link them, so you and ' . rm_h(rg_first_name($rr)) . ' share one data card: you can edit it, and a repack they log updates your rig.</p>'
                        . $act('link_to', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><label>This is my rig <select name="r">' . $mine . '</select></label><button class="rm-btn ok">Link</button></form></div>';
                    if (rm_valid_date($g['repack']) && $p['email'] !== '') $view .= $act('rg_track', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><button class="rm-btn">' . ($mine !== '' ? 'It\'s a different rig: add it to my rigs' : 'Add to my rigs') . '</button></form>';
                }
                $view .= '</div>';
            }
            if (!$x['rigs']) $view .= '<p class="meta">No rigs yet.</p>';
            $view .= '<p class="meta">Something wrong or out of date? ' . rm_h(rg_first_name($rr)) . ' keeps this record: get in touch using the details above, or reply to any reminder email.</p>';
            if (count($recs) > 1) $view .= $c['share_history']
                ? '<p class="meta">You share your full pack history with ' . rm_h(rg_first_name($rr)) . ': they see every rigger\'s entries for rigs with the same container serial.</p>' . $act('rg_unshare', 0, $c['id']) . '<button class="rm-btn">Stop sharing my history</button></form>'
                : '<p class="meta">Like your paper data card, you can let ' . rm_h(rg_first_name($rr)) . ' see every rigger\'s pack log entries for your rigs (matched by container serial number).</p>' . $act('rg_share', 0, $c['id']) . '<button class="rm-btn">Share my full pack history with ' . rm_h(rg_first_name($rr)) . '</button></form>';
            if ($c['email'] !== '') $view .= $on ? $act('rg_stop', 0, $c['id']) . '<button class="rm-btn stop">Stop reminders from ' . rm_h(rg_first_name($rr)) . '</button></form>'
                                             : $act('rg_yes', 0, $c['id']) . '<button class="rm-btn ok">Send me reminders from ' . rm_h(rg_first_name($rr)) . '</button></form>';
            $view .= '</div>';
        }
    }

    // ---- 4. Reminders and account ----
    $view .= '<h2>Reminders and account</h2>';
    if ($s) {
        $view .= '<p>Your repack reminders (30 days, 7 days and 1 day before each repack is due) are <b>' . ($s['unsubscribed'] ? 'off' : ($s['confirmed'] ? 'on' : 'waiting for you to confirm')) . '</b>.'
            . ($recs ? ' Each rigger\'s reminders have their own button under My riggers.' : '') . '</p>';
        if (!$s['unsubscribed'] && $rigs) $view .= $act('unsub') . '<button class="rm-btn stop">' . (!$via && $a === 'unsub' && !$msg ? 'Yes, stop my repack reminders' : 'Stop my repack reminders') . '</button></form>';
        $view .= $act('name') . '<label>Your first name <input type="text" name="name" maxlength="60" value="' . rm_h($s['name']) . '" required></label><button class="rm-btn">Save</button></form>';
    }
    $view .= '<form method="post" action="/myrig/"><input type="hidden" name="a" value="signout"><p class="meta">This device stays signed in for 24 hours from when you signed in, so <b>skymanuals.com/myrig/</b> opens this page. After that, we email you a fresh sign-in link. On a shared computer? <button class="rm-link">Log out on this device</button></p></form>'
        . '<form method="post" action="/myrig/"><input type="hidden" name="a" value="signout_all"><p class="meta">Lost a phone, or signed in somewhere you shouldn\'t have? <button class="rm-link">Sign out everywhere</button> ends every signed-in device and every sign-in link not used yet.</p></form>';
    $view .= '<p class="meta">Keep this page bookmarked. Reminders are a courtesy: your packing data card and your rigger are the official record. Want to try other gear without changing your rigs? Use <a href="/#myrig">My Rig on the homepage</a>. See our <a href="/privacy/">privacy page</a>.</p>';
}
page_done:
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>My Rig: Repack Dates, Gear, Manuals and Bulletins | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/myrig/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Your reserve repack dates and reminders, your gear, its manuals and service bulletins, and your riggers, in one place.">
<meta name="robots" content="noindex">
<meta property="og:url" content="https://www.skymanuals.com/myrig/">
<meta property="og:type" content="website">
<meta property="og:title" content="My Rig: Repack Dates, Gear, Manuals and Bulletins | Sky Manuals">
<meta property="og:description" content="Your reserve repack dates and reminders, your gear, its manuals and service bulletins, and your riggers, in one place.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src;
		default-src 'none';
		font-src 'self';
		form-action 'self';
		frame-src 'none';
		img-src 'self' data: blob:;
		manifest-src 'none';
		media-src 'self';
		object-src 'none';
		script-src 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline';
		script-src-elem 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef';
		script-src-attr 'none';
		style-src 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171' 'unsafe-inline';
		style-src-elem 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171';
		style-src-attr 'none';
		worker-src 'self';
	">



<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		/* GLOBAL STYLE */
		@media all{
			@font-face{font-display:swap;font-family:caveat;src:url(/media/caveat.ttf);}
			@font-face{font-display:swap;font-family:merienda;src:url(/media/merienda.ttf);}			
			:root {
			--bg1: #cccccc;
			--bg2: #f1efef;
			--bt1: #b4b1b1;
			--tx1: #1c1e21;
			--tx2: #3f3737;
			--tx3: #000;
			--hr1: #000;
			--lk1: #004c9e;
			--ok: #1c7048;
			--warn: #7a4500;
			}
			.dark {
			--bg1: #242526;
			--bg2: #18191a;
			--bt1: #4d4f52;
			--tx1: #e4e6e7;
			--tx2: #a8a8a8;
			--tx3: #bdc1c6;
			--hr1: #e4e6e7;
			--lk1: #8fc1ff;
			--ok: #4fd39b;
			--warn: #f0b35a;
			}
			*{margin:0;border:0;padding:0;transition:background-color 0.5s,color 0.5s;}
			html,body{background-color:var(--bg2);height:calc(100%);}
			a{text-decoration:none;}
			.dark a:not([class]){color:var(--lk1);}
			.box-content{display:none;}
			.box.expanded .box-content{display:flex;}
			/* REMOVE DRAG, HIGHLIGHT, & POINTER */
			[draggable=false]{
			user-select:none;/* Chrome & Opera */
			pointer-events:none;/* General CSS */
			-o-user-select:none;/* Possibly useless*/
			-ms-user-select:none;/* IE & Edge */
			-moz-user-select:none;/* Firefox */
			-khtml-user-select:none;/* Konqueror HTML */
			-webkit-user-select:none;/* Safari */
			-webkit-touch-callout:none;/* iOS Safari */
			-webkit-tap-highlight-color:transparent;
			-webkit-tap-highlight-color:rgba(0,0,0,0);
			}
			#shield{
			color:#fff;
			height:calc(100%);
			display:flex;
			font-size:5vw;
			text-align:center;
			align-items:center;
			font-family:'Courier New';
			justify-content:space-around;
			background-color:#000;
			}
			header{
			width:100%;
			display:none;
			justify-content:center;
			background-color:var(--bg1);
			}
			.header{
			display:flex;
			align-items:center;
			justify-content:space-between;
			}
			.title{
			color:var(--tx1);
			text-align:center;
			font-family:caveat;
			}
			#toggle{
			cursor:pointer;
			background:var(--bt1);
			border-radius:40px;
			}
			#messagebox{
			display:none;
			margin-left:auto;
			margin-right:auto;
			border-radius:20px;
			background-color:var(--bg1);
			}
			.messagetext{
			color:var(--tx3);
			font-family:merienda;
			}
			#buttons{
			display:none;
			align-items:center;
			justify-content:center;
			}
			.buttons{
			color:var(--tx1);
			cursor:pointer;
			display:flex;
			border-radius:5px;
			justify-content:center;
			background-color:var(--bt1);
			}
			#downloadbox{
			display:none;
			color:var(--tx3);
			margin-left:auto;
			margin-right:auto;
			border-radius:20px;
			background-color:var(--bg1);
			}
			.category{
			color:var(--tx2);
			cursor:pointer;
			font-weight:bold;
			font-family:Verdana, sans-serif;
			}
			.downloadbtn{
			color:#fff;
			cursor:pointer;
			display:flex;
			border-radius:13px;
			background-color:#0073e5;
			}
			.downloadsvg{
			background-size:cover; 
			background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 512 472'%3E%3Cg transform='translate(-1217.5592,-63.855833)'%3E%3Cg transform='translate(1023.4013,43.811909)'%3E%3Cpath style='fill:%23ffffff;' d='m 212.56463,489.9795 c -6.25451,-2.44198 -12.78531,-8.81701 -15.75652,-15.38068 L 194.5,469.5 v -56 -56 l 2.3118,-5.1074 c 2.70544,-5.97705 7.8743,-11.28033 14.1882,-14.55716 l 4.5,-2.33544 75.41559,-0.2746 75.41558,-0.2746 24.58442,24.35944 c 21.65807,21.45988 25.44697,24.78749 31.83083,27.95559 18.38584,9.12428 38.1953,8.79072 56.54629,-0.95214 3.57277,-1.89684 12.92221,-10.39003 29.78569,-27.0578 l 24.57841,-24.29316 75.42159,0.26864 75.4216,0.26863 4.5,2.33544 c 6.3139,3.27683 11.48276,8.58011 14.1882,14.55716 2.30666,5.09604 2.31248,5.22303 2.61664,57.1074 0.20322,34.66583 -0.0619,54.11393 -0.7952,58.34147 -1.28206,7.39077 -4.19132,12.44627 -10.0465,17.45809 -8.4926,7.26935 12.29857,6.7056 -245.39128,6.65367 -226.7061,-0.0457 -232.18597,-0.0913 -237.00723,-1.97373 z m 365.88713,-40.05643 c 7.68515,-5.20058 11.19873,-14.392 8.55907,-22.39026 -1.33291,-4.03877 -6.06172,-9.9545 -9.37445,-11.72741 -16.70068,-8.93794 -35.52385,9.41461 -27.01978,26.34423 1.65546,3.29564 8.88873,9.58167 11.74999,10.21126 5.00285,1.10081 12.54517,-0.0423 16.08517,-2.43782 z m 78.73116,0.0272 c 11.09533,-7.32836 12.66669,-21.59825 3.36355,-30.54521 -8.33149,-8.01253 -20.32904,-7.81563 -27.8022,0.45626 -9.51712,10.53431 -6.35761,25.368 6.75573,31.71768 4.46487,2.16196 13.15567,1.36147 17.68292,-1.62873 z M 441.5,352.01727 C 436.4677,349.52483 295.57654,208.74068 294.05565,204.6849 c -2.46919,-6.5846 -0.53377,-16.40128 4.24208,-21.51627 5.3424,-5.72177 4.67604,-5.64282 50.45227,-5.97786 L 391,176.88155 v -70.4729 c 0,-61.346207 0.20044,-70.952609 1.54773,-74.177121 2.06467,-4.941462 5.11129,-8.107231 9.95227,-10.341486 3.69473,-1.70523 7.31977,-1.846119 47.5,-1.846119 40.18023,0 43.80527,0.140889 47.5,1.846119 4.84098,2.234255 7.8876,5.400024 9.95227,10.341486 C 508.79956,35.456041 509,45.062443 509,106.40865 v 70.4729 l 42.25,0.30922 c 45.77623,0.33504 45.10987,0.25609 50.45227,5.97786 4.92588,5.27568 6.80692,14.68143 4.282,21.41129 -1.6206,4.31951 -142.41426,145.1327 -147.48427,147.50473 -5.21996,2.44219 -11.98726,2.41537 -17,-0.0674 z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
			background-position:center;
			}
			.downloadtext{
			top:0;
			bottom:0;
			margin-top:auto;
			margin-bottom:auto;
			}
			.filename{
			top:0;
			bottom:0;
			margin-top:auto;
			margin-bottom:auto;
			font-family:merienda;
			}
			.downloadbtn:hover{
			background-color:#2f53bd;
			}
			.forwardbtn{
			color:#fff;
			cursor:pointer;
			display:flex;
			border-radius:13px;
			background-color:#1f7a52;
			}
			.forwardsvg{
			background-size:cover; 
			background-image:url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20476.166%20476.166%22%3E%0A%3Cpath%20style%3D%27fill%3A%23ffffff%27%20d%3D%22M331.496%2C326.155c-0.168-0.686-0.371-1.579-0.482-2.62c-1.092-9.872-1.569-19.5-1.793-28.3h-19.87%0Ac0.604%2C19.21%2C1.026%2C36.79%2C1.122%2C51.836c-14.411-4.55-29.31-6.469-44.69-5.438c-1.193%2C0.076-2.265%2C0.355-3.271%2C0.701%0Ac-7.084%2C0.04-13.924%2C5.57-10.761%2C14.065c6.368%2C17.088%2C9.278%2C38.304-0.513%2C54.645c-11.836%2C19.769-32.958%2C19.23-53.039%2C21.759%0Ac-12.284%2C1.554-25.339%2C0.731-37.714%2C1.077c-9.635%2C0.273-131.628%2C3.249-131.628%2C3.727c-0.287-115.61-4.108-283.668-5.655-399.266%0Ac92.917%2C0.401%2C185.808%2C3.593%2C278.72%2C1.607c-0.111%2C29.061%2C0.609%2C62.096%2C1.666%2C96.088h22.891c-0.091-2.641-0.197-5.21-0.284-7.899%0Ac-0.939-28.553-1.468-67.125-1.188-95.697c0.011-1.275-0.188-2.397-0.482-3.453c0.559-6.226-3.098-12.797-11.069-12.589%0Ac-100.638%2C2.636-201.256-1.305-301.894-1.462C3.189%2C14.921-0.477%2C22.279%2C0.552%2C28.735C0.219%2C29.86-0.015%2C31.066%2C0%2C32.44%0Ac1.519%2C120.084%2C5.647%2C292.639%2C5.779%2C412.743c0%2C2.691%2C0.764%2C4.886%2C1.985%2C6.611c0.744%2C5.094%2C4.4%2C9.598%2C11.02%2C9.431%0Ac43.495-1.082%2C87.014-1.782%2C130.479-3.91c38.74-1.899%2C87.014%2C0.645%2C124.05-11.999c13.106-4.475%2C24.831-11.096%2C34.891-20.678%0Ac18.377-17.52%2C24.653-41.04%2C26.232-65.821c0.488-7.647%2C0.503-15.416%2C0.315-23.165C333.06%2C332.751%2C331.877%2C329.547%2C331.496%2C326.155%0Az%20M271.591%2C421.353c9.328-15.899%2C11.659-35.409%2C6.805-56.559c11.237%2C0.437%2C22.317%2C2.604%2C32.813%2C7.053%0Ac0.041%2C0.127%2C0.076%2C0.264%2C0.117%2C0.396C307.929%2C397.308%2C292.07%2C412.679%2C271.591%2C421.353z%22%2F%3E%0A%3Cpath%20style%3D%27fill%3A%23ffffff%27%20d%3D%22M466.596%2C201.346c-33.383-34.672-66.766-69.34-100.153-104.012c-2.98-3.1-6.403-4.395-9.724-4.395%0Ac-7.49%2C0-14.493%2C6.574-14.939%2C13.947c-0.163%2C0.65-0.355%2C1.285-0.432%2C1.99c-1.387%2C12.495-1.777%2C25.017-1.904%2C37.555h-12.599%0Ah-22.938H188.538c-7.104%2C0-11.55%2C3.864-13.322%2C8.688c-2.019%2C2.153-3.334%2C5.027-3.334%2C8.713v46.812v9.978v46.812%0Ac0%2C3.687%2C1.315%2C6.561%2C3.334%2C8.714c1.772%2C4.829%2C6.218%2C8.684%2C13.322%2C8.684h120.478h23.48h6.947%0Ac0.121%2C12.542%2C0.518%2C25.064%2C1.904%2C37.557c0.076%2C0.711%2C0.269%2C1.34%2C0.432%2C1.99c0.446%2C7.373%2C7.449%2C13.944%2C14.939%2C13.944%0Ac3.32%2C0%2C6.738-1.29%2C9.724-4.388c33.383-34.672%2C66.771-69.345%2C100.153-104.017c5.651-2.369%2C9.928-8.178%2C9.547-14.287%0AC476.523%2C209.519%2C472.247%2C203.718%2C466.596%2C201.346z%20M368.946%2C290.314c-0.106-6.397-0.152-12.807-0.152-19.215%0Ac0-8.866-7.354-13.284-14.706-13.284c-0.03%2C0-0.066%2C0-0.102%2C0c-1.184-0.269-2.433-0.457-3.818-0.457h-9.298%0Ac-0.909%2C0.173-1.869%2C0.274-2.91%2C0.274c-2.112%2C0-4.22-0.01-6.332-0.035c-2.641-0.036-5.276-0.117-7.911-0.233h-15.682H201.281%0Av-36.737v-9.978v-36.737h98.939c0.016%2C0%2C0.03-0.005%2C0.046-0.013c1.533-0.149%2C3.062-0.145%2C4.596-0.205%0Ac4.067-0.173%2C8.13-0.138%2C12.172%2C0.218h10.958h22.181c1.386%2C0%2C2.636-0.183%2C3.818-0.459c0.03%2C0%2C0.066%2C0%2C0.102%2C0%0Ac7.353%2C0%2C14.701-4.426%2C14.706-13.279c0-6.411%2C0.046-12.819%2C0.152-19.22c23.973%2C24.897%2C47.946%2C49.789%2C71.914%2C74.687%0AC416.893%2C240.525%2C392.919%2C265.423%2C368.946%2C290.314z%22%2F%3E%0A%3C%2Fsvg%3E");
			background-position:center;
			}
			.forwardbtn:hover{
			background-color:#328663;
			}
			#search{
			display:block;
			box-sizing:border-box;
			margin-left:auto;
			margin-right:auto;
			border-radius:13px;
			color:var(--tx1);
			font-family:merienda;
			background-color:var(--bg1);
			border:2px solid var(--bt1);
			outline:none;
			}
			#search.hidden{display:none;}
			/* suggestions under the search box */
			#sugg{display:none;box-sizing:border-box;margin:-10px auto 18px;border:2px solid var(--bt1);border-radius:13px;background-color:var(--bg1);color:var(--tx1);font-family:Verdana,sans-serif;padding:8px 0;max-width:94vw;}
			#sugg.show{display:block;}
			#sugg .sh{margin:2px 16px 6px;font-size:13px;font-weight:bold;color:var(--tx2);}
			#sugg .si{margin:0 16px 8px;font-size:14px;color:var(--tx1);}
			#sugg .si.egg{font-family:caveat,cursive;font-size:22px;font-weight:bold;color:var(--tx1);margin:4px 16px 10px;}
			#sugg a{display:block;padding:8px 16px;text-decoration:none;color:var(--tx1);border-top:1px solid var(--bt1);}
			#sugg a:hover,#sugg a.on{background-color:var(--bt1);}
			#sugg .st{display:block;font-size:16px;font-weight:bold;color:var(--lk1);}
			#sugg .ss{display:block;font-size:13px;color:var(--tx2);margin-top:2px;}
			/* while searching, the panels between the box and the results step aside */
			body.searching #messagebox,body.searching #updates,body.searching #myrig,body.searching #rigpick,body.searching #buttons{display:none !important;}
			#searching-note{display:none;text-align:center;font-family:Verdana,sans-serif;font-size:15px;color:var(--tx1);margin:0 auto 14px;}
			body.searching #searching-note{display:block;}
			#search-clear{background:none;border:0;padding:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font:inherit;}
			#search:focus{border-color:#0073e5;}
			#search::placeholder{color:var(--tx2);}
			#noresults{
			display:none;
			color:var(--tx2);
			text-align:center;
			font-family:merienda;
			}
			#noresults.show{display:block;}
			.hidden,.box.expanded .box-content.hidden{display:none;}
			hr{
			width:87%;
			margin-left:auto;
			margin-right:auto;
			background-color:var(--hr1);
			}
		}
		/* MOBILE STYLE */
		@media(min-width:1px) and (max-width:900px){
			.header{
			width:88.889vw;
			}
			.title{
			font-size:7.223vw;
			}
			#toggle{
			width:5.556vw;
			height:5.556vw;
			}
			#messagebox{
			width:88.89vw;
			margin-top:5.556vw;
			margin-bottom:5.556vw;
			}
			.messagetext{
			padding:3.8889vw 5.5556vw 3.8889vw;
			font-size:2.778vw;
			}
			#buttons{
			gap:2.223vw;
			}
			#sugg{width:88.89vw;}
			#search{
			width:88.89vw;
			margin-top:5.556vw;
			margin-bottom:3.334vw;
			padding:2.223vw 3.334vw;
			font-size:2.778vw;
			}
			#noresults{
			padding:3.334vw 0;
			font-size:2.778vw;
			}
			.buttons{
			width:16.667vw;
			padding:0.334vw 0;
			font-size:2.778vw;
			}
			#downloadbox{
			width:88.89vw;
			margin-top:5.556vw;
			margin-bottom:5.556vw;
			padding:3.334vw 0 5.556vw 0;
			}
			.category{
			padding:1.112vw 0 0 5.5556vw;
			font-size:2.778vw;
			}
			.row{
			padding:1.445vw 0 1.445vw 5.5556vw;
			}
			.downloadbtn{
			width:17.779vw;
			height:4.223vw;
			font-size:2.5555vw;
			margin-right:1.112vw;
			}
			.downloadsvg{
			width:2.89vw;
			height:2.89vw;
			margin-top:0.6667vw;
			margin-left:1.1111vw;
			margin-right:0.5555vw;
			}
			.forwardbtn{
			width:17.779vw;
			height:4.223vw;
			font-size:2.5555vw;
			margin-right:1.1111vw;
			}
			.forwardsvg{
			width:2.89vw;
			height:2.89vw;
			margin-top:0.6667vw;
			margin-left:1.1111vw;
			margin-right:0.5555vw;
			}
			.filename{
			font-size:2.778vw;
			}
			hr{
			height:1px;
			}
		}
		/* DESKTOP STYLE */
		@media(min-width:901px){
			.header{
			width:800px;
			}
			.title{
			font-size:65px;
			}
			#toggle{
			width:50px;
			height:50px;
			}
			#messagebox{
			width:800px;
			margin-top:50px;
			margin-bottom:50px;
			}
			.messagetext{
			padding:35px 50px 35px;
			font-size:25px;
			}
			#buttons{
			gap:20px;
			}
			#sugg{width:800px;}
			#search{
			width:800px;
			margin-top:40px;
			margin-bottom:30px;
			padding:14px 24px;
			font-size:23px;
			}
			#noresults{
			padding:30px 0;
			font-size:23px;
			}
			.buttons{
			width:150px;
			padding:3px 0;
			font-size:25px;
			}
			#downloadbox{
			width:800px;
			margin-top:50px;
			margin-bottom:50px;
			padding:30px 0 50px 0;
			}
			.category{
			padding:10px 0 0 50px;
			font-size: 25px;
			}
			.row{
			padding:13px 0 13px 50px;
			}
			.downloadbtn{
			width:160px;
			height:38px;
			font-size:23px;
			margin-right:10px;
			}
			.downloadsvg{
			width:26px;
			height:26px;
			margin-top:6px;
			margin-left:10px;
			margin-right:5px;
			}
			.filename{
			font-size:25px;
			}
			.forwardbtn{
			width:160px;
			height:38px;
			font-size:23px;
			margin-right:10px;
			}
			.forwardsvg{
			width:29px;
			height:29px;
			margin-top:4px;
			margin-left:13px;
			margin-right:5px;
			}
			hr{
			height:1px;
			}
		}
	</style>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/css.html'); ?>

<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
		(function () {
		const mode = localStorage.getItem('mode') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
		if (mode === 'dark') document.documentElement.classList.add('dark');
		document.addEventListener('DOMContentLoaded', () => {
			const toggleBtn = document.getElementById('toggle');
			const mql = window.matchMedia('(prefers-color-scheme: dark)');
			const setMode = (isDark) => {
			document.documentElement.classList.toggle('dark', isDark);
			localStorage.setItem('mode', isDark ? 'dark' : 'light');
			toggleBtn.innerHTML = isDark ? '<img src="/media/moon.svg" alt="">' : '<img src="/media/sun.svg" alt="">';
			};
			mql.addListener(e => setMode(e.matches));
			toggleBtn.addEventListener('click', () => setMode(!document.documentElement.classList.contains('dark')));
			toggleBtn.innerHTML = mode === 'dark' ? '<img src="/media/moon.svg" alt="">' : '<img src="/media/sun.svg" alt="">';
		});
		})();
	</script>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/acct.html'); ?>
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		.rm-btn{font-family:Verdana,sans-serif;font-weight:bold;font-size:16px;color:#fff;background-color:#0073e5;border-radius:999px;padding:10px 20px;cursor:pointer;margin:6px 0;}
		.rm-btn.ok{background-color:#1f7a52;}
		.rm-btn.stop{background-color:#d93025;}
		.rm-btn.ghost{display:inline-block;background-color:var(--bg2);color:var(--tx1) !important;border:2px solid var(--bt1);text-decoration:none !important;font-size:15px;padding:8px 16px;}
		.rm-glance{border-collapse:collapse;width:100%;margin:8px 0;font-size:15px;}
		.rm-glance th,.rm-glance td{text-align:left;padding:8px 6px;border-bottom:1px solid var(--bt1);vertical-align:top;}
		.rm-glance .meta{font-size:13px;}
		.rm-tag{white-space:nowrap;}
		@media(max-width:700px){
			.rm-glance tr:first-child{display:none;}
			.rm-glance tr{display:block;border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;margin:0 0 10px;}
			.rm-glance td{display:block;border:0;padding:3px 0;}
			.rm-glance td:nth-child(1){font-size:1.1em;}
			.rm-glance td:nth-child(3)::before{content:"Repacked by: ";color:var(--tx2);}
			.rm-glance td:nth-child(4)::before{content:"Service bulletins: ";color:var(--tx2);}
			.rm-glance .meta{display:inline;}
			.rm-glance br{display:none;}
			.rm-glance .meta::before{content:" \00b7  ";}
		}
		.rm-tag{display:inline-block;font-family:Verdana,sans-serif;font-size:12px;font-weight:bold;color:#fff;border-radius:999px;padding:1px 8px;margin-left:4px;vertical-align:1px;}
		.rm-tag.mand{background-color:#d93025;} .rm-tag.adv{background-color:#0073e5;} .rm-tag.old{background-color:#5f6368;}
		.rm-list{list-style:none;padding-left:0 !important;}
		.rm-list li{margin:0 0 10px;}
		.rm-sup,.rm-sup a,.rm-sup .meta{color:var(--tx2) !important;}
		.rm-refs h4{margin:10px 0 4px;}
		.rm-form label,.article form label{display:block;margin:8px 0;font-weight:bold;}
		.rm-rig{border:2px solid var(--bt1);border-radius:16px;padding:14px 18px;margin:14px 0;display:block;}
		.rm-rig h3{margin-top:0;}
		.rm-rig.rm-hl,.rm-new{border-color:#1f7a52;}
		.rm-due{font-family:Verdana,sans-serif;font-size:13px;font-weight:bold;color:#fff;background-color:#1f7a52;border-radius:999px;padding:2px 10px;vertical-align:3px;white-space:nowrap;}
		.rm-due.warn{background-color:#a15c00;}.rm-due.over{background-color:#d93025;}
		.rm-err{border-color:#d93025;}
		a.rm-btn{display:inline-block;text-decoration:none;}
		.rm-link{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;font:inherit;cursor:pointer;}
		.rm-hp{position:absolute;left:-9999px;}
		.rg-linked{border-left:4px solid #1f7a52;padding:4px 10px;margin:8px 0;}
		.rg-rec{border-top:1px solid var(--bt1);padding-top:8px;margin-top:10px;}
		.rg-rec h4{margin:4px 0 6px;font-size:17px;}
		.rg-scroll{overflow-x:auto;}
		.rg-info{border-collapse:collapse;margin:4px 0 10px;}.rg-info th{text-align:left;padding:2px 12px 2px 0;font-weight:600;vertical-align:top;}.rg-info td{padding:2px 0;}.rg-photos{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;}.rg-photo{display:flex;flex-direction:column;align-items:flex-start;gap:2px;font-size:13px;}.rg-photo img{width:140px;height:105px;object-fit:cover;border-radius:8px;border:1px solid var(--bt1);display:block;}.article form input[type=file]{width:100%;max-width:100%;box-sizing:border-box;}.rg-log{border-collapse:collapse;font-size:14px;}.rg-log th,.rg-log td{text-align:left;padding:3px 8px 3px 0;white-space:nowrap;}
		.rm-rig summary{cursor:pointer;margin-top:8px;color:var(--tx2);}
		.rg-mk{display:flex;flex-direction:column;gap:4px;}.rg-mk .rg-other{display:none;}.rg-mk:has(option.rg-o:checked) .rg-other{display:block;}
		.rm-gear{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px;}
		.article form select{display:block;width:100%;max-width:100%;box-sizing:border-box;font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}
		.article form input{font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}
	</style>
<?php if (!$p) { ?>
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		.filemeta{display:block;font-family:sans-serif;font-size:max(11px,0.55em);opacity:0.75;margin-top:2px;}
		.filemeta a{color:inherit;pointer-events:auto;text-decoration:underline;}
		.filemeta a:hover{opacity:1;color:#2f53bd;}
	</style>
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		h1.title{font-weight:bold;}
		.h1-sub{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;}
		#catbar{position:sticky;top:0;z-index:20;display:none;gap:8px;overflow-x:auto;scrollbar-width:none;background-color:var(--bg2);padding:8px 10px;margin-left:auto;margin-right:auto;box-sizing:border-box;}
		#catbar.show{display:flex;}
		#catbar::-webkit-scrollbar{display:none;}
		#catbar a{flex:none;font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx1);background-color:var(--bg1);border:2px solid var(--bt1);border-radius:999px;padding:5px 12px;white-space:nowrap;}
		#catbar a:hover,#catbar a.on{background-color:#0073e5;border-color:#0073e5;color:#fff;}
		#downloadbox .box,#myrig,#rigpick{scroll-margin-top:64px;}
		.category .cnt{font-weight:normal;opacity:0.7;}
		#downloadbox .category{color:var(--tx1);}
		.box.expanded .card{display:block;}
		.card{background-color:var(--bg2);border:2px solid var(--bt1);border-radius:16px;}
		.card .row{padding-left:0;}
		.card hr{width:100%;}
		.card-h{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 10px;border-bottom:2px solid var(--bt1);}
		.card-name{font-family:merienda;font-weight:bold;color:var(--tx1);}
		.sbb{font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#0073e5;border-radius:999px;white-space:nowrap;}
		.sbb.hot{background-color:#d93025;}
		.sbb.none{background-color:transparent;color:var(--tx2);border:1px solid var(--bt1);font-weight:normal;}
		a.sbb:hover{filter:brightness(1.15);}
		.card-more{display:block;font-family:Verdana,sans-serif;color:#004c9e;text-decoration:underline;}
		.dark .card-more{color:#8fc1ff;}
		#cat-most{border-bottom:3px solid var(--bt1);}
		#totop{position:fixed;right:16px;bottom:18px;z-index:30;display:none;font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#0073e5;border-radius:999px;padding:10px 16px;box-shadow:0 2px 8px rgba(0,0,0,.3);}
		#totop.show{display:block;}
		.panel{display:none;box-sizing:border-box;margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}
		.panel.on{display:block;}
		.ptitle{font-family:caveat;color:var(--tx1);text-align:center;}
		.psub{font-family:merienda;text-align:center;}
		.rigsvg{display:block;width:100%;max-width:520px;height:auto;margin:0 auto;}
		.rigsvg .hot{cursor:pointer;}
		.rs-can{fill:#0073e5;}
		.rs-cell{stroke:#fff;stroke-width:2;opacity:0.6;fill:none;}
		.rs-line{stroke:var(--tx2);stroke-width:1.2;fill:none;}
		.rs-con{fill:#5f6b7a;}
		.rs-strap{stroke:#2b2f36;stroke-width:7;stroke-linecap:round;fill:none;}
		.rs-aad{fill:#1f7a52;}
		.rs-dot{fill:#fff;}
		.rs-band{fill:#2b2f36;}
		.rs-alti{fill:#fff;stroke:#d93025;stroke-width:5;}
		.rs-needle{stroke:#2b2f36;stroke-width:3;stroke-linecap:round;}
		.rs-lead{stroke:var(--tx2);stroke-width:1.5;stroke-dasharray:3 3;}
		.rs-lab{font-family:Verdana,sans-serif;font-weight:bold;font-size:15px;fill:var(--tx1);text-anchor:middle;}
		.rs-l{text-anchor:start;}
		.rs-sm{font-size:13px;font-weight:normal;}
		.rigsvg .hot:hover .rs-can,.rigsvg .hot:hover .rs-con,.rigsvg .hot:hover .rs-aad,.rigsvg .hot:hover .rs-alti{filter:brightness(1.2);}
		.rigsvg .hot:hover .rs-lab,.rigsvg .hot:focus .rs-lab{fill:#0073e5;text-decoration:underline;}
		.tiles{display:flex;flex-wrap:wrap;justify-content:center;}
		.tile{font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx1);background-color:var(--bg2);border:2px solid var(--bt1);border-radius:999px;white-space:nowrap;}
		.tile:hover{background-color:#0073e5;border-color:#0073e5;color:#fff;}
		.rig-grid{display:grid;}
		.rig-f{display:flex;flex-direction:column;font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx2);}
		.rig-f select,.rig-f input{width:100%;box-sizing:border-box;min-width:0;font-family:merienda;color:var(--tx1);background-color:var(--bg2);border:2px solid var(--bt1);border-radius:10px;outline:none;}
		.rig-f select:focus,.rig-f input:focus{border-color:#0073e5;}
		.rig-f .rig-other,.rig-f .rig-model{margin-top:4px;}.rig-f .rig-other{display:none;}.rig-f .rig-other.on{display:block;}.rig-f .rig-model.off{display:none;}
		.rp-out{display:none;font-family:Verdana,sans-serif;border-radius:14px;color:#fff;background-color:#1f7a52;text-align:center;}
		.rp-out.show{display:block;}
		.rig-me{display:none;font-family:Verdana,sans-serif;border:2px solid var(--bt1);border-radius:14px;padding:10px 16px;margin:14px 0;}.rig-me.show{display:block;}
		.rig-me h3{margin:4px 0 8px;font-size:17px;}.rig-me ul{list-style:none;padding:0;margin:0;}.rig-me li{padding:8px 0;border-top:1px solid var(--bt1);font-size:15px;}
		.rig-me li.on b{color:var(--lk1);}.me-g,.me-k{color:var(--tx2);font-size:13px;}.me-due{font-size:12px;font-weight:bold;color:#fff;background:#1f7a52;border-radius:999px;padding:1px 8px;}.me-due.over{background:#d93025;}
		.rig-me .rbtn{margin-top:6px;font-size:13px;padding:4px 12px;}
		.rp-out.warn{background-color:#a15c00;}
		.rp-out.over{background-color:#d93025;}
		.rp-out b{display:block;}
		#rig-out h3{font-family:Verdana,sans-serif;color:var(--tx1);}
		#rig-out ul{list-style:none;}
		#rig-out li{font-family:merienda;border-top:1px solid var(--bt1);}
		#rig-out li a{color:#004c9e;text-decoration:underline;}
		.dark #rig-out li a{color:#8fc1ff;}
		#rig-out .rk{font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx2);}
		#rig-out .rmeta{display:block;font-family:Verdana,sans-serif;color:var(--tx2);}
		.tg{font-family:Verdana,sans-serif;font-weight:bold;border-radius:999px;color:#fff;background-color:#5f6b7a;white-space:nowrap;}
		.tg.mand{background-color:#d93025;}.tg.adv{background-color:#0073e5;}.tg.new{background-color:#a15c00;}.tg.old{background-color:#5f6368;}
		li.sup .rt{text-decoration:line-through;color:var(--tx2);}
		.rig-actions{display:flex;flex-wrap:wrap;justify-content:center;}
		.rbtn{font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#0073e5;border-radius:999px;cursor:pointer;}
		.rbtn:hover{background-color:#2f53bd;}
		.rbtn.ghost{background-color:var(--bt1);color:var(--tx1);}
		.rbtn.hide,.rig-open.hide{display:none;}
		.rm-box{display:none;border:2px dashed var(--bt1);border-radius:14px;}
		.rm-box.show{display:block;}
		.rm-box h3{font-family:Verdana,sans-serif;color:var(--tx1);}
		.rm-fields{display:grid;align-items:end;}
		.rm-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}
		.rm-msg{font-family:Verdana,sans-serif;font-weight:bold;}
		.rm-msg.ok{color:var(--ok);}.rm-msg.err{color:#d93025;}
		#rig-out li.more{display:none;}
		#rig-out.all li.more{display:list-item;}
		#rig-out .rmore{display:block;margin:8px auto 0;}
		.rig-note{font-family:Verdana,sans-serif;color:var(--tx2);}
		.rig-open{margin-bottom:22px;}
		@media(max-width:900px){
			#catbar{width:100%;}
			#catbar a{font-size:3.4vw;}
			#downloadbox .category{font-size:4.6vw;padding-top:4vw;}
			#downloadbox #cat-most .category{padding-top:0;}
			.card{margin:2.5vw 3.3vw 0;padding:1.5vw 3vw 2vw;}
			.card-h{padding:1vw 0 1.5vw;margin-bottom:0.5vw;}
			.card-name{font-size:3.6vw;}
			.sbb{font-size:2.5vw;padding:0.6vw 2.2vw;}
			.card-more{font-size:2.7vw;padding-top:1.5vw;}
			.panel{width:88.89vw;margin-top:5.556vw;margin-bottom:5.556vw;padding:3.8889vw 4.4vw;}
			.ptitle{font-size:7vw;}
			.psub{font-size:2.9vw;margin-bottom:2vw;}
			.tiles{gap:1.8vw;margin-top:2vw;}
			.tile{font-size:3.1vw;padding:1.2vw 3vw;}
			.rig-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:2.2vw;}
			.rig-f{font-size:2.7vw;gap:0.8vw;}
			.rig-f select,.rig-f input{font-size:3.2vw;padding:1.4vw 1.6vw;min-height:9vw;}
			.rp-out{font-size:3.2vw;padding:2.5vw;margin-top:3vw;}
			.rp-out b{font-size:4.4vw;}
			#rig-out h3{font-size:3.6vw;margin-top:3.5vw;}
			#rig-out li{font-size:3vw;padding:1.6vw 0;}
			#rig-out .rk,#rig-out .rmeta{font-size:2.5vw;}
			.tg{font-size:2.3vw;padding:0.3vw 1.6vw;margin-left:1vw;}
			.rig-actions{gap:2vw;margin-top:3.5vw;}
			.rbtn{font-size:3vw;padding:2vw 3.4vw;}
			.rig-note{font-size:2.4vw;margin-top:3vw;}
			.rm-box{padding:3vw;margin-top:3.5vw;}.rm-box h3{font-size:3.6vw;}.rm-fields{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:2.2vw;margin-top:2vw;}.rm-fields label:nth-of-type(3){grid-column:1/-1;}.rm-fields .rbtn{grid-column:1/-1;}.rm-msg{font-size:2.9vw;margin-top:2vw;}
		}
		@media(min-width:901px){
			#catbar{width:800px;flex-wrap:wrap;justify-content:center;border-radius:0 0 14px 14px;gap:6px;}
			#catbar a{font-size:15px;padding:5px 11px;}
			#downloadbox .category{font-size:30px;padding-top:28px;}
			#downloadbox #cat-most .category{padding-top:0;}
			.card{margin:16px 30px 0;padding:8px 22px 14px;}
			.card-h{padding:6px 0 8px;margin-bottom:4px;}
			.card-name{font-size:24px;}
			.sbb{font-size:13px;padding:4px 12px;}
			.card-more{font-size:15px;padding-top:8px;}
			.panel{width:800px;margin-top:50px;margin-bottom:50px;padding:30px 50px;}
			.ptitle{font-size:48px;}
			.psub{font-size:19px;margin-bottom:14px;}
			.tiles{gap:10px;margin-top:14px;}
			.tile{font-size:17px;padding:7px 16px;}
			.rig-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;}
			.rig-f{font-size:14px;gap:5px;}
			.rig-f select,.rig-f input{font-size:16px;padding:8px 10px;}
			.rp-out{font-size:17px;padding:14px;margin-top:20px;}
			.rp-out b{font-size:26px;}
			#rig-out h3{font-size:20px;margin-top:22px;}
			#rig-out li{font-size:17px;padding:9px 0;}
			#rig-out .rk,#rig-out .rmeta{font-size:13px;}
			.tg{font-size:12px;padding:2px 9px;margin-left:8px;}
			.rig-actions{gap:12px;margin-top:22px;}
			.rbtn{font-size:15px;padding:10px 18px;}
			.rig-note{font-size:13px;margin-top:18px;}
			.rm-box{padding:16px 20px;margin-top:20px;}.rm-box h3{font-size:20px;}.rm-box .rig-note{margin-top:6px;}.rm-fields{grid-template-columns:1fr 1fr 1.4fr;gap:12px;margin-top:12px;}.rm-fields .rbtn{grid-column:1/-1;justify-self:center;}.rm-msg{font-size:15px;margin-top:10px;}
		}
	</style>
<?php } ?>
</head>

<body class="sub">

<header id="header">
<div class="header">
<a href="/"><b class="title" draggable="false">SkyManuals.com</b></a>
<div class="hdr-r"><a href="/my/#signin" class="signin-link">Sign in</a><a href="/support/" class="support-pill">&#9829; Support</a><button id="toggle" aria-label="Switch between light and dark mode"><img src="/media/sun.svg" alt=""></button></div>
</div>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/nav.html'); ?>
</header>

<main class="article">
<?php echo $view; ?>
</main>
<?php if (!$p) { ?>
<section id="myrig" class="panel">
<h2 class="ptitle">&#9733; My Rig</h2>
<p class="psub">Pick your gear once. We remember it on this device and show your manuals, every service bulletin that mentions your gear, and when your reserve repack is due.</p>
<div id="rig-me" class="rig-me"></div>
<p class="rig-note rig-open">Already getting repack reminders, or does your rigger keep your records here? <a href="/myrig/#signin">Open My Rig</a></p>
<div class="rig-grid"><label class="rig-f"><span>Container</span><select data-part="container"><option value="">Choose&hellip;</option><option value="aerodyne-icon" data-dl="hmm-container-5">Aerodyne Icon</option><option value="mk:Basik Air Concept">Basik Air Concept</option><option value="butler-emergency-parachute">Butler emergency parachute</option><option value="firebird-evo">Firebird EVO</option><option value="jump-shack-racer" data-dl="hmm-container-6">Jump Shack Racer</option><option value="mars-real-x">MarS Real-X</option><option value="mirage-g3" data-dl="hmm-container-1">Mirage G3</option><option value="mirage-g4" data-dl="hmm-container-1">Mirage G4</option><option value="para-phernalia-softie">Para-Phernalia Softie</option><option value="mk:Parachutes de France" data-dl="hmm-container-7">Parachutes de France</option><option value="paratec-next">Paratec NEXT</option><option value="peregrine-falkyn" data-dl="hmm-container-8">Peregrine Falkyn</option><option value="peregrine-glide" data-dl="hmm-container-8">Peregrine Glide</option><option value="rigging-innovations-curv" data-dl="hmm-container-4">Rigging Innovations Curv</option><option value="rigging-innovations-telesis-2" data-dl="hmm-container-4">Rigging Innovations Telesis 2</option><option value="mk:Strong (Paradigm)">Strong (Paradigm)</option><option value="sun-path-javelin-odyssey" data-dl="hmm-container-0">Sun Path Javelin Odyssey</option><option value="upt-vector-3-micron" data-dl="hmm-container-2">UPT Vector 3 / Micron</option><option value="velocity-infinity" data-dl="hmm-container-3">Velocity Infinity</option><option value="wings">Wings</option><option value="other">Other (not listed)</option></select><input type="text" class="rig-other" id="rig-other-container" maxlength="60" placeholder="Maker and model" aria-label="Container: maker and model"><input type="text" class="rig-model" id="rig-model-container" maxlength="60" autocomplete="off" placeholder="Model (pick or type)" aria-label="Container model"></label><label class="rig-f"><span>Main canopy</span><select data-part="main"><option value="">Choose&hellip;</option><option value="aerodyne-main-karma-pilot-and-others" data-dl="hmm-main-1">Aerodyne main (Karma, Pilot and others)</option><option value="mk:Atair" data-dl="hmm-main-5">Atair</option><option value="mk:Firebird">Firebird</option><option value="mk:Flight Concepts">Flight Concepts</option><option value="fluid-wings-main" data-dl="hmm-main-3">Fluid Wings main</option><option value="icarus-main-safire-crossfire" data-dl="hmm-main-2">Icarus main (Safire, Crossfire)</option><option value="jyro-main-leia-petra-failsmart">JYRO main (Leia, Petra, FailSmart)</option><option value="mk:MarS">MarS</option><option value="mk:Parachute Systems">Parachute Systems</option><option value="mk:Paraflite">Paraflite</option><option value="mk:Paratec">Paratec</option><option value="performance-designs-main" data-dl="hmm-main-0">Performance Designs main</option><option value="precision-main-nitron-fusion-xaos" data-dl="hmm-main-4">Precision main (Nitron, Fusion, Xaos)</option><option value="mk:Squirrel">Squirrel</option><option value="mk:Strong (Paradigm)">Strong (Paradigm)</option><option value="mk:UPT">UPT</option><option value="other">Other (not listed)</option></select><input type="text" class="rig-other" id="rig-other-main" maxlength="60" placeholder="Maker and model" aria-label="Main canopy: maker and model"><input type="text" class="rig-model" id="rig-model-main" maxlength="60" autocomplete="off" placeholder="Model (pick or type)" aria-label="Main canopy model"></label><label class="rig-f"><span>Reserve canopy</span><select data-part="reserve"><option value="">Choose&hellip;</option><option value="aerodyne-smart-reserve" data-dl="hmm-reserve-1">Aerodyne Smart reserve</option><option value="mk:Butler Parachute Systems">Butler Parachute Systems</option><option value="mk:Firebird">Firebird</option><option value="mk:Flight Concepts">Flight Concepts</option><option value="mk:Icarus Canopies (NZ Aerosports)" data-dl="hmm-reserve-3">Icarus Canopies (NZ Aerosports)</option><option value="mars-witty-reserve">MarS Witty reserve</option><option value="mk:Para-Phernalia">Para-Phernalia</option><option value="mk:Parachute Systems">Parachute Systems</option><option value="mk:Paraflite">Paraflite</option><option value="paratec-speed-2000-reserve">Paratec Speed 2000 reserve</option><option value="performance-designs-reserve-pd-reserve-optimum" data-dl="hmm-reserve-0">Performance Designs reserve (PD Reserve, Optimum)</option><option value="precision-reserve-raven-r-max" data-dl="hmm-reserve-2">Precision reserve (Raven, r-Max)</option><option value="mk:Strong (Paradigm)">Strong (Paradigm)</option><option value="mk:UPT">UPT</option><option value="other">Other (not listed)</option></select><input type="text" class="rig-other" id="rig-other-reserve" maxlength="60" placeholder="Maker and model" aria-label="Reserve canopy: maker and model"><input type="text" class="rig-model" id="rig-model-reserve" maxlength="60" autocomplete="off" placeholder="Model (pick or type)" aria-label="Reserve canopy model"></label><label class="rig-f"><span>AAD</span><select data-part="aad"><option value="">Choose&hellip;</option><option value="cypres-2" data-dl="hmm-aad-0">CYPRES 2</option><option value="cypres-2-expert-25" data-dl="hmm-aad-0">CYPRES 2 Expert 25</option><option value="mk:FXC" data-dl="hmm-aad-3">FXC</option><option value="mars-m2" data-dl="hmm-aad-2">MarS m2</option><option value="mars-m2-multi" data-dl="hmm-aad-2">MarS m2 Multi</option><option value="vigil-2" data-dl="hmm-aad-1">Vigil 2+</option><option value="vigil-2-multi" data-dl="hmm-aad-1">Vigil 2+ Multi</option><option value="vigil-2-xtreme" data-dl="hmm-aad-1">Vigil 2+ Xtreme</option><option value="vigil-cuatro" data-dl="hmm-aad-1">Vigil Cuatro</option><option value="other">Other (not listed)</option></select><input type="text" class="rig-other" id="rig-other-aad" maxlength="60" placeholder="Maker and model" aria-label="AAD: maker and model"><input type="text" class="rig-model" id="rig-model-aad" maxlength="60" autocomplete="off" placeholder="Model (pick or type)" aria-label="AAD model"></label><label class="rig-f"><span>Altimeter</span><select data-part="altimeter"><option value="">Choose&hellip;</option><option value="alti-2-atlas">Alti-2 Atlas</option><option value="alti-2-juno">Alti-2 Juno</option><option value="alti-2-n3">Alti-2 N3</option><option value="alti-2-neptune-2">Alti-2 Neptune 2</option><option value="fds-coloralti-3">FDS ColorAlti 3</option><option value="fds-digialti-3">FDS DigiAlti 3</option><option value="fds-metaalti">FDS MetaAlti</option><option value="fds-sirenalti">FDS SirenAlti</option><option value="fds-sonoalti-3v-4v">FDS SonoAlti 3V / 4V</option><option value="fds-voxalti">FDS VoxAlti</option><option value="l-b-alfa">L&amp;B Alfa</option><option value="l-b-ares-ii">L&amp;B Ares II</option><option value="l-b-echo">L&amp;B Echo</option><option value="l-b-optima-i">L&amp;B Optima I</option><option value="l-b-optima-ii">L&amp;B Optima II</option><option value="l-b-protrack-i">L&amp;B Protrack I</option><option value="l-b-protrack-ii">L&amp;B Protrack II</option><option value="l-b-quattro">L&amp;B Quattro</option><option value="l-b-solo-i">L&amp;B Solo I</option><option value="l-b-solo-ii">L&amp;B Solo II</option><option value="l-b-viso-ii">L&amp;B Viso II</option><option value="parasport-aloxsl">Parasport AloXsl</option><option value="parasport-altitron">Parasport Altitron</option><option value="parasport-altixl">Parasport AltiXL</option><option value="parasport-neoxs">Parasport NeoXs</option></select></label><datalist id="hmm-container-0"><option value="Javelin Odyssey"><option value="Javelin"></datalist><datalist id="hmm-container-1"><option value="G4"><option value="G3"></datalist><datalist id="hmm-container-2"><option value="Vector 3"><option value="Micron"><option value="Sigma Tandem"></datalist><datalist id="hmm-container-3"><option value="Infinity"></datalist><datalist id="hmm-container-4"><option value="Curv"><option value="Telesis 2"><option value="Voodoo"><option value="Talon"></datalist><datalist id="hmm-container-5"><option value="Icon"></datalist><datalist id="hmm-container-6"><option value="Racer"><option value="Racer Elite"></datalist><datalist id="hmm-container-7"><option value="Atom"><option value="Atom Axis"><option value="Atom Millennium"></datalist><datalist id="hmm-container-8"><option value="Glide"><option value="Falkyn"></datalist><datalist id="hmm-main-0"><option value="Sabre3"><option value="Sabre2"><option value="Sabre"><option value="Pulse"><option value="Spectre"><option value="Silhouette"><option value="Storm"><option value="Navigator"><option value="Lightning"><option value="Katana"><option value="Stiletto"><option value="Velocity"><option value="Comp Velocity"><option value="Valkyrie"><option value="Peregrine"><option value="Horizon"></datalist><datalist id="hmm-main-1"><option value="Pilot"><option value="Pilot7"><option value="Mamba"><option value="Sensei"><option value="Karma"></datalist><datalist id="hmm-main-2"><option value="Safire 3"><option value="Safire 2"><option value="Crossfire 3"><option value="Crossfire 2"><option value="Petra"><option value="Leia"><option value="JFX2"><option value="Omni"><option value="Xaos-21"><option value="Xaos-27"></datalist><datalist id="hmm-main-3"><option value="Helix"><option value="HK2"><option value="Airwolf"><option value="Gangster"><option value="Prime"></datalist><datalist id="hmm-main-4"><option value="Fusion"><option value="Nitron"><option value="Xtreme"></datalist><datalist id="hmm-main-5"><option value="Cobalt"><option value="Hurricane"><option value="Radical"><option value="Impulse"></datalist><datalist id="hmm-reserve-0"><option value="Optimum"><option value="PD Reserve"></datalist><datalist id="hmm-reserve-1"><option value="Smart"><option value="Smart LPV"></datalist><datalist id="hmm-reserve-2"><option value="Raven"><option value="Micro Raven"><option value="R-Max"></datalist><datalist id="hmm-reserve-3"><option value="Icarus Reserve"><option value="Nano"></datalist><datalist id="hmm-aad-0"><option value="CYPRES 2"><option value="CYPRES 2 Expert"><option value="CYPRES Speed"></datalist><datalist id="hmm-aad-1"><option value="Vigil 2+"><option value="Vigil Cuatro"><option value="Vigil 2+ Multi"><option value="Vigil 2+ Xtreme"></datalist><datalist id="hmm-aad-2"><option value="MarS m2"><option value="MarS m2 Multi"></datalist><datalist id="hmm-aad-3"><option value="FXC 12000"></datalist>
<label class="rig-f"><span>Last reserve repack</span><input type="date" id="rp-date"></label></div>
<div id="rp-out" class="rp-out"></div>
<p class="rig-note rp-tip">Repacked early or rode your reserve? Just change the date: the 180 days start over.</p>
<form id="rm-form" class="rm-box" novalidate>
<h3>&#9993; Email me before it's due</h3>
<p class="rig-note">We'll email you 30 days, 7 days and 1 day before your repack is due. You confirm by email first, and every email has a one-click unsubscribe. Have more than one rig? Sign up each one with the same email and give it a name. <a href="/privacy/" target="_blank" rel="noopener">Privacy</a></p>
<div class="rm-fields"><label class="rig-f"><span>Rig name</span><input type="text" id="rm-label" maxlength="40" placeholder="Sport rig"></label>
<label class="rig-f"><span>First name</span><input type="text" id="rm-name" maxlength="60" autocomplete="given-name" required></label>
<label class="rig-f"><span>Email</span><input type="email" id="rm-email" maxlength="120" autocomplete="email" required></label>
<label class="rm-hp" aria-hidden="true">Website <input type="text" id="rm-web" tabindex="-1" autocomplete="off"></label>
<button type="submit" class="rbtn" id="rm-go">Send me reminders</button></div>
<p id="rm-msg" class="rm-msg" role="status"></p>
</form>
<div id="rig-out"></div>
<div class="rig-actions"><button type="button" id="rig-ics" class="rbtn">&#128197; Add repack reminder to my calendar</button><button type="button" id="rig-share" class="rbtn">&#128279; Copy link to my rig</button><button type="button" id="rig-clear" class="rbtn ghost">Clear</button></div>
<p class="rig-note">Reserve repack: in the US a reserve must have been packed by a certificated rigger within the last 180 days (FAA 14 CFR 105.43). Other countries set their own limits, and an AAD has its own service schedule in its manual.</p>
<script type="application/json" id="rigdata">{"opts":{"container":[{"id":"aerodyne-icon","label":"Aerodyne Icon","maker":"aerodyne","kw":["icon"],"nx":[],"docs":[["Aerodyne Icon","download/sport/Aerodyne.pdf"]]},{"id":"butler-emergency-parachute","label":"Butler emergency parachute","maker":"butler","kw":["butler"],"nx":[],"docs":[["User Guide for Butler Emergency Parachute Systems","download/sport/butler/User Guide for Butler Emergency Parachute Systems.pdf"],["High Altitude Emergency Parachute System User Guide","download/sport/butler/High Altitude Emergency Parachute System User Guide.pdf"],["Butler Fixed Tether Harness User Guide","download/sport/butler/Butler Fixed Tether Harness User Guide.pdf"],["User Guide for Aerobatic Cross-over Harness","download/sport/butler/User Guide for Aerobatic Cross-over Harness.pdf"]]},{"id":"firebird-evo","label":"Firebird EVO","maker":"firebird","kw":["firebird","evo"],"nx":[],"docs":[["EVO Manual (EVO harness-container and RUSH reserve, with SAFE appendix)","https://www.flyfirebird.com/support/documents/evo-user-manual-safe-appdx"],["EVO / RUSH Equipment Handbook (archived)","https://www.flyfirebird.com/support/documents/usrmanual-evosport-11-12-19"],["EVO / RUSH Manual, German TSO labels","https://www.flyfirebird.com/support/documents/evo"]]},{"id":"jump-shack-racer","label":"Jump Shack Racer","maker":"jump-shack","kw":["racer"],"nx":[],"docs":[["Jump Shack Racer 2k3","download/sport/Racer 2k3.pdf"]]},{"id":"mars-real-x","label":"MarS Real-X","maker":"mars","kw":["mars","real-x","realx"],"nx":[],"docs":[["REAL-X User Manual and Packing Instructions (P-001-05)","download/sport/mars/REAL-X User Manual and Packing Instructions (P-001-05).pdf"],["RAX (RSL) automatic reserve opening system, User Manual (P-002-21)","download/sport/mars/RAX (RSL) automatic reserve opening system, User Manual (P-002-21).pdf"]]},{"id":"mirage-g3","label":"Mirage G3","maker":"mirage","kw":["g3","mirage"],"nx":[],"docs":[["Mirage G3","download/sport/Mirage G3.pdf"]]},{"id":"mirage-g4","label":"Mirage G4","maker":"mirage","kw":["g4","mirage"],"nx":[],"docs":[["Mirage G4.1","download/sport/Mirage G4.1.pdf"],["Mirage Trap System","download/sport/Mirage Trap System.pdf"]]},{"id":"para-phernalia-softie","label":"Para-Phernalia Softie","maker":"para-phernalia","kw":["softie","para-phernalia"],"nx":[],"docs":[["Softie Emergency Parachutes Owner's Manual and Packing Instructions","download/sport/para-phernalia/Softie Emergency Parachutes Owners Manual and Packing Instructions.pdf"]]},{"id":"paratec-next","label":"Paratec NEXT","maker":"paratec","kw":["paratec","next century","next"],"nx":[],"docs":[["NEXT Century Harness/Container Owner's Manual","download/sport/paratec/NEXT Century Harness-Container Owners Manual.pdf"]]},{"id":"peregrine-falkyn","label":"Peregrine Falkyn","maker":"peregrine","kw":["falkyn"],"nx":[],"docs":[["Peregrine Falkyn","download/sport/Peregrine Falkyn.pdf"]]},{"id":"peregrine-glide","label":"Peregrine Glide","maker":"peregrine","kw":["glide"],"nx":[],"docs":[["Peregrine Glide","download/sport/Glide Peregrin.pdf"],["Peregrine Glide ACE RSL","download/sport/Glide ACE.pdf"]]},{"id":"rigging-innovations-curv","label":"Rigging Innovations Curv","maker":"rigging-innovations","kw":["curv"],"nx":[],"docs":[["Rigging Innovations Curv 2.0","download/sport/Rigging Innovations Curv 2.0.pdf"]]},{"id":"rigging-innovations-telesis-2","label":"Rigging Innovations Telesis 2","maker":"rigging-innovations","kw":["telesis"],"nx":[],"docs":[["Rigging Innovations Telesis 2","download/sport/Rigging Innovations Telesis 2.pdf"]]},{"id":"sun-path-javelin-odyssey","label":"Sun Path Javelin Odyssey","maker":"sun-path","kw":["javelin","odyssey"],"nx":[],"docs":[["Sun Path Javelin Odyssey","download/sport/SunPath.pdf"],["Sun Path Split Collins Lanyard","download/sport/SunPath Split Collins Lanyard.pdf"]]},{"id":"upt-vector-3-micron","label":"UPT Vector 3 / Micron","maker":"upt","kw":["vector","micron","v3"],"nx":["tandem","sigma","student"],"docs":[["UPT Vector 3","download/sport/UPT Vector 3.pdf"],["UPT Mutant Harness","download/sport/UPT Mutant Harness.pdf"],["UPT Reserve Packing","download/sport/UPT Reserve Packing.pdf"]]},{"id":"velocity-infinity","label":"Velocity Infinity","maker":"velocity","kw":["infinity"],"nx":[],"docs":[["Velocity Infinity","download/sport/Infinity.pdf"]]},{"id":"wings","label":"Wings","maker":"wings","kw":["wings"],"nx":["tandem"],"docs":[["Wings (Sunrise Mfg.)","download/sport/Wings.pdf"],["Wings Reserve Assembly, Packing and Closing","download/sport/Wings Reserve Assembly and Packing.pdf"]]}],"main":[{"id":"aerodyne-main-karma-pilot-and-others","label":"Aerodyne main (Karma, Pilot and others)","maker":"aerodyne","kw":["karma","pilot","main canop"],"nx":[],"docs":[["Aerodyne Karma Canopy","download/sport/Aerodyne Karma.pdf"],["Aerodyne Main Canopy Packing Manual","download/main/Aerodyne Main Canopy Packing.pdf"]]},{"id":"fluid-wings-main","label":"Fluid Wings main","maker":"fluid-wings","kw":["fluid wings","fluidwings","hk","gangster","airwolf","nx2","prime"],"nx":[],"docs":[["Fluidwings General Parachute Owner's Manual (FW-OM-GEN-001)","download/main/fluid-wings/Fluidwings General Parachute Owners Manual (FW-OM-GEN-001).pdf"]]},{"id":"icarus-main-safire-crossfire","label":"Icarus main (Safire, Crossfire)","maker":"icarus","kw":["icarus","safire","crossfire"],"nx":[],"docs":[["Safire 3 Modification Guide (brake tab installation)","download/main/icarus/Safire 3 Modification Guide (brake tab installation).pdf"],["Safire 3 Linemap (example, large)","download/main/icarus/Safire 3 Linemap (example, large).pdf"]]},{"id":"jyro-main-leia-petra-failsmart","label":"JYRO main (Leia, Petra, FailSmart)","maker":"jyro","kw":["jyro","leia","petra","failsmart","nz aerosports"],"nx":[],"docs":[["Line Trim and Offset Guide: No Stabilizer Stop (A-B offset measuring)","download/main/jyro/Line Trim and Offset Guide No Stabilizer Stop (A-B offset measuring).pdf"],["Stabilizer Slack and Line Trim Guide: 2 Stops","download/main/jyro/Stabilizer Slack and Line Trim Guide 2 Stops.pdf"]]},{"id":"performance-designs-main","label":"Performance Designs main","maker":"performance-designs","kw":["pd","performance designs"],"nx":[],"docs":[["PD Main Canopy Owner's Manual","download/main/PD Main Owners Manual.pdf"],["Performance Designs Main Packing Instructions","download/main/Packing Instructions.pdf"],["Performance Designs RDS Instructions","download/main/RDS Instructions.pdf"]]},{"id":"precision-main-nitron-fusion-xaos","label":"Precision main (Nitron, Fusion, Xaos)","maker":"precision","kw":["precision","nitron","fusion","xaos","synergy"],"nx":[],"docs":[["Ram-Air Parachute Owners' Manual and Packing Instructions (Precision Flight Manual v5)","download/main/precision/Ram-Air Parachute Owners Manual and Packing Instructions (Precision Flight Manual v5).pdf"]]}],"reserve":[{"id":"aerodyne-smart-reserve","label":"Aerodyne Smart reserve","maker":"aerodyne","kw":["smart"],"nx":[],"docs":[["Aerodyne Smart Reserve","download/sport/Aerodyne Smart Reserve.pdf"]]},{"id":"mars-witty-reserve","label":"MarS Witty reserve","maker":"mars","kw":["witty","wp ","mars"],"nx":[],"docs":[["WITTY PLUS WP 110 to 310 Reserve Parachute, Technical Description and Packing Instructions (P-011-96)","download/sport/mars/WITTY PLUS WP 110 to 310 Reserve Parachute, Technical Description and Packing Instructions.pdf"],["PZS-92 Reserve Parachute, Technical Description and Packing Instructions","download/sport/mars/PZS-92 Reserve Parachute, Technical Description and Packing Instructions.pdf"]]},{"id":"paratec-speed-2000-reserve","label":"Paratec Speed 2000 reserve","maker":"paratec","kw":["speed 2000","paratec"],"nx":[],"docs":[["Speed 2000 Reserve Owner's Manual (Owners Manual / Betriebshandbuch, English and German)","download/sport/paratec/Speed 2000 Reserve Owners Manual (Owners Manual - Betriebshandbuch, English and German).pdf"]]},{"id":"performance-designs-reserve-pd-reserve-optimum","label":"Performance Designs reserve (PD Reserve, Optimum)","maker":"performance-designs","kw":["pd reserve","optimum"],"nx":[],"docs":[["PD Reserve Owner's Manual","download/main/PD Reserve Owners Manual.pdf"]]},{"id":"precision-reserve-raven-r-max","label":"Precision reserve (Raven, r-Max)","maker":"precision","kw":["precision","raven","r-max","rmax"],"nx":[],"docs":[["Ram-Air Parachute Owners' Manual and Packing Instructions (Precision Flight Manual v5)","download/main/precision/Ram-Air Parachute Owners Manual and Packing Instructions (Precision Flight Manual v5).pdf"],["Owner's Manual Raven & Falcon","download/main/precision/Owners Manual Raven & Falcon.pdf"]]}],"aad":[{"id":"cypres-2","label":"CYPRES 2","maker":"cypres","kw":["cypres"],"nx":[],"docs":[["CYPRES 2","download/aad/Cypres 2.pdf"],["CYPRES 2 Quick Guide","download/aad/Cypres 2 Quick Guide.pdf"],["CYPRES Rigging Tips","download/aad/Cypres Rigging Tips.pdf"]]},{"id":"cypres-2-expert-25","label":"CYPRES 2 Expert 25","maker":"cypres","kw":["cypres","expert"],"nx":[],"docs":[["CYPRES 2 Expert 25","download/aad/Cypres 2 Expert 25.pdf"],["CYPRES Rigging Tips","download/aad/Cypres Rigging Tips.pdf"]]},{"id":"mars-m2","label":"MarS m2","maker":"m2","kw":["m2"],"nx":[],"docs":[["MarS M2","download/aad/M2.pdf"]]},{"id":"mars-m2-multi","label":"MarS m2 Multi","maker":"m2","kw":["m2","multi"],"nx":[],"docs":[["MarS M2 Multi","download/aad/M2 Multi.pdf"]]},{"id":"vigil-2","label":"Vigil 2+","maker":"vigil","kw":["vigil 2+","vigil ii","2+"],"nx":[],"docs":[["Vigil 2+","download/aad/Vigil 2+.pdf"],["Vigil Reserve Closing Loop Instructions","download/aad/Vigil Reserve Closing Loop.pdf"]]},{"id":"vigil-cuatro","label":"Vigil Cuatro","maker":"vigil","kw":["cuatro"],"nx":[],"docs":[["Vigil Cuatro","download/aad/Vigil Cuatro.pdf"],["Vigil Reserve Closing Loop Instructions","download/aad/Vigil Reserve Closing Loop.pdf"]]},{"id":"vigil-2-multi","label":"Vigil 2+ Multi","maker":"vigil","kw":["multi","2+"],"nx":[],"docs":[["Vigil 2+ Multi","download/aad/Vigil 2+ Multi.pdf"],["Vigil Reserve Closing Loop Instructions","download/aad/Vigil Reserve Closing Loop.pdf"]]},{"id":"vigil-2-xtreme","label":"Vigil 2+ Xtreme","maker":"vigil","kw":["xtreme","2+"],"nx":[],"docs":[["Vigil 2+ Xtreme","download/aad/Vigil 2+ Xtreme.pdf"],["Vigil Reserve Closing Loop Instructions","download/aad/Vigil Reserve Closing Loop.pdf"]]}],"altimeter":[{"id":"alti-2-atlas","label":"Alti-2 Atlas","maker":"alti-2","kw":["atlas"],"nx":[],"docs":[["Alti2 Atlas","download/altimeter/Alti2 Atlas.pdf"]]},{"id":"alti-2-juno","label":"Alti-2 Juno","maker":"alti-2","kw":["juno"],"nx":[],"docs":[["Alti-2 Juno","download/altimeter/Alti2 Juno.pdf"]]},{"id":"alti-2-n3","label":"Alti-2 N3","maker":"alti-2","kw":["n3"],"nx":[],"docs":[["Alti2 N3","download/altimeter/Alti2 N3.pdf"]]},{"id":"alti-2-neptune-2","label":"Alti-2 Neptune 2","maker":"alti-2","kw":["neptune"],"nx":[],"docs":[["Alti2 Neptune 2","download/altimeter/Alti2 Neptune 2.pdf"]]},{"id":"l-b-alfa","label":"L&B Alfa","maker":"larsen-brusgaard","kw":["alfa"],"nx":[],"docs":[["LB Alfa","download/altimeter/LB Alfa.pdf"]]},{"id":"l-b-ares-ii","label":"L&B Ares II","maker":"larsen-brusgaard","kw":["ares ii"],"nx":[],"docs":[["LB Ares II","download/altimeter/LB Ares II.pdf"]]},{"id":"l-b-echo","label":"L&B Echo","maker":"larsen-brusgaard","kw":["echo"],"nx":[],"docs":[["LB Echo","download/altimeter/LB Echo.pdf"]]},{"id":"l-b-optima-i","label":"L&B Optima I","maker":"larsen-brusgaard","kw":["optima i"],"nx":[],"docs":[["LB Optima I","download/altimeter/LB Optima I.pdf"]]},{"id":"l-b-optima-ii","label":"L&B Optima II","maker":"larsen-brusgaard","kw":["optima ii"],"nx":[],"docs":[["LB Optima II","download/altimeter/LB Optima II.pdf"]]},{"id":"l-b-protrack-i","label":"L&B Protrack I","maker":"larsen-brusgaard","kw":["protrack i"],"nx":[],"docs":[["LB Protrack I","download/altimeter/LB Protrack I.pdf"]]},{"id":"l-b-protrack-ii","label":"L&B Protrack II","maker":"larsen-brusgaard","kw":["protrack ii"],"nx":[],"docs":[["LB Protrack II","download/altimeter/LB Protrack II.pdf"]]},{"id":"l-b-quattro","label":"L&B Quattro","maker":"larsen-brusgaard","kw":["quattro"],"nx":[],"docs":[["LB Quattro","download/altimeter/LB Quattro.pdf"]]},{"id":"l-b-solo-i","label":"L&B Solo I","maker":"larsen-brusgaard","kw":["solo i"],"nx":[],"docs":[["LB Solo I","download/altimeter/LB Solo I.pdf"]]},{"id":"l-b-solo-ii","label":"L&B Solo II","maker":"larsen-brusgaard","kw":["solo ii"],"nx":[],"docs":[["LB Solo II","download/altimeter/LB Solo II.pdf"]]},{"id":"l-b-viso-ii","label":"L&B Viso II","maker":"larsen-brusgaard","kw":["viso ii"],"nx":[],"docs":[["LB Viso II","download/altimeter/LB Viso II.pdf"]]},{"id":"parasport-altixl","label":"Parasport AltiXL","maker":"parasport","kw":["altixl"],"nx":[],"docs":[["Parasport AltiXl","download/altimeter/Parasport  AltiXl.pdf"]]},{"id":"parasport-aloxsl","label":"Parasport AloXsl","maker":"parasport","kw":["aloxsl"],"nx":[],"docs":[["Parasport AloXsl","download/altimeter/Parasport AloXsl.pdf"]]},{"id":"parasport-altitron","label":"Parasport Altitron","maker":"parasport","kw":["altitron"],"nx":[],"docs":[["Parasport Altitron","download/altimeter/Parasport Altitron.pdf"]]},{"id":"parasport-neoxs","label":"Parasport NeoXs","maker":"parasport","kw":["neoxs"],"nx":[],"docs":[["Parasport NeoXs","download/altimeter/Parasport NeoXs.pdf"]]},{"id":"fds-digialti-3","label":"FDS DigiAlti 3","maker":"freefall-data-systems","kw":["digialti"],"nx":[],"docs":[["DigiAlti 3 Manual","https://www.freefalldatasystems.com/digialti_3_manual"]]},{"id":"fds-metaalti","label":"FDS MetaAlti","maker":"freefall-data-systems","kw":["metaalti"],"nx":[],"docs":[["MetaAlti Manual","https://www.freefalldatasystems.com/metaalti_manual"]]},{"id":"fds-sirenalti","label":"FDS SirenAlti","maker":"freefall-data-systems","kw":["sirenalti"],"nx":[],"docs":[["SirenAlti Manual","https://www.freefalldatasystems.com/sirenalti_manual"]]},{"id":"fds-voxalti","label":"FDS VoxAlti","maker":"freefall-data-systems","kw":["voxalti"],"nx":[],"docs":[["VoxAlti Manual","https://www.freefalldatasystems.com/voxalti_manual"]]},{"id":"fds-sonoalti-3v-4v","label":"FDS SonoAlti 3V / 4V","maker":"freefall-data-systems","kw":["sonoalti"],"nx":[],"docs":[["SonoAlti 3V Manual","https://www.freefalldatasystems.com/sonoalti_3v_manual"],["SonoAlti 4V Manual","https://www.freefalldatasystems.com/sonoalti_4v_manual"]]},{"id":"fds-coloralti-3","label":"FDS ColorAlti 3","maker":"freefall-data-systems","kw":["coloralti"],"nx":[],"docs":[["ColorAlti 3 Manual","https://www.freefalldatasystems.com/coloralti_3_manual"]]}]},"sb":{"aerodyne":[{"id":"TB220526","t":"Aerodyne ICON H/C reserve top flap modification (Reserve Container Static Ground Test Observations and Optional Modification)","d":"2026-05-22","dd":"May 22, 2026","a":"All ICON containers","ty":"adv","x":false,"u":"/bulletins/aerodyne/tb220526/"},{"id":"SB300426","t":"Aerodyne ICON AAD Cutter Placement Above the Reserve Pilot Chute","d":"2026-04-30","dd":"Apr 30, 2026","a":"ICON sizes 1-5, neXgen (IX-I1..I5/S5, IX-I1L..I4L) and pre-neXgen (IN-I1..I5)","ty":"mand","x":false,"u":"/bulletins/aerodyne/sb300426/"},{"id":"","t":"Aerodyne Manufacturer Statement - 19 April 2026 V2","d":"2026-04-19","dd":"Apr 19, 2026","a":"ICON harness-container","ty":"","x":false,"u":"/bulletins/aerodyne/aerodyne-manufacturer-statement-19-april-2026-v2/"},{"id":"","t":"Aerodyne Manufacturer Statement - 13 April 2026 V1","d":"2026-04-13","dd":"Apr 13, 2026","a":"ICON harness-container","ty":"","x":false,"u":"/bulletins/aerodyne/aerodyne-manufacturer-statement-13-april-2026-v1/"},{"id":"TB-250122","t":"Technical Bulletin - AAD Cutter Placement (Aerodyne ICON)","d":"2022-01-25","dd":"Jan 25, 2022","a":"Certain ICON sizes (sizes 1-5 per SB300426)","ty":"mand","x":false,"u":"/bulletins/aerodyne/tb-250122/"},{"id":"","t":"AeroMARD Technical Information","d":"2021-08","dd":"Aug 2021","a":"AeroMARD (Aerodyne MARD) on Icon","ty":"","x":false,"u":"/bulletins/aerodyne/aeromard-technical-information/"},{"id":"","t":"Extractor Pilot Chute Technical Information","d":"2021-04","dd":"Apr 2021","a":"Extractor pilot chute","ty":"","x":false,"u":"/bulletins/aerodyne/extractor-pilot-chute-technical-information/"},{"id":"SB121817","t":"Aerodyne Semi-stowless Deployment Bag Replacement Program (with FAQs)","d":"2017-12-18","dd":"Dec 18, 2017","a":"Semi-stowless bags (side tuck tabs, magnetic mouth) sold with Icons or as spares Jun 2015 - Oct 31 2017","ty":"mand","x":true,"u":"/bulletins/aerodyne/sb121817/"},{"id":"TB 073014","t":"Oetiker Clamp Modification (reposition of Oetiker clamp holding cutaway housings)","d":"2014-07-30","dd":"Jul 30, 2014","a":"Icon cutaway housings at chest strap","ty":"","x":false,"u":"/bulletins/aerodyne/tb-073014/"},{"id":"","t":"Reserve Activation Evaluation (Icon reserve pilot chute failed to clear side flaps, Ser #IN-I5-12509)","d":"2012-12-01","dd":"Dec 1, 2012","a":"Icon (one returned unit)","ty":"","x":false,"u":"/bulletins/aerodyne/reserve-activation-evaluation-icon-reserve-pilot-chute-faile/"},{"id":"","t":"Aviacom Argus AAD","d":"2011-03","dd":"Mar 2011","a":"Icon containers with Argus AAD","ty":"","x":false,"u":"/bulletins/aerodyne/aviacom-argus-aad/"},{"id":"SB140111","t":"Icon Skyhook Riser Tuck Tab Modification","d":"2011-01-14","dd":"Jan 14, 2011","a":"Icon containers with Skyhook manufactured before 2011-01-14","ty":"mand","x":false,"u":"/bulletins/aerodyne/sb140111/"},{"id":"","t":"Service Bulletin for Icon S7, S8 and S9 Student rigs","d":"2009-06-25","dd":"Jun 25, 2009","a":"Icon S7/S8/S9 student rigs with both BOC hand deploy and ripcord/spring-loaded main PC (serial list attached)","ty":"","x":false,"u":"/bulletins/aerodyne/service-bulletin-for-icon-s7-s8-and-s9-student-rigs/"},{"id":"SB210108","t":"Icon Container Alternate AAD Cutter Position","d":"2008-01-25","dd":"Jan 25, 2008","a":"All ICON harness/containers (P/N P120, P125)","ty":"adv","x":false,"u":"/bulletins/aerodyne/sb210108/"},{"id":"SB271107","t":"Icon Container Grommet Inspection","d":"2007-11-27","dd":"Nov 27, 2007","a":"ICON (P/N P120) manufactured on/after 2007-09-01","ty":"adv","x":false,"u":"/bulletins/aerodyne/sb271107/"},{"id":"SB 110305","t":"Icon Harness Container Cutaway Cable and Cable Housing","d":"2005-03-11","dd":"Mar 11, 2005","a":"All Icon harness/containers (P/N C125)","ty":"mand","x":false,"u":"/bulletins/aerodyne/sb-110305/"},{"id":"SB 071204","t":"Icon Harness Leg Strap Upgrade","d":"2004-07-12","dd":"Jul 12, 2004","a":"All Icon harness/containers (P/N C12502-C12504)","ty":"adv","x":false,"u":"/bulletins/aerodyne/sb-071204/"},{"id":"TB003","t":"Miniforce Risers","d":"2004-05","dd":"May 2004","a":"Aerodyne Miniforce risers on any harness","ty":"","x":false,"u":"/bulletins/aerodyne/tb003/"},{"id":"TB002","t":"Stainless Steel Adjusters","d":"2004-01","dd":"Jan 2004","a":"Icon leg strap stainless adjusters","ty":"adv","x":true,"u":"/bulletins/aerodyne/tb002/"},{"id":"2003 07 2","t":"Aerodyne Ripcord Pins (Aerodyne Systems PISA Product Service Bulletin)","d":"2003-07-18","dd":"Jul 18, 2003","a":"Ripcord pins on Naro and Teardrop harness/containers (various P/Ns, reserve handles after 2001-11-28)","ty":"mand","x":false,"u":"/bulletins/aerodyne/2003-07-2/"},{"id":"CW03-01","t":"Capewell Supplied Pins and Ripcords (Capewell bulletin hosted by Aerodyne)","d":"2003-07-15","dd":"Jul 15, 2003","a":"Capewell ripcord pins/ripcords supplied 2001-11-28 to 2003-07-15 (MS70107, PS70107, 61C4304, 55A6480)","ty":"mand","x":false,"u":"/bulletins/aerodyne/cw03-01/"},{"id":"","t":"Aerodyne Reserve Canopy Soft Links","d":"2003-07","dd":"Jul 2003","a":"Aerodyne reserve soft link P1487-01 (C148510000)","ty":"adv","x":false,"u":"/bulletins/aerodyne/aerodyne-reserve-canopy-soft-links/"}],"alti-2":[{"id":"SB / OCT 19, 2026","t":"Service Bulletin - Pressure Integrity Test & Master Altimeter Calibration for TC-10 and TC-21/22","d":"2026-10-19","dd":"Oct 19, 2026","a":"Alti-2 TC-10 and TC-21/22 altimeter test chambers (older AC-pump and current versions)","ty":"adv","x":false,"u":"/bulletins/alti-2/sb-oct-19-2026/"},{"id":"SB / JAN 9, 2026","t":"Service/Upgrade Bulletin - Testing of Electronic Military Altimeters & Optional Service/Upgrade","d":"2026-01-09","dd":"Jan 9, 2026","a":"Alti-2 MA-10, MA-12, MA-15 (incl. + versions) electronic military altimeters","ty":"adv","x":false,"u":"/bulletins/alti-2/sb-jan-9-2026/"},{"id":"Logbook Issue (August 2025)","t":"Logbook Issue starting August 1st 2025","d":"2025-08-02","dd":"Aug 2, 2025","a":"ATLAS II, ATLAS I, N3 digital logbooks","ty":"","x":false,"u":"https://alti-2.com/pages/logbook-issue-august-2025"},{"id":"Mercury firmware 1017 and below","t":"Mercury Firmware Version 1017 and Lower Support","d":"","dd":"Undated","a":"Alti-2 Mercury (Crimson/Jade) with firmware 1017 or earlier","ty":"","x":false,"u":"https://alti-2.com/pages/mercury-firmware-versions-1017-and-below-1"}],"butler":[{"id":"SB 2023-01-AAD","t":"High Altitude Systems: CYPRES AAD Cable Housing Issue","d":"2023-04-18","dd":"Apr 18, 2023","a":"Butler High Altitude Emergency Bailout Systems with CYPRES AIRCREW / LPP AIRCREW AAD, cable housing P/N AAD2C2LPPL","ty":"mand","x":false,"u":"/bulletins/butler/sb-2023-01-aad/"}],"cypres":[{"id":"2013-01","t":"Non-responsive unit","d":"2013-01","dd":"Jan 2013","a":"CYPRES 2","ty":"","x":false,"u":"/bulletins/cypres/2013-01/"},{"id":"2011-04","t":"Rigging Information CYPRES Loop","d":"2011-04","dd":"Apr 2011","a":"CYPRES loop and disc","ty":"","x":false,"u":"/bulletins/cypres/2011-04/"},{"id":"2010-11","t":"Rigging Information CYPRES Disc","d":"2010-11","dd":"Nov 2010","a":"CYPRES closing-loop disc","ty":"","x":false,"u":"/bulletins/cypres/2010-11/"},{"id":"2010-10","t":"Rigging Safety Information","d":"2010-10","dd":"Oct 2010","a":"CYPRES installations (riggers)","ty":"","x":false,"u":"/bulletins/cypres/2010-10/"},{"id":"2008-04","t":"Recall of CYPRES 2 units","d":"2008-04","dd":"Apr 2008","a":"CYPRES 2 produced August 2006 to December 2006","ty":"","x":false,"u":"/bulletins/cypres/2008-04/"},{"id":"2008-01","t":"Necessary actions in case of unsuccessful or incomplete selftest","d":"2008-01","dd":"Jan 2008","a":"CYPRES 2","ty":"","x":false,"u":"/bulletins/cypres/2008-01/"},{"id":"2003-08","t":"Blank display after a jump","d":"2003-08","dd":"Aug 2003","a":"CYPRES (dealer info)","ty":"","x":false,"u":"https://www.cypres.aero/wp-content/uploads/2016/08/c2displaydealerinfo.jpg"},{"id":"1999-04","t":"New CYPRES without Silver Sleeve","d":"1999-04","dd":"Apr 1999","a":"CYPRES (1)","ty":"","x":false,"u":"https://www.cypres.aero/wp-content/uploads/2016/08/silversleeve1999.jpg"},{"id":"1997-11","t":"Introduction Silver Sleeve","d":"1997-11","dd":"Nov 1997","a":"CYPRES (1)","ty":"","x":true,"u":"https://www.cypres.aero/wp-content/uploads/2016/08/silversleeve1997.jpg"},{"id":"1994-01","t":"Recall of 1527 units","d":"1994-01","dd":"Jan 1994","a":"CYPRES (1), 1527 units","ty":"","x":false,"u":"/bulletins/cypres/1994-01/"}],"firebird":[{"id":"Information Notice (tandem restrictions)","t":"Tandem restrictions information notice","d":"2026-02-19","dd":"Feb 19, 2026","a":"US-made, FAA certified Firebird sport and tandem systems used in the US","ty":"mand","x":false,"u":"https://www.flyfirebird.com/support/documents/fb-usa-restrictions-tandem"},{"id":"SB 2024 (Removal of life limits)","t":"Removal of the 15 year life limit on EVO and RUSH","d":"2024-05-13","dd":"May 13, 2024","a":"V1R1-O-01( )-R01( ) EVO harness/containers (not Omega VII) and RUSH R01 reserves made by Firebird GmbH under ETSO 21O.459","ty":"adv","x":false,"u":"https://www.flyfirebird.com/support/documents/sb-15-life-limit-removal-evo"},{"id":"FB 2021-01","t":"Firebird V1R1 EVO harness container systems with adjustable Main Lift Web","d":"2021-09-15","dd":"Sep 15, 2021","a":"All Firebird Omega, V1R1 EVO and TD 400 harness/containers with adjustable main lift web (Type 555-2 hip ring)","ty":"mand","x":false,"u":"https://www.flyfirebird.com/support/documents/sb-12021-mlw"},{"id":"FB 2019-01","t":"Reserve pin ripcord assemblies on Firebird EVO harness containers","d":"2019-03-30","dd":"Mar 30, 2019","a":"Firebird EVO harness/containers with pillow ripcord assemblies PN 012 built April 2018 to March 2019, serial numbers BD 001 to CB 010","ty":"mand","x":false,"u":"https://www.flyfirebird.com/support/documents/sb2019-01reservepin"},{"id":"SB 2018/002","t":"Canopy and harness and container life limits","d":"2018-03","dd":"Mar 2018","a":"All Firebird GmbH and Firebird USA LLC canopies and harness/containers","ty":"adv","x":false,"u":"https://www.flyfirebird.com/support/documents/sb-lifelimits032018"},{"id":"Tear Off Flap notice","t":"Firebird Tear Off Flap (TOF)","d":"","dd":"Undated","a":"Firebird EVO harness/containers with the Tear Off Flap main pin cover","ty":"adv","x":true,"u":"https://www.flyfirebird.com/support/documents/tear-off-flap-notice-website"}],"fluid-wings":[{"id":"24-400-001","t":"Mandatory Maintenance Inspection: 400 lb suspension line (instructions for continued airworthiness)","d":"2024-03-12","dd":"Mar 12, 2024","a":"All Fluid Wings parachutes with 400 lb suspension line","ty":"mand","x":false,"u":"/bulletins/fluid-wings/24-400-001/"}],"freefall-data-systems":[{"id":"FDSSB1","t":"SonoAlti 3V Service Bulletin: speaker failures, firmware update","d":"2024-05-02","dd":"May 2, 2024","a":"SonoAlti 3V units with firmware 1.0 or 1.1","ty":"adv","x":false,"u":"https://www.freefalldatasystems.com/sonoalti_3v"}],"icarus":[{"id":"SB 20180301-V2","t":"Safire 3 Brake Line Configuration Modification And Mandatory Inspection","d":"2025-07","dd":"Jul 2025","a":"Safire 3 canopies 169 sq ft or smaller made February 2016 to February 2018 (serials 20906 to 27339)","ty":"mand","x":false,"u":"/bulletins/icarus/sb-20180301-v2/"},{"id":"SB 20180301","t":"Safire 3 trim update","d":"2018","dd":"2018","a":"Safire 3 canopies that were not performing as expected (no serial range given)","ty":"adv","x":true,"u":"https://help.jyro.com/helpcentre/4417209142937-service-bulletin-20180301-safire-3"},{"id":"SB 20011025","t":"Crossfire line trim adjustment (supersedes Safety Bulletins 20010914 and 20011004)","d":"2001-10-25","dd":"Oct 25, 2001","a":"Icarus Crossfire canopies with serial numbers listed in Annex 1 and Annex 2 of the bulletin","ty":"mand","x":false,"u":"/bulletins/icarus/sb-20011025/"}],"jump-shack":[],"jyro":[{"id":"PAN 2026-07-31 (Petra)","t":"Product Advisory Notice: JYRO Petra Modification","d":"2026-07-31","dd":"Jul 31, 2026","a":"JYRO Petra main canopies made after July 2026 and legacy Petra linesets (serial 84261 or lower, plus listed serials)","ty":"adv","x":false,"u":"/bulletins/jyro/pan-2026-07-31-petra/"},{"id":"PAN 2025-11-18 (FailSmart)","t":"Product Advisory Notice: Upgrade A1 lines on Vectran 300 and Vectran 400 linesets","d":"2025-11-18","dd":"Nov 18, 2025","a":"JYRO main canopies and spare linesets made with V300 or V400 line ordered before July 2025","ty":"adv","x":false,"u":"/bulletins/jyro/pan-2025-11-18-failsmart/"},{"id":"SB 20251014","t":"Mandatory Replacement of Vectran 400 line","d":"2025-10-21","dd":"Oct 21, 2025","a":"Canopies and spare linesets with Vectran 400 line from an identified batch, made October 2024 to July 2025 (serial numbers listed)","ty":"mand","x":false,"u":"/bulletins/jyro/sb-20251014/"},{"id":"SB 20240916","t":"Removal of Vectran 300 Line (V300) Option for SLeia Parachute","d":"2024-11-21","dd":"Nov 21, 2024","a":"JYRO SLeia canopies and SLeia linesets made with Vectran 300 line (serial numbers listed)","ty":"mand","x":false,"u":"/bulletins/jyro/sb-20240916/"},{"id":"Product Notice (Mar 2023)","t":"Leia Lineset Update","d":"2023-03","dd":"Mar 2023","a":"JYRO Leia canopies (flyers who experienced tension knots or firm openings)","ty":"adv","x":false,"u":"https://help.jyro.com/helpcentre/15614289653785-leia-lineset-update-mar-2023"}],"larsen-brusgaard":[],"m2":[{"id":"02/09/2016","t":"m2 AAD Cutter Replacement","d":"2016-09-30","dd":"Sep 30, 2016","a":"m2 AAD cutters made 2014 and earlier (marks A11 to O14); 2015/2016 cutters not affected","ty":"mand","x":false,"u":"/bulletins/m2/02-09-2016/"},{"id":"10/11/2013","t":"Error Messages - Inspection of m2 (AAD)","d":"2013-11-11","dd":"Nov 11, 2013","a":"m2 AAD SN 001330-001379, 001384-001446, 001556-001727","ty":"mand","x":false,"u":"/bulletins/m2/10-11-2013/"}],"mars":[{"id":"SB 05/09/2023","t":"VV-075 Reserve Canopy Freebag with RAX Preparation","d":"2023-09","dd":"Sep 2023","a":"VV-075 reserve freebag used with the RAX (RSL) system","ty":"adv","x":false,"u":"/bulletins/mars/sb-05-09-2023/"},{"id":"FAA AD 2022-24-04","t":"Airworthiness Directives; MarS A.S. Parachutes (supersedes AD 2022-07-05)","d":"2022-12-19","dd":"Dec 19, 2022","a":"MarS ATL-88/90-1B (ATL-15 SL) emergency parachutes P/N 09994, 09995, 09996 made from 1 January 2016 or of unknown date","ty":"ad","x":false,"u":"/bulletins/mars/faa-ad-2022-24-04/"},{"id":"FAA AD 2022-07-05","t":"Airworthiness Directives; MARS A.S. Parachutes (supersedes AD 2022-05-09; superseded by AD 2022-24-04)","d":"2022-04-05","dd":"Apr 5, 2022","a":"MarS ATL-88/90-1B (ATL-15 SL) emergency parachutes made from 1 January 2016 or of unknown date","ty":"ad","x":true,"u":"/bulletins/mars/faa-ad-2022-07-05/"},{"id":"FAA AD 2022-05-09","t":"Airworthiness Directives; MARS A.S. Parachutes (superseded by AD 2022-07-05)","d":"2022-03-14","dd":"Mar 14, 2022","a":"MarS ATL-88/90-1B (ATL-15 SL) with Microline static line extension made 2016 to 2020, S/N 2145001-2145005 and 2145023-2145034, or of unknown date/serial","ty":"ad","x":true,"u":"/bulletins/mars/faa-ad-2022-05-09/"},{"id":"Announcement 2021-05-15","t":"ATL-15 SL modifications from 1 July 2021","d":"2021-05-15","dd":"May 15, 2021","a":"ATL-15 SL (ATL-88/90-1B) emergency parachutes delivered from 1 July 2021","ty":"adv","x":false,"u":"/bulletins/mars/announcement-2021-05-15/"},{"id":"SB 08/11/2019","t":"Extending the lifetime of sport parachute parts over 20 years","d":"2019-11-08","dd":"Nov 8, 2019","a":"Harnesses PS-034, PS-055, PS-052, PS-053T, PS-053T-1, containers OP-087, OP-093, OP-103, OP-095, WITTY PLUS / WP 110 to 370 and PZS-92 reserves already extended to 20 years","ty":"mand","x":false,"u":"/bulletins/mars/sb-08-11-2019/"},{"id":"SB 05/07/2019","t":"Closing pin","d":"2019-07","dd":"Jul 2019","a":"MarS sport containers (closing pin)","ty":"adv","x":false,"u":"/bulletins/mars/sb-05-07-2019/"},{"id":"SB 01/03/2019","t":"Extending the lifetime of sport parachute parts to 20 years","d":"2019-03","dd":"Mar 2019","a":"MarS sport parachute parts (harnesses, containers, reserves)","ty":"adv","x":false,"u":"/bulletins/mars/sb-01-03-2019/"},{"id":"SB 03/07/2017","t":"Replacement of the 4 cm rubber band with 2 x 3/8 x 1/16 inch rubber bands for packing PTCH-P40 and PTCH-P50","d":"2017-07-31","dd":"Jul 31, 2017","a":"PTCH-P40 and PTCH-P50-01/-02/-03 pilot emergency parachutes","ty":"mand","x":false,"u":"/bulletins/mars/sb-03-07-2017/"},{"id":"SB 06/10/2015","t":"Configuration change in the reserve packing when cutting the reserve container closing loop","d":"2015-10-16","dd":"Oct 16, 2015","a":"Sport containers OP-087, OP-093, OP-095T and OP-103 fitted with the MPAAD device per SB 11/11/2013","ty":"mand","x":false,"u":"/bulletins/mars/sb-06-10-2015/"},{"id":"CAA CZ 3328-15-301/324","t":"Prohibition of using MPAAD (Czech Civil Aviation Authority)","d":"2015-09-23","dd":"Sep 23, 2015","a":"MPAAD automatic activation device used by Czech student, A and B category skydivers","ty":"mand","x":false,"u":"/bulletins/mars/caa-cz-3328-15-301-324/"},{"id":"SB 08/12/2014","t":"Inspection of the main deployment bag to pilot chute (kill-line) connection","d":"2014-12-15","dd":"Dec 15, 2014","a":"Main bag VV-041 with kill-line pilot chutes PV-042, PV-043, PV-046, PV-052, PV-053 joined by a softline SFL or MCNO 40 Maillon rapide","ty":"mand","x":false,"u":"/bulletins/mars/sb-08-12-2014/"},{"id":"SB M ATL-01-14","t":"Change of the mode for extending the lifetime of ATL emergency parachutes","d":"2014-06-10","dd":"Jun 10, 2014","a":"ATL-88, ATL-88/90, ATL-88/92-S, ATL-88/98-S and the -1 ETSO versions","ty":"adv","x":false,"u":"/bulletins/mars/sb-m-atl-01-14/"},{"id":"SB 01/01/2014","t":"Inspection of the sport parachute containers","d":"2014-01-10","dd":"Jan 10, 2014","a":"Containers OP-093/01 sizes 1 and 2 and OP-087 whose lower reserve flap fabric does not extend at least 15 mm past the stiffener","ty":"mand","x":false,"u":"/bulletins/mars/sb-01-01-2014/"},{"id":"Amendment to SB 03/07/2011","t":"Amendment to Service Bulletin 03/07/2011 (who may inspect main risers)","d":"2013-09-23","dd":"Sep 23, 2013","a":"MarS main risers covered by SB 03/07/2011","ty":"mand","x":false,"u":"/bulletins/mars/amendment-to-sb-03-07-2011/"},{"id":"SB 02/01/2013","t":"Real-X size 05 to 09: use with the PV-028 reserve pilot chute","d":"2013-01-15","dd":"Jan 15, 2013","a":"Real-X harness/containers sizes 05 to 09 (OP-103 with PS-034 S, PS-034 U or PS-055)","ty":"adv","x":false,"u":"/bulletins/mars/sb-02-01-2013/"},{"id":"SB 03/07/2011","t":"Main risers of all types VK-33, VK-44, VK-44/500/T, TC, TC-1 made by MarS","d":"2011-07-21","dd":"Jul 21, 2011","a":"MarS main risers VK-33 (mini), VK-44, VK-44/500/T, TC and TC-1 (tandem), civil and military","ty":"mand","x":false,"u":"/bulletins/mars/sb-03-07-2011/"},{"id":"SB 11/09/2010","t":"Check of ripcord handle pins","d":"2010-09-10","dd":"Sep 10, 2010","a":"Reserve ripcord handles U-064, U-051 and U-069 with Synek pressed pins in Real-X, OP-103, OP-087, OP-093/01, MarS-T, M 282, M 291 and PPSO CZ 330 systems","ty":"mand","x":false,"u":"/bulletins/mars/sb-11-09-2010/"},{"id":"SB M ATL-02-10","t":"Possible use of pilot parachute PV-031-1 with ATL-88 series","d":"2010-06-16","dd":"Jun 16, 2010","a":"ATL-88, ATL-88/90, ATL-88/92-S and ATL-88/98-S emergency parachutes","ty":"adv","x":false,"u":"/bulletins/mars/sb-m-atl-02-10/"},{"id":"SB M ATL-01-10","t":"Alternative way of using rubber bands with ATL parachutes","d":"2010-06-15","dd":"Jun 15, 2010","a":"ATL-88 series and ATL-88-1 series (ETSO) emergency parachutes","ty":"adv","x":false,"u":"/bulletins/mars/sb-m-atl-01-10/"},{"id":"SB 7/11/2009","t":"Canopy bags (containers) designed for jumps on tied canopy bag","d":"2009-11-24","dd":"Nov 24, 2009","a":"Main deployment bags of ram-air mains used for static line jumps with a tied bag","ty":"mand","x":false,"u":"/bulletins/mars/sb-7-11-2009/"},{"id":"SB M ATL-03-09","t":"Change of ATL logbook copy issue","d":"2009-11-18","dd":"Nov 18, 2009","a":"ATL-88 series and ATL-88-1 series (ETSO) emergency parachutes","ty":"adv","x":false,"u":"/bulletins/mars/sb-m-atl-03-09/"},{"id":"SB 4/08/2009","t":"Inspections of the brake (drogue) parachutes of MarS-T tandems","d":"2009-08-12","dd":"Aug 12, 2009","a":"BP-01T and BP-04T drogues used with MarS-T tandem parachutes","ty":"mand","x":false,"u":"/bulletins/mars/sb-4-08-2009/"},{"id":"SB 3/06/2009","t":"Retightening of nuts of screw links","d":"2009-06-05","dd":"Jun 5, 2009","a":"All sport rigs using screw links (Maillon rapide) to connect main or reserve","ty":"adv","x":false,"u":"/bulletins/mars/sb-3-06-2009/"},{"id":"SB M ATL-01-08","t":"Prolongation of the packing cycle of ATL emergency parachutes","d":"2008-06-01","dd":"Jun 1, 2008","a":"ATL-88, ATL-88/90, ATL-88/92-S, ATL-88/98-S and their -1 ETSO versions","ty":"adv","x":false,"u":"/bulletins/mars/sb-m-atl-01-08/"},{"id":"SB M ATL-01-07","t":"Repairs of ATL emergency parachutes at users","d":"2007-08-21","dd":"Aug 21, 2007","a":"ATL-88, ATL-88/90, ATL-88/92 and ATL-88/98 emergency parachutes","ty":"mand","x":false,"u":"/bulletins/mars/sb-m-atl-01-07/"},{"id":"SB 5/07/2007","t":"U-068 T cutaway release adjustment","d":"2007-07-25","dd":"Jul 25, 2007","a":"U-068 T cutaway handle of the MarS-T tandem","ty":"adv","x":false,"u":"/bulletins/mars/sb-5-07-2007/"},{"id":"SB M ATL-01-06","t":"Alternative technique for packing ATL emergency parachutes","d":"2007-07-05","dd":"Jul 5, 2007","a":"ATL-88, ATL-88/90 and ATL-88/92-S emergency parachutes","ty":"adv","x":false,"u":"/bulletins/mars/sb-m-atl-01-06/"},{"id":"SB 3/05/2007","t":"Pro-pack packing of ram-air canopies","d":"2007-05-29","dd":"May 29, 2007","a":"Witty, Witty Plus and WP 110 to 260 reserves and MarS 9-cell mains","ty":"adv","x":false,"u":"/bulletins/mars/sb-3-05-2007/"},{"id":"SB 1/11/2006","t":"Functional revision of paraknives","d":"2006-11-30","dd":"Nov 30, 2006","a":"Para-Gear hook knives code K 11505 (MarS code 00266)","ty":"mand","x":false,"u":"/bulletins/mars/sb-1-11-2006/"},{"id":"CSB 5/12/2005","t":"Packing of reserve parachutes into containers made by MarS","d":"2005-12-21","dd":"Dec 21, 2005","a":"Reserves of other makers packed into MarS containers","ty":"adv","x":false,"u":"/bulletins/mars/csb-5-12-2005/"},{"id":"CSB 4/10/2005","t":"Inspections and checks of M 291 main canopies","d":"2005-10-25","dd":"Oct 25, 2005","a":"Main canopies of M 291 parachute systems","ty":"mand","x":false,"u":"/bulletins/mars/csb-4-10-2005/"},{"id":"CSB 3/10/2005","t":"Maximum packing period for reserve parachutes made by MarS","d":"2005-10-17","dd":"Oct 17, 2005","a":"All MarS reserves (ZVP-80, PZS-82, PZS-92, Witty, Witty Plus, WP 110 to 370)","ty":"adv","x":false,"u":"/bulletins/mars/csb-3-10-2005/"},{"id":"SB 6/09/2004","t":"Inspection of needles (pins) of releases","d":"2004-09-07","dd":"Sep 7, 2004","a":"U-067 main (stabilization) releases, serial 0 to 2608, on STUDENT 01 rigs","ty":"mand","x":false,"u":"/bulletins/mars/sb-6-09-2004/"},{"id":"SB 5/07/2004","t":"Inspection of STUDENT-type harnesses","d":"2004-07-08","dd":"Jul 8, 2004","a":"STUDENT harnesses PS-034 S made from 20.10.2001","ty":"mand","x":false,"u":"/bulletins/mars/sb-5-07-2004/"},{"id":"SB 2/04/2004","t":"Cleaning chapter added to MarS I and STUDENT 01 manuals","d":"2004-04","dd":"Apr 2004","a":"MarS I (OP-087) and STUDENT 01 manuals","ty":"adv","x":false,"u":"/bulletins/mars/sb-2-04-2004/"},{"id":"Declaration on SB 03/07/2011","t":"Declaration on Main Risers","d":"","dd":"Undated","a":"MarS main risers covered by SB 03/07/2011","ty":"adv","x":false,"u":"/bulletins/mars/declaration-on-sb-03-07-2011/"}],"mirage":[{"id":"PSB 06-11 (03-11)","t":"AAD: Rescission of PSB 03-11 (Aviacom Argus AAD approval restored)","d":"2011-06-24","dd":"Jun 24, 2011","a":"All Mirage H/C models (G3, G4.1, RTS)","ty":"adv","x":false,"u":"/bulletins/mirage/psb-06-11-03-11/"},{"id":"PSB 06-11-2","t":"AAD: Installation and Use of an Automatic Activation Device (AAD) in Mirage Harness and Container Assemblies","d":"2011-06-24","dd":"Jun 24, 2011","a":"All Mirage H/C models (G3, G4.1, RTS)","ty":"adv","x":false,"u":"https://eadn-wc04-10678533.nxedge.io/wp-content/uploads/2017/10/PSB-06-11-2.pdf"},{"id":"PSB 12-04","t":"AAD: Cutter Location Change","d":"2004-12","dd":"Dec 2004","a":"Mirage and RTS sport containers with AAD","ty":"mand","x":false,"u":"/bulletins/mirage/psb-12-04/"},{"id":"PSB 12-04 (Procedures)","t":"PSB 12-04 Product Modification Procedure","d":"2004-12","dd":"Dec 2004","a":"Mirage/RTS with AAD","ty":"mand","x":false,"u":"/bulletins/mirage/psb-12-04-procedures/"},{"id":"Airtec PSB 12-04","t":"Airtec Loop Cutter Location Recommendation (attached to PSB 12-04)","d":"2004-12","dd":"Dec 2004","a":"Containers with CYPRES (Airtec document)","ty":"","x":false,"u":"/bulletins/mirage/airtec-psb-12-04/"}],"para-phernalia":[{"id":"CW03-01","t":"Capewell supplied pins and ripcords (manufacturer product service bulletin)","d":"2003-07-15","dd":"Jul 15, 2003","a":"All Capewell-supplied ripcord pins and/or ripcords from 2001-11-28 to 2003-07-15 (pins MS70107, PS70107, 61C4304, 55A6480)","ty":"mand","x":false,"u":"/bulletins/para-phernalia/cw03-01/"}],"parasport":[],"paratec":[{"id":"TM-2024-01","t":"Lead Parachute Seals Alternatives","d":"2024-06-04","dd":"Jun 4, 2024","a":"Reserve closing loop seal on all PARATEC harness/container systems","ty":"adv","x":false,"u":"/bulletins/paratec/tm-2024-01/"},{"id":"TM 1/2018 (Technical notice 10/2018)","t":"NEXT / NEXT Century Tandem: drogue bridle ring hooking in the POD attachment loop (German only)","d":"2018-10-18","dd":"Oct 18, 2018","a":"NEXT and NEXT Century tandem systems","ty":"adv","x":false,"u":"/bulletins/paratec/tm-1-2018-technical-notice-10-2018/"},{"id":"Technical notice 10/2009","t":"FAA JTSO: change of approval label on Paratec harnesses and reserves (German only)","d":"2009-10","dd":"Oct 2009","a":"Paratec harness/containers and reserves in Germany","ty":"adv","x":false,"u":"/bulletins/paratec/technical-notice-10-2009/"},{"id":"Technical notice 05/2009","t":"Lifetime limitation for PARATEC products (NEXT operating time)","d":"2009-05-03","dd":"May 3, 2009","a":"All PARATEC harness/containers and reserves","ty":"adv","x":false,"u":"/bulletins/paratec/technical-notice-05-2009/"},{"id":"Technical notice 01/2009","t":"Cutter buffer to protect cutter and container grommets (German only)","d":"2009-01","dd":"Jan 2009","a":"Paratec reserve containers with the AAD cutter on flap 3","ty":"adv","x":false,"u":"/bulletins/paratec/technical-notice-01-2009/"},{"id":"LTA-PT-01-07","t":"Technical notice 02/2007: CYPRES cutter relocation (German only)","d":"2007-02-15","dd":"Feb 15, 2007","a":"Ultra and Next (Sport, Student, Tandem) and TW7 280/315 and TW9 340/402 harness/containers, all serial numbers","ty":"mand","x":false,"u":"/bulletins/paratec/lta-pt-01-07/"}],"peregrine":[],"performance-designs":[{"id":"PD SB 002 (RW SB 230505)","t":"Inspection of Tandem VTC-III reserves (VR-360) A Line Attachments and Steering Lines","d":"2005-05-23","dd":"May 23, 2005","a":"Relative Workshop (now UPT) Tandem 360 reserve, part number VTCIII, made by Performance Designs: Group A serials VR360-004801 to VR360-005353 (built on or after 1 July 2003), Group B serials VR360-000001 to VR360-004800","ty":"mand","x":false,"u":"/bulletins/performance-designs/pd-sb-002-rw-sb-230505/"}],"precision":[{"id":"SB111214","t":"Flight Trim Check for Xaos-27 Series canopies made between OCT 2010 and APR 2011","d":"2011-12-14","dd":"Dec 14, 2011","a":"Xaos-27 canopies made 1 October 2010 to 15 April 2011 (known affected serials 83049461, 83049462, 83049465, 83049466)","ty":"adv","x":false,"u":"/bulletins/precision/sb111214/"},{"id":"SB20011221 (SB 1221 revised)","t":"Super Raven Dash-M Series: Line Attachment Structural Enhancement","d":"2001-12-21","dd":"Dec 21, 2001","a":"Raven Dash-M reserves (serials starting 51 to 58) and P-124 reserves (serials starting 65 to 68) made before 12 April 1999, last five serial digits below 35937 with single-bartack line attachment loops","ty":"mand","x":false,"u":"/bulletins/precision/sb20011221-sb-1221-revised/"}],"rigging-innovations":[{"id":"PIB-01-2026","t":"Product Information Bulletin: AFF Bottom-of-Container Pilot Chute System with Left-Side (Reserve-side) Secondary Handle","d":"2026-11-16","dd":"Nov 16, 2026","a":"Sun Path AFF/student rigs with BOC pilot chute and reserve-side secondary handle","ty":"adv","x":false,"u":"/bulletins/rigging-innovations/pib-01-2026/"},{"id":"PIN 2015","t":"Product Improvement Notice 2015","d":"2015-06-03","dd":"Jun 3, 2015","a":"Javelin harness/containers","ty":"adv","x":false,"u":"/bulletins/rigging-innovations/pin-2015/"},{"id":"PIN 2014","t":"Product Improvement Notice 2014","d":"2014-01-09","dd":"Jan 9, 2014","a":"Javelin harness/containers","ty":"adv","x":false,"u":"/bulletins/rigging-innovations/pin-2014/"},{"id":"SPSB009","t":"Metal-Flex Material Recall (supplier recall of PS70104 housings)","d":"2013-05-23","dd":"May 23, 2013","a":"Javelin Odyssey JA101-xx harness/containers with Metal Flex housing batches 33234A and 33227 (serial list in PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb009/"},{"id":"SPSB008","t":"Release Cable Trimming","d":"2013-02-08","dd":"Feb 8, 2013","a":"Sun Path main release handles (P/N JP068-1) on systems made 01/2009 to 02/2013","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb008/"},{"id":"SPSB007","t":"Soft Pad Reserve Ripcord (P/N SPJ-01-001)","d":"2012-09-26","dd":"Sep 26, 2012","a":"Older flat soft-pad reserve ripcord handles with plastic stiffener, on systems made before 2006-01-01","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb007/"},{"id":"SPSB006","t":"Aviacom SA/NV Argus AAD installation approval in Sun Path Products, Inc equipment","d":"2011-03-22","dd":"Mar 22, 2011","a":"Sun Path harness/containers with Argus AAD","ty":"","x":false,"u":"/bulletins/rigging-innovations/spsb006/"},{"id":"SPSB005","t":"Javelin / Javelin Odyssey Hip Ring and 4-Ring Main Lift Web Inspections","d":"2009-02-03","dd":"Feb 3, 2009","a":"Javelin and Javelin Odyssey with hip-ring / 4-ring MLW, made Sept-Dec 2008","ty":"","x":false,"u":"/bulletins/rigging-innovations/spsb005/"},{"id":"SPSB004","t":"Red 1000D Cordura Reserve Containers","d":"2005-12-12","dd":"Dec 12, 2005","a":"Javelin, Javelin Odyssey, Student Javelin and Student Javelin Odyssey with red 1000D Cordura reserve containers made Feb-Oct 2002","ty":"","x":false,"u":"/bulletins/rigging-innovations/spsb004/"},{"id":"SP03","t":"Mandatory Grounding Bulletin #SP03: Adjustable MLW","d":"2004-07-19","dd":"Jul 19, 2004","a":"Javelin Student and Student Odyssey with an adjustable main lift web","ty":"mand","x":false,"u":"https://www.apf.com.au/ArticleDocuments/1406/SB_SP03.pdf.aspx"},{"id":"SP02","t":"Mandatory Grounding Bulletin #SP02: Adjustable MLW","d":"2003-07-22","dd":"Jul 22, 2003","a":"Sun Path rigs with adjustable main lift web","ty":"mand","x":true,"u":""},{"id":"CW03-01","t":"Mandatory Service Bulletin #CW03-01: Reserve Pins (issued by Capewell Components)","d":"2003-06-17","dd":"Jun 17, 2003","a":"Capewell reserve pins used in Sun Path rigs","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/cw03-01/"},{"id":"SPSB03032000","t":"Mandatory Service Bulletin SPSB03032000","d":"2000-03-03","dd":"Mar 3, 2000","a":"Sun Path products (see PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb03032000/"},{"id":"SPSB03032000 Rev.B-1","t":"Mandatory Service Bulletin SPSB03032000 Rev. B, part 1","d":"","dd":"Undated","a":"Sun Path products (see PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb03032000-rev-b-1/"},{"id":"SPSB03032000 Rev.B-2","t":"Mandatory Service Bulletin SPSB03032000 Rev. B, part 2","d":"","dd":"Undated","a":"Sun Path products (see PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb03032000-rev-b-2/"}],"sun-path":[{"id":"PIB-01-2026","t":"Product Information Bulletin: AFF Bottom-of-Container Pilot Chute System with Left-Side (Reserve-side) Secondary Handle","d":"2026-11-16","dd":"Nov 16, 2026","a":"Sun Path AFF/student rigs with BOC pilot chute and reserve-side secondary handle","ty":"adv","x":false,"u":"/bulletins/rigging-innovations/pib-01-2026/"},{"id":"PIN 2015","t":"Product Improvement Notice 2015","d":"2015-06-03","dd":"Jun 3, 2015","a":"Javelin harness/containers","ty":"adv","x":false,"u":"/bulletins/rigging-innovations/pin-2015/"},{"id":"PIN 2014","t":"Product Improvement Notice 2014","d":"2014-01-09","dd":"Jan 9, 2014","a":"Javelin harness/containers","ty":"adv","x":false,"u":"/bulletins/rigging-innovations/pin-2014/"},{"id":"SPSB009","t":"Metal-Flex Material Recall (supplier recall of PS70104 housings)","d":"2013-05-23","dd":"May 23, 2013","a":"Javelin Odyssey JA101-xx harness/containers with Metal Flex housing batches 33234A and 33227 (serial list in PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb009/"},{"id":"SPSB008","t":"Release Cable Trimming","d":"2013-02-08","dd":"Feb 8, 2013","a":"Sun Path main release handles (P/N JP068-1) on systems made 01/2009 to 02/2013","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb008/"},{"id":"SPSB007","t":"Soft Pad Reserve Ripcord (P/N SPJ-01-001)","d":"2012-09-26","dd":"Sep 26, 2012","a":"Older flat soft-pad reserve ripcord handles with plastic stiffener, on systems made before 2006-01-01","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb007/"},{"id":"SPSB006","t":"Aviacom SA/NV Argus AAD installation approval in Sun Path Products, Inc equipment","d":"2011-03-22","dd":"Mar 22, 2011","a":"Sun Path harness/containers with Argus AAD","ty":"","x":false,"u":"/bulletins/rigging-innovations/spsb006/"},{"id":"SPSB005","t":"Javelin / Javelin Odyssey Hip Ring and 4-Ring Main Lift Web Inspections","d":"2009-02-03","dd":"Feb 3, 2009","a":"Javelin and Javelin Odyssey with hip-ring / 4-ring MLW, made Sept-Dec 2008","ty":"","x":false,"u":"/bulletins/rigging-innovations/spsb005/"},{"id":"SPSB004","t":"Red 1000D Cordura Reserve Containers","d":"2005-12-12","dd":"Dec 12, 2005","a":"Javelin, Javelin Odyssey, Student Javelin and Student Javelin Odyssey with red 1000D Cordura reserve containers made Feb-Oct 2002","ty":"","x":false,"u":"/bulletins/rigging-innovations/spsb004/"},{"id":"SP03","t":"Mandatory Grounding Bulletin #SP03: Adjustable MLW","d":"2004-07-19","dd":"Jul 19, 2004","a":"Javelin Student and Student Odyssey with an adjustable main lift web","ty":"mand","x":false,"u":"https://www.apf.com.au/ArticleDocuments/1406/SB_SP03.pdf.aspx"},{"id":"SP02","t":"Mandatory Grounding Bulletin #SP02: Adjustable MLW","d":"2003-07-22","dd":"Jul 22, 2003","a":"Sun Path rigs with adjustable main lift web","ty":"mand","x":true,"u":""},{"id":"CW03-01","t":"Mandatory Service Bulletin #CW03-01: Reserve Pins (issued by Capewell Components)","d":"2003-06-17","dd":"Jun 17, 2003","a":"Capewell reserve pins used in Sun Path rigs","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/cw03-01/"},{"id":"SPSB03032000","t":"Mandatory Service Bulletin SPSB03032000","d":"2000-03-03","dd":"Mar 3, 2000","a":"Sun Path products (see PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb03032000/"},{"id":"SPSB03032000 Rev.B-1","t":"Mandatory Service Bulletin SPSB03032000 Rev. B, part 1","d":"","dd":"Undated","a":"Sun Path products (see PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb03032000-rev-b-1/"},{"id":"SPSB03032000 Rev.B-2","t":"Mandatory Service Bulletin SPSB03032000 Rev. B, part 2","d":"","dd":"Undated","a":"Sun Path products (see PDF)","ty":"mand","x":false,"u":"/bulletins/rigging-innovations/spsb03032000-rev-b-2/"}],"upt":[{"id":"ADVISE-004","t":"Handcam Hazards","d":"2020-09-08","dd":"Sep 8, 2020","a":"Tandem instructors (Sigma/Vector tandem)","ty":"adv","x":false,"u":"/bulletins/upt/advise-004/"},{"id":"ADVISE-005","t":"Minimum Reserve Activation Altitude","d":"2020-09-08","dd":"Sep 8, 2020","a":"Tandem instructors (Sigma/Vector tandem)","ty":"adv","x":false,"u":"/bulletins/upt/advise-005/"},{"id":"PSB 2015-01","t":"Excessive Urethane Coating on Spectra Reserve Ripcord","d":"2015-05-24","dd":"May 24, 2015","a":"Spectra reserve ripcords","ty":"","x":false,"u":"/bulletins/upt/psb-2015-01/"},{"id":"PSB 20132005","t":"Retractable Y-Strap Modification to Tandem Student Harness","d":"2013-05-20","dd":"May 20, 2013","a":"Tandem student harness (Sigma/Vector tandem)","ty":"","x":false,"u":"/bulletins/upt/psb-20132005/"},{"id":"PSB 20121106","t":"Reserve Staging Loop with support washer","d":"2012-11-06","dd":"Nov 6, 2012","a":"UPT containers with reserve staging loop","ty":"","x":false,"u":"/bulletins/upt/psb-20121106/"},{"id":"ADVISE-001","t":"Tandem Instructors Advisory Student Harness","d":"2012-06-12","dd":"Jun 12, 2012","a":"Tandem instructors (Sigma/Vector tandem)","ty":"adv","x":false,"u":"/bulletins/upt/advise-001/"},{"id":"PSB 20110523","t":"Inspection of the top diagonal attachment point on all Vector 3","d":"2011-05-23","dd":"May 23, 2011","a":"Vector 3 containers","ty":"","x":false,"u":"/bulletins/upt/psb-20110523/"},{"id":"PSB 20110322","t":"Aviacom Argus AAD installation approval in United Parachute Technologies products (UPT)","d":"2011-03-22","dd":"Mar 22, 2011","a":"Argus AAD in UPT containers","ty":"","x":false,"u":"/bulletins/upt/psb-20110322/"},{"id":"PSB 300107","t":"Tandem Loop Style Reserve Ripcords","d":"2007-01-30","dd":"Jan 30, 2007","a":"Tandem loop-style reserve ripcords made before October 2004 (black shrink wrap on the swage)","ty":"mand","x":false,"u":"/bulletins/upt/psb-300107/"},{"id":"PSB 1-230505","t":"VR360 – Performance Designs Service Bulletin # 002 & United Parachute Technologies Service Bulletin # 230505","d":"2005-05-27","dd":"May 27, 2005","a":"VR-360 tandem reserves","ty":"","x":false,"u":"/bulletins/upt/psb-1-230505/"},{"id":"PSB 2-230505","t":"Inspection of Tandem VTC-III reserves (VR-360) A Line Attachments and Steering Lines.","d":"2005-05-23","dd":"May 23, 2005","a":"VR-360 tandem reserves","ty":"mand","x":false,"u":"/bulletins/upt/psb-2-230505/"},{"id":"PSB 20031202","t":"Skyhook RSL Inspection","d":"2003-12-03","dd":"Dec 3, 2003","a":"Skyhook RSL","ty":"","x":false,"u":"/bulletins/upt/psb-20031202/"},{"id":"PSB 9122","t":"Rubber Band Shirt Stow","d":"2003-09-18","dd":"Sep 18, 2003","a":"","ty":"","x":false,"u":"/bulletins/upt/psb-9122/"},{"id":"PSB CW03-01","t":"Capewell Supplied Pins and Ripcords","d":"2003-07-15","dd":"Jul 15, 2003","a":"Capewell-supplied pins and ripcords","ty":"","x":false,"u":"/bulletins/upt/psb-cw03-01/"},{"id":"PSB 31798","t":"Double-Ended Drogue Release Riser Closing Loop","d":"1998-03-17","dd":"Mar 17, 1998","a":"Vector tandem drogue release","ty":"","x":false,"u":"/bulletins/upt/psb-31798/"},{"id":"PSB 52297","t":"Vector Tandem Diagonal Zigzag Inspection & Reinforcement","d":"1997-05-22","dd":"May 22, 1997","a":"Vector Tandem","ty":"","x":false,"u":"/bulletins/upt/psb-52297/"},{"id":"PSB 120393","t":"United Parachute Technologies Vector RSL Retro-fit","d":"1993-12-03","dd":"Dec 3, 1993","a":"Vector containers","ty":"","x":false,"u":"/bulletins/upt/psb-120393/"},{"id":"PSB 81893","t":"Recommended Lifetime on Vector Tandem Components","d":"1993-08-18","dd":"Aug 18, 1993","a":"Vector Tandem","ty":"","x":false,"u":"/bulletins/upt/psb-81893/"},{"id":"PSB 61293","t":"Incorrectly Manufactured MS-22040","d":"1993-06-12","dd":"Jun 12, 1993","a":"MS-22040 hardware","ty":"","x":false,"u":"/bulletins/upt/psb-61293/"},{"id":"PSB 50393","t":"Mandatory Automatic Activation Devices for Vector Tandem Systems","d":"1993-05-03","dd":"May 3, 1993","a":"Vector Tandem","ty":"mand","x":false,"u":"/bulletins/upt/psb-50393/"},{"id":"PSB 52192","t":"Removal of RSL Attachment Ring on Type-17 Mini Risers","d":"1992-05-21","dd":"May 21, 1992","a":"Type-17 mini risers","ty":"","x":false,"u":"/bulletins/upt/psb-52192/"},{"id":"PSB 62191","t":"Vector 1 & Vector 2 Reserve Pilot Chute Spring Compression Force Test","d":"1991-06-21","dd":"Jun 21, 1991","a":"Vector 1 / Vector 2","ty":"","x":false,"u":"/bulletins/upt/psb-62191/"},{"id":"PSB 111788","t":"Tandem Vector Checklist","d":"1988-11-11","dd":"Nov 11, 1988","a":"Vector Tandem","ty":"","x":false,"u":"/bulletins/upt/psb-111788/"},{"id":"PSB 80188","t":"Check for Incorrectly Peened Rivets on Quick Ejectors","d":"1988-08-01","dd":"Aug 1, 1988","a":"Quick ejector snaps","ty":"","x":false,"u":"/bulletins/upt/psb-80188/"},{"id":"PSB 12588","t":"Installine New Double Brake System on Existing Vector Tandem Systems","d":"1988-01-25","dd":"Jan 25, 1988","a":"Vector Tandem","ty":"","x":false,"u":"/bulletins/upt/psb-12588/"},{"id":"PSB 70187","t":"Vector Reserve Pin Protector Flap Mod for CRW","d":"1987-07-01","dd":"Jul 1, 1987","a":"Vector containers used for CRW","ty":"","x":false,"u":"/bulletins/upt/psb-70187/"},{"id":"PSB 110186","t":"3-ring Release Periodic Maintenance & Mini 3-ring Deformation","d":"1986-11-01","dd":"Nov 1, 1986","a":"3-ring releases","ty":"","x":false,"u":"/bulletins/upt/psb-110186/"},{"id":"PSB 90586","t":"Stow Slider in Rubber Band Attached to Center “B” Line Attachment","d":"1986-09-05","dd":"Sep 5, 1986","a":"","ty":"","x":false,"u":"/bulletins/upt/psb-90586/"},{"id":"PSB 70186","t":"Misuse of RW-2 Rings","d":"1986-07-01","dd":"Jul 1, 1986","a":"RW-2 rings","ty":"","x":false,"u":"/bulletins/upt/psb-70186/"},{"id":"PSB 112285","t":"Adding a Drogue System to the Vector Tandem","d":"1985-11-22","dd":"Nov 22, 1985","a":"Vector Tandem","ty":"","x":false,"u":"/bulletins/upt/psb-112285/"},{"id":"PSB 71785","t":"Stabilizer Modification to Vector Tandem Canopies","d":"1985-07-17","dd":"Jul 17, 1985","a":"Vector Tandem canopies","ty":"","x":false,"u":"/bulletins/upt/psb-71785/"},{"id":"PSB 71085","t":"Replace Pastic Disk Slider Stop with Metal Washer","d":"1985-07-10","dd":"Jul 10, 1985","a":"","ty":"","x":false,"u":"/bulletins/upt/psb-71085/"},{"id":"PSB 52485","t":"Brake Setting Modification to Vector Tandem Canopies","d":"1985-05-24","dd":"May 24, 1985","a":"Vector Tandem canopies","ty":"","x":false,"u":"/bulletins/upt/psb-52485/"},{"id":"PSB 52385","t":"Stabilizer Modification to Tandem Vector Canopies","d":"1985-05-23","dd":"May 23, 1985","a":"Vector Tandem canopies","ty":"","x":false,"u":"/bulletins/upt/psb-52385/"},{"id":"PSB 50885","t":"Replace Present Dome Slider with Trapezoidal Dome Slider","d":"1985-05-05","dd":"May 5, 1985","a":"","ty":"","x":false,"u":"/bulletins/upt/psb-50885/"},{"id":"PSB 30885","t":"Modifying the Installation of the SSE Sentinel Mk 2000 Pin Puller AAD on Certain Wonderhog Vector Systems","d":"1985-03-08","dd":"Mar 8, 1985","a":"Wonderhog/Vector with SSE Sentinel AAD","ty":"","x":false,"u":"/bulletins/upt/psb-30885/"},{"id":"PSB 10185","t":"New Down Slider and Control Line Modifications for Tandem Hilifter Main Canopy","d":"1985-01-01","dd":"Jan 1, 1985","a":"Tandem Hilifter main canopy","ty":"","x":false,"u":"/bulletins/upt/psb-10185/"},{"id":"PSB 85","t":"Reinforcing Vector Tandem Main and Reserve Canopies","d":"1985-01-01","dd":"Jan 1, 1985","a":"Vector Tandem canopies","ty":"","x":false,"u":"/bulletins/upt/psb-85/"},{"id":"PSB 21584","t":"Status of the Large 3-ring (RW-1-83)","d":"1984-02-15","dd":"Feb 15, 1984","a":"Large 3-ring (RW-1-83)","ty":"","x":false,"u":"/bulletins/upt/psb-21584/"},{"id":"PSB 22482","t":"Modifying a Wonderhog Harness to Accept a Mini-Trapezoidal Ripcord Handle","d":"1982-02-24","dd":"Feb 24, 1982","a":"Wonderhog","ty":"","x":false,"u":"/bulletins/upt/psb-22482/"},{"id":"PSB 79","t":"Recall of Certain Plastic Ripcord Handles Optional","d":"1979-01-01","dd":"Jan 1, 1979","a":"Plastic ripcord handles","ty":"adv","x":false,"u":"/bulletins/upt/psb-79/"},{"id":"PSB 90178","t":"Installation of a Wonderhog Bridle Pin","d":"1978-09-01","dd":"Sep 1, 1978","a":"Wonderhog","ty":"","x":false,"u":"/bulletins/upt/psb-90178/"},{"id":"PSB 120177","t":"Wonderhog Technical Update","d":"1977-12-01","dd":"Dec 1, 1977","a":"Wonderhog","ty":"","x":false,"u":"/bulletins/upt/psb-120177/"},{"id":"","t":"Convert Vector Freebag for Use with a Safety Stow","d":"","dd":"Undated","a":"Vector reserve freebag","ty":"","x":false,"u":"/bulletins/upt/convert-vector-freebag-for-use-with-a-safety-stow/"},{"id":"","t":"Modifying the Main Deployment Bag and Harness Diagonals for Drogue Use","d":"","dd":"Undated","a":"Vector (drogue use)","ty":"","x":false,"u":"/bulletins/upt/modifying-the-main-deployment-bag-and-harness-diagonals-for/"},{"id":"INFO-001","t":"Sigma Canopy Compatibility","d":"","dd":"Undated","a":"Sigma tandem","ty":"adv","x":false,"u":"/bulletins/upt/info-001/"},{"id":"INFO-002","t":"Tandem Vector Reserve Recertification","d":"","dd":"Undated","a":"Tandem reserves (VR-360 etc.)","ty":"adv","x":false,"u":"/bulletins/upt/info-002/"},{"id":"INFO-003","t":"Break Away Cable Lengths","d":"","dd":"Undated","a":"Vector 3 / sport","ty":"adv","x":false,"u":"/bulletins/upt/info-003/"},{"id":"INFO-004","t":"Staging Loop & Split RSL","d":"","dd":"Undated","a":"Vector / Sigma","ty":"adv","x":false,"u":"/bulletins/upt/info-004/"},{"id":"INFO-008","t":"Discontinuation of VR360 Vector Tandem Reserve","d":"","dd":"Undated","a":"VR-360 tandem reserve","ty":"adv","x":false,"u":"/bulletins/upt/info-008/"},{"id":"INFO-009","t":"Tandem container maintenance","d":"","dd":"Undated","a":"Sigma/Vector tandem containers","ty":"adv","x":false,"u":"/bulletins/upt/info-009/"},{"id":"INFO-010","t":"Sigma Main Canopy Weight Limit Change","d":"","dd":"Undated","a":"Sigma main canopies","ty":"adv","x":false,"u":"/bulletins/upt/info-010/"},{"id":"INFO-001 Rev 1 (Drogue)","t":"Sigma Drogue Repair","d":"","dd":"Undated","a":"Sigma drogue","ty":"adv","x":false,"u":"/bulletins/upt/info-001-rev-1-drogue/"},{"id":"INFO-012","t":"Lead Parachute Seals Alternatives","d":"","dd":"Undated","a":"All UPT reserves","ty":"adv","x":false,"u":"/bulletins/upt/info-012/"},{"id":"INFO-013","t":"Sigma Soft Link Compatibility","d":"","dd":"Undated","a":"Sigma tandem","ty":"adv","x":false,"u":"/bulletins/upt/info-013/"},{"id":"INFO-15","t":"Ripcord Pulley Operation (Rev 0)","d":"","dd":"Undated","a":"Sigma II","ty":"adv","x":false,"u":"/bulletins/upt/info-15/"},{"id":"","t":"Sigma Slider Evolution","d":"","dd":"Undated","a":"Sigma main canopies","ty":"adv","x":false,"u":"/bulletins/upt/sigma-slider-evolution/"},{"id":"","t":"Sigma II Packing Statement","d":"","dd":"Undated","a":"Sigma II","ty":"adv","x":false,"u":"/bulletins/upt/sigma-ii-packing-statement/"},{"id":"","t":"Emergency Procedures UPDATE (Sigma Emergency Procedures Rev 2.1, Form 326)","d":"","dd":"Undated","a":"Sigma tandem","ty":"","x":false,"u":"/bulletins/upt/emergency-procedures-update-sigma-emergency-procedures-rev-2/"},{"id":"","t":"Weight limit change (Vector/Sigma Tandem with PD-360, PD-421, PD-500, EZ-384, EZ-425, Sigma 340/370/395)","d":"","dd":"Undated","a":"Vector Tandem and Sigma Tandem with listed canopies","ty":"","x":false,"u":"https://uptvector.com/bulletins-and-newsletters/"},{"id":"","t":"Reserve canopies in Sigma","d":"","dd":"Undated","a":"Sigma / Micro Sigma","ty":"","x":false,"u":"https://uptvector.com/bulletins-and-newsletters/"}],"velocity":[{"id":"AS-001","t":"Airsports Product Service Bulletin - RSL Mini Snap Shackles (listed as 'Service Bulletin - RSL Snap Shackle, Airsports')","d":"2017-08-01","dd":"Aug 1, 2017","a":"Kong RSL mini snap shackles P/N 520.01 sold by Airsports LLC Mar-Aug 2005 (unmarked)","ty":"mand","x":false,"u":"/bulletins/velocity/as-001/"},{"id":"VSESB001 Rev 0","t":"Main Riser, Locking Loop Wear","d":"2013-06-01","dd":"Jun 1, 2013","a":"All main risers manufactured by VSE","ty":"mand","x":false,"u":"/bulletins/velocity/vsesb001-rev-0/"}],"vigil":[{"id":"PIB-01-2026 Rev. 1","t":"Vigil Cutter Service Life","d":"2026-05-06","dd":"May 6, 2026","a":"All Vigil cutters (Vigil II: factory return; Vigil 2+: field replace)","ty":"","x":false,"u":"/bulletins/vigil/pib-01-2026-rev-1/"},{"id":"PSB-02-2018","t":"Mandatory inspection - Vigil II SN 16000 to 21999","d":"2018-10-23","dd":"Oct 23, 2018","a":"Vigil II SN 16000-21999 (not all; check vigil.aero/psb-check); no military units","ty":"mand","x":false,"u":"/bulletins/vigil/psb-02-2018/"},{"id":"","t":"Update to Product Advisory battery replacement 01-2017 for Vigil I owners only","d":"2018-04","dd":"Apr 2018","a":"Vigil I","ty":"adv","x":false,"u":"/bulletins/vigil/update-to-product-advisory-battery-replacement-01-2017-for-v/"},{"id":"PSB 01-2018","t":"High Altitude Jumps above 27,000 ft","d":"2018","dd":"2018","a":"Vigil II & 2+ with software 5.05, 5.06, 6.01, 6.02","ty":"","x":false,"u":"/bulletins/vigil/psb-01-2018/"},{"id":"","t":"Cutter deformation","d":"2017-03","dd":"Mar 2017","a":"Vigil cutters","ty":"","x":false,"u":"/bulletins/vigil/cutter-deformation/"},{"id":"Product Advisory 01-2017","t":"Product advisory battery replacement","d":"2017-01","dd":"Jan 2017","a":"Vigil (battery)","ty":"adv","x":false,"u":"/bulletins/vigil/product-advisory-01-2017/"},{"id":"","t":"Statement Magnet","d":"2015-08","dd":"Aug 2015","a":"Vigil","ty":"","x":false,"u":"/bulletins/vigil/statement-magnet/"},{"id":"PSB 01-2015","t":"Possible rough edges for Cutters with DOM 03/15 to 07/15","d":"2015","dd":"2015","a":"Vigil cutters DOM 03/15-07/15","ty":"","x":false,"u":"/bulletins/vigil/psb-01-2015/"},{"id":"SB #10","t":"Difference in 14 Hour shut down for Vigil above or below #26172","d":"2013-06","dd":"Jun 2013","a":"Vigil units above/below SN 26172","ty":"","x":false,"u":"/bulletins/vigil/sb-10/"},{"id":"SB #9","t":"Waterproof inspection for all Vigil II after water landing","d":"2013-06","dd":"Jun 2013","a":"All Vigil II","ty":"","x":false,"u":"/bulletins/vigil/sb-9/"},{"id":"","t":"LCD Software version 2.20","d":"2012-03","dd":"Mar 2012","a":"Vigil with LCD software 2.20","ty":"","x":false,"u":"/bulletins/vigil/lcd-software-version-2-20/"},{"id":"SB #8","t":"Missing cutter blade for cutters with DOM 10/07 (October 2007)","d":"2011-10","dd":"Oct 2011","a":"Vigil cutters DOM 10/07","ty":"","x":false,"u":"/bulletins/vigil/sb-8/"},{"id":"SB #5","t":"Possible cutter malfunction DOM 12/07/2 (December 2007 batch 2)","d":"2009-10","dd":"Oct 2009","a":"Vigil cutters DOM 12/07 batch 2","ty":"","x":false,"u":"/bulletins/vigil/sb-5/"},{"id":"","t":"Information Bulletin - Airborne Status","d":"2009-05","dd":"May 2009","a":"Vigil","ty":"","x":false,"u":"/bulletins/vigil/information-bulletin-airborne-status/"},{"id":"","t":"Information Bulletin: Vigil Cutters","d":"2008-06","dd":"Jun 2008","a":"Vigil cutters","ty":"","x":false,"u":"/bulletins/vigil/information-bulletin-vigil-cutters/"},{"id":"SB #4","t":"Possible Loop damage with cutters DOM 03/07 (March 2007)","d":"2007-05","dd":"May 2007","a":"Vigil cutters DOM 03/07","ty":"","x":false,"u":"/bulletins/vigil/sb-4/"},{"id":"SB #3","t":"Cutters type 1 with plastic inserts DOM up to 07/06 (July 2006)","d":"2007-02","dd":"Feb 2007","a":"Type 1 cutters with plastic inserts, DOM up to 07/06","ty":"","x":false,"u":"/bulletins/vigil/sb-3/"},{"id":"","t":"Statement","d":"2006-08","dd":"Aug 2006","a":"Vigil","ty":"","x":false,"u":"/bulletins/vigil/statement/"},{"id":"","t":"Statement Activations","d":"2006-08","dd":"Aug 2006","a":"Vigil","ty":"","x":false,"u":"/bulletins/vigil/statement-activations/"},{"id":"SB #2","t":"Possible damage of Cutters type 1 with plastic inserts if located on flap","d":"2006-04","dd":"Apr 2006","a":"Type 1 cutters with plastic inserts mounted on a flap","ty":"","x":false,"u":"/bulletins/vigil/sb-2/"}],"wings":[{"id":"011926","t":"Main Container TSO Label","d":"2026-01-19","dd":"Jan 19, 2026","a":"Wings main containers (SRI 100) with misprinted 'SRI 200' TSO label, early-2000s production","ty":"adv","x":false,"u":"/bulletins/wings/011926/"},{"id":"081018","t":"Reserve Boost RSL Fix (RSL with Reserve Boost MARD)","d":"2018-10-10","dd":"Oct 10, 2018","a":"Wings with Reserve Boost MARD and RSL","ty":"mand","x":false,"u":"/bulletins/wings/081018/"},{"id":"","t":"Argus Compatibility","d":"2011-03-28","dd":"Mar 28, 2011","a":"Wings containers with Argus AAD","ty":"adv","x":false,"u":"/bulletins/wings/argus-compatibility/"},{"id":"08325","t":"Mid-flap stiffener update and main packing addendum","d":"2008-03-31","dd":"Mar 31, 2008","a":"Wings models W1-1EXT, W5-1EXT, W4","ty":"adv","x":false,"u":"/bulletins/wings/08325/"}]},"makers":{"aerodyne":{"name":"Aerodyne","sb":"aerodyne-research","none":false},"alti-2":{"name":"Alti-2","sb":"alti-2","none":false},"butler":{"name":"Butler Parachute Systems","sb":"butler-parachute-systems","none":false},"cypres":{"name":"CYPRES","sb":"cypres-airtec","none":false},"firebird":{"name":"Firebird","sb":"firebird","none":false},"fluid-wings":{"name":"Fluid Wings","sb":"fluid-wings","none":false},"freefall-data-systems":{"name":"Freefall Data Systems","sb":"freefall-data-systems","none":false},"icarus":{"name":"Icarus Canopies (NZ Aerosports)","sb":"icarus-canopies-nz-aerosports","none":false},"jump-shack":{"name":"Jump Shack","sb":"","none":false},"jyro":{"name":"JYRO","sb":"jyro-formerly-nz-aerosports","none":false},"larsen-brusgaard":{"name":"L&B","sb":"","none":false},"m2":{"name":"MarS m2","sb":"m2-aad-mars","none":false},"mars":{"name":"MarS","sb":"mars-a-s-containers-reserves-atl","none":false},"mirage":{"name":"Mirage","sb":"mirage-systems","none":false},"para-phernalia":{"name":"Para-Phernalia","sb":"para-phernalia-softie","none":false},"parasport":{"name":"Parasport","sb":"","none":false},"paratec":{"name":"Paratec","sb":"paratec","none":false},"peregrine":{"name":"Peregrine","sb":"","none":true},"performance-designs":{"name":"Performance Designs","sb":"performance-designs","none":false},"precision":{"name":"Precision Aerodynamics","sb":"precision-aerodynamics","none":false},"rigging-innovations":{"name":"Rigging Innovations","sb":"sun-path-products-and-rigging-innovations","none":false},"sun-path":{"name":"Sun Path","sb":"sun-path-products-and-rigging-innovations","none":false},"upt":{"name":"UPT","sb":"upt-vector-sigma-micron","none":false},"velocity":{"name":"Velocity","sb":"velocity-sports-equipment-infinity","none":false},"vigil":{"name":"Vigil","sb":"vigil-advanced-aerospace-designs","none":false},"wings":{"name":"Wings","sb":"wings-sunrise-manufacturing","none":false}}}</script>
</section>
<?php } ?>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/foot.html'); ?>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">document.addEventListener("change",function(e){var s=e.target,m;if(s.tagName!=="SELECT"||!(m=(s.name||"").match(/^(?:parts|card)\[(\w+?)\](?:\[mfr\])?$/)))return;var i=s.form&&s.form.querySelector('[data-model-for="'+m[1]+'"]');if(!i)return;var o=s.options[s.selectedIndex],dl=o&&o.getAttribute("data-dl");if(!dl&&o){var mk=o.value.indexOf("mk:")===0?o.value.slice(3):o.value;[].forEach.call(document.querySelectorAll('datalist[id^="rmm-'+m[1]+'-"]'),function(d){if(d.getAttribute("data-mk")===mk)dl=d.id;});}if(dl)i.setAttribute("list",dl);else i.removeAttribute("list");});</script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">document.addEventListener("change",function(e){var i=e.target;if(!i.matches||!i.matches("input[data-shrink]")||!i.files||!i.files[0]||!window.DataTransfer)return;
    var f=i.files[0];if(!/^image\//.test(f.type)||f.size<1500000)return;var u=URL.createObjectURL(f),m=new Image();m.onload=function(){var k=Math.min(1,2000/Math.max(m.width,m.height)),c=document.createElement("canvas");
    c.width=Math.round(m.width*k);c.height=Math.round(m.height*k);c.getContext("2d").drawImage(m,0,0,c.width,c.height);URL.revokeObjectURL(u);c.toBlob(function(b){if(!b)return;var d=new DataTransfer();
    d.items.add(new File([b],"card.jpg",{type:"image/jpeg"}));i.files=d.files;},"image/jpeg",0.85);};m.src=u;});</script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">(function(){function op(){var e=location.hash&&document.getElementById(location.hash.slice(1));if(e&&e.tagName==="DETAILS"){e.open=true;e.scrollIntoView();}}window.addEventListener("hashchange",op);op();})();</script>
<?php if (!$p) { ?>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
// My Rig: remembers the reader's gear on this device (localStorage), shows the matching
// manuals and service bulletins, and works out when the reserve repack is due.
(function(){
  var D=JSON.parse(document.getElementById("rigdata").textContent);
  var K="sm-rig", KS="sm-rig-seen", PARTS=["container","main","reserve","aad","altimeter"];
  var NAMES={container:"Container",main:"Main canopy",reserve:"Reserve canopy",aad:"AAD",altimeter:"Altimeter"};
  var REPACK_DAYS=180;
  var sels={}, dateIn=document.getElementById("rp-date"), rpOut=document.getElementById("rp-out"), out=document.getElementById("rig-out");
  document.querySelectorAll("#myrig select").forEach(function(s){ sels[s.getAttribute("data-part")]=s; });
  // Under each maker: a model box (with that maker's models suggested) and, for "Other", a box for the name.
  function box(p,k){ return document.getElementById("rig-"+k+"-"+p); }
  function syncBoxes(p){
    var o=sels[p].options[sels[p].selectedIndex], v=sels[p].value, mo=box(p,"model"), ot=box(p,"other");
    if(ot) ot.classList.toggle("on",v==="other");
    if(mo){ mo.classList.toggle("off",!v||v==="other"); var dl=o&&o.getAttribute("data-dl"); if(dl) mo.setAttribute("list",dl); else mo.removeAttribute("list"); }
  }
  function extras(p,st){ ["model","other"].forEach(function(k){ var b=box(p,k); if(b) b.value=st[p+"_"+k]||""; }); syncBoxes(p); }
  document.getElementById("myrig").classList.add("on");
  var pick=document.getElementById("rigpick"); if(pick) pick.classList.add("on");

  function load(){ try{ return JSON.parse(localStorage.getItem(K))||{}; }catch(e){ return {}; } }
  function save(st){ try{ localStorage.setItem(K, JSON.stringify(st)); }catch(e){} }
  // "new since your last visit": remember the previous visit date, then move it to today
  var seen=null; try{ seen=localStorage.getItem(KS); localStorage.setItem(KS, new Date().toISOString().slice(0,10)); }catch(e){}

  // a shared link (#rig=container:id,aad:id,...) fills in the gear
  var st=load();
  var m=location.hash.match(/^#rig=([^&]+)/);
  if(m){
    st={rp:st.rp||""};
    decodeURIComponent(m[1]).split(",").forEach(function(kv){ var i=kv.indexOf(":"), k=kv.slice(0,i), v=kv.slice(i+1); try{ v=decodeURIComponent(v); }catch(e){} if(PARTS.indexOf(k.replace(/_(model|other)$/,""))>-1) st[k]=v; });
    save(st);
    history.replaceState(null,"",location.pathname+location.search+"#myrig");
  }
  PARTS.forEach(function(p){ if(st[p]) sels[p].value=st[p]; if(sels[p].value!==st[p]) sels[p].value=""; extras(p,st); });
  if(st.rp) dateIn.value=st.rp;

  function esc(t){ return String(t).replace(/[&<>"']/g,function(c){ return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]; }); }
  function opt(p){ var v=sels[p].value; return D.opts[p].filter(function(o){ return o.id===v; })[0]; }
  function parseDay(s){ var a=s.split("-"); return new Date(+a[0], a[1]-1, +a[2]); }
  function fmt(d){ return d.toLocaleDateString(undefined,{weekday:"short",year:"numeric",month:"long",day:"numeric"}); }
  function ymd(d){ return d.getFullYear()+String(d.getMonth()+1).padStart(2,"0")+String(d.getDate()).padStart(2,"0"); }
  function dueDate(){ if(!dateIn.value) return null; var d=parseDay(dateIn.value); d.setDate(d.getDate()+REPACK_DAYS); return d; }

  function viewer(h){ return "/viewer/?file="+encodeURIComponent("/"+h).replace(/%2F/g,"/"); }

  function renderRepack(){
    var due=dueDate(); var ics=document.getElementById("rig-ics");
    ics.classList.toggle("hide",!due);
    if(!due){ rpOut.className="rp-out"; rpOut.innerHTML=""; return; }
    var today=new Date(); today.setHours(0,0,0,0);
    var days=Math.round((due-today)/864e5);
    var cls="rp-out show"+(days<0?" over":days<=30?" warn":"");
    var line=days<0?"Overdue by "+(-days)+" day"+(days===-1?"":"s")+". Do not jump this rig until a rigger repacks the reserve."
            :days===0?"Due today.":days+" day"+(days===1?"":"s")+" left.";
    rpOut.className=cls;
    rpOut.innerHTML="Reserve repack due by<b>"+esc(fmt(due))+"</b>"+esc(line);
  }

  function renderGear(){
    var html="", docs=[], seenDoc={}, makersShown={};
    PARTS.forEach(function(p){
      var o=opt(p); if(!o) return;
      o.docs.forEach(function(d){ if(!seenDoc[d[1]]){ seenDoc[d[1]]=1; docs.push([NAMES[p],d[0],d[1]]); } });
    });
    if(docs.length){
      html+="<h3>Your manuals</h3><ul>";
      docs.forEach(function(d){
        html+='<li><span class="rk">'+esc(d[0])+'</span><br>'+esc(d[1])+'<br><a href="'+esc(viewer(d[2]))+'">Read it here</a> &middot; <a href="/'+esc(d[2])+'" download="">Download</a></li>';
      });
      html+="</ul>";
      var bl=[], notes=[];
      PARTS.forEach(function(p){
        var o=opt(p); if(!o) return;
        var mk=D.makers[o.maker], list=D.sb[o.maker]||[], hits=0;
        list.forEach(function(b){
          var hay=(b.t+" "+b.a+" "+b.id).toLowerCase();
          if(o.kw.some(function(k){ return hay.indexOf(k)>-1; })&&!(o.nx||[]).some(function(k){ return hay.indexOf(k)>-1; })){
            hits++;
            if(!bl.some(function(x){ return x.b===b; })) bl.push({b:b,p:p});
          }
        });
        if(!makersShown[o.maker]){
          makersShown[o.maker]=1;
          if(mk.none) notes.push(esc(mk.name)+" publishes no service bulletins.");
          else if(list.length) notes.push('<a href="/bulletins/#'+esc(mk.sb)+'">All '+list.length+" "+esc(mk.name)+" bulletins</a>");
        }
      });
      bl.sort(function(x,y){ return x.b.d<y.b.d?1:x.b.d>y.b.d?-1:0; });
      html+="<h3>Service bulletins that mention your gear ("+bl.length+")</h3><ul>";
      if(!bl.length) html+="<li>None found for these models. Your rigger can confirm by serial number.</li>";
      var SHOW=6, ya=new Date(); ya.setFullYear(ya.getFullYear()-1); var yearAgo=ya.toISOString().slice(0,10); // only last year's mandatory bulletins show red
      bl.forEach(function(x,i){
        var b=x.b, tags="";
        if(seen&&b.d&&b.d>seen) tags+='<span class="tg new">New</span>';
        if(b.ty==="mand") tags+=(!b.x&&b.d&&b.d>=yearAgo)?'<span class="tg mand">Mandatory</span>':'<span class="tg old">Mandatory in '+esc(String(b.d||"").slice(0,4))+'</span>'; else if(b.ty==="adv") tags+='<span class="tg adv">Advisory</span>';
        if(b.x) tags+='<span class="tg old">Superseded</span>';
        var t=b.u?'<a class="rt" href="'+esc(b.u)+'"'+(b.u.charAt(0)==="/"?"":' rel="noopener" target="_blank"')+">"+esc(b.t)+"</a>":'<span class="rt">'+esc(b.t)+"</span>";
        html+='<li class="'+(b.x?"sup":"")+(i>=SHOW&&!(seen&&b.d>seen)?" more":"")+'"><span class="rk">'+esc(b.dd)+" &middot; "+esc(NAMES[x.p])+"</span><br>"+t+tags
            +(b.a?'<span class="rmeta">Applies to: '+esc(b.a)+"</span>":"")+"</li>";
      });
      html+="</ul>";
      if(bl.length>SHOW) html+='<button type="button" class="rbtn ghost rmore" id="rig-more">Show all '+bl.length+" bulletins</button>";
      if(notes.length) html+='<p class="rig-note">'+notes.join(" &middot; ")+"</p>";
    }
    var bare=[]; PARTS.forEach(function(p){ var v=sels[p].value; if(v&&!opt(p)) bare.push(NAMES[p]+": "+(v==="other"?"your maker":v.slice(3))); });
    if(bare.length) html+='<p class="rig-note">No manuals in our library yet for '+esc(bare.join(", "))+'. We\'re adding more makers; your rigger can find the manual by maker and model.</p>';
    out.innerHTML=html; out.classList.remove("all");
    var more=document.getElementById("rig-more");
    if(more) more.addEventListener("click",function(){ out.classList.add("all"); more.remove(); });
    document.getElementById("rig-share").classList.toggle("hide",!docs.length);
    document.getElementById("rig-clear").classList.toggle("hide",!docs.length&&!dateIn.value);
  }

  function update(){
    var s={rp:dateIn.value};
    PARTS.forEach(function(p){ if(sels[p].value){ s[p]=sels[p].value; ["model","other"].forEach(function(k){ var b=box(p,k); if(b&&b.value.trim()&&!(k==="other"?sels[p].value!=="other":sels[p].value==="other")) s[p+"_"+k]=b.value.trim().slice(0,60); }); } syncBoxes(p); });
    save(s); renderRepack(); renderGear();
  }
  PARTS.forEach(function(p){ sels[p].addEventListener("change",function(){ update(); if(typeof gtag==="function") gtag("event","myrig_pick",{part:p,item:sels[p].value}); }); });
  dateIn.addEventListener("change",update);
  PARTS.forEach(function(p){ ["model","other"].forEach(function(k){ var b=box(p,k); if(b) b.addEventListener("change",update); }); });

  document.getElementById("rig-clear").addEventListener("click",function(){
    PARTS.forEach(function(p){ sels[p].value=""; extras(p,{}); }); dateIn.value=""; update();
  });

  document.getElementById("rig-share").addEventListener("click",function(){
    var bits=[], cur=load(); PARTS.forEach(function(p){ if(sels[p].value){ bits.push(p+":"+encodeURIComponent(sels[p].value)); ["model","other"].forEach(function(k){ if(cur[p+"_"+k]) bits.push(p+"_"+k+":"+encodeURIComponent(cur[p+"_"+k])); }); } });
    var url=location.origin+"/#rig="+encodeURIComponent(bits.join(","));
    var btn=this, done=function(){ btn.textContent="Link copied"; setTimeout(function(){ btn.innerHTML="&#128279; Copy link to my rig"; },2500); };
    if(navigator.share&&/Mobi|Android|iPhone/i.test(navigator.userAgent)){ navigator.share({title:"My rig on SkyManuals.com",url:url}).catch(function(){}); }
    else if(navigator.clipboard){ navigator.clipboard.writeText(url).then(done,function(){ prompt("Copy this link:",url); }); }
    else prompt("Copy this link:",url);
    if(typeof gtag==="function") gtag("event","myrig_share");
  });

  // Calendar file: an all-day event on the due date, with alerts 14 days and 1 day before.
  document.getElementById("rig-ics").addEventListener("click",function(){
    var due=dueDate(); if(!due) return;
    var end=new Date(due); end.setDate(end.getDate()+1);
    var stamp=new Date().toISOString().replace(/[-:]/g,"").replace(/\.\d+/,"");
    var ics=["BEGIN:VCALENDAR","VERSION:2.0","PRODID:-//SkyManuals.com//My Rig//EN","CALSCALE:GREGORIAN","METHOD:PUBLISH",
      "BEGIN:VEVENT","UID:repack-"+ymd(due)+"@skymanuals.com","DTSTAMP:"+stamp,
      "DTSTART;VALUE=DATE:"+ymd(due),"DTEND;VALUE=DATE:"+ymd(end),
      "SUMMARY:Reserve repack due","DESCRIPTION:Your reserve repack is due today (180 days since "+dateIn.value+"). Book your rigger. Manuals: https://skymanuals.com/#myrig",
      "BEGIN:VALARM","ACTION:DISPLAY","DESCRIPTION:Reserve repack due in 2 weeks","TRIGGER:-P14D","END:VALARM",
      "BEGIN:VALARM","ACTION:DISPLAY","DESCRIPTION:Reserve repack due tomorrow","TRIGGER:-P1D","END:VALARM",
      "END:VEVENT","END:VCALENDAR"].join("\r\n");
    var a=document.createElement("a");
    a.href=URL.createObjectURL(new Blob([ics],{type:"text/calendar"}));
    a.download="reserve-repack.ics"; document.body.appendChild(a); a.click();
    setTimeout(function(){ URL.revokeObjectURL(a.href); a.remove(); },1000);
    if(typeof gtag==="function") gtag("event","myrig_calendar");
  });

  // Email reminders: shown once a repack date is entered
  var rmForm=document.getElementById("rm-form"), rmMsg=document.getElementById("rm-msg"), rmGo=document.getElementById("rm-go");
  function rmShow(){ rmForm.classList.toggle("show",!!dateIn.value); }
  dateIn.addEventListener("change",rmShow);
  document.getElementById("rig-clear").addEventListener("click",rmShow);
  rmForm.addEventListener("submit",function(e){
    e.preventDefault();
    var name=document.getElementById("rm-name").value.trim(), email=document.getElementById("rm-email").value.trim();
    var say=function(t,ok){ rmMsg.textContent=t; rmMsg.className="rm-msg "+(ok?"ok":"err"); };
    if(!name) return say("Please enter your first name.");
    if(!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) return say("Please enter a valid email address.");
    if(!dateIn.value) return say("Enter your last reserve repack date above first.");
    var rig=[], parts={}, cur=load(); PARTS.forEach(function(p){ var v=sels[p].value; if(!v) return; var o=opt(p), t=o?o.label:v==="other"?(cur[p+"_other"]||"Other"):v.slice(3);
      if(cur[p+"_model"]&&t.toLowerCase().indexOf(cur[p+"_model"].toLowerCase())<0) t+=" "+cur[p+"_model"];
      rig.push(NAMES[p]+": "+t); parts[p]=v; ["model","other"].forEach(function(k){ if(cur[p+"_"+k]) parts[p+"_"+k]=cur[p+"_"+k]; }); });
    rmGo.disabled=true; say("Sending...",true);
    fetch("/reminders/api.php",{method:"POST",headers:{"Content-Type":"application/json"},
      body:JSON.stringify({label:document.getElementById("rm-label").value.trim(),name:name,email:email,repack:dateIn.value,rig:rig.join("; "),parts:parts,website:document.getElementById("rm-web").value})})
      .then(function(r){ return r.json(); })
      .then(function(j){ say(j.msg||"Something went wrong.",j.ok); if(j.ok&&typeof gtag==="function") gtag("event","reminder_signup"); })
      .catch(function(){ say("We couldn't reach the server. Please try again."); })
      .then(function(){ rmGo.disabled=false; });
  });
  rmShow();

  renderRepack(); renderGear();

  // Signed in on this device (the smj flag; the real sign-in is an HttpOnly cookie): show their rigs here,
  // straight from their reminders and their riggers' data cards, and fill in My Rig with the one they pick.
  var meBox=document.getElementById("rig-me"), KM="sm-rig-me";
  if(meBox&&/(?:^|; )smj=1/.test(document.cookie)){
    fetch("/reminders/me.php",{credentials:"same-origin"}).then(function(r){ return r.json(); }).then(function(j){
      if(!j||!j.signed||!j.rigs||!j.rigs.length) return;
      var cur=0; try{ cur=+localStorage.getItem(KM)||0; }catch(e){} if(!j.rigs[cur]) cur=0;
      function use(i){
        var r=j.rigs[i]; cur=i; try{ localStorage.setItem(KM,String(i)); }catch(e){}
        PARTS.forEach(function(p){ sels[p].value=r.sel[p]||""; if(sels[p].value!==(r.sel[p]||"")) sels[p].value=""; extras(p,r.sel); });
        dateIn.value=r.repack||""; update(); rmShow(); draw();
      }
      function draw(){
        var h='<h3>Signed in'+(j.name?" as "+esc(j.name):"")+': your rigs</h3><ul>';
        j.rigs.forEach(function(r,i){
          var left="";
          if(r.due){ var d=parseDay(r.due), t=new Date(); t.setHours(0,0,0,0); var n=Math.round((d-t)/864e5); left=n<0?"Overdue by "+(-n)+" days":n+" days left"; }
          h+='<li'+(i===cur?' class="on"':'')+'><b>'+esc(r.label)+'</b>'+(left?' <span class="me-due'+(r.due&&left.indexOf("Overdue")===0?' over':'')+'">'+esc(left)+'</span>':'')
            +(r.keeper?'<br><span class="me-k">Data card kept by '+esc(r.keeper)+'</span>':'')
            +(r.gear?'<br><span class="me-g">'+esc(r.gear)+'</span>':'')
            +(i===cur?'<br><span class="me-k">Shown below</span>':'<br><button type="button" class="rbtn me-use" data-i="'+i+'">Show this rig below</button>')+'</li>';
        });
        meBox.innerHTML=h+'</ul><p class="rig-note"><a href="/myrig/">Open My Rig</a> &middot; <a href="/signout/">Log out</a></p>';
        meBox.classList.add("show");
        var ro=document.querySelector(".rig-open"); if(ro) ro.classList.add("hide");
      }
      meBox.addEventListener("click",function(e){ var b=e.target.closest(".me-use"); if(b) use(+b.getAttribute("data-i")); });
      use(cur);
    }).catch(function(){});
  }
  // links like /#myrig or /#cat-aads: the sections were hidden until now, so jump once they show
  var target=location.hash&&document.getElementById(location.hash.slice(1));
  if(target&&/^#(myrig|rigpick|cat-)/.test(location.hash)){
    if(target.classList.contains("box")) target.classList.add("expanded");
    setTimeout(function(){ target.scrollIntoView(); },0);
  }
})();

</script>
<?php } ?>

</body>
</html>
