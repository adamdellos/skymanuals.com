<?php
// SkyManuals.com rigger portal: shared code (accounts, sign-in, customers, data cards, branded reminders).
// Lives next to lib.php OUTSIDE public_html and uses the same database (data/reminders.sqlite).
// Riggers sign up, the site owner approves them in /admin/, and they sign in with an emailed link.
// A rigger's customers only get reminder emails after they say yes to the first email.
require_once __DIR__ . '/lib.php';

const RG_COOKIE = 'smrig';
const RG_SESSION_DAYS = 30;
const RG_LOGIN_MINUTES = 20;
const RG_MAX_CUSTOMERS = 3000;
const RG_MAX_RIGS_PER_CUSTOMER = 12;
const RG_CONSENT_PER_DAY = 40;   // "your rigger added you" emails one rigger can send in a day
const RG_NOTE_DEFAULT = "{rigger} wanted to remind you that your reserve repack is {when}.\n\nBlue skies,\n{rigger}";
const RG_PARTS = ['reserve' => 'Reserve canopy', 'container' => 'Harness and container', 'aad' => 'AAD'];
const RG_FIELDS = ['mfr' => 'Manufacturer', 'model' => 'Model', 'serial' => 'Serial number', 'dom' => 'Date of manufacture'];
// FAA parachute rigger certificates and type ratings (14 CFR 65.111 to 65.133).
const RG_RATINGS = ['Certificate' => ['Senior', 'Master'], 'Type ratings' => ['Back', 'Chest', 'Seat', 'Lap']];

// Checked ratings from a form post, stored as "Senior, Back, Seat".
function rg_ratings_post($v) {
    $v = is_array($v) ? $v : [];
    $out = [];
    foreach (RG_RATINGS as $opts) foreach ($opts as $o) if (in_array($o, $v, true)) $out[] = $o;
    return implode(', ', $out);
}

// The ratings checkboxes, with the rigger's saved ratings ticked.
function rg_ratings_box($cur) {
    $have = array_map('strtolower', preg_split('/[^A-Za-z]+/', (string)$cur, -1, PREG_SPLIT_NO_EMPTY));
    $h = '<fieldset class="rg-ratings"><legend>Ratings</legend>';
    foreach (RG_RATINGS as $group => $opts) {
        $h .= '<div class="rg-rgroup"><span class="meta">' . rm_h($group) . '</span>';
        foreach ($opts as $o) $h .= '<label class="rg-check"><input type="checkbox" name="ratings[]" value="' . rm_h($o) . '"' . (in_array(strtolower($o), $have, true) ? ' checked' : '') . '> ' . rm_h($o) . '</label>';
        $h .= '</div>';
    }
    return $h . '</fieldset>';
}

