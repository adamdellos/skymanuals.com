<?php
// SkyManuals.com reserve repack reminders: shared code.
// Lives OUTSIDE public_html at /home/skymanuals/reminders/ (uploaded by tools/deploy_server.py).
// The database sits next to it in data/, never in the web root.

// Visitors never see PHP's error details (they show file paths); errors still go to the server's error log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
// No page takes a list in its address: a "?x[]=" trick would only turn a text check into a crash.
foreach ($_GET as $_k => $_v) if (is_array($_v)) unset($_GET[$_k], $_REQUEST[$_k]);
unset($_k, $_v);

const RM_SITE = 'https://www.skymanuals.com';
const RM_FROM = 'noreply@skymanuals.com';
const RM_FROM_NAME = 'SkyManuals.com';
const RM_REPLY_TO = 'suggestions@skymanuals.com';
const RM_REPACK_DAYS = 180;
const RM_STAGES = [30, 7, 1];   // days before the due date; plus one "overdue" email the day after

function rm_db() {
    static $db = null;
    if ($db) return $db;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $db = new PDO('sqlite:' . $dir . '/reminders.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec('CREATE TABLE IF NOT EXISTS subs (
        id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL, rig TEXT NOT NULL DEFAULT \'\',
        repack TEXT NOT NULL, token TEXT NOT NULL UNIQUE, confirmed INTEGER NOT NULL DEFAULT 0,
        unsubscribed INTEGER NOT NULL DEFAULT 0, sent TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL,
        confirmed_at TEXT, updated TEXT, confirm_sends TEXT NOT NULL DEFAULT \'\')');
    // one person (subs) can have several rigs, each with its own repack date and reminders
    $db->exec('CREATE TABLE IF NOT EXISTS rigs (
        id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, label TEXT NOT NULL, gear TEXT NOT NULL DEFAULT \'\',
        repack TEXT NOT NULL, sent TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL, updated TEXT)');
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 1) {
        // version 1: move the single rig each person had into the rigs table
        $db->exec("INSERT INTO rigs (sub_id, label, gear, repack, sent, created)
                   SELECT id, 'My rig', rig, repack, sent, created FROM subs
                   WHERE repack != '' AND id NOT IN (SELECT sub_id FROM rigs)");
        $db->exec('PRAGMA user_version = 1');
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 2) {
        // version 2: gear is stored as the exact items picked ({"container":"upt-vector-3-micron",...})
        $db->exec('ALTER TABLE rigs ADD COLUMN parts TEXT NOT NULL DEFAULT \'\'');
        $db->exec('PRAGMA user_version = 2');
    }
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 3) {
        // version 3: the AAD maker is written CYPRES (their own spelling); saved maker picks and rigger cards follow
        $db->exec("UPDATE rigs SET parts = REPLACE(parts, '\"mk:Cypres\"', '\"mk:CYPRES\"') WHERE parts LIKE '%mk:Cypres%'");
        if ($db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'rg_rigs'")->fetchColumn())
            $db->exec("UPDATE rg_rigs SET card = REPLACE(card, '\"mfr\":\"Cypres\"', '\"mfr\":\"CYPRES\"') WHERE card LIKE '%\"mfr\":\"Cypres\"%'");
        $db->exec('PRAGMA user_version = 3');
    }
    // emailed sign-in links: one row per link, stored as a hash; it works once, for RM_LINK_HOURS
    $db->exec('CREATE TABLE IF NOT EXISTS rm_logins (hash TEXT PRIMARY KEY, token TEXT NOT NULL, expires INTEGER NOT NULL, used INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE TABLE IF NOT EXISTS hits (ip TEXT NOT NULL, ts INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS log (ts TEXT NOT NULL, sub_id INTEGER, what TEXT NOT NULL)');
    return $db;
}

function rm_log($id, $what) {
    rm_db()->prepare('INSERT INTO log (ts, sub_id, what) VALUES (?, ?, ?)')->execute([gmdate('c'), $id, $what]);
}

function rm_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function rm_valid_date($s) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $s, new DateTimeZone('UTC'));
    if (!$d || $d->format('Y-m-d') !== $s) return false;
    $today = new DateTime('today', new DateTimeZone('UTC'));
    $diff = (int)$today->diff($d)->format('%r%a');
    return $diff <= 2 && $diff >= -730;  // not in the future (small timezone slack), not over two years ago
}

function rm_due($repack) {
    $d = new DateTime($repack, new DateTimeZone('UTC'));
    $d->modify('+' . RM_REPACK_DAYS . ' days');
    return $d;
}

