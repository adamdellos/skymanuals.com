<?php
// Service bulletins in the rigger portal: which of a rigger's customer rigs a bulletin may apply to (matched from the
// data card the same way My Rig matches a jumper's gear, see rm_rig_refs in lib.php), a status the rigger keeps for
// each rig, and an alert email the rigger sends to the customers they pick. Only customers who said yes to emails
// from this rigger can be emailed; the rest are listed with their phone so the rigger can call.
// Lives next to lib.php OUTSIDE public_html and uses the same database.
require_once __DIR__ . '/riggers.php';

const RGSB_STATUS = ['open' => 'Not contacted', 'contacted' => 'Contacted', 'progress' => 'Repair in progress', 'fixed' => 'Done or fixed', 'na' => 'Not affected'];
const RGSB_TYPES = ['mand' => 'Mandatory', 'ad' => 'Airworthiness directive', 'adv' => 'Advisory', '' => 'Notice'];
const RGSB_PER_DAY = 300;          // bulletin emails one rigger can send in a day
const RGSB_RECENT_YEARS = 3;       // newer bulletins show first; older ones fold away
const RGSB_MSG_DEFAULT = "Hi {first},\n\nA service bulletin has been published that may apply to your {rig}. Please get in touch so we can check your gear and sort it out if it needs work.\n\nBlue skies,\n{rigger}";

function rgsb_db() {
    static $done = false;
    $db = rg_db();
    if ($done) return $db;
    $db->exec("CREATE TABLE IF NOT EXISTS rg_sb (rigger_id INTEGER NOT NULL, rig_id INTEGER NOT NULL, sb TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open',
        note TEXT NOT NULL DEFAULT '', emailed_at TEXT, updated TEXT, PRIMARY KEY (rigger_id, rig_id, sb))");
    $done = true;
    return $db;
}
function rgsb_key($url) { return substr(sha1((string)$url), 0, 12); }

// Every bulletin that may apply to one of this rigger's rigs, newest first:
// key => ['b' => [part, date, title, url, type, superseded, sortdate], 'rigs' => [['g' => rig, 'c' => customer, 'part' => part name]]]
// plus the count of rigs whose data card has no gear picked from our lists (those can't be checked).
function rgsb_scan($rigger_id) {
    rgsb_db();
    $custs = [];
    foreach (rg_rows('SELECT * FROM rg_customers WHERE rigger_id = ?', [(int)$rigger_id]) as $c) $custs[(int)$c['id']] = $c;
    $out = []; $unknown = 0;
    foreach (rg_rows('SELECT * FROM rg_rigs WHERE rigger_id = ? ORDER BY label', [(int)$rigger_id]) as $g) {
        $c = $custs[(int)$g['customer_id']] ?? null;
        if (!$c) continue;
        $refs = rm_rig_refs(rg_parts_from_card(rg_card($g)));
        if (!$refs['docs'] && !$refs['sb']) $unknown++;
        foreach ($refs['sb'] as $b) {
            if (!empty($b[5])) continue;   // superseded by a newer bulletin
            $k = rgsb_key($b[3]);
            if (!isset($out[$k])) $out[$k] = ['b' => $b, 'rigs' => []];
            $out[$k]['rigs'][] = ['g' => $g, 'c' => $c, 'part' => $b[0]];
        }
    }
    uasort($out, function ($x, $y) { return strcmp($y['b'][6], $x['b'][6]); });
    return [$out, $unknown];
}
// The statuses this rigger keeps: [sb key][rig id] => row
function rgsb_states($rigger_id) {
    $s = [];
    foreach (rg_rows('SELECT * FROM rg_sb WHERE rigger_id = ?', [(int)$rigger_id]) as $r) $s[$r['sb']][(int)$r['rig_id']] = $r;
    return $s;
}
function rgsb_status_of($states, $k, $rig_id) { return $states[$k][(int)$rig_id]['status'] ?? 'open'; }
function rgsb_set($rigger_id, $rig_id, $k, $status, $note = null, $emailed = false) {
    rgsb_db();
    if (!isset(RGSB_STATUS[$status])) return;
    $now = gmdate('c');
    $have = rg_row('SELECT * FROM rg_sb WHERE rigger_id = ? AND rig_id = ? AND sb = ?', [(int)$rigger_id, (int)$rig_id, $k]);   // (no UPSERT: older SQLite)
    if ($have) rg_q('UPDATE rg_sb SET status = ?, note = ?, emailed_at = ?, updated = ? WHERE rigger_id = ? AND rig_id = ? AND sb = ?',
        [$status, $note === null ? $have['note'] : (string)$note, $emailed ? $now : $have['emailed_at'], $now, (int)$rigger_id, (int)$rig_id, $k]);
    else rg_q('INSERT INTO rg_sb (rigger_id, rig_id, sb, status, note, emailed_at, updated) VALUES (?,?,?,?,?,?,?)',
        [(int)$rigger_id, (int)$rig_id, $k, $status, (string)($note ?? ''), $emailed ? $now : null, $now]);
}
// Counts for one bulletin: status => number of rigs
function rgsb_counts($item, $states, $k) {
    $n = array_fill_keys(array_keys(RGSB_STATUS), 0);
    foreach ($item['rigs'] as $x) $n[rgsb_status_of($states, $k, $x['g']['id'])]++;
    return $n;
}
function rgsb_recent($b) { return $b[6] >= gmdate('Y-m-d', strtotime('-' . RGSB_RECENT_YEARS . ' years')); }

