<?php
// Suggestions from the /suggest/ form. Kept in the reminders database (outside the web root) and listed on the
// admin page. Name and email are optional; email is only used to reply. Nothing here is shown on the public site.
require_once __DIR__ . '/lib.php';

const SG_TOPICS = [
    'help' => 'I need help (signing in, My Rig, a rigger or team page)',
    'idea' => 'An idea for a new feature',
    'manual' => 'A manual or bulletin we are missing',
    'wrong' => 'Something is wrong or broken',
    'other' => 'Something else',
];
const SG_TO = 'suggestions@skymanuals.com';
const SG_MAX_DAY = 60;   // all suggestions together, per day: a cap on a flood of junk

function sg_db() {
    $db = rm_db();
    $db->exec("CREATE TABLE IF NOT EXISTS suggestions (
        id INTEGER PRIMARY KEY, created TEXT NOT NULL, topic TEXT NOT NULL, message TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '', page TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'new', updated TEXT)");
    // when a "done, it's live" note went to the person (empty: never), so it is sent at most once
    $cols = array_column($db->query('PRAGMA table_info(suggestions)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('emailed', $cols, true)) $db->exec("ALTER TABLE suggestions ADD COLUMN emailed TEXT NOT NULL DEFAULT ''");
    return $db;
}

// Returns '' when saved, else what to tell the person.
function sg_add($topic, $message, $name, $email, $page) {
    if (!isset(SG_TOPICS[$topic])) $topic = 'other';
    $message = trim(str_replace("\r\n", "\n", (string)$message));
    $message = preg_replace('/[^\P{C}\n\t]/u', '', $message);   // no control characters except line breaks and tabs
    if (mb_strlen($message) < 5) return 'Please tell us a little more.';
    if (mb_strlen($message) > 4000) return 'That is a bit long. Please keep it under 4,000 characters.';
    $name = rm_clean_text($name, 80);
    $email = trim((string)$email);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'That email address does not look right. Leave it empty if you do not want a reply.';
    $email = mb_substr($email, 0, 200);
    $page = (string)$page;
    $page = preg_match('#^/[A-Za-z0-9/_.\-]{0,200}$#', $page) ? $page : '';
    $db = sg_db();
    $st = $db->prepare('SELECT COUNT(*) FROM suggestions WHERE created > ?');
    $st->execute([gmdate('c', time() - 86400)]);
    if ((int)$st->fetchColumn() >= SG_MAX_DAY) return 'We have had a lot of suggestions today. Please try again tomorrow, or email ' . SG_TO . '.';
    $db->prepare('INSERT INTO suggestions (created, topic, message, name, email, page) VALUES (?, ?, ?, ?, ?, ?)')
       ->execute([gmdate('c'), $topic, $message, $name, $email, $page]);
    sg_notify($topic, $message, $name, $email, $page);
    return '';
}

// A copy to the site's suggestions inbox, so nothing waits for someone to open the admin page.
// Only the live site sends it: the dev site never emails on its own.
function sg_notify($topic, $message, $name, $email, $page) {
    if (RM_SITE !== 'https://www.skymanuals.com') return;
    $who = ($name !== '' ? $name : 'Someone') . ($email !== '' ? ' <' . $email . '>' : ' (no email given)');
    $text = SG_TOPICS[$topic] . "\nFrom: " . $who . ($page !== '' ? "\nPage: " . RM_SITE . $page : '') . "\n\n" . $message
          . "\n\nAll suggestions: https://admin.skymanuals.com/#suggestions";
    $html = rm_html_wrap('New suggestion', '<p><b>' . rm_h(SG_TOPICS[$topic]) . '</b><br>From: ' . rm_h($who)
          . ($page !== '' ? '<br>Page: ' . rm_h(RM_SITE . $page) : '') . '</p><p>' . nl2br(rm_h($message)) . '</p>'
          . '<p><a href="https://admin.skymanuals.com/#suggestions">All suggestions</a></p>');
    @rm_mail(SG_TO, 'Suggestion: ' . SG_TOPICS[$topic], $text, $html, null, $email !== '' ? ['reply_to' => $email] : []);
}

function sg_list($limit = 200) {
    $st = sg_db()->prepare("SELECT * FROM suggestions ORDER BY CASE status WHEN 'new' THEN 0 ELSE 1 END, created DESC LIMIT ?");
    $st->execute([$limit]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// The note to someone whose suggestion is now on the site. Returns [subject, text, html].
function sg_done_mail($g) {
    $hi = 'Hi ' . ($g['name'] !== '' ? $g['name'] : 'there') . ',';
    $q = trim($g['message']);
    if (mb_strlen($q) > 400) $q = rtrim(mb_substr($q, 0, 400)) . '...';
    $p1 = 'Thanks for taking the time to send in your suggestion for SkyManuals.com. It is done and live on the site now.';
    $p2 = 'Every suggestion gets read, and this site gets better because people like you speak up. If you spot anything else, or have another idea, just reply to this email.';
    $text = $hi . "\n\n" . $p1 . "\n\nYou wrote:\n\"" . $q . "\"\n\n" . $p2 . "\n\nBlue skies,\nSkyManuals.com\n" . RM_SITE . "/" . rm_ideas_text("\n");
    $html = rm_html_wrap('Your suggestion is live', '<p>' . rm_h($hi) . '</p><p>' . rm_h($p1) . '</p>'
          . '<p style="margin:0 0 4px;">You wrote:</p><blockquote style="margin:0 0 16px;padding:8px 12px;border-left:3px solid #ccc;color:#555;">' . nl2br(rm_h($q)) . '</blockquote>'
          . '<p>' . rm_h($p2) . '</p><p>Blue skies,<br>SkyManuals.com<br><a href="' . RM_SITE . '/">' . rm_h(preg_replace('#^https://#', '', RM_SITE)) . '</a></p>' . rm_ideas_html());
    return ['Your SkyManuals.com suggestion is live', $text, $html];
}

function sg_set($id, $status) {
    if ($status === 'done_mail') {
        // mark done and tell the person, once; only the live site sends, and only to an address they gave
        $st = sg_db()->prepare('SELECT * FROM suggestions WHERE id = ?'); $st->execute([(int)$id]); $g = $st->fetch(PDO::FETCH_ASSOC);
        if (!$g) return;
        sg_set($id, 'done');
        if ($g['email'] === '' || $g['emailed'] !== '' || !filter_var($g['email'], FILTER_VALIDATE_EMAIL)) return;
        if (RM_SITE !== 'https://www.skymanuals.com') return;
        [$subj, $text, $html] = sg_done_mail($g);
        if (@rm_mail($g['email'], $subj, $text, $html, null, ['reply_to' => SG_TO]))
            sg_db()->prepare('UPDATE suggestions SET emailed = ? WHERE id = ?')->execute([gmdate('c'), (int)$id]);
        return;
    }
    if ($status === 'delete') { sg_db()->prepare('DELETE FROM suggestions WHERE id = ?')->execute([(int)$id]); return; }
    if (!in_array($status, ['new', 'done'], true)) return;
    sg_db()->prepare('UPDATE suggestions SET status = ?, updated = ? WHERE id = ?')->execute([$status, gmdate('c'), (int)$id]);
}
