<?php
// SkyManuals.com demo team briefings: one link for the whole team (location, winds, schedule, contacts,
// ground crew, jumpers, paperwork). No accounts: the organizer gets a secret edit link; the team link is
// unguessable and read-only. Files (PDF, JPG, PNG) live outside the web root in data/team-files/.
// Briefings are deleted 60 days after the jump date.
require_once __DIR__ . '/lib.php';

const TB_MAX_FILES = 12;
const TB_MAX_FILE_MB = 10;
const TB_KEEP_DAYS = 60;
const TB_MAX_TOTAL_MB = 3000;   // all briefing files together

function tb_db() {
    static $done = false;
    $db = rm_db();
    if ($done) return $db;
    $db->exec('CREATE TABLE IF NOT EXISTS team_briefs (
        id TEXT PRIMARY KEY, edit_hash TEXT NOT NULL, data TEXT NOT NULL DEFAULT \'{}\', day TEXT NOT NULL DEFAULT \'\',
        email TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL, updated TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS team_files (
        id TEXT PRIMARY KEY, brief_id TEXT NOT NULL, name TEXT NOT NULL, kind TEXT NOT NULL, size INTEGER NOT NULL, created TEXT NOT NULL)');
    // Travel: each jumper adds their own arrival, hotel and departure from the team link. key_hash lets the person
    // who added a line change it later (a cookie on their device); the organizer can change any line.
    $db->exec("CREATE TABLE IF NOT EXISTS team_travel (id INTEGER PRIMARY KEY, brief_id TEXT NOT NULL, name TEXT NOT NULL,
        arrive TEXT NOT NULL DEFAULT '', arrive_how TEXT NOT NULL DEFAULT '', hotel TEXT NOT NULL DEFAULT '', depart TEXT NOT NULL DEFAULT '',
        depart_how TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', notes TEXT NOT NULL DEFAULT '', key_hash TEXT NOT NULL,
        created TEXT NOT NULL, updated TEXT NOT NULL)");
    $db->exec('CREATE INDEX IF NOT EXISTS team_travel_brief ON team_travel (brief_id)');
    $done = true;
    return $db;
}
function tb_q($sql, $a = []) { $st = tb_db()->prepare($sql); $st->execute($a); return $st; }

function tb_dir() {
    $d = __DIR__ . '/data/team-files';
    if (!is_dir($d)) mkdir($d, 0700, true);
    return $d;
}

function tb_hash($k) { return hash('sha256', 'sm-tb|' . $k); }

function tb_get($id) {
    if (!is_string($id) || !preg_match('/^[a-z0-9]{14}$/', $id)) return null;
    $r = tb_q('SELECT * FROM team_briefs WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    $r['d'] = json_decode($r['data'], true) ?: [];
    return $r;
}
function tb_can_edit($b, $k) { return $b && is_string($k) && preg_match('/^[a-f0-9]{40}$/', $k) && hash_equals($b['edit_hash'], tb_hash($k)); }

function tb_new_id() {
    $a = 'abcdefghjkmnpqrstuvwxyz23456789';
    do { $id = ''; for ($i = 0; $i < 14; $i++) $id .= $a[random_int(0, strlen($a) - 1)]; } while (tb_get($id));
    return $id;
}

function tb_create($data, $email) {
    $id = tb_new_id(); $k = bin2hex(random_bytes(20)); $now = gmdate('c');
    tb_q('INSERT INTO team_briefs (id, edit_hash, data, day, email, created, updated) VALUES (?,?,?,?,?,?,?)',
         [$id, tb_hash($k), json_encode($data), $data['date'] ?? '', $email, $now, $now]);
    return [$id, $k];
}

function tb_save($id, $data) {
    tb_q('UPDATE team_briefs SET data = ?, day = ?, updated = ? WHERE id = ?', [json_encode($data), $data['date'] ?? '', gmdate('c'), $id]);
}

// ---------- cleaning what the organizer types ----------
function tb_line($s, $max) { return mb_substr(trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], '', (string)$s))), 0, $max); }
function tb_text($s, $max) {
    $s = str_replace(["\r\n", "\r", '<', '>'], ["\n", "\n", '', ''], (string)$s);
    return mb_substr(trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $s))), 0, $max);
}
function tb_url($s) {
    $s = trim((string)$s);
    if ($s === '') return '';
    if (!preg_match('#^https?://#i', $s)) $s = 'https://' . $s;
    return (strlen($s) <= 500 && filter_var($s, FILTER_VALIDATE_URL) && preg_match('#^https?://[^\s"<>]+$#i', $s)) ? $s : '';
}
function tb_phone($s) { return mb_substr(trim(preg_replace('/[^0-9+()\-. xext]/i', '', (string)$s)), 0, 30); }
function tb_tel($s) { return preg_replace('/[^0-9+]/', '', $s); }