// The alert email, from the rigger (shown as "Name via SkyManuals.com", replies go to the rigger).
function rgsb_send($r, $c, $g, $b, $msg) {
    $first = $c['first'] !== '' ? $c['first'] : 'there';
    $body = strtr($msg, ['{first}' => $first, '{rig}' => $g['label'], '{rigger}' => rg_first_name($r)]);
    $url = RM_SITE . $b[3];
    $type = RGSB_TYPES[$b[4]] ?? 'Notice';
    $text = $body . "\r\n\r\nThe bulletin (" . $type . ', ' . $b[1] . ", for your " . $b[0] . "):\r\n" . $b[2] . "\r\n" . $url
          . "\r\n\r\n" . rg_rigger_line($r) . rg_footer_text($r, $c);
    $html = rm_html_wrap('Service bulletin for your ' . $g['label'], '<p>' . nl2br(rm_h($body)) . '</p>'
        . '<div style="border:2px solid #d93025;border-radius:10px;padding:10px 14px;margin:14px 0;"><p style="margin:0 0 6px;"><b>' . rm_h($type) . '</b> &middot; ' . rm_h($b[1]) . ' &middot; for your ' . rm_h($b[0]) . '</p>'
        . '<p style="margin:0;">' . rm_h($b[2]) . '</p></div>' . rm_button($url, 'Read the bulletin')
        . '<p>' . nl2br(rm_h(rg_rigger_line($r))) . '</p>' . rg_footer_html($r, $c));
    return rm_mail($c['email'], 'Service bulletin for your ' . $g['label'] . ': ' . mb_substr($b[2], 0, 80), $text, $html, null, rg_mail_opts($r, $c));
}

// "Needs your attention" on the dashboard.
function rgsb_attention($r, $allRigs, $custs) {
    [$sb, $unknown] = rgsb_scan($r['id']);
    $states = rgsb_states($r['id']);
    $openMand = 0; $openRigs = []; $openAny = 0;
    foreach ($sb as $k => $it) {
        $n = rgsb_counts($it, $states, $k);
        $o = $n['open'] + $n['contacted'] + $n['progress'];
        if (!$o) continue;
        if (in_array($it['b'][4], ['mand', 'ad'], true)) {
            $openMand++;
            foreach ($it['rigs'] as $x) if (in_array(rgsb_status_of($states, $k, $x['g']['id']), ['open', 'contacted', 'progress'], true)) $openRigs[(int)$x['g']['id']] = 1;
        }
        if (rgsb_recent($it['b'])) $openAny++;
    }
    $today = gmdate('Y-m-d');
    $overdue = 0; $aad = 0;
    foreach ($allRigs as $g) {
        if (rg_rig_paused($g)) continue;
        $d = rg_days_left($g);
        if ($d !== null && $d < 0) $overdue++;
        if ($g['aad_eol'] && $g['aad_eol'] <= gmdate('Y-m-d', strtotime('+60 days'))) $aad++;
    }
    $noYes = 0;
    foreach ($custs as $c) if ($c['email'] !== '' && $c['consent'] != 1 && !$c['unsubscribed']) $noYes++;
    return ['mand' => $openMand, 'mand_rigs' => count($openRigs), 'recent' => $openAny, 'overdue' => $overdue, 'aad' => $aad, 'unknown' => $unknown, 'no_yes' => $noYes];
}
