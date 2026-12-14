<?php
// GET /reminders/me.php (JSON) : the signed-in jumper's rigs, for My Rig on the homepage.
// Answers only with this device's sign-in cookie (path /, HttpOnly, 24 hours), never with a link token.
require '/home/skymanuals/reminders/riggers.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex');
$t = rm_remembered();
$p = $t !== '' ? person_from($t) : null;
if (!$p) { echo json_encode(['signed' => false]); exit; }
$recs = person_recs($p);
$out = []; $linked = [];
$sel = function ($parts) {   // what the homepage selectors can show: the gear choice, its typed name and its model
    $x = [];
    foreach (['container', 'main', 'reserve', 'aad', 'altimeter'] as $k) {
        if (!empty($parts[$k])) $x[$k] = $parts[$k];
        foreach (['_other', '_model'] as $f) if (!empty($parts[$k . $f])) $x[$k . $f] = $parts[$k . $f];
    }
    return $x;
};
$due = function ($d) { return $d !== '' ? rm_due($d)->format('Y-m-d') : ''; };
if ($p['s']) foreach (rm_rigs($p['s']['id']) as $r) {
    $lk = rg_linked_rig($p['s'], $r);
    if ($lk) { rg_sync_card($lk['g']['id']); $linked[(int)$lk['g']['id']] = 1; $r = rg_row('SELECT * FROM rigs WHERE id = ?', [$r['id']]); }
    $parts = rm_rig_parts($r);
    $gear = $lk ? implode('; ', array_filter([rg_card_summary(rg_card($lk['g'])), isset($parts['altimeter']) ? rm_parts_text(['altimeter' => $parts['altimeter']]) : ''])) : rm_parts_text($parts);
    $out[] = ['label' => $r['label'], 'gear' => $gear, 'sel' => $sel($parts), 'repack' => $r['repack'], 'due' => $due($r['repack']), 'keeper' => $lk ? rg_first_name($lk['r']) : ''];
}
foreach ($recs as $x) foreach ($x['rigs'] as $g) {
    if (isset($linked[(int)$g['id']])) continue;
    $out[] = ['label' => $g['label'], 'gear' => rg_card_summary(rg_card($g)), 'sel' => $sel(rg_parts_from_card(rg_card($g))), 'repack' => $g['repack'], 'due' => $due($g['repack']), 'keeper' => rg_first_name($x['r'])];
}
echo json_encode(['signed' => true, 'name' => $p['s'] ? $p['s']['name'] : ($p['via']['first'] ?? ''), 'rigs' => $out]);
