<?php
// SkyManuals.com reserve repack reminders: shared code.
// Lives OUTSIDE public_html at /home/skymanuals/reminders/ (uploaded by tools/deploy_server.py).
// The database sits next to it in data/, never in the web root.

const RM_SITE = 'https://www.skymanuals.com';
const RM_FROM = 'noreply@skymanuals.com';
const RM_FROM_NAME = 'SkyManuals.com';
const RM_REPLY_TO = 'suggestions@skymanuals.com';
const RM_REPACK_DAYS = 180;
const RM_STAGES = [30, 7, 1];   // days before the due date; plus one "overdue" email the day after

function rm_db() {
    static $db = null;
    if ($db) return $db;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $db = new PDO('sqlite:' . $dir . '/reminders.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec('CREATE TABLE IF NOT EXISTS subs (
        id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL, rig TEXT NOT NULL DEFAULT \'\',
        repack TEXT NOT NULL, token TEXT NOT NULL UNIQUE, confirmed INTEGER NOT NULL DEFAULT 0,
        unsubscribed INTEGER NOT NULL DEFAULT 0, sent TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL,
        confirmed_at TEXT, updated TEXT, confirm_sends TEXT NOT NULL DEFAULT \'\')');
    $db->exec('CREATE TABLE IF NOT EXISTS hits (ip TEXT NOT NULL, ts INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS log (ts TEXT NOT NULL, sub_id INTEGER, what TEXT NOT NULL)');
    return $db;
}

function rm_log($id, $what) {
    rm_db()->prepare('INSERT INTO log (ts, sub_id, what) VALUES (?, ?, ?)')->execute([gmdate('c'), $id, $what]);
}

function rm_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function rm_valid_date($s) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $s, new DateTimeZone('UTC'));
    if (!$d || $d->format('Y-m-d') !== $s) return false;
    $today = new DateTime('today', new DateTimeZone('UTC'));
    $diff = (int)$today->diff($d)->format('%r%a');
    return $diff <= 2 && $diff >= -730;  // not in the future (small timezone slack), not over two years ago
}

function rm_due($repack) {
    $d = new DateTime($repack, new DateTimeZone('UTC'));
    $d->modify('+' . RM_REPACK_DAYS . ' days');
    return $d;
}

function rm_days_left($repack) {
    $today = new DateTime('today', new DateTimeZone('UTC'));
    return (int)$today->diff(rm_due($repack))->format('%r%a');
}

function rm_fmt($d) { return $d->format('l, F j, Y'); }

function rm_link($token, $action = '') {
    return RM_SITE . '/reminders/?t=' . rawurlencode($token) . ($action ? '&a=' . $action : '');
}

// Plain text plus simple HTML, with one-click unsubscribe headers.
function rm_mail($to, $subject, $text, $html, $token = null) {
    $b = 'sm' . bin2hex(random_bytes(8));
    $h = [
        'From: ' . RM_FROM_NAME . ' <' . RM_FROM . '>',
        'Reply-To: ' . RM_REPLY_TO,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $b . '"',
    ];
    if ($token) {
        $h[] = 'List-Unsubscribe: <' . RM_SITE . '/reminders/?t=' . rawurlencode($token) . '&a=unsub>';
        $h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
    }
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text
          . "\r\n--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $html
          . "\r\n--$b--\r\n";
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    return mail($to, $subj, $body, implode("\r\n", $h), '-f' . RM_FROM);
}