function rm_days_left($repack) {
    $today = new DateTime('today', new DateTimeZone('UTC'));
    return (int)$today->diff(rm_due($repack))->format('%r%a');
}

function rm_fmt($d) { return $d->format('l, F j, Y'); }

// Links in emails. The person's token (subs.token or rg_customers.token) never signs anyone in by itself:
// - rm_link() makes a sign-in link: a fresh random key, stored only as a hash, that works ONCE and only for
//   RM_LINK_HOURS. Opening it shows a button; pressing the button uses it up and signs that device in for 24 hours.
// - rm_unsub_link() is the one exception: it can only turn emails off (mail apps' one-click unsubscribe needs it).
const RM_LINK_HOURS = 24;
function rm_khash($k) { return hash('sha256', 'sm-login|' . $k); }
function rm_link($token, $action = '', $rig = 0, $extra = '') {
    if ($action === 'unsub') return rm_unsub_link($token);
    // one key per email: every link in the same email shares it (rm_mail clears this after each send)
    $c = &rm_link_cache();
    if (!isset($c[$token])) {
        $k = bin2hex(random_bytes(20));
        rm_db()->prepare('INSERT INTO rm_logins (hash, token, expires, used) VALUES (?, ?, ?, 0)')->execute([rm_khash($k), $token, time() + RM_LINK_HOURS * 3600]);
        $c[$token] = $k;
    }
    return RM_SITE . '/myrig/?k=' . $c[$token] . ($action ? '&a=' . $action : '') . ($rig ? '&r=' . (int)$rig : '') . $extra;
}
function &rm_link_cache() { static $c = []; return $c; }
function rm_unsub_link($token) { return RM_SITE . '/myrig/?t=' . rawurlencode($token) . '&a=unsub'; }

const RM_MAX_RIGS = 12;

