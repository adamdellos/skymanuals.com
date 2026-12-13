<?php
// /reminders/?t=TOKEN[&a=confirm|unsub|repacked&r=RIG|&add=...] : confirm, manage rigs, or stop repack reminders.
// Links only show a button; changes happen on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/riggers.php';   // loads lib.php too; riggers' records are joined by email
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$a = (string)($_GET['a'] ?? $_POST['a'] ?? '');
// This device remembers the private link once it has been opened, so /reminders/ alone opens your page.
const RM_COOKIE = 'smrm';
function rm_remember($t) {
    setcookie(RM_COOKIE, $t, ['expires' => $t === '' ? time() - 3600 : time() + 365 * 86400, 'path' => '/reminders/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}
$fromCookie = false;
if ($t === '' && preg_match('/^[a-f0-9]{40}$/', (string)($_COOKIE[RM_COOKIE] ?? ''))) { $t = $_COOKIE[RM_COOKIE]; $fromCookie = true; }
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

// a rig waiting to be added (from the "add this rig" email)
$add = null;
if (!empty($_GET['add'])) {
    $j = json_decode(base64_decode(strtr($_GET['add'], '-_', '+/')), true);
    if (is_array($j)) $add = ['l' => rm_clean_text($j['l'] ?? '', 40), 'p' => rm_parts_clean($j['p'] ?? []), 'd' => rm_valid_date($j['d'] ?? '') ? $j['d'] : ''];
}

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
        if (!$r) $err = 'That rig is no longer on your list.';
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
        if ($r && $l !== '') { $db->prepare('UPDATE rigs SET label = ? WHERE id = ?')->execute([$l, $r['id']]); rm_save_parts($r['id'], rm_parts_clean($_POST['parts'] ?? [])); $msg = 'Saved ' . $l . '.'; }
        else $err = 'Please give the rig a name.';
    } elseif ($a === 'link') {
        $r = own_rig($s, $rid);
        if (!$r) $err = 'That rig is no longer on your list.';
        elseif (!rg_link_rig($s, $r, (int)($_POST['g'] ?? 0))) $err = 'That rigger record is no longer available.';
        else { rm_log($s['id'], 'rig ' . $r['id'] . ' link ' . (int)($_POST['g'] ?? 0)); $msg = (int)($_POST['g'] ?? 0) ? 'Linked. ' . $r['label'] . ' now follows your rigger\'s repack dates.' : 'Unlinked ' . $r['label'] . '.'; }
    } elseif ($a === 'remove') {
        $r = own_rig($s, $rid);
        if ($r) { $db->prepare('DELETE FROM rigs WHERE id = ?')->execute([$r['id']]); rm_log($s['id'], 'rig ' . $r['id'] . ' removed'); $msg = 'Removed ' . $r['label'] . '.'; }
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
        . '<p class="meta">No password. Once you open the link on a device, that device remembers it, so next time this page opens straight to your rigs.</p></div>'
        . '<p>Not signed up yet? Pick your gear and repack date in <a href="/#myrig">My Rig</a> and choose "Send me reminders".</p>';
} else {
    $hid = '<input type="hidden" name="t" value="' . rm_h($t) . '">';
    $act = function ($x, $r = 0, $c = 0) use ($hid) { return '<form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="' . $x . '">' . ($r ? '<input type="hidden" name="r" value="' . (int)$r . '">' : '') . ($c ? '<input type="hidden" name="cid" value="' . (int)$c . '">' : ''); };
    $rigs = $s ? rm_rigs($s['id']) : [];
    $today = gmdate('Y-m-d');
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
        $parts = rm_rig_parts($r);
        $r['gear'] = $parts ? rm_parts_text($parts) : $r['gear'];
        $hl = ($a === 'repacked' && (int)$r['id'] === $rid) ? ' rm-hl' : '';
        $lk = rg_linked_rig($s, $r);
        $o = '';
        if ($rgopts) { $o = '<option value="0">Not linked</option>'; foreach ($rgopts as $id => $l) $o .= '<option value="' . $id . '"' . ($lk && (int)$r['rg_rig_id'] === $id ? ' selected' : '') . '>' . rm_h($l) . '</option>'; }
        $view .= '<div class="rm-rig' . $hl . '" id="rig-' . (int)$r['id'] . '"><h3>' . rm_h($r['label']) . ' ' . $chip(rm_days_left($r['repack'])) . '</h3>'
            . ($r['gear'] ? '<p class="meta">' . rm_h($r['gear']) . '</p>' : '<p class="meta">No gear picked yet: add it under "Edit gear".</p>')
            . '<p>Last reserve repack: <b>' . rm_h($r['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($r['repack']))) . '</b></p>'
            . ($lk ? '<p class="rg-linked">Kept by ' . rm_h($lk['r']['name']) . ' as <b>' . rm_h($lk['g']['label']) . '</b>: a repack they log updates this rig.'
                . (rg_customer_on($lk['c']) ? ' ' . rm_h(rg_first_name($lk['r'])) . ' sends its reminders, so you get one email, not two.' : '') . '</p>' : '')
            . $act('date', $r['id']) . '<label>New repack date <input type="date" name="repack" value="' . ($hl ? $today : rm_h($r['repack'])) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">' . ($hl ? 'Save my new repack date' : 'Update date') . '</button></form>'
            . '<details' . (!$r['gear'] && $a === '' ? '' : '') . '><summary>Edit gear, rename or remove</summary>'
            . $act('rename', $r['id']) . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($r['label']) . '" required></label>'
            . rm_gear_selects($parts) . '<button class="rm-btn">Save</button></form>'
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
        $view .= '<h2>From your riggers</h2><p class="meta">Your riggers keep these records. Only you see them together: your riggers don\'t see your own rigs or each other.</p>';
        foreach ($recs as $x) {
            $c = $x['c']; $rr = $x['r']; $on = rg_customer_on($c);
            $bits = array_filter([$rr['loft'], $rr['city'], $rr['phone']]);
            $view .= '<div class="rm-rig"><h3>' . rm_h($rr['name']) . '</h3>' . ($bits ? '<p class="meta">' . rm_h(implode(', ', $bits)) . '</p>' : '')
                . '<p>Reminder emails from ' . rm_h(rg_first_name($rr)) . ' are <b>' . ($on ? 'on' : 'off') . '</b>.</p>';
            foreach ($x['rigs'] as $g) {
                $card = rg_card($g);
                $view .= '<div class="rg-rec"><h4>' . rm_h($g['label']) . ' ' . $chip(rg_days_left($g)) . '</h4>'
                    . ($g['repack'] ? '<p>Last reserve repack: <b>' . rm_h($g['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($g['repack']))) . '</b></p>' : '<p class="meta">No repack recorded yet.</p>');
                $rows = '';
                foreach (RG_PARTS as $pp => $pl) {
                    $q = $card[$pp] ?? [];
                    if (!$q) continue;
                    $rows .= '<tr><th>' . rm_h($pl) . '</th><td>' . rm_h(trim(($q['mfr'] ?? '') . ' ' . ($q['model'] ?? ''))) . '</td><td>' . (!empty($q['serial']) ? 'SN ' . rm_h($q['serial']) : '') . '</td><td>' . (!empty($q['dom']) ? 'DOM ' . rm_h($q['dom']) : '') . '</td></tr>';
                }
                if ($rows) $view .= '<div class="rg-scroll"><table class="rg-log">' . $rows . '</table></div>';
                if ($g['aad_eol']) $view .= '<p>AAD end of life or next service: <b>' . rm_h($g['aad_eol']) . '</b></p>';
                $packs = rg_packs($g['id']);
                if ($packs) {
                    $view .= '<details><summary>Pack log (' . count($packs) . ')</summary><div class="rg-scroll"><table class="rg-log"><tr><th>Date</th><th>Place</th><th>Rigger</th><th>Remarks</th></tr>';
                    foreach ($packs as $pk) $view .= '<tr><td>' . rm_h($pk['day']) . '</td><td>' . rm_h($pk['place']) . '</td><td>' . rm_h($pk['by_name']) . '</td><td>' . rm_h($pk['remarks']) . '</td></tr>';
                    $view .= '</table></div></details>';
                }
                if (isset($linkedG[(int)$g['id']])) $view .= '<p class="meta">In your rigs as ' . rm_h($linkedG[(int)$g['id']]) . '.</p>';
                elseif (rm_valid_date($g['repack']) && $p['email'] !== '') $view .= $act('rg_track', 0, $c['id']) . '<input type="hidden" name="g" value="' . (int)$g['id'] . '"><button class="rm-btn">Add to my rigs</button></form>';
                $view .= '</div>';
            }
            if (!$x['rigs']) $view .= '<p class="meta">No rigs yet.</p>';
            $view .= '<p class="meta">Something wrong or out of date? ' . rm_h(rg_first_name($rr)) . ' keeps this record: ' . ($rr['phone'] ? 'call ' . rm_h($rr['phone']) . ' or ' : '') . 'reply to any reminder email.</p>';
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
    $view .= '<form method="post" action="/reminders/"><input type="hidden" name="a" value="signout"><p class="meta">This device remembers your reminders, so <b>skymanuals.com/reminders/</b> opens this page. On a shared computer? <button class="rm-link">Sign out on this device</button></p></form>';
    $view .= '<p class="meta">Keep this page bookmarked: it is your private link. Reminders are a courtesy. Your packing data card and your rigger are the official record. See our <a href="/privacy/" target="_blank" rel="noopener">privacy page</a>.</p>';
}
?>
<!-- REMINDERS_BODY -->
