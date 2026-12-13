<?php
// /signout/ : log out on this device, jumper and rigger alike. Clears the private-link memory, ends any rigger
// session and drops the site-wide "signed in" flags, then says so. Nothing else is stored or changed.
require '/home/skymanuals/reminders/riggers.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
rg_sign_out();
rm_remember('');
$view = '<h1>You\'re logged out</h1><p>This device no longer remembers your rigs or your rigger portal sign-in.</p>'
    . '<p><a href="/reminders/">Open my rigs</a> (we email you a fresh link) &middot; <a href="/riggers/">Rigger sign in</a> &middot; <a href="/">Back to the manuals</a></p>';
?>
<!-- SIGNOUT_BODY -->
