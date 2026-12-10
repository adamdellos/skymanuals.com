<?php define('RM_GEAR', '{"names":{"container":"Container","main":"Main canopy","reserve":"Reserve canopy","aad":"AAD","altimeter":"Altimeter"},"opts":{"container":[["aerodyne-icon","Aerodyne Icon"],["jump-shack-racer","Jump Shack Racer"],["mirage-g4","Mirage G4"],["mirage-g3","Mirage G3"],["peregrine-glide","Peregrine Glide"],["peregrine-falkyn","Peregrine Falkyn"],["rigging-innovations-curv","Rigging Innovations Curv"],["rigging-innovations-telesis-2","Rigging Innovations Telesis 2"],["sun-path-javelin-odyssey","Sun Path Javelin Odyssey"],["upt-vector-3-micron","UPT Vector 3 / Micron"],["velocity-infinity","Velocity Infinity"],["wings","Wings"]],"main":[["performance-designs-main","Performance Designs main"],["aerodyne-main-karma-pilot-and-others","Aerodyne main (Karma, Pilot and others)"]],"reserve":[["performance-designs-reserve-pd-reserve-optimum","Performance Designs reserve (PD Reserve, Optimum)"],["aerodyne-smart-reserve","Aerodyne Smart reserve"]],"aad":[["cypres-2","Cypres 2"],["cypres-2-expert-25","Cypres 2 Expert 25"],["mars-m2","MarS m2"],["mars-m2-multi","MarS m2 Multi"],["vigil-2","Vigil 2+"],["vigil-cuatro","Vigil Cuatro"],["vigil-2-multi","Vigil 2+ Multi"],["vigil-2-xtreme","Vigil 2+ Xtreme"]],"altimeter":[["alti-2-atlas","Alti-2 Atlas"],["alti-2-juno","Alti-2 Juno"],["alti-2-n3","Alti-2 N3"],["alti-2-neptune-2","Alti-2 Neptune 2"],["l-b-alfa","L&B Alfa"],["l-b-ares-ii","L&B Ares II"],["l-b-echo","L&B Echo"],["l-b-optima-i","L&B Optima I"],["l-b-optima-ii","L&B Optima II"],["l-b-protrack-i","L&B Protrack I"],["l-b-protrack-ii","L&B Protrack II"],["l-b-quattro","L&B Quattro"],["l-b-solo-i","L&B Solo I"],["l-b-solo-ii","L&B Solo II"],["l-b-viso-ii","L&B Viso II"],["parasport-altixl","Parasport AltiXL"],["parasport-aloxsl","Parasport AloXsl"],["parasport-altitron","Parasport Altitron"],["parasport-neoxs","Parasport NeoXs"]]}}'); ?>
<?php
// /reminders/?t=TOKEN[&a=confirm|unsub|repacked&r=RIG|&add=...] : confirm, manage rigs, or stop repack reminders.
// Links only show a button; changes happen on POST, so email scanners that open links change nothing.
require '/home/skymanuals/reminders/lib.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$t = $_GET['t'] ?? $_POST['t'] ?? '';
$a = $_GET['a'] ?? $_POST['a'] ?? '';
$rid = (int)($_GET['r'] ?? $_POST['r'] ?? 0);
$s = rm_get_by_token($t);
$msg = ''; $err = ''; $view = '';
$db = rm_db();

function own_rig($s, $rid) {
    foreach (rm_rigs($s['id']) as $r) if ((int)$r['id'] === $rid) return $r;
    return null;
}

// a rig waiting to be added (from the "add this rig" email)
$add = null;
if (!empty($_GET['add'])) {
    $j = json_decode(base64_decode(strtr($_GET['add'], '-_', '+/')), true);
    if (is_array($j)) $add = ['l' => rm_clean_text($j['l'] ?? '', 40), 'p' => rm_parts_clean($j['p'] ?? []), 'd' => rm_valid_date($j['d'] ?? '') ? $j['d'] : ''];
}

