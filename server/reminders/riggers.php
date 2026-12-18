<?php
// SkyManuals.com rigger portal: shared code (accounts, sign-in, customers, data cards, branded reminders).
// Lives next to lib.php OUTSIDE public_html and uses the same database (data/reminders.sqlite).
// Riggers sign up, the site owner approves them in /admin/, and they sign in with an emailed link.
// A rigger's customers only get reminder emails after they say yes to the first email.
require_once __DIR__ . '/lib.php';

const RG_COOKIE = 'smrig';
const RG_SESSION_HOURS = 24;   // then sign in again with a fresh emailed link
const RG_LOGIN_MINUTES = RM_LINK_HOURS * 60;   // the same rule as jumpers: an emailed link works once, within 24 hours
const RG_MAX_CUSTOMERS = 3000;
const RG_MAX_RIGS_PER_CUSTOMER = 12;
const RG_CONSENT_PER_DAY = 40;   // "your rigger added you" emails one rigger can send in a day
const RG_NOTE_DEFAULT = "{rigger} wanted to remind you that your reserve repack is {when}.\n\nBlue skies,\n{rigger}";
const RG_PARTS = ['reserve' => 'Reserve canopy', 'main' => 'Main canopy', 'container' => 'Harness and container', 'aad' => 'AAD'];
const RG_FIELDS = ['mfr' => 'Manufacturer', 'size' => 'Size (sq ft)', 'model' => 'Model', 'serial' => 'Serial number', 'dom' => 'Date of manufacture'];
const RG_SIZED = ['reserve', 'main'];   // only canopies have a size
// RG_OTHER and RG_MAKERS (the manufacturer lists) live in lib.php: jumpers and riggers pick from the same lists.
// The manufacturer dropdown for one part. "Other (not listed)" shows a text box for the name (CSS :has, no script).
// A name typed in before the list existed opens as Other with that name filled in.
function rg_maker_select($part, $cur, $other, $label) {
    $listed = '';
    foreach (RG_MAKERS[$part] ?? [] as $m) if (strcasecmp($m, $cur) === 0) $listed = $m;
    if ($listed === '' && $cur !== '' && strcasecmp($cur, RG_OTHER) !== 0) { $other = $cur; $cur = RG_OTHER; }
    $isOther = strcasecmp($cur, RG_OTHER) === 0;
    $h = '<span class="rg-mk"><select name="card[' . $part . '][mfr]" aria-label="' . rm_h($label) . '"><option value="">Choose</option>';
    foreach (RG_MAKERS[$part] ?? [] as $m) $h .= '<option' . ($m === $listed ? ' selected' : '') . '>' . rm_h($m) . '</option>';
    $h .= '<option class="rg-o"' . ($isOther ? ' selected' : '') . '>' . RG_OTHER . '</option></select>';
    return $h . '<input type="text" class="rg-other" name="card[' . $part . '][mfr_other]" maxlength="60" value="' . rm_h($other) . '" placeholder="Manufacturer name" aria-label="' . rm_h($label) . ' name"></span>';
}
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
    // Same rig, more than one rigger: moved_at = the jumper said it moved; told = the newer repack date (or 'moved') this rigger was told about.
    $gcols = array_column($db->query('PRAGMA table_info(rg_rigs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('moved_at', $gcols, true)) $db->exec('ALTER TABLE rg_rigs ADD COLUMN moved_at TEXT NOT NULL DEFAULT \'\'');
    if (!in_array('told', $gcols, true)) $db->exec('ALTER TABLE rg_rigs ADD COLUMN told TEXT NOT NULL DEFAULT \'\'');
    if (!in_array('jumper_edit', $gcols, true)) $db->exec('ALTER TABLE rg_rigs ADD COLUMN jumper_edit TEXT NOT NULL DEFAULT \'\'');   // "date|what changed": last gear change the customer made
    $db->exec('CREATE TABLE IF NOT EXISTS rm_sessions (hash TEXT PRIMARY KEY, token TEXT NOT NULL, expires INTEGER NOT NULL)');
    // Data card photos, shared on the rig: rg_rig_id = the rigger's record, rig_id = the jumper's own My Rig rig (either or both).
    $db->exec('CREATE TABLE IF NOT EXISTS rg_photos (id INTEGER PRIMARY KEY, rg_rig_id INTEGER NOT NULL DEFAULT 0, rig_id INTEGER NOT NULL DEFAULT 0,
        file TEXT NOT NULL, by_who TEXT NOT NULL, by_name TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS rg_photos_rg ON rg_photos (rg_rig_id)');
    $db->exec('CREATE INDEX IF NOT EXISTS rg_photos_rig ON rg_photos (rig_id)');
    // share_history = the jumper lets this rigger see every rigger's pack log entries for the same rig
    $ccols = array_column($db->query('PRAGMA table_info(rg_customers)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('share_history', $ccols, true)) $db->exec('ALTER TABLE rg_customers ADD COLUMN share_history INTEGER NOT NULL DEFAULT 0');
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

// ---------- sign-in: an emailed link (once, within 24 hours), then a 24-hour session ----------
function rg_send_login($r) {
    rg_q('DELETE FROM rg_logins WHERE expires < ? OR rigger_id = ?', [time(), $r['id']]);
    $t = rg_token();
    rg_q('INSERT INTO rg_logins (hash, rigger_id, expires) VALUES (?, ?, ?)', [rg_hash($t), $r['id'], time() + RG_LOGIN_MINUTES * 60]);
    $url = RM_SITE . '/riggers/?login=' . $t;
    $text = "Hi " . rg_first_name($r) . ",\r\n\r\nTap this link to sign in to the SkyManuals.com rigger portal:\r\n$url\r\n\r\n"
          . "It works once, within " . RM_LINK_HOURS . " hours, and keeps that device signed in for " . RG_SESSION_HOURS . " hours. Didn't ask to sign in? Ignore this email: nobody can get in without this link.";
    $html = rm_html_wrap('Sign in to the rigger portal',
        '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p>Tap the button to sign in to the SkyManuals.com rigger portal.</p>'
        . rm_button($url, 'Sign me in')
        . '<p style="font-size:13px;color:#555;">It works once, within ' . RM_LINK_HOURS . ' hours, and keeps that device signed in for ' . RG_SESSION_HOURS . ' hours. Didn\'t ask to sign in? Ignore this email: nobody can get in without this link.</p>');
    return rm_mail($r['email'], 'Your SkyManuals.com sign-in link', $text, $html);
}

// Use a sign-in link (on POST only, so mail scanners that open links don't use it up).
function rg_use_login($t) {
    if (!is_string($t) || !preg_match('/^[a-f0-9]{40}$/', $t)) return null;
    $row = rg_row('SELECT * FROM rg_logins WHERE hash = ?', [rg_hash($t)]);
    if (!$row) return null;
    // Whoever deletes the row uses the link: two requests at once can't both sign in.
    if (rg_q('DELETE FROM rg_logins WHERE hash = ?', [rg_hash($t)])->rowCount() !== 1) return null;
    if ($row['expires'] < time()) return null;
    $r = rg_rigger($row['rigger_id']);
    if (!$r || $r['status'] !== 'approved') return null;
    $s = rg_token();
    rg_q('INSERT INTO rg_sessions (hash, rigger_id, expires, created) VALUES (?, ?, ?, ?)', [rg_hash($s), $r['id'], time() + RG_SESSION_HOURS * 3600, gmdate('c')]);
    rg_q('UPDATE riggers SET last_login = ? WHERE id = ?', [gmdate('c'), $r['id']]);
    rg_set_cookie($s, time() + RG_SESSION_HOURS * 3600);
    return $r;
}

function rg_set_cookie($v, $exp) {
    setcookie(RG_COOKIE, $v, ['expires' => $exp, 'path' => '/riggers/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    sm_marker('smr', $v !== '', $exp);
}
// A harmless "signed in" flag the whole site can read, so every page can show the Log out bar.
// It holds no secret: the real sign-in stays in the HttpOnly cookie above.
function sm_marker($name, $on, $exp) {
    setcookie($name, $on ? '1' : '', ['expires' => $on ? $exp : time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => false, 'samesite' => 'Lax']);
}
// Jumper sign-in on this device: made only by pressing the button on a one-time sign-in link (rm_use_login).
// 24 hours from signing in (never extended), then they ask for a fresh link.
const RM_REMEMBER_HOURS = 24;
const RM_COOKIE = 'smrm';
// The cookie holds a random session id, never the person's token; the server checks its 24 hours,
// so a copied cookie stops working on time and Log out ends it everywhere it was copied to.
function rm_remember($t) {
    $old = (string)($_COOKIE[RM_COOKIE] ?? '');
    if ($old !== '') rg_q('DELETE FROM rm_sessions WHERE hash = ?', [rg_hash($old)]);
    rg_q('DELETE FROM rm_sessions WHERE expires < ?', [time()]);
    $exp = $t === '' ? time() - 3600 : time() + RM_REMEMBER_HOURS * 3600;
    $sid = '';
    if ($t !== '') {
        $sid = bin2hex(random_bytes(20));
        rg_q('INSERT INTO rm_sessions (hash, token, expires) VALUES (?, ?, ?)', [rg_hash($sid), $t, $exp]);
    }
    // path / since My Rig moved to /myrig/ (the homepage reads it through /reminders/me.php); clear the old /reminders/ one
    setcookie(RM_COOKIE, $sid, ['expires' => $exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    setcookie(RM_COOKIE, '', ['expires' => time() - 3600, 'path' => '/reminders/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    sm_marker('smj', $t !== '', $exp);
}
// The token of the person signed in on this device, or '' (none, expired or logged out).
function rm_remembered() {
    $sid = (string)($_COOKIE[RM_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{40}$/', $sid)) return '';
    $row = rg_row('SELECT token, expires FROM rm_sessions WHERE hash = ?', [rg_hash($sid)]);
    return $row && $row['expires'] >= time() ? $row['token'] : '';
}

// ---- jumper sign-in links (made by rm_link in lib.php) ----
// A link's row, whatever its state, or null. Kept a week after it expires so an old link can offer a fresh one.
function rm_login_row($k) {
    if (!is_string($k) || !preg_match('/^[a-f0-9]{40}$/', $k)) return null;
    return rg_row('SELECT * FROM rm_logins WHERE hash = ?', [rm_khash($k)]);
}
function rm_login_ok($row) { return $row && !(int)$row['used'] && (int)$row['expires'] >= time(); }
// Use a sign-in link (POST only, so mail scanners that open links don't use it up): this device is signed in for 24 hours.
function rm_use_login($k) {
    $row = rm_login_row($k);
    if (!rm_login_ok($row) || !person_from($row['token'])) return '';
    $st = rg_q('UPDATE rm_logins SET used = 1 WHERE hash = ? AND used = 0', [$row['hash']]);
    if ($st->rowCount() !== 1) return '';   // someone else used it a moment ago
    rm_remember($row['token']);
    return $row['token'];
}
// Email a fresh sign-in link to whoever a token belongs to (from an old, used or expired link). The link only
// ever goes to the address on file. A rigger's customer who never said yes gets that rigger's "say yes" email again.
function rm_send_fresh($token) {
    if (!rm_rate_ok($token, 3, 86400, 'fresh')) return false;
    $s = rm_get_by_token($token);
    if ($s) return $s['confirmed'] ? rm_send_signin($s['email']) : rm_send_confirm($s);
    $c = rg_customer_by_token($token);
    $r = $c ? rg_rigger($c['rigger_id']) : null;
    if (!$c || !$r || $r['status'] !== 'approved' || $c['email'] === '') return false;
    return $c['consent'] == 1 ? rm_send_signin($c['email']) : rg_send_consent($r, $c);
}
// Every token that opens this person's page: their own, and every rigger record joined to their email.
function rm_person_tokens($p) {
    $t = [];
    if ($p['s']) $t[] = $p['s']['token'];
    if ($p['via']) $t[] = $p['via']['token'];
    if ($p['email'] !== '') foreach (rg_rows('SELECT token FROM rg_customers WHERE email = ?', [$p['email']]) as $x) $t[] = $x['token'];
    if ($p['email'] !== '' && ($s = rg_sub_by_email($p['email']))) $t[] = $s['token'];
    return array_values(array_unique($t));
}
// Sign out everywhere: ends every device's session and voids every sign-in link not used yet.
function rm_sign_out_everywhere($p) {
    foreach (rm_person_tokens($p) as $t) {
        rg_q('DELETE FROM rm_sessions WHERE token = ?', [$t]);
        rg_q('DELETE FROM rm_logins WHERE token = ? AND used = 0', [$t]);
    }
    rm_remember('');
}
function rg_sign_out_everywhere($r) {
    rg_q('DELETE FROM rg_sessions WHERE rigger_id = ?', [$r['id']]);
    rg_q('DELETE FROM rg_logins WHERE rigger_id = ?', [$r['id']]);
    rg_set_cookie('', time() - 3600);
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
    $url = 'https://admin.skymanuals.com/#riggers';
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
          . "Add your customers and their rigs, record each repack, and we'll send them friendly reminders with your name on them before each repack is due.\r\n\r\nBlue skies,\r\nSkyManuals.com" . rm_ideas_text();
    $html = rm_html_wrap('Your rigger account is ready',
        '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p>Your SkyManuals.com rigger portal account is ready. Sign in with this email address.</p>'
        . rm_button($url, 'Open the rigger portal')
        . '<p>Add your customers and their rigs, record each repack, and we\'ll send them friendly reminders with your name on them before each repack is due.</p><p>Blue skies,<br>SkyManuals.com</p>' . rm_ideas_html());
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

function rg_card_clean($in, $old = []) {
    $out = [];
    if (!is_array($in)) return $out;
    foreach (RG_PARTS as $p => $_) foreach (RG_FIELDS as $f => $_2) {
        if ($f === 'size' && !in_array($p, RG_SIZED, true)) continue;
        $v = rg_text($in[$p][$f] ?? '', $f === 'size' ? 10 : 60);
        if ($f === 'mfr' && $v !== '') {   // only a listed maker, "Other", or the value already on this card
            $ok = null;
            foreach (array_merge(RG_MAKERS[$p] ?? [], [RG_OTHER]) as $m) if (strcasecmp($m, $v) === 0) $ok = $m;
            if ($ok === null && strcasecmp($v, (string)($old[$p]['mfr'] ?? '')) === 0) $ok = $old[$p]['mfr'];
            $v = (string)$ok;
            $o = rg_text($in[$p]['mfr_other'] ?? '', 60);
            if ($v === RG_OTHER && $o !== '') $out[$p]['mfr_other'] = $o;   // the typed name, only with Other
        }
        if ($v !== '') $out[$p][$f] = $v;
    }
    return $out;
}

// "Performance Designs 150 Optimum": maker, size, model.
function rg_part_text($q) {
    $mk = ($q['mfr'] ?? '') === RG_OTHER ? (($q['mfr_other'] ?? '') !== '' ? $q['mfr_other'] : 'Other') : ($q['mfr'] ?? '');
    return trim(preg_replace('/\s+/', ' ', $mk . ' ' . (($q['size'] ?? '') !== '' ? $q['size'] . (ctype_digit($q['size']) ? ' sq ft' : '') : '') . ' ' . ($q['model'] ?? '')));
}
// A data card started from the jumper's own My Rig gear: maker, model and canopy sizes.
function rg_card_from_parts($parts) {
    $g = rm_gear(); $card = [];
    if (!$g) return $card;
    foreach ($g['opts'] as $part => $opts) {
        if (!isset(RG_PARTS[$part])) continue;
        $v = (string)($parts[$part] ?? '');
        if (strpos($v, 'mk:') === 0) $card[$part] = ['mfr' => substr($v, 3)];
        elseif ($v === 'other') $card[$part] = array_filter(['mfr' => RG_OTHER, 'mfr_other' => (string)($parts[$part . '_other'] ?? '')], 'strlen');
        else foreach ($opts as $o) if ($v === $o[0]) {
            $mk = $o[2] ?? ''; $model = $o[1];
            if ($mk !== '' && stripos($model, $mk) === 0) $model = trim(substr($model, strlen($mk)));
            $model = trim(preg_replace('/^(main|reserve)\b\s*/i', '', $model));
            if ($model !== '' && $model[0] === '(') $model = '';   // "(PD Reserve, Optimum)": a list of models, not this one
            $card[$part] = array_filter(['mfr' => $mk, 'model' => $model], 'strlen');
        }
        if (isset($card[$part]) && ($parts[$part . '_model'] ?? '') !== '' && ($card[$part]['mfr'] ?? '') !== RG_OTHER) $card[$part]['model'] = (string)$parts[$part . '_model'];
        if (in_array($part, RG_SIZED, true) && !empty($parts[$part . '_size'])) $card[$part]['size'] = $parts[$part . '_size'];
    }
    return array_filter($card);
}
// The other way round: a rigger's data card as My Rig gear, so a linked rig reads the same on both sides.
// Parts the card doesn't cover (the altimeter, or a part left blank) keep what the jumper had.
function rg_parts_from_card($card, $keep = []) {
    $g = rm_gear(); $out = is_array($keep) ? $keep : [];
    if (!$g) return $out;
    foreach ($g['opts'] as $part => $opts) {
        if (!isset(RG_PARTS[$part])) continue;
        $q = $card[$part] ?? [];
        unset($out[$part . '_size']);
        if (in_array($part, RG_SIZED, true) && ($q['size'] ?? '') !== '' && ctype_digit($q['size'])) $out[$part . '_size'] = $q['size'];
        $mk = (string)($q['mfr'] ?? '');
        if ($mk === '') continue;
        unset($out[$part], $out[$part . '_other'], $out[$part . '_model']);
        $model = (string)($q['model'] ?? '');
        if ($mk === RG_OTHER) { $out[$part] = 'other'; $t = trim(($q['mfr_other'] ?? '') . ' ' . $model); if ($t !== '') $out[$part . '_other'] = $t; continue; }
        // the library's gear for this maker, only when it is certain: the maker's only entry (with no model, or a model
        // its name holds), the entry named exactly maker + model, or the one entry whose name holds the model as whole words.
        // Anything less certain is kept as typed text, never a guess.
        $hits = array_values(array_filter($opts, function ($o) use ($mk) { return strcasecmp($o[2] ?? '', $mk) === 0; }));
        $norm = function ($t) { return strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', $t))); };
        $pick = '';
        foreach ($hits as $o) if ($model !== '' && $norm($o[1]) === $norm($mk . ' ' . $model)) $pick = $o[0];
        // no model on the card: only a library entry that names no model itself ("Performance Designs main")
        if ($pick === '' && $model === '' && count($hits) === 1 && preg_match('/^(main|reserve)\b/i', trim(substr($hits[0][1], strlen($mk))))) $pick = $hits[0][0];
        if ($pick === '' && $model !== '') {
            $w = array_values(array_filter($hits, function ($o) use ($norm, $model) { return strpos(' ' . $norm($o[1]) . ' ', ' ' . $norm($model) . ' ') !== false; }));
            if (count($w) === 1 && (count($hits) === 1 || $norm($model) !== '' && !ctype_digit(str_replace(' ', '', $norm($model))))) $pick = $w[0][0];
        }
        if ($model === '') foreach (rm_gear_options($part) as $o) if (strcasecmp($o[0], 'mk:' . $mk) === 0) $pick = $o[0];   // maker only: no model to lose
        // a listed maker with a model the library doesn't name: keep the maker and put the model in the model box
        if ($pick === '' && $model !== '') foreach (rm_gear_options($part) as $o) if (strcasecmp($o[0], 'mk:' . $mk) === 0) $pick = $o[0];
        if ($pick === '' && $model !== '') { $gen = array_values(array_filter($hits, function ($o) { return preg_match('/^(main|reserve)\b/i', trim(substr($o[1], strlen($o[2] ?? '')))); })); if (count($gen) === 1) $pick = $gen[0][0]; }
        if ($pick !== '') { $out[$part] = $pick; if ($model !== '' && in_array($part, RM_MODELED, true)) $out[$part . '_model'] = $model; }
        else { $out[$part] = 'other'; $out[$part . '_other'] = trim($mk . ' ' . $model); }
    }
    return rm_parts_clean($out);
}
// A customer changed the gear of a rig linked to this rigger record (say they swapped their own main from a 210 to
// a 190). Only the fields they changed go onto the shared data card; serials, dates of manufacture and the
// rigger's model names for untouched parts stay. The rigger is emailed what changed. Returns the changes.
function rg_apply_jumper_parts($g, $old, $new) {
    $card = rg_card($g); $from = $card; $changes = [];
    $mk = rg_card_from_parts($new);
    foreach (RG_PARTS as $p => $pl) {
        $sameMaker = ($old[$p] ?? '') === ($new[$p] ?? '') && ($old[$p . '_other'] ?? '') === ($new[$p . '_other'] ?? '');
        $sameSize = (string)($old[$p . '_size'] ?? '') === (string)($new[$p . '_size'] ?? '');
        $sameModel = (string)($old[$p . '_model'] ?? '') === (string)($new[$p . '_model'] ?? '');
        if ($sameMaker && $sameSize && $sameModel) continue;
        $q = $card[$p] ?? [];
        if (!$sameMaker) {
            unset($q['mfr'], $q['mfr_other'], $q['model']);
            foreach (['mfr', 'mfr_other', 'model'] as $f) if ((string)($mk[$p][$f] ?? '') !== '') $q[$f] = (string)$mk[$p][$f];
        }
        if ($sameMaker && !$sameModel) { unset($q['model']); if ((string)($mk[$p]['model'] ?? '') !== '') $q['model'] = (string)$mk[$p]['model']; }
        if (!$sameSize && in_array($p, RG_SIZED, true)) { unset($q['size']); if ((string)($new[$p . '_size'] ?? '') !== '') $q['size'] = (string)$new[$p . '_size']; }
        $q = array_filter($q, 'strlen');
        if ($q) $card[$p] = $q; else unset($card[$p]);
        $a = rg_part_text($from[$p] ?? []); $b = rg_part_text($q);
        if ($a !== $b) $changes[] = $pl . ': ' . ($a !== '' ? $a : '(blank)') . ' changed to ' . ($b !== '' ? $b : '(blank)');
    }
    if (!$changes) return [];
    rg_q('UPDATE rg_rigs SET card = ?, jumper_edit = ?, updated = ? WHERE id = ?', [json_encode($card), gmdate('Y-m-d') . '|' . implode('; ', $changes), gmdate('c'), $g['id']]);
    rg_send_jumper_edit(rg_row('SELECT * FROM rg_rigs WHERE id = ?', [$g['id']]), $changes);
    rg_sync_card($g['id']);
    return $changes;
}
function rg_send_jumper_edit($g, $changes) {
    $r = rg_rigger($g['rigger_id']);
    $c = rg_row('SELECT * FROM rg_customers WHERE id = ?', [$g['customer_id']]);
    if (!$r || !$c) return false;
    $name = trim($c['first'] . ' ' . $c['last']);
    $url = RM_SITE . '/riggers/?v=c&id=' . (int)$c['id'];
    $text = 'Hi ' . rg_first_name($r) . ",\r\n\r\n$name changed the gear on their " . $g['label'] . " from their own page, so your data card for it now reads:\r\n\r\n- "
          . implode("\r\n- ", $changes) . "\r\n\r\nCheck it against the rig next time you have it. You can change it back on their page: $url\r\n\r\nSkyManuals.com rigger portal";
    $html = rm_html_wrap('A customer changed their gear', '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p><b>' . rm_h($name) . '</b> changed the gear on their <b>' . rm_h($g['label']) . '</b> from their own page, so your data card for it now reads:</p><ul>'
          . implode('', array_map(function ($x) { return '<li>' . rm_h($x) . '</li>'; }, $changes)) . '</ul><p>Check it against the rig next time you have it. You can change it back on their page.</p>' . rm_button($url, 'Open ' . $c['first'] . '\'s page'));
    return rm_mail($r['email'], 'Gear changed by ' . $name . ': ' . $g['label'], $text, $html);
}
// Keep every My Rig rig linked to this rigger record identical to it: the gear from the data card, and the
// repack date = the latest repack any rigger on the site logged for this rig (same container serial).
// Only writes when something differs.
function rg_sync_card($rg_rig_id) {
    $g = rg_row('SELECT * FROM rg_rigs WHERE id = ?', [(int)$rg_rig_id]);
    if (!$g) return;
    $d = $g['repack'];
    foreach (rg_same_rigs($g) as $x) if ($x['repack'] > $d) $d = $x['repack'];
    foreach (rg_rows('SELECT r.* FROM rigs r JOIN subs s ON s.id = r.sub_id JOIN rg_customers c ON lower(s.email) = c.email
                      WHERE r.rg_rig_id = ? AND c.id = ? AND c.consent = 1', [$g['id'], $g['customer_id']]) as $r) {
        $parts = rg_parts_from_card(rg_card($g), rm_rig_parts($r));
        if (json_encode($parts) !== json_encode(rm_rig_parts($r))) rm_save_parts($r['id'], $parts);
        if ($d !== '' && $d !== $r['repack']) rg_q('UPDATE rigs SET repack = ?, sent = \'\', updated = ? WHERE id = ?', [$d, gmdate('c'), $r['id']]);
    }
}
function rg_card_summary($card) {
    $bits = [];
    foreach (RG_PARTS as $p => $name) {
        $c = $card[$p] ?? [];
        $t = rg_part_text($c);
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
    $g = rg_row('SELECT * FROM rg_rigs WHERE id = ?', [$rig_id]);
    if (!$g) return;
    if ($d && $g['moved_at'] !== '') rg_q('UPDATE rg_rigs SET moved_at = \'\', told = \'\' WHERE id = ?', [$rig_id]);   // packed here again: it's back
    // My Rig rigs that follow this rig (or another rigger's record of the same rig) take the newer date and restart their reminders.
    foreach (array_merge([$g], rg_same_rigs($g)) as $x) rg_sync_card($x['id']);
    rg_check_moves(rg_rig_email($g));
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
    foreach (rg_rows('SELECT c.* FROM rg_customers c JOIN riggers r ON r.id = c.rigger_id WHERE c.email = ? AND c.consent = 1 AND r.status = \'approved\' ORDER BY c.id', [$e]) as $c) {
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
    if (!$c || !$r || $r['status'] !== 'approved' || $c['consent'] != 1 || $c['email'] === '' || $c['email'] !== rg_norm_email($sub['email'])) return null;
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
    if ($rg_rig_id) rg_sync_card($rg_rig_id);   // linked: the rigger's data card is the gear record from now on
    if ($rg_rig_id) rg_q('UPDATE rg_photos SET rg_rig_id = ? WHERE rig_id = ? AND rg_rig_id = 0', [$rg_rig_id, $rig['id']]);
    return true;
}

// Links in riggers' emails: the unsubscribe link only turns emails off; every other link is a one-time sign-in link (rm_link).
function rg_customer_link($c, $a = '') {
    return $a === 'unsub' ? RM_SITE . '/riggers/you/?t=' . $c['token'] . '&a=unsub' : rm_link($c['token'], $a);
}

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
        if (rg_rig_paused($g)) continue;   // repacked by another rigger since, or the jumper moved it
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
    foreach ($db->query("SELECT DISTINCT email FROM rg_customers WHERE email != ''")->fetchAll(PDO::FETCH_COLUMN) as $e) rg_check_moves($e);
    rg_q('DELETE FROM rg_logins WHERE expires < ?', [time()]);
    rg_q('DELETE FROM rg_sessions WHERE expires < ?', [time()]);
    rg_q('DELETE FROM rm_sessions WHERE expires < ?', [time()]);
    rg_q('DELETE FROM rm_logins WHERE expires < ?', [time() - 7 * 86400]);
    return [$sent, $fail, $n];
}

// ---- "Email me a sign-in link": one link that opens everything tied to an address ----
// Sends nothing when the address has no My Rig sign-up and no record with an approved rigger.
function rm_send_signin($email) {
    $email = rg_norm_email($email);
    $sub = rg_sub_by_email($email);
    $recs = rg_records_by_email($email);
    if (!$sub && !$recs) return false;
    // every link for this email opens the same page, so one is enough
    $u = $sub ? rm_link($sub['token']) : rm_link($recs[0]['c']['token']);
    $name = $sub ? $sub['name'] : $recs[0]['c']['first'];
    $what = $recs ? 'your own rigs and what ' . ($recs[1] ?? null ? 'your riggers keep' : $recs[0]['r']['name'] . ' keeps') . ' for you' : 'your rigs and repack reminders';
    $text = "Hi $name,\r\n\r\nSomeone (hopefully you) asked to sign in to SkyManuals.com. This link opens $what:\r\n\r\n$u\r\n\r\n"
          . "It works once, within " . RM_LINK_HOURS . " hours. After you sign in, that device stays signed in for 24 hours; then ask for a fresh link at " . RM_SITE . "/myrig/\r\n\r\nDidn't ask for this? You can ignore it: nobody can sign in without this link.";
    $inner = '<p>Hi ' . rm_h($name) . ',</p><p>Someone (hopefully you) asked to sign in to SkyManuals.com. This link opens ' . rm_h($what) . '.</p>'
           . rm_button($u, 'Sign me in')
           . '<p style="font-size:13px;color:#555;">It works once, within ' . RM_LINK_HOURS . ' hours. After you sign in, that device stays signed in for 24 hours. Didn\'t ask for this? You can ignore it: nobody can sign in without this link.</p>';
    return rm_mail($email, 'Your SkyManuals.com sign-in link', $text, rm_html_wrap('Sign in to SkyManuals.com', $inner), $sub ? $sub['token'] : null);
}

// ---- One rig, more than one rigger ----
// The same physical rig is the same jumper (email) and the same container serial number on the data card.
// Reminders stay with the rigger the jumper has; only the jumper moves a rig ("I moved this rig"), which pauses that
// rigger's reminders for it. When another rigger logs a newer repack, the earlier rigger is told once (when, not who)
// and the jumper is asked whether the rig moved. Riggers see each other's pack log entries only if the jumper shares.

function rg_serial($g) {
    $c = rg_card($g);
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($c['container']['serial'] ?? '')));
}
function rg_rig_email($g) {
    $c = rg_row('SELECT email FROM rg_customers WHERE id = ?', [$g['customer_id']]);
    return $c ? rg_norm_email($c['email']) : '';
}
// Other riggers' records of the same rig (approved riggers only).
function rg_same_rigs($g) {
    $sn = rg_serial($g);
    $e = rg_rig_email($g);
    if ($sn === '' || $e === '') return [];
    // Only once this jumper has said yes to this rigger too: otherwise a rigger could probe other riggers' records
    // by typing someone's email and guessing serials.
    if (!(int)rg_q('SELECT consent FROM rg_customers WHERE id = ?', [$g['customer_id']])->fetchColumn()) return [];
    $out = [];
    foreach (rg_rows('SELECT g.* FROM rg_rigs g JOIN rg_customers c ON c.id = g.customer_id JOIN riggers r ON r.id = g.rigger_id
                      WHERE c.email = ? AND c.consent = 1 AND r.status = \'approved\' AND g.rigger_id != ? AND g.id != ?', [$e, $g['rigger_id'], $g['id']]) as $x)
        if (rg_serial($x) === $sn) $out[] = $x;
    return $out;
}
// The newer repack date another rigger logged for this rig, or ''.
function rg_newer_elsewhere($g) {
    if ($g['repack'] === '') return '';   // nothing logged here yet: nothing to pause or report
    $best = '';
    foreach (rg_same_rigs($g) as $x) if ($x['repack'] !== '' && $x['repack'] > $g['repack'] && $x['repack'] > $best) $best = $x['repack'];
    return $best;
}
// This rigger's reminders for the rig are paused only when the jumper moved it: ['moved', date], or null.
function rg_rig_paused($g) {
    return $g['moved_at'] !== '' ? ['moved', substr($g['moved_at'], 0, 10)] : null;
}
// The rigger record that reminds the jumper about this rig right now, or null.
function rg_reminding_copy($g) {
    $best = null;
    foreach (array_merge([$g], rg_same_rigs($g)) as $x) {
        if (rg_rig_paused($x)) continue;
        $c = rg_row('SELECT * FROM rg_customers WHERE id = ?', [$x['customer_id']]);
        if (rg_customer_on($c)) $best = $x;
    }
    return $best;
}
// Every rigger's pack log entries for this rig, newest first (only show with the jumper's OK).
function rg_shared_packs($g) {
    $ids = array_map(function ($x) { return (int)$x['id']; }, array_merge([$g], rg_same_rigs($g)));
    return rg_rows('SELECT * FROM rg_packs WHERE rig_id IN (' . implode(',', $ids) . ') ORDER BY day DESC, id DESC');
}
// Tell each rigger once when a rig they keep was repacked elsewhere, or the jumper moved it.
function rg_check_moves($email) {
    if ($email === '') return 0;
    $n = 0;
    foreach (rg_rows('SELECT g.* FROM rg_rigs g JOIN rg_customers c ON c.id = g.customer_id JOIN riggers r ON r.id = g.rigger_id
                      WHERE c.email = ? AND r.status = \'approved\'', [$email]) as $g) {
        $p = rg_rig_paused($g);
        if (!$p && ($nd = rg_newer_elsewhere($g)) !== '') $p = ['newer', $nd];
        $key = $p ? ($p[0] === 'moved' ? 'moved' : $p[1]) : '';
        if ($key === $g['told']) continue;
        rg_q('UPDATE rg_rigs SET told = ? WHERE id = ?', [$key, $g['id']]);
        if ($p && rg_send_moved_notice($g, $p)) $n++;
    }
    return $n;
}
function rg_send_moved_notice($g, $p) {
    $r = rg_rigger($g['rigger_id']);
    $c = rg_row('SELECT * FROM rg_customers WHERE id = ?', [$g['customer_id']]);
    if (!$r || !$c) return false;
    $who = trim($c['first'] . ' ' . $c['last']);
    $sn = trim((string)(rg_card($g)['container']['serial'] ?? ''));
    $what = $p[0] === 'moved'
        ? "$who told us their " . $g['label'] . ($sn ? " (container SN $sn)" : '') . ' is now packed by another rigger.'
        : "$who's " . $g['label'] . ($sn ? " (container SN $sn)" : '') . ' was repacked by another rigger on ' . $p[1] . '.';
    $more = $p[0] === 'moved'
        ? 'Your reminders to ' . $c['first'] . ' for this rig are paused. Your records stay as they are. If you pack it again, log the repack and your reminders pick up again.'
        : 'It may have been a cutaway or a jump trip. Your reminders to ' . $c['first'] . ' for this rig carry on as before; if they tell us they have moved the rig to another rigger, they pause and we let you know.';
    $url = RM_SITE . '/riggers/?v=c&id=' . (int)$c['id'];
    $text = 'Hi ' . rg_first_name($r) . ",\r\n\r\n$what\r\n\r\n$more\r\n\r\nCustomer page: $url\r\n\r\nSkyManuals.com rigger portal";
    $html = rm_html_wrap('A customer rig was repacked elsewhere', '<p>Hi ' . rm_h(rg_first_name($r)) . ',</p><p><b>' . rm_h($what) . '</b></p><p>' . rm_h($more) . '</p>' . rm_button($url, 'Open ' . $c['first'] . '\'s page'));
    return rm_mail($r['email'], 'Repacked elsewhere: ' . $who . ', ' . $g['label'], $text, $html);
}

// ---------- data card photos ----------
// Stored outside public_html next to the database, re-encoded as JPEG (which drops GPS and other photo metadata),
// and only ever served through /myrig/ or /riggers/ after checking who is asking.
const RG_PHOTO_MAX = 6;                 // per rig
const RG_PHOTO_BYTES = 15 * 1024 * 1024;
function rg_photo_dir() {
    $d = __DIR__ . '/data/cards';
    if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d;
}
function rg_photos($rg_rig_id, $rig_id = 0) {
    return rg_rows('SELECT * FROM rg_photos WHERE (rg_rig_id = ? AND ? > 0) OR (rig_id = ? AND ? > 0) ORDER BY id', [(int)$rg_rig_id, (int)$rg_rig_id, (int)$rig_id, (int)$rig_id]);
}
function rg_photo($id) { return rg_row('SELECT * FROM rg_photos WHERE id = ?', [(int)$id]); }
// Save an uploaded photo. Returns '' when saved, or what went wrong.
function rg_photo_add($f, $rg_rig_id, $rig_id, $who, $name) {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return 'Please choose a photo first.';
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > RG_PHOTO_BYTES) return 'That photo is too big. Please try a smaller one.';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The upload did not come through. Please try again.';
    if (count(rg_photos($rg_rig_id, $rig_id)) >= RG_PHOTO_MAX) return 'This rig already has ' . RG_PHOTO_MAX . ' photos. Remove one first.';
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp', IMAGETYPE_GIF => 'imagecreatefromgif'];
    if (!$info || !isset($types[$info[2]]) || !function_exists($types[$info[2]])) return 'Please upload a JPEG, PNG or WebP photo. (On an iPhone, choose "Most Compatible" or take the photo from this page.)';
    if ($info[0] * $info[1] > 40000000) return 'That photo is too big. Please try a smaller one.';
    $im = @call_user_func($types[$info[2]], $f['tmp_name']);
    if (!$im) return 'We could not read that photo. Please try another.';
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {   // stand phone photos the right way up
        $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
        if ($o === 3) $im = imagerotate($im, 180, 0); elseif ($o === 6) $im = imagerotate($im, -90, 0); elseif ($o === 8) $im = imagerotate($im, 90, 0);
    }
    $w = imagesx($im); $h = imagesy($im); $k = min(1, 2000 / max($w, $h));
    $out = imagecreatetruecolor(max(1, (int)round($w * $k)), max(1, (int)round($h * $k)));
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
    $file = bin2hex(random_bytes(16)) . '.jpg';
    $ok = imagejpeg($out, rg_photo_dir() . '/' . $file, 85);
    imagedestroy($im); imagedestroy($out);
    if (!$ok) return 'We could not save that photo just now. Please try again later.';
    rg_q('INSERT INTO rg_photos (rg_rig_id, rig_id, file, by_who, by_name, created) VALUES (?,?,?,?,?,?)', [(int)$rg_rig_id, (int)$rig_id, $file, $who, rg_text($name, 60), gmdate('c')]);
    return '';
}
function rg_photo_del($ph) {
    if (!$ph) return;
    if (preg_match('/^[0-9a-f]{32}\.jpg$/', $ph['file'])) @unlink(rg_photo_dir() . '/' . $ph['file']);
    rg_q('DELETE FROM rg_photos WHERE id = ?', [$ph['id']]);
}
// A rig record goes away: photos the other side still holds stay with them; the rest are deleted.
// Remove a person's rigs with their data card photos, and anything that could later be read through a reused number.
function rm_delete_rigs($sub_id) {
    foreach (rm_rigs($sub_id) as $r) rg_photos_drop(0, (int)$r['id']);
    rm_db()->prepare('DELETE FROM rigs WHERE sub_id = ?')->execute([$sub_id]);
}
function rm_forget_sub($s) {   // the account itself is going: end its sign-ins too
    rm_db()->prepare('DELETE FROM rm_sessions WHERE token = ?')->execute([$s['token']]);
    rm_db()->prepare('DELETE FROM rm_logins WHERE token = ?')->execute([$s['token']]);
}
function rg_photos_drop($rg_rig_id, $rig_id = 0) {
    foreach (rg_photos($rg_rig_id, $rig_id) as $ph) {
        if ($rg_rig_id && (int)$ph['rg_rig_id'] === (int)$rg_rig_id && $ph['rig_id'] > 0 && (int)$ph['rig_id'] !== (int)$rig_id) rg_q('UPDATE rg_photos SET rg_rig_id = 0 WHERE id = ?', [$ph['id']]);
        elseif ($rig_id && (int)$ph['rig_id'] === (int)$rig_id && $ph['rg_rig_id'] > 0 && (int)$ph['rg_rig_id'] !== (int)$rg_rig_id) rg_q('UPDATE rg_photos SET rig_id = 0 WHERE id = ?', [$ph['id']]);
        else rg_photo_del($ph);
    }
}
function rg_photo_send($ph) {
    $path = rg_photo_dir() . '/' . $ph['file'];
    if (!preg_match('/^[0-9a-f]{32}\.jpg$/', $ph['file']) || !is_file($path)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');   // not left in a shared computer's cache after signing out
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="data-card-' . (int)$ph['id'] . '.jpg"');
    readfile($path);
    exit;
}
// The thumbnails, each opening full size in a new tab; $del($ph) returns a remove form or ''.
function rg_photo_grid($photos, $url, $del) {
    if (!$photos) return '';
    $h = '<div class="rg-photos">';
    foreach ($photos as $ph) {
        $u = rm_h($url((int)$ph['id']));
        $h .= '<div class="rg-photo"><a href="' . $u . '" target="_blank" rel="noopener"><img src="' . $u . '" alt="Data card photo" loading="lazy"></a>'
            . '<span class="meta">' . rm_h(($ph['by_who'] === 'rigger' ? 'Rigger' : 'Jumper') . ', ' . substr($ph['created'], 0, 10)) . '</span>' . $del($ph) . '</div>';
    }
    return $h . '</div>';
}

// ---------- who is signed in (jumper pages, and My Rig on the homepage) ----------
// One page per person. The token behind a sign-in can be their own My Rig one or one from a rigger's record:
// either way the email behind it joins their own rigs and every approved rigger's records.
function person_from($t) {
    if ($t === '') return null;
    $s = rm_get_by_token($t);
    if ($s) return ['s' => $s, 'via' => null, 'email' => rg_norm_email($s['email'])];
    $c = rg_customer_by_token($t);
    $r = $c ? rg_rigger($c['rigger_id']) : null;
    if (!$c || !$r || $r['status'] !== 'approved') return null;
    // Only an address that said yes to this rigger joins the person's own account and other riggers' records.
    // Before that, the link shows just this one record.
    $e = $c['consent'] == 1 ? rg_norm_email($c['email']) : '';
    return ['s' => $e !== '' ? rg_sub_by_email($e) : null, 'via' => $c, 'email' => $e];
}
function person_recs($p) {
    if ($p['email'] !== '') return rg_records_by_email($p['email']);
    $c = $p['via'];
    return [['c' => $c, 'r' => rg_rigger($c['rigger_id']), 'rigs' => rg_rigs_of($c['id'])]];
}
