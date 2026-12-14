<?php
// "My gear" in /myrig/: the jumper's own inventory of mains, reserves, AADs, containers and other gear, which rig each
// piece is in right now, a jump count on each, and a history of every change (swaps between rigs, jumps logged, counts
// corrected, retired). Kept for the jumper only: riggers never see it and nothing syncs to them.
// Lives next to lib.php OUTSIDE public_html and uses the same database.
require_once __DIR__ . '/lib.php';

const GL_KINDS = ['main' => 'Main canopy', 'reserve' => 'Reserve canopy', 'aad' => 'AAD', 'container' => 'Container', 'other' => 'Other'];
const GL_ONE_PER_RIG = ['main', 'reserve', 'aad', 'container'];   // a rig holds one of each: putting a new one in moves the old one out
const GL_COUNTS = ['main', 'aad', 'container'];                    // logging jumps on a rig adds them to these (a reserve rides only when used)
const GL_MAX_ITEMS = 60;
const GL_MAX_JUMPS_AT_ONCE = 200;

function gl_db() {
    static $done = false;
    $db = rm_db();
    if ($done) return $db;
    $db->exec("CREATE TABLE IF NOT EXISTS gl_items (id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, kind TEXT NOT NULL, name TEXT NOT NULL,
        serial TEXT NOT NULL DEFAULT '', dom TEXT NOT NULL DEFAULT '', jumps INTEGER NOT NULL DEFAULT 0, rig_id INTEGER NOT NULL DEFAULT 0,
        notes TEXT NOT NULL DEFAULT '', retired INTEGER NOT NULL DEFAULT 0, created TEXT NOT NULL, updated TEXT)");
    $db->exec('CREATE INDEX IF NOT EXISTS gl_items_sub ON gl_items (sub_id)');
    // one line per change. delta = jumps added (0 for other changes); jumps = the item's count after the change
    $db->exec("CREATE TABLE IF NOT EXISTS gl_log (id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, item_id INTEGER NOT NULL, rig_id INTEGER NOT NULL DEFAULT 0,
        what TEXT NOT NULL, delta INTEGER NOT NULL DEFAULT 0, jumps INTEGER NOT NULL DEFAULT 0, day TEXT NOT NULL, created TEXT NOT NULL)");
    $db->exec('CREATE INDEX IF NOT EXISTS gl_log_sub ON gl_log (sub_id, item_id)');
    $done = true;
    return $db;
}
function gl_q($sql, $args = []) { $st = gl_db()->prepare($sql); $st->execute($args); return $st; }
function gl_all($sql, $args = []) { return gl_q($sql, $args)->fetchAll(PDO::FETCH_ASSOC); }

