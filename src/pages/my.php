<?php
// /my/ : a person's SkyManuals.com dashboard. The same sign-in as My Rig.
// Pick the roles you hold; each one adds its panel: Jumper (rigs at a glance), Demo (My demo jumps),
// and quick links for every role. Everyone gets USPA membership and rating dates, with email reminders.
require '/home/skymanuals/reminders/account.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // never leak this page's address
const MY_LINKS = '/*ROLES_JSON*/';   // the role menu's links, written by src/build.py

// Links in emails go through /myrig/ (a sign-in button; each link works once, within 24 hours). An old ?t= link
// never signs in here: /myrig/ offers to email a fresh one.
if (isset($_GET['t'])) { header('Location: /myrig/?' . http_build_query(['t' => (string)$_GET['t']]), true, 303); exit; }
$a = (string)($_POST['a'] ?? '');
$t = rm_remembered();   // who is signed in: this device's session only
$p = person_from($t);
if (!$p && isset($_COOKIE[RM_COOKIE])) rm_remember('');
$s = ac_sub_of($p);
$msg = ''; $err = '';
function go($u) { header('Location: ' . $u, true, 303); exit; }
$same = rm_same_origin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$same) $err = 'That form did not come from this page.';
    elseif ($a === 'start') {
        $em = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!empty($_POST['website'])) $msg = 'Check your email.';
        elseif (!filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($em) > 120) $err = 'Please enter a valid email address.';
        elseif (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 6, 3600, 'signin') || !rm_rate_ok($em, 3, 86400, 'signin-to')) $err = 'We already sent a few of these. Please check your inbox and spam folder, or try again later.';
        else {
            ac_start($em, 'there', $_POST['roles'] ?? []);   // roles apply to a new account only; the name is asked on the dashboard
            rm_log(null, 'dashboard link requested');
            $msg = 'Check your email: we sent you a sign-in link for your dashboard. It works once, within ' . RM_LINK_HOURS . ' hours, and keeps that device signed in for 24 hours.';
        }
    } elseif (!$s) $err = 'Please sign in again: sign-ins last 24 hours.';
    elseif ($a === 'roles') {
        if (isset($_POST['name']) && ($nm = rm_clean_text($_POST['name'], 60)) !== '') ac_set_name($s, $nm);
        ac_set_roles($s, $_POST['roles'] ?? []); go('/my/?ok=roles');
    }
    elseif ($a === 'rating') {
        if (!ac_rating_save($s['id'], (int)($_POST['id'] ?? 0), ($_POST['label'] ?? '') === 'other' ? ($_POST['label_other'] ?? '') : ($_POST['label'] ?? ''), (string)($_POST['expires'] ?? '')))
            $err = 'Please pick or type the rating, and use a real date.';
        else go('/my/?ok=rating#ratings');
    } elseif ($a === 'ratings') {   // several at once, from a card scan
        $n = 0;
        foreach ((array)($_POST['r'] ?? []) as $r) if (!empty($r['use']) && ac_rating_save($s['id'], 0, (string)($r['label'] ?? ''), (string)($r['expires'] ?? ''))) $n++;
        go('/my/?ok=scan&n=' . $n . '#ratings');
    } elseif ($a === 'rating_del') { ac_rating_del($s['id'], (int)($_POST['id'] ?? 0)); go('/my/?ok=gone#ratings'); }
    elseif ($a === 'claim') {
        $u = parse_url(trim((string)($_POST['link'] ?? '')), PHP_URL_QUERY); parse_str((string)$u, $q);
        $b = tb_get((string)($q['b'] ?? ''));
        if ($b && tb_can_edit($b, (string)($q['k'] ?? ''))) { $b['owner_sub'] = (int)tb_q('SELECT owner_sub FROM team_briefs WHERE id = ?', [$b['id']])->fetchColumn(); ac_claim($s, $b); go('/my/?ok=claimed#demo'); }
        $err = 'That isn\'t a briefing edit link. Paste the private link from the email you got when you made it (it has &k= in it).';
    } elseif ($a === 'signout_all') { rm_sign_out_everywhere($p); go('/myrig/?out=all');
    } elseif ($a === 'delete' && ($_POST['confirm'] ?? '') === 'DELETE') { ac_delete_account($s); rm_remember(''); ac_roles_cookie([]); go('/my/?ok=deleted'); }
}
$OKS = ['roles' => 'Saved. Your dashboard and the role menu at the top of every page now put your roles first.', 'rating' => 'Saved. We\'ll email you 60, 30 and 7 days before.',
        'gone' => 'Removed.', 'claimed' => 'Added to My demo jumps.', 'deleted' => 'Your account and everything in it is deleted.'];
