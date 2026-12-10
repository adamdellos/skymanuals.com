<?php
// /reminders/?t=TOKEN[&a=confirm|unsub|repacked] : confirm, update or stop repack reminders.
// Links only show a button; the change happens on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/lib.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$t = $_GET['t'] ?? $_POST['t'] ?? '';
$a = $_GET['a'] ?? $_POST['a'] ?? '';
$s = rm_get_by_token($t);
$msg = ''; $view = '';
$db = rm_db();

if ($s && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // one-click unsubscribe from mail apps (RFC 8058) posts List-Unsubscribe=One-Click
    if ($a === 'unsub' || isset($_POST['List-Unsubscribe'])) {
        $db->prepare('UPDATE subs SET unsubscribed = 1, updated = ? WHERE id = ?')->execute([gmdate('c'), $s['id']]);
        rm_log($s['id'], 'unsubscribed');
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }
        $msg = "You're unsubscribed. We won't email you again.";
    } elseif ($a === 'confirm') {
        $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, confirmed_at = ? WHERE id = ?')->execute([gmdate('c'), $s['id']]);
        rm_log($s['id'], 'confirmed');
        $msg = "You're all set. We'll email you 30 days, 7 days and 1 day before your repack is due.";
    } elseif ($a === 'repacked' || $a === 'update') {
        $d = $a === 'repacked' ? gmdate('Y-m-d') : (string)($_POST['repack'] ?? '');
        if ($a === 'repacked' && !empty($_POST['repack']) && rm_valid_date($_POST['repack'])) $d = $_POST['repack'];
        if (rm_valid_date($d)) {
            $name = trim((string)($_POST['name'] ?? $s['name']));
            if ($name === '' || mb_strlen($name) > 60 || preg_match('/[<>\r\n]|https?:/i', $name)) $name = $s['name'];
            $db->prepare('UPDATE subs SET repack = ?, name = ?, sent = \'\', confirmed = 1, unsubscribed = 0, updated = ? WHERE id = ?')
               ->execute([$d, $name, gmdate('c'), $s['id']]);
            rm_log($s['id'], 'repack date ' . $d);
            $msg = 'Saved. Your next repack is due by ' . rm_fmt(rm_due($d)) . '.';
        } else {
            $msg = 'Please pick a real date within the last two years.';
        }
    }
    $s = rm_get_by_token($t);
}

if (!$s) {
    $view = '<h1>Repack reminders</h1><p>That link doesn\'t work. It may have been copied only in part. Sign up again from <a href="/#myrig">My Rig</a>, or email <a href="mailto:suggestions@skymanuals.com">suggestions@skymanuals.com</a>.</p>';
} else {
    $due = rm_fmt(rm_due($s['repack']));
    $days = rm_days_left($s['repack']);
    $hid = '<input type="hidden" name="t" value="' . rm_h($t) . '">';
    $status = $s['unsubscribed'] ? 'Reminders are <b>off</b>.' : (!$s['confirmed'] ? 'Reminders are <b>waiting for you to confirm</b>.' : 'Reminders are <b>on</b>.');
    $view = '<h1>Your repack reminders</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '')
        . '<p>Hi ' . rm_h($s['name']) . '. ' . $status . '</p>'
        . '<p><b>Last reserve repack:</b> ' . rm_h($s['repack']) . '<br><b>Due by:</b> ' . rm_h($due)
        . ' (' . ($days < 0 ? 'overdue by ' . (-$days) . ' days' : $days . ' days left') . ')'
        . ($s['rig'] ? '<br><b>Rig:</b> ' . rm_h($s['rig']) : '') . '</p>';
    if (!$s['confirmed'] && !$s['unsubscribed'] && !$msg) {
        $view .= '<form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="confirm"><button class="rm-btn">Confirm my reminders</button></form>';
    }
    if ($a === 'repacked' && !$msg) {
        $view .= '<form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="repacked">'
            . '<p>Got repacked? Confirm the date and we\'ll start your next 180 days.</p>'
            . '<label>Repack date <input type="date" name="repack" value="' . gmdate('Y-m-d') . '" required></label> '
            . '<button class="rm-btn ok">Save my new repack date</button></form>';
    }
    $view .= '<h2>Change your details</h2><form method="post" action="/reminders/" class="rm-form">' . $hid . '<input type="hidden" name="a" value="update">'
        . '<label>First name <input type="text" name="name" maxlength="60" value="' . rm_h($s['name']) . '" required></label>'
        . '<label>Last reserve repack <input type="date" name="repack" value="' . rm_h($s['repack']) . '" required></label>'
        . '<button class="rm-btn">Save</button></form>'
        . '<p class="meta">To change your rig, pick it again in <a href="/#myrig">My Rig</a> and sign up with the same email.</p>';
    if (!$s['unsubscribed']) {
        $view .= '<h2>Stop reminders</h2><form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="unsub">'
            . '<button class="rm-btn stop">' . ($a === 'unsub' && !$msg ? 'Yes, unsubscribe me' : 'Unsubscribe') . '</button></form>';
    }
    $view .= '<p class="meta">Reminders are a courtesy. Your packing data card and your rigger are the official record. See our <a href="/privacy/">privacy page</a>.</p>';
}
?>
<!-- REMINDERS_BODY -->
