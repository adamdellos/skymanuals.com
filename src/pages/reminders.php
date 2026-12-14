<?php
// /reminders/?t=TOKEN[&a=confirm|unsub|repacked&r=RIG|&add=...] : confirm, manage rigs, or stop repack reminders.
// Links only show a button; changes happen on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/riggers.php';   // loads lib.php too; riggers' records are joined by email
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$a = (string)($_GET['a'] ?? $_POST['a'] ?? '');
// This device remembers the private link once it has been opened, so /reminders/ alone opens your page.
// (rm_remember and RM_COOKIE live in riggers.php: 24 hours, plus the site-wide Log out flag)
$fromCookie = false;
if ($t === '' && isset($_COOKIE[RM_COOKIE])) { $t = rm_remembered(); $fromCookie = true; if ($t === '') { rm_remember(''); $fromCookie = false; } }
$signinMsg = ''; $signinErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $a === 'signout') {
    rm_remember(''); header('Location: /reminders/?out=1', true, 303); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $a === 'signin') {
    $em = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!empty($_POST['website'])) $signinMsg = 'Check your email.';
    elseif (!filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($em) > 120) $signinErr = 'Please enter a valid email address.';
    elseif (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 6, 3600, 'signin') || !rm_rate_ok($em, 3, 86400, 'signin-to')) $signinErr = 'We already sent a few of these. Please check your inbox and spam folder, or try again later.';
    else {
        $ok = rm_send_signin($em);
        rm_log(null, 'sign-in links ' . ($ok ? 'sent' : 'not sent (no match)'));
        // the same answer either way, so nobody can test which addresses are signed up
        $signinMsg = 'If that email has repack reminders or a rigger who keeps records for it, we just emailed you your private links. Check your inbox (and spam folder).';
    }
    $t = '';
}
$rid = (int)($_GET['r'] ?? $_POST['r'] ?? 0);
$cid = (int)($_GET['cid'] ?? $_POST['cid'] ?? 0);