// The demo planner's share query (lat, lng, name, tot, jump settings, outs). Kept as text for its link.
function tb_plan($s) {
    $s = ltrim(trim((string)$s), '?');
    if ($s === '' || strlen($s) > 3000 || !preg_match('/^[A-Za-z0-9%&=._~+,;:\-]*$/', $s)) return '';
    parse_str($s, $q);
    return (isset($q['lat'], $q['lng']) && is_numeric($q['lat']) && is_numeric($q['lng'])) ? $s : '';
}
function tb_plan_parts($s) { parse_str($s, $q); return $q; }

// The plan drives the jump's date, TOT, exit altitude and (until the organizer names it) the landing area,
// so the planner and the briefing never disagree.
function tb_apply_plan($d, $plan) {
    $old = $d['plan'] ?? '' ? tb_plan_parts($d['plan']) : [];
    $d['plan'] = $plan;
    if ($plan === '') return $d;
    $pq = tb_plan_parts($plan);
    if (preg_match('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d)$/', $pq['tot'] ?? '', $m)) { $d['date'] = $m[1]; $d['tot'] = $m[2]; }
    $d['exit'] = isset($pq['exit']) && (int)$pq['exit'] > 0 ? min(30000, (int)$pq['exit']) : 5000;
    $name = tb_line($pq['name'] ?? '', 120);
    if ($name !== '' && (($d['place'] ?? '') === '' || ($d['place'] ?? '') === tb_line($old['name'] ?? '', 120))) $d['place'] = $name;
    return $d;
}

function tb_clean($in) {
    $d = [];
    foreach (['title' => 80, 'place' => 120, 'meet_place' => 160, 'aircraft' => 80, 'pilot' => 80, 'radio' => 40, 'organizer' => 80] as $k => $m) $d[$k] = tb_line($in[$k] ?? '', $m);
    foreach (['schedule' => 2000, 'jumpers' => 2000, 'lz' => 2000, 'notes' => 3000] as $k => $m) $d[$k] = tb_text($in[$k] ?? '', $m);
    // A real jump date: up to a year back, two years ahead (so nothing can be parked here forever).
    $dt = (string)($in['date'] ?? '');
    $d['date'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) && $dt >= gmdate('Y-m-d', time() - 366 * 86400) && $dt <= gmdate('Y-m-d', time() + 731 * 86400) ? $dt : '';
    foreach (['tot', 'meet_time'] as $k) $d[$k] = preg_match('/^\d{2}:\d{2}$/', (string)($in[$k] ?? '')) ? $in[$k] : '';
    $d['exit'] = (int)($in['exit'] ?? 0) > 0 ? min(30000, (int)$in['exit']) : '';
    $d['plan'] = tb_plan($in['plan'] ?? '');
    $d['contacts'] = [];
    foreach ((array)($in['contacts'] ?? []) as $c) {
        $row = ['role' => tb_line($c['role'] ?? '', 40), 'name' => tb_line($c['name'] ?? '', 60), 'phone' => tb_phone($c['phone'] ?? ''), 'note' => tb_line($c['note'] ?? '', 120)];
        if ($row['name'] !== '' || $row['phone'] !== '') $d['contacts'][] = $row;
        if (count($d['contacts']) >= 16) break;
    }
    $d['links'] = [];
    foreach ((array)($in['links'] ?? []) as $l) {
        $u = tb_url($l['url'] ?? '');
        if ($u !== '') $d['links'][] = ['label' => tb_line($l['label'] ?? '', 80) ?: parse_url($u, PHP_URL_HOST), 'url' => $u];
        if (count($d['links']) >= 12) break;
    }
    return $d;
}

// ---------- files ----------
function tb_files($id) { return tb_q('SELECT * FROM team_files WHERE brief_id = ? ORDER BY created', [$id])->fetchAll(PDO::FETCH_ASSOC); }

