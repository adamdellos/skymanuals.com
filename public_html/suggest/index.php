<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /suggest/ : a short form for ideas, missing manuals and things that are wrong. Saved for the admin page and
// emailed to the suggestions inbox (server/reminders/suggest.php). Name and email are optional.
require '/home/skymanuals/reminders/suggest.php';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$err = ''; $done = isset($_GET['thanks']);
$f = ['topic' => 'idea', 'message' => '', 'name' => '', 'email' => '', 'page' => ''];
$from = (string)($_GET['from'] ?? '');
if (preg_match('#^/[A-Za-z0-9/_.\-]{0,200}$#', $from)) $f['page'] = $from;
if (isset($_GET['topic'], SG_TOPICS[$_GET['topic']])) $f['topic'] = $_GET['topic'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($f as $k => $v) $f[$k] = (string)($_POST[$k] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!rm_same_origin()) $err = 'Please send this from the form on this page.';
    elseif (($_POST['website'] ?? '') !== '') { header('Location: /suggest/?thanks=1', true, 303); exit; }   // a bot filled the hidden field
    elseif (!rm_rate_ok($ip, 5, 3600, 'sg')) $err = 'You have sent several suggestions in the last hour. Please try again a bit later, or email ' . SG_TO . '.';
    else {
        $err = sg_add($f['topic'], $f['message'], $f['name'], $f['email'], $f['page']);
        if ($err === '') { header('Location: /suggest/?thanks=1', true, 303); exit; }
    }
}

function sel($a, $b) { return $a === $b ? ' selected' : ''; }
if ($done) {
    $view = '<h1>Thank you!</h1><p>We got your message. Every one is read by a real person. If you left your email, we may write back.</p>'
          . '<p>Ideas we pick go on the <a href="/ideas/">ideas board</a>, where everyone can vote on them and add a &ldquo;yes, and&rdquo;.</p>'
          . '<p><a href="/ideas/">Vote on ideas</a> &middot; <a href="/updates/">See what has changed lately</a> &middot; <a href="/suggest/">Send another</a> &middot; <a href="/">Back to the manuals</a></p>';
} else {
    $opts = '';
    foreach (SG_TOPICS as $k => $label) $opts .= '<option value="' . rm_h($k) . '"' . sel($k, $f['topic']) . '>' . rm_h($label) . '</option>';
    $help = $f['topic'] === 'help';
    $view = ($help ? '<h1>Get help</h1><p>Tell us what you were trying to do and what happened instead. A real person reads every message. Leave your email so we can write back.</p>'
                   . '<p class="meta">Sign-in link not arriving? Check your spam folder first, and make sure it is the email you signed up with. Each link works once, within 24 hours.</p>'
                   : '<h1>Send us a suggestion</h1>'
          . '<p>SkyManuals.com grows from what jumpers, instructors, riggers and DZOs ask for. Tell us about a manual we are missing, a tool you wish existed, or anything that is wrong. Need help with something? Pick &ldquo;I need help&rdquo; below.</p>'
          . '<p>Feature ideas we pick go on the <a href="/ideas/">ideas board</a> for everyone to vote on. Your name and email are never shown there.</p>')
          . ($err !== '' ? '<p class="sg-err" role="alert">' . rm_h($err) . '</p>' : '')
          . '<form method="post" action="/suggest/" class="sg-form">'
          . '<label for="sg-topic">What is it about?</label><select id="sg-topic" name="topic">' . $opts . '</select>'
          . '<label for="sg-msg">' . ($help ? 'What happened?' : 'Your suggestion') . '</label><textarea id="sg-msg" name="message" rows="7" maxlength="4000" required>' . rm_h($f['message']) . '</textarea>'
          . '<label for="sg-name">Your name <span class="meta">(optional)</span></label><input id="sg-name" name="name" type="text" maxlength="80" autocomplete="name" value="' . rm_h($f['name']) . '">'
          . '<label for="sg-email">Your email <span class="meta">(' . ($help ? 'so we can reply' : 'optional, only if you would like a reply') . ')</span></label><input id="sg-email" name="email" type="email" maxlength="200" autocomplete="email" value="' . rm_h($f['email']) . '">'
          . '<div class="sg-hp" aria-hidden="true"><label for="sg-web">Leave this empty</label><input id="sg-web" name="website" type="text" tabindex="-1" autocomplete="off"></div>'
          . '<input type="hidden" name="page" value="' . rm_h($f['page']) . '">'
          . '<button type="submit" class="rm-btn">' . ($help ? 'Send' : 'Send suggestion') . '</button>'
          . '</form>'
          . '<p class="meta">We only use your email to reply, never for a mailing list. See our <a href="/privacy/">privacy page</a>. You can also email <a href="mailto:' . SG_TO . '">' . SG_TO . '</a>.</p>'
          . '<p><a href="/updates/">See everything we have added and improved</a></p>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Send a Suggestion | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/suggest/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Tell us about a missing manual, a tool you would like, or anything that is wrong on SkyManuals.com.">
<meta property="og:url" content="https://www.skymanuals.com/suggest/">
<meta property="og:type" content="website">
<meta property="og:title" content="Send a Suggestion | Sky Manuals">
<meta property="og:description" content="Tell us about a missing manual, a tool you would like, or anything that is wrong on SkyManuals.com.">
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
		script-src 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline';
		script-src-elem 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef';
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
	
		.sg-form label{display:block;font-weight:bold;margin:14px 0 4px;}
		.article .sg-form select,.article .sg-form input,.article .sg-form textarea{display:block;width:100%;max-width:640px;box-sizing:border-box;font-size:16px;padding:8px;border:2px solid var(--bt1);border-radius:8px;background-color:var(--bg2);color:var(--tx1);font-family:Verdana,sans-serif;}
		.sg-form .rm-btn{display:block;margin-top:16px;border:0;}
		.sg-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}
		.sg-err{border:2px solid #d93025;border-radius:10px;padding:8px 12px;font-weight:bold;}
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


</body>
</html>
