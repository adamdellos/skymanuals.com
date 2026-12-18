<?php
// SkyManuals.com accounts. One sign-in (the private My Rig link, remembered on the device) opens the
// dashboard at /my/: the roles a person picks (Jumper, Instructor, Demo...), their USPA membership and
// rating expiration dates (with email reminders), and the demo jumps they saved. An account is a row in
// subs, the same row repack reminders use, so a person has one link for everything.
require_once __DIR__ . '/riggers.php';
require_once __DIR__ . '/teams.php';

const AC_ROLES = ['Jumper', 'Instructor', 'Examiner', 'Rigger', 'Pilot', 'DZO', 'S&TA', 'Demo'];
// Ratings and the like people track. Any other name can be typed.
const AC_RATINGS = ['USPA membership', 'USPA Coach', 'USPA AFF Instructor', 'USPA Tandem Instructor', 'USPA IAD Instructor',
    'USPA Static-Line Instructor', 'USPA Coach Examiner', 'USPA AFF Instructor Examiner', 'USPA Tandem Instructor Examiner',
    'USPA IAD Instructor Examiner', 'USPA Static-Line Instructor Examiner', 'USPA PRO rating', 'USPA Safety and Training Advisor',
    'Tandem manufacturer rating', 'FAA medical certificate', 'Pilot flight review'];
const AC_RATING_STAGES = [60, 30, 7];   // reminder emails, days before a date
const AC_FILE_DAYS = 30;                // briefing files are emailed to the organizer, then removed, this long after the jump

