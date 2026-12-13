<?php
// /riggers/you/?t=TOKEN[&a=yes|unsub] : the link riggers' emails carry. A jumper has one page, /reminders/,
// that shows their own rigs and every rigger's records together, so this sends them there.
// Only the one-click unsubscribe that mail apps POST here (RFC 8058) is handled on this address.
require '/home/skymanuals/reminders/riggers.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
$t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$a = (string)($_GET['a'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['List-Unsubscribe'])) {
    $c = rg_customer_by_token($t);
    if ($c) { rg_q('UPDATE rg_customers SET unsubscribed = 1, updated = ? WHERE id = ?', [gmdate('c'), $c['id']]); rm_log(null, 'rigger customer ' . $c['id'] . ' unsubscribed'); }
    echo 'Unsubscribed'; exit;
}
$q = preg_match('/^[a-f0-9]{40}$/', $t) ? '?t=' . $t . (in_array($a, ['yes', 'unsub'], true) ? '&a=' . $a : '') : '';
header('Location: /reminders/' . $q, true, 303);
exit;
?>
<!-- RIGGERS_BODY -->