if ($s && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $now = gmdate('c');
    // one-click unsubscribe from mail apps (RFC 8058) posts List-Unsubscribe=One-Click
    if ($a === 'unsub' || isset($_POST['List-Unsubscribe'])) {
        $db->prepare('UPDATE subs SET unsubscribed = 1, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
        rm_log($s['id'], 'unsubscribed');
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }
        $msg = "You're unsubscribed. We won't email you again.";
    } elseif ($a === 'confirm') {
        $first = !$s['confirmed'];
        $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, confirmed_at = ? WHERE id = ?')->execute([$now, $s['id']]);
        rm_log($s['id'], 'confirmed');
        if ($first) { rm_send_welcome(rm_get_by_token($t)) ? rm_log($s['id'], 'welcome sent') : rm_log($s['id'], 'welcome FAILED'); }
        $msg = "You're all set. We'll email you 30 days, 7 days and 1 day before each repack is due. We also emailed you a link to this page: bookmark it to add rigs or update dates later.";
    } elseif ($a === 'name') {
        $name = rm_clean_text($_POST['name'] ?? '', 60);
        if ($name !== '') { $db->prepare('UPDATE subs SET name = ?, updated = ? WHERE id = ?')->execute([$name, $now, $s['id']]); $msg = 'Saved.'; }
        else $err = 'Please enter your first name.';
    } elseif ($a === 'repacked' || $a === 'date') {
        $r = own_rig($s, $rid);
        $d = (string)($_POST['repack'] ?? '');
        if (!$r) $err = 'That rig is no longer on your list.';
        elseif (!rm_valid_date($d)) $err = 'Please pick a real date, today or within the last two years.';
        else {
            $db->prepare('UPDATE rigs SET repack = ?, sent = \'\', updated = ? WHERE id = ?')->execute([$d, $now, $r['id']]);
            $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
            rm_log($s['id'], 'rig ' . $r['id'] . ' repack ' . $d);
            $msg = 'Saved. ' . $r['label'] . ' is now due by ' . rm_fmt(rm_due($d)) . '.';
            $a = '';
        }
    } elseif ($a === 'rename') {
        $r = own_rig($s, $rid);
        $l = rm_clean_text($_POST['label'] ?? '', 40);
        if ($r && $l !== '') { $db->prepare('UPDATE rigs SET label = ? WHERE id = ?')->execute([$l, $r['id']]); rm_save_parts($r['id'], rm_parts_clean($_POST['parts'] ?? [])); $msg = 'Saved ' . $l . '.'; }
        else $err = 'Please give the rig a name.';
    } elseif ($a === 'remove') {
        $r = own_rig($s, $rid);
        if ($r) { $db->prepare('DELETE FROM rigs WHERE id = ?')->execute([$r['id']]); rm_log($s['id'], 'rig ' . $r['id'] . ' removed'); $msg = 'Removed ' . $r['label'] . '.'; }
    } elseif ($a === 'add') {
        $l = rm_clean_text($_POST['label'] ?? '', 40);
        $g = rm_parts_clean($_POST['parts'] ?? []);
        $d = (string)($_POST['repack'] ?? '');
        if ($l === '') $err = 'Please give the rig a name, for example "Sport rig" or "Wingsuit rig".';
        elseif (!rm_valid_date($d)) $err = 'Please pick the last repack date, today or within the last two years.';
        elseif (rm_upsert_rig($s['id'], $l, $g, $d) === false) $err = 'That is the most rigs we can track for one email.';
        else {
            $db->prepare('UPDATE subs SET confirmed = 1, unsubscribed = 0, updated = ? WHERE id = ?')->execute([$now, $s['id']]);
            rm_log($s['id'], 'rig added');
            $msg = 'Saved ' . $l . '. It is due by ' . rm_fmt(rm_due($d)) . '.';
            $add = null;
        }
    }
    $s = rm_get_by_token($t);
}