function ac_db() {
    static $done = false;
    $db = rm_db();
    if ($done) return $db;
    tb_db(); rg_db();
    $cols = array_column($db->query('PRAGMA table_info(subs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('roles', $cols, true)) $db->exec("ALTER TABLE subs ADD COLUMN roles TEXT NOT NULL DEFAULT ''");
    $tcols = array_column($db->query('PRAGMA table_info(team_briefs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('owner_sub', $tcols, true)) $db->exec('ALTER TABLE team_briefs ADD COLUMN owner_sub INTEGER NOT NULL DEFAULT 0');
    if (!in_array('files_sent', $tcols, true)) $db->exec("ALTER TABLE team_briefs ADD COLUMN files_sent TEXT NOT NULL DEFAULT ''");
    $db->exec('CREATE TABLE IF NOT EXISTS ac_ratings (id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, label TEXT NOT NULL,
        expires TEXT NOT NULL DEFAULT \'\', sent TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL, updated TEXT NOT NULL)');
    // People a demo organizer works with again and again: contacts (role, name, phone, note) and jumper lines.
    $db->exec('CREATE TABLE IF NOT EXISTS ac_people (id INTEGER PRIMARY KEY, sub_id INTEGER NOT NULL, kind TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT \'\', name TEXT NOT NULL, phone TEXT NOT NULL DEFAULT \'\', note TEXT NOT NULL DEFAULT \'\', used TEXT NOT NULL)');
    $done = true;
    return $db;
}
function ac_q($sql, $a = []) { $st = ac_db()->prepare($sql); $st->execute($a); return $st; }

// ---------- who is signed in ----------
// The account (subs row) for the device's sign-in, making one for a rigger's customer who has none yet.
function ac_sub_of($p) {
    if (!$p) return null;
    if ($p['s']) return $p['s'];
    if ($p['email'] === '') return null;
    $now = gmdate('c');
    rm_db()->prepare('INSERT OR IGNORE INTO subs (email, name, repack, token, confirmed, created, confirmed_at) VALUES (?, ?, \'\', ?, 1, ?, ?)')
        ->execute([$p['email'], $p['via']['first'] ?: 'there', bin2hex(random_bytes(20)), $now, $now]);
    return rg_sub_by_email($p['email']);
}
// The signed-in account from the device's cookie, or null. Used by pages that are not /my/ itself.
function ac_current() {
    $t = rm_remembered();
    if ($t === '') return null;
    $p = person_from($t);
    return $p ? ac_sub_of($p) : null;
}

// ---------- roles ----------
function ac_roles($s) { return array_values(array_intersect(AC_ROLES, explode(',', (string)($s['roles'] ?? '')))); }
function ac_set_name($s, $name) {
    ac_q('UPDATE subs SET name = ?, updated = ? WHERE id = ?', [$name, gmdate('c'), $s['id']]);
}
function ac_set_roles($s, $roles) {
    $roles = array_values(array_intersect(AC_ROLES, (array)$roles));
    ac_q('UPDATE subs SET roles = ?, updated = ? WHERE id = ?', [implode(',', $roles), gmdate('c'), $s['id']]);
    ac_roles_cookie($roles);
    return $roles;
}
// A harmless, readable cookie so every page can put the person's roles first in the role menu row.
function ac_roles_cookie($roles) {
    $v = implode('|', array_map(function ($r) { return str_replace('&', 'and', $r); }, $roles));
    setcookie('smroles', $v, ['expires' => $v === '' ? time() - 3600 : time() + 365 * 86400, 'path' => '/', 'secure' => true, 'samesite' => 'Lax']);
}

// ---------- ratings and expiration dates ----------
function ac_ratings($sub_id) { return ac_q('SELECT * FROM ac_ratings WHERE sub_id = ? ORDER BY CASE WHEN expires = \'\' THEN 1 ELSE 0 END, expires, label', [$sub_id])->fetchAll(PDO::FETCH_ASSOC); }
function ac_rating_save($sub_id, $id, $label, $expires) {
    $label = rm_clean_text($label, 80);
    $expires = ac_valid_date($expires) ? $expires : '';
    if ($label === '') return false;
    $now = gmdate('c');
    if ($id) {
        $old = ac_q('SELECT * FROM ac_ratings WHERE id = ? AND sub_id = ?', [$id, $sub_id])->fetch(PDO::FETCH_ASSOC);
        if (!$old) return false;
        ac_q('UPDATE ac_ratings SET label = ?, expires = ?, sent = ?, updated = ? WHERE id = ?', [$label, $expires, $old['expires'] === $expires ? $old['sent'] : '', $now, $id]);
    } else {
        if ((int)ac_q('SELECT COUNT(*) FROM ac_ratings WHERE sub_id = ?', [$sub_id])->fetchColumn() >= 30) return false;
        // the same rating twice (say from a second card scan) updates the first
        $same = ac_q('SELECT id FROM ac_ratings WHERE sub_id = ? AND lower(label) = lower(?)', [$sub_id, $label])->fetchColumn();
        if ($same) return ac_rating_save($sub_id, (int)$same, $label, $expires);
        ac_q('INSERT INTO ac_ratings (sub_id, label, expires, created, updated) VALUES (?,?,?,?,?)', [$sub_id, $label, $expires, $now, $now]);
    }
    return true;
}
function ac_rating_del($sub_id, $id) { ac_q('DELETE FROM ac_ratings WHERE id = ? AND sub_id = ?', [$id, $sub_id]); }
// An expiration date: a real calendar date, past or future (rm_valid_date is for repack dates, which are never in the future).
function ac_valid_date($s) {
    $s = (string)$s;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && $m[1] >= 2000 && $m[1] <= 2100;
}

function ac_days_to($ymd) {
    if (!ac_valid_date($ymd)) return null;
    $t = new DateTime('today', new DateTimeZone('America/Denver'));
    return (int)$t->diff(new DateTime($ymd, new DateTimeZone('America/Denver')))->format('%r%a');
}

// Daily: emails 60, 30 and 7 days before each date, one email per person listing what is coming up.
function ac_rating_cron() {
    $sent = 0;
    $rows = ac_q("SELECT r.*, s.email, s.name, s.token FROM ac_ratings r JOIN subs s ON s.id = r.sub_id WHERE r.expires != '' AND s.confirmed = 1")->fetchAll(PDO::FETCH_ASSOC);
    $due = [];
    foreach ($rows as $r) {
        $d = ac_days_to($r['expires']);
        if ($d === null || $d < 0) continue;
        $done = array_filter(explode(',', $r['sent']));
        foreach (array_reverse(AC_RATING_STAGES) as $n) {   // 7, 30, 60: the closest stage wins
            if ($d <= $n) { if (!in_array((string)$n, $done, true)) $due[$r['sub_id']][] = [$r, $n, $d]; break; }
        }
    }
    foreach ($due as $sub_id => $list) {
        $s = $list[0][0];
        $hi = trim((string)$s['name']) !== '' ? $s['name'] : 'there';
        $lines = ''; $li = '';
        foreach ($list as [$r, $n, $d]) {
            $when = (new DateTime($r['expires']))->format('F j, Y');
            $lines .= '- ' . $r['label'] . ': ' . $when . ' (' . ($d === 0 ? 'today' : "in $d day" . ($d === 1 ? '' : 's')) . ")\r\n";
            $li .= '<li><b>' . rm_h($r['label']) . '</b>: ' . rm_h($when) . ' (' . ($d === 0 ? 'today' : "in $d day" . ($d === 1 ? '' : 's')) . ')</li>';
        }
        $u = rm_link($s['token'], '', 0, '&go=my');   // a sign-in link: works once, within RM_LINK_HOURS
        $text = 'Hi ' . $hi . ",\r\n\r\nComing up soon:\r\n" . $lines . "\r\nRenew at USPA (log in at https://www.uspa.org/me), then update the date on your dashboard:\r\n$u\r\n" . rm_ideas_text();
        $html = rm_html_wrap('Coming up soon', '<p>Hi ' . rm_h($hi) . ',</p><p>Coming up soon:</p><ul>' . $li . '</ul>'
            . '<p>Renew at USPA (<a href="https://www.uspa.org/me">log in at USPA</a>), then update the date on your dashboard.</p>' . rm_button($u, 'Open my dashboard') . rm_ideas_html());
        if (rm_mail($s['email'], 'Expiring soon: ' . implode(', ', array_map(function ($x) { return $x[0]['label']; }, $list)), $text, $html)) {
            foreach ($list as [$r, $n]) {
                $done = array_filter(explode(',', $r['sent'])); $done[] = (string)$n;
                ac_q('UPDATE ac_ratings SET sent = ? WHERE id = ?', [implode(',', array_unique($done)), $r['id']]);
            }
            $sent++;
        }
    }
    return $sent;
}

// ---------- demo jumps saved to an account ----------
function ac_jumps($sub_id) {
    $rows = ac_q('SELECT id, data, day, updated FROM team_briefs WHERE owner_sub = ? ORDER BY day DESC, updated DESC', [$sub_id])->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) $r['d'] = json_decode($r['data'], true) ?: [];
    return $rows;
}
function ac_owns($s, $b) { return $s && $b && (int)($b['owner_sub'] ?? 0) === (int)$s['id']; }
function ac_claim($s, $b) { if ($s && $b && (int)($b['owner_sub'] ?? 0) === 0) ac_q('UPDATE team_briefs SET owner_sub = ? WHERE id = ?', [$s['id'], $b['id']]); }
// A new briefing from a past one: same place, plan, people and paperwork links; the date and TOT are left to set.
function ac_copy_jump($s, $b) {
    $d = $b['d'];
    $d['date'] = ''; $d['tot'] = '';
    if (($d['plan'] ?? '') !== '') { parse_str($d['plan'], $q); unset($q['tot']); $d['plan'] = http_build_query($q, '', '&', PHP_QUERY_RFC3986); }
    $d['title'] = mb_substr(($d['title'] ?? 'Demo jump'), 0, 80);
    [$id, $k] = tb_create($d, $s['email']);
    ac_q('UPDATE team_briefs SET owner_sub = ? WHERE id = ?', [$s['id'], $id]);
    return [$id, $k];
}
// Remember the people on a saved jump, so the next briefing can pick them from a list.
function ac_learn_people($sub_id, $d) {
    $now = gmdate('c');
    foreach (($d['contacts'] ?? []) as $c) {
        if (($c['name'] ?? '') === '') continue;
        $id = ac_q('SELECT id FROM ac_people WHERE sub_id = ? AND kind = \'contact\' AND lower(name) = lower(?)', [$sub_id, $c['name']])->fetchColumn();
        if ($id) ac_q('UPDATE ac_people SET role = ?, phone = ?, note = ?, used = ? WHERE id = ?', [$c['role'], $c['phone'], $c['note'], $now, $id]);
        else ac_q('INSERT INTO ac_people (sub_id, kind, role, name, phone, note, used) VALUES (?,?,?,?,?,?,?)', [$sub_id, 'contact', $c['role'], $c['name'], $c['phone'], $c['note'], $now]);
    }
    foreach (preg_split('/\n/', (string)($d['jumpers'] ?? '')) as $line) {
        $line = trim(preg_replace('/^\s*\d+[.)]\s*/', '', $line));   // "1. Adam, flag, Sabre3 170": the order changes, the jumper doesn't
        if ($line === '' || mb_strlen($line) > 160) continue;
        $id = ac_q('SELECT id FROM ac_people WHERE sub_id = ? AND kind = \'jumper\' AND lower(name) = lower(?)', [$sub_id, $line])->fetchColumn();
        if ($id) ac_q('UPDATE ac_people SET used = ? WHERE id = ?', [$now, $id]);
        else ac_q('INSERT INTO ac_people (sub_id, kind, name, used) VALUES (?,?,?,?)', [$sub_id, 'jumper', $line, $now]);
    }
    // keep the 60 most recently used of each kind
    foreach (['contact', 'jumper'] as $k) ac_q('DELETE FROM ac_people WHERE sub_id = ? AND kind = ? AND id NOT IN (SELECT id FROM ac_people WHERE sub_id = ? AND kind = ? ORDER BY used DESC LIMIT 60)', [$sub_id, $k, $sub_id, $k]);
}
function ac_people($sub_id, $kind) { return ac_q('SELECT role, name, phone, note FROM ac_people WHERE sub_id = ? AND kind = ? ORDER BY used DESC', [$sub_id, $kind])->fetchAll(PDO::FETCH_ASSOC); }

// ---------- briefing files: a copy to the organizer, then off the server ----------
// An email with files attached (PDF, JPG, PNG). Split by the caller to stay under mail size limits.
function ac_mail_files($to, $subject, $text, $files) {
    $b = 'smf' . bin2hex(random_bytes(8));
    $h = ['From: ' . RM_FROM_NAME . ' <' . RM_FROM . '>', 'Reply-To: ' . RM_REPLY_TO, 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary="' . $b . '"'];
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text . "\r\n";
    $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    foreach ($files as $f) {
        $data = @file_get_contents($f['path']);
        if ($data === false) continue;
        $name = preg_replace('/[^A-Za-z0-9 ._()\-]/', '', $f['name']) . '.' . $f['kind'];
        $body .= "--$b\r\nContent-Type: " . $mime[$f['kind']] . '; name="' . $name . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $name . "\"\r\n\r\n"
               . chunk_split(base64_encode($data)) . "\r\n";
    }
    $body .= "--$b--\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $h), '-f' . RM_FROM);
}
// Daily: AC_FILE_DAYS after a jump, email its files to the organizer (when we have their email) and remove them.
function ac_file_cron() {
    $cut = gmdate('Y-m-d', time() - AC_FILE_DAYS * 86400);
    $gone = 0;
    $rows = ac_q("SELECT b.*, s.email AS owner_email FROM team_briefs b LEFT JOIN subs s ON s.id = b.owner_sub WHERE b.day != '' AND b.day < ? AND b.id IN (SELECT brief_id FROM team_files)", [$cut])->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $b) {
        $files = tb_files($b['id']);
        $to = (string)($b['owner_email'] ?? '');   // only to a signed-in owner's own address: a typed-in address was never checked
        $d = json_decode($b['data'], true) ?: [];
        if ($to !== '' && $b['files_sent'] === '') {
            $title = $d['title'] ?? 'Demo jump';
            $batch = []; $size = 0; $part = 1; $ok = true;
            $send = function ($batch, $part, $last) use ($to, $title, $b) {
                $text = "The files you added to the team briefing \"$title\" (jump date " . $b['day'] . ") are attached for your records"
                      . ($part > 1 || !$last ? " (part $part)" : '') . ".\r\n\r\nWe remove briefing files from our server " . AC_FILE_DAYS . " days after the jump."
                      . ($b['owner_sub'] ? " The briefing itself stays in My demo jumps on your dashboard:\r\n" . RM_SITE . "/my/#demo\r\n" : "\r\n");
                return ac_mail_files($to, 'Your files from: ' . $title, $text, $batch);
            };
            foreach ($files as $f) {
                $f['path'] = tb_dir() . '/' . $f['id'];
                if ($batch && $size + $f['size'] > 15 * 1048576) { $ok = $send($batch, $part++, false) && $ok; $batch = []; $size = 0; }
                $batch[] = $f; $size += $f['size'];
            }
            if ($batch) $ok = $send($batch, $part, true) && $ok;
            if (!$ok) { rm_log(null, 'briefing files email FAILED, kept for tomorrow'); continue; }
            ac_q('UPDATE team_briefs SET files_sent = ? WHERE id = ?', [gmdate('c'), $b['id']]);
        }
        foreach ($files as $f) tb_del_file($b['id'], $f['id']);
        $gone += count($files);
    }
    return $gone;
}

// ---------- signing up from /my/ ----------
// No account for this email yet: make one (unconfirmed until the link in the email is opened) and send the link.
function ac_start($email, $name, $roles) {
    $email = rg_norm_email($email);
    if (rg_sub_by_email($email) || rg_records_by_email($email)) return rm_send_signin($email);
    $now = gmdate('c'); $tok = bin2hex(random_bytes(20));
    $roles = implode(',', array_values(array_intersect(AC_ROLES, (array)$roles)));
    ac_q('INSERT INTO subs (email, name, repack, token, confirmed, created, updated, roles) VALUES (?, ?, \'\', ?, 0, ?, ?, ?)', [$email, $name, $tok, $now, $now, $roles]);
    $u = rm_link($tok, '', 0, '&go=my');
    $text = "Hi $name,\r\n\r\nOpen your SkyManuals.com dashboard here (this link also confirms your email):\r\n$u\r\n\r\n"
          . "It works once, within " . RM_LINK_HOURS . " hours, and keeps that device signed in for 24 hours. After that, sign in again at " . RM_SITE . "/my/\r\n\r\nDidn't ask for this? Ignore this email: nothing is kept unless the link is used.";
    $html = rm_html_wrap('Your SkyManuals.com dashboard', '<p>Hi ' . rm_h($name) . ',</p><p>Open your dashboard here. The link also confirms your email.</p>' . rm_button($u, 'Open my dashboard')
        . '<p style="font-size:13px;color:#555;">It works once, within ' . RM_LINK_HOURS . ' hours, and keeps that device signed in for 24 hours. Didn\'t ask for this? Ignore this email: nothing is kept unless the link is used.</p>');
    return rm_mail($email, 'Your SkyManuals.com dashboard', $text, $html);
}
// Is there anything in this account besides repack reminders? (Then stopping reminders doesn't delete it.)
function ac_has_more($sub_id) {
    return (int)ac_q('SELECT COUNT(*) FROM ac_ratings WHERE sub_id = ?', [$sub_id])->fetchColumn() > 0
        || (int)ac_q('SELECT COUNT(*) FROM team_briefs WHERE owner_sub = ?', [$sub_id])->fetchColumn() > 0;
}
function ac_delete_account($s) {
    foreach (ac_jumps($s['id']) as $j) tb_delete($j['id']);
    ac_q('DELETE FROM ac_ratings WHERE sub_id = ?', [$s['id']]);
    ac_q('DELETE FROM ac_people WHERE sub_id = ?', [$s['id']]);
    rm_delete_rigs($s['id']);
    rm_forget_sub($s);
    rm_db()->prepare('DELETE FROM subs WHERE id = ?')->execute([$s['id']]);
}
