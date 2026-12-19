<?php
$SM_UPDATES = json_decode(base64_decode('W3siZGF0ZSI6ICIyMDI2LTEyLTE4IiwgInRleHQiOiAiTmV3OiB0aGUgW0lkZWFzIGJvYXJkXSgvaWRlYXMvKS4gVm90ZSBmb3IgdGhlIGZlYXR1cmVzIHlvdSB3YW50IGJ1aWx0IG5leHQgYW5kIGFkZCBhIFwieWVzLCBhbmRcIiB0byBtYWtlIGFuIGlkZWEgYmV0dGVyLiBQbHVzIFtzZWFyY2hdKC8jc2VhcmNoKSBmcm9tIGV2ZXJ5IHBhZ2U6IHRhcCBTZWFyY2ggYXQgdGhlIHRvcCwgYW5kIHRyeSBhIHJvbGUgbGlrZSBpbnN0cnVjdG9yIG9yIERaTyIsICJ1cmwiOiAiL2lkZWFzLyIsICJrIjogImZmNzBhNzM2ZjEyMiJ9LCB7ImRhdGUiOiAiMjAyNi0xMi0xOCIsICJ0ZXh0IjogIk1hbmRhdG9yeSBidWxsZXRpbjogQWlyYm9ybmUgU3lzdGVtcyBTQiAyMDI2LTAwMDEgZm9yIEdlbWluaSA1MzAgdGFuZGVtIG1haW4gcmlzZXJzLiBJbnNwZWN0IHRoZSBOby4gMiByaW5nIGJlZm9yZSBhbmQgYWZ0ZXIgZXZlcnkganVtcCB1bnRpbCB0aGUgbmV3IE0tUmluZyByaXNlcnMgYXJlIGZpdHRlZCIsICJ1cmwiOiAiL2J1bGxldGlucy8iLCAiayI6ICI3MTNjOTUwYzFjMTMifSwgeyJkYXRlIjogIjIwMjYtMTItMTgiLCAidGV4dCI6ICJCdWxsZXRpbjogUGFyYXRlYyB0ZWNobmljYWwgbm90aWNlIDAyLzIwMDcgb24gbW92aW5nIHRoZSBDWVBSRVMgY3V0dGVyIGFib3ZlIHRoZSByZXNlcnZlIHBpbG90IGNodXRlIG9uIFVsdHJhLCBOZXh0IGFuZCBUVyBoYXJuZXNzL2NvbnRhaW5lcnMsIG5ld2x5IHBvc3RlZCBieSBQYXJhdGVjIiwgInVybCI6ICIvYnVsbGV0aW5zLyIsICJrIjogImExNTgxM2RmNWZlMyJ9LCB7ImRhdGUiOiAiMjAyNi0xMi0xOCIsICJ0ZXh0IjogIkRyb3B6b25lcyByZWZyZXNoZWQgZnJvbSBVU1BBOiBTa3lkaXZlIFNlYmFzdGlhbiBpcyBubyBsb25nZXIgbGlzdGVkLCBhbmQgdGhlIFNreWRpdmUgS2VudHVja3kgbGluayBub3cgZ29lcyB0byBpdHMgd29ya2luZyBzaXRlIiwgInVybCI6ICIvZHJvcHpvbmVzLyIsICJrIjogImZkM2VhNWQ0ZGNhMCJ9LCB7ImRhdGUiOiAiMjAyNi0xMi0xOCIsICJ0ZXh0IjogIk5ld2VyIGVkaXRpb25zOiBUaGUgVHVubmVsIEJvb2sgKGZvdXJ0aCByZXZpc2VkIGVkaXRpb24sIE1heSAyMDI1KSwgVVNQQSBNZW1iZXJzaGlwIGFuZCBSYXRpbmcgUmVuZXdhbCBBcHBsaWNhdGlvbiAoRm9ybSAyNi0xMCkgYW5kIFVTUEEgRGVtb25zdHJhdGlvbiBKdW1wIEluc3VyYW5jZSBBcHBsaWNhdGlvbiAoTm92IDIwMjYpIiwgInVybCI6ICIvP3E9dHVubmVsJTIwYm9vayIsICJrIjogIjcwYzAzZjAyZGVhYSJ9LCB7ImRhdGUiOiAiMjAyNi0xMi0xNyIsICJ0ZXh0IjogIk5ld3M6IHRoZSBIb3VzZSBwYXNzZWQgdGhlIFJPVE9SIEFjdCwgc28gdGhlIEFEUy1CIEluIHJlcXVpcmVtZW50IGZvciAyMDMxIG5vdyBnb2VzIHRvIHRoZSBwcmVzaWRlbnQiLCAidXJsIjogIi9uZXdzL2hvdXNlLXBhc3Nlcy1yb3Rvci1hY3QtYWRzLWItaW4tbWFuZGF0ZS1oZWFkcy10by1wcmVzaWRlbnQvIiwgImsiOiAiZWZkODU4ZTU5MDY4In0sIHsiZGF0ZSI6ICIyMDI2LTEyLTE1IiwgInRleHQiOiAiMTMwIG1vcmUgbWFudWFscyBhbmQgY2hhcnRzIGZyb20gdGhlIG1ha2Vycycgb3duIHNpdGVzLCBhbmQgW0ZyZWVmYWxsIERhdGEgU3lzdGVtc10oL21hbnVhbHMvZnJlZWZhbGwtZGF0YS1zeXN0ZW1zLykgYWx0aW1ldGVyczogbGluZSB0cmltIGNoYXJ0cyBmb3IgY3VycmVudCBbUGVyZm9ybWFuY2UgRGVzaWduc10oL21hbnVhbHMvcGVyZm9ybWFuY2UtZGVzaWducy8pIGFuZCBbQWVyb2R5bmVdKC9tYW51YWxzL2Flcm9keW5lLykgY2Fub3BpZXMsIG5ld2VyIFtVU1BBIHByb2ZpY2llbmN5IGNhcmRzIGFuZCBmb3Jtc10oL21hbnVhbHMvdXNwYS8pLCB1cGRhdGVkIFtWaWdpbCBDdWF0cm9dKC9tYW51YWxzL3ZpZ2lsL3ZpZ2lsLWN1YXRyby8pLCBbTCZCIGFsdGltZXRlcl0oL21hbnVhbHMvbGFyc2VuLWJydXNnYWFyZC8pIGFuZCBbUmFjZXJdKC9tYW51YWxzL2p1bXAtc2hhY2svanVtcC1zaGFjay1yYWNlci0yazMvKSBtYW51YWxzLCBhbmQgbW9yZSIsICJ1cmwiOiAiL21hbnVhbHMvcGVyZm9ybWFuY2UtZGVzaWducy8iLCAiayI6ICI4OWQyMTEzOWU4NDQifSwgeyJkYXRlIjogIjIwMjYtMTItMTQiLCAidGV4dCI6ICJOZXc6IFJpZ2dlciBsb2NhdG9yLiBGaW5kIGFuIEZBQS1jZXJ0aWZpY2F0ZWQgcmlnZ2VyIG5lYXIgeW91IGZvciBhIHJlc2VydmUgcmVwYWNrLCBBQUQgc2VydmljZSBvciByZXBhaXIsIHBsdXMgZXZlcnkgZHJvcHpvbmUgdG8gYXNrIGFib3V0IHJpZ2dpbmcuIFJpZ2dlcnMgY2FuIGxpc3QgdGhlaXIgbG9mdCBmb3IgZnJlZSIsICJ1cmwiOiAiL3JpZ2dlcnMvZmluZC8iLCAiayI6ICI1ZTVmNDc2NGZlOGMifSwgeyJkYXRlIjogIjIwMjYtMTItMTQiLCAidGV4dCI6ICJOZXc6IE15IFNreU1hbnVhbHMgZGFzaGJvYXJkLiBQaWNrIHlvdXIgcm9sZXMsIHRyYWNrIHlvdXIgVVNQQSByYXRpbmcgYW5kIG1lbWJlcnNoaXAgZXhwaXJhdGlvbnMgd2l0aCBlbWFpbCByZW1pbmRlcnMsIGFuZCByZWFkIHRoZSBkYXRlcyBzdHJhaWdodCBmcm9tIGEgcGhvdG8gb3IgUERGIG9mIHlvdXIgVVNQQSBjYXJkIChpdCBuZXZlciBsZWF2ZXMgeW91ciBkZXZpY2UpIiwgInVybCI6ICIvbXkvIiwgImsiOiAiYWNmZTk4NDZiMmJiIn0sIHsiZGF0ZSI6ICIyMDI2LTEyLTE0IiwgInRleHQiOiAiTmV3OiBSaWdnZXIgcG9ydGFsLiBSaWdnZXJzIGtlZXAgYSBkaWdpdGFsIGRhdGEgY2FyZCBhbmQgcGFjayBsb2cgZm9yIGVhY2ggY3VzdG9tZXIgYW5kIHNlbmQgYnJhbmRlZCByZXBhY2sgcmVtaW5kZXJzIiwgInVybCI6ICIvcmlnZ2Vycy8iLCAiayI6ICJlYzQyZWZlYTRlNDMifSwgeyJkYXRlIjogIjIwMjYtMTItMTQiLCAidGV4dCI6ICJOZXc6IEN1dGF3YXkgZmluZGVyLiBUYXAgd2hlcmUgeW91IGN1dCBhd2F5IGFuZCBzZWUgd2hlcmUgeW91ciBtYWluLCBmcmVlIGJhZyBhbmQgaGFuZGxlcyBsaWtlbHkgbGFuZGVkLCB1c2luZyBsaXZlIHdpbmRzIiwgInVybCI6ICIvY3V0YXdheS8iLCAiayI6ICJmYjkwMThlYWVmMmUifSwgeyJkYXRlIjogIjIwMjYtMTItMTQiLCAidGV4dCI6ICJOZXc6IFRlYW0gYnJpZWZpbmdzIGZvciBkZW1vIGp1bXBzLiBTZW5kIG9uZSBsaW5rIGFuZCB5b3VyIHRlYW0gZ2V0cyB0aGUgbG9jYXRpb24sIHdpbmRzIGF0IHRpbWUgb24gdGFyZ2V0LCBjb250YWN0cywgc2NoZWR1bGUgYW5kIHBhcGVyd29yayIsICJ1cmwiOiAiL3dpbmRzL2RlbW8vdGVhbS8iLCAiayI6ICJjYTBlMzQ5NDVhOGEifSwgeyJkYXRlIjogIjIwMjYtMTItMTQiLCAidGV4dCI6ICJNeSBSaWcgaGFzIGl0cyBvd24gcGFnZTogYW4gXCJBbSBJIGdvb2QgdG8ganVtcD9cIiBjaGVjaywgbWFudWFscyBhbmQgYnVsbGV0aW5zIGZvciBlYWNoIHJpZywgYW5kIHlvdXIgcmlnZ2VyIiwgInVybCI6ICIvbXlyaWcvIiwgImsiOiAiMWRhNTc3MTA2NzNlIn0sIHsiZGF0ZSI6ICIyMDI2LTEyLTE0IiwgInRleHQiOiAiQWRkZWQgMTMgbW9yZSBnZWFyIG1ha2VyczogYWJvdXQgMzMwIG1hbnVhbHMgYW5kIHJpZ2dlciBkb2N1bWVudHMgcGx1cyA2NSBzZXJ2aWNlIGJ1bGxldGlucywgYW5kIG5ldyBtZW51cyBieSByb2xlIChqdW1wZXIsIGluc3RydWN0b3IsIHJpZ2dlciwgcGlsb3QsIERaTyBhbmQgbW9yZSkiLCAidXJsIjogIi9tYW51YWxzLyIsICJrIjogImI1YjU0M2NjNTZmNyJ9LCB7ImRhdGUiOiAiMjAyNi0xMi0xMSIsICJ0ZXh0IjogIkRlbW8gSnVtcCBQbGFubmVyOiBzZXR1cCBmb3IgZmluYWwgbm93IHNob3dzIGEgOTBcdTAwYjAgdHVybiBvbnRvIGZpbmFsIChvciBzdHJhaWdodCBpbiksIGEgV0RJIGlzIHJlYWQgYXMgdGhlIGxpdmUgd2luZCwgYW5kIGEgb25lLXRhcCByZWZyZXNoIGlmIHRoZSBwYWdlIGV2ZXIgc3RvcHMgdXBkYXRpbmciLCAidXJsIjogIi93aW5kcy9kZW1vLyIsICJrIjogIjA3NGZhNGVjYmVlNyJ9XQ=='), true);
// SkyManuals admin: traffic, manual use and repack reminder signups.
// Locked by cPanel Directory Privacy (HTTP Basic auth, see admin/.htaccess). If the server ever
// runs this file without a signed-in user, it refuses to show anything.
$user = $_SERVER['REMOTE_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? '';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$nonce = base64_encode(random_bytes(12));
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
if ($user === '') { http_response_code(403); exit('Admin is locked. Set a password in cPanel under Directory Privacy for public_html/admin.'); }

date_default_timezone_set('America/Phoenix');
$home = '/home/skymanuals';
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Rigger locator listings: approve (emails the rigger), switch off or delete (POST from this page only).
$rlList = null; $rlHidden = [];
if (@is_file($home . '/reminders/locator.php')) {
    require_once $home . '/reminders/locator.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rlu'])) {   // put an unclaimed listing back on the map
        $from = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($from && $from === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $uid = (string)($_POST['uid'] ?? '');
        if ($same && $_POST['rlu'] === 'restore' && preg_match('/^[a-z0-9-]{3,80}$/', $uid)) { rl_unc_restore($uid); rm_log(null, "unclaimed listing $uid restored by " . $user); }
        header('Location: ?days=' . rawurlencode($_GET['days'] ?? '30') . '#locator', true, 303);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rl'])) {
        $from = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($from && $from === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $lid = (int)($_POST['lid'] ?? 0); $act = (string)$_POST['rl']; $ll = rl_get($lid);
        if ($same && $ll) {
            if ($act === 'approve') { rl_set_status($lid, 'approved'); if ($ll['status'] !== 'approved' && $ll['confirmed']) rl_send_approved($ll); rm_log(null, "locator listing $lid approved by " . $user); }
            elseif ($act === 'off') { rl_set_status($lid, 'off'); rm_log(null, "locator listing $lid switched off by " . $user); }
            elseif ($act === 'delete') { rl_delete($lid); rm_log(null, "locator listing $lid deleted by " . $user); }
        }
        header('Location: ?days=' . rawurlencode($_GET['days'] ?? '30') . '#locator', true, 303);
        exit;
    }
    $rlList = rl_admin_list();
    $rlHidden = rl_hidden_rows();
}

// Suggestions from /suggest/: mark done, reopen or delete (POST from this page only).
$sgList = null;
if (@is_file($home . '/reminders/suggest.php')) {
    require_once $home . '/reminders/suggest.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sg'])) {
        $from = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($from && $from === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($same) sg_set((int)($_POST['sid'] ?? 0), (string)$_POST['sg']);
        header('Location: ?days=' . rawurlencode($_GET['days'] ?? '30') . '#suggestions', true, 303);
        exit;
    }
    $sgList = sg_list();
}

