<?php
// "My rigger": a jumper names who packs their reserve, from /myrig/.
// First they search what we already have: riggers in the rigger portal, rigger locator listings and unclaimed lofts.
// Not there? They give the rigger's name and email and we send that rigger ONE invitation to join (rigger portal and
// locator, both free). Nothing is set up or published for the rigger unless they sign up themselves, every invitation
// has a "don't email me again" link, and one address gets at most one invitation every MR_INVITE_GAP_DAYS days, however
// many jumpers name it. Lives next to lib.php OUTSIDE public_html and uses the same database.
require_once __DIR__ . '/locator.php';   // loads riggers.php and lib.php too

const MR_MAX_PER_JUMPER = 8;        // riggers one jumper can name
const MR_INVITES_PER_DAY = 3;       // invitations one jumper can send a day
const MR_INVITES_ALL_DAY = 60;      // invitations from everyone together a day: a cap on abuse
const MR_INVITE_GAP_DAYS = 90;      // the same address is invited at most once in this many days

function mr_db() {
    static $done = false;
    $db = rl_db();
    if ($done) return $db;
    // kind: portal (ref = riggers.id), listing (ref = rl_listings.id), unclaimed (ref = its id in src/riggers-unclaimed.json),
    // invite (ref = mr_invites.id). name/loft/city are what the jumper saw or typed, kept for when the source goes away.
    $db->exec("CREATE TABLE IF NOT EXISTS mr_named (id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, kind TEXT NOT NULL, ref TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT '', loft TEXT NOT NULL DEFAULT '', city TEXT NOT NULL DEFAULT '', dismissed INTEGER NOT NULL DEFAULT 0,
        created TEXT NOT NULL, UNIQUE (sub_id, kind, ref))");
    $db->exec('CREATE INDEX IF NOT EXISTS mr_named_ref ON mr_named (kind, ref)');
    // one row per rigger email a jumper gave us. status: sent | held (not emailed: sent recently or the daily cap) | optout
    $db->exec("CREATE TABLE IF NOT EXISTS mr_invites (id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL, loft TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'held', last_sent TEXT, sends INTEGER NOT NULL DEFAULT 0, token_hash TEXT NOT NULL DEFAULT '', created TEXT NOT NULL)");
    // riggers in the portal can choose not to show up in the jumper search (on by default; they can switch it off in their profile)
    $cols = array_column($db->query('PRAGMA table_info(riggers)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('findable', $cols, true)) $db->exec('ALTER TABLE riggers ADD COLUMN findable INTEGER NOT NULL DEFAULT 1');
    // which named rigger packs each of the jumper's own rigs (a jumper with four rigs can have a different rigger for each).
    // rg_rig_id: the data card made in that rigger's portal for this rig when they added the jumper (linked once the jumper says yes).
    $db->exec("CREATE TABLE IF NOT EXISTS mr_rig_named (rig_id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, nid INTEGER NOT NULL,
        rg_rig_id INTEGER NOT NULL DEFAULT 0, created TEXT NOT NULL)");
    $db->exec('CREATE INDEX IF NOT EXISTS mr_rig_named_nid ON mr_rig_named (nid)');
    $done = true;
    return $db;
}
function mr_q($sql, $args = []) { $st = mr_db()->prepare($sql); $st->execute($args); return $st; }
function mr_like($s) { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s) . '%'; }

// Search what we already have. Returns rows: kind, ref, name, loft, city, note (no emails: those are never shown).
function mr_search($q, $unc) {
    $q = trim(preg_replace('/\s+/', ' ', (string)$q));
    if (mb_strlen($q) < 2) return [];
    $out = []; $seen = [];
    $lk = mr_like($q);
    foreach (mr_q("SELECT id, name, loft, city FROM riggers WHERE status = 'approved' AND findable = 1 AND (name LIKE ? ESCAPE '\\' OR loft LIKE ? ESCAPE '\\' OR city LIKE ? ESCAPE '\\') ORDER BY name LIMIT 15", [$lk, $lk, $lk])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = ['kind' => 'portal', 'ref' => (string)$r['id'], 'name' => $r['name'], 'loft' => $r['loft'], 'city' => $r['city'], 'note' => 'Uses SkyManuals.com'];
        $seen[(int)$r['id']] = 1;
    }
    foreach (mr_q("SELECT * FROM rl_listings WHERE status = 'approved' AND confirmed = 1 AND (name LIKE ? ESCAPE '\\' OR business LIKE ? ESCAPE '\\' OR city LIKE ? ESCAPE '\\' OR dz LIKE ? ESCAPE '\\') ORDER BY name LIMIT 15", [$lk, $lk, $lk, $lk])->fetchAll(PDO::FETCH_ASSOC) as $l) {
        if ($l['rigger_id'] && isset($seen[(int)$l['rigger_id']])) continue;
        $out[] = ['kind' => 'listing', 'ref' => (string)$l['id'], 'name' => $l['name'], 'loft' => $l['business'], 'city' => $l['dz'] !== '' ? $l['dz'] : $l['city'] . ', ' . $l['state'], 'note' => 'On the rigger locator'];
    }
    $ql = mb_strtolower($q);
    foreach (rl_unc_public($unc) as $u) {
        if (mb_strpos(mb_strtolower($u['business'] . ' ' . $u['city'] . ' ' . $u['dz']), $ql) === false) continue;
        $out[] = ['kind' => 'unclaimed', 'ref' => $u['id'], 'name' => $u['business'], 'loft' => '', 'city' => $u['dz'] !== '' ? $u['dz'] : $u['city'] . ', ' . $u['state'], 'note' => 'Rigging loft (unclaimed listing)'];
    }
    return array_slice($out, 0, 25);
}

// One search result, checked again on the server when the jumper picks it.
function mr_lookup($kind, $ref, $unc) {
    if ($kind === 'portal') {
        $r = rg_rigger((int)$ref);
        return $r && $r['status'] === 'approved' ? ['name' => $r['name'], 'loft' => $r['loft'], 'city' => $r['city']] : null;
    }
    if ($kind === 'listing') {
        $l = rl_get((int)$ref);
        return $l && $l['status'] === 'approved' && $l['confirmed'] ? ['name' => $l['name'], 'loft' => $l['business'], 'city' => $l['dz'] !== '' ? $l['dz'] : $l['city'] . ', ' . $l['state']] : null;
    }
    if ($kind === 'unclaimed') {
        foreach (rl_unc_public($unc) as $u) if ($u['id'] === $ref) return ['name' => $u['business'], 'loft' => '', 'city' => $u['dz'] !== '' ? $u['dz'] : $u['city'] . ', ' . $u['state']];
    }
    return null;
}

function mr_named($sub_id) { return mr_q('SELECT * FROM mr_named WHERE sub_id = ? ORDER BY created', [(int)$sub_id])->fetchAll(PDO::FETCH_ASSOC); }
function mr_count($sub_id) { return (int)mr_q('SELECT COUNT(*) FROM mr_named WHERE sub_id = ?', [(int)$sub_id])->fetchColumn(); }
function mr_add($sub_id, $kind, $ref, $f) {
    mr_q('INSERT OR IGNORE INTO mr_named (sub_id, kind, ref, name, loft, city, created) VALUES (?,?,?,?,?,?,?)',
        [(int)$sub_id, $kind, (string)$ref, $f['name'], $f['loft'] ?? '', $f['city'] ?? '', gmdate('c')]);
}
function mr_remove($sub_id, $id) {
    mr_q('DELETE FROM mr_named WHERE id = ? AND sub_id = ?', [(int)$id, (int)$sub_id]);
    mr_q('DELETE FROM mr_rig_named WHERE nid = ? AND sub_id = ?', [(int)$id, (int)$sub_id]);
}
function mr_named_id($sub_id, $kind, $ref) {
    return (int)mr_q('SELECT id FROM mr_named WHERE sub_id = ? AND kind = ? AND ref = ?', [(int)$sub_id, $kind, (string)$ref])->fetchColumn();
}

// ---- Rigger per rig ----
// rig_id => row (nid, rg_rig_id) for the jumper's rigs that have a rigger picked; rigs that are gone are dropped
function mr_rig_map($sub_id) {
    $out = [];
    foreach (mr_q('SELECT m.* FROM mr_rig_named m JOIN rigs r ON r.id = m.rig_id AND r.sub_id = m.sub_id WHERE m.sub_id = ?', [(int)$sub_id])->fetchAll(PDO::FETCH_ASSOC) as $x)
        $out[(int)$x['rig_id']] = $x;
    return $out;
}
// Set (or clear, $nid = 0) the rigger for one of the jumper's rigs. Both must be theirs.
function mr_rig_assign($sub_id, $rig_id, $nid) {
    $sub_id = (int)$sub_id; $rig_id = (int)$rig_id; $nid = (int)$nid;
    if (!mr_q('SELECT id FROM rigs WHERE id = ? AND sub_id = ?', [$rig_id, $sub_id])->fetchColumn()) return false;
    if ($nid && !mr_q('SELECT id FROM mr_named WHERE id = ? AND sub_id = ?', [$nid, $sub_id])->fetchColumn()) return false;
    $have = mr_q('SELECT * FROM mr_rig_named WHERE rig_id = ?', [$rig_id])->fetch(PDO::FETCH_ASSOC);
    if (!$nid) { mr_q('DELETE FROM mr_rig_named WHERE rig_id = ?', [$rig_id]); return true; }
    if ($have && (int)$have['nid'] === $nid) return true;
    if ($have) mr_q('UPDATE mr_rig_named SET nid = ?, rg_rig_id = 0, sub_id = ? WHERE rig_id = ?', [$nid, $sub_id, $rig_id]);
    else mr_q('INSERT INTO mr_rig_named (rig_id, sub_id, nid, created) VALUES (?,?,?,?)', [$rig_id, $sub_id, $nid, gmdate('c')]);
    return true;
}
// The jumper's rigs a named rigger packs (rig rows)
function mr_rigs_for_named($nid) {
    return mr_q('SELECT r.*, m.rg_rig_id AS m_rg FROM mr_rig_named m JOIN rigs r ON r.id = m.rig_id AND r.sub_id = m.sub_id WHERE m.nid = ? ORDER BY r.id', [(int)$nid])->fetchAll(PDO::FETCH_ASSOC);
}
// A rigger added the jumper: their data cards for the rigs were made then. Once the jumper says yes to that rigger,
// link each rig to its card (one shared card, the rigger's repacks update it). Called when My Rig loads.
function mr_link_pending($sub) {
    $did = 0;
    foreach (mr_q('SELECT m.*, r.rg_rig_id AS cur FROM mr_rig_named m JOIN rigs r ON r.id = m.rig_id AND r.sub_id = m.sub_id WHERE m.sub_id = ? AND m.rg_rig_id > 0', [(int)$sub['id']])->fetchAll(PDO::FETCH_ASSOC) as $x) {
        if ((int)$x['cur']) continue;
        $rig = rg_row('SELECT * FROM rigs WHERE id = ?', [(int)$x['rig_id']]);
        if ($rig && rg_link_rig($sub, $rig, (int)$x['rg_rig_id'])) $did++;
    }
    return $did;
}

// How a named rigger stands now, for the jumper's list: [label, detail html-safe text, contact rows]
function mr_status($n, $unc) {
    if ($n['kind'] === 'portal') {
        $r = rg_rigger((int)$n['ref']);
        if (!$r || $r['status'] !== 'approved') return ['gone', 'No longer on SkyManuals.com', null];
        return ['portal', 'Uses SkyManuals.com: they can add you to their customers', $r];
    }
    if ($n['kind'] === 'listing') {
        $l = rl_get((int)$n['ref']);
        if (!$l || $l['status'] !== 'approved' || !$l['confirmed']) return ['gone', 'No longer on the rigger locator', null];
        return ['listing', 'On the rigger locator', $l];
    }
    if ($n['kind'] === 'unclaimed') {
        foreach (rl_unc_public($unc) as $u) if ($u['id'] === $n['ref']) return ['unclaimed', 'Rigging loft on the rigger locator', $u];
        return ['gone', 'No longer on the rigger locator', null];
    }
    $i = mr_q('SELECT * FROM mr_invites WHERE id = ?', [(int)$n['ref']])->fetch(PDO::FETCH_ASSOC);
    if (!$i) return ['gone', '', null];
    $r = rg_rigger_by_email($i['email']);
    if ($r && $r['status'] === 'approved') return ['portal', 'Joined SkyManuals.com: they can add you to their customers', $r];
    if ($i['status'] === 'optout') return ['invite', 'Not on SkyManuals.com', null];
    return ['invite', $i['status'] === 'sent' ? 'Invited ' . substr((string)$i['last_sent'], 0, 10) : 'Not on SkyManuals.com yet', null];
}

// The jumper names a rigger who isn't here. Returns [invite id, what happened]: 'sent', 'member' (already a rigger
// here, no email), 'recent' (invited lately: no second email), 'optout' (asked us not to email), 'cap' (daily limits).
function mr_invite($sub, $email, $name, $loft, $jumper) {
    $email = rg_norm_email($email);
    $now = gmdate('c');
    $i = mr_q('SELECT * FROM mr_invites WHERE email = ?', [$email])->fetch(PDO::FETCH_ASSOC);
    if (!$i) {
        mr_q('INSERT INTO mr_invites (email, name, loft, created) VALUES (?,?,?,?)', [$email, $name, $loft, $now]);
        $i = mr_q('SELECT * FROM mr_invites WHERE email = ?', [$email])->fetch(PDO::FETCH_ASSOC);
    }
    $r = rg_rigger_by_email($email);
    if ($r) return [(int)$i['id'], 'member'];
    if ($i['status'] === 'optout') return [(int)$i['id'], 'optout'];
    if ($i['last_sent'] && strtotime($i['last_sent']) > time() - MR_INVITE_GAP_DAYS * 86400) return [(int)$i['id'], 'recent'];
    $today = (int)mr_q('SELECT COUNT(*) FROM mr_invites WHERE last_sent > ?', [gmdate('c', time() - 86400)])->fetchColumn();
    if ($today >= MR_INVITES_ALL_DAY || !rm_rate_ok('sub' . $sub['id'], MR_INVITES_PER_DAY, 86400, 'mr-inv')) return [(int)$i['id'], 'cap'];
    $tok = bin2hex(random_bytes(20));
    mr_q('UPDATE mr_invites SET name = ?, loft = ?, token_hash = ? WHERE id = ?', [$name, $loft, hash('sha256', 'sm-mr|' . $tok), $i['id']]);
    if (!mr_send_invite($email, $name, $jumper, $tok)) return [(int)$i['id'], 'cap'];
    mr_q("UPDATE mr_invites SET status = 'sent', last_sent = ?, sends = sends + 1 WHERE id = ?", [$now, $i['id']]);
    return [(int)$i['id'], 'sent'];
}
function mr_optout_url($tok) { return RM_SITE . '/riggers/?inv=' . $tok; }
function mr_by_token($tok) {
    if (!is_string($tok) || !preg_match('/^[a-f0-9]{40}$/', $tok)) return null;
    return mr_q('SELECT * FROM mr_invites WHERE token_hash = ?', [hash('sha256', 'sm-mr|' . $tok)])->fetch(PDO::FETCH_ASSOC) ?: null;
}
function mr_optout($i) { mr_q("UPDATE mr_invites SET status = 'optout' WHERE id = ?", [(int)$i['id']]); }

function mr_send_invite($email, $name, $jumper, $tok) {
    $first = preg_split('/\s+/', trim($name))[0];
    $join = RM_SITE . '/riggers/?join=' . rawurlencode($email) . '#signup';
    $list = RM_SITE . '/riggers/find/add/';
    $stop = mr_optout_url($tok);
    $who = $jumper !== '' ? $jumper : 'One of your jumpers';
    $lead = "$who told us you pack their reserve, so we wanted to say hello.";
    $what = "SkyManuals.com is a free library of skydiving gear manuals and service bulletins. For riggers it has two free tools:\r\n"
          . "- The rigger portal: digital data cards and pack logs for your customers' rigs, and a friendly reminder email with your name 30 days, 7 days and 1 day before each reserve is due.\r\n"
          . "- The rigger locator: a free listing on our map so jumpers near you can find you.";
    $optin = "Nothing is set up for you and nothing about you is published unless you sign up yourself. $who only gave us your name and email address.";
    $text = "Hi $first,\r\n\r\n$lead\r\n\r\n$what\r\n\r\nJoin the rigger portal (free): $join\r\nList your loft on the map (free): $list\r\n\r\n$optin\r\n\r\n"
          . "Blue skies,\r\nSkyManuals.com\r\n\r\n--\r\nNot interested? Don't email me again: $stop";
    $html = rm_html_wrap('A jumper named you as their rigger', '<p>Hi ' . rm_h($first) . ',</p><p>' . rm_h($lead) . '</p>'
        . '<p>SkyManuals.com is a free library of skydiving gear manuals and service bulletins. For riggers it has two free tools:</p>'
        . '<ul><li><b>The rigger portal:</b> digital data cards and pack logs for your customers\' rigs, and a friendly reminder email with your name 30 days, 7 days and 1 day before each reserve is due.</li>'
        . '<li><b>The rigger locator:</b> a free listing on our map so jumpers near you can find you.</li></ul>'
        . rm_button($join, 'Join the rigger portal (free)') . '<p><a href="' . rm_h($list) . '">Or just list your loft on the map</a></p>'
        . '<p>' . rm_h($optin) . '</p><p>Blue skies,<br>SkyManuals.com</p>'
        . '<p style="font-size:12px;color:#777;margin-top:22px;">Not interested? <a href="' . rm_h($stop) . '" style="color:#777;">Don\'t email me again</a>. We only invite an address once in a while, however many jumpers name it.</p>');
    return rm_mail($email, $who . ' named you as their rigger on SkyManuals.com', $text, $html, null, ['unsub' => $stop]);
}

// For the rigger portal: jumpers who named this rigger (picked them, or invited their email and they joined),
// not dismissed and not already on their customer list. Rows: named id, sub (email, name).
function mr_for_rigger($r) {
    $out = [];
    $rows = mr_q("SELECT n.id, n.sub_id, n.dismissed, s.email, s.name FROM mr_named n JOIN subs s ON s.id = n.sub_id
        WHERE n.dismissed = 0 AND ((n.kind = 'portal' AND n.ref = ?) OR (n.kind = 'invite' AND n.ref IN (SELECT CAST(id AS TEXT) FROM mr_invites WHERE email = ?))
        OR (n.kind = 'listing' AND n.ref IN (SELECT CAST(id AS TEXT) FROM rl_listings WHERE rigger_id = ? OR email = ?))) ORDER BY n.created DESC",
        [(string)$r['id'], rg_norm_email($r['email']), (int)$r['id'], rg_norm_email($r['email'])])->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $x) {
        if (rg_row('SELECT id FROM rg_customers WHERE rigger_id = ? AND email = ?', [$r['id'], rg_norm_email($x['email'])])) continue;
        $x['rigs'] = mr_rigs_for_named($x['id']);
        $out[] = $x;
    }
    return $out;
}
function mr_dismiss($r, $nid) {
    foreach (mr_for_rigger($r) as $x) if ((int)$x['id'] === (int)$nid) { mr_q('UPDATE mr_named SET dismissed = 1 WHERE id = ?', [(int)$nid]); return $x; }
    return null;
}
mr_db();   // make sure the tables and the riggers.findable column exist before any page uses them
