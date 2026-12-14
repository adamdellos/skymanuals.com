<?php
// /signout/ : log out on this device, jumper and rigger alike. Clears the private-link memory, ends any rigger
// session and drops the site-wide "signed in" flags, then says so. Nothing else is stored or changed.
require '/home/skymanuals/reminders/riggers.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
// Only from this site (its Log out links) or a typed address; another site can't sign people out by embedding this page.
$sfs = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
$ok = $_SERVER['REQUEST_METHOD'] === 'POST' ? rm_same_origin() : ($sfs === 'same-origin' || $sfs === 'none');
if (!$ok) {
    $view = '<h1>Log out?</h1><form method="post" action="/signout/"><button type="submit" class="btn">Log out on this device</button></form>';
    goto signout_done;
}
rg_sign_out();
rm_remember('');
$view = '<h1>You\'re logged out</h1><p>This device no longer remembers your rigs or your rigger portal sign-in.</p>'
    . '<p><a href="/myrig/">Open My Rig</a> (we email you a fresh link) &middot; <a href="/riggers/">Rigger sign in</a> &middot; <a href="/">Back to the manuals</a></p>';
signout_done:
?>
<!-- SIGNOUT_BODY -->
