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

function sg_set($id, $status) {
    if ($status === 'delete') { sg_db()->prepare('DELETE FROM suggestions WHERE id = ?')->execute([(int)$id]); return; }
    if (!in_array($status, ['new', 'done'], true)) return;
    sg_db()->prepare('UPDATE suggestions SET status = ?, updated = ? WHERE id = ?')->execute([$status, gmdate('c'), (int)$id]);
}
