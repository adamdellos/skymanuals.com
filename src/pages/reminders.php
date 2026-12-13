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
$s = $t !== '' ? rm_get_by_token($t) : null;
if ($s && !$fromCookie) rm_remember($t);
if (!$s && $fromCookie) { rm_remember(''); $fromCookie = false; $t = ''; }
$msg = ''; $err = ''; $view = '';
$db = rm_db();

function own_rig($s, $rid) {
    foreach (rm_rigs($s['id']) as $r) if ((int)$r['id'] === $rid) return $r;
    return null;
}

// a rig waiting to be added (from the "add this rig" email)
$add = null;
if (!empty($_GET['add'])) {
    $j = json_decode(base64_decode(strtr($_GET['add'], '-_', '+/')), true);
    if (is_array($j)) $add = ['l' => rm_clean_text($j['l'] ?? '', 40), 'p' => rm_parts_clean($j['p'] ?? []), 'd' => rm_valid_date($j['d'] ?? '') ? $j['d'] : ''];
}

if ($s && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $now = gmdate('c');
    // one-click unsubscribe from mail apps (RFC 8058) posts List-Unsubscribe=One-Click
    if ($a === 'unsub' || isset($_POST['List-Unsubscribe'])) {
        $db->prepare('UPDATE subs SET unsubscribed = 1, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
        rm_log($s['id'], 'unsubscribed');
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }
        $msg = "You're unsubscribed. We won't email you again.";
    } elseif ($a === 'confirm') {
        $first = !$s['confirmed'];
        $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, confirmed_at = ? WHERE id = ?')->execute([$now, $s['id']]);
        rm_log($s['id'], 'confirmed');
        if ($first) { rm_send_welcome(rm_get_by_token($t)) ? rm_log($s['id'], 'welcome sent') : rm_log($s['id'], 'welcome FAILED'); }
        $msg = "You're all set. We'll email you 30 days, 7 days and 1 day before each repack is due. We also emailed you a link to this page: bookmark it to add rigs or update dates later.";
    } elseif ($a === 'name') {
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
        elseif (rm_upsert_rig($s['id'], $l, $g, $d) === false) $err = 'That is the most rigs we can track for one email.';
        else {
            $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
            rm_log($s['id'], 'rig added');
            $msg = 'Saved ' . $l . '. It is due by ' . rm_fmt(rm_due($d)) . '.';
            $add = null;
        }
    }
    $s = rm_get_by_token($t);
}

