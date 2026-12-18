<?php
// Ideas board (/ideas/): features people can vote on and build on with a "Yes, and...".
// Nothing is public until the owner approves it in admin: ideas are written there or promoted from a suggestion,
// and every "Yes, and" waits for approval. Votes store no personal details: a random browser id kept in a cookie
// (hashed here) and the rate limit's salted network hash, which lib.php drops after a day.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/suggest.php';

const ID_STATUS = ['open' => 'Open for votes', 'planned' => 'Planned', 'building' => 'Being built', 'done' => 'Done'];
const ID_COOKIE = 'smv';
const ID_ADD_MAX_DAY = 60;   // all "Yes, and" additions together, per day

function id_db() {
    $db = sg_db();
    $db->exec("CREATE TABLE IF NOT EXISTS ideas (
        id INTEGER PRIMARY KEY, created TEXT NOT NULL, updated TEXT, title TEXT NOT NULL, body TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'open', visible INTEGER NOT NULL DEFAULT 0, link TEXT NOT NULL DEFAULT '',
        sid INTEGER, votes INTEGER NOT NULL DEFAULT 0, emailed TEXT NOT NULL DEFAULT '')");
    $db->exec("CREATE TABLE IF NOT EXISTS idea_votes (idea INTEGER NOT NULL, voter TEXT NOT NULL, created TEXT NOT NULL, PRIMARY KEY (idea, voter))");
    $db->exec("CREATE TABLE IF NOT EXISTS idea_adds (
        id INTEGER PRIMARY KEY, idea INTEGER NOT NULL, created TEXT NOT NULL, message TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'new')");
    return $db;
}