// One page per person. The private link can be their own My Rig link or a link a rigger sent them:
// either way the email behind it joins their own rigs and every approved rigger's records.
function person_from($t) {
    if ($t === '') return null;
    $s = rm_get_by_token($t);
    if ($s) return ['s' => $s, 'via' => null, 'email' => rg_norm_email($s['email'])];
    $c = rg_customer_by_token($t);
    $r = $c ? rg_rigger($c['rigger_id']) : null;
    if (!$c || !$r || $r['status'] !== 'approved') return null;
    $e = rg_norm_email($c['email']);
    return ['s' => $e !== '' ? rg_sub_by_email($e) : null, 'via' => $c, 'email' => $e];
}
function person_recs($p) {
    if ($p['email'] !== '') return rg_records_by_email($p['email']);
    $c = $p['via'];
    return [['c' => $c, 'r' => rg_rigger($c['rigger_id']), 'rigs' => rg_rigs_of($c['id'])]];
}
function own_rig($s, $rid) {
    if (!$s) return null;
    foreach (rm_rigs($s['id']) as $r) if ((int)$r['id'] === $rid) return $r;
    return null;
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

$p = person_from($t);
if ($p && !$fromCookie) rm_remember($t);
if (!$p && $fromCookie) { rm_remember(''); $fromCookie = false; $t = ''; }
$s = $p ? $p['s'] : null;
$msg = ''; $err = ''; $view = '';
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
    return $ph['rig_id'] > 0 && $p['s'] && own_rig($p['s'], (int)$ph['rig_id']);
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
        $msg = "You're all set. We'll email you 30 days, 7 days and 1 day before each repack is due. We also emailed you a link to this page: bookmark it to add rigs or update dates later.";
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
            if ($lk) {   // linked: the rigger's data card is the gear record; only parts it doesn't cover change here
                $keep = rm_rig_parts($r);
                foreach (array_diff(array_keys(rm_gear()['opts']), array_keys(RG_PARTS)) as $pt) { unset($keep[$pt], $keep[$pt . '_other']); if (isset($new[$pt])) $keep[$pt] = $new[$pt]; if (isset($new[$pt . '_other'])) $keep[$pt . '_other'] = $new[$pt . '_other']; }
                $new = rg_parts_from_card(rg_card($lk['g']), $keep);
            }
            rm_save_parts($r['id'], $new);
            $msg = 'Saved ' . $l . '.';
        }
        else $err = 'Please give the rig a name.';
    } elseif ($a === 'link') {
        $r = own_rig($s, $rid);
        if (!$r) $err = 'That rig is no longer on your list.';
        elseif (!rg_link_rig($s, $r, (int)($_POST['g'] ?? 0))) $err = 'That rigger record is no longer available.';
        else { rm_log($s['id'], 'rig ' . $r['id'] . ' link ' . (int)($_POST['g'] ?? 0)); $msg = (int)($_POST['g'] ?? 0) ? 'Linked. ' . $r['label'] . ' now follows your rigger\'s repack dates.' : 'Unlinked ' . $r['label'] . '.'; }
    } elseif ($a === 'rg_give') {
        // the jumper hands one of their own rigs to a rigger: a data card in that rigger's portal, linked to this rig
        $r = own_rig($s, $rid);
        $x = rec_of($recs, $cid);
        if (!$r || !$x) $err = 'That rig or rigger is no longer on your list.';
        elseif (rg_linked_rig($s, $r)) $err = 'That rig is already linked to a rigger\'s record.';
        elseif (count($x['rigs']) >= RG_MAX_RIGS_PER_CUSTOMER) $err = 'That rigger already keeps the most rigs we allow for one person.';
        else {
            rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, repack, created) VALUES (?,?,?,?,?,?)',
                 [$x['c']['id'], $x['r']['id'], $r['label'], json_encode(rg_card_from_parts(rm_rig_parts($r))), $r['repack'], $now]);
            $ng = (int)rg_db()->lastInsertId();
            rg_link_rig($s, $r, $ng);
            rg_check_moves(rg_rig_email(rg_row('SELECT * FROM rg_rigs WHERE id = ?', [$ng])));
            rm_log($s['id'], 'rig ' . $r['id'] . ' shared as rigger rig ' . $ng);
            $msg = $r['label'] . ' is now in ' . rg_first_name($x['r']) . '\'s portal with your gear and repack date. Their reminders and pack log take it from here, and you get one email, not two.';
        }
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
        if ($r) { rg_photos_drop(0, $r['id']); $db->prepare('DELETE FROM rigs WHERE id = ?')->execute([$r['id']]); rm_log($s['id'], 'rig ' . $r['id'] . ' removed'); $msg = 'Removed ' . $r['label'] . '.'; }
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
    }
    $p = person_from($t);
    $s = $p ? $p['s'] : null;
}

