<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /ideas/ : the ideas board. People vote on features and build on them with a "Yes, and...".
// Everything shown here was approved by the owner in admin (server/reminders/ideas.php).
require '/home/skymanuals/reminders/ideas.php';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ajax = ($_SERVER['HTTP_X_SM'] ?? '') === 'vote';
$err = []; $added = (int)($_GET['added'] ?? 0);
$keep = ['id' => 0, 'message' => '', 'name' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $act = (string)($_POST['act'] ?? '');
    if (!rm_same_origin()) {
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'msg' => 'Please vote from this page.']); exit; }
        $err[$id] = 'Please send this from the form on this page.';
    } elseif ($act === 'vote') {
        [$ok, $voted, $n, $msg] = id_vote($id, $ip);
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => $ok, 'voted' => $voted, 'votes' => $n, 'msg' => $msg]); exit; }
        if (!$ok) $err[$id] = $msg; else { header('Location: /ideas/#idea-' . $id, true, 303); exit; }
    } elseif ($act === 'yes') {
        $keep = ['id' => $id, 'message' => (string)($_POST['message'] ?? ''), 'name' => (string)($_POST['name'] ?? '')];
        if (($_POST['website'] ?? '') !== '') { header('Location: /ideas/?added=' . $id . '#idea-' . $id, true, 303); exit; }   // a bot filled the hidden field
        if (!rm_rate_ok($ip, 6, 3600, 'iy')) $err[$id] = 'You have added several ideas in the last hour. Please try again a bit later.';
        else {
            $e = id_add_yes($id, $keep['message'], $keep['name']);
            if ($e === '') { header('Location: /ideas/?added=' . $id . '#idea-' . $id, true, 303); exit; }
            $err[$id] = $e;
        }
    }
}