function rm_html_wrap($title, $inner) {
    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f0f0f0;font-family:Verdana,Arial,sans-serif;color:#222;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:16px;">'
        . '<tr><td style="padding:22px 28px 6px;font-size:26px;font-weight:bold;color:#0073e5;">SkyManuals.com</td></tr>'
        . '<tr><td style="padding:6px 28px 4px;font-size:20px;font-weight:bold;">' . rm_h($title) . '</td></tr>'
        . '<tr><td style="padding:8px 28px 24px;font-size:15px;line-height:1.55;">' . $inner . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function rm_button($url, $label, $color = '#0073e5') {
    return '<p style="margin:18px 0;"><a href="' . rm_h($url) . '" style="background:' . $color . ';color:#fff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px;display:inline-block;">' . rm_h($label) . '</a></p>';
}

function rm_footer_html($token) {
    return '<p style="font-size:12px;color:#777;margin-top:22px;">You get this because you asked SkyManuals.com for reserve repack reminders. '
        . '<a href="' . rm_h(rm_link($token)) . '" style="color:#777;">Change your date or rig</a> &middot; '
        . '<a href="' . rm_h(rm_link($token, 'unsub')) . '" style="color:#777;">Unsubscribe</a>. '
        . 'Reminders are a courtesy: your packing data card and your rigger are the official record.</p>';
}

function rm_footer_text($token) {
    return "\r\n\r\n--\r\nYou get this because you asked SkyManuals.com for reserve repack reminders.\r\n"
        . "Change your date or rig: " . rm_link($token) . "\r\nUnsubscribe: " . rm_link($token, 'unsub') . "\r\n"
        . "Reminders are a courtesy: your packing data card and your rigger are the official record.";
}

function rm_send_confirm($s) {
    $url = rm_link($s['token'], 'confirm');
    $due = rm_fmt(rm_due($s['repack']));
    $text = "Hi " . $s['name'] . ",\r\n\r\nPlease confirm you want reserve repack reminders from SkyManuals.com.\r\n\r\n"
          . "Last repack: " . $s['repack'] . "\r\nRepack due by: $due\r\n\r\nConfirm here: $url\r\n\r\n"
          . "Didn't ask for this? Ignore this email and you won't hear from us again.";
    $html = rm_html_wrap('Confirm your repack reminders',
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>Please confirm you want reserve repack reminders from SkyManuals.com.</p>'
        . '<p><b>Last repack:</b> ' . rm_h($s['repack']) . '<br><b>Repack due by:</b> ' . rm_h($due) . '</p>'
        . rm_button($url, 'Confirm my reminders')
        . '<p style="font-size:13px;color:#555;">Didn\'t ask for this? Ignore this email and you won\'t hear from us again.</p>');
    return rm_mail($s['email'], 'Confirm your reserve repack reminders', $text, $html);
}

function rm_send_manage_link($s) {
    $url = rm_link($s['token']);
    $text = "Hi " . $s['name'] . ",\r\n\r\nSomeone (hopefully you) asked to change the repack reminders for this email address on SkyManuals.com.\r\n"
          . "To update your repack date or rig, use this private link: $url\r\n\r\nNothing changes unless you open it.";
    $html = rm_html_wrap('Update your repack reminders',
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>Someone (hopefully you) asked to change the repack reminders for this email address.</p>'
        . rm_button($url, 'Update my reminders') . '<p style="font-size:13px;color:#555;">Nothing changes unless you open it.</p>');
    return rm_mail($s['email'], 'Update your reserve repack reminders', $text, $html, $s['token']);
}

// The reminder itself. $stage: 30, 7, 1 or 'over'.
function rm_send_reminder($s, $stage) {
    $due = rm_fmt(rm_due($s['repack']));
    $days = rm_days_left($s['repack']);
    if ($stage === 'over') {
        $subject = 'Your reserve repack is overdue';
        $lead = "Your reserve repack was due on $due. Don't jump this rig until a certificated rigger repacks the reserve.";
    } elseif ($days <= 1) {
        $subject = $days <= 0 ? 'Your reserve repack is due today' : 'Your reserve repack is due tomorrow';
        $lead = "Your reserve repack is due by $due. Make sure it's with your rigger now.";
    } else {
        $subject = "Reserve repack due in $days days";
        $lead = "Your reserve repack is due by $due, $days days from now. Book your rigger now so you never miss a jump.";
    }
    $rig = $s['rig'] ? "Your rig: " . $s['rig'] : '';
    $repacked = rm_link($s['token'], 'repacked');
    $text = "Hi " . $s['name'] . ",\r\n\r\n$lead\r\n\r\n" . ($rig ? "$rig\r\n\r\n" : '')
          . "Got repacked? Tap here so we remind you next time: $repacked\r\n"
          . "Your manuals and service bulletins: " . RM_SITE . "/#myrig\r\n\r\nBlue skies,\r\nSkyManuals.com" . rm_footer_text($s['token']);
    $html = rm_html_wrap($subject,
        '<p>Hi ' . rm_h($s['name']) . ',</p><p>' . rm_h($lead) . '</p>'
        . ($rig ? '<p style="color:#555;">' . rm_h($rig) . '</p>' : '')
        . rm_button($repacked, 'I got repacked: start my next 180 days', '#2ea372')
        . '<p>Before your rigger opens it up, check <a href="' . RM_SITE . '/#myrig">My Rig</a> for service bulletins that mention your gear.</p>'
        . '<p>Blue skies,<br>SkyManuals.com</p>' . rm_footer_html($s['token']));
    return rm_mail($s['email'], $subject, $text, $html, $s['token']);
}

// Simple rate limit per IP (stored as a salted hash, never the raw address).
function rm_rate_ok($ip, $max = 6, $window = 3600) {
    $db = rm_db();
    $h = hash('sha256', 'sm-rm|' . $ip);
    $now = time();
    $db->prepare('DELETE FROM hits WHERE ts < ?')->execute([$now - 86400]);
    $st = $db->prepare('SELECT COUNT(*) FROM hits WHERE ip = ? AND ts > ?');
    $st->execute([$h, $now - $window]);
    if ((int)$st->fetchColumn() >= $max) return false;
    $db->prepare('INSERT INTO hits (ip, ts) VALUES (?, ?)')->execute([$h, $now]);
    return true;
}

// No more than 3 confirm or manage emails to one address per day.
function rm_mail_budget_ok($s) {
    $today = gmdate('Y-m-d');
    $sends = array_filter(explode(',', $s['confirm_sends']), function ($d) use ($today) { return $d === $today; });
    if (count($sends) >= 3) return false;
    $sends[] = $today;
    rm_db()->prepare('UPDATE subs SET confirm_sends = ? WHERE id = ?')->execute([implode(',', $sends), $s['id']]);
    return true;
}

function rm_get_by_token($t) {
    if (!is_string($t) || !preg_match('/^[a-f0-9]{40}$/', $t)) return null;
    $st = rm_db()->prepare('SELECT * FROM subs WHERE token = ?');
    $st->execute([$t]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
