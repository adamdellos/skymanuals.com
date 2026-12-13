<?php
// /riggers/you/?t=TOKEN[&a=yes|unsub] : a rigger's customer says yes to reminders, sees their rigs and pack log, or stops emails.
// Links only show a button; changes happen on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/riggers.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$a = (string)($_GET['a'] ?? $_POST['a'] ?? '');
$c = rg_customer_by_token($t);
$r = $c ? rg_rigger($c['rigger_id']) : null;
if ($r && $r['status'] !== 'approved') { $c = null; $r = null; }
$msg = '';

if ($c && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $now = gmdate('c');
    if ($a === 'unsub' || isset($_POST['List-Unsubscribe'])) {
        rg_q('UPDATE rg_customers SET unsubscribed = 1, updated = ? WHERE id = ?', [$now, $c['id']]);
        rm_log(null, 'rigger customer ' . $c['id'] . ' unsubscribed');
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }
        $msg = "Done. You won't get any more reminder emails. Your rigger still has your repack dates.";
    } elseif ($a === 'yes') {
        rg_q('UPDATE rg_customers SET consent = 1, unsubscribed = 0, consent_at = ?, updated = ? WHERE id = ?', [$now, $now, $c['id']]);
        rm_log(null, 'rigger customer ' . $c['id'] . ' said yes');
        $msg = "You're all set. We'll email you 30 days, 7 days and 1 day before each reserve repack is due.";
    }
    $c = rg_customer_by_token($t);
}

