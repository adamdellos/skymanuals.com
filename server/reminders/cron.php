<?php
// Daily job (cPanel cron): send the reserve repack reminders that are due today, one rig at a time.
// Stages per rig: 30, 7 and 1 days before the due date, then once when overdue. A new repack date resets them.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';
require __DIR__ . '/riggers.php';
require __DIR__ . '/teams.php';
require __DIR__ . '/account.php';
ac_db();

$db = rm_db();
$subs = $db->query('SELECT * FROM subs WHERE confirmed = 1 AND unsubscribed = 0')->fetchAll(PDO::FETCH_ASSOC);
$sent = 0; $fail = 0; $nrigs = 0; $linked = 0;
foreach ($subs as $s) {
    $rigs = rm_rigs($s['id']);
    $nrigs += count($rigs);
    foreach ($rigs as $r) {
        $days = rm_days_left($r['repack']);
        $done = array_filter(explode(',', $r['sent']));
        $stage = null;
        if ($days < 0) {
            if (!in_array('over', $done) && $days >= -45) $stage = 'over';
        } else {
            foreach (array_reverse(RM_STAGES) as $n) {          // 1, 7, 30: the closest stage wins
                if ($days <= $n) { if (!in_array((string)$n, $done)) $stage = $n; break; }
            }
        }
        if ($stage === null) continue;
        // Following a rigger's record and that rigger already reminds them: one email, not two.
        $lk = rg_linked_rig($s, $r);
        if ($lk && rg_reminding_copy($lk['g'])) { $linked++; continue; }
        if (rm_send_reminder($s, $r, $stage, count($rigs) > 1)) {
            $done[] = (string)$stage;
            $db->prepare('UPDATE rigs SET sent = ? WHERE id = ?')->execute([implode(',', $done), $r['id']]);
            rm_log($s['id'], "reminder $stage rig " . $r['id']);
            $sent++;
        } else {
            rm_log($s['id'], "reminder $stage rig " . $r['id'] . ' FAILED');
            $fail++;
        }
    }
}
$db->prepare('DELETE FROM hits WHERE ts < ?')->execute([time() - 86400]);
// unconfirmed sign-ups after 7 days, unsubscribed after 30 (see /privacy/)
$old = $db->prepare('SELECT id FROM subs WHERE (confirmed = 0 AND COALESCE(updated, created) < ?) OR (unsubscribed = 1 AND updated < ?)');
$old->execute([gmdate('c', time() - 7 * 86400), gmdate('c', time() - 30 * 86400)]);
foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $id) {
    // stopping repack reminders removes the rigs; an account that also keeps ratings or demo jumps stays
    rm_delete_rigs($id);
    if (ac_has_more($id)) continue;
    ac_q('DELETE FROM ac_people WHERE sub_id = ?', [$id]);
    $tk = $db->prepare('SELECT token FROM subs WHERE id = ?'); $tk->execute([$id]);
    if (($tok = $tk->fetchColumn()) !== false) rm_forget_sub(['token' => $tok]);
    $db->prepare('DELETE FROM subs WHERE id = ?')->execute([$id]);
}
// riggers' customers who said yes
[$rgSent, $rgFail, $rgRigs] = rg_cron();
$acSent = ac_rating_cron();   // membership and rating dates coming up
$acFiles = ac_file_cron();    // briefing files, emailed to the organizer, then removed 30 days after the jump
$tbGone = tb_cleanup();       // team briefings not saved to an account, 60 days after the jump
require_once __DIR__ . '/pins.php';
pn_write();                   // homepage pins: drop the ones whose date has passed
$tot = $db->query('SELECT COUNT(*) FROM subs WHERE confirmed = 1 AND unsubscribed = 0')->fetchColumn();
$line = gmdate('c') . " active=$tot rigs=$nrigs sent=$sent left_to_rigger=$linked failed=$fail rigger_rigs=$rgRigs rigger_sent=$rgSent rigger_failed=$rgFail briefings_removed=$tbGone rating_emails=$acSent briefing_files_removed=$acFiles\n";
file_put_contents(__DIR__ . '/data/cron-last.txt', $line);
echo $line;
