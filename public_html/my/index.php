<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /my/ : a person's SkyManuals.com dashboard. The same sign-in as My Rig.
// Pick the roles you hold; each one adds its panel: Jumper (rigs at a glance), Demo (My demo jumps),
// and quick links for every role. Everyone gets USPA membership and rating dates, with email reminders.
require '/home/skymanuals/reminders/account.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // never leak this page's address
const MY_LINKS = '{"Jumper": [["/myrig/", "My Rig: repack dates, gear, manuals and bulletins"], ["/winds/", "Winds aloft"], ["/cutaway/", "Cutaway finder"], ["/dropzones/", "Find a dropzone"], ["/riggers/find/", "Find a rigger"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/b-canopy-piloting-proficiency-card/", "Canopy proficiency card (B license)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "Instructor": [["/manuals/uspa/instructional-rating-manual/", "Instructional Rating Manual (IRM)"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/", "Proficiency cards: AFF, Coach, Tandem and more"], ["/#cat-training", "Training manuals"], ["/safety/", "Load organizing and safety"], ["/winds/", "Winds aloft"], ["/start/", "Start Skydiving: send it to your students"], ["https://www.uspa.org/OCM", "USPA Online Course Manager (OCM)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "Examiner": [["https://www.uspa.org/OCM", "USPA Online Course Manager (OCM)"], ["/manuals/uspa/examiner-and-evaluator-manual/", "Examiner and Evaluator Manual (EEM)"], ["/manuals/uspa/instructional-rating-manual/", "Instructional Rating Manual (IRM)"], ["/manuals/uspa/proficiency-card-examiner/", "Examiner proficiency card"], ["/manuals/uspa/proficiency-card-irm-evaluation/", "IRM evaluation card"], ["/manuals/uspa/", "All proficiency cards"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "Rigger": [["/riggers/", "Rigger portal: customers, data cards, reminders"], ["/riggers/find/add/", "List your loft on the rigger locator"], ["/bulletins/", "Service bulletins and FAA ADs"], ["/manuals/", "Manuals by maker"], ["/manuals/faa/parachute-rigger-handbook/", "Parachute Rigger Handbook"], ["/manuals/faa/faa-parachute-rigger-practical-test-standards/", "Rigger Practical Test Standards"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "Pilot": [["/winds/", "Winds aloft"], ["/safety/", "Exit order and separation"], ["/winds/demo/", "Demo jump planner"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/dropzones/", "Dropzones"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "DZO": [["/dropzones/", "Dropzones"], ["/safety/", "Load organizing and safety"], ["/winds/demo/team/", "Demo team briefings"], ["/bulletins/", "Service bulletins and FAA ADs"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/riggers/", "Rigger portal for your loft"], ["/riggers/find/", "Find a rigger"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "S&TA": [["/manuals/uspa/sta-handbook/", "S&TA Handbook"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/safety/", "Load organizing and safety"], ["/bulletins/", "Service bulletins and FAA ADs"], ["/cutaway/", "Cutaway finder"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]], "Demo": [["/winds/demo/", "Demo jump planner: winds at time on target"], ["/winds/demo/team/", "Team briefings: one link for the whole team"], ["/winds/", "Winds aloft"], ["/manuals/uspa/proficiency-card-pro/", "PRO rating proficiency card"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"], ["/ideas/", "Vote on what we build next"]]}';   // the role menu's links, written by src/build.py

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
    $view .= '<section class="my-panel" id="ratings"><h2>&#127941; Membership and ratings</h2><p class="meta">Expiration dates, with an email 60, 30 and 7 days before each one. Renew at <a href="https://www.uspa.org/me" target="_blank" rel="noopener">USPA</a>.</p>';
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
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>My SkyManuals: Dashboard | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/my/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Your SkyManuals dashboard: rigs and repack dates, USPA membership and rating expirations, demo jumps and quick links for your ratings.">
<meta name="robots" content="noindex">
<meta property="og:url" content="https://www.skymanuals.com/my/">
<meta property="og:type" content="website">
<meta property="og:title" content="My SkyManuals: Dashboard | Sky Manuals">
<meta property="og:description" content="Your SkyManuals dashboard: rigs and repack dates, USPA membership and rating expirations, demo jumps and quick links for your ratings.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src 'self';
		default-src 'none';
		font-src 'self';
		form-action 'self';
		frame-src 'none';
		img-src 'self' data: blob:;
		manifest-src 'none';
		media-src 'self';
		object-src 'none';
		script-src 'self' 'wasm-unsafe-eval' 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline';
		script-src-elem 'self' 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef';
		script-src-attr 'none';
		style-src 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171' 'unsafe-inline';
		style-src-elem 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171';
		style-src-attr 'none';
		worker-src 'self';
	">