function gl_items($sub_id, $retired = false) {
    return gl_all('SELECT * FROM gl_items WHERE sub_id = ? AND retired = ? ORDER BY CASE kind WHEN \'main\' THEN 1 WHEN \'container\' THEN 2 WHEN \'reserve\' THEN 3 WHEN \'aad\' THEN 4 ELSE 5 END, name', [(int)$sub_id, $retired ? 1 : 0]);
}
function gl_item($sub_id, $id) {
    return gl_q('SELECT * FROM gl_items WHERE id = ? AND sub_id = ?', [(int)$id, (int)$sub_id])->fetch(PDO::FETCH_ASSOC) ?: null;
}
function gl_in_rig($sub_id, $rig_id) {
    return array_values(array_filter(gl_items($sub_id), function ($i) use ($rig_id) { return (int)$i['rig_id'] === (int)$rig_id; }));
}
function gl_rig_label($sub_id, $rig_id) {
    if (!$rig_id) return 'spare';
    $l = gl_q('SELECT label FROM rigs WHERE id = ? AND sub_id = ?', [(int)$rig_id, (int)$sub_id])->fetchColumn();
    return $l !== false ? $l : 'a rig since removed';
}
function gl_log($sub_id, $item, $what, $delta = 0, $day = '') {
    gl_q('INSERT INTO gl_log (sub_id, item_id, rig_id, what, delta, jumps, day, created) VALUES (?,?,?,?,?,?,?,?)',
         [(int)$sub_id, (int)$item['id'], (int)$item['rig_id'], $what, (int)$delta, (int)$item['jumps'], $day ?: gmdate('Y-m-d'), gmdate('c')]);
}
function gl_history($sub_id, $item_id = 0, $limit = 40) {
    if ($item_id) return gl_all('SELECT * FROM gl_log WHERE sub_id = ? AND item_id = ? ORDER BY day DESC, id DESC LIMIT ' . (int)$limit, [(int)$sub_id, (int)$item_id]);
    return gl_all('SELECT l.*, i.name, i.kind FROM gl_log l JOIN gl_items i ON i.id = l.item_id WHERE l.sub_id = ? ORDER BY l.day DESC, l.id DESC LIMIT ' . (int)$limit, [(int)$sub_id]);
}
function gl_own_rig($sub_id, $rig_id) {
    return !$rig_id || gl_q('SELECT id FROM rigs WHERE id = ? AND sub_id = ?', [(int)$rig_id, (int)$sub_id])->fetchColumn() !== false;
}
function gl_date($d) { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) && $d <= gmdate('Y-m-d', strtotime('+1 day')) ? $d : ''; }

// Put an item in a rig (or 0 = spare). Whatever of the same kind was in that rig comes out to spare, and both are logged.
function gl_move($sub_id, $id, $rig_id, $day = '') {
    $i = gl_item($sub_id, $id);
    if (!$i || $i['retired'] || !gl_own_rig($sub_id, $rig_id) || (int)$i['rig_id'] === (int)$rig_id) return false;
    $now = gmdate('c');
    if ($rig_id && in_array($i['kind'], GL_ONE_PER_RIG, true)) {
        foreach (gl_in_rig($sub_id, $rig_id) as $o) if ($o['kind'] === $i['kind'] && (int)$o['id'] !== (int)$i['id']) {
            $from = gl_rig_label($sub_id, $rig_id);
            gl_q('UPDATE gl_items SET rig_id = 0, updated = ? WHERE id = ?', [$now, $o['id']]); $o['rig_id'] = 0;
            gl_log($sub_id, $o, 'Taken out of ' . $from . ' (swapped for ' . $i['name'] . ')', 0, $day);
        }
    }
    $from = gl_rig_label($sub_id, $i['rig_id']); $to = gl_rig_label($sub_id, $rig_id);
    gl_q('UPDATE gl_items SET rig_id = ?, updated = ? WHERE id = ?', [(int)$rig_id, $now, $i['id']]); $i['rig_id'] = (int)$rig_id;
    gl_log($sub_id, $i, $rig_id ? 'Put in ' . $to . ($from !== 'spare' ? ' (from ' . $from . ')' : '') : 'Taken out of ' . $from . ' (now spare)', 0, $day);
    return true;
}

function gl_add($sub_id, $f) {
    if ((int)gl_q('SELECT COUNT(*) FROM gl_items WHERE sub_id = ?', [(int)$sub_id])->fetchColumn() >= GL_MAX_ITEMS) return 0;
    $now = gmdate('c');
    gl_q('INSERT INTO gl_items (sub_id, kind, name, serial, dom, jumps, rig_id, notes, created) VALUES (?,?,?,?,?,?,0,?,?)',
         [(int)$sub_id, $f['kind'], $f['name'], $f['serial'], $f['dom'], (int)$f['jumps'], $f['notes'], $now]);
    $i = gl_item($sub_id, (int)gl_db()->lastInsertId());
    gl_log($sub_id, $i, 'Added to my gear' . ($f['jumps'] ? ' with ' . (int)$f['jumps'] . ' jumps' : ''));
    if ($f['rig_id']) gl_move($sub_id, $i['id'], $f['rig_id']);
    return (int)$i['id'];
}