function rm_rigs($sub_id) {
    $st = rm_db()->prepare('SELECT * FROM rigs WHERE sub_id = ? ORDER BY repack, id');
    $st->execute([$sub_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function rm_clean_text($s, $max) {
    $s = trim(preg_replace('/\s+/', ' ', (string)$s));
    // No markup and no web addresses (these words go into emails), and nothing a spreadsheet would run as a formula.
    if (mb_strlen($s) > $max || preg_match('/[<>]|https?:|www\.|[a-z0-9-]\.(com|net|org|info|io|co|xyz|ru|top|app|link|me|biz|us|site|online|shop|click|ly|gg)\b|^[=+@\-\t]/i', $s)) return '';
    return $s;
}

// Add a rig, or update the one with the same name (case ignored). Returns the rig id or false when full.
function rm_upsert_rig($sub_id, $label, $parts, $repack) {
    $gear = rm_parts_text($parts);
    $pj = $parts ? json_encode($parts) : '';
    $db = rm_db();
    $label = $label !== '' ? $label : 'My rig';
    $st = $db->prepare('SELECT id FROM rigs WHERE sub_id = ? AND lower(label) = lower(?)');
    $st->execute([$sub_id, $label]);
    $id = $st->fetchColumn();
    if ($id) {
        $db->prepare('UPDATE rigs SET repack = ?, gear = CASE WHEN ? != \'\' THEN ? ELSE gear END, parts = CASE WHEN ? != \'\' THEN ? ELSE parts END, sent = \'\', updated = ? WHERE id = ?')
           ->execute([$repack, $gear, $gear, $pj, $pj, gmdate('c'), $id]);
        return (int)$id;
    }
    if (count(rm_rigs($sub_id)) >= RM_MAX_RIGS) return false;
    $db->prepare('INSERT INTO rigs (sub_id, label, gear, parts, repack, created) VALUES (?, ?, ?, ?, ?, ?)')
       ->execute([$sub_id, $label, $gear, $pj, $repack, gmdate('c')]);
    return (int)$db->lastInsertId();
}

// ---- gear choices: the same lists as My Rig (src/manuals.json), built into the page as RM_GEAR ----
const RM_SIZED = ['main', 'reserve'];
const RM_MODELED = ['main', 'reserve', 'container', 'aad'];   // parts with a model under the maker (Sabre3, Javelin Odyssey)
// Manufacturer is picked from a list, so every card spells each maker the same way.
// Names match the manual library where we have one (My Rig gear shared by a jumper fills these in).
const RG_OTHER = 'Other (not listed)';
const RG_MAKERS = [   // current makers plus older ones riggers still see on reserves and data cards
    'reserve' => ['Aerodyne', 'Butler Parachute Systems', 'Firebird', 'Flight Concepts', 'Icarus Canopies (NZ Aerosports)', 'MarS', 'Para-Phernalia', 'Parachute Systems',
                  'Paraflite', 'Paratec', 'Performance Designs', 'Precision Aerodynamics', 'Strong (Paradigm)', 'UPT'],
    'main' => ['Aerodyne', 'Atair', 'Firebird', 'Flight Concepts', 'Fluid Wings', 'Icarus Canopies (NZ Aerosports)', 'JYRO', 'MarS', 'Parachute Systems', 'Paraflite',
               'Paratec', 'Performance Designs', 'Precision Aerodynamics', 'Squirrel', 'Strong (Paradigm)', 'UPT'],
    'container' => ['Aerodyne', 'Basik Air Concept', 'Butler Parachute Systems', 'Firebird', 'Jump Shack', 'MarS', 'Mirage', 'Para-Phernalia', 'Parachutes de France', 'Paratec',
                    'Peregrine', 'Rigging Innovations', 'Strong (Paradigm)', 'Sun Path', 'UPT', 'Velocity', 'Wings'],
    'aad' => ['CYPRES', 'FXC', 'MarS m2', 'Vigil'],
];
// Every choice for one part of a jumper's own rig: the library's gear (it links manuals and bulletins),
// then each listed manufacturer the library doesn't cover ("mk:Name"), A to Z, then Other with a typed name.
function rm_gear_options($part) {
    $g = rm_gear(); $out = []; $have = [];
    foreach ($g['opts'][$part] ?? [] as $o) { $out[] = [$o[0], $o[1]]; $have[strtolower($o[2] ?? '')] = 1; }
    foreach (RG_MAKERS[$part] ?? [] as $m) if (!isset($have[strtolower($m)])) $out[] = ['mk:' . $m, $m];
    usort($out, function ($a, $b) { return strcasecmp($a[1], $b[1]); });
    $out[] = ['other', RG_OTHER];
    return $out;
}
// Manuals and service bulletins for a rig's gear, matched at build time the same way My Rig on the homepage does
// (src/build.py writes sbmatch.php). Only gear picked from our lists matches; typed-in gear can't be matched.
function rm_sb() {
    static $m = null;
    if ($m === null) { if (!defined('RM_SB') && is_file(__DIR__ . '/sbmatch.php')) require __DIR__ . '/sbmatch.php'; $m = defined('RM_SB') ? json_decode(RM_SB, true) : []; }
    return $m;
}
// ['docs' => [[part name, title, href]], 'sb' => [[part name, date, title, url, type, superseded, sortdate]], 'typed' => bool]
function rm_rig_refs($parts) {
    $m = rm_sb(); $g = rm_gear(); $docs = []; $sb = []; $seen = []; $seenB = []; $typed = false;
    foreach (['container', 'main', 'reserve', 'aad', 'altimeter'] as $p) {
        $v = (string)($parts[$p] ?? '');
        if ($v === '') continue;
        if (!isset($m[$v])) { $typed = true; continue; }
        $pn = $g['names'][$p] ?? $p;
        foreach ($m[$v]['d'] as $d) if (!isset($seen[$d[1]])) { $seen[$d[1]] = 1; $docs[] = [$pn, $d[0], $d[1]]; }
        foreach ($m[$v]['b'] as $b) { $k = $b[1] . '|' . $b[0]; if (!isset($seenB[$k])) { $seenB[$k] = 1; $sb[] = array_merge([$pn], $b); } }
    }
    usort($sb, function ($x, $y) { return strcmp($y[6], $x[6]); });
    return ['docs' => $docs, 'sb' => $sb, 'typed' => $typed];
}
function rm_gear() {
    static $g = null;
    if (!defined('RM_GEAR') && is_file(__DIR__ . '/gear.php')) require __DIR__ . '/gear.php';   // written by src/build.py
    if ($g === null) $g = defined('RM_GEAR') ? json_decode(RM_GEAR, true) : false;
    return $g;
}

// keep only real choices: ['container' => 'upt-vector-3-micron', ...]
function rm_parts_clean($in) {
    $g = rm_gear(); $out = [];
    if (!$g || !is_array($in)) return $out;
    foreach ($g['opts'] as $part => $_) {
        $v = isset($in[$part]) ? (string)$in[$part] : '';
        foreach (rm_gear_options($part) as $o) if ($o[0] === $v) $out[$part] = $v;
        $t = rm_clean_text($in[$part . '_other'] ?? '', 60);
        if ($v === 'other' && $t !== '') $out[$part . '_other'] = $t;
        $m = rm_clean_text($in[$part . '_model'] ?? '', 60);
        if ($v !== '' && $v !== 'other' && $m !== '' && in_array($part, RM_MODELED, true)) $out[$part . '_model'] = $m;
    }
    foreach (RM_SIZED as $part) {   // canopy size in square feet, kept next to the canopy
        $z = isset($in[$part . '_size']) ? preg_replace('/[^0-9]/', '', (string)$in[$part . '_size']) : '';
        if ($z !== '' && (int)$z >= 20 && (int)$z <= 999) $out[$part . '_size'] = (string)(int)$z;
    }
    return $out;
}

function rm_parts_text($parts) {
    $g = rm_gear(); $bits = [];
    if (!$g) return '';
    foreach ($g['opts'] as $part => $_) {
        $z = isset($parts[$part . '_size']) ? ' ' . $parts[$part . '_size'] . ' sq ft' : '';
        $hit = false;
        foreach (rm_gear_options($part) as $o) if (($parts[$part] ?? '') === $o[0]) {
            $m = (string)($parts[$part . '_model'] ?? '');
            $bits[] = $g['names'][$part] . ': ' . ($o[0] === 'other' ? ($parts[$part . '_other'] ?? 'Other') : $o[1] . ($m !== '' && stripos($o[1], $m) === false ? ' ' . $m : '')) . $z; $hit = true; }
        if (!$hit && $z !== '') $bits[] = $g['names'][$part] . ':' . $z;
    }
    return implode('; ', $bits);
}

// older sign-ups saved gear as text ("Container: UPT Vector 3 / Micron, AAD: Cypres 2"): find the items in it
function rm_parse_gear_text($text) {
    $g = rm_gear(); $out = [];
    if (!$g || $text === '') return $out;
    foreach ($g['opts'] as $part => $opts) {
        $best = '';
        foreach ($opts as $o) {
            if (strpos($text, $g['names'][$part] . ': ' . $o[1]) !== false && strlen($o[1]) > strlen($best)) { $out[$part] = $o[0]; $best = $o[1]; }
        }
    }
    return $out;
}

function rm_rig_parts($r) {
    $p = $r['parts'] ? json_decode($r['parts'], true) : null;
    if (is_array($p)) return rm_parts_clean($p);
    $p = rm_parse_gear_text($r['gear']);
    if ($p && rm_gear()) {   // convert once and save
        rm_db()->prepare('UPDATE rigs SET parts = ?, gear = ? WHERE id = ?')->execute([json_encode($p), rm_parts_text($p), $r['id']]);
    }
    return $p;
}

// The maker behind one gear choice: the library item's maker, or the listed name of an "mk:" choice.
function rm_choice_maker($part, $v) {
    if (strpos((string)$v, 'mk:') === 0) return substr($v, 3);
    foreach ((rm_gear()['opts'][$part] ?? []) as $o) if ($o[0] === $v) return $o[2] ?? '';
    return '';
}
// Suggested models for each maker (src/gear_models.json), as <datalist>s the model boxes switch between.
function rm_model_lists() {
    $out = ''; $g = rm_gear();
    foreach (($g['models'] ?? []) as $part => $makers) {
        $i = 0;
        foreach ($makers as $mk => $list) {
            $out .= '<datalist id="rmm-' . $part . '-' . $i++ . '" data-mk="' . rm_h($mk) . '">';
            foreach ($list as $m) $out .= '<option value="' . rm_h($m) . '">';
            $out .= '</datalist>';
        }
    }
    return $out;
}
function rm_model_list_id($part, $mk) {
    $i = 0;
    foreach ((rm_gear()['models'][$part] ?? []) as $name => $_) { if (strcasecmp($name, $mk) === 0) return 'rmm-' . $part . '-' . $i; $i++; }
    return '';
}

function rm_gear_selects($parts, $only = null) {
    $g = rm_gear(); $out = '';
    if (!$g) return '';
    foreach ($g['opts'] as $part => $_) {
        if ($only !== null && !in_array($part, $only, true)) continue;
        $o = '<option value="">Not listed or none</option>';
        foreach (rm_gear_options($part) as $x) { $dl = in_array($part, RM_MODELED, true) ? rm_model_list_id($part, rm_choice_maker($part, $x[0])) : '';
            $o .= '<option value="' . rm_h($x[0]) . '"' . ($x[0] === 'other' ? ' class="rg-o"' : '') . ($dl !== '' ? ' data-dl="' . $dl . '"' : '') . (($parts[$part] ?? '') === $x[0] ? ' selected' : '') . '>' . rm_h($x[1]) . '</option>'; }
        $out .= '<label>' . rm_h($g['names'][$part]) . ' <span class="rg-mk"><select name="parts[' . $part . ']">' . $o . '</select>'
            . '<input type="text" class="rg-other" name="parts[' . $part . '_other]" maxlength="60" value="' . rm_h($parts[$part . '_other'] ?? '') . '" placeholder="Manufacturer and model"></span></label>';
        if (in_array($part, RM_MODELED, true)) $out .= '<label class="rm-model">' . rm_h($g['names'][$part]) . ' model <input type="text" name="parts[' . $part . '_model]" maxlength="60" autocomplete="off" data-model-for="' . $part . '"'
            . (($dl = rm_model_list_id($part, rm_choice_maker($part, $parts[$part] ?? ''))) !== '' ? ' list="' . $dl . '"' : '') . ' value="' . rm_h($parts[$part . '_model'] ?? '') . '" placeholder="Pick or type, e.g. ' . ($part === 'container' ? 'Javelin Odyssey' : ($part === 'aad' ? 'Cypres 2' : ($part === 'main' ? 'Sabre3' : 'Optimum'))) . '"></label>';
        if (in_array($part, RM_SIZED, true)) $out .= '<label>' . rm_h($g['names'][$part]) . ' size (sq ft) <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" name="parts[' . $part . '_size]" value="' . rm_h($parts[$part . '_size'] ?? '') . '" placeholder="150"></label>';
    }
    return '<div class="rm-gear">' . $out . rm_model_lists() . '</div>';
}

function rm_save_parts($rig_id, $parts) {
    rm_db()->prepare('UPDATE rigs SET parts = ?, gear = ?, updated = ? WHERE id = ?')
        ->execute([$parts ? json_encode($parts) : '', rm_parts_text($parts), gmdate('c'), $rig_id]);
}

function rm_rig_lines_text($rigs) {
    $out = '';
    foreach ($rigs as $r) $out .= '- ' . $r['label'] . ': last repack ' . $r['repack'] . ', due by ' . rm_fmt(rm_due($r['repack'])) . "\r\n";
    return $out;
}

function rm_rig_lines_html($rigs) {
    $out = '';
    foreach ($rigs as $r) $out .= '<li><b>' . rm_h($r['label']) . ':</b> last repack ' . rm_h($r['repack']) . ', due by ' . rm_h(rm_fmt(rm_due($r['repack']))) . '</li>';
    return '<ul style="padding-left:18px;">' . $out . '</ul>';
}

// Plain text plus simple HTML, with one-click unsubscribe headers.
// $opt (rigger emails): from_name (shown as "George via SkyManuals.com"), reply_to, unsub (full one-click URL).
function rm_mail($to, $subject, $text, $html, $token = null, $opt = []) {
    $b = 'sm' . bin2hex(random_bytes(8));
    $fromName = isset($opt['from_name']) ? $opt['from_name'] . ' via ' . RM_FROM_NAME : RM_FROM_NAME;
    $reply = isset($opt['reply_to']) && filter_var($opt['reply_to'], FILTER_VALIDATE_EMAIL) ? $opt['reply_to'] : RM_REPLY_TO;
    $h = [
        'From: ' . (preg_match('/[^\x20-\x7e]/', $fromName) ? '=?UTF-8?B?' . base64_encode($fromName) . '?='
                    : (preg_match('/^[A-Za-z0-9 .]+$/', $fromName) ? $fromName : '"' . addcslashes($fromName, '"\\') . '"')) . ' <' . RM_FROM . '>',
        'Reply-To: ' . $reply,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $b . '"',
    ];
    if (isset($opt['unsub'])) {
        $h[] = 'List-Unsubscribe: <' . $opt['unsub'] . '>';
        $h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
    } elseif ($token) {
        $h[] = 'List-Unsubscribe: <' . rm_unsub_link($token) . '>';
        $h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
    }
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text
          . "\r\n--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $html
          . "\r\n--$b--\r\n";
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $c = &rm_link_cache(); $c = [];   // the next email gets its own sign-in key
    return mail($to, $subj, $body, implode("\r\n", $h), '-f' . RM_FROM);
}

function rm_html_wrap($title, $inner) {
    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f0f0f0;font-family:Verdana,Arial,sans-serif;color:#222;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:16px;">'
        . '<tr><td style="padding:22px 28px 6px;font-size:26px;font-weight:bold;color:#0073e5;">SkyManuals.com</td></tr>'
        . '<tr><td style="padding:6px 28px 4px;font-size:20px;font-weight:bold;">' . rm_h($title) . '</td></tr>'
        . '<tr><td style="padding:8px 28px 24px;font-size:15px;line-height:1.55;">' . $inner . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

// One quiet line in the friendly emails (welcome, reminders, "it's live"...) pointing at the ideas board.
// Left out of sign-in, confirm, safety bulletin and admin emails, which stay about one thing.
function rm_ideas_html() {
    return '<p style="font-size:13px;color:#555;margin:16px 0 0;">Got an idea for the site? <a href="' . RM_SITE . '/ideas/">Vote on what we build next</a>.</p>';
}
function rm_ideas_text($nl = "\r\n") {
    return $nl . $nl . 'Got an idea for the site? Vote on what we build next: ' . RM_SITE . '/ideas/';
}

function rm_button($url, $label, $color = '#0073e5') {
    return '<p style="margin:18px 0;"><a href="' . rm_h($url) . '" style="background:' . $color . ';color:#fff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px;display:inline-block;">' . rm_h($label) . '</a></p>';
}

function rm_footer_html($token) {
    return '<p style="font-size:12px;color:#777;margin-top:22px;">You get this because you asked SkyManuals.com for reserve repack reminders. '
        . '<a href="' . rm_h(rm_link($token)) . '" style="color:#777;">Change dates or add a rig</a> &middot; '
        . '<a href="' . rm_h(rm_link($token, 'unsub')) . '" style="color:#777;">Unsubscribe</a>. '
        . 'Links in this email sign you in once, within ' . RM_LINK_HOURS . ' hours; after that, sign in at skymanuals.com/myrig/. '
        . 'Reminders are a courtesy: your packing data card and your rigger are the official record.</p>';
}

function rm_footer_text($token) {
    return "\r\n\r\n--\r\nYou get this because you asked SkyManuals.com for reserve repack reminders.\r\n"
        . "Change dates or add a rig: " . rm_link($token) . "\r\nUnsubscribe: " . rm_link($token, 'unsub') . "\r\n"
        . "Links in this email sign you in once, within " . RM_LINK_HOURS . " hours; after that, sign in at " . RM_SITE . "/myrig/\r\n"
        . "Reminders are a courtesy: your packing data card and your rigger are the official record.";
}

// $add: a rig to offer once confirmed (sign-ups for an address we already know never change the account directly).
function rm_send_confirm($s, $add = null) {
    $url = rm_link($s['token'], 'confirm', 0, $add ? '&add=' . rtrim(strtr(base64_encode(json_encode($add)), '+/', '-_'), '=') : '');
    $rigs = rm_rigs($s['id']);
    if ($add) $rigs[] = ['label' => $add['l'], 'gear' => rm_parts_text($add['p']), 'repack' => $add['d']];
    $text = "Hi " . $s['name'] . ",\r\n\r\nPlease confirm you want reserve repack reminders from SkyManuals.com for:\r\n" . rm_rig_lines_text($rigs)
          . "\r\nConfirm here: $url\r\n\r\n"
          . "This link works once, within 24 hours. Later, sign in any time at " . RM_SITE . "/myrig/ to add more rigs, update a repack date, edit your gear or unsubscribe.\r\n\r\n"
          . "Didn't ask for this? Ignore this email and you won't hear from us again.";
    $html = rm_html_wrap('Confirm your repack reminders',
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>Please confirm you want reserve repack reminders from SkyManuals.com for:</p>'
        . rm_rig_lines_html($rigs) . rm_button($url, 'Confirm my reminders')
        . rm_personal_box()
        . '<p style="font-size:13px;color:#555;">Didn\'t ask for this? Ignore this email and you won\'t hear from us again.</p>');
    return rm_mail($s['email'], 'Confirm your reserve repack reminders', $text, $html);
}

// How signing in works, for the emails. The link in an email works once, within RM_LINK_HOURS.
function rm_personal_box() {
    $u = RM_SITE . '/myrig/';
    return '<div style="background:#f3f7fd;border:1px solid #cfe0f7;border-radius:12px;padding:12px 16px;margin:16px 0;">'
        . '<b>Your page:</b> <a href="' . rm_h($u) . '" style="color:#0057b8;">skymanuals.com/myrig/</a> (bookmark it)'
        . '<br><span style="font-size:13px;color:#555;">Use it any time to add more rigs, update a repack date after a reserve ride or early repack, edit your gear, or unsubscribe. '
        . 'No password: enter your email there and we send you a sign-in link. Each link works once, within ' . RM_LINK_HOURS . ' hours, and keeps that device signed in for 24 hours.</span></div>';
}
function rm_personal_text() {
    return "Your page: " . RM_SITE . "/myrig/ (bookmark it). Use it to add more rigs, update a repack date after a reserve ride or early repack, edit your gear, change your name or unsubscribe.\r\n"
         . "No password: enter your email there and we send you a sign-in link. Each link works once, within " . RM_LINK_HOURS . " hours, and keeps that device signed in for 24 hours.\r\n";
}

// Sent once, right after someone confirms.
function rm_send_welcome($s) {
    $page = rm_link($s['token']);
    $rigs = rm_rigs($s['id']);
    $text = "Hi " . $s['name'] . ",\r\n\r\nYou're all set! We'll email you 30 days, 7 days and 1 day before each reserve repack is due, and once if one goes overdue.\r\n\r\n"
          . "Your rigs:\r\n" . rm_rig_lines_text($rigs)
          . "\r\nOpen your page now (this link works once, within " . RM_LINK_HOURS . " hours): $page\r\n" . rm_personal_text() . "\r\n"
          . "Your manuals and service bulletins: " . RM_SITE . "/#myrig\r\n\r\nBlue skies,\r\nSkyManuals.com" . rm_ideas_text() . rm_footer_text($s['token']);
    $html = rm_html_wrap("You're all set",
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>You\'re all set! We\'ll email you <b>30 days, 7 days and 1 day</b> before each reserve repack is due, and once if one goes overdue.</p>'
        . '<p><b>Your rigs:</b></p>' . rm_rig_lines_html($rigs)
        . rm_button($page, 'Open my reminders page')
        . rm_personal_box()
        . '<p>Before each repack, check <a href="' . RM_SITE . '/#myrig">My Rig</a> for service bulletins that mention your gear.</p>'
        . '<p>Blue skies,<br>SkyManuals.com</p>' . rm_ideas_html() . rm_footer_html($s['token']));
    return rm_mail($s['email'], "You're all set: your repack reminders are on", $text, $html, $s['token']);
}

// Sent when someone signs up with an address that is already confirmed. If they were adding a rig,
// the link carries it, and it is only saved when the owner presses the button on the page.
function rm_send_manage_link($s, $add = null) {
    $url = rm_link($s['token']) . ($add ? '&add=' . rtrim(strtr(base64_encode(json_encode($add)), '+/', '-_'), '=') : '');
    $what = $add ? 'add "' . $add['l'] . '" (last repack ' . $add['d'] . ') to your repack reminders' : 'change your repack reminders';
    $text = "Hi " . $s['name'] . ",\r\n\r\nSomeone (hopefully you) asked to $what on SkyManuals.com.\r\n"
          . "Open this private link to do it: $url\r\n\r\nNothing changes unless you open it and press the button. It works once, within " . RM_LINK_HOURS . " hours.";
    $html = rm_html_wrap($add ? 'Add a rig to your reminders' : 'Update your repack reminders',
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>Someone (hopefully you) asked to ' . rm_h($what) . '.</p>'
        . rm_button($url, $add ? 'Add this rig' : 'Update my reminders')
        . '<p style="font-size:13px;color:#555;">Nothing changes unless you open it and press the button. It works once, within ' . RM_LINK_HOURS . ' hours.</p>');
    return rm_mail($s['email'], $add ? 'Add a rig to your repack reminders' : 'Update your reserve repack reminders', $text, $html, $s['token']);
}

// The reminder itself, for one rig. $stage: 30, 7, 1 or 'over'.
function rm_send_reminder($s, $r, $stage, $many) {
    $due = rm_fmt(rm_due($r['repack']));
    $days = rm_days_left($r['repack']);
    $which = $many ? ' (' . $r['label'] . ')' : '';
    if ($stage === 'over') {
        $subject = 'Your reserve repack is overdue' . $which;
        $lead = "The reserve repack for " . $r['label'] . " was due on $due. Don't jump this rig until a certificated rigger repacks the reserve.";
    } elseif ($days <= 1) {
        $subject = ($days <= 0 ? 'Your reserve repack is due today' : 'Your reserve repack is due tomorrow') . $which;
        $lead = "The reserve repack for " . $r['label'] . " is due by $due. Make sure it's with your rigger now.";
    } else {
        $subject = "Reserve repack due in $days days" . $which;
        $lead = "The reserve repack for " . $r['label'] . " is due by $due, $days days from now. Book your rigger now so you never miss a jump.";
    }
    $gear = $r['gear'] ? 'Gear: ' . $r['gear'] : '';
    $repacked = rm_link($s['token'], 'repacked', $r['id']);
    $early = 'Repacked early, rode your reserve, or had it opened for an inspection? Tap the button and enter the real date: the 180 days start over from there.';
    $text = "Hi " . $s['name'] . ",\r\n\r\n$lead\r\n\r\n" . ($gear ? "$gear\r\n\r\n" : '')
          . "Got repacked? Set the new date here so we remind you next time: $repacked\r\n$early\r\n\r\n"
          . "Your manuals and service bulletins: " . RM_SITE . "/#myrig\r\n\r\nBlue skies,\r\nSkyManuals.com" . rm_ideas_text() . rm_footer_text($s['token']);
    $html = rm_html_wrap($subject,
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>' . rm_h($lead) . '</p>'
        . ($gear ? '<p style="color:#555;">' . rm_h($gear) . '</p>' : '')
        . rm_button($repacked, 'I got repacked: set my new date', '#2ea372')
        . '<p style="font-size:13px;color:#555;">' . rm_h($early) . '</p>'
        . '<p>Before your rigger opens it up, check <a href="' . RM_SITE . '/#myrig">My Rig</a> for service bulletins that mention your gear.</p>'
        . '<p>Blue skies,<br>SkyManuals.com</p>' . rm_ideas_html() . rm_footer_html($s['token']));
    return rm_mail($s['email'], $subject, $text, $html, $s['token']);
}

// What a rate limit counts by. One IPv6 network (/64) counts as one address, since one person gets a whole /64.
// One mailbox counts once however it is written: name+anything@ and, for Gmail, dots in the name are the same inbox.
function rm_rate_key($x) {
    $x = strtolower(trim((string)$x));
    if (filter_var($x, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) return substr(bin2hex(inet_pton($x)), 0, 16) . '/64';
    if (strpos($x, '@') !== false) {
        [$u, $d] = explode('@', $x, 2);
        $u = preg_replace('/\+.*$/', '', $u);
        if ($d === 'gmail.com' || $d === 'googlemail.com') { $u = str_replace('.', '', $u); $d = 'gmail.com'; }
        return $u . '@' . $d;
    }
    return $x;
}

// Did this POST come from one of our own pages? Browsers say so in Sec-Fetch-Site; older ones send Origin or Referer.
// With none of them we refuse, except where the caller allows it (mail apps' one-click unsubscribe sends none).
function rm_same_origin($allow_bare = false) {
    $sfs = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($sfs !== '') return $sfs === 'same-origin';
    $from = (string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
    if ($from === '' || $from === 'null') return $allow_bare;
    return strtolower((string)parse_url($from, PHP_URL_HOST)) === strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
}

// Simple rate limit per IP or address (stored as a salted hash, never the raw value).
function rm_rate_ok($ip, $max = 6, $window = 3600, $kind = 'rm') {
    $db = rm_db();
    $h = hash('sha256', 'sm-' . $kind . '|' . rm_rate_key($ip));
    $now = time();
    $db->prepare('DELETE FROM hits WHERE ts < ?')->execute([$now - 86400]);
    $st = $db->prepare('SELECT COUNT(*) FROM hits WHERE ip = ? AND ts > ?');
    $st->execute([$h, $now - $window]);
    if ((int)$st->fetchColumn() >= $max) return false;
    $db->prepare('INSERT INTO hits (ip, ts) VALUES (?, ?)')->execute([$h, $now]);
    return true;
}

// No more than 3 confirm or manage emails to one address per day.
function rm_mail_budget_ok($s) {
    $today = gmdate('Y-m-d');
    $sends = array_filter(explode(',', $s['confirm_sends']), function ($d) use ($today) { return $d === $today; });
    if (count($sends) >= 3) return false;
    $sends[] = $today;
    rm_db()->prepare('UPDATE subs SET confirm_sends = ? WHERE id = ?')->execute([implode(',', $sends), $s['id']]);
    return true;
}

function rm_get_by_token($t) {
    if (!is_string($t) || !preg_match('/^[a-f0-9]{40}$/', $t)) return null;
    $st = rm_db()->prepare('SELECT * FROM subs WHERE token = ?');
    $st->execute([$t]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
