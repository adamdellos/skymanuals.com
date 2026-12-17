<?php
// /myrig/ : a jumper's page (own rigs, riggers' records, reminders). Sign-in comes only from the session cookie; email links are
// one-time sign-in links (?k=), or unsubscribe-only (?t=...&a=unsub). See the top of this file.
// Links only show a button; changes happen on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/myrigger.php';
require '/home/skymanuals/reminders/gearlog.php';    // My gear: inventory, which rig each piece is in, jump counts, history   // loads riggers.php, locator.php and lib.php too; riggers' records are joined by email
const MR_UNC = '/*UNC_JSON*/';   // unclaimed rigging lofts (src/riggers-unclaimed.json), written by src/build.py, for "Add your rigger"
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
<!-- REMINDERS_BODY -->