if (!$s) {
    $view = '<h1>Repack reminders</h1><p>That link doesn\'t work. It may have been copied only in part. Sign up again from <a href="/#myrig">My Rig</a>, or email <a href="mailto:suggestions@skymanuals.com">suggestions@skymanuals.com</a>.</p>';
} else {
    $hid = '<input type="hidden" name="t" value="' . rm_h($t) . '">';
    $act = function ($x, $r = 0) use ($hid) { return '<form method="post" action="/reminders/">' . $hid . '<input type="hidden" name="a" value="' . $x . '">' . ($r ? '<input type="hidden" name="r" value="' . (int)$r . '">' : ''); };
    $status = $s['unsubscribed'] ? 'Reminders are <b>off</b>.' : (!$s['confirmed'] ? 'Reminders are <b>waiting for you to confirm</b>.' : 'Reminders are <b>on</b>.');
    $rigs = rm_rigs($s['id']);
    $today = gmdate('Y-m-d');
    $view = '<h1>Your repack reminders</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . '</p>' : '')
        . '<p>Hi ' . rm_h($s['name']) . '. ' . $status . '</p>';
    if (!$s['confirmed'] && !$s['unsubscribed'] && !$msg) {
        $view .= $act('confirm') . '<button class="rm-btn">Confirm my reminders</button></form>';
    }
    if ($add && !$msg) {
        $view .= '<div class="rm-rig rm-new"><h2>Add this rig?</h2>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($add['l']) . '" required></label>'
            . rm_gear_selects($add['p'])
            . '<label>Last reserve repack <input type="date" name="repack" value="' . rm_h($add['d']) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add this rig</button></form></div>';
    }
    $view .= '<h2>Your rigs</h2><p class="meta">Repacked early, rode your reserve, or had it opened for an inspection? Just set the new repack date: the 180 days start over from there and your reminders reset.</p>';
    if (!$rigs) $view .= '<p>No rigs yet. Add one below.</p>';
    foreach ($rigs as $r) {
        $parts = rm_rig_parts($r);
        $r['gear'] = $parts ? rm_parts_text($parts) : $r['gear'];
        $days = rm_days_left($r['repack']);
        $hl = ($a === 'repacked' && (int)$r['id'] === $rid) ? ' rm-hl' : '';
        $state = $days < 0 ? '<span class="rm-due over">Overdue by ' . (-$days) . ' days</span>' : ($days <= 30 ? '<span class="rm-due warn">' . $days . ' days left</span>' : '<span class="rm-due">' . $days . ' days left</span>');
        $view .= '<div class="rm-rig' . $hl . '" id="rig-' . (int)$r['id'] . '"><h3>' . rm_h($r['label']) . ' ' . $state . '</h3>'
            . ($r['gear'] ? '<p class="meta">' . rm_h($r['gear']) . '</p>' : '')
            . '<p>Last reserve repack: <b>' . rm_h($r['repack']) . '</b><br>Due by: <b>' . rm_h(rm_fmt(rm_due($r['repack']))) . '</b></p>'
            . $act('date', $r['id']) . '<label>New repack date <input type="date" name="repack" value="' . ($hl ? $today : rm_h($r['repack'])) . '" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">' . ($hl ? 'Save my new repack date' : 'Update date') . '</button></form>'
            . '<details><summary>Edit gear, rename or remove</summary>'
            . $act('rename', $r['id']) . '<label>Rig name <input type="text" name="label" maxlength="40" value="' . rm_h($r['label']) . '" required></label>'
            . rm_gear_selects($parts) . '<button class="rm-btn">Save</button></form>'
            . $act('remove', $r['id']) . '<button class="rm-btn stop">Remove this rig</button></form></details></div>';
    }
    if (count($rigs) < RM_MAX_RIGS && !($add && !$msg)) {
        $view .= '<details class="rm-rig"' . (!$rigs ? ' open' : '') . '><summary><b>+ Add another rig</b></summary>' . $act('add')
            . '<label>Rig name <input type="text" name="label" maxlength="40" placeholder="Sport rig, Wingsuit rig, Tandem 2..." required></label>'
            . rm_gear_selects([])
            . '<label>Last reserve repack <input type="date" name="repack" max="' . $today . '" required></label>'
            . '<button class="rm-btn ok">Add rig</button></form></details>';
    }
    $view .= '<h2>Your name</h2>' . $act('name') . '<label>First name <input type="text" name="name" maxlength="60" value="' . rm_h($s['name']) . '" required></label><button class="rm-btn">Save</button></form>';
    if (!$s['unsubscribed']) {
        $view .= '<h2>Stop all reminders</h2>' . $act('unsub') . '<button class="rm-btn stop">' . ($a === 'unsub' && !$msg ? 'Yes, unsubscribe me' : 'Unsubscribe') . '</button></form>';
    }
    $view .= '<p class="meta">Keep this page bookmarked: it is your private link. Reminders are a courtesy. Your packing data card and your rigger are the official record. See our <a href="/privacy/" target="_blank" rel="noopener">privacy page</a>.</p>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Repack Reminders | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/reminders/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Manage your reserve repack reminders.">
<meta name="robots" content="noindex">
<meta property="og:url" content="https://www.skymanuals.com/reminders/">
<meta property="og:type" content="website">
<meta property="og:title" content="Repack Reminders | Sky Manuals">
<meta property="og:description" content="Manage your reserve repack reminders.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src https://*.clarity.ms https://c.bing.com https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com;
		default-src 'none';
		font-src 'self';
		form-action 'self';
		frame-src 'none';
		img-src 'self' data: https://*.clarity.ms https://c.bing.com https://*.google-analytics.com https://*.googletagmanager.com;
		manifest-src 'none';
		media-src 'self';
		object-src 'none';
		script-src 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline' https://www.googletagmanager.com https://www.clarity.ms https://*.clarity.ms;
		script-src-elem 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' https://www.googletagmanager.com https://www.clarity.ms https://*.clarity.ms;
		script-src-attr 'none';
		style-src 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171' 'unsafe-inline';
		style-src-elem 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171';
		style-src-attr 'none';
		worker-src 'self';
	">

<!-- Google tag (gtag.js) -->
<script async nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef" src="https://www.googletagmanager.com/gtag/js?id=G-41CDJZ0BLP"></script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-41CDJZ0BLP');
</script>
<!-- Microsoft Clarity -->
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
    (function(c,l,a,r,i,t,y){
        c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
        t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
        y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
    })(window, document, "clarity", "script", "zqnhtxkd7b");
</script>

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
			}
			.dark {
			--bg1: #242526;
			--bg2: #18191a;
			--bt1: #4d4f52;
			--tx1: #e4e6e7;
			--tx2: gray;
			--tx3: #bdc1c6;
			--hr1: #e4e6e7;
			}
			*{margin:0;border:0;padding:0;transition:background-color 0.5s,color 0.5s;}
			html,body{background-color:var(--bg2);height:calc(100%);}
			a{text-decoration:none;}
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
			background-color:#2ea372;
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
			#search{
			width:88.89vw;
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
			#search{
			width:800px;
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
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		header{flex-direction:column;align-items:center;}
		#nav{display:flex;justify-content:center;flex-wrap:wrap;}
		#nav a{color:var(--tx1);font-family:Verdana,sans-serif;font-weight:bold;}
		#nav a:hover,#nav a.on{text-decoration:underline;}
		body.sub header{display:flex;}
		#updates{display:none;margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}
		body.sub #updates{display:block;}
		#updates h2,.article h1,.article h2{font-family:caveat;color:var(--tx1);font-weight:bold;}
		#updates ul{list-style:none;}
		#updates li,.article{font-family:Verdana,sans-serif;line-height:1.55;}
		#updates .d{color:var(--tx2);font-weight:bold;}
		#updates a,.article a{color:#0057b8;text-decoration:underline;}
		.dark #updates a,.dark .article a{color:#7fb8ff;}
		.article{margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}
		.article p,.article ul,.article ol{margin-bottom:1em;}
		.article ul,.article ol{padding-left:1.4em;}
		.article .meta{color:var(--tx2);font-size:0.85em;}
		.article .callout{border-left:4px solid #0073e5;padding-left:1em;}
		.article .sources{font-size:0.85em;color:var(--tx2);}
		.newslist li{list-style:none;margin-bottom:1.2em;}
		.newslist a{font-weight:bold;}
		.hdr-r{display:flex;align-items:center;}
		.support-pill{font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#d6336c;border-radius:999px;text-decoration:none;white-space:nowrap;}
		.support-pill:hover{background-color:#b02457;}
		#site-footer{text-align:center;font-family:Verdana,sans-serif;color:var(--tx2);padding:0 16px 30px;}
		#site-footer p{margin:4px 0;}
		#site-footer a{color:var(--tx1);}
		@media(max-width:600px){#nav .nl{display:none;}}
		@media(min-width:1px) and (max-width:900px){
			#nav{gap:1.5vw 2.5vw;padding:0 1.5vw 2.223vw;}
			.hdr-r{gap:2.5vw;}
			.support-pill{font-size:3vw;padding:1.2vw 2.8vw;}
			#site-footer{font-size:3vw;}
			#nav a{font-size:3.2vw;}
			#nav.n7 a{font-size:2.95vw;}
			#nav.n7 .nl{display:none;}
			#updates{width:88.89vw;margin-bottom:5.556vw;padding:3.889vw 5.556vw;box-sizing:border-box;}
			#updates h2{font-size:5vw;}
			#updates li{font-size:2.778vw;margin-top:1.112vw;}
			.article{width:88.89vw;margin-top:5.556vw;margin-bottom:5.556vw;padding:4.445vw 5.556vw;box-sizing:border-box;font-size:3.6vw;}
			.article h1{font-size:7.223vw;margin-bottom:2.223vw;}
			.article h2{font-size:5.556vw;margin:4.445vw 0 1.112vw;}
		}
		@media(min-width:901px){
			#nav{gap:32px;padding:0 0 12px;}
			.hdr-r{gap:16px;}
			.support-pill{font-size:17px;padding:8px 18px;}
			#site-footer{font-size:14px;}
			#nav a{font-size:19px;}
			#updates{width:800px;margin-bottom:50px;padding:30px 50px;box-sizing:border-box;}
			#updates h2{font-size:38px;}
			#updates li{font-size:18px;margin-top:8px;}
			.article{width:800px;margin-top:50px;margin-bottom:50px;padding:40px 60px;box-sizing:border-box;font-size:18px;}
			.article h1{font-size:52px;margin-bottom:12px;}
			.article h2{font-size:36px;margin:32px 0 8px;}
		}
	</style>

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
			toggleBtn.innerHTML = isDark ? '<img src="/media/moon.svg">' : '<img src="/media/sun.svg">';
			};
			mql.addListener(e => setMode(e.matches));
			toggleBtn.addEventListener('click', () => setMode(!document.documentElement.classList.contains('dark')));
			toggleBtn.innerHTML = mode === 'dark' ? '<img src="/media/moon.svg">' : '<img src="/media/sun.svg">';
		});
		})();
	</script>
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">
		.rm-btn{font-family:Verdana,sans-serif;font-weight:bold;font-size:16px;color:#fff;background-color:#0073e5;border-radius:999px;padding:10px 20px;cursor:pointer;margin:6px 0;}
		.rm-btn.ok{background-color:#2ea372;}
		.rm-btn.stop{background-color:#d93025;}
		.rm-form label,.article form label{display:block;margin:8px 0;font-weight:bold;}
		.rm-rig{border:2px solid var(--bt1);border-radius:16px;padding:14px 18px;margin:14px 0;display:block;}
		.rm-rig h3{margin-top:0;}
		.rm-rig.rm-hl,.rm-new{border-color:#2ea372;}
		.rm-due{font-family:Verdana,sans-serif;font-size:13px;font-weight:bold;color:#fff;background-color:#2ea372;border-radius:999px;padding:2px 10px;vertical-align:3px;white-space:nowrap;}
		.rm-due.warn{background-color:#c77700;}.rm-due.over{background-color:#d93025;}
		.rm-err{border-color:#d93025;}
		.rm-rig summary{cursor:pointer;margin-top:8px;color:var(--tx2);}
		.rm-gear{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px;}
		.article form select{display:block;width:100%;max-width:100%;box-sizing:border-box;font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}
		.article form input{font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}
	</style>
</head>

<body class="sub">

<header id="header">
<div class="header">
<a href="/"><b class="title" draggable="false">SkyManuals.com</b></a>
<div class="hdr-r"><a href="/support/" class="support-pill">&#9829; Support</a><button id="toggle"><img src="/media/sun.svg" alt="Toggle dark mode"></button></div>
</div>
<nav id="nav" class="n7"><a href="/">Manuals</a><a href="/start/">Start<span class="nl"> Skydiving</span></a><a href="/news/">News</a><a href="/dropzones/">Dropzones</a><a href="/winds/">Winds</a><a href="/safety/">Safety</a><a href="/bulletins/">Bulletins</a></nav>
</header>

<main class="article">
<?php echo $view; ?>
</main>
<footer id="site-footer"><p>SkyManuals.com is free, forever. Built and kept current by an active skydiving instructor.</p><p><a href="/support/">&#9829; Support the site</a> &middot; <a href="/privacy/" target="_blank" rel="noopener">Privacy</a> &middot; <a href="mailto:suggestions@skymanuals.com">suggestions@skymanuals.com</a></p></footer>


</body>
</html>