// Jumps made on a rig: each main, AAD and container in it gets them. Returns the items counted.
function gl_jumps($sub_id, $rig_id, $n, $day, $note = '') {
    $n = (int)$n;
    if ($n < 1 || $n > GL_MAX_JUMPS_AT_ONCE || !$rig_id || !gl_own_rig($sub_id, $rig_id)) return [];
    $done = [];
    foreach (gl_in_rig($sub_id, $rig_id) as $i) {
        if (!in_array($i['kind'], GL_COUNTS, true)) continue;
        gl_q('UPDATE gl_items SET jumps = jumps + ?, updated = ? WHERE id = ?', [$n, gmdate('c'), $i['id']]);
        $i['jumps'] += $n;
        gl_log($sub_id, $i, '+' . $n . ' jump' . ($n === 1 ? '' : 's') . ' on ' . gl_rig_label($sub_id, $rig_id) . ($note !== '' ? ': ' . $note : ''), $n, $day);
        $done[] = $i;
    }
    return $done;
}
// Correct a count (say, to what the AAD's display reads)
function gl_set_count($sub_id, $id, $count) {
    $i = gl_item($sub_id, $id); $count = (int)$count;
    if (!$i || $count < 0 || $count > 100000 || $count === (int)$i['jumps']) return false;
    $old = (int)$i['jumps'];
    gl_q('UPDATE gl_items SET jumps = ?, updated = ? WHERE id = ?', [$count, gmdate('c'), $i['id']]); $i['jumps'] = $count;
    gl_log($sub_id, $i, 'Count corrected from ' . $old . ' to ' . $count);
    return true;
}
function gl_edit($sub_id, $id, $f) {
    $i = gl_item($sub_id, $id);
    if (!$i) return false;
    $ch = [];
    foreach (['name' => 'name', 'serial' => 'serial', 'dom' => 'date of manufacture', 'notes' => 'notes'] as $k => $lbl)
        if ((string)$f[$k] !== (string)$i[$k]) $ch[] = $lbl . ($k === 'notes' ? '' : ' ' . ($i[$k] !== '' ? $i[$k] . ' to ' : '') . ($f[$k] !== '' ? $f[$k] : '(blank)'));
    if (!$ch) return true;
    gl_q('UPDATE gl_items SET name = ?, serial = ?, dom = ?, notes = ?, updated = ? WHERE id = ?', [$f['name'], $f['serial'], $f['dom'], $f['notes'], gmdate('c'), $i['id']]);
    gl_log($sub_id, array_merge($i, $f), 'Changed ' . implode('; ', $ch));
    return true;
}
// Sold, worn out or gone: kept in the history, out of every rig
function gl_retire($sub_id, $id, $back = false) {
    $i = gl_item($sub_id, $id);
    if (!$i || ($back ? !$i['retired'] : $i['retired'])) return false;
    if (!$back && $i['rig_id']) { $from = gl_rig_label($sub_id, $i['rig_id']); gl_q('UPDATE gl_items SET rig_id = 0 WHERE id = ?', [$i['id']]); $i['rig_id'] = 0; gl_log($sub_id, $i, 'Taken out of ' . $from); }
    gl_q('UPDATE gl_items SET retired = ?, updated = ? WHERE id = ?', [$back ? 0 : 1, gmdate('c'), $i['id']]);
    gl_log($sub_id, $i, $back ? 'Back in my gear' : 'Retired (sold, worn out or gone)');
    return true;
}
// A rig was removed from My Rig: its gear becomes spare
function gl_rig_removed($sub_id, $rig_id, $label) {
    foreach (gl_in_rig($sub_id, $rig_id) as $i) { gl_q('UPDATE gl_items SET rig_id = 0 WHERE id = ?', [$i['id']]); $i['rig_id'] = 0; gl_log($sub_id, $i, 'Taken out of ' . $label . ' (rig removed)'); }
}
gl_db();