if (!$c) {
    $view = '<h1>Repack reminders</h1><p>That link doesn\'t work. It may have been copied only in part. Ask your rigger to send it again, or email <a href="mailto:suggestions@skymanuals.com">suggestions@skymanuals.com</a>.</p>';
} else {
    $hid = '<input type="hidden" name="t" value="' . rm_h($t) . '">';
    $btn = function ($x, $label, $cls) use ($hid) { return '<form method="post" action="/riggers/you/">' . $hid . '<input type="hidden" name="a" value="' . $x . '"><button class="rm-btn ' . $cls . '">' . rm_h($label) . '</button></form>'; };
    $on = $c['consent'] == 1 && !$c['unsubscribed'];
    $bits = array_filter([$r['loft'], $r['city'], $r['phone']]);
    $view = '<h1>Your repack reminders</h1>' . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '')
        . '<p>Hi ' . rm_h($c['first']) . '. Your rigger, <b>' . rm_h($r['name']) . '</b>' . ($bits ? ' (' . rm_h(implode(', ', $bits)) . ')' : '') . ', keeps your repack dates here.</p>'
        . '<p>Reminder emails are <b>' . ($on ? 'on' : 'off') . '</b>.</p>';
    if (!$on && $a !== 'unsub') $view .= '<p>Want a friendly email 30 days, 7 days and 1 day before each reserve repack is due?</p>' . $btn('yes', 'Yes, send me reminders', 'ok');
    $view .= '<h2>Your rigs</h2>';
    $rigs = rg_rigs_of($c['id']);
    if (!$rigs) $view .= '<p class="meta">No rigs yet.</p>';
    foreach ($rigs as $g) {
        $days = rg_days_left($g);
        $card = rg_card($g);
        $chip = $days === null ? '' : ($days < 0 ? '<span class="rm-due over">Overdue by ' . (-$days) . ' days</span>' : '<span class="rm-due' . ($days <= 30 ? ' warn' : '') . '">' . $days . ' days left</span>');
        $view .= '<div class="rm-rig"><h3>' . rm_h($g['label']) . ' ' . $chip . '</h3>'
            . ($g['repack'] ? '<p>Last reserve repack: <b>' . rm_h($g['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($g['repack']))) . '</b></p>' : '<p class="meta">No repack recorded yet.</p>');
        $rows = '';
        foreach (RG_PARTS as $p => $pl) {
            $x = $card[$p] ?? [];
            if (!$x) continue;
            $rows .= '<tr><th>' . rm_h($pl) . '</th><td>' . rm_h(trim(($x['mfr'] ?? '') . ' ' . ($x['model'] ?? ''))) . '</td><td>' . (isset($x['serial']) ? 'SN ' . rm_h($x['serial']) : '') . '</td><td>' . (isset($x['dom']) ? 'DOM ' . rm_h($x['dom']) : '') . '</td></tr>';
        }
        if ($rows) $view .= '<table class="rg-log">' . $rows . '</table>';
        if ($g['aad_eol']) $view .= '<p>AAD end of life or next service: <b>' . rm_h($g['aad_eol']) . '</b></p>';
        $packs = rg_packs($g['id']);
        if ($packs) {
            $view .= '<details><summary>Pack log (' . count($packs) . ')</summary><table class="rg-log"><tr><th>Date</th><th>Place</th><th>Rigger</th><th>Remarks</th></tr>';
            foreach ($packs as $p) $view .= '<tr><td>' . rm_h($p['day']) . '</td><td>' . rm_h($p['place']) . '</td><td>' . rm_h($p['by_name']) . '</td><td>' . rm_h($p['remarks']) . '</td></tr>';
            $view .= '</table></details>';
        }
        $view .= '</div>';
    }
    $view .= '<p>Something wrong or out of date? Your rigger keeps this list: contact ' . rm_h(rg_first_name($r)) . ($r['phone'] ? ' at ' . rm_h($r['phone']) : '') . ' or reply to any reminder email.</p>';
    if ($on) $view .= '<h2>Stop reminder emails</h2>' . $btn('unsub', $a === 'unsub' ? 'Yes, stop my reminder emails' : 'Stop reminder emails', 'stop');
    // The same person elsewhere on SkyManuals, joined by email: their own My Rig list and their other riggers.
    $sub = rg_sub_by_email($c['email']);
    $others = array_values(array_filter(rg_records_by_email($c['email']), function ($x) use ($c) { return (int)$x['c']['id'] !== (int)$c['id']; }));
    if (($sub && $sub['confirmed'] && !$sub['unsubscribed']) || $others) {
        $view .= '<h2>Also yours on SkyManuals</h2><p class="meta">Linked by your email address. Only you see this: your rigger doesn\'t.</p>';
        if ($sub && $sub['confirmed'] && !$sub['unsubscribed']) {
            $mine = rm_rigs($sub['id']);
            $view .= '<div class="rm-rig"><h3>Your My Rig reminders</h3><p>' . count($mine) . ' rig' . (count($mine) === 1 ? '' : 's') . ' you look after yourself'
                . ($mine ? ': ' . rm_h(implode(', ', array_column($mine, 'label'))) : '') . '.</p>'
                . '<p><a class="rm-btn" href="/reminders/?t=' . rm_h($sub['token']) . '">Open My Rig reminders</a></p>'
                . '<p class="meta">There you can link a rig to ' . rm_h(rg_first_name($r)) . '\'s record, so a repack ' . rm_h(rg_first_name($r)) . ' logs updates it and you get one reminder, not two.</p></div>';
        }
        foreach ($others as $x) {
            $view .= '<div class="rm-rig"><h3>' . rm_h($x['r']['name']) . '</h3><p>' . count($x['rigs']) . ' rig' . (count($x['rigs']) === 1 ? '' : 's') . ': ' . rm_h(implode(', ', array_column($x['rigs'], 'label'))) . '</p>'
                . '<p><a class="rm-btn" href="/riggers/you/?t=' . rm_h($x['c']['token']) . '">Open</a></p></div>';
        }
    }
    $view .= '<p class="meta">Reminders are a courtesy. The packing data card that stays with your rig and your rigger are the official record. See our <a href="/privacy/">privacy page</a>.'
        . ($sub ? '' : ' Want reminders for gear you look after yourself? Use <a href="/#myrig">My Rig</a> with this same email and the two link up.') . '</p>';
}
?>
<!-- RIGGERS_BODY -->