// Save one upload. Returns '' on success or an error message.
function tb_add_file($id, $f) {
    if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) return ($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE ? 'That file is too big (' . TB_MAX_FILE_MB . ' MB at most).' : 'The upload did not work. Please try again.';
    if ($f['size'] > TB_MAX_FILE_MB * 1048576) return 'That file is too big (' . TB_MAX_FILE_MB . ' MB at most).';
    if (count(tb_files($id)) >= TB_MAX_FILES) return 'That is the most files one briefing can hold. Remove one first.';
    // Site-wide limits, so the briefing files can't be used as free file hosting or fill the server's disk.
    if ((int)tb_q('SELECT COALESCE(SUM(size), 0) FROM team_files')->fetchColumn() > TB_MAX_TOTAL_MB * 1048576) return 'Briefing file storage is full right now. Please share the file another way.';
    if (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 40, 86400, 'tbup')) return 'That is the most files we can take from here today. Please try again tomorrow.';
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8);
    if (strncmp($head, '%PDF-', 5) === 0) $kind = 'pdf';
    elseif (strncmp($head, "\xFF\xD8\xFF", 3) === 0) $kind = 'jpg';
    elseif (strncmp($head, "\x89PNG\r\n\x1a\n", 8) === 0) $kind = 'png';
    else return 'Only PDF, JPG and PNG files can be added.';
    $name = tb_line(preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', basename((string)$f['name'])), 80) ?: 'Document';
    $fid = bin2hex(random_bytes(10));
    if (!move_uploaded_file($f['tmp_name'], tb_dir() . '/' . $fid)) return 'The upload did not work. Please try again.';
    if ($kind !== 'pdf' && !tb_strip_photo(tb_dir() . '/' . $fid, $kind)) { @unlink(tb_dir() . '/' . $fid); return 'That photo could not be read. Please save it again as a JPG or PNG.'; }
    tb_q('INSERT INTO team_files (id, brief_id, name, kind, size, created) VALUES (?,?,?,?,?,?)', [$fid, $id, $name, $kind, (int)filesize(tb_dir() . '/' . $fid), gmdate('c')]);
    return '';
}
// Save photos again so their GPS position and other camera data are not shared with the team.
function tb_strip_photo($path, $kind) {
    if (!function_exists('imagecreatefromjpeg')) return true;   // no image library on this server: keep the file as sent
    $sz = @getimagesize($path);
    if (!$sz || $sz[0] * $sz[1] > 40000000) return false;   // not a real image, or too big to open safely
    $im = $kind === 'jpg' ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
    if (!$im) return false;
    if ($kind === 'jpg' && function_exists('exif_read_data')) {   // keep phone photos the right way up
        $o = (int)(@exif_read_data($path)['Orientation'] ?? 1);
        if ($o === 3) $im = imagerotate($im, 180, 0); elseif ($o === 6) $im = imagerotate($im, -90, 0); elseif ($o === 8) $im = imagerotate($im, 90, 0);
    }
    if ($kind === 'png') { imagesavealpha($im, true); $ok = imagepng($im, $path . '.tmp', 6); } else $ok = imagejpeg($im, $path . '.tmp', 88);
    imagedestroy($im);
    if ($ok) { rename($path . '.tmp', $path); clearstatcache(); } else @unlink($path . '.tmp');
    return (bool)$ok;
}
function tb_del_file($id, $fid) {
    $r = tb_q('SELECT id FROM team_files WHERE id = ? AND brief_id = ?', [$fid, $id])->fetchColumn();
    if ($r && preg_match('/^[a-f0-9]{20}$/', $r)) { @unlink(tb_dir() . '/' . $r); tb_q('DELETE FROM team_files WHERE id = ?', [$r]); }
}
function tb_delete($id) {
    foreach (tb_files($id) as $f) tb_del_file($id, $f['id']);
    tb_q('DELETE FROM team_briefs WHERE id = ?', [$id]);
    tb_q('DELETE FROM team_travel WHERE brief_id = ?', [$id]);
}