<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/base.html'); ?>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/css.html'); ?>

<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
		(function () {
		const mode = localStorage.getItem('mode') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
		if (mode === 'dark') document.documentElement.classList.add('dark');
		document.addEventListener('DOMContentLoaded', () => {
			const toggleBtn = document.getElementById('toggle');
			const mql = window.matchMedia('(prefers-color-scheme: dark)');
			const setMode = (isDark) => {
			document.documentElement.classList.toggle('dark', isDark);
			localStorage.setItem('mode', isDark ? 'dark' : 'light');
			toggleBtn.innerHTML = isDark ? '<img src="/media/moon.svg" alt="">' : '<img src="/media/sun.svg" alt="">';
			};
			mql.addListener(e => setMode(e.matches));
			toggleBtn.addEventListener('click', () => setMode(!document.documentElement.classList.contains('dark')));
			toggleBtn.innerHTML = mode === 'dark' ? '<img src="/media/moon.svg" alt="">' : '<img src="/media/sun.svg" alt="">';
		});
		})();
	</script>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/acct.html'); ?>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/search.html'); ?>
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		.rm-btn{font-family:Verdana,sans-serif;font-weight:bold;font-size:16px;color:#fff;background-color:#0073e5;border-radius:999px;padding:10px 20px;cursor:pointer;margin:6px 0;}
		.rm-btn.ok{background-color:#1f7a52;}
		.rm-btn.stop{background-color:#d93025;}
		.rm-btn.ghost{display:inline-block;background-color:var(--bg2);color:var(--tx1) !important;border:2px solid var(--bt1);text-decoration:none !important;font-size:15px;padding:8px 16px;}
		.rm-glance{border-collapse:collapse;width:100%;margin:8px 0;font-size:15px;}
		.rm-glance th,.rm-glance td{text-align:left;padding:8px 6px;border-bottom:1px solid var(--bt1);vertical-align:top;}
		.rm-glance .meta{font-size:13px;}
		.rm-tag{white-space:nowrap;}
		@media(max-width:700px){
			.rm-glance tr:first-child{display:none;}
			.rm-glance tr{display:block;border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;margin:0 0 10px;}
			.rm-glance td{display:block;border:0;padding:3px 0;}
			.rm-glance td:nth-child(1){font-size:1.1em;}
			.rm-glance td:nth-child(3)::before{content:"Repacked by: ";color:var(--tx2);}
			.rm-glance td:nth-child(4)::before{content:"Service bulletins: ";color:var(--tx2);}
			.rm-glance .meta{display:inline;}
			.rm-glance br{display:none;}
			.rm-glance .meta::before{content:" \00b7  ";}
		}
		.rm-tag{display:inline-block;font-family:Verdana,sans-serif;font-size:12px;font-weight:bold;color:#fff;border-radius:999px;padding:1px 8px;margin-left:4px;vertical-align:1px;}
		.rm-tag.mand{background-color:#d93025;} .rm-tag.adv{background-color:#0073e5;} .rm-tag.old{background-color:#5f6368;}
		.rm-list{list-style:none;padding-left:0 !important;}
		.rm-list li{margin:0 0 10px;}
		.rm-sup,.rm-sup a,.rm-sup .meta{color:var(--tx2) !important;}
		.rm-refs h4{margin:10px 0 4px;}
		.rm-form label,.article form label{display:block;margin:8px 0;font-weight:bold;}
		.rm-rig{border:2px solid var(--bt1);border-radius:16px;padding:14px 18px;margin:14px 0;display:block;}
		.rm-rig h3{margin-top:0;}
		.rm-rig.rm-hl,.rm-new{border-color:#1f7a52;}
		.rm-due{font-family:Verdana,sans-serif;font-size:13px;font-weight:bold;color:#fff;background-color:#1f7a52;border-radius:999px;padding:2px 10px;vertical-align:3px;white-space:nowrap;}
		.rm-due.warn{background-color:#a15c00;}.rm-due.over{background-color:#d93025;}
		.rm-err{border-color:#d93025;}
		a.rm-btn{display:inline-block;text-decoration:none;}
		.rm-link{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;font:inherit;cursor:pointer;}
		.rm-hp{position:absolute;left:-9999px;}
		.rg-linked{border-left:4px solid #1f7a52;padding:4px 10px;margin:8px 0;}
		.rg-rec{border-top:1px solid var(--bt1);padding-top:8px;margin-top:10px;}
		.rg-rec h4{margin:4px 0 6px;font-size:17px;}
		.rg-scroll{overflow-x:auto;}
		.rg-info{border-collapse:collapse;margin:4px 0 10px;}.rg-info th{text-align:left;padding:2px 12px 2px 0;font-weight:600;vertical-align:top;}.rg-info td{padding:2px 0;}.rg-photos{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;}.rg-photo{display:flex;flex-direction:column;align-items:flex-start;gap:2px;font-size:13px;}.rg-photo img{width:140px;height:105px;object-fit:cover;border-radius:8px;border:1px solid var(--bt1);display:block;}.article form input[type=file]{width:100%;max-width:100%;box-sizing:border-box;}.rg-log{border-collapse:collapse;font-size:14px;}.rg-log th,.rg-log td{text-align:left;padding:3px 8px 3px 0;white-space:nowrap;}
		.rm-rig summary{cursor:pointer;margin-top:8px;color:var(--tx2);}
		.rg-mk{display:flex;flex-direction:column;gap:4px;}.rg-mk .rg-other{display:none;}.rg-mk:has(option.rg-o:checked) .rg-other{display:block;}
		.rm-gear{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px;}
		.article form select{display:block;width:100%;max-width:100%;box-sizing:border-box;font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}
		.article form input{font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}
	
		.my-roles{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 12px;}
		.my-role{display:flex;align-items:center;gap:6px;border:2px solid var(--bt1);border-radius:20px;padding:6px 14px;cursor:pointer;font-weight:bold;}
		.my-role:has(input:checked){border-color:#1f7a52;background-color:rgba(46,163,114,0.15);}
		.my-panel{border-top:2px solid var(--bt1);margin-top:22px;padding-top:6px;}
		.my-list{padding-left:20px;}.my-list li{margin:8px 0;}
		.my-chip{display:inline-block;font-size:13px;font-weight:bold;border-radius:10px;padding:1px 9px;color:#fff;background-color:#2e7d32;}
		.my-chip.warn{background-color:#a15c00;}.my-chip.over{background-color:#d93025;}
		.my-rt{border-collapse:collapse;width:100%;}.my-rt th,.my-rt td{text-align:left;padding:6px 8px 6px 0;border-bottom:1px solid var(--bt1);vertical-align:top;}
		.my-ed summary,.my-scan summary,.my-pick summary,.my-del summary{cursor:pointer;}
		.my-add{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0;}
		.my-links ul{columns:2 260px;}.my-links li{margin:4px 0;break-inside:avoid;}
		.hidden{display:none;}
		.my-scan table{border-collapse:collapse;margin:8px 0;}.my-scan td{padding:4px 8px 4px 0;}
		.my-del{margin-top:30px;}
	</style>
</head>

<body class="sub">

<header id="header">
<div class="header">
<a href="/"><b class="title" draggable="false">SkyManuals.com</b></a>
<div class="hdr-r"><button type="button" id="hsearch" aria-label="Search the site" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21"/></svg><span>Search</span></button><a href="/my/#signin" class="signin-link">Sign in</a><a href="/support/" class="support-pill">&#9829; Support</a><button id="toggle" aria-label="Switch between light and dark mode"><img src="/media/sun.svg" alt=""></button></div>
</div>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/nav.html'); ?>
</header>

<main class="article">
<?php echo $view; ?>
</main>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/foot.html'); ?>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
// /my/: read membership and rating dates from a USPA card photo, screenshot or PDF, on the person's own device.
// The file never leaves the browser: PDF text comes from PDF.js (/viewer/pdfjs/), photos are read by Tesseract.js (/viewer/ocr/).
(function () {
  var inp = document.getElementById("my-card");
  if (!inp) return;
  var st = document.getElementById("my-scan-st"), form = document.getElementById("my-scan-form"), rowsEl = document.getElementById("my-scan-rows");
  var NONCE = (document.currentScript && document.currentScript.nonce) || "";
  function say(t) { st.textContent = t; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }

  // Most specific first: an examiner line also says "Tandem", "AFF" and so on.
  var KEYS = [
    [/tandem[^\n]{0,30}examiner|\bTIE\b|\bTAN-?IE\b/i, "USPA Tandem Instructor Examiner"],
    [/\bAFF[^\n]{0,30}examiner|\bAFF-?IE\b/i, "USPA AFF Instructor Examiner"],
    [/\bIAD[^\n]{0,30}examiner|\bIAD-?IE\b/i, "USPA IAD Instructor Examiner"],
    [/static[ -]?line[^\n]{0,30}examiner|\bSL-?IE\b/i, "USPA Static-Line Instructor Examiner"],
    [/coach[^\n]{0,30}examiner/i, "USPA Coach Examiner"],
    [/tandem|\bTAN\b/i, "USPA Tandem Instructor"],
    [/\bAFF\b|accelerated free ?fall/i, "USPA AFF Instructor"],
    [/\bIAD\b|instructor[- ]assisted/i, "USPA IAD Instructor"],
    [/static[ -]?line|\bSL\b/i, "USPA Static-Line Instructor"],
    [/\bcoach\b/i, "USPA Coach"],
    [/\bPRO\b|professional exhibition/i, "USPA PRO rating"],
    [/S\s?&\s?TA\b|safety (and|&) training/i, "USPA Safety and Training Advisor"],
    [/member(ship)?|\bexp(ires|iration|\.)?\b|valid (thru|through|until)/i, "USPA membership"]
  ];
  var MON = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };
  function pad(n) { return (n < 10 ? "0" : "") + n; }
  function ymd(y, m, d) {
    y = +y; m = +m; d = +d;
    if (y < 100) y += 2000;
    if (!d) d = new Date(y, m, 0).getDate();   // month and year only: the last day of that month
    var t = new Date(y, m - 1, d);
    if (y < 1990 || y > 2100 || t.getMonth() !== m - 1 || t.getDate() !== d) return "";
    return y + "-" + pad(m) + "-" + pad(d);
  }
  // Every date in a line, in order.
  function dates(s) {
    var out = [], m, re = /\b(\d{4})-(\d{1,2})-(\d{1,2})\b|\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4}|\d{2})\b|\b([A-Za-z]{3})[a-z]*\.?\s+(\d{1,2}),?\s+(\d{4})\b|\b(\d{1,2})\s+([A-Za-z]{3})[a-z]*\.?,?\s+(\d{4})\b|\b(\d{1,2})[\/\-](\d{4})\b/g;
    while ((m = re.exec(s))) {
      var v = "";
      if (m[1]) v = ymd(m[1], m[2], m[3]);
      else if (m[4]) v = ymd(m[6], m[4], m[5]);   // US cards: month first
      else if (m[7] && MON[m[7].toLowerCase()]) v = ymd(m[9], MON[m[7].toLowerCase()], m[8]);
      else if (m[11] && MON[m[11].toLowerCase()]) v = ymd(m[12], MON[m[11].toLowerCase()], m[10]);
      else if (m[13]) v = ymd(m[14], m[13], 0);
      if (v) out.push(v);
    }
    return out;
  }
  // The date that goes with a line: the latest on the line (an "issued" date usually comes first), else the next line or two.
  function lineDate(L, i) {
    for (var k = i; k < Math.min(L.length, i + 3); k++) {
      var d = dates(L[k]);
      if (k > i && d.length && KEYS.some(function (x) { return x[0].test(L[k].replace(/exp\w*|valid\s+\w+/ig, "")); })) break;   // that date belongs to the next rating
      if (d.length) return d.sort().pop();
    }
    return "";
  }
  function parse(text) {
    var L = text.split(/\r?\n/).map(function (s) { return s.replace(/\s+/g, " ").trim(); }).filter(Boolean);
    var found = {}, order = [];
    L.forEach(function (line, i) {
      if (/=/.test(line)) return;   // the key on the back of the card ("TAN = Tandem", "E = Examiner") is no rating
      for (var j = 0; j < KEYS.length; j++) {
        if (!KEYS[j][0].test(line)) continue;
        var lab = KEYS[j][1];
        if (lab === "USPA membership" && !/member|exp|valid/i.test(line)) continue;
        var d = lineDate(L, i);
        if (!(lab in found)) { order.push(lab); found[lab] = d; }
        else if (d > found[lab]) found[lab] = d;
        if (lab !== "USPA membership") break;   // one rating per line
      }
    });
    // USPA ratings run with the membership: a rating with no date of its own gets the membership date, flagged to check.
    var mem = found["USPA membership"] || "";
    if (!mem) {   // no "membership" word: the latest date on the card is the best guess
      var all = dates(L.join("\n")).sort();
      if (all.length) { mem = all.pop(); if (!("USPA membership" in found)) order.unshift("USPA membership"); found["USPA membership"] = mem; found._guess = 1; }
    }
    return order.map(function (lab) {
      var own = !!found[lab] && !(lab === "USPA membership" && found._guess);
      return { label: lab, expires: found[lab] || mem, sure: own };
    });
  }

  function show(rows) {
    if (!rows.length) {
      form.classList.add("hidden");
      say("We couldn't find any dates on that card. Add them by hand with the Add form above, or try a sharper photo.");
      return;
    }
    var h = '<p class="meta">Here is what we read. Check each date against your card, untick anything wrong, then save.</p><table>';
    rows.forEach(function (r, i) {
      h += '<tr><td><input type="checkbox" name="r[' + i + '][use]" value="1"' + (r.expires ? " checked" : "") + ' aria-label="Save this one"></td>'
        + '<td><input type="text" name="r[' + i + '][label]" value="' + esc(r.label) + '" maxlength="80" list="my-rl"></td>'
        + '<td><input type="date" name="r[' + i + '][expires]" value="' + esc(r.expires) + '"></td>'
        + '<td class="meta">' + (r.sure ? "" : "Check this date") + "</td></tr>";
    });
    rowsEl.innerHTML = h + "</table>";
    form.classList.remove("hidden");
    say("Done. Nothing was uploaded.");
  }

  function load(src) {
    return new Promise(function (ok, bad) {
      var s = document.createElement("script");
      s.src = src; if (NONCE) s.nonce = NONCE;
      s.onload = ok; s.onerror = function () { bad(new Error("load")); };
      document.head.appendChild(s);
    });
  }
  var ocrWorker = null;
  function ocr(img) {
    var p = window.Tesseract ? Promise.resolve() : load("/viewer/ocr/tesseract.min.js");
    return p.then(function () {
      if (ocrWorker) return ocrWorker;
      say("Getting the reader ready (a few MB, once)...");
      return (ocrWorker = window.Tesseract.createWorker("eng", 1, {
        workerPath: "/viewer/ocr/worker.min.js", corePath: "/viewer/ocr/tesseract-core-lstm.js", langPath: "/viewer/ocr",
        workerBlobURL: false,
        logger: function (m) { if (m.status === "recognizing text") say("Reading the card... " + Math.round(m.progress * 100) + "%"); }
      }));
    // Mode 4 reads the card as one column of lines, which keeps each rating beside its own date.
    }).then(function (w) { ocrWorker = Promise.resolve(w); return w.setParameters({ tessedit_pageseg_mode: "4" }).then(function () { return w.recognize(img); }); })
      .then(function (r) { return r.data.text || ""; });
  }
  // The reader picks one light/dark cut-off for the whole picture. A card sitting in a white page (a PDF or a screenshot
  // of the USPA card page) then splits into "white page" and "grey card", and the text inside the card is lost.
  // So cut away the plain light margins first, then size the card to about 2200 px on its long side
  // (big phone photos are slow to read and no more accurate; small ones read better a little larger).
  function fit(src, w, h) {
    var c = document.createElement("canvas"); c.width = w; c.height = h;
    var g = c.getContext("2d");
    g.fillStyle = "#fff"; g.fillRect(0, 0, w, h);
    g.drawImage(src, 0, 0, w, h);
    var d = g.getImageData(0, 0, w, h).data, x0 = w, y0 = h, x1 = -1, y1 = -1;
    var rowMin = Math.max(2, w * 0.004), colMin = Math.max(2, h * 0.004), cols = new Uint32Array(w);
    for (var y = 0; y < h; y++) {
      var n = 0;
      for (var x = 0; x < w; x++) {
        var i = (y * w + x) * 4;
        if (d[i] < 236 || d[i + 1] < 236 || d[i + 2] < 236) { n++; cols[x]++; }
      }
      if (n >= rowMin) { if (y < y0) y0 = y; y1 = y; }
    }
    for (x = 0; x < w; x++) if (cols[x] >= colMin) { if (x < x0) x0 = x; x1 = x; }
    if (x1 < 0 || y1 < 0) { x0 = 0; y0 = 0; x1 = w - 1; y1 = h - 1; }
    var m = Math.round(Math.max(w, h) * 0.01);
    x0 = Math.max(0, x0 - m); y0 = Math.max(0, y0 - m); x1 = Math.min(w - 1, x1 + m); y1 = Math.min(h - 1, y1 + m);
    var cw = x1 - x0 + 1, ch = y1 - y0 + 1, k = Math.min(3, 2200 / Math.max(cw, ch)), out = document.createElement("canvas");
    out.width = Math.round(cw * k); out.height = Math.round(ch * k);
    var og = out.getContext("2d");
    og.imageSmoothingQuality = "high";
    og.drawImage(c, x0, y0, cw, ch, 0, 0, out.width, out.height);
    // Grey cards (the USPA card is light grey with dark grey text) confuse the reader's own light/dark guess:
    // turn the picture grey-scale and stretch it so the card's background reads as white and the text as near black.
    var im = og.getImageData(0, 0, out.width, out.height), px = im.data, hist = new Uint32Array(256), L = new Uint8Array(px.length / 4);
    for (i = 0, n = 0; i < px.length; i += 4, n++) { L[n] = (px[i] * 299 + px[i + 1] * 587 + px[i + 2] * 114) / 1000; hist[L[n]]++; }
    function pct(q) { var want = L.length * q, acc = 0; for (var v = 0; v < 256; v++) { acc += hist[v]; if (acc >= want) return v; } return 255; }
    var lo = pct(0.01), bg = pct(0.5) - 6;   // most of a card is background: the middle value is the background shade
    if (bg > 110 && bg - lo > 30) {
      for (i = 0, n = 0; i < px.length; i += 4, n++) {
        var v = Math.max(0, Math.min(255, Math.round((L[n] - lo) * 255 / (bg - lo))));
        px[i] = px[i + 1] = px[i + 2] = v;
      }
      og.putImageData(im, 0, 0);
    }
    return out;
  }
  function imageCanvas(file) {
    return createImageBitmap(file).then(function (bm) {
      var k = Math.min(1, 2200 / Math.max(bm.width, bm.height));   // keep the trim step quick on big photos
      return fit(bm, Math.round(bm.width * k), Math.round(bm.height * k));
    });
  }
  function pdfText(file) {
    return import("/viewer/pdfjs/pdf.min.mjs").then(function (lib) {
      lib.GlobalWorkerOptions.workerSrc = "/viewer/pdfjs/pdf.worker.min.mjs";
      return file.arrayBuffer().then(function (buf) { return lib.getDocument({ data: buf, isEvalSupported: false }).promise; });
    }).then(function (pdf) {
      var n = Math.min(pdf.numPages, 3), jobs = [];
      for (var i = 1; i <= n; i++) jobs.push(pdf.getPage(i).then(function (pg) {
        return pg.getTextContent().then(function (tc) {
          var t = tc.items.map(function (it) { return it.str + (it.hasEOL ? "\n" : " "); }).join("");
          if (t.replace(/\s/g, "").length > 15) return t;
          // A scanned PDF has no text layer: draw the page and read it like a photo.
          var vp = pg.getViewport({ scale: 3 }), c = document.createElement("canvas");
          c.width = vp.width; c.height = vp.height;
          return pg.render({ canvasContext: c.getContext("2d"), viewport: vp }).promise.then(function () { return ocr(fit(c, c.width, c.height)); });
        });
      }));
      return Promise.all(jobs).then(function (a) { return a.join("\n"); });
    });
  }

  inp.addEventListener("change", function () {
    var f = inp.files && inp.files[0];
    form.classList.add("hidden"); rowsEl.innerHTML = "";
    if (!f) return;
    say("Reading...");
    var isPdf = f.type === "application/pdf" || /\.pdf$/i.test(f.name);
    (isPdf ? pdfText(f) : imageCanvas(f).then(ocr))
      .then(function (t) { show(parse(t)); })
      .catch(function () { say("We couldn't read that file. Try a screenshot or photo of the card, or add the dates by hand above."); });
  });
  window.SM_CARD_PARSE = parse;   // for the site's own tests
})();

</script>

</body>
</html>