if (isset($_GET['ok'], $OKS[$_GET['ok']])) $msg = $OKS[$_GET['ok']];
if (($_GET['ok'] ?? '') === 'scan') $msg = (int)($_GET['n'] ?? 0) . ' date' . ((int)($_GET['n'] ?? 0) === 1 ? '' : 's') . ' saved from your card. Check them below.';

$view = '<h1>My SkyManuals</h1>' . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . ' <a href="/suggest/?topic=help&amp;from=/my/">Get help</a></p>' : '');
$roleBoxes = function ($have) {
    $o = '<div class="my-roles">';
    foreach (AC_ROLES as $r) $o .= '<label class="my-role"><input type="checkbox" name="roles[]" value="' . rm_h($r) . '"' . (in_array($r, $have, true) ? ' checked' : '') . '> ' . rm_h($r) . '</label>';
    return $o . '</div>';
};

if (!$s) {
    $view .= '<p>One free sign-in for everything you keep here: your rigs and repack dates, your USPA membership and rating expirations (with reminders before they lapse), your demo jumps, and quick links for every rating you hold.</p>'
        . '<form method="post" action="/my/" class="rm-box" id="signin"><input type="hidden" name="a" value="start"><h2>Sign in</h2>'
        . '<p class="meta">Just your email, no password. We email you a sign-in link that works once, within ' . RM_LINK_HOURS . ' hours. Press its button and that device stays signed in for 24 hours. New here? The same link makes your free account.</p>'
        . '<div class="rm-fields"><label>Email <input type="email" name="email" maxlength="120" autocomplete="email" required></label></div>'
        . '<p><b>What do you do?</b> Pick all that apply: your dashboard and the menus on every page are set up around them. Already have an account? You can skip this.</p>' . $roleBoxes([])
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">Email me a sign-in link</button></form>'
        . '<p class="meta">Already get repack reminders, or does your rigger keep your records here? Use the same email: it is the same account. <a href="/privacy/">Privacy</a></p>';
} else {
    $roles = ac_roles($s);
    ac_roles_cookie($roles);
    $links = json_decode(MY_LINKS, true) ?: [];
    $noName = in_array(trim((string)$s['name']), ['', 'there'], true);
    $view .= '<p class="meta">Signed in as ' . rm_h($noName ? $s['email'] : $s['name']) . '. <a href="/myrig/">My Rig</a> &middot; <a href="/signout/">Log out</a></p>';
    $signoutAll = '<form method="post" action="/my/"><input type="hidden" name="a" value="signout_all"><p class="meta">Lost a phone, or signed in somewhere you shouldn\'t have? <button class="rg-link">Sign out everywhere</button> ends every signed-in device and every sign-in link not used yet.</p></form>';
    // what they do
    $view .= '<details class="rm-box my-pick"' . ($roles && !$noName ? '' : ' open') . '><summary><b>' . ($noName ? 'Welcome! Tell us a little about you' : 'What do you do?') . '</b> ' . ($roles ? rm_h(implode(', ', $roles)) : 'Pick your roles') . '</summary>'
        . '<form method="post" action="/my/"><input type="hidden" name="a" value="roles">'
        . ($noName ? '<div class="rm-fields"><label>First name <span class="meta">(optional, for your reminder emails)</span> <input type="text" name="name" maxlength="60" autocomplete="given-name"></label></div><p><b>What do you do?</b> Pick all that apply.</p>' : '')
        . '<p class="meta">Each role adds its tools to this page, and puts its menu first at the top of every page.</p>'
        . $roleBoxes($roles) . '<button class="rm-btn ok">Save</button></form></details>';
    $order = $roles ?: [];

    // ---- Jumper: rigs at a glance ----
    if (in_array('Jumper', $order, true) || !$order) {
        $rows = [];
        foreach (rm_rigs($s['id']) as $r) { $lk = rg_linked_rig($s, $r); if (!$lk) $rows[] = [$r['label'], $r['repack'], '']; }
        foreach (person_recs(['s' => $s, 'via' => null, 'email' => rg_norm_email($s['email'])]) as $x) foreach ($x['rigs'] as $g) $rows[] = [$g['label'], $g['repack'], rg_first_name($x['r'])];
        $view .= '<section class="my-panel" id="jumper"><h2>&#129666; My rigs</h2>';
        if (!$rows) $view .= '<p>No rigs yet. <a href="/myrig/">Add your rig</a> for repack reminders, your manuals and every service bulletin that mentions your gear.</p>';
        else {
            $view .= '<ul class="my-list">';
            foreach ($rows as [$l, $rp, $by]) {
                $d = rm_valid_date($rp) ? rm_days_left($rp) : null;
                $view .= '<li><b>' . rm_h($l) . '</b> ' . ($d === null ? '<span class="meta">no repack date</span>' : '<span class="my-chip ' . ($d < 0 ? 'over' : ($d <= 30 ? 'warn' : 'ok')) . '">' . ($d < 0 ? 'Overdue ' . -$d . ' days' : $d . ' days left') . '</span> <span class="meta">due ' . rm_h(rm_due($rp)->format('M j, Y')) . '</span>')
                    . ($by !== '' ? ' <span class="meta">&middot; ' . rm_h($by) . ' keeps the data card</span>' : '') . '</li>';
            }
            $view .= '</ul><p><a href="/myrig/">Open My Rig</a>: gear, manuals, service bulletins and riggers.</p>';
        }
        $view .= '</section>';
    }

    // ---- USPA membership and ratings: everyone ----
    $rs = ac_ratings($s['id']);
    $view .= '<section class="my-panel" id="ratings"><h2>&#127941; Membership and ratings</h2><p class="meta">Expiration dates, with an email 60, 30 and 7 days before each one. Renew at <a href="https://www.uspa.org/me">USPA</a>.</p>';
    if ($rs) {
        $view .= '<table class="my-rt"><tr><th>What</th><th>Expires</th><th></th></tr>';
        foreach ($rs as $r) {
            $d = ac_days_to($r['expires']);
            $view .= '<tr><td>' . rm_h($r['label']) . '</td><td>' . ($r['expires'] !== '' ? rm_h((new DateTime($r['expires']))->format('M j, Y')) . ' <span class="my-chip ' . ($d < 0 ? 'over' : ($d <= 30 ? 'warn' : 'ok')) . '">' . ($d < 0 ? 'Expired' : $d . ' days') . '</span>' : '<span class="meta">no date</span>') . '</td>'
                . '<td><details class="my-ed"><summary>Edit</summary><form method="post" action="/my/"><input type="hidden" name="a" value="rating"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><input type="hidden" name="label" value="' . rm_h($r['label']) . '">'
                . '<label>Expires <input type="date" name="expires" value="' . rm_h($r['expires']) . '"></label> <button class="rm-btn">Save</button></form>'
                . '<form method="post" action="/my/"><input type="hidden" name="a" value="rating_del"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="rg-link">Remove</button></form></details></td></tr>';
        }
        $view .= '</table>';
    }
    $opts = '<option value="">Choose</option>';
    foreach (AC_RATINGS as $x) $opts .= '<option>' . rm_h($x) . '</option>';
    $view .= '<datalist id="my-rl">' . str_replace('<option value="">Choose</option>', '', $opts) . '</datalist>';
    $view .= '<form method="post" action="/my/" class="my-add"><input type="hidden" name="a" value="rating"><span class="rg-mk"><label>Add <select name="label">' . $opts . '<option value="other" class="rg-o">Something else (type it)</option></select></label>'
        . '<input type="text" class="rg-other" name="label_other" maxlength="80" placeholder="What it is"></span> <label>Expires <input type="date" name="expires" required></label> <button class="rm-btn ok">Add</button></form>'
        . '<details class="my-scan" id="scan"><summary><b>Read the dates from my USPA card</b></summary>'
        . '<p class="meta">Choose a photo or screenshot of your USPA membership card, or the PDF. We read it <b>right here on your device</b>: the card is never uploaded or kept. Then check the dates before you save them.</p>'
        . '<input type="file" id="my-card" accept="image/*,application/pdf"> <span id="my-scan-st" class="meta" role="status"></span>'
        . '<form method="post" action="/my/" id="my-scan-form" class="hidden"><input type="hidden" name="a" value="ratings"><div id="my-scan-rows"></div><button class="rm-btn ok">Save these dates</button></form></details></section>';

    // ---- Demo: My demo jumps ----
    if (in_array('Demo', $order, true)) {
        $js = ac_jumps($s['id']); $today = gmdate('Y-m-d');
        $view .= '<section class="my-panel" id="demo"><h2>&#129666; My demo jumps</h2>'
            . '<p><a class="rm-btn ok" href="/winds/demo/">Plan a new jump</a> <span class="meta">The planner\'s "Save to my demo jumps" makes the team briefing and keeps it here.</span></p>';
        $up = array_filter($js, function ($j) use ($today) { return $j['day'] === '' || $j['day'] >= $today; });
        $past = array_filter($js, function ($j) use ($today) { return $j['day'] !== '' && $j['day'] < $today; });
        $row = function ($j) {
            $d = $j['d'];
            return '<li><a href="/winds/demo/team/?b=' . rm_h($j['id']) . '&amp;k="><b>' . rm_h($d['title'] ?? 'Demo jump') . '</b></a> <span class="meta">' . ($j['day'] !== '' ? rm_h((new DateTime($j['day']))->format('D, M j, Y')) : 'no date yet')
                . (($d['place'] ?? '') !== '' ? ' &middot; ' . rm_h($d['place']) : '') . '</span> '
                . '<form method="post" action="/winds/demo/team/" class="t-inline"><input type="hidden" name="b" value="' . rm_h($j['id']) . '"><input type="hidden" name="k" value=""><input type="hidden" name="a" value="copy"><button class="rg-link">Copy for a new date</button></form></li>';
        };
        $view .= '<h3>Coming up</h3>' . ($up ? '<ul class="my-list">' . implode('', array_map($row, array_reverse(array_values($up)))) . '</ul>' : '<p class="meta">Nothing planned yet.</p>');
        if ($past) $view .= '<details><summary>Past jumps (' . count($past) . ')</summary><ul class="my-list">' . implode('', array_map($row, array_values($past))) . '</ul></details>';
        $view .= '<details><summary>Add a briefing you made before</summary><form method="post" action="/my/"><input type="hidden" name="a" value="claim"><label>Its private edit link <input type="text" name="link" inputmode="url" autocapitalize="off" placeholder="https://www.skymanuals.com/winds/demo/team/?b=...&amp;k=..."></label> <button class="rm-btn">Add</button></form></details>'
            . '<p class="meta">Saved jumps stay here after the jump. Uploaded files are removed from our server ' . AC_FILE_DAYS . ' days after the jump, and we email you a copy first.</p></section>';
    }

    // ---- quick links for each role ----
    foreach ($order as $r) {
        if (!isset($links[$r])) continue;
        $view .= '<section class="my-panel my-links"><h2>' . rm_h($r) . '</h2><ul>';
        foreach ($links[$r] as [$u, $l]) $view .= '<li><a href="' . rm_h($u) . '"' . (strpos($u, 'http') === 0 ? ' target="_blank" rel="noopener"' : '') . '>' . rm_h($l) . '</a></li>';
        $view .= '</ul></section>';
    }

    $view .= $signoutAll;
    $view .= '<details class="my-del"><summary>Delete my account</summary><form method="post" action="/my/"><input type="hidden" name="a" value="delete">'
        . '<p class="meta">Deletes your account, your rigs and reminders, your ratings and your saved demo jumps (team links stop working). Riggers keep their own records. Type DELETE to confirm.</p>'
        . '<input type="text" name="confirm" autocomplete="off" aria-label="Type DELETE"> <button class="rm-btn stop">Delete everything</button></form></details>';
}
?>
<!-- MY_BODY -->
