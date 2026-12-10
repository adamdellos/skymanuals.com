<?php
// Daily job (cPanel cron): send the reserve repack reminders that are due today.
// At most one email per person per day. Stages: 30, 7 and 1 days before, then once when overdue.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';

$db = rm_db();
$rows = $db->query('SELECT * FROM subs WHERE confirmed = 1 AND unsubscribed = 0')->fetchAll(PDO::FETCH_ASSOC);
$sent = 0; $fail = 0;
foreach ($rows as $s) {
    $days = rm_days_left($s['repack']);
    $done = array_filter(explode(',', $s['sent']));
    $stage = null;
    if ($days < 0) {
        if (!in_array('over', $done) && $days >= -45) $stage = 'over';
    } else {
        foreach (array_reverse(RM_STAGES) as $n) {          // 1, 7, 30: the closest stage wins
            if ($days <= $n) { if (!in_array((string)$n, $done)) $stage = $n; break; }
        }
        // a stage already sent covers the wider ones (no "30 days" email after the "7 days" one)
        if ($stage !== null) foreach ($done as $d) if (is_numeric($d) && (int)$d < (int)$stage) $stage = null;
    }
    if ($stage === null) continue;
    if (rm_send_reminder($s, $stage)) {
        $done[] = (string)$stage;
        $db->prepare('UPDATE subs SET sent = ? WHERE id = ?')->execute([implode(',', $done), $s['id']]);
        rm_log($s['id'], "reminder $stage");
        $sent++;
    } else {
        rm_log($s['id'], "reminder $stage FAILED");
        $fail++;
    }
}
$db->prepare('DELETE FROM hits WHERE ts < ?')->execute([time() - 86400]);
// unconfirmed sign-ups older than 7 days are deleted
$db->prepare("DELETE FROM subs WHERE confirmed = 0 AND COALESCE(updated, created) < ?")->execute([gmdate('c', time() - 7 * 86400)]);
// unsubscribed details are deleted after 30 days (see /privacy/)
$db->prepare("DELETE FROM subs WHERE unsubscribed = 1 AND updated < ?")->execute([gmdate('c', time() - 30 * 86400)]);
$tot = $db->query('SELECT COUNT(*) FROM subs WHERE confirmed = 1 AND unsubscribed = 0')->fetchColumn();
file_put_contents(__DIR__ . '/data/cron-last.txt', gmdate('c') . " active=$tot sent=$sent failed=$fail\n");
echo gmdate('c') . " active=$tot sent=$sent failed=$fail\n";