if (!$s) {
    $view = '<h1>Your repack reminders</h1>'
        . ($signinMsg ? '<p class="callout">' . rm_h($signinMsg) . '</p>' : '') . ($signinErr ? '<p class="callout rm-err">' . rm_h($signinErr) . '</p>' : '')
        . ($t !== '' ? '<p class="callout rm-err">That link doesn\'t work. It may have been copied only in part. Enter your email below and we\'ll send a fresh one.</p>' : '')
        . (isset($_GET['out']) ? '<p class="callout">Signed out on this device.</p>' : '')
        . '<div class="rm-rig"><h2>Email me my links</h2><p>Enter the email you use for My Rig reminders or that your rigger has. We\'ll email you your private links: your own reminders and every rigger who keeps your repack records.</p>'
        . '<form method="post" action="/reminders/"><input type="hidden" name="a" value="signin">'
        . '<label>Email <input type="email" name="email" maxlength="120" autocomplete="email" required></label>'
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">Email me my links</button></form>'
        . '<p class="meta">No password. Once you open a link on a device, that device remembers it, so next time this page opens straight to your reminders.</p></div>'
        . '<p>Not signed up yet? Pick your gear and repack date in <a href="/#myrig">My Rig</a> and choose "Send me reminders".</p>';
} else {
    $hid = '<input type="hidden" name="t" value="' . rm_h($t) . '">';
    $act = function ($x, $r = 0) use ($hid) { return '<form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="' . $x . '">' . ($r ? '<input type="hidden" name="r" value="' . (int)$r . '">' : ''); };
    $status = $s['unsubscribed'] ? 'Reminders are <b>off</b>.' : (!$s['confirmed'] ? 'Reminders are <b>waiting for you to confirm</b>.' : 'Reminders are <b>on</b>.');
    $rigs = rm_rigs($s['id']);
    $today = gmdate('Y-m-d');
    $recs = rg_records_by_email($s['email']);   // the same person, as their riggers know them
    $rgopts = [];
    foreach ($recs as $x) foreach ($x['rigs'] as $g) $rgopts[(int)$g['id']] = rg_first_name($x['r']) . ': ' . $g['label'];
    $view = '<h1>Your repack reminders</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . '</p>' : '')
        . '<p>Hi ' . rm_h($s['name']) . '. ' . $status . '</p>';
    if (!$s['confirmed'] && !$s['unsubscribed'] && !$msg) {
        $view .= $act('confirm') . '<button class="rm-btn">Confirm my reminders</button></form>';
    }
    if ($add && !$msg) {
        $view .= '<div class="rm-rig rm-new"><h2>Add this rig?</h2>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($add['l']) . '" required></label>'
            . rm_gear_selects($add['p'])
            . '<label>Last reserve repack <input type="date" name="repack" value="' . rm_h($add['d']) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add this rig</button></form></div>';
    }
    $view .= '<h2>Your rigs</h2><p class="meta">Repacked early, rode your reserve, or had it opened for an inspection? Just set the new repack date: the 180 days start over from there and your reminders reset.</p>';
    if (!$rigs) $view .= '<p>No rigs yet. Add one below.</p>';
    foreach ($rigs as $r) {
        $parts = rm_rig_parts($r);
        $r['gear'] = $parts ? rm_parts_text($parts) : $r['gear'];
        $days = rm_days_left($r['repack']);
        $hl = ($a === 'repacked' && (int)$r['id'] === $rid) ? ' rm-hl' : '';
        $state = $days < 0 ? '<span class="rm-due over">Overdue by ' . (-$days) . ' days</span>' : ($days <= 30 ? '<span class="rm-due warn">' . $days . ' days left</span>' : '<span class="rm-due">' . $days . ' days left</span>');
        $view .= '<div class="rm-rig' . $hl . '" id="rig-' . (int)$r['id'] . '"><h3>' . rm_h($r['label']) . ' ' . $state . '</h3>'
            . ($r['gear'] ? '<p class="meta">' . rm_h($r['gear']) . '</p>' : '')
            . '<p>Last reserve repack: <b>' . rm_h($r['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($r['repack']))) . '</b></p>'
            . $act('date', $r['id']) . '<label>New repack date <input type="date" name="repack" value="' . ($hl ? $today : rm_h($r['repack'])) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">' . ($hl ? 'Save my new repack date' : 'Update date') . '</button></form>'
            . (function () use ($s, $r, $rgopts, $act) {
                $lk = rg_linked_rig($s, $r);
                $h = '';
                if ($lk) $h .= '<p class="rg-linked">Linked to ' . rm_h($lk['r']['name']) . '\'s record for <b>' . rm_h($lk['g']['label']) . '</b>: a repack they log updates this rig.'
                    . (rg_customer_on($lk['c']) ? ' ' . rm_h(rg_first_name($lk['r'])) . ' sends the reminders for it, so you get one email, not two.' : '') . '</p>';
                if (!$rgopts) return $h;
                $o = '<option value="0">Not linked</option>';
                foreach ($rgopts as $id => $l) $o .= '<option value="' . $id . '"' . ((int)$r['rg_rig_id'] === $id && $lk ? ' selected' : '') . '>' . rm_h($l) . '</option>';
                return $h . '<details><summary>Link to your rigger\'s record</summary>' . $act('link', $r['id'])
                    . '<label>This rig is <select name="g">' . $o . '</select></label><button class="rm-btn">Save</button></form></details>';
            })()
            . '<details><summary>Edit gear, rename or remove</summary>'
            . $act('rename', $r['id']) . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($r['label']) . '" required></label>'
            . rm_gear_selects($parts) . '<button class="rm-btn">Save</button></form>'
            . $act('remove', $r['id']) . '<button class="rm-btn stop">Remove this rig</button></form></details></div>';
    }
    if (count($rigs) < RM_MAX_RIGS && !($add && !$msg)) {
        $view .= '<details class="rm-rig"' . (!$rigs ? ' open' : '') . '><summary><b>+ Add another rig</b></summary>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" placeholder="Sport rig, Wingsuit rig, Tandem 2..." required></label>'
            . rm_gear_selects([])
            . '<label>Last reserve repack <input type="date" name="repack" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add rig</button></form></details>';
    }
    if ($recs) {
        $view .= '<h2>From your riggers</h2><p class="meta">Riggers who keep your repack records under this same email. Only you see this list together: your riggers don\'t see your My Rig list or each other.</p>';
        foreach ($recs as $x) {
            $c = $x['c']; $rr = $x['r'];
            $bits = array_filter([$rr['loft'], $rr['city']]);
            $view .= '<div class="rm-rig"><h3>' . rm_h($rr['name']) . ($bits ? ' <span class="meta">' . rm_h(implode(', ', $bits)) . '</span>' : '') . '</h3>'
                . '<p>Reminders from ' . rm_h(rg_first_name($rr)) . ': <b>' . (rg_customer_on($c) ? 'on' : 'off') . '</b></p>';
            foreach ($x['rigs'] as $g) {
                $days = rg_days_left($g);
                $chip = $days === null ? '' : ($days < 0 ? '<span class="rm-due over">Overdue by ' . (-$days) . ' days</span>' : '<span class="rm-due' . ($days <= 30 ? ' warn' : '') . '">' . $days . ' days left</span>');
                $view .= '<p><b>' . rm_h($g['label']) . '</b> ' . $chip . '<br>' . ($g['repack'] ? 'Last reserve repack ' . rm_h($g['repack']) . ', due by ' . rm_h(rm_fmt(rm_due($g['repack']))) : '<span class="meta">No repack recorded yet.</span>') . '</p>';
            }
            $view .= '<p><a class="rm-btn" href="/riggers/you/?t=' . rm_h($c['token']) . '">Data card and pack log</a></p></div>';
        }
    }
    $view .= '<h2>Your name</h2>' . $act('name') . '<label>First name <input type="text" name="name" maxlength="60" value="' . rm_h($s['name']) . '" required></label><button class="rm-btn">Save</button></form>';
    if (!$s['unsubscribed']) {
        $view .= '<h2>Stop all reminders</h2>' . $act('unsub') . '<button class="rm-btn stop">' . ($a === 'unsub' && !$msg ? 'Yes, unsubscribe me' : 'Unsubscribe') . '</button></form>';
    }
    $view .= '<form method="post" action="/reminders/"><input type="hidden" name="a" value="signout"><p class="meta">This device remembers your reminders, so <b>skymanuals.com/reminders/</b> opens this page. On a shared computer? <button class="rm-link">Sign out on this device</button></p></form>';
    $view .= '<p class="meta">Keep this page bookmarked: it is your private link. Reminders are a courtesy. Your packing data card and your rigger are the official record. See our <a href="/privacy/" target="_blank" rel="noopener">privacy page</a>.</p>';
}
?>
<!-- REMINDERS_BODY -->
