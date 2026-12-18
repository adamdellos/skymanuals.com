<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /my/ : a person's SkyManuals.com dashboard. The same sign-in as My Rig.
// Pick the roles you hold; each one adds its panel: Jumper (rigs at a glance), Demo (My demo jumps),
// and quick links for every role. Everyone gets USPA membership and rating dates, with email reminders.
require '/home/skymanuals/reminders/account.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // never leak this page's address
const MY_LINKS = '{"Jumper": [["/myrig/", "My Rig: repack dates, gear, manuals and bulletins"], ["/winds/", "Winds aloft"], ["/cutaway/", "Cutaway finder"], ["/dropzones/", "Find a dropzone"], ["/riggers/find/", "Find a rigger"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/b-canopy-piloting-proficiency-card/", "Canopy proficiency card (B license)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "Instructor": [["/manuals/uspa/instructional-rating-manual/", "Instructional Rating Manual (IRM)"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/", "Proficiency cards: AFF, Coach, Tandem and more"], ["/#cat-training", "Training manuals"], ["/safety/", "Load organizing and safety"], ["/winds/", "Winds aloft"], ["/start/", "Start Skydiving: send it to your students"], ["https://www.uspa.org/OCM", "USPA Online Course Manager (OCM)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "Examiner": [["https://www.uspa.org/OCM", "USPA Online Course Manager (OCM)"], ["/manuals/uspa/examiner-and-evaluator-manual/", "Examiner and Evaluator Manual (EEM)"], ["/manuals/uspa/instructional-rating-manual/", "Instructional Rating Manual (IRM)"], ["/manuals/uspa/proficiency-card-examiner/", "Examiner proficiency card"], ["/manuals/uspa/proficiency-card-irm-evaluation/", "IRM evaluation card"], ["/manuals/uspa/", "All proficiency cards"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "Rigger": [["/riggers/", "Rigger portal: customers, data cards, reminders"], ["/riggers/find/add/", "List your loft on the rigger locator"], ["/bulletins/", "Service bulletins and FAA ADs"], ["/manuals/", "Manuals by maker"], ["/manuals/faa/parachute-rigger-handbook/", "Parachute Rigger Handbook"], ["/manuals/faa/faa-parachute-rigger-practical-test-standards/", "Rigger Practical Test Standards"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "Pilot": [["/winds/", "Winds aloft"], ["/safety/", "Exit order and separation"], ["/winds/demo/", "Demo jump planner"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/dropzones/", "Dropzones"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "DZO": [["/dropzones/", "Dropzones"], ["/safety/", "Load organizing and safety"], ["/winds/demo/team/", "Demo team briefings"], ["/bulletins/", "Service bulletins and FAA ADs"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/riggers/", "Rigger portal for your loft"], ["/riggers/find/", "Find a rigger"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "S&TA": [["/manuals/uspa/sta-handbook/", "S&TA Handbook"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/safety/", "Load organizing and safety"], ["/bulletins/", "Service bulletins and FAA ADs"], ["/cutaway/", "Cutaway finder"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]], "Demo": [["/winds/demo/", "Demo jump planner: winds at time on target"], ["/winds/demo/team/", "Team briefings: one link for the whole team"], ["/winds/", "Winds aloft"], ["/manuals/uspa/proficiency-card-pro/", "PRO rating proficiency card"], ["/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"], ["/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"], ["/manuals/uspa/governance-manual/", "USPA Governance Manual"], ["https://www.uspa.org/me", "My USPA profile (log in at USPA)"]]}';   // the role menu's links, written by src/build.py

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