function id_get($id) {
    $st = id_db()->prepare('SELECT * FROM ideas WHERE id = ?'); $st->execute([(int)$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Public list: open, planned and being built first (most votes on top), then done.
function id_public() {
    return id_db()->query("SELECT * FROM ideas WHERE visible = 1 ORDER BY CASE status WHEN 'done' THEN 1 ELSE 0 END, votes DESC, created DESC")->fetchAll(PDO::FETCH_ASSOC);
}
function id_all() {
    return id_db()->query("SELECT * FROM ideas ORDER BY visible, CASE status WHEN 'done' THEN 1 ELSE 0 END, votes DESC, created DESC")->fetchAll(PDO::FETCH_ASSOC);
}
function id_adds($status = 'shown') {
    $st = id_db()->prepare('SELECT * FROM idea_adds WHERE status = ? ORDER BY created'); $st->execute([$status]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) $out[(int)$a['idea']][] = $a;
    return $out;
}

// ---------- voting ----------
// This browser's voter id: a random value in a long-lived cookie, stored only as a hash.
function id_voter($make = false) {
    $c = (string)($_COOKIE[ID_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $c)) {
        if (!$make) return '';
        $c = bin2hex(random_bytes(16));
        setcookie(ID_COOKIE, $c, ['expires' => time() + 5 * 365 * 86400, 'path' => '/ideas/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        $_COOKIE[ID_COOKIE] = $c;
    }
    return hash('sha256', 'sm-voter|' . $c);
}
function id_my_votes() {
    $v = id_voter(false); if ($v === '') return [];
    $st = id_db()->prepare('SELECT idea FROM idea_votes WHERE voter = ?'); $st->execute([$v]);
    return array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
}
// Tap to vote, tap again to take it back. Returns [ok, voted, votes, message].
function id_vote($id, $ip) {
    $i = id_get($id);
    if (!$i || !$i['visible'] || $i['status'] === 'done') return [false, false, 0, 'That idea is not open for votes.'];
    // a cap per network: 60 taps an hour in all, 4 a day on any one idea (stops one person stuffing the count)
    if (!rm_rate_ok($ip, 60, 3600, 'iv') || !rm_rate_ok($ip, 4, 86400, 'iv' . (int)$id)) return [false, false, (int)$i['votes'], 'Lots of votes from your network today. Please try again tomorrow.'];
    $db = id_db(); $v = id_voter(true);
    $st = $db->prepare('SELECT 1 FROM idea_votes WHERE idea = ? AND voter = ?'); $st->execute([(int)$id, $v]);
    if ($st->fetchColumn()) { $db->prepare('DELETE FROM idea_votes WHERE idea = ? AND voter = ?')->execute([(int)$id, $v]); $voted = false; }
    else { $db->prepare('INSERT INTO idea_votes (idea, voter, created) VALUES (?, ?, ?)')->execute([(int)$id, $v, gmdate('c')]); $voted = true; }
    $st = $db->prepare('SELECT COUNT(*) FROM idea_votes WHERE idea = ?'); $st->execute([(int)$id]); $n = (int)$st->fetchColumn();
    $db->prepare('UPDATE ideas SET votes = ? WHERE id = ?')->execute([$n, (int)$id]);
    return [true, $voted, $n, ''];
}

// ---------- "Yes, and..." ----------
// Returns '' when saved (it waits for the owner's approval), else what to tell the person.
function id_add_yes($id, $message, $name) {
    $i = id_get($id);
    if (!$i || !$i['visible']) return 'That idea is not on the board.';
    $message = trim(str_replace("\r\n", "\n", (string)$message));
    $message = preg_replace('/[^\P{C}\n]/u', '', $message);
    if (mb_strlen($message) < 5) return 'Please add a little more.';
    if (mb_strlen($message) > 1500) return 'Please keep it under 1,500 characters.';
    $name = rm_clean_text($name, 40);
    $db = id_db();
    $st = $db->prepare('SELECT COUNT(*) FROM idea_adds WHERE created > ?'); $st->execute([gmdate('c', time() - 86400)]);
    if ((int)$st->fetchColumn() >= ID_ADD_MAX_DAY) return 'We have had a lot of additions today. Please try again tomorrow.';
    $db->prepare('INSERT INTO idea_adds (idea, created, message, name) VALUES (?, ?, ?, ?)')->execute([(int)$id, gmdate('c'), $message, $name]);
    id_notify_add($i, $message, $name);
    return '';
}
// A copy to the suggestions inbox so an addition does not wait for someone to open admin. Live site only.
function id_notify_add($i, $message, $name) {
    if (RM_SITE !== 'https://www.skymanuals.com') return;
    $text = 'New "Yes, and" on: ' . $i['title'] . "\nFrom: " . ($name !== '' ? $name : 'no name') . "\n\n" . $message
          . "\n\nApprove or delete it: https://admin.skymanuals.com/#ideas";
    $html = rm_html_wrap('New "Yes, and"', '<p><b>On: ' . rm_h($i['title']) . '</b><br>From: ' . rm_h($name !== '' ? $name : 'no name') . '</p><p>'
          . nl2br(rm_h($message)) . '</p><p><a href="https://admin.skymanuals.com/#ideas">Approve or delete it</a></p>');
    @rm_mail(SG_TO, 'Yes, and: ' . $i['title'], $text, $html);
}

// ---------- owner (admin) ----------
function id_clean_link($u) {
    $u = trim((string)$u);
    return preg_match('#^(/[A-Za-z0-9/_.\-\#?=&%]{0,200}|https://[^\s"<>]{1,300})$#', $u) ? $u : '';
}
function id_save($id, $title, $body, $status, $link) {
    $title = rm_clean_text($title, 120); if ($title === '') return 0;
    $body = trim(preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", (string)$body)));
    $body = mb_substr($body, 0, 3000);
    if (!isset(ID_STATUS[$status])) $status = 'open';
    $link = id_clean_link($link);
    $db = id_db();
    if ($id) { $db->prepare('UPDATE ideas SET title = ?, body = ?, status = ?, link = ?, updated = ? WHERE id = ?')->execute([$title, $body, $status, $link, gmdate('c'), (int)$id]); return (int)$id; }
    $db->prepare('INSERT INTO ideas (created, title, body, status, link) VALUES (?, ?, ?, ?, ?)')->execute([gmdate('c'), $title, $body, $status, $link]);
    return (int)$db->lastInsertId();
}
// A suggestion becomes a draft idea (not public) for the owner to tidy and publish.
function id_from_suggestion($sid) {
    $st = sg_db()->prepare('SELECT * FROM suggestions WHERE id = ?'); $st->execute([(int)$sid]); $g = $st->fetch(PDO::FETCH_ASSOC);
    if (!$g) return 0;
    $st = id_db()->prepare('SELECT id FROM ideas WHERE sid = ?'); $st->execute([(int)$sid]);
    if ($have = $st->fetchColumn()) return (int)$have;
    $first = trim(preg_split('/[\n.!?]/', $g['message'])[0]);
    $title = mb_strlen($first) > 80 ? rtrim(mb_substr($first, 0, 77)) . '...' : $first;
    $id = id_save(0, $title !== '' ? $title : 'New idea', $g['message'], 'open', '');
    id_db()->prepare('UPDATE ideas SET sid = ? WHERE id = ?')->execute([(int)$sid, $id]);
    return $id;
}
// The note to the person whose suggestion went on the board. Returns [subject, text, html].
function id_board_mail($i, $g) {
    $hi = 'Hi ' . ($g['name'] !== '' ? $g['name'] : 'there') . ',';
    $url = RM_SITE . '/ideas/#idea-' . (int)$i['id'];
    $p1 = 'Thanks for your suggestion. We put it on the SkyManuals.com ideas board, where jumpers, instructors, riggers and DZOs vote for the features they want built next and add to each other\'s ideas.';
    $p2 = 'Share it with your crew to get it some votes. Your name is not shown on the board.';
    $text = $hi . "\n\n" . $p1 . "\n\n" . $i['title'] . "\n" . $url . "\n\n" . $p2 . "\n\nBlue skies,\nSkyManuals.com\n" . RM_SITE . "/";
    $html = rm_html_wrap('Your idea is on the board', '<p>' . rm_h($hi) . '</p><p>' . rm_h($p1) . '</p>'
          . '<p style="margin:0 0 16px;padding:8px 12px;border-left:3px solid #ccc;"><b>' . rm_h($i['title']) . '</b><br><a href="' . rm_h($url) . '">See it and vote</a></p>'
          . '<p>' . rm_h($p2) . '</p><p>Blue skies,<br>SkyManuals.com<br><a href="' . RM_SITE . '/">' . rm_h(preg_replace('#^https://#', '', RM_SITE)) . '</a></p>');
    return ['Your idea is on the SkyManuals.com ideas board', $text, $html];
}
function id_set($id, $act) {
    $db = id_db(); $i = id_get($id); if (!$i) return;
    if ($act === 'publish' || $act === 'publish_mail') {
        $db->prepare('UPDATE ideas SET visible = 1, updated = ? WHERE id = ?')->execute([gmdate('c'), (int)$id]);
        if ($act === 'publish_mail' && $i['sid'] && $i['emailed'] === '' && RM_SITE === 'https://www.skymanuals.com') {
            $st = sg_db()->prepare('SELECT * FROM suggestions WHERE id = ?'); $st->execute([(int)$i['sid']]); $g = $st->fetch(PDO::FETCH_ASSOC);
            if ($g && filter_var($g['email'], FILTER_VALIDATE_EMAIL)) {
                [$subj, $text, $html] = id_board_mail($i, $g);
                if (@rm_mail($g['email'], $subj, $text, $html, null, ['reply_to' => SG_TO]))
                    $db->prepare('UPDATE ideas SET emailed = ? WHERE id = ?')->execute([gmdate('c'), (int)$id]);
            }
        }
    } elseif ($act === 'hide') {
        $db->prepare('UPDATE ideas SET visible = 0, updated = ? WHERE id = ?')->execute([gmdate('c'), (int)$id]);
    } elseif ($act === 'delete') {
        $db->prepare('DELETE FROM ideas WHERE id = ?')->execute([(int)$id]);
        $db->prepare('DELETE FROM idea_votes WHERE idea = ?')->execute([(int)$id]);
        $db->prepare('DELETE FROM idea_adds WHERE idea = ?')->execute([(int)$id]);
    }
}
// Did this suggestion's person leave an email we could tell? (for the admin buttons)
function id_can_mail($i) {
    if (!$i['sid'] || $i['emailed'] !== '') return false;
    $st = sg_db()->prepare('SELECT email FROM suggestions WHERE id = ?'); $st->execute([(int)$i['sid']]);
    return (bool)filter_var((string)$st->fetchColumn(), FILTER_VALIDATE_EMAIL);
}
function id_add_set($aid, $act, $message = null) {
    $db = id_db();
    if ($act === 'show') {
        if ($message !== null) {
            $m = trim(preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", (string)$message)));
            if ($m !== '') $db->prepare('UPDATE idea_adds SET message = ? WHERE id = ?')->execute([mb_substr($m, 0, 1500), (int)$aid]);
        }
        $db->prepare("UPDATE idea_adds SET status = 'shown' WHERE id = ?")->execute([(int)$aid]);
    } elseif ($act === 'hide') {
        $db->prepare("UPDATE idea_adds SET status = 'new' WHERE id = ?")->execute([(int)$aid]);
    } elseif ($act === 'delete') {
        $db->prepare('DELETE FROM idea_adds WHERE id = ?')->execute([(int)$aid]);
    }
}