function rg_db() {
    static $done = false;
    $db = rm_db();
    if ($done) return $db;
    $db->exec('CREATE TABLE IF NOT EXISTS riggers (
        id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL, loft TEXT NOT NULL DEFAULT \'\',
        city TEXT NOT NULL DEFAULT \'\', phone TEXT NOT NULL DEFAULT \'\', cert TEXT NOT NULL DEFAULT \'\', seal TEXT NOT NULL DEFAULT \'\',
        ratings TEXT NOT NULL DEFAULT \'\', note TEXT NOT NULL DEFAULT \'\', status TEXT NOT NULL DEFAULT \'pending\',
        created TEXT NOT NULL, approved_at TEXT, updated TEXT, last_login TEXT, consent_day TEXT NOT NULL DEFAULT \'\', consent_n INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE TABLE IF NOT EXISTS rg_logins (hash TEXT PRIMARY KEY, rigger_id INTEGER NOT NULL, expires INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS rg_sessions (hash TEXT PRIMARY KEY, rigger_id INTEGER NOT NULL, expires INTEGER NOT NULL, created TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS rg_customers (
        id INTEGER PRIMARY KEY, rigger_id INTEGER NOT NULL, first TEXT NOT NULL, last TEXT NOT NULL DEFAULT \'\',
        email TEXT NOT NULL DEFAULT \'\', phone TEXT NOT NULL DEFAULT \'\', notes TEXT NOT NULL DEFAULT \'\',
        token TEXT NOT NULL UNIQUE, consent INTEGER NOT NULL DEFAULT 0, consent_at TEXT, asked_at TEXT,
        unsubscribed INTEGER NOT NULL DEFAULT 0, created TEXT NOT NULL, updated TEXT)');
    $db->exec('CREATE INDEX IF NOT EXISTS rg_customers_rigger ON rg_customers (rigger_id)');
    $db->exec('CREATE TABLE IF NOT EXISTS rg_rigs (
        id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, rigger_id INTEGER NOT NULL, label TEXT NOT NULL,
        card TEXT NOT NULL DEFAULT \'{}\', aad_eol TEXT NOT NULL DEFAULT \'\', repack TEXT NOT NULL DEFAULT \'\',
        sent TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL, updated TEXT)');
    $db->exec('CREATE INDEX IF NOT EXISTS rg_rigs_customer ON rg_rigs (customer_id)');
    $db->exec('CREATE TABLE IF NOT EXISTS rg_packs (
        id INTEGER PRIMARY KEY, rig_id INTEGER NOT NULL, rigger_id INTEGER NOT NULL, day TEXT NOT NULL,
        place TEXT NOT NULL DEFAULT \'\', remarks TEXT NOT NULL DEFAULT \'\', cert TEXT NOT NULL DEFAULT \'\', seal TEXT NOT NULL DEFAULT \'\',
        by_name TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS rg_packs_rig ON rg_packs (rig_id)');
    // The email address is the key that joins a person's own My Rig reminders (subs) and their riggers' records (rg_customers).
    $db->exec('CREATE INDEX IF NOT EXISTS rg_customers_email ON rg_customers (email)');
    // A My Rig rig can follow one of the person's rigger records: rigs.rg_rig_id points at rg_rigs.id.
    $cols = array_column($db->query('PRAGMA table_info(rigs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('rg_rig_id', $cols, true)) $db->exec('ALTER TABLE rigs ADD COLUMN rg_rig_id INTEGER NOT NULL DEFAULT 0');
    $done = true;
    return $db;
}

function rg_q($sql, $args = []) { $st = rg_db()->prepare($sql); $st->execute($args); return $st; }
function rg_row($sql, $args = []) { return rg_q($sql, $args)->fetch(PDO::FETCH_ASSOC) ?: null; }
function rg_rows($sql, $args = []) { return rg_q($sql, $args)->fetchAll(PDO::FETCH_ASSOC); }

// Free text in one line: no tags or links, trimmed to $max.
function rg_text($s, $max) {
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    $s = str_replace(['<', '>'], '', $s);
    return mb_substr($s, 0, $max);
}

// Several lines (the reminder note): keep line breaks, no tags or links.
function rg_lines($s, $max) {
    $s = str_replace(["\r\n", "\r"], "\n", (string)$s);
    $s = preg_replace('/[ \t]+/', ' ', $s);
    $s = preg_replace("/\n{3,}/", "\n\n", trim(str_replace(['<', '>'], '', $s)));
    if (preg_match('/https?:|www\./i', $s)) return null;
    return mb_substr($s, 0, $max);
}

function rg_email($s) {
    $s = strtolower(trim((string)$s));
    return ($s !== '' && strlen($s) <= 120 && filter_var($s, FILTER_VALIDATE_EMAIL)) ? $s : '';
}

// Any real date from 1970 to a couple of days ahead (pack log history can be old).
function rg_date($s) {
    $s = (string)$s;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return '';
    $d = DateTime::createFromFormat('!Y-m-d', $s, new DateTimeZone('UTC'));
    if (!$d || $d->format('Y-m-d') !== $s || $s < '1970-01-01') return '';
    return $s <= gmdate('Y-m-d', time() + 2 * 86400) ? $s : '';
}

function rg_future_date($s) {
    $s = (string)$s;
    if ($s === '') return '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return '';
    $d = DateTime::createFromFormat('!Y-m-d', $s, new DateTimeZone('UTC'));
    return ($d && $d->format('Y-m-d') === $s && $s > '1990-01-01' && $s < '2100-01-01') ? $s : '';
}

function rg_token() { return bin2hex(random_bytes(20)); }
function rg_hash($t) { return hash('sha256', 'sm-rg|' . $t); }

// ---------- riggers ----------
function rg_rigger($id) { return rg_row('SELECT * FROM riggers WHERE id = ?', [$id]); }
function rg_rigger_by_email($e) { return rg_row('SELECT * FROM riggers WHERE email = ?', [$e]); }

function rg_display_name($r) { return $r['name']; }
function rg_first_name($r) { $p = explode(' ', trim($r['name'])); return $p[0]; }

function rg_rigger_line($r) {
    $bits = array_filter([$r['loft'], $r['city'], $r['phone']]);
    return $r['name'] . ($bits ? ', ' . implode(', ', $bits) : '');
}

// ---------- sign-in: an emailed link, then a 30-day cookie ----------
function rg_send_login($r) {
    rg_q('DELETE FROM rg_logins WHERE expires < ? OR rigger_id = ?', [time(), $r['id']]);
    $t = rg_token();
    rg_q('INSERT INTO rg_logins (hash, rigger_id, expires) VALUES (?, ?, ?)', [rg_hash($t), $r['id'], time() + RG_LOGIN_MINUTES * 60]);
    $url = RM_SITE . '/riggers/?login=' . $t;
    $text = "Hi " . rg_first_name($r) . ",\r\n\r\nTap this link to sign in to the SkyManuals.com rigger portal:\r\n$url\r\n\r\n"
          . "It works once and expires in " . RG_LOGIN_MINUTES . " minutes. Didn't ask to sign in? Ignore this email: nobody can get in without this link.";
    $html = rm_html_wrap('Sign in to the rigger portal',
        '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p>Tap the button to sign in to the SkyManuals.com rigger portal.</p>'
        . rm_button($url, 'Sign me in')
        . '<p style="font-size:13px;color:#555;">It works once and expires in ' . RG_LOGIN_MINUTES . ' minutes. Didn\'t ask to sign in? Ignore this email: nobody can get in without this link.</p>');
    return rm_mail($r['email'], 'Your SkyManuals.com sign-in link', $text, $html);
}

// Use a sign-in link (on POST only, so mail scanners that open links don't use it up).
function rg_use_login($t) {
    if (!is_string($t) || !preg_match('/^[a-f0-9]{40}$/', $t)) return null;
    $row = rg_row('SELECT * FROM rg_logins WHERE hash = ?', [rg_hash($t)]);
    if (!$row) return null;
    rg_q('DELETE FROM rg_logins WHERE hash = ?', [rg_hash($t)]);
    if ($row['expires'] < time()) return null;
    $r = rg_rigger($row['rigger_id']);
    if (!$r || $r['status'] !== 'approved') return null;
    $s = rg_token();
    rg_q('INSERT INTO rg_sessions (hash, rigger_id, expires, created) VALUES (?, ?, ?, ?)', [rg_hash($s), $r['id'], time() + RG_SESSION_DAYS * 86400, gmdate('c')]);
    rg_q('UPDATE riggers SET last_login = ? WHERE id = ?', [gmdate('c'), $r['id']]);
    rg_set_cookie($s, time() + RG_SESSION_DAYS * 86400);
    return $r;
}

function rg_set_cookie($v, $exp) {
    setcookie(RG_COOKIE, $v, ['expires' => $exp, 'path' => '/riggers/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}

function rg_login_valid($t) {
    if (!is_string($t) || !preg_match('/^[a-f0-9]{40}$/', $t)) return false;
    $row = rg_row('SELECT expires FROM rg_logins WHERE hash = ?', [rg_hash($t)]);
    return $row && $row['expires'] >= time();
}

// The signed-in rigger, or null. Only approved riggers stay signed in.
function rg_current() {
    static $me = false;
    if ($me !== false) return $me;
    $me = null;
    $c = $_COOKIE[RG_COOKIE] ?? '';
    if (!is_string($c) || !preg_match('/^[a-f0-9]{40}$/', $c)) return null;
    $row = rg_row('SELECT * FROM rg_sessions WHERE hash = ?', [rg_hash($c)]);
    if (!$row || $row['expires'] < time()) return null;
    $r = rg_rigger($row['rigger_id']);
    if ($r && $r['status'] === 'approved') $me = $r;
    return $me;
}

function rg_sign_out() {
    $c = $_COOKIE[RG_COOKIE] ?? '';
    if (is_string($c) && $c !== '') rg_q('DELETE FROM rg_sessions WHERE hash = ?', [rg_hash($c)]);
    rg_set_cookie('', time() - 3600);
}

// A form key tied to the session, checked on every change.
function rg_csrf() {
    $c = $_COOKIE[RG_COOKIE] ?? '';
    return hash('sha256', 'sm-rg-form|' . $c);
}
function rg_csrf_ok() { return hash_equals(rg_csrf(), (string)($_POST['k'] ?? '')); }

// ---------- sign-up and approval ----------
function rg_notify_owner_signup($r) {
    $url = RM_SITE . '/admin/#riggers';
    $text = "A rigger signed up for the rigger portal and is waiting for your approval:\r\n\r\n"
          . "Name: {$r['name']}\r\nEmail: {$r['email']}\r\nLoft: {$r['loft']}\r\nCity: {$r['city']}\r\nCertificate: {$r['cert']}  Seal: {$r['seal']}\r\n\r\nApprove or turn down: $url";
    $html = rm_html_wrap('New rigger waiting for approval',
        '<p>A rigger signed up for the rigger portal:</p><p><b>' . rm_h($r['name']) . '</b><br>' . rm_h($r['email']) . '<br>' . rm_h($r['loft']) . ' ' . rm_h($r['city'])
        . '<br>Certificate ' . rm_h($r['cert']) . ', seal ' . rm_h($r['seal']) . '</p>' . rm_button($url, 'Open admin'));
    return rm_mail(RM_REPLY_TO, 'Rigger waiting for approval: ' . $r['name'], $text, $html);
}

function rg_send_signup_ack($r) {
    $text = "Hi " . rg_first_name($r) . ",\r\n\r\nThanks for signing up for the SkyManuals.com rigger portal. We check every rigger by hand, "
          . "so it can take a day or two. We'll email you as soon as your account is ready.\r\n\r\nBlue skies,\r\nSkyManuals.com";
    $html = rm_html_wrap('Thanks for signing up',
        '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p>Thanks for signing up for the SkyManuals.com rigger portal. We check every rigger by hand, so it can take a day or two. We\'ll email you as soon as your account is ready.</p><p>Blue skies,<br>SkyManuals.com</p>');
    return rm_mail($r['email'], 'Thanks for signing up for the rigger portal', $text, $html);
}

function rg_send_approved($r) {
    $url = RM_SITE . '/riggers/';
    $text = "Hi " . rg_first_name($r) . ",\r\n\r\nYour SkyManuals.com rigger portal account is ready. Sign in here with this email address: $url\r\n\r\n"
          . "Add your customers and their rigs, record each repack, and we'll send them friendly reminders with your name on them before each repack is due.\r\n\r\nBlue skies,\r\nSkyManuals.com";
    $html = rm_html_wrap('Your rigger account is ready',
        '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p>Your SkyManuals.com rigger portal account is ready. Sign in with this email address.</p>'
        . rm_button($url, 'Open the rigger portal')
        . '<p>Add your customers and their rigs, record each repack, and we\'ll send them friendly reminders with your name on them before each repack is due.</p><p>Blue skies,<br>SkyManuals.com</p>');
    return rm_mail($r['email'], 'Your rigger portal account is ready', $text, $html);
}

// ---------- customers and rigs ----------
function rg_customer($rigger_id, $id) { return rg_row('SELECT * FROM rg_customers WHERE id = ? AND rigger_id = ?', [$id, $rigger_id]); }
function rg_customer_by_token($t) {
    if (!is_string($t) || !preg_match('/^[a-f0-9]{40}$/', $t)) return null;
    return rg_row('SELECT * FROM rg_customers WHERE token = ?', [$t]);
}
function rg_rigs_of($customer_id) { return rg_rows('SELECT * FROM rg_rigs WHERE customer_id = ? ORDER BY label, id', [$customer_id]); }
function rg_rig($rigger_id, $id) { return rg_row('SELECT * FROM rg_rigs WHERE id = ? AND rigger_id = ?', [$id, $rigger_id]); }
function rg_packs($rig_id) { return rg_rows('SELECT * FROM rg_packs WHERE rig_id = ? ORDER BY day DESC, id DESC', [$rig_id]); }

function rg_card($rig) { $c = json_decode($rig['card'] ?: '{}', true); return is_array($c) ? $c : []; }

function rg_card_clean($in) {
    $out = [];
    if (!is_array($in)) return $out;
    foreach (RG_PARTS as $p => $_) foreach (RG_FIELDS as $f => $_2) {
        $v = rg_text($in[$p][$f] ?? '', 60);
        if ($v !== '') $out[$p][$f] = $v;
    }
    return $out;
}

function rg_card_summary($card) {
    $bits = [];
    foreach (RG_PARTS as $p => $name) {
        $c = $card[$p] ?? [];
        $t = trim(($c['mfr'] ?? '') . ' ' . ($c['model'] ?? ''));
        if ($t !== '') $bits[] = $name . ': ' . $t;
    }
    return implode('; ', $bits);
}

// Days left for a rig with a repack date ('' when none recorded yet).
function rg_days_left($rig) { return $rig['repack'] ? rm_days_left($rig['repack']) : null; }

// Set the rig's repack date to its newest pack log entry and restart its reminders.
function rg_sync_repack($rig_id) {
    $d = rg_q('SELECT MAX(day) FROM rg_packs WHERE rig_id = ?', [$rig_id])->fetchColumn();
    rg_q('UPDATE rg_rigs SET repack = ?, sent = \'\', updated = ? WHERE id = ?', [$d ?: '', gmdate('c'), $rig_id]);
    // My Rig rigs that follow this record take the newer date and restart their reminders.
    if ($d) rg_q('UPDATE rigs SET repack = ?, sent = \'\', updated = ? WHERE rg_rig_id = ? AND repack < ?
                  AND sub_id IN (SELECT s.id FROM subs s JOIN rg_customers c ON lower(s.email) = c.email JOIN rg_rigs g ON g.customer_id = c.id WHERE g.id = ?)',
                 [$d, gmdate('c'), $rig_id, $d, $rig_id]);
}

// ---- Linking by email: one person, their own My Rig reminders and every rigger who keeps their records ----

function rg_norm_email($e) { return strtolower(trim((string)$e)); }

// The person's own My Rig sign-up for this email, if any.
function rg_sub_by_email($e) {
    $e = rg_norm_email($e);
    return $e === '' ? null : rg_row('SELECT * FROM subs WHERE lower(email) = ?', [$e]);
}

// Every record approved riggers keep for this email: [['c' => customer, 'r' => rigger, 'rigs' => [...]], ...]
function rg_records_by_email($e) {
    $e = rg_norm_email($e);
    if ($e === '') return [];
    $out = [];
    foreach (rg_rows('SELECT c.* FROM rg_customers c JOIN riggers r ON r.id = c.rigger_id WHERE c.email = ? AND r.status = \'approved\' ORDER BY c.id', [$e]) as $c) {
        $out[] = ['c' => $c, 'r' => rg_rigger($c['rigger_id']), 'rigs' => rg_rigs_of($c['id'])];
    }
    return $out;
}

// Does this rigger customer get reminder emails right now?
function rg_customer_on($c) { return $c && $c['consent'] == 1 && !$c['unsubscribed'] && $c['email'] !== ''; }

// The rigger rig a My Rig rig follows, checked again every time: same email, approved rigger. Else null.
function rg_linked_rig($sub, $rig) {
    $id = (int)($rig['rg_rig_id'] ?? 0);
    if (!$id) return null;
    $g = rg_row('SELECT * FROM rg_rigs WHERE id = ?', [$id]);
    if (!$g) return null;
    $c = rg_row('SELECT * FROM rg_customers WHERE id = ?', [$g['customer_id']]);
    $r = $c ? rg_rigger($c['rigger_id']) : null;
    if (!$c || !$r || $r['status'] !== 'approved' || $c['email'] === '' || $c['email'] !== rg_norm_email($sub['email'])) return null;
    return ['g' => $g, 'c' => $c, 'r' => $r];
}

// Point a My Rig rig at a rigger rig (0 to unlink). The rigger rig must belong to the same email.
function rg_link_rig($sub, $rig, $rg_rig_id) {
    $rg_rig_id = (int)$rg_rig_id;
    if ($rg_rig_id) {
        $tmp = $rig; $tmp['rg_rig_id'] = $rg_rig_id;
        $l = rg_linked_rig($sub, $tmp);
        if (!$l) return false;
        $d = $l['g']['repack'];
        if ($d && $d > $rig['repack']) rg_q('UPDATE rigs SET repack = ?, sent = \'\' WHERE id = ?', [$d, $rig['id']]);
    }
    rg_q('UPDATE rigs SET rg_rig_id = ?, updated = ? WHERE id = ?', [$rg_rig_id, gmdate('c'), $rig['id']]);
    return true;
}

function rg_customer_link($c, $a = '') { return RM_SITE . '/riggers/you/?t=' . $c['token'] . ($a ? '&a=' . $a : ''); }

// Can this rigger send another "your rigger added you" email today?
function rg_consent_budget_ok($r) {
    $today = gmdate('Y-m-d');
    $n = $r['consent_day'] === $today ? (int)$r['consent_n'] : 0;
    if ($n >= RG_CONSENT_PER_DAY) return false;
    rg_q('UPDATE riggers SET consent_day = ?, consent_n = ? WHERE id = ?', [$today, $n + 1, $r['id']]);
    return true;
}

function rg_mail_opts($r, $c) {
    return ['from_name' => $r['name'], 'reply_to' => $r['email'], 'unsub' => rg_customer_link($c, 'unsub')];
}

function rg_footer_text($r, $c) {
    return "\r\n\r\n--\r\nYou get this because your rigger, " . $r['name'] . ", keeps your reserve repack dates on SkyManuals.com and you said yes to reminders.\r\n"
        . "Your rigs and dates: " . rg_customer_link($c) . "\r\nStop these emails: " . rg_customer_link($c, 'unsub') . "\r\n"
        . "Reminders are a courtesy: your packing data card and your rigger are the official record.";
}
function rg_footer_html($r, $c) {
    return '<p style="font-size:12px;color:#777;margin-top:22px;">You get this because your rigger, ' . rm_h($r['name']) . ', keeps your reserve repack dates on SkyManuals.com and you said yes to reminders. '
        . '<a href="' . rm_h(rg_customer_link($c)) . '" style="color:#777;">Your rigs and dates</a> &middot; '
        . '<a href="' . rm_h(rg_customer_link($c, 'unsub')) . '" style="color:#777;">Stop these emails</a>. '
        . 'Reminders are a courtesy: your packing data card and your rigger are the official record.</p>';
}

function rg_rigger_box($r) {
    $bits = array_filter([$r['loft'], $r['city'], $r['phone']]);
    return '<div style="background:#f3f7fd;border:1px solid #cfe0f7;border-radius:12px;padding:12px 16px;margin:16px 0;">'
        . '<b>Your rigger:</b> ' . rm_h($r['name']) . ($bits ? '<br>' . rm_h(implode(' · ', $bits)) : '')
        . '<br><span style="font-size:13px;color:#555;">Reply to this email to reach ' . rm_h(rg_first_name($r)) . '.</span></div>';
}

// "Your rigger added you": the one email a customer gets before saying yes.
function rg_send_consent($r, $c) {
    $yes = rg_customer_link($c, 'yes');
    $rigs = rg_rigs_of($c['id']);
    $lines = '';
    foreach ($rigs as $g) $lines .= '- ' . $g['label'] . ($g['repack'] ? ': last repack ' . $g['repack'] . ', due by ' . rm_fmt(rm_due($g['repack'])) : '') . "\r\n";
    $text = "Hi " . $c['first'] . ",\r\n\r\nYour rigger, " . rg_rigger_line($r) . ", added you to repack reminders on SkyManuals.com"
          . ($lines ? " for:\r\n$lines" : ".\r\n")
          . "\r\nWant a friendly email 30 days, 7 days and 1 day before each reserve repack is due? Say yes here:\r\n$yes\r\n\r\n"
          . "Not interested? Ignore this email and you won't get any reminders. Questions? Reply to reach " . rg_first_name($r) . ".";
    $lh = '';
    foreach ($rigs as $g) $lh .= '<li><b>' . rm_h($g['label']) . '</b>' . ($g['repack'] ? ': last repack ' . rm_h($g['repack']) . ', due by ' . rm_h(rm_fmt(rm_due($g['repack']))) : '') . '</li>';
    $html = rm_html_wrap(rg_first_name($r) . ' added you to repack reminders',
        '<p>Hi ' . rm_h($c['first']) . ',</p><p>Your rigger, <b>' . rm_h($r['name']) . '</b>, added you to repack reminders on SkyManuals.com' . ($lh ? ' for:</p><ul style="padding-left:18px;">' . $lh . '</ul>' : '.</p>')
        . '<p>Want a friendly email <b>30 days, 7 days and 1 day</b> before each reserve repack is due?</p>'
        . rm_button($yes, 'Yes, send me reminders', '#2ea372')
        . rg_rigger_box($r)
        . '<p style="font-size:13px;color:#555;">Not interested? Ignore this email and you won\'t get any reminders.</p>');
    $ok = rm_mail($c['email'], $r['name'] . ' added you to reserve repack reminders', $text, $html, null, rg_mail_opts($r, $c));
    if ($ok) rg_q('UPDATE rg_customers SET asked_at = ? WHERE id = ?', [gmdate('c'), $c['id']]);
    return $ok;
}

// The rigger's note with {rigger}, {first} and {when} filled in.
function rg_note($r, $c, $rig, $days) {
    $tpl = trim($r['note']) !== '' ? $r['note'] : RG_NOTE_DEFAULT;
    if ($days < 0) $when = 'overdue (it was due ' . rm_due($rig['repack'])->format('F j') . ')';
    elseif ($days === 0) $when = 'due today';
    elseif ($days === 1) $when = 'due tomorrow';
    else $when = "due in $days days";
    return strtr($tpl, ['{rigger}' => rg_first_name($r), '{first}' => $c['first'], '{when}' => $when, '{rig}' => $rig['label']]);
}

// The reminder for one rig. $stage: 30, 7, 1 or 'over'. $to overrides the address (test sends to the rigger).
function rg_send_reminder($r, $c, $rig, $stage, $to = null) {
    $days = rm_days_left($rig['repack']);
    $due = rm_fmt(rm_due($rig['repack']));
    $which = ' (' . $rig['label'] . ')';
    if ($stage === 'over' || $days < 0) {
        $subject = 'Your reserve repack is overdue' . $which;
        $lead = "The reserve repack for {$rig['label']} was due on $due. Don't jump this rig until a certificated rigger repacks the reserve.";
    } elseif ($days <= 1) {
        $subject = ($days <= 0 ? 'Your reserve repack is due today' : 'Your reserve repack is due tomorrow') . $which;
        $lead = "The reserve repack for {$rig['label']} is due by $due.";
    } else {
        $subject = "Reserve repack due in $days days" . $which;
        $lead = "The reserve repack for {$rig['label']} is due by $due, $days days from now.";
    }
    $note = rg_note($r, $c, $rig, $days);
    $card = rg_card_summary(rg_card($rig));
    $text = ($to ? "[TEST: this is what your customer would get]\r\n\r\n" : '')
          . "Hi " . $c['first'] . ",\r\n\r\n$lead\r\n\r\n" . ($card ? "$card\r\n\r\n" : '')
          . "A note from " . rg_first_name($r) . ":\r\n" . $note . "\r\n\r\n"
          . "Your rigger: " . rg_rigger_line($r) . "\r\nReply to this email to reach " . rg_first_name($r) . "." . rg_footer_text($r, $c);
    $html = rm_html_wrap($subject,
        ($to ? '<p style="background:#fff4d6;border-radius:8px;padding:8px 12px;"><b>Test:</b> this is what your customer would get.</p>' : '')
        . '<p>Hi ' . rm_h($c['first']) . ',</p><p>' . rm_h($lead) . '</p>'
        . ($card ? '<p style="color:#555;">' . rm_h($card) . '</p>' : '')
        . '<div style="border-left:4px solid #0073e5;padding:4px 0 4px 14px;margin:16px 0;"><span style="font-size:13px;color:#555;">A note from ' . rm_h(rg_first_name($r)) . ':</span><br>' . nl2br(rm_h($note)) . '</div>'
        . rg_rigger_box($r) . rg_footer_html($r, $c));
    return rm_mail($to ?: $c['email'], $subject, $text, $html, null, rg_mail_opts($r, $c));
}

// Daily: send due reminders to customers who said yes. Returns [sent, failed, rigs checked].
function rg_cron() {
    $db = rg_db();
    $sent = 0; $fail = 0; $n = 0;
    $rows = $db->query("SELECT g.*, c.id cid FROM rg_rigs g JOIN rg_customers c ON c.id = g.customer_id JOIN riggers r ON r.id = g.rigger_id
                        WHERE r.status = 'approved' AND c.consent = 1 AND c.unsubscribed = 0 AND c.email != '' AND g.repack != ''")->fetchAll(PDO::FETCH_ASSOC);
    $riggers = []; $custs = [];
    foreach ($rows as $g) {
        $n++;
        $days = rm_days_left($g['repack']);
        $done = array_filter(explode(',', $g['sent']));
        $stage = null;
        if ($days < 0) {
            if (!in_array('over', $done) && $days >= -45) $stage = 'over';
        } else {
            foreach (array_reverse(RM_STAGES) as $st) {
                if ($days <= $st) { if (!in_array((string)$st, $done)) $stage = $st; break; }
            }
        }
        if ($stage === null) continue;
        $r = $riggers[$g['rigger_id']] ?? ($riggers[$g['rigger_id']] = rg_rigger($g['rigger_id']));
        $c = $custs[$g['cid']] ?? ($custs[$g['cid']] = rg_row('SELECT * FROM rg_customers WHERE id = ?', [$g['cid']]));
        if (rg_send_reminder($r, $c, $g, $stage)) {
            $done[] = (string)$stage;
            rg_q('UPDATE rg_rigs SET sent = ? WHERE id = ?', [implode(',', $done), $g['id']]);
            rm_log(null, "rigger {$r['id']} reminder $stage rig {$g['id']}");
            $sent++;
        } else {
            rm_log(null, "rigger {$r['id']} reminder $stage rig {$g['id']} FAILED");
            $fail++;
        }
    }
    rg_q('DELETE FROM rg_logins WHERE expires < ?', [time()]);
    rg_q('DELETE FROM rg_sessions WHERE expires < ?', [time()]);
    return [$sent, $fail, $n];
}

// ---- "Email me my links": one email with every private link tied to an address ----
// Sends nothing when the address has no My Rig sign-up and no record with an approved rigger.
function rm_send_signin($email) {
    $email = rg_norm_email($email);
    $sub = rg_sub_by_email($email);
    if ($sub && $sub['unsubscribed']) $sub = null;
    $recs = rg_records_by_email($email);
    if (!$sub && !$recs) return false;
    $name = $sub ? $sub['name'] : $recs[0]['c']['first'];
    $text = "Hi $name,\r\n\r\nSomeone (hopefully you) asked for your private SkyManuals.com links. Here they are:\r\n\r\n";
    $inner = '<p>Hi ' . rm_h($name) . ',</p><p>Someone (hopefully you) asked for your private SkyManuals.com links. Here they are:</p>';
    if ($sub) {
        $u = rm_link($sub['token']);
        $text .= "Your My Rig repack reminders:\r\n$u\r\n\r\n";
        $inner .= '<p><b>Your My Rig repack reminders</b></p>' . rm_button($u, 'Open my reminders');
    }
    foreach ($recs as $x) {
        $u = rg_customer_link($x['c']);
        $text .= $x['r']['name'] . " keeps your repack records:\r\n$u\r\n\r\n";
        $inner .= '<p><b>' . rm_h($x['r']['name']) . '</b> keeps your repack records</p>' . rm_button($u, 'Open my rigger records', '#2ea372');
    }
    $text .= "Each link opens your own page. Once you open one, that device remembers it: next time just go to " . RM_SITE . "/reminders/\r\n\r\nDidn't ask for this? You can ignore it: nothing changes.";
    $inner .= '<p style="font-size:13px;color:#555;">Each link opens your own page. Once you open one, that device remembers it. Didn\'t ask for this? You can ignore it: nothing changes.</p>';
    return rm_mail($email, 'Your SkyManuals.com links', $text, rm_html_wrap('Your private links', $inner), $sub ? $sub['token'] : null);
}