// ---- Travel itinerary ----
const TT_MAX = 60;   // lines on one briefing
function tt_dt($s) { $s = trim((string)$s); return preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $s) && strtotime($s) ? $s : ''; }
function tt_clean($in) {
    return ['name' => tb_line($in['tname'] ?? '', 60), 'arrive' => tt_dt($in['arrive'] ?? ''), 'arrive_how' => tb_line($in['arrive_how'] ?? '', 80),
            'hotel' => tb_line($in['hotel'] ?? '', 120), 'depart' => tt_dt($in['depart'] ?? ''), 'depart_how' => tb_line($in['depart_how'] ?? '', 80),
            'phone' => tb_phone($in['tphone'] ?? ''), 'notes' => tb_line($in['tnotes'] ?? '', 200)];
}
function tt_list($bid) { return tb_q("SELECT * FROM team_travel WHERE brief_id = ? ORDER BY CASE WHEN arrive = '' THEN 1 ELSE 0 END, arrive, id", [$bid])->fetchAll(PDO::FETCH_ASSOC); }
function tt_get($bid, $id) { return tb_q('SELECT * FROM team_travel WHERE id = ? AND brief_id = ?', [(int)$id, $bid])->fetch(PDO::FETCH_ASSOC) ?: null; }
// the device that added a line holds its key in a cookie
function tt_cookie($id) { return 'smtt' . (int)$id; }
function tt_mine($t) { $c = $_COOKIE[tt_cookie($t['id'])] ?? ''; return is_string($c) && preg_match('/^[a-f0-9]{32}$/', $c) && hash_equals($t['key_hash'], tb_hash($c)); }
function tt_add($bid, $f) {
    if ((int)tb_q('SELECT COUNT(*) FROM team_travel WHERE brief_id = ?', [$bid])->fetchColumn() >= TT_MAX) return 0;
    $k = bin2hex(random_bytes(16)); $now = gmdate('c');
    tb_q('INSERT INTO team_travel (brief_id, name, arrive, arrive_how, hotel, depart, depart_how, phone, notes, key_hash, created, updated) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
         [$bid, $f['name'], $f['arrive'], $f['arrive_how'], $f['hotel'], $f['depart'], $f['depart_how'], $f['phone'], $f['notes'], tb_hash($k), $now, $now]);
    $id = (int)tb_db()->lastInsertId();
    setcookie(tt_cookie($id), $k, ['expires' => time() + 120 * 86400, 'path' => '/winds/demo/team/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[tt_cookie($id)] = $k;
    return $id;
}
function tt_update($t, $f) {
    tb_q('UPDATE team_travel SET name = ?, arrive = ?, arrive_how = ?, hotel = ?, depart = ?, depart_how = ?, phone = ?, notes = ?, updated = ? WHERE id = ?',
         [$f['name'], $f['arrive'], $f['arrive_how'], $f['hotel'], $f['depart'], $f['depart_how'], $f['phone'], $f['notes'], gmdate('c'), $t['id']]);
}
function tt_delete($t) { tb_q('DELETE FROM team_travel WHERE id = ?', [$t['id']]); }
// A flight number (AA 1234, WN123) links to its live status
function tt_flight($how) { return preg_match('/\b([A-Z][A-Z0-9]|[A-Z0-9][A-Z])\s?(\d{1,4})\b/', strtoupper($how), $m) ? $m[1] . $m[2] : ''; }

// Daily: remove briefings 60 days after their jump date (or 60 days after the last change when undated).
function tb_cleanup() {
    $cut = gmdate('Y-m-d', time() - TB_KEEP_DAYS * 86400);
    // Briefings saved to an account (owner_sub) stay in My demo jumps; account.php removes their files after the jump.
    $owned = in_array('owner_sub', array_column(tb_db()->query('PRAGMA table_info(team_briefs)')->fetchAll(PDO::FETCH_ASSOC), 'name'), true) ? ' AND owner_sub = 0' : '';
    $old = tb_q("SELECT id FROM team_briefs WHERE ((day != '' AND day < ?) OR (day = '' AND updated < ?))" . $owned, [$cut, gmdate('c', time() - TB_KEEP_DAYS * 86400)])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($old as $id) tb_delete($id);
    // travel (hotels, phones, flights) goes 30 days after the jump, even on briefings kept in My demo jumps
    tb_q("DELETE FROM team_travel WHERE brief_id IN (SELECT id FROM team_briefs WHERE day != '' AND day < ?)", [gmdate('Y-m-d', time() - 30 * 86400)]);
    return count($old);
}

function tb_send_links($email, $id, $k, $title) {
    if (!rm_rate_ok($email, 3, 86400, 'tbmail')) return false;   // at most 3 of these to one address a day
    $view = RM_SITE . '/winds/demo/team/?b=' . $id;
    $edit = $view . '&k=' . $k;
    $text = "Your team briefing \"$title\" is ready.\r\n\r\nSend this link to your team (they can see it, not change it):\r\n$view\r\n\r\n"
          . "Your private edit link (keep it to yourself):\r\n$edit\r\n\r\nBriefings are deleted " . TB_KEEP_DAYS . " days after the jump date." . rm_ideas_text();
    $html = rm_html_wrap('Your team briefing is ready',
        '<p>Your team briefing <b>' . rm_h($title) . '</b> is ready.</p><p><b>Send this link to your team</b> (they can see it, not change it):<br><a href="' . rm_h($view) . '">' . rm_h($view) . '</a></p>'
        . rm_button($edit, 'Edit the briefing') . '<p style="font-size:13px;color:#555;">The edit button is your private link: keep it to yourself. Briefings are deleted ' . TB_KEEP_DAYS . ' days after the jump date.</p>' . rm_ideas_html());
    return rm_mail($email, 'Team briefing: ' . $title, $text, $html);
}