// Pinned items at the top of the homepage "Recently Updated" box (server/reminders/pins.php).
$pnList = null; $pnErr = '';
if (@is_file($home . '/reminders/pins.php')) {
    require_once $home . '/reminders/pins.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin_act'])) {
        $from = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($from && $from === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $e = '';
        if ($same) {
            if ($_POST['pin_act'] === 'delete') pn_delete((int)($_POST['pid'] ?? 0));
            else $e = pn_save((int)($_POST['pid'] ?? 0), $_POST['text'] ?? '', $_POST['url'] ?? '', (string)($_POST['until'] ?? ''), (string)($_POST['ukey'] ?? ''));
        }
        header('Location: ?days=' . rawurlencode($_GET['days'] ?? '30') . ($e !== '' ? '&pinerr=' . rawurlencode($e) : '') . '#pins', true, 303);
        exit;
    }
    pn_write();   // drops pins whose date has passed
    $pnList = pn_list();
    $pnErr = (string)($_GET['pinerr'] ?? '');
}

// Ideas board (/ideas/): write ideas, promote suggestions, publish, set status, approve "Yes, and" additions.
$idList = null;
if (@is_file($home . '/reminders/ideas.php')) {
    require_once $home . '/reminders/ideas.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['id_act']) || isset($_POST['ya_act']) || isset($_POST['sg_idea']))) {
        $from = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($from && $from === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $jump = '#ideas';
        if ($same) {
            if (isset($_POST['sg_idea'])) { $nid = id_from_suggestion((int)$_POST['sg_idea']); $jump = '#idea-' . $nid; }
            elseif (isset($_POST['ya_act'])) id_add_set((int)($_POST['aid'] ?? 0), (string)$_POST['ya_act'], $_POST['message'] ?? null);
            else {
                $act = (string)$_POST['id_act']; $iid = (int)($_POST['iid'] ?? 0);
                if ($act === 'save' || $act === 'save_publish' || $act === 'save_publish_mail') {
                    $iid = id_save($iid, $_POST['title'] ?? '', $_POST['body'] ?? '', (string)($_POST['status'] ?? 'open'), $_POST['link'] ?? '');
                    if ($iid && $act !== 'save') id_set($iid, $act === 'save' ? '' : substr($act, 5));
                } else id_set($iid, $act);
                if ($iid && $act !== 'delete') $jump = '#idea-' . $iid;
            }
        }
        header('Location: ?days=' . rawurlencode($_GET['days'] ?? '30') . $jump, true, 303);
        exit;
    }
    $idList = id_all();
    $yaNew = id_adds('new');
    $yaShown = id_adds('shown');
}