<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		/* GLOBAL STYLE */
		@media all{
			@font-face{font-display:swap;font-family:caveat;src:url(/media/caveat.ttf);}
			@font-face{font-display:swap;font-family:merienda;src:url(/media/merienda.ttf);}			
			:root {
			--bg1: #cccccc;
			--bg2: #f1efef;
			--bt1: #b4b1b1;
			--tx1: #1c1e21;
			--tx2: #3f3737;
			--tx3: #000;
			--hr1: #000;
			--lk1: #004c9e;
			--ok: #1c7048;
			--warn: #7a4500;
			}
			.dark {
			--bg1: #242526;
			--bg2: #18191a;
			--bt1: #4d4f52;
			--tx1: #e4e6e7;
			--tx2: #a8a8a8;
			--tx3: #bdc1c6;
			--hr1: #e4e6e7;
			--lk1: #8fc1ff;
			--ok: #4fd39b;
			--warn: #f0b35a;
			}
			*{margin:0;border:0;padding:0;transition:background-color 0.5s,color 0.5s;}
			html,body{background-color:var(--bg2);height:calc(100%);}
			a{text-decoration:none;}
			.dark a:not([class]){color:var(--lk1);}
			.box-content{display:none;}
			.box.expanded .box-content{display:flex;}
			/* REMOVE DRAG, HIGHLIGHT, & POINTER */
			[draggable=false]{
			user-select:none;/* Chrome & Opera */
			pointer-events:none;/* General CSS */
			-o-user-select:none;/* Possibly useless*/
			-ms-user-select:none;/* IE & Edge */
			-moz-user-select:none;/* Firefox */
			-khtml-user-select:none;/* Konqueror HTML */
			-webkit-user-select:none;/* Safari */
			-webkit-touch-callout:none;/* iOS Safari */
			-webkit-tap-highlight-color:transparent;
			-webkit-tap-highlight-color:rgba(0,0,0,0);
			}
			#shield{
			color:#fff;
			height:calc(100%);
			display:flex;
			font-size:5vw;
			text-align:center;
			align-items:center;
			font-family:'Courier New';
			justify-content:space-around;
			background-color:#000;
			}
			header{
			width:100%;
			display:none;
			justify-content:center;
			background-color:var(--bg1);
			}
			.header{
			display:flex;
			align-items:center;
			justify-content:space-between;
			}
			.title{
			color:var(--tx1);
			text-align:center;
			font-family:caveat;
			}
			#toggle{
			cursor:pointer;
			background:var(--bt1);
			border-radius:40px;
			}
			#messagebox{
			display:none;
			margin-left:auto;
			margin-right:auto;
			border-radius:20px;
			background-color:var(--bg1);
			}
			.messagetext{
			color:var(--tx3);
			font-family:merienda;
			}
			#buttons{
			display:none;
			align-items:center;
			justify-content:center;
			}
			.buttons{
			color:var(--tx1);
			cursor:pointer;
			display:flex;
			border-radius:5px;
			justify-content:center;
			background-color:var(--bt1);
			}
			#downloadbox{
			display:none;
			color:var(--tx3);
			margin-left:auto;
			margin-right:auto;
			border-radius:20px;
			background-color:var(--bg1);
			}
			.category{
			color:var(--tx2);
			cursor:pointer;
			font-weight:bold;
			font-family:Verdana, sans-serif;
			}
			.downloadbtn{
			color:#fff;
			cursor:pointer;
			display:flex;
			border-radius:13px;
			background-color:#0073e5;
			}
			.downloadsvg{
			background-size:cover; 
			background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 512 472'%3E%3Cg transform='translate(-1217.5592,-63.855833)'%3E%3Cg transform='translate(1023.4013,43.811909)'%3E%3Cpath style='fill:%23ffffff;' d='m 212.56463,489.9795 c -6.25451,-2.44198 -12.78531,-8.81701 -15.75652,-15.38068 L 194.5,469.5 v -56 -56 l 2.3118,-5.1074 c 2.70544,-5.97705 7.8743,-11.28033 14.1882,-14.55716 l 4.5,-2.33544 75.41559,-0.2746 75.41558,-0.2746 24.58442,24.35944 c 21.65807,21.45988 25.44697,24.78749 31.83083,27.95559 18.38584,9.12428 38.1953,8.79072 56.54629,-0.95214 3.57277,-1.89684 12.92221,-10.39003 29.78569,-27.0578 l 24.57841,-24.29316 75.42159,0.26864 75.4216,0.26863 4.5,2.33544 c 6.3139,3.27683 11.48276,8.58011 14.1882,14.55716 2.30666,5.09604 2.31248,5.22303 2.61664,57.1074 0.20322,34.66583 -0.0619,54.11393 -0.7952,58.34147 -1.28206,7.39077 -4.19132,12.44627 -10.0465,17.45809 -8.4926,7.26935 12.29857,6.7056 -245.39128,6.65367 -226.7061,-0.0457 -232.18597,-0.0913 -237.00723,-1.97373 z m 365.88713,-40.05643 c 7.68515,-5.20058 11.19873,-14.392 8.55907,-22.39026 -1.33291,-4.03877 -6.06172,-9.9545 -9.37445,-11.72741 -16.70068,-8.93794 -35.52385,9.41461 -27.01978,26.34423 1.65546,3.29564 8.88873,9.58167 11.74999,10.21126 5.00285,1.10081 12.54517,-0.0423 16.08517,-2.43782 z m 78.73116,0.0272 c 11.09533,-7.32836 12.66669,-21.59825 3.36355,-30.54521 -8.33149,-8.01253 -20.32904,-7.81563 -27.8022,0.45626 -9.51712,10.53431 -6.35761,25.368 6.75573,31.71768 4.46487,2.16196 13.15567,1.36147 17.68292,-1.62873 z M 441.5,352.01727 C 436.4677,349.52483 295.57654,208.74068 294.05565,204.6849 c -2.46919,-6.5846 -0.53377,-16.40128 4.24208,-21.51627 5.3424,-5.72177 4.67604,-5.64282 50.45227,-5.97786 L 391,176.88155 v -70.4729 c 0,-61.346207 0.20044,-70.952609 1.54773,-74.177121 2.06467,-4.941462 5.11129,-8.107231 9.95227,-10.341486 3.69473,-1.70523 7.31977,-1.846119 47.5,-1.846119 40.18023,0 43.80527,0.140889 47.5,1.846119 4.84098,2.234255 7.8876,5.400024 9.95227,10.341486 C 508.79956,35.456041 509,45.062443 509,106.40865 v 70.4729 l 42.25,0.30922 c 45.77623,0.33504 45.10987,0.25609 50.45227,5.97786 4.92588,5.27568 6.80692,14.68143 4.282,21.41129 -1.6206,4.31951 -142.41426,145.1327 -147.48427,147.50473 -5.21996,2.44219 -11.98726,2.41537 -17,-0.0674 z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
			background-position:center;
			}
			.downloadtext{
			top:0;
			bottom:0;
			margin-top:auto;
			margin-bottom:auto;
			}
			.filename{
			top:0;
			bottom:0;
			margin-top:auto;
			margin-bottom:auto;
			font-family:merienda;
			}
			.downloadbtn:hover{
			background-color:#2f53bd;
			}
			.forwardbtn{
			color:#fff;
			cursor:pointer;
			display:flex;
			border-radius:13px;
			background-color:#1f7a52;
			}
			.forwardsvg{
			background-size:cover; 
			background-image:url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20476.166%20476.166%22%3E%0A%3Cpath%20style%3D%27fill%3A%23ffffff%27%20d%3D%22M331.496%2C326.155c-0.168-0.686-0.371-1.579-0.482-2.62c-1.092-9.872-1.569-19.5-1.793-28.3h-19.87%0Ac0.604%2C19.21%2C1.026%2C36.79%2C1.122%2C51.836c-14.411-4.55-29.31-6.469-44.69-5.438c-1.193%2C0.076-2.265%2C0.355-3.271%2C0.701%0Ac-7.084%2C0.04-13.924%2C5.57-10.761%2C14.065c6.368%2C17.088%2C9.278%2C38.304-0.513%2C54.645c-11.836%2C19.769-32.958%2C19.23-53.039%2C21.759%0Ac-12.284%2C1.554-25.339%2C0.731-37.714%2C1.077c-9.635%2C0.273-131.628%2C3.249-131.628%2C3.727c-0.287-115.61-4.108-283.668-5.655-399.266%0Ac92.917%2C0.401%2C185.808%2C3.593%2C278.72%2C1.607c-0.111%2C29.061%2C0.609%2C62.096%2C1.666%2C96.088h22.891c-0.091-2.641-0.197-5.21-0.284-7.899%0Ac-0.939-28.553-1.468-67.125-1.188-95.697c0.011-1.275-0.188-2.397-0.482-3.453c0.559-6.226-3.098-12.797-11.069-12.589%0Ac-100.638%2C2.636-201.256-1.305-301.894-1.462C3.189%2C14.921-0.477%2C22.279%2C0.552%2C28.735C0.219%2C29.86-0.015%2C31.066%2C0%2C32.44%0Ac1.519%2C120.084%2C5.647%2C292.639%2C5.779%2C412.743c0%2C2.691%2C0.764%2C4.886%2C1.985%2C6.611c0.744%2C5.094%2C4.4%2C9.598%2C11.02%2C9.431%0Ac43.495-1.082%2C87.014-1.782%2C130.479-3.91c38.74-1.899%2C87.014%2C0.645%2C124.05-11.999c13.106-4.475%2C24.831-11.096%2C34.891-20.678%0Ac18.377-17.52%2C24.653-41.04%2C26.232-65.821c0.488-7.647%2C0.503-15.416%2C0.315-23.165C333.06%2C332.751%2C331.877%2C329.547%2C331.496%2C326.155%0Az%20M271.591%2C421.353c9.328-15.899%2C11.659-35.409%2C6.805-56.559c11.237%2C0.437%2C22.317%2C2.604%2C32.813%2C7.053%0Ac0.041%2C0.127%2C0.076%2C0.264%2C0.117%2C0.396C307.929%2C397.308%2C292.07%2C412.679%2C271.591%2C421.353z%22%2F%3E%0A%3Cpath%20style%3D%27fill%3A%23ffffff%27%20d%3D%22M466.596%2C201.346c-33.383-34.672-66.766-69.34-100.153-104.012c-2.98-3.1-6.403-4.395-9.724-4.395%0Ac-7.49%2C0-14.493%2C6.574-14.939%2C13.947c-0.163%2C0.65-0.355%2C1.285-0.432%2C1.99c-1.387%2C12.495-1.777%2C25.017-1.904%2C37.555h-12.599%0Ah-22.938H188.538c-7.104%2C0-11.55%2C3.864-13.322%2C8.688c-2.019%2C2.153-3.334%2C5.027-3.334%2C8.713v46.812v9.978v46.812%0Ac0%2C3.687%2C1.315%2C6.561%2C3.334%2C8.714c1.772%2C4.829%2C6.218%2C8.684%2C13.322%2C8.684h120.478h23.48h6.947%0Ac0.121%2C12.542%2C0.518%2C25.064%2C1.904%2C37.557c0.076%2C0.711%2C0.269%2C1.34%2C0.432%2C1.99c0.446%2C7.373%2C7.449%2C13.944%2C14.939%2C13.944%0Ac3.32%2C0%2C6.738-1.29%2C9.724-4.388c33.383-34.672%2C66.771-69.345%2C100.153-104.017c5.651-2.369%2C9.928-8.178%2C9.547-14.287%0AC476.523%2C209.519%2C472.247%2C203.718%2C466.596%2C201.346z%20M368.946%2C290.314c-0.106-6.397-0.152-12.807-0.152-19.215%0Ac0-8.866-7.354-13.284-14.706-13.284c-0.03%2C0-0.066%2C0-0.102%2C0c-1.184-0.269-2.433-0.457-3.818-0.457h-9.298%0Ac-0.909%2C0.173-1.869%2C0.274-2.91%2C0.274c-2.112%2C0-4.22-0.01-6.332-0.035c-2.641-0.036-5.276-0.117-7.911-0.233h-15.682H201.281%0Av-36.737v-9.978v-36.737h98.939c0.016%2C0%2C0.03-0.005%2C0.046-0.013c1.533-0.149%2C3.062-0.145%2C4.596-0.205%0Ac4.067-0.173%2C8.13-0.138%2C12.172%2C0.218h10.958h22.181c1.386%2C0%2C2.636-0.183%2C3.818-0.459c0.03%2C0%2C0.066%2C0%2C0.102%2C0%0Ac7.353%2C0%2C14.701-4.426%2C14.706-13.279c0-6.411%2C0.046-12.819%2C0.152-19.22c23.973%2C24.897%2C47.946%2C49.789%2C71.914%2C74.687%0AC416.893%2C240.525%2C392.919%2C265.423%2C368.946%2C290.314z%22%2F%3E%0A%3C%2Fsvg%3E");
			background-position:center;
			}
			.forwardbtn:hover{
			background-color:#328663;
			}
			#search{
			display:block;
			box-sizing:border-box;
			margin-left:auto;
			margin-right:auto;
			border-radius:13px;
			color:var(--tx1);
			font-family:merienda;
			background-color:var(--bg1);
			border:2px solid var(--bt1);
			outline:none;
			}
			#search.hidden{display:none;}
			/* suggestions under the search box */
			#sugg{display:none;box-sizing:border-box;margin:-10px auto 18px;border:2px solid var(--bt1);border-radius:13px;background-color:var(--bg1);color:var(--tx1);font-family:Verdana,sans-serif;padding:8px 0;max-width:94vw;}
			#sugg.show{display:block;}
			#sugg .sh{margin:2px 16px 6px;font-size:13px;font-weight:bold;color:var(--tx2);}
			#sugg .si{margin:0 16px 8px;font-size:14px;color:var(--tx1);}
			#sugg .si.egg{font-family:caveat,cursive;font-size:22px;font-weight:bold;color:var(--tx1);margin:4px 16px 10px;}
			#sugg a{display:block;padding:8px 16px;text-decoration:none;color:var(--tx1);border-top:1px solid var(--bt1);}
			#sugg a:hover,#sugg a.on{background-color:var(--bt1);}
			#sugg .st{display:block;font-size:16px;font-weight:bold;color:var(--lk1);}
			#sugg .ss{display:block;font-size:13px;color:var(--tx2);margin-top:2px;}
			/* while searching, the panels between the box and the results step aside */
			body.searching #messagebox,body.searching #updates,body.searching #myrig,body.searching #rigpick,body.searching #buttons{display:none !important;}
			#searching-note{display:none;text-align:center;font-family:Verdana,sans-serif;font-size:15px;color:var(--tx1);margin:0 auto 14px;}
			body.searching #searching-note{display:block;}
			#search-clear{background:none;border:0;padding:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font:inherit;}
			#search:focus{border-color:#0073e5;}
			#search::placeholder{color:var(--tx2);}
			#noresults{
			display:none;
			color:var(--tx2);
			text-align:center;
			font-family:merienda;
			}
			#noresults.show{display:block;}
			.hidden,.box.expanded .box-content.hidden{display:none;}
			hr{
			width:87%;
			margin-left:auto;
			margin-right:auto;
			background-color:var(--hr1);
			}
		}
		/* MOBILE STYLE */
		@media(min-width:1px) and (max-width:900px){
			.header{
			width:88.889vw;
			}
			.title{
			font-size:7.223vw;
			}
			#toggle{
			width:5.556vw;
			height:5.556vw;
			}
			#messagebox{
			width:88.89vw;
			margin-top:5.556vw;
			margin-bottom:5.556vw;
			}
			.messagetext{
			padding:3.8889vw 5.5556vw 3.8889vw;
			font-size:2.778vw;
			}
			#buttons{
			gap:2.223vw;
			}
			#sugg{width:88.89vw;}
			#search{
			width:88.89vw;
			margin-top:5.556vw;
			margin-bottom:3.334vw;
			padding:2.223vw 3.334vw;
			font-size:2.778vw;
			}
			#noresults{
			padding:3.334vw 0;
			font-size:2.778vw;
			}
			.buttons{
			width:16.667vw;
			padding:0.334vw 0;
			font-size:2.778vw;
			}
			#downloadbox{
			width:88.89vw;
			margin-top:5.556vw;
			margin-bottom:5.556vw;
			padding:3.334vw 0 5.556vw 0;
			}
			.category{
			padding:1.112vw 0 0 5.5556vw;
			font-size:2.778vw;
			}
			.row{
			padding:1.445vw 0 1.445vw 5.5556vw;
			}
			.downloadbtn{
			width:17.779vw;
			height:4.223vw;
			font-size:2.5555vw;
			margin-right:1.112vw;
			}
			.downloadsvg{
			width:2.89vw;
			height:2.89vw;
			margin-top:0.6667vw;
			margin-left:1.1111vw;
			margin-right:0.5555vw;
			}
			.forwardbtn{
			width:17.779vw;
			height:4.223vw;
			font-size:2.5555vw;
			margin-right:1.1111vw;
			}
			.forwardsvg{
			width:2.89vw;
			height:2.89vw;
			margin-top:0.6667vw;
			margin-left:1.1111vw;
			margin-right:0.5555vw;
			}
			.filename{
			font-size:2.778vw;
			}
			hr{
			height:1px;
			}
		}
		/* DESKTOP STYLE */
		@media(min-width:901px){
			.header{
			width:800px;
			}
			.title{
			font-size:65px;
			}
			#toggle{
			width:50px;
			height:50px;
			}
			#messagebox{
			width:800px;
			margin-top:50px;
			margin-bottom:50px;
			}
			.messagetext{
			padding:35px 50px 35px;
			font-size:25px;
			}
			#buttons{
			gap:20px;
			}
			#sugg{width:800px;}
			#search{
			width:800px;
			margin-top:40px;
			margin-bottom:30px;
			padding:14px 24px;
			font-size:23px;
			}
			#noresults{
			padding:30px 0;
			font-size:23px;
			}
			.buttons{
			width:150px;
			padding:3px 0;
			font-size:25px;
			}
			#downloadbox{
			width:800px;
			margin-top:50px;
			margin-bottom:50px;
			padding:30px 0 50px 0;
			}
			.category{
			padding:10px 0 0 50px;
			font-size: 25px;
			}
			.row{
			padding:13px 0 13px 50px;
			}
			.downloadbtn{
			width:160px;
			height:38px;
			font-size:23px;
			margin-right:10px;
			}
			.downloadsvg{
			width:26px;
			height:26px;
			margin-top:6px;
			margin-left:10px;
			margin-right:5px;
			}
			.filename{
			font-size:25px;
			}
			.forwardbtn{
			width:160px;
			height:38px;
			font-size:23px;
			margin-right:10px;
			}
			.forwardsvg{
			width:29px;
			height:29px;
			margin-top:4px;
			margin-left:13px;
			margin-right:5px;
			}
			hr{
			height:1px;
			}
		}
	</style>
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
<div class="hdr-r"><a href="/my/#signin" class="signin-link">Sign in</a><a href="/support/" class="support-pill">&#9829; Support</a><button id="toggle" aria-label="Switch between light and dark mode"><img src="/media/sun.svg" alt=""></button></div>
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
