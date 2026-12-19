<?php
// Pinned items at the top of the homepage "Recently Updated" box, set from admin for a while (until a date).
// Saved in the database and written to /_inc/pinned.html in the site's web root, which the homepage pulls in with a
// server-side include: a pin shows the moment it is saved, with no rebuild or deploy. Expired pins drop off when admin
// is opened and on the daily reminders run (cron.php).
require_once __DIR__ . '/lib.php';

function pn_db() {
    $db = rm_db();
    $db->exec("CREATE TABLE IF NOT EXISTS pins (id INTEGER PRIMARY KEY, created TEXT NOT NULL, text TEXT NOT NULL,
        url TEXT NOT NULL DEFAULT '', until TEXT NOT NULL, sort INTEGER NOT NULL DEFAULT 0)");
    // ukey: set when the pin was made from a "Recently Updated" entry, so the homepage hides that entry's own row.
    $cols = array_column($db->query('PRAGMA table_info(pins)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('ukey', $cols, true)) $db->exec("ALTER TABLE pins ADD COLUMN ukey TEXT NOT NULL DEFAULT ''");
    return $db;
}

// The web root this copy of the code serves: the live site, or the dev copy.
function pn_file() {
    $root = RM_SITE === 'https://www.skymanuals.com' ? '/home/skymanuals/public_html' : '/home/skymanuals/public_html/dev.skymanuals.com';
    return $root . '/_inc/pinned.html';
}

function pn_today() { return (new DateTime('now', new DateTimeZone('America/Phoenix')))->format('Y-m-d'); }

function pn_list($active_only = false) {
    $sql = 'SELECT * FROM pins' . ($active_only ? ' WHERE until >= ?' : '') . ' ORDER BY sort, created DESC';
    $st = pn_db()->prepare($sql); $st->execute($active_only ? [pn_today()] : []);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function pn_link_ok($u) {
    $u = trim((string)$u);
    return preg_match('#^(/[A-Za-z0-9/_.\-\#?=&%]{0,200}|https://[^\s"<>]{1,300})$#', $u) ? $u : '';
}

// Text may hold its own links written [words](/path), like src/updates.json; otherwise the whole text links to url.
function pn_html($p) {
    $t = $p['text'];
    if (preg_match('/\[([^\]]+)\]\((\/[^)\s]*|https:\/\/[^)\s]+)\)/', $t)) {
        $out = ''; $last = 0;
        preg_match_all('/\[([^\]]+)\]\((\/[^)\s]*|https:\/\/[^)\s]+)\)/', $t, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($m as $x) {
            $out .= rm_h(substr($t, $last, $x[0][1] - $last));
            $u = pn_link_ok($x[2][0]);
            $out .= $u !== '' ? '<a href="' . rm_h($u) . '">' . rm_h($x[1][0]) . '</a>' : rm_h($x[1][0]);
            $last = $x[0][1] + strlen($x[0][0]);
        }
        return $out . rm_h(substr($t, $last));
    }
    return $p['url'] !== '' ? '<a href="' . rm_h($p['url']) . '">' . rm_h($t) . '</a>' : rm_h($t);
}

// Rewrite the include. An empty file when nothing is pinned, so the box looks exactly as before.
function pn_write() {
    $h = '';
    foreach (pn_list(true) as $p) {
        $k = preg_match('/^[a-f0-9]{12}$/', (string)$p['ukey']) ? ' data-k="' . $p['ukey'] . '"' : '';
        $h .= '<li class="pin"' . $k . '><span class="d">Pinned:</span> ' . pn_html($p) . "</li>\n";
    }
    $f = pn_file();
    if (!is_dir(dirname($f))) return false;
    $tmp = $f . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $h) === false) return false;
    @chmod($tmp, 0644);
    return @rename($tmp, $f);
}

function pn_save($id, $text, $url, $until, $ukey = '') {
    $text = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\P{C}]/u', ' ', (string)$text)));   // the owner's own words: escaped when shown
    if ($text === '') return 'Add the text to pin.';
    if (mb_strlen($text) > 400) return 'Please keep a pin under 400 characters.';
    $d = DateTime::createFromFormat('Y-m-d', (string)$until);
    if (!$d || $d->format('Y-m-d') !== $until) return 'Pick a date to pin it until.';
    $url = pn_link_ok($url);
    $ukey = preg_match('/^[a-f0-9]{12}$/', (string)$ukey) ? $ukey : '';
    $db = pn_db();
    if ($id) $db->prepare('UPDATE pins SET text = ?, url = ?, until = ? WHERE id = ?')->execute([$text, $url, $until, (int)$id]);
    else $db->prepare('INSERT INTO pins (created, text, url, until, ukey) VALUES (?, ?, ?, ?, ?)')->execute([gmdate('c'), $text, $url, $until, $ukey]);
    pn_write();
    return '';
}

function pn_delete($id) {
    pn_db()->prepare('DELETE FROM pins WHERE id = ?')->execute([(int)$id]);
    pn_write();
}