// Rigger portal: approve or switch off riggers (POST from this page only).
$rgList = null; $rgMsg = '';
if (@is_file($home . '/reminders/riggers.php')) {
    require_once $home . '/reminders/riggers.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $from = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $rid = (int)($_POST['rid'] ?? 0);
        $act = (string)($_POST['rg'] ?? '');
        $rr = $rid ? rg_rigger($rid) : null;
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($from && $from === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        if (!$same || !$rr) $rgMsg = 'That change was not made (the form did not come from this page).';
        elseif ($act === 'approve') {
            rg_q("UPDATE riggers SET status = 'approved', approved_at = COALESCE(approved_at, ?), updated = ? WHERE id = ?", [gmdate('c'), gmdate('c'), $rid]);
            rm_log(null, "rigger $rid approved by " . $user);
            $rgMsg = rg_send_approved(rg_rigger($rid)) ? 'Approved ' . $rr['name'] . '. We emailed them that their account is ready.' : 'Approved ' . $rr['name'] . ', but the email to them failed. Ask them to sign in at /riggers/.';
        } elseif ($act === 'off') {
            rg_q("UPDATE riggers SET status = 'off', updated = ? WHERE id = ?", [gmdate('c'), $rid]);
            rg_q('DELETE FROM rg_sessions WHERE rigger_id = ?', [$rid]);
            rm_log(null, "rigger $rid switched off by " . $user);
            $rgMsg = 'Switched off ' . $rr['name'] . '. They are signed out and their customers get no more reminders.';
        }
        header('Location: ?days=' . rawurlencode($_GET['days'] ?? '30') . '&rgmsg=' . rawurlencode($rgMsg) . '#riggers', true, 303);
        exit;
    }
    $rgMsg = substr((string)($_GET['rgmsg'] ?? ''), 0, 200);
    $rgList = rg_rows("SELECT r.*, (SELECT COUNT(*) FROM rg_customers c WHERE c.rigger_id = r.id) nc,
                       (SELECT COUNT(*) FROM rg_customers c WHERE c.rigger_id = r.id AND c.consent = 1 AND c.unsubscribed = 0 AND c.email != '') non,
                       (SELECT COUNT(*) FROM rg_rigs g WHERE g.rigger_id = r.id) nr
                       FROM riggers r ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END, created DESC");
}
function n($x) { return number_format((int)$x); }

$ranges = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last year', 'all' => 'Everything'];
$r = $_GET['days'] ?? '30';
if (!isset($ranges[$r])) $r = '30';
$from = $r === 'all' ? '0000-00-00' : date('Y-m-d', strtotime('-' . ((int)$r - 1) . ' days'));

$catalog = json_decode((string)@file_get_contents($home . '/public_html/manuals/catalog.json'), true) ?: [];
$cat = [];
foreach ($catalog as $c) $cat[$c['file']] = $c;

$st = null;
try {
    $st = new PDO('sqlite:' . $home . '/stats/data/stats.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st->query('SELECT 1 FROM site_day LIMIT 1');
    $hasPeople = false;
    foreach ($st->query('PRAGMA table_info(site_day)') as $c) if ($c['name'] === 'people_js') $hasPeople = true;
} catch (Exception $e) { $st = null; }
// Estimated people per day: the browser ping where it exists (from 2026-12-15), else visitors that also loaded fonts or icons.
$PPL = !empty($hasPeople) ? '(CASE WHEN people_js > 0 THEN people_js ELSE people_assets END)' : '0';
function q($db, $sql, $args = []) { if (!$db) return []; $s = $db->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC); }

$tot = q($st, "SELECT SUM(pageviews) pv, SUM(visitors) vis, SUM(bot_hits) bots, SUM($PPL) ppl, MIN(day) first FROM site_day WHERE day >= ?", [$from])[0] ?? [];
$dt = q($st, 'SELECT SUM(views) v, SUM(downloads) d, SUM(prints) p, SUM(direct) x FROM doc_day WHERE day >= ?', [$from])[0] ?? [];
$docs = q($st, 'SELECT file, SUM(views) v, SUM(downloads) d, SUM(prints) p, SUM(direct) x, SUM(views+downloads+prints+direct) t
                FROM doc_day WHERE day >= ? GROUP BY file ORDER BY t DESC, v DESC', [$from]);

if (($_GET['csv'] ?? '') === 'manuals') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="skymanuals-manuals-' . $r . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Title', 'Maker', 'Kind', 'Page views', 'Opened directly', 'Downloads', 'Prints', 'Total', 'Page', 'File']);
    foreach ($docs as $d) { $c = $cat[$d['file']] ?? []; fputcsv($o, [$c['title'] ?? $d['file'], $c['maker'] ?? '', $c['kind'] ?? '', $d['v'], $d['x'], $d['d'], $d['p'], $d['t'], isset($c['url']) ? 'https://www.skymanuals.com' . $c['url'] : '', $d['file']]); }
    exit;
}

$days = q($st, 'SELECT s.day, s.pageviews pv, s.visitors vis, ' . $PPL . ' ppl, COALESCE((SELECT SUM(views+direct) FROM doc_day d WHERE d.day = s.day), 0) opens,
                COALESCE((SELECT SUM(downloads+prints) FROM doc_day d WHERE d.day = s.day), 0) dls
                FROM site_day s WHERE s.day >= ? ORDER BY s.day DESC LIMIT 90', [$from]);
$pages = q($st, 'SELECT path, SUM(views) v FROM page_day WHERE day >= ? GROUP BY path ORDER BY v DESC LIMIT 30', [$from]);
$refs = q($st, 'SELECT source, SUM(visits) v FROM ref_day WHERE day >= ? GROUP BY source ORDER BY v DESC LIMIT 20', [$from]);
$miss = q($st, 'SELECT path, SUM(hits) v FROM miss_day WHERE day >= ? GROUP BY path ORDER BY v DESC LIMIT 20', [$from]);

// Repack reminders (read only)
$subs = []; $rigs = [];
try {
    $rm = new PDO('sqlite:' . $home . '/reminders/data/reminders.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $subs = $rm->query('SELECT id, name, email, CAST(confirmed AS INTEGER) confirmed, CAST(unsubscribed AS INTEGER) unsubscribed, created, confirmed_at FROM subs ORDER BY created DESC')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rm->query('SELECT sub_id, label, gear, parts, repack FROM rigs ORDER BY repack') as $g) $rigs[$g['sub_id']][] = $g;
} catch (Exception $e) { $subs = null; }
$active = 0; $pending = 0; $gone = 0;
foreach ($subs ?: [] as $s) { if ($s['unsubscribed']) $gone++; elseif ($s['confirmed']) $active++; else $pending++; }

function lastline($f) { $t = @file_get_contents($f); return $t === false ? 'never' : trim($t); }
$statsRun = lastline($home . '/stats/data/cron-last.txt');
$remRun = lastline($home . '/reminders/data/cron-last.txt');
$deployed = substr(lastline($home . '/site-deploy/DEPLOYED_COMMIT'), 0, 8);

function gear($g) {
    $p = json_decode($g['parts'] ?? '', true);
    if (is_array($p) && $p) return implode(', ', array_map(function ($k, $v) { return ucfirst($k) . ': ' . ucwords(str_replace('-', ' ', $v)); }, array_keys($p), $p));
    return $g['gear'];
}
$maxPv = 1; foreach ($days as $d) $maxPv = max($maxPv, (int)$d['pv']);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Admin | Sky Manuals</title>
<style nonce="<?= $nonce ?>">
body{font-family:Verdana,sans-serif;margin:0;background:#f4f5f7;color:#1d1d1f;font-size:15px;}
header{background:#1d2433;color:#fff;padding:14px 20px;display:flex;flex-wrap:wrap;gap:10px 20px;align-items:center;justify-content:space-between;}
header a{color:#cfe3ff;}
main{max-width:1150px;margin:0 auto;padding:16px;}
h1{font-size:20px;margin:0;}
h2{font-size:18px;margin:28px 0 8px;}
.range a{display:inline-block;padding:4px 10px;border-radius:6px;background:#2e3a52;color:#fff;text-decoration:none;margin:2px;font-size:13px;}
.range a.on{background:#0073e5;}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;}
.card{background:#fff;border-radius:10px;padding:12px 14px;box-shadow:0 1px 3px rgba(0,0,0,.08);}
.card b{display:block;font-size:26px;}
.card span{font-size:13px;color:#555;}
.box{background:#fff;border-radius:10px;padding:10px 14px;box-shadow:0 1px 3px rgba(0,0,0,.08);overflow-x:auto;}
.box :is(th,td):first-child{position:sticky;left:0;background:#fff;box-shadow:inset -1px 0 0 #e5e5e5;}
table{border-collapse:collapse;width:100%;font-size:14px;}
th,td{text-align:left;padding:6px 8px;border-bottom:1px solid #e6e8ec;vertical-align:top;}
th{background:#f7f8fa;position:sticky;top:0;}
td.n,th.n{text-align:right;white-space:nowrap;}
.two{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px;}
.meta{color:#666;font-size:13px;}
.ok{color:#1d6b2f;font-weight:bold;}
button{font:inherit;font-size:13px;padding:4px 10px;border-radius:6px;border:1px solid #888;background:#fff;cursor:pointer;}.warn{color:#9a6700;font-weight:bold;}.bad{color:#b3261e;font-weight:bold;}
svg{display:block;}
code{font-size:12px;}
</style></head><body>
<header><h1>SkyManuals admin</h1>
<div class="range"><?php foreach ($ranges as $k => $lab) echo '<a class="' . ($k === $r ? 'on' : '') . '" href="?days=' . $k . '">' . h($lab) . '</a>'; ?></div>
<div class="meta">Signed in as <?= h($user) ?> &middot; <a href="https://www.skymanuals.com/">Site</a></div></header>
<main>
<?php if (!$st): ?><p class="box warn">The stats haven't been collected yet. The hourly job fills them in; check back after it runs.</p><?php endif; ?>
<div class="cards">
<div class="card"><b><?= n($tot['pv'] ?? 0) ?></b><span>page views by people</span></div>
<div class="card"><b><?= n($tot['ppl'] ?? 0) ?></b><span>people (estimated, counted per day)</span></div>
<div class="card"><b><?= n($tot['vis'] ?? 0) ?></b><span>browsers in the log (includes bots posing as browsers)</span></div>
<div class="card"><b><?= n(($dt['v'] ?? 0) + ($dt['x'] ?? 0)) ?></b><span>manuals opened (<?= n($dt['x'] ?? 0) ?> straight from Google or a link)</span></div>
<div class="card"><b><?= n(($dt['d'] ?? 0) + ($dt['p'] ?? 0)) ?></b><span>downloads and prints</span></div>
<div class="card"><b><?= n($active) ?></b><span>repack reminder subscribers (<?= n($pending) ?> waiting to confirm)</span></div>
<div class="card"><b><?= n($tot['bots'] ?? 0) ?></b><span>search engine and bot hits (not counted above)</span></div>
</div>
<p class="meta"><?= h($ranges[$r]) ?><?= !empty($tot['first']) ? ', data from ' . h($tot['first']) : '' ?>. Times are Arizona time. Each person counts once per manual per day for each kind of use.</p>
<p class="meta"><b>People (est.)</b>: browsers that stayed on a page a few seconds or scrolled, tapped or typed (from Dec 15, 2026). Earlier days count visitors that also loaded the site's fonts or icons, which most bots skip. Google Analytics will read a little lower, since some people block it. Our own test tools are never counted.</p>

<h2>Day by day</h2>
<div class="box"><table><tr><th>Day</th><th class="n">Page views</th><th class="n">People (est.)</th><th class="n">Browsers</th><th class="n">Manuals opened</th><th class="n">Downloads</th><th></th></tr>
<?php foreach ($days as $d): $w = round(220 * $d['pv'] / $maxPv); ?>
<tr><td><?= h(date('D M j', strtotime($d['day']))) ?></td><td class="n"><?= n($d['pv']) ?></td><td class="n"><b><?= n($d['ppl']) ?></b></td><td class="n"><?= n($d['vis']) ?></td><td class="n"><?= n($d['opens']) ?></td><td class="n"><?= n($d['dls']) ?></td>
<td><svg width="222" height="12" aria-hidden="true"><rect x="0" y="1" width="<?= $w ?>" height="10" rx="2" fill="#0073e5"/></svg></td></tr>
<?php endforeach; if (!$days) echo '<tr><td colspan="7" class="meta">No data yet.</td></tr>'; ?>
</table></div>

<h2>Manuals and bulletins</h2>
<p class="meta"><b>Page</b>: opened its page on the site. <b>Direct</b>: opened the PDF file straight from Google, a bookmark or a shared link. <b>Download</b> and <b>Print</b>: the buttons. <?= n(count($catalog) - count($docs)) ?> of <?= n(count($catalog)) ?> documents had no use in this period. <a href="?days=<?= h($r) ?>&amp;csv=manuals">Download as a spreadsheet (CSV)</a></p>
<div class="box"><table><tr><th>#</th><th>Document</th><th>Maker</th><th class="n">Page</th><th class="n">Direct</th><th class="n">Download</th><th class="n">Print</th><th class="n">Total</th></tr>
<?php foreach ($docs as $i => $d): $c = $cat[$d['file']] ?? null; ?>
<tr><td class="n"><?= $i + 1 ?></td><td><?= $c ? '<a href="' . h('https://www.skymanuals.com' . $c['url']) . '">' . h($c['title']) . '</a>' . ($c['kind'] === 'bulletin' ? ' <span class="meta">bulletin</span>' : '') : '<code>' . h($d['file']) . '</code>' ?></td>
<td><?= h($c['maker'] ?? '') ?></td><td class="n"><?= n($d['v']) ?></td><td class="n"><?= n($d['x']) ?></td><td class="n"><?= n($d['d']) ?></td><td class="n"><?= n($d['p']) ?></td><td class="n"><b><?= n($d['t']) ?></b></td></tr>
<?php endforeach; if (!$docs) echo '<tr><td colspan="8" class="meta">No manual use in this period yet.</td></tr>'; ?>
</table></div>

<div class="two">
<div><h2>Most viewed pages</h2><div class="box"><table><tr><th>Page</th><th class="n">Views</th></tr>
<?php foreach ($pages as $p) echo '<tr><td><a href="' . h('https://www.skymanuals.com/' . ltrim($p['path'], '/\\')) . '">' . h($p['path']) . '</a></td><td class="n">' . n($p['v']) . '</td></tr>'; ?>
</table></div></div>
<div><h2>Where visitors come from</h2><div class="box"><table><tr><th>Source</th><th class="n">Visits</th></tr>
<?php foreach ($refs as $p) echo '<tr><td>' . h($p['source']) . '</td><td class="n">' . n($p['v']) . '</td></tr>'; if (!$refs) echo '<tr><td colspan="2" class="meta">None yet (typed in or bookmarked visits are not listed).</td></tr>'; ?>
</table></div>
<h2>Missing pages people tried</h2><div class="box"><table><tr><th>Address</th><th class="n">Tries</th></tr>
<?php foreach ($miss as $p) echo '<tr><td><code>' . h($p['path']) . '</code></td><td class="n">' . n($p['v']) . '</td></tr>'; if (!$miss) echo '<tr><td colspan="2" class="meta">None.</td></tr>'; ?>
</table></div></div>
</div>

<h2>Repack reminder signups</h2>
<p class="meta"><?= n($active) ?> active, <?= n($pending) ?> waiting to confirm (deleted after 7 days), <?= n($gone) ?> unsubscribed (deleted after 30 days). My Rig itself saves gear only in each visitor's own browser, so only people who sign up for reminders appear here.</p>
<div class="box"><table><tr><th>Name</th><th>Email</th><th>Status</th><th>Signed up</th><th>Rigs and repack dates</th></tr>
<?php foreach ($subs ?: [] as $s):
    $status = $s['unsubscribed'] ? '<span class="bad">Unsubscribed</span>' : ($s['confirmed'] ? '<span class="ok">Active</span>' : '<span class="warn">Not confirmed</span>');
    $rl = [];
    foreach ($rigs[$s['id']] ?? [] as $g) {
        $due = date('Y-m-d', strtotime($g['repack'] . ' +180 days'));
        $left = (int)floor((strtotime($due) - strtotime('today')) / 86400);
        $rl[] = '<b>' . h($g['label']) . '</b>' . (gear($g) ? ' <span class="meta">(' . h(gear($g)) . ')</span>' : '') . '<br>Packed ' . h(date('M j, Y', strtotime($g['repack']))) . ', due ' . h(date('M j, Y', strtotime($due)))
            . ' <span class="' . ($left < 0 ? 'bad' : ($left <= 30 ? 'warn' : 'meta')) . '">(' . ($left < 0 ? abs($left) . ' days overdue' : $left . ' days left') . ')</span>';
    } ?>
<tr><td><?= h($s['name']) ?></td><td><a href="mailto:<?= h($s['email']) ?>"><?= h($s['email']) ?></a></td><td><?= $status ?></td><td><?= h(date('M j, Y', strtotime($s['created']))) ?></td><td><?= implode('<br>', $rl) ?: '<span class="meta">none</span>' ?></td></tr>
<?php endforeach; if ($subs === null) echo '<tr><td colspan="5" class="bad">Could not open the reminders database.</td></tr>'; elseif (!$subs) echo '<tr><td colspan="5" class="meta">No signups yet.</td></tr>'; ?>
</table></div>

<h2 id="riggers">Rigger portal</h2>
<?php if ($rgMsg !== ''): ?><p class="box ok"><?= h($rgMsg) ?></p><?php endif; ?>
<p class="meta">Riggers sign up at <a href="https://www.skymanuals.com/riggers/">/riggers/</a>. Check their certificate number (for example in the FAA Airmen Inquiry) before you approve. Approved riggers sign in with an emailed link. Only they see their customers; this list shows counts only.</p>
<div class="box"><table><tr><th>Rigger</th><th>Certificate and seal</th><th>Loft</th><th>Status</th><th class="n">Customers</th><th class="n">Reminders on</th><th class="n">Rigs</th><th>Signed up</th><th></th></tr>
<?php foreach ($rgList ?: [] as $g):
    $stt = $g['status'] === 'approved' ? '<span class="ok">Approved</span>' : ($g['status'] === 'pending' ? '<span class="warn">Waiting for you</span>' : '<span class="bad">Off</span>'); ?>
<tr><td><b><?= h($g['name']) ?></b><br><a href="mailto:<?= h($g['email']) ?>"><?= h($g['email']) ?></a><?= $g['phone'] ? '<br>' . h($g['phone']) : '' ?></td>
<td><?= h($g['cert']) ?> <?= h($g['seal']) ?><?= $g['ratings'] ? '<br><span class="meta">' . h($g['ratings']) . '</span>' : '' ?></td><td><?= h($g['loft']) ?><br><span class="meta"><?= h($g['city']) ?></span></td>
<td><?= $stt ?></td><td class="n"><?= n($g['nc']) ?></td><td class="n"><?= n($g['non']) ?></td><td class="n"><?= n($g['nr']) ?></td><td><?= h(date('M j, Y', strtotime($g['created']))) ?></td>
<td><form method="post" action="?days=<?= h($r) ?>"><input type="hidden" name="rid" value="<?= (int)$g['id'] ?>">
<?php if ($g['status'] !== 'approved'): ?><button name="rg" value="approve">Approve</button><?php else: ?><button name="rg" value="off">Switch off</button><?php endif; ?></form></td></tr>
<?php endforeach; if ($rgList === null) echo '<tr><td colspan="9" class="meta">The rigger portal is not installed on this server yet.</td></tr>'; elseif (!$rgList) echo '<tr><td colspan="9" class="meta">No riggers yet.</td></tr>'; ?>
</table></div>

<h2 id="locator">Rigger locator</h2>
<p class="meta">Riggers list themselves at <a href="https://www.skymanuals.com/riggers/find/add/">/riggers/find/add/</a>; the map is <a href="https://www.skymanuals.com/riggers/find/">/riggers/find/</a>. A listing shows on the map once the rigger confirmed their email and you approved it. Check the certificate first, for example in the <a href="https://amsrvs.registry.faa.gov/airmeninquiry/" target="_blank" rel="noopener">FAA Airmen Inquiry</a>. Riggers already approved in the rigger portal go live without waiting.</p>
<div class="box"><table><tr><th>Rigger</th><th>Certificate</th><th>Where</th><th>Contact shown</th><th>Status</th><th>Listed</th><th></th></tr>
<?php foreach ($rlList ?: [] as $g):
    $stt = $g['status'] === 'off' ? '<span class="bad">Off</span>' : ($g['status'] === 'approved' ? ($g['confirmed'] ? '<span class="ok">On the map</span>' : '<span class="warn">Approved, email not confirmed</span>')
         : ($g['confirmed'] ? '<span class="warn">Waiting for you</span>' : '<span class="meta">Email not confirmed yet</span>')); ?>
<tr><td><b><?= h($g['name']) ?></b> <span class="meta"><?= h($g['rating']) ?></span><?= $g['business'] !== '' ? '<br>' . h($g['business']) : '' ?><br><a href="mailto:<?= h($g['email']) ?>"><?= h($g['email']) ?></a><?= $g['rigger_id'] ? '<br><span class="meta">rigger portal user</span>' : '' ?></td>
<td><?= h($g['cert']) ?></td><td><?= h($g['city'] . ', ' . $g['state']) ?><?= $g['dz'] !== '' ? '<br><span class="meta">' . h($g['dz']) . '</span>' : '' ?></td>
<td><?= h($g['phone']) ?><?= $g['show_email'] ? '<br>email shown' : '' ?><?= $g['website'] !== '' ? '<br>' . h($g['website']) : '' ?></td>
<td><?= $stt ?></td><td><?= h(date('M j, Y', strtotime($g['created']))) ?></td>
<td><form method="post" action="?days=<?= h($r) ?>"><input type="hidden" name="lid" value="<?= (int)$g['id'] ?>">
<?php if ($g['status'] !== 'approved'): ?><button name="rl" value="approve">Approve</button><?php else: ?><button name="rl" value="off">Switch off</button><?php endif; ?> <button name="rl" value="delete">Delete</button></form></td></tr>
<?php endforeach; if ($rlList === null) echo '<tr><td colspan="7" class="meta">The rigger locator is not installed on this server yet.</td></tr>'; elseif (!$rlList) echo '<tr><td colspan="7" class="meta">No listings yet.</td></tr>'; ?>
</table></div>
<h3>Unclaimed listings removed or claimed</h3>
<p class="meta">Orange pins are rigging businesses we added from their own websites (src/riggers-unclaimed.json in the site code). Anyone can take one off the map with its "Claim or remove" link; it goes at once and you get an email. A claimed one is hidden once the claiming rigger's own listing is on the map. Restore puts it back.</p>
<div class="box"><table><tr><th>Listing id</th><th>What happened</th><th>When</th><th></th></tr>
<?php foreach ($rlHidden as $hh): ?>
<tr><td><?= h($hh['uid']) ?></td><td><?= $hh['kind'] === 'removed' ? '<span class="bad">Removed by its link</span>' : 'Claimed by listing #' . (int)$hh['listing_id'] ?></td><td><?= h(date('M j, Y', strtotime($hh['created']))) ?></td>
<td><form method="post" action="?days=<?= h($r) ?>"><input type="hidden" name="uid" value="<?= h($hh['uid']) ?>"><button name="rlu" value="restore">Restore</button></form></td></tr>
<?php endforeach; if (!$rlHidden) echo '<tr><td colspan="4" class="meta">None. Every unclaimed listing is on the map.</td></tr>'; ?>
</table></div>

<h2 id="suggestions">Suggestions</h2>
<p class="meta">From the form at <a href="https://www.skymanuals.com/suggest/">/suggest/</a>. Each one is also emailed to suggestions@skymanuals.com. Name and email are optional; reply only to people who left an email.</p>
<div class="box"><table><tr><th>When</th><th>About</th><th>Suggestion</th><th>From</th><th>Status</th><th></th></tr>
<?php foreach ($sgList ?: [] as $g): ?>
<tr><td><?= h(date('M j, Y g:i a', strtotime($g['created']))) ?></td><td><?= h(SG_TOPICS[$g['topic']] ?? $g['topic']) ?><?= $g['page'] !== '' ? '<br><span class="meta">from ' . h($g['page']) . '</span>' : '' ?></td>
<td><?= nl2br(h($g['message'])) ?></td><td><?= h($g['name'] !== '' ? $g['name'] : 'No name') ?><?= $g['email'] !== '' ? '<br><a href="mailto:' . h($g['email']) . '?subject=' . rawurlencode('Your SkyManuals.com suggestion') . '">' . h($g['email']) . '</a>' : '<br><span class="meta">no email</span>' ?></td>
<td><?= $g['status'] === 'new' ? '<span class="warn">New</span>' : '<span class="ok">Done</span>' ?><?= ($g['emailed'] ?? '') !== '' ? '<br><span class="meta">emailed ' . h(date('M j', strtotime($g['emailed']))) . '</span>' : '' ?></td>
<td><form method="post" action="?days=<?= h($r) ?>"><input type="hidden" name="sid" value="<?= (int)$g['id'] ?>">
<?php if ($g['status'] === 'new'): ?><button name="sg" value="done">Mark done</button><?php if ($g['email'] !== '' && ($g['emailed'] ?? '') === ''): ?> <button name="sg" value="done_mail" title="Marks it done and emails them once that it is live">Done, email them</button><?php endif; ?><?php else: ?><button name="sg" value="new">Reopen</button><?php endif; ?> <button name="sg" value="delete">Delete</button></form><?php if ($idList !== null): ?><form method="post" action="?days=<?= h($r) ?>"><button name="sg_idea" value="<?= (int)$g['id'] ?>" title="Makes a draft card you can tidy, then publish">Put on ideas board</button></form><?php endif; ?></td></tr>
<?php endforeach; if ($sgList === null) echo '<tr><td colspan="6" class="meta">The suggestion form is not installed on this server yet.</td></tr>'; elseif (!$sgList) echo '<tr><td colspan="6" class="meta">No suggestions yet.</td></tr>'; ?>
</table></div>

<h2 id="pins">Pinned on the homepage</h2>
<p class="meta">Shows at the top of the homepage &ldquo;Recently Updated&rdquo; box, marked Pinned, until the date you pick (it drops off after that day). Shows the moment you save, no deploy needed. To link part of the text, write it like <code>[Vote on DZ gear management](/ideas/#idea-1)</code>; or put one link in the Link box to link the whole line.</p>
<?php if ($pnList === null): ?><p class="meta">Pins are not installed on this server yet.</p><?php else: ?>
<?php if ($pnErr !== ''): ?><p class="warn"><?= h($pnErr) ?></p><?php endif; ?>
<div class="box"><table><tr><th>Text</th><th>Link (optional)</th><th>Pinned until</th><th></th></tr>
<?php $today = pn_today(); foreach ($pnList as $p): ?>
<tr><td><form method="post" action="?days=<?= h($r) ?>" id="pn<?= (int)$p['id'] ?>"><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>"><textarea name="text" rows="2" cols="60" maxlength="400"><?= h($p['text']) ?></textarea></form></td>
<td><input form="pn<?= (int)$p['id'] ?>" name="url" value="<?= h($p['url']) ?>" size="24"></td>
<td><input form="pn<?= (int)$p['id'] ?>" type="date" name="until" value="<?= h($p['until']) ?>"><?= $p['until'] < $today ? '<br><span class="meta">ended, not shown</span>' : '<br><span class="ok">showing</span>' ?></td>
<td><button form="pn<?= (int)$p['id'] ?>" name="pin_act" value="save">Save</button> <button form="pn<?= (int)$p['id'] ?>" name="pin_act" value="delete">Unpin</button></td></tr>
<?php endforeach; if (!$pnList) echo '<tr><td colspan="4" class="meta">Nothing pinned right now.</td></tr>'; ?>
</table></div>
<h3>Pin something from Recently Updated</h3>
<p class="meta">The newest entries from the homepage box (src/updates.json). Pinning one moves it to the top: the homepage hides its own dated row while it is pinned, so it never shows twice.</p>
<div class="box"><table><tr><th>Date</th><th>Entry</th><th>Pin until</th><th></th></tr>
<?php $pnKeys = array_column(array_filter($pnList, function ($p) use ($today) { return $p['until'] >= $today; }), 'ukey');
$pnUntil = (new DateTime('+14 days', new DateTimeZone('America/Phoenix')))->format('Y-m-d');
foreach ($SM_UPDATES as $i => $u): ?>
<tr><td><?= h($u['date']) ?></td><td><?= h(preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $u['text'])) ?></td>
<?php if (in_array($u['k'], $pnKeys, true)): ?><td colspan="2"><span class="ok">pinned</span> (edit or unpin it above)</td>
<?php else: ?><td><form method="post" action="?days=<?= h($r) ?>" id="pu<?= $i ?>"><input type="hidden" name="pid" value="0"><input type="hidden" name="ukey" value="<?= h($u['k']) ?>"><input type="hidden" name="text" value="<?= h($u['text']) ?>"><input type="hidden" name="url" value="<?= h($u['url']) ?>"><input type="date" name="until" value="<?= h($pnUntil) ?>"></form></td>
<td><button form="pu<?= $i ?>" name="pin_act" value="save">Pin</button></td><?php endif; ?></tr>
<?php endforeach; ?>
</table></div>
<h3>Or type your own</h3>
<p class="meta">For a feature or note that is not in Recently Updated.</p>
<div class="box"><table><tr><th>Text</th><th>Link (optional)</th><th>Pinned until</th><th></th></tr>
<tr><td><form method="post" action="?days=<?= h($r) ?>" id="pn0"><input type="hidden" name="pid" value="0"><textarea name="text" rows="2" cols="60" maxlength="400" placeholder="New: the ideas board. Vote on what we build next"></textarea></form></td>
<td><input form="pn0" name="url" size="24" placeholder="/ideas/"></td>
<td><input form="pn0" type="date" name="until" value="<?= h($pnUntil) ?>"></td>
<td><button form="pn0" name="pin_act" value="save">Pin it</button></td></tr>
</table></div>
<?php endif; ?>

<h2 id="ideas">Ideas board</h2>
<p class="meta">Public at <a href="https://www.skymanuals.com/ideas/">/ideas/</a>. Only published cards and approved &ldquo;Yes, and&rdquo; additions show there. A card made from a suggestion starts as a draft: tidy the wording, then publish. &ldquo;Publish and email them&rdquo; tells the person who sent it (once; their name and email never show on the board).</p>
<?php if ($idList === null): ?><p class="meta">The ideas board is not installed on this server yet.</p><?php else: ?>
<?php if ($yaNew): ?><h3>&ldquo;Yes, and&rdquo; waiting for you</h3><div class="box"><table><tr><th>On</th><th>Addition (edit before showing if you like)</th><th>From</th><th></th></tr>
<?php $titles = array_column($idList, 'title', 'id'); foreach ($yaNew as $ideaId => $list): foreach ($list as $a): ?>
<tr><td><?= h($titles[$ideaId] ?? 'deleted idea') ?><br><span class="meta"><?= h(date('M j, g:i a', strtotime($a['created']))) ?></span></td>
<td><form method="post" action="?days=<?= h($r) ?>" id="ya<?= (int)$a['id'] ?>"><input type="hidden" name="aid" value="<?= (int)$a['id'] ?>"><textarea name="message" rows="3" cols="50"><?= h($a['message']) ?></textarea></form></td>
<td><?= h($a['name'] !== '' ? $a['name'] : 'No name') ?></td>
<td><button form="ya<?= (int)$a['id'] ?>" name="ya_act" value="show">Approve and show</button> <button form="ya<?= (int)$a['id'] ?>" name="ya_act" value="delete">Delete</button></td></tr>
<?php endforeach; endforeach; ?></table></div><?php endif; ?>
<h3>New idea</h3>
<div class="box"><form method="post" action="?days=<?= h($r) ?>" class="idf"><input type="hidden" name="iid" value="0">
<label>Title <input name="title" maxlength="120" size="60" required></label><br>
<label>Description<br><textarea name="body" rows="3" cols="70"></textarea></label><br>
<label>Status <select name="status"><?php foreach (ID_STATUS as $k => $v): ?><option value="<?= h($k) ?>"><?= h($v) ?></option><?php endforeach; ?></select></label>
<label>Link (optional) <input name="link" size="30" placeholder="/myrig/"></label><br>
<button name="id_act" value="save">Save as draft</button> <button name="id_act" value="save_publish">Save and publish</button></form></div>
<h3>Cards</h3>
<div class="box"><table><tr><th>Card</th><th class="n">Votes</th><th></th></tr>
<?php foreach ($idList as $i): $iid = (int)$i['id']; ?>
<tr id="idea-<?= $iid ?>"><td><form method="post" action="?days=<?= h($r) ?>" id="if<?= $iid ?>"><input type="hidden" name="iid" value="<?= $iid ?>">
<?= $i['visible'] ? '<span class="ok">Published</span>' : '<span class="warn">Draft (not public)</span>' ?><?= $i['sid'] ? ' <span class="meta">from suggestion #' . (int)$i['sid'] . ($i['emailed'] !== '' ? ', emailed ' . h(date('M j', strtotime($i['emailed']))) : '') . '</span>' : '' ?><br>
<input name="title" value="<?= h($i['title']) ?>" maxlength="120" size="60"><br>
<textarea name="body" rows="3" cols="70"><?= h($i['body']) ?></textarea><br>
<select name="status"><?php foreach (ID_STATUS as $k => $v): ?><option value="<?= h($k) ?>"<?= $k === $i['status'] ? ' selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
<input name="link" value="<?= h($i['link']) ?>" size="30" placeholder="link (optional)">
<?php $shown = $yaShown[$iid] ?? []; if ($shown): ?><br><span class="meta"><?= count($shown) ?> &ldquo;yes, and&rdquo; shown</span><?php foreach ($shown as $a): ?><br><span class="meta">&middot; <?= h(mb_strimwidth($a['message'], 0, 90, '...')) ?></span> <button name="ya_act" value="hide" form="yh<?= (int)$a['id'] ?>">Take down</button><?php endforeach; endif; ?>
</form><?php foreach ($shown as $a): ?><form method="post" action="?days=<?= h($r) ?>" id="yh<?= (int)$a['id'] ?>"><input type="hidden" name="aid" value="<?= (int)$a['id'] ?>"></form><?php endforeach; ?></td>
<td class="n"><?= (int)$i['votes'] ?></td>
<td><button form="if<?= $iid ?>" name="id_act" value="save">Save</button>
<?php if (!$i['visible']): ?> <button form="if<?= $iid ?>" name="id_act" value="save_publish">Save and publish</button><?php if (id_can_mail($i)): ?> <button form="if<?= $iid ?>" name="id_act" value="save_publish_mail" title="Publishes and emails the person who suggested it, once">Publish and email them</button><?php endif; ?><?php else: ?> <button form="if<?= $iid ?>" name="id_act" value="hide">Unpublish</button><?php endif; ?>
 <button form="if<?= $iid ?>" name="id_act" value="delete">Delete</button></td></tr>
<?php endforeach; if (!$idList) echo '<tr><td colspan="3" class="meta">No ideas yet. Add one above, or use &ldquo;Put on ideas board&rdquo; on a suggestion.</td></tr>'; ?>
</table></div>
<?php endif; ?>

<h2>Behind the scenes</h2>
<div class="box"><table>
<tr><td>Stats job (hourly)</td><td><code><?= h($statsRun) ?></code></td></tr>
<tr><td>Reminder emails job (daily)</td><td><code><?= h($remRun) ?></code></td></tr>
<tr><td>Site version deployed</td><td><code><?= h($deployed) ?></code></td></tr>
<tr><td>PHP version</td><td><code><?= h(PHP_VERSION) ?></code><?= version_compare(PHP_VERSION, '8.1', '<') ? ' <span class="warn">old, upgrade in cPanel MultiPHP Manager when you can</span>' : '' ?></td></tr>
</table></div>
<p class="meta">This page is private (cPanel Directory Privacy). Counts come from the web server's own logs, so they include people who open a PDF straight from Google. Google Analytics and Microsoft Clarity have more detail about visits.</p>
</main></body></html>