if (!$p) {
    $view = '<h1>Your rigs</h1>'
        . ($signinMsg ? '<p class="callout">' . rm_h($signinMsg) . '</p>' : '') . ($signinErr ? '<p class="callout rm-err">' . rm_h($signinErr) . '</p>' : '')
        . ($t !== '' ? '<p class="callout rm-err">That link doesn\'t work. It may have been copied only in part. Enter your email below and we\'ll send a fresh one.</p>' : '')
        . (isset($_GET['out']) ? '<p class="callout">Signed out on this device.</p>' : '')
        . '<div class="rm-rig"><h2>Email me my link</h2><p>Enter the email you use for My Rig reminders or that your rigger has. We\'ll email you a private link to your rigs: your own reminders and every rigger who keeps your repack records, all on one page.</p>'
        . '<form method="post" action="/reminders/"><input type="hidden" name="a" value="signin">'
        . '<label>Email <input type="email" name="email" maxlength="120" autocomplete="email" required></label>'
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">Email me my link</button></form>'
        . '<p class="meta">No password. Once you open the link on a device, that device keeps you signed in for 24 hours, so this page opens straight to your rigs.</p></div>'
        . '<p>Not signed up yet? Pick your gear and repack date in <a href="/#myrig">My Rig</a> and choose "Send me reminders".</p>';
} else {
    $hid = '<input type="hidden" name="t" value="' . rm_h($t) . '">';
    $act = function ($x, $r = 0, $c = 0) use ($hid) { return '<form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="' . $x . '">' . ($r ? '<input type="hidden" name="r" value="' . (int)$r . '">' : '') . ($c ? '<input type="hidden" name="cid" value="' . (int)$c . '">' : ''); };
    $rigs = $s ? rm_rigs($s['id']) : [];
    $today = gmdate('Y-m-d');
    // photo thumbnails and the upload form for one rig: $r = own rig id, $g = rigger rig id
    $photoBox = function ($photos, $r, $g, $cid, $who) use ($act, $hid, $t) {
        $grid = rg_photo_grid($photos, function ($i) use ($t) { return '/reminders/?photo=' . $i . '&t=' . $t; }, function ($ph) use ($act, $r, $cid) {
            return $ph['by_who'] === 'jumper' ? $act('photo_del', $r, $cid) . '<input type="hidden" name="phid" value="' . (int)$ph['id'] . '"><button class="rg-link">Remove</button></form>' : ''; });
        $up = count($photos) < RG_PHOTO_MAX ? str_replace('<form method="post"', '<form method="post" enctype="multipart/form-data"', $act('photo_add', $r, $cid))
            . ($g ? '<input type="hidden" name="g" value="' . (int)$g . '">' : '') . '<label>Add a photo of the data card <input type="file" name="photo" accept="image/*" data-shrink required></label><button class="rm-btn">Upload photo</button></form>' : '';
        return '<details' . ($photos ? ' open' : '') . '><summary>Data card photos (' . count($photos) . ')</summary>' . $grid . $up
            . '<p class="meta">' . ($who !== '' ? rm_h($who) . ' sees these photos too. ' : 'Only you see these. Link this rig to your rigger\'s record to share them. ') . 'Photos you add, you can remove.</p></details>';
    };
    $recs = person_recs($p);
    $rgopts = []; $linkedG = [];
    foreach ($recs as $x) foreach ($x['rigs'] as $g) $rgopts[(int)$g['id']] = rg_first_name($x['r']) . ': ' . $g['label'];
    foreach ($rigs as $r) if (rg_linked_rig($s, $r)) $linkedG[(int)$r['rg_rig_id']] = $r['label'];
    $name = $s ? $s['name'] : $p['via']['first'];
    $chip = function ($days) { return $days === null ? '' : ($days < 0 ? '<span class="rm-due over">Overdue by ' . (-$days) . ' days</span>' : '<span class="rm-due' . ($days <= 30 ? ' warn' : '') . '">' . $days . ' days left</span>'); };
    $via = $p['via'];
    $view = '<h1>Your rigs</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . '</p>' : '')
        . '<p>Hi ' . rm_h($name) . '. Your own rigs and what your riggers keep for you, in one place.</p>';
    // arrived from a rigger's email: "yes, remind me" or "stop" for that rigger, front and center
    if ($via && !$msg && ($a === 'yes' || $a === 'unsub')) {
        $x = rec_of($recs, (int)$via['id']);
        if ($x && $a === 'yes' && !rg_customer_on($x['c'])) $view .= '<div class="rm-rig rm-new"><p>Want a friendly email from ' . rm_h($x['r']['name']) . ' 30 days, 7 days and 1 day before each reserve repack is due?</p>' . $act('rg_yes', 0, $via['id']) . '<button class="rm-btn ok">Yes, send me reminders</button></form></div>';
        if ($x && $a === 'unsub' && rg_customer_on($x['c'])) $view .= '<div class="rm-rig rm-new"><p>Stop reminder emails from ' . rm_h($x['r']['name']) . '? They still keep your repack dates.</p>' . $act('rg_stop', 0, $via['id']) . '<button class="rm-btn stop">Yes, stop these emails</button></form></div>';
    }
    if ($s && !$s['confirmed'] && !$s['unsubscribed'] && !$msg) {
        $view .= '<p>Your My Rig reminders are <b>waiting for you to confirm</b>.</p>' . $act('confirm') . '<button class="rm-btn">Confirm my reminders</button></form>';
    }
    if ($add && !$msg) {
        $view .= '<div class="rm-rig rm-new"><h2>Add this rig?</h2>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($add['l']) . '" required></label>'
            . rm_gear_selects($add['p'])
            . '<label>Last reserve repack <input type="date" name="repack" value="' . rm_h($add['d']) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add this rig</button></form></div>';
    }

    // ---- the rigs they look after themselves (My Rig): all editable ----
    $view .= '<h2>My rigs</h2>'
        . ($s ? '<p>My Rig reminders are <b>' . ($s['unsubscribed'] ? 'off' : ($s['confirmed'] ? 'on' : 'waiting for you to confirm')) . '</b>.</p>' : '')
        . '<p class="meta">Your gear and repack dates. Repacked early, rode your reserve, or had it opened for an inspection? Just set the new date: the 180 days start over and your reminders reset.</p>';
    if (!$rigs) $view .= '<p>No rigs of your own yet.' . ($recs ? ' Add one below, or use "Add to my rigs" on a rig your rigger keeps.' : ' Add one below.') . '</p>';
    foreach ($rigs as $r) {
        $lk = rg_linked_rig($s, $r);
        if ($lk) { rg_sync_card($lk['g']['id']); $r = own_rig($s, $r['id']); }   // pick up the rigger's latest data card
        $parts = rm_rig_parts($r);
        $r['gear'] = $parts ? rm_parts_text($parts) : $r['gear'];
        if ($lk) {   // shown straight from the rigger's data card, plus what it doesn't cover (the altimeter)
            $extra = array_diff_key($parts, array_flip(array_merge(array_keys(RG_PARTS), array_map(function ($p) { return $p . '_size'; }, array_keys(RG_PARTS)), array_map(function ($p) { return $p . '_other'; }, array_keys(RG_PARTS)))));
            $r['gear'] = implode('; ', array_filter([rg_card_summary(rg_card($lk['g'])), $extra ? rm_parts_text($extra) : '']));
        }
        $hl = ($a === 'repacked' && (int)$r['id'] === $rid) ? ' rm-hl' : '';
        $o = '';
        if ($rgopts) { $o = '<option value="0">Not linked</option>'; foreach ($rgopts as $id => $l) $o .= '<option value="' . $id . '"' . ($lk && (int)$r['rg_rig_id'] === $id ? ' selected' : '') . '>' . rm_h($l) . '</option>'; }
        $view .= '<div class="rm-rig' . $hl . '" id="rig-' . (int)$r['id'] . '"><h3>' . rm_h($r['label']) . ' ' . $chip(rm_days_left($r['repack'])) . '</h3>'
            . ($r['gear'] ? '<p class="meta">' . rm_h($r['gear']) . '</p>' : '<p class="meta">No gear picked yet: add it under "Edit gear".</p>')
            . '<p>Last reserve repack: <b>' . rm_h($r['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($r['repack']))) . '</b></p>'
            . ($lk ? '<p class="rg-linked">Kept by ' . rm_h($lk['r']['name']) . ' as <b>' . rm_h($lk['g']['label']) . '</b>: a repack they log updates this rig.'
                . (rg_customer_on($lk['c']) ? ' ' . rm_h(rg_first_name($lk['r'])) . ' sends its reminders, so you get one email, not two.' : '') . '</p>' : '')
            . (!$lk && $recs ? implode('', array_map(function ($x) use ($act, $r) {
                    return $act('rg_give', $r['id'], $x['c']['id']) . '<button class="rm-btn">Show this rig in ' . rm_h(rg_first_name($x['r'])) . '\'s rigger portal</button></form>'; }, $recs))
                . '<p class="meta">Your riggers only see the rigs you choose to share. Sharing copies its name, gear and repack date onto a data card they keep.</p>' : '')
            . $photoBox(rg_photos($lk ? $lk['g']['id'] : 0, $r['id']), $r['id'], 0, 0, $lk ? rg_first_name($lk['r']) : '')
            . ($lk ? '' : $act('date', $r['id']) . '<label>New repack date <input type="date" name="repack" value="' . ($hl ? $today : rm_h($r['repack'])) . '" max="' . $today . '" required></label>'
                . '<button class="rm-btn ok">' . ($hl ? 'Save my new repack date' : 'Update date') . '</button></form>')
            . '<details' . (!$r['gear'] && $a === '' ? '' : '') . '><summary>Edit gear, rename or remove</summary>'
            . $act('rename', $r['id']) . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($r['label']) . '" required></label>'
            . ($lk ? '<p class="meta">' . rm_h(rg_first_name($lk['r'])) . ' keeps this rig\'s data card (reserve, main, container and AAD), so those show exactly what is on it. Something wrong? Ask ' . rm_h(rg_first_name($lk['r'])) . ' to update it.</p>' . rm_gear_selects($parts, ['altimeter'])
                   : rm_gear_selects($parts)) . '<button class="rm-btn">Save</button></form>'
            . ($o ? $act('link', $r['id']) . '<label>Your rigger\'s record for this rig <select name="g">' . $o . '</select></label><button class="rm-btn">Save</button></form>' : '')
            . $act('remove', $r['id']) . '<button class="rm-btn stop">Remove this rig</button></form></details></div>';
    }
    if (count($rigs) < RM_MAX_RIGS && !($add && !$msg) && ($s || $p['email'] !== '')) {
        $view .= '<details class="rm-rig"' . (!$rigs && !$recs ? ' open' : '') . '><summary><b>+ Add a rig</b></summary>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" placeholder="Sport rig, Wingsuit rig, Tandem 2..." required></label>'
            . rm_gear_selects([])
            . '<label>Last reserve repack <input type="date" name="repack" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add rig</button></form></details>';
    }

    // ---- what each rigger keeps for them: read only, the rigger's data card is the record ----
    if ($recs) {
        $view .= '<h2>My riggers</h2><p class="meta">Your riggers keep these records. Only you see them together: your riggers don\'t see each other, or your own rigs unless you share one.</p>';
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
                $view .= '<div class="rg-rec"><h4>' . rm_h($g['label']) . ' ' . $chip(rg_days_left($g)) . '</h4>'
                    . ($g['repack'] ? '<p>Last reserve repack: <b>' . rm_h($g['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($g['repack']))) . '</b></p>' : '<p class="meta">No repack recorded yet.</p>');
                $rows = '';
                foreach (RG_PARTS as $pp => $pl) {
                    $q = $card[$pp] ?? [];
                    if (!$q) continue;
                    $rows .= '<tr><th>' . rm_h($pl) . '</th><td>' . rm_h(rg_part_text($q)) . '</td><td>' . (!empty($q['serial']) ? 'SN ' . rm_h($q['serial']) : '') . '</td><td>' . (!empty($q['dom']) ? 'DOM ' . rm_h($q['dom']) : '') . '</td></tr>';
                }
                if ($rows) $view .= '<div class="rg-scroll"><table class="rg-log">' . $rows . '</table></div>';
                if ($g['aad_eol']) $view .= '<p>AAD end of life or next service: <b>' . rm_h($g['aad_eol']) . '</b></p>';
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
                if (isset($linkedG[(int)$g['id']])) $view .= '<p class="meta">In your rigs as ' . rm_h($linkedG[(int)$g['id']]) . '.</p>';
                elseif (rm_valid_date($g['repack']) && $p['email'] !== '') $view .= $act('rg_track', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><button class="rm-btn">Add to my rigs</button></form>';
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
    if ($s) {
        $view .= '<h2>Your name</h2>' . $act('name') . '<label>First name <input type="text" name="name" maxlength="60" value="' . rm_h($s['name']) . '" required></label><button class="rm-btn">Save</button></form>';
        if (!$s['unsubscribed'] && $rigs) $view .= '<h2>Stop My Rig reminders</h2>' . $act('unsub') . '<button class="rm-btn stop">' . (!$via && $a === 'unsub' && !$msg ? 'Yes, stop my My Rig reminders' : 'Stop My Rig reminders') . '</button></form>'
            . ($recs ? '<p class="meta">This stops emails about your own rigs. Each rigger\'s reminders have their own button above.</p>' : '');
    }
    $view .= '<form method="post" action="/reminders/"><input type="hidden" name="a" value="signout"><p class="meta">This device keeps you signed in for 24 hours from when you opened your link, so <b>skymanuals.com/reminders/</b> opens this page. On a shared computer? <button class="rm-link">Log out on this device</button></p></form>';
    $view .= '<p class="meta">Keep this page bookmarked: it is your private link. Reminders are a courtesy. Your packing data card and your rigger are the official record. See our <a href="/privacy/" target="_blank" rel="noopener">privacy page</a>.</p>';
}
?>
<!-- REMINDERS_BODY -->