$ideas = id_public();
$adds = id_adds('shown');
$mine = id_my_votes();
$cards = '';
foreach ($ideas as $i) {
    $id = (int)$i['id']; $done = $i['status'] === 'done'; $on = isset($mine[$id]);
    $n = (int)$i['votes']; $nv = $n . ($n === 1 ? ' vote' : ' votes');
    $vote = $done
        ? '<div class="iv-done"><b>' . $n . '</b><span>' . ($n === 1 ? 'vote' : 'votes') . '</span></div>'
        : '<form method="post" action="/ideas/" class="iv-f"><input type="hidden" name="act" value="vote"><input type="hidden" name="id" value="' . $id . '">'
          . '<button type="submit" class="iv' . ($on ? ' on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="Vote for this idea, ' . $nv . '">'
          . '<span class="ia" aria-hidden="true">&#9650;</span><b>' . $n . '</b><span class="il">' . ($on ? 'Voted' : 'Vote') . '</span></button></form>';
    $ya = '';
    foreach ($adds[$id] ?? [] as $a)
        $ya .= '<li><b>Yes, and</b> ' . nl2br(rm_h(preg_replace('/^\s*yes\s*,?\s*and\b[\s,.:;\x{2026}-]*/iu', '', $a['message']))) . ($a['name'] !== '' ? ' <span class="meta">&middot; ' . rm_h($a['name']) . '</span>' : '') . '</li>';
    $mine_err = $err[$id] ?? '';
    $form = $done ? '' : '<details class="ya"' . ($keep['id'] === $id || $mine_err !== '' ? ' open' : '') . '><summary>Yes, and...</summary>'
        . '<form method="post" action="/ideas/#idea-' . $id . '" class="ya-f"><input type="hidden" name="act" value="yes"><input type="hidden" name="id" value="' . $id . '">'
        . '<label for="ya-' . $id . '">Build on this idea</label>'
        . '<textarea id="ya-' . $id . '" name="message" rows="4" maxlength="1500" required placeholder="Yes, and... how would you use it, or what would make it even better?">' . ($keep['id'] === $id ? rm_h($keep['message']) : '') . '</textarea>'
        . '<label for="yn-' . $id . '">First name <span class="meta">(optional, shown with your addition)</span></label>'
        . '<input id="yn-' . $id . '" name="name" type="text" maxlength="40" autocomplete="given-name" value="' . ($keep['id'] === $id ? rm_h($keep['name']) : '') . '">'
        . '<div class="sg-hp" aria-hidden="true"><label for="yw-' . $id . '">Leave this empty</label><input id="yw-' . $id . '" name="website" type="text" tabindex="-1" autocomplete="off"></div>'
        . '<button type="submit" class="rm-btn">Add my &ldquo;yes, and&rdquo;</button>'
        . '<p class="meta">Like improv: build on the idea, don\'t knock it down. Additions show up after a quick review.</p></form></details>';
    $cards .= '<article class="idea' . ($done ? ' is-done' : '') . '" id="idea-' . $id . '">' . $vote . '<div class="ib">'
        . '<p class="ist st-' . rm_h($i['status']) . '">' . rm_h(ID_STATUS[$i['status']] ?? 'Open for votes') . '</p>'
        . '<h2>' . rm_h($i['title']) . '</h2>'
        . ($i['body'] !== '' ? '<p>' . nl2br(rm_h($i['body'])) . '</p>' : '')
        . ($i['link'] !== '' ? '<p><a href="' . rm_h($i['link']) . '"><b>' . ($done ? 'See it on the site' : 'Take a look') . '</b></a></p>' : '')
        . ($mine_err !== '' ? '<p class="sg-err" role="alert">' . rm_h($mine_err) . '</p>' : '')
        . ($added === $id ? '<p class="ya-ok" role="status">Thanks! Your &ldquo;yes, and&rdquo; will show here after a quick review.</p>' : '')
        . ($ya !== '' ? '<ul class="yes">' . $ya . '</ul>' : '')
        . $form . '</div></article>';
}
$view = '<h1>Ideas board</h1>'
      . '<p>Vote for what we build next. Tap <b>&#9650; Vote</b> on the ideas you want most, and tap again to take it back. Got something to add? Hit <b>Yes, and...</b> and build on it. Think improv: every idea gets better with a &ldquo;yes, and&rdquo;.</p>'
      . '<p>Have a new idea? <a href="/suggest/?topic=idea&amp;from=/ideas/">Send it in</a> and we\'ll put it on the board. See what already made it onto the site on <a href="/updates/">What\'s New</a>.</p>'
      . ($cards !== '' ? '<div class="ideas">' . $cards . '</div>' : '<p class="meta">The first ideas are on their way. <a href="/suggest/?topic=idea&amp;from=/ideas/">Send yours</a>.</p>')
      . '<p class="meta">Voting needs no sign-in and stores no personal details, just a random id in a cookie on this device so you can\'t vote twice. See our <a href="/privacy/">privacy page</a>.</p>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Ideas Board: Vote on What We Build Next | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/ideas/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Vote for the SkyManuals.com features you want next, and build on ideas with a yes, and. Free tools for skydivers, instructors, riggers and DZOs.">
<meta property="og:url" content="https://www.skymanuals.com/ideas/">
<meta property="og:type" content="website">
<meta property="og:title" content="Ideas Board: Vote on What We Build Next | Sky Manuals">
<meta property="og:description" content="Vote for the SkyManuals.com features you want next, and build on ideas with a yes, and. Free tools for skydivers, instructors, riggers and DZOs.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src 'self' https://*.clarity.ms https://c.bing.com https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com;
		default-src 'none';
		font-src 'self';
		form-action 'self';
		frame-src 'none';
		img-src 'self' data: blob: https://*.clarity.ms https://c.bing.com https://*.google-analytics.com https://*.googletagmanager.com;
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
	
		.sg-form label{display:block;font-weight:bold;margin:14px 0 4px;}
		.article .sg-form select,.article .sg-form input,.article .sg-form textarea{display:block;width:100%;max-width:640px;box-sizing:border-box;font-size:16px;padding:8px;border:2px solid var(--bt1);border-radius:8px;background-color:var(--bg2);color:var(--tx1);font-family:Verdana,sans-serif;}
		.sg-form .rm-btn{display:block;margin-top:16px;border:0;}
		.sg-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}
		.sg-err{border:2px solid #d93025;border-radius:10px;padding:8px 12px;font-weight:bold;}
	
		.ideas{display:flex;flex-direction:column;gap:16px;margin:20px 0;}
		.idea{display:flex;gap:16px;align-items:flex-start;border:2px solid var(--bt1);border-radius:14px;padding:16px;background-color:var(--bg2);scroll-margin-top:90px;}
		.idea:target{border-color:#0073e5;}
		.idea .ib{flex:1;min-width:0;}
		.idea h2{margin:2px 0 8px;font-size:21px;}
		.idea .ib>p{margin:0 0 10px;}
		.iv-f{margin:0;flex:none;}
		.iv,.iv-done{display:flex;flex-direction:column;align-items:center;justify-content:center;width:64px;min-height:72px;box-sizing:border-box;border-radius:12px;font-family:Verdana,sans-serif;color:var(--tx1);}
		.iv{border:2px solid var(--bt1);background-color:var(--bg1);cursor:pointer;padding:6px 4px;}
		.iv:hover{border-color:#0073e5;}
		.iv.on{border-color:#0073e5;background-color:#0073e5;color:#fff;}
		.iv .ia{font-size:16px;line-height:1;}
		.iv b,.iv-done b{font-size:20px;line-height:1.3;}
		.iv .il,.iv-done span{font-size:12px;}
		.iv-done{flex:none;border:2px dashed var(--bt1);}
		.ist{display:inline-block;font:bold 12px Verdana,sans-serif;text-transform:uppercase;letter-spacing:.04em;border-radius:999px;padding:3px 10px;margin:0 0 6px !important;border:1px solid var(--bt1);color:var(--tx2);}
		.ist.st-planned{border-color:#0073e5;color:#0073e5;}
		.ist.st-building{border-color:#b26a00;color:#b26a00;}
		.ist.st-done{border-color:#1e8e3e;color:#1e8e3e;}
		.yes{list-style:none;padding:0;margin:10px 0;}
		.yes li{border-left:3px solid #0073e5;padding:6px 10px;margin:0 0 8px;background-color:var(--bg1);border-radius:0 8px 8px 0;}
		.ya summary{cursor:pointer;font-weight:bold;color:var(--lk1);display:inline-block;padding:4px 0;}
		.ya-f label{display:block;font-weight:bold;margin:10px 0 4px;}
		.article .ya-f textarea,.article .ya-f input{display:block;width:100%;max-width:640px;box-sizing:border-box;font-size:16px;padding:8px;border:2px solid var(--bt1);border-radius:8px;background-color:var(--bg1);color:var(--tx1);font-family:Verdana,sans-serif;}
		.ya-f .rm-btn{display:block;margin-top:12px;border:0;}
		.ya-ok{border:2px solid #1e8e3e;border-radius:10px;padding:8px 12px;font-weight:bold;}
		.iv-msg{font-size:14px;color:#d93025;font-weight:bold;}
		@media(max-width:600px){.idea{gap:12px;padding:12px;}.iv,.iv-done{width:54px;min-height:64px;}.idea h2{font-size:18px;}}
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
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">document.addEventListener("submit",function(e){var f=e.target.closest&&e.target.closest(".iv-f");if(!f)return;e.preventDefault();
var b=f.querySelector(".iv");b.disabled=true;
fetch("/ideas/",{method:"POST",body:new FormData(f),headers:{"X-SM":"vote"},credentials:"same-origin"}).then(function(r){return r.json();}).then(function(d){b.disabled=false;
var card=f.closest(".idea"),m=card.querySelector(".iv-msg");if(m)m.remove();
if(!d.ok){m=document.createElement("p");m.className="iv-msg";m.setAttribute("role","alert");m.textContent=d.msg||"That vote did not go through.";card.querySelector(".ib").prepend(m);return;}
b.classList.toggle("on",d.voted);b.setAttribute("aria-pressed",d.voted?"true":"false");b.querySelector("b").textContent=d.votes;b.querySelector(".il").textContent=d.voted?"Voted":"Vote";
b.setAttribute("aria-label","Vote for this idea, "+d.votes+(d.votes===1?" vote":" votes"));}).catch(function(){f.submit();});});</script>

</body>
</html>
