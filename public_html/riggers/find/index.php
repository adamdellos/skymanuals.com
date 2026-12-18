<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /riggers/find/ : the rigger locator. Riggers who listed themselves (confirmed and approved), plus every dropzone
// as an "ask about rigging" pin. The listings come from server/reminders/locator.php; the map is rigfind.js.
require '/home/skymanuals/reminders/locator.php';
header('Cache-Control: no-cache');   // a listing approved or removed shows at once
const RL_UNC = '[{"id": "az-desert-skies-rigging", "business": "Desert Skies Rigging (Pin Check LLC)", "city": "Eloy", "state": "AZ", "dz": "Skydive Arizona (Eloy, AZ)", "lat": 32.80405, "lng": -111.58194, "services": ["reserve"], "note": "The \\"Pin Check Rigging Loft\\" on the Skydive Arizona field: reserve repacks and gear maintenance.", "phone": "", "website": "", "contact_url": "https://www.skydiveaz.com/facilities/", "source": "https://www.skydiveaz.com/facilities/", "checked": "2026-12-14"}, {"id": "az-western-parachute-service", "business": "Western Parachute Service", "city": "Phoenix area", "state": "AZ", "dz": "", "lat": 33.4484, "lng": -112.074, "services": ["reserve", "repair", "sales"], "note": "Parachute repacking and repair, custom sewing, new and used rigs. Sport, pilot bailout and military gear. No street address published; pin is approximate.", "phone": "602-617-4464", "website": "https://westernparachuteservice.com/", "contact_url": "", "source": "https://westernparachuteservice.com/", "checked": "2026-12-14"}, {"id": "az-rigger-please", "business": "Rigger Please LLC", "city": "Phoenix area", "state": "AZ", "dz": "", "lat": 33.4684, "lng": -112.074, "services": ["reserve", "inspect"], "note": "Reserve inspection and repack for sport and pilot rigs; repairs quoted per job. Contact through the website form. The site has not been updated in a while, so call ahead. No street address published; pin is approximate.", "phone": "", "website": "http://riggerpleasellc.com/", "contact_url": "http://riggerpleasellc.com/?page_id=12", "source": "http://riggerpleasellc.com/?page_id=18", "checked": "2026-12-14"}]';   // unclaimed business listings (src/riggers-unclaimed.json), written by src/build.py
$rl = []; $ru = [];
try { $rl = rl_public(); } catch (Throwable $e) { $rl = []; }
try { $ru = rl_unc_public(json_decode(RL_UNC, true) ?: []); } catch (Throwable $e) { $ru = []; }
$n = count($rl);
$states = [];
foreach ($rl as $r) $states[$r['state']] = 1;
$view = '<h1>Find a Parachute Rigger Near You</h1>'
    . '<p>Need a reserve repack, an AAD service, a repair or a service bulletin inspection? <b>Blue pins</b> are FAA-certificated riggers who listed themselves here; we check each one against their certificate. '
    . ($ru ? '<b>Orange dots</b> are rigging businesses we added from their own websites; they have not claimed their listing yet, so call to check. ' : '')
    . '<b>Grey dots</b> are dropzones: most have a rigger on the field or can point you to one, so call ahead.</p>'
    . '<div id="rl-tools" class="hidden"><input id="rl-q" type="search" placeholder="Town, ZIP code or address" aria-label="Find riggers near a place"><button id="rl-go" type="button">Search</button>'
    . '<button id="rl-near" type="button">Near me</button><select id="rl-svc" aria-label="Service"><option value="">Any service</option>'
    . implode('', array_map(function ($s) { return '<option>' . rm_h($s) . '</option>'; }, RL_SERVICES)) . '</select>'
    . '<label class="rl-dzt"><input type="checkbox" id="rl-dz" checked> Show dropzones</label></div>'
    . '<div id="rl-map" role="region" aria-label="Map of riggers and dropzones"></div>'
    . '<p id="rl-status" class="meta" aria-live="polite">' . ($n ? $n . ' rigger' . ($n === 1 ? '' : 's') . ' listed in ' . count($states) . ' state' . (count($states) === 1 ? '' : 's') . '.' : 'No riggers have listed yet. Be the first!') . '</p>'
    . '<div id="rl-list"></div>'
    . '<div class="rm-box rl-cta"><h2>Are you a rigger?</h2><p>Put your loft on the map for free, so jumpers near you can find you. <a class="rm-btn ok" href="/riggers/find/add/">List my rigging services</a></p>'
    . '<p class="meta">Already listed? <a href="/riggers/find/add/">Update or remove your listing</a>. Riggers can also keep customer data cards and send repack reminders in the free <a href="/riggers/">rigger portal</a>.</p></div>'
    . '<script type="application/json" id="rl-data">' . json_encode($rl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>'
    . '<script type="application/json" id="rl-unc">' . json_encode($ru, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Find a Parachute Rigger Near You: Reserve Repacks and Rigging | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/riggers/find/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Find an FAA-certificated parachute rigger near you for reserve repacks, AAD service, repairs and inspections, plus every US dropzone to ask about rigging.">
<meta property="og:url" content="https://www.skymanuals.com/riggers/find/">
<meta property="og:type" content="website">
<meta property="og:title" content="Find a Parachute Rigger Near You: Reserve Repacks and Rigging | Sky Manuals">
<meta property="og:description" content="Find an FAA-certificated parachute rigger near you for reserve repacks, AAD service, repairs and inspections, plus every US dropzone to ask about rigging.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src 'self' https://photon.komoot.io https://*.clarity.ms https://c.bing.com https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com;
		default-src 'none';
		font-src 'self';
		form-action 'none';
		frame-src 'none';
		img-src 'self' data: https://tile.openstreetmap.org https://*.clarity.ms https://c.bing.com https://*.google-analytics.com https://*.googletagmanager.com;
		manifest-src 'none';
		media-src 'self';
		object-src 'none';
		script-src 'self' 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline' https://www.googletagmanager.com https://www.clarity.ms https://*.clarity.ms;
		script-src-elem 'self' 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' https://www.googletagmanager.com https://www.clarity.ms https://*.clarity.ms;
		script-src-attr 'none';
		style-src 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171' 'unsafe-inline';
		style-src-elem 'self' 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171';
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
/* required styles */

.leaflet-pane,
.leaflet-tile,
.leaflet-marker-icon,
.leaflet-marker-shadow,
.leaflet-tile-container,
.leaflet-pane > svg,
.leaflet-pane > canvas,
.leaflet-zoom-box,
.leaflet-image-layer,
.leaflet-layer {
	position: absolute;
	left: 0;
	top: 0;
	}
.leaflet-container {
	overflow: hidden;
	}
.leaflet-tile,
.leaflet-marker-icon,
.leaflet-marker-shadow {
	-webkit-user-select: none;
	   -moz-user-select: none;
	        user-select: none;
	  -webkit-user-drag: none;
	}
/* Prevents IE11 from highlighting tiles in blue */
.leaflet-tile::selection {
	background: transparent;
}
/* Safari renders non-retina tile on retina better with this, but Chrome is worse */
.leaflet-safari .leaflet-tile {
	image-rendering: -webkit-optimize-contrast;
	}
/* hack that prevents hw layers "stretching" when loading new tiles */
.leaflet-safari .leaflet-tile-container {
	width: 1600px;
	height: 1600px;
	-webkit-transform-origin: 0 0;
	}
.leaflet-marker-icon,
.leaflet-marker-shadow {
	display: block;
	}
/* .leaflet-container svg: reset svg max-width decleration shipped in Joomla! (joomla.org) 3.x */
/* .leaflet-container img: map is broken in FF if you have max-width: 100% on tiles */
.leaflet-container .leaflet-overlay-pane svg {
	max-width: none !important;
	max-height: none !important;
	}
.leaflet-container .leaflet-marker-pane img,
.leaflet-container .leaflet-shadow-pane img,
.leaflet-container .leaflet-tile-pane img,
.leaflet-container img.leaflet-image-layer,
.leaflet-container .leaflet-tile {
	max-width: none !important;
	max-height: none !important;
	width: auto;
	padding: 0;
	}

.leaflet-container img.leaflet-tile {
	/* See: https://bugs.chromium.org/p/chromium/issues/detail?id=600120 */
	mix-blend-mode: plus-lighter;
}

.leaflet-container.leaflet-touch-zoom {
	-ms-touch-action: pan-x pan-y;
	touch-action: pan-x pan-y;
	}
.leaflet-container.leaflet-touch-drag {
	-ms-touch-action: pinch-zoom;
	/* Fallback for FF which doesn't support pinch-zoom */
	touch-action: none;
	touch-action: pinch-zoom;
}
.leaflet-container.leaflet-touch-drag.leaflet-touch-zoom {
	-ms-touch-action: none;
	touch-action: none;
}
.leaflet-container {
	-webkit-tap-highlight-color: transparent;
}
.leaflet-container a {
	-webkit-tap-highlight-color: rgba(51, 181, 229, 0.4);
}
.leaflet-tile {
	filter: inherit;
	visibility: hidden;
	}
.leaflet-tile-loaded {
	visibility: inherit;
	}
.leaflet-zoom-box {
	width: 0;
	height: 0;
	-moz-box-sizing: border-box;
	     box-sizing: border-box;
	z-index: 800;
	}
/* workaround for https://bugzilla.mozilla.org/show_bug.cgi?id=888319 */
.leaflet-overlay-pane svg {
	-moz-user-select: none;
	}

.leaflet-pane         { z-index: 400; }

.leaflet-tile-pane    { z-index: 200; }
.leaflet-overlay-pane { z-index: 400; }
.leaflet-shadow-pane  { z-index: 500; }
.leaflet-marker-pane  { z-index: 600; }
.leaflet-tooltip-pane   { z-index: 650; }
.leaflet-popup-pane   { z-index: 700; }

.leaflet-map-pane canvas { z-index: 100; }
.leaflet-map-pane svg    { z-index: 200; }

.leaflet-vml-shape {
	width: 1px;
	height: 1px;
	}
.lvml {
	behavior: url(#default#VML);
	display: inline-block;
	position: absolute;
	}


/* control positioning */

.leaflet-control {
	position: relative;
	z-index: 800;
	pointer-events: visiblePainted; /* IE 9-10 doesn't have auto */
	pointer-events: auto;
	}
.leaflet-top,
.leaflet-bottom {
	position: absolute;
	z-index: 1000;
	pointer-events: none;
	}
.leaflet-top {
	top: 0;
	}
.leaflet-right {
	right: 0;
	}
.leaflet-bottom {
	bottom: 0;
	}
.leaflet-left {
	left: 0;
	}
.leaflet-control {
	float: left;
	clear: both;
	}
.leaflet-right .leaflet-control {
	float: right;
	}
.leaflet-top .leaflet-control {
	margin-top: 10px;
	}
.leaflet-bottom .leaflet-control {
	margin-bottom: 10px;
	}
.leaflet-left .leaflet-control {
	margin-left: 10px;
	}
.leaflet-right .leaflet-control {
	margin-right: 10px;
	}


/* zoom and fade animations */

.leaflet-fade-anim .leaflet-popup {
	opacity: 0;
	-webkit-transition: opacity 0.2s linear;
	   -moz-transition: opacity 0.2s linear;
	        transition: opacity 0.2s linear;
	}
.leaflet-fade-anim .leaflet-map-pane .leaflet-popup {
	opacity: 1;
	}
.leaflet-zoom-animated {
	-webkit-transform-origin: 0 0;
	    -ms-transform-origin: 0 0;
	        transform-origin: 0 0;
	}
svg.leaflet-zoom-animated {
	will-change: transform;
}

.leaflet-zoom-anim .leaflet-zoom-animated {
	-webkit-transition: -webkit-transform 0.25s cubic-bezier(0,0,0.25,1);
	   -moz-transition:    -moz-transform 0.25s cubic-bezier(0,0,0.25,1);
	        transition:         transform 0.25s cubic-bezier(0,0,0.25,1);
	}
.leaflet-zoom-anim .leaflet-tile,
.leaflet-pan-anim .leaflet-tile {
	-webkit-transition: none;
	   -moz-transition: none;
	        transition: none;
	}

.leaflet-zoom-anim .leaflet-zoom-hide {
	visibility: hidden;
	}


/* cursors */

.leaflet-interactive {
	cursor: pointer;
	}
.leaflet-grab {
	cursor: -webkit-grab;
	cursor:    -moz-grab;
	cursor:         grab;
	}
.leaflet-crosshair,
.leaflet-crosshair .leaflet-interactive {
	cursor: crosshair;
	}
.leaflet-popup-pane,
.leaflet-control {
	cursor: auto;
	}
.leaflet-dragging .leaflet-grab,
.leaflet-dragging .leaflet-grab .leaflet-interactive,
.leaflet-dragging .leaflet-marker-draggable {
	cursor: move;
	cursor: -webkit-grabbing;
	cursor:    -moz-grabbing;
	cursor:         grabbing;
	}

/* marker & overlays interactivity */
.leaflet-marker-icon,
.leaflet-marker-shadow,
.leaflet-image-layer,
.leaflet-pane > svg path,
.leaflet-tile-container {
	pointer-events: none;
	}

.leaflet-marker-icon.leaflet-interactive,
.leaflet-image-layer.leaflet-interactive,
.leaflet-pane > svg path.leaflet-interactive,
svg.leaflet-image-layer.leaflet-interactive path {
	pointer-events: visiblePainted; /* IE 9-10 doesn't have auto */
	pointer-events: auto;
	}

/* visual tweaks */

.leaflet-container {
	background: #ddd;
	outline-offset: 1px;
	}
.leaflet-container a {
	color: #0078A8;
	}
.leaflet-zoom-box {
	border: 2px dotted #38f;
	background: rgba(255,255,255,0.5);
	}


/* general typography */
.leaflet-container {
	font-family: "Helvetica Neue", Arial, Helvetica, sans-serif;
	font-size: 12px;
	font-size: 0.75rem;
	line-height: 1.5;
	}


/* general toolbar styles */

.leaflet-bar {
	box-shadow: 0 1px 5px rgba(0,0,0,0.65);
	border-radius: 4px;
	}
.leaflet-bar a {
	background-color: #fff;
	border-bottom: 1px solid #ccc;
	width: 26px;
	height: 26px;
	line-height: 26px;
	display: block;
	text-align: center;
	text-decoration: none;
	color: black;
	}
.leaflet-bar a,
.leaflet-control-layers-toggle {
	background-position: 50% 50%;
	background-repeat: no-repeat;
	display: block;
	}
.leaflet-bar a:hover,
.leaflet-bar a:focus {
	background-color: #f4f4f4;
	}
.leaflet-bar a:first-child {
	border-top-left-radius: 4px;
	border-top-right-radius: 4px;
	}
.leaflet-bar a:last-child {
	border-bottom-left-radius: 4px;
	border-bottom-right-radius: 4px;
	border-bottom: none;
	}
.leaflet-bar a.leaflet-disabled {
	cursor: default;
	background-color: #f4f4f4;
	color: #bbb;
	}

.leaflet-touch .leaflet-bar a {
	width: 30px;
	height: 30px;
	line-height: 30px;
	}
.leaflet-touch .leaflet-bar a:first-child {
	border-top-left-radius: 2px;
	border-top-right-radius: 2px;
	}
.leaflet-touch .leaflet-bar a:last-child {
	border-bottom-left-radius: 2px;
	border-bottom-right-radius: 2px;
	}

/* zoom control */

.leaflet-control-zoom-in,
.leaflet-control-zoom-out {
	font: bold 18px 'Lucida Console', Monaco, monospace;
	text-indent: 1px;
	}

.leaflet-touch .leaflet-control-zoom-in, .leaflet-touch .leaflet-control-zoom-out  {
	font-size: 22px;
	}


/* layers control */

.leaflet-control-layers {
	box-shadow: 0 1px 5px rgba(0,0,0,0.4);
	background: #fff;
	border-radius: 5px;
	}
.leaflet-control-layers-toggle {
	background-image: url(/dropzones/leaflet/images/layers.png);
	width: 36px;
	height: 36px;
	}
.leaflet-retina .leaflet-control-layers-toggle {
	background-image: url(/dropzones/leaflet/images/layers-2x.png);
	background-size: 26px 26px;
	}
.leaflet-touch .leaflet-control-layers-toggle {
	width: 44px;
	height: 44px;
	}
.leaflet-control-layers .leaflet-control-layers-list,
.leaflet-control-layers-expanded .leaflet-control-layers-toggle {
	display: none;
	}
.leaflet-control-layers-expanded .leaflet-control-layers-list {
	display: block;
	position: relative;
	}
.leaflet-control-layers-expanded {
	padding: 6px 10px 6px 6px;
	color: #333;
	background: #fff;
	}
.leaflet-control-layers-scrollbar {
	overflow-y: scroll;
	overflow-x: hidden;
	padding-right: 5px;
	}
.leaflet-control-layers-selector {
	margin-top: 2px;
	position: relative;
	top: 1px;
	}
.leaflet-control-layers label {
	display: block;
	font-size: 13px;
	font-size: 1.08333em;
	}
.leaflet-control-layers-separator {
	height: 0;
	border-top: 1px solid #ddd;
	margin: 5px -10px 5px -6px;
	}

/* Default icon URLs */
.leaflet-default-icon-path { /* used only in path-guessing heuristic, see L.Icon.Default */
	background-image: url(/dropzones/leaflet/images/marker-icon.png);
	}


/* attribution and scale controls */

.leaflet-container .leaflet-control-attribution {
	background: #fff;
	background: rgba(255, 255, 255, 0.8);
	margin: 0;
	}
.leaflet-control-attribution,
.leaflet-control-scale-line {
	padding: 0 5px;
	color: #333;
	line-height: 1.4;
	}
.leaflet-control-attribution a {
	text-decoration: none;
	}
.leaflet-control-attribution a:hover,
.leaflet-control-attribution a:focus {
	text-decoration: underline;
	}
.leaflet-attribution-flag {
	display: inline !important;
	vertical-align: baseline !important;
	width: 1em;
	height: 0.6669em;
	}
.leaflet-left .leaflet-control-scale {
	margin-left: 5px;
	}
.leaflet-bottom .leaflet-control-scale {
	margin-bottom: 5px;
	}
.leaflet-control-scale-line {
	border: 2px solid #777;
	border-top: none;
	line-height: 1.1;
	padding: 2px 5px 1px;
	white-space: nowrap;
	-moz-box-sizing: border-box;
	     box-sizing: border-box;
	background: rgba(255, 255, 255, 0.8);
	text-shadow: 1px 1px #fff;
	}
.leaflet-control-scale-line:not(:first-child) {
	border-top: 2px solid #777;
	border-bottom: none;
	margin-top: -2px;
	}
.leaflet-control-scale-line:not(:first-child):not(:last-child) {
	border-bottom: 2px solid #777;
	}

.leaflet-touch .leaflet-control-attribution,
.leaflet-touch .leaflet-control-layers,
.leaflet-touch .leaflet-bar {
	box-shadow: none;
	}
.leaflet-touch .leaflet-control-layers,
.leaflet-touch .leaflet-bar {
	border: 2px solid rgba(0,0,0,0.2);
	background-clip: padding-box;
	}


/* popup */

.leaflet-popup {
	position: absolute;
	text-align: center;
	margin-bottom: 20px;
	}
.leaflet-popup-content-wrapper {
	padding: 1px;
	text-align: left;
	border-radius: 12px;
	}
.leaflet-popup-content {
	margin: 13px 24px 13px 20px;
	line-height: 1.3;
	font-size: 13px;
	font-size: 1.08333em;
	min-height: 1px;
	}
.leaflet-popup-content p {
	margin: 17px 0;
	margin: 1.3em 0;
	}
.leaflet-popup-tip-container {
	width: 40px;
	height: 20px;
	position: absolute;
	left: 50%;
	margin-top: -1px;
	margin-left: -20px;
	overflow: hidden;
	pointer-events: none;
	}
.leaflet-popup-tip {
	width: 17px;
	height: 17px;
	padding: 1px;

	margin: -10px auto 0;
	pointer-events: auto;

	-webkit-transform: rotate(45deg);
	   -moz-transform: rotate(45deg);
	    -ms-transform: rotate(45deg);
	        transform: rotate(45deg);
	}
.leaflet-popup-content-wrapper,
.leaflet-popup-tip {
	background: white;
	color: #333;
	box-shadow: 0 3px 14px rgba(0,0,0,0.4);
	}
.leaflet-container a.leaflet-popup-close-button {
	position: absolute;
	top: 0;
	right: 0;
	border: none;
	text-align: center;
	width: 24px;
	height: 24px;
	font: 16px/24px Tahoma, Verdana, sans-serif;
	color: #757575;
	text-decoration: none;
	background: transparent;
	}
.leaflet-container a.leaflet-popup-close-button:hover,
.leaflet-container a.leaflet-popup-close-button:focus {
	color: #585858;
	}
.leaflet-popup-scrolled {
	overflow: auto;
	}

.leaflet-oldie .leaflet-popup-content-wrapper {
	-ms-zoom: 1;
	}
.leaflet-oldie .leaflet-popup-tip {
	width: 24px;
	margin: 0 auto;

	-ms-filter: "progid:DXImageTransform.Microsoft.Matrix(M11=0.70710678, M12=0.70710678, M21=-0.70710678, M22=0.70710678)";
	filter: progid:DXImageTransform.Microsoft.Matrix(M11=0.70710678, M12=0.70710678, M21=-0.70710678, M22=0.70710678);
	}

.leaflet-oldie .leaflet-control-zoom,
.leaflet-oldie .leaflet-control-layers,
.leaflet-oldie .leaflet-popup-content-wrapper,
.leaflet-oldie .leaflet-popup-tip {
	border: 1px solid #999;
	}


/* div icon */

.leaflet-div-icon {
	background: #fff;
	border: 1px solid #666;
	}


/* Tooltip */
/* Base styles for the element that has a tooltip */
.leaflet-tooltip {
	position: absolute;
	padding: 6px;
	background-color: #fff;
	border: 1px solid #fff;
	border-radius: 3px;
	color: #222;
	white-space: nowrap;
	-webkit-user-select: none;
	-moz-user-select: none;
	-ms-user-select: none;
	user-select: none;
	pointer-events: none;
	box-shadow: 0 1px 3px rgba(0,0,0,0.4);
	}
.leaflet-tooltip.leaflet-interactive {
	cursor: pointer;
	pointer-events: auto;
	}
.leaflet-tooltip-top:before,
.leaflet-tooltip-bottom:before,
.leaflet-tooltip-left:before,
.leaflet-tooltip-right:before {
	position: absolute;
	pointer-events: none;
	border: 6px solid transparent;
	background: transparent;
	content: "";
	}

/* Directions */

.leaflet-tooltip-bottom {
	margin-top: 6px;
}
.leaflet-tooltip-top {
	margin-top: -6px;
}
.leaflet-tooltip-bottom:before,
.leaflet-tooltip-top:before {
	left: 50%;
	margin-left: -6px;
	}
.leaflet-tooltip-top:before {
	bottom: 0;
	margin-bottom: -12px;
	border-top-color: #fff;
	}
.leaflet-tooltip-bottom:before {
	top: 0;
	margin-top: -12px;
	margin-left: -6px;
	border-bottom-color: #fff;
	}
.leaflet-tooltip-left {
	margin-left: -6px;
}
.leaflet-tooltip-right {
	margin-left: 6px;
}
.leaflet-tooltip-left:before,
.leaflet-tooltip-right:before {
	top: 50%;
	margin-top: -6px;
	}
.leaflet-tooltip-left:before {
	right: 0;
	margin-right: -12px;
	border-left-color: #fff;
	}
.leaflet-tooltip-right:before {
	left: 0;
	margin-left: -12px;
	border-right-color: #fff;
	}

/* Printing */

@media print {
	/* Prevent printers from removing background-images of controls. */
	.leaflet-control {
		-webkit-print-color-adjust: exact;
		print-color-adjust: exact;
		}
	}

</style>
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
	
		.rm-due.none{background-color:#5f6368;}
		.rg-sb td,.rg-log td a b{white-space:normal;} .rg-sb td{vertical-align:top;} .rg-sb select,.rg-sb input[type=text]{font-size:14px;padding:4px;max-width:220px;}
		tr.rg-done td{color:var(--tx2);} .rg-attn{border-color:#d93025;} .rg-attn ul{margin:4px 0;} .rg-attn h2{margin-top:0;} .gl-row{display:flex;gap:10px;flex-wrap:wrap;} .gl-hist td{white-space:normal;} .gl-list details summary{white-space:nowrap;}
		.rg-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;}
		.rg-nav{font-family:Verdana,sans-serif;font-size:15px;}
		.rg-link{background:none;border:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font-size:15px;padding:0;}
		.rg-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:0 14px;}
		.rg-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:0 18px;}
		.article form .rg-check{font-weight:normal;display:flex;gap:8px;align-items:flex-start;}
		.article form .rg-check input{margin-top:3px;}
		.rg-ratings{border:2px solid var(--bt1);border-radius:10px;padding:6px 12px 8px;margin:4px 0 12px;}
		.rg-ratings legend{font-weight:bold;padding:0 4px;}
		.rg-rgroup{display:flex;flex-wrap:wrap;align-items:center;gap:2px 18px;margin:4px 0;}
		.rg-rgroup .meta{flex-basis:100%;}
		.rg-rgroup .rg-check{margin:0;}
		.article form input[type=text],.article form input[type=email],.article form input[type=tel],.article form input[type=search]{width:100%;max-width:100%;box-sizing:border-box;}
		.article form textarea{display:block;width:100%;box-sizing:border-box;font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;font-family:inherit;}
		.rg-card,.rg-log{border-collapse:collapse;width:100%;margin:8px 0;font-size:15px;}
		.rg-card th,.rg-card td,.rg-log th,.rg-log td{text-align:left;padding:4px 6px;border-bottom:1px solid var(--bt1);vertical-align:middle;}
		.rg-card input,.article form .rg-card select{width:100%;box-sizing:border-box;margin:0;}
		.rm-rig details{margin:8px 0;}
		.rg-scroll{overflow-x:auto;}.rg-log td{white-space:nowrap;}
		.rg-st{font-family:Verdana,sans-serif;font-size:12px;font-weight:bold;border-radius:999px;padding:2px 9px;white-space:nowrap;vertical-align:3px;color:#fff;background-color:#5f6368;}
		.rg-st.ok{background-color:#1f7a52;}.rg-st.wait{background-color:#a15c00;}.rg-st.bad{background-color:#d93025;}
		.rm-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}
		@media(max-width:700px){.rg-card thead,.rg-card tr:first-child{display:none;}.rg-card tr,.rg-card td,.rg-card th{display:block;}.rg-card td{border:0;padding:2px 0;}.rg-card td input::placeholder{color:var(--tx2);}}
	
		#rl-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px;}
		#rl-tools.hidden{display:none;}
		#rl-tools input,#rl-tools select,#rl-tools button{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		#rl-tools input{flex:1 1 220px;}
		#rl-tools button{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}
		#rl-tools .rl-dzt{font-size:14px;display:flex;gap:4px;align-items:center;}
		#rl-map{height:60vh;min-height:360px;border-radius:12px;margin-bottom:8px;z-index:0;}
		.rl-card{font-family:Verdana,sans-serif;font-size:14px;line-height:1.5;}
		#rl-list .rl-card{border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;margin:0 0 10px;}
		.rl-rate{display:inline-block;font-size:12px;font-weight:bold;color:#fff;background-color:#1f7a52;border-radius:999px;padding:0 8px;margin-left:6px;}
		.rl-svcs{font-size:13px;}
		.rl-about{font-style:italic;}
		.rl-contact{margin-top:4px;font-weight:bold;}
		.rl-show{margin-top:6px;font-size:13px;background:none;border:0;color:var(--lk1);text-decoration:underline;cursor:pointer;padding:0;}
		.rl-cta{margin-top:18px;}
		.rl-utag{display:inline-block;font-size:12px;font-weight:bold;color:#fff;background-color:#b85c00;border-radius:999px;padding:0 8px;margin-left:6px;}
		#rl-list .rl-unc{border-color:#f28c28;}
		.rl-unote{font-size:12px;margin-top:4px;}
		.rl-claim{margin-bottom:16px;border-color:#f28c28;}
		.rl-cta .rm-btn{display:inline-block;text-decoration:none !important;color:#fff !important;}
		.rl-live{color:var(--ok);font-weight:bold;} .rl-wait{color:var(--warn);font-weight:bold;} .rl-off{color:#d93025;font-weight:bold;}
		.hidden{display:none;}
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
<script src="/dropzones/leaflet/leaflet.js"></script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">window.DZ=[{"name":"Alaska Skydive Center","city":"Palmer","state":"AK","lat":61.595,"lng":-149.0886,"website":"http://www.alaskaskydivecenter.com","uspa_id":270283},{"name":"Skydive Alabama","city":"Vinemont","state":"AL","lat":34.26826,"lng":-86.86099,"website":"http://www.skydivealabama.com","uspa_id":161400},{"name":"Skydive The Gulf","city":"Elberta","state":"AL","lat":30.4262,"lng":-87.5367,"website":"http://www.skydivethegulf.com","uspa_id":324581},{"name":"Paradise Valley Skydiving","city":"Clarksville","state":"AR","lat":35.4698,"lng":-93.4338,"website":"https://paradisevalleyskydiving.com","uspa_id":374075},{"name":"Skydive Fayetteville","city":"Fayetteville","state":"AR","lat":36.00508,"lng":-94.16993,"website":"http://www.fayettefall.com","uspa_id":301842},{"name":"Skydive Arizona","city":"Eloy","state":"AZ","lat":32.80405,"lng":-111.58194,"website":"http://www.skydiveaz.com","uspa_id":100765},{"name":"Skydive Marana","city":"Marana","state":"AZ","lat":32.41072,"lng":-111.22038,"website":"http://www.skydivemarana.com","uspa_id":334209},{"name":"Skydive Phoenix","city":"Maricopa","state":"AZ","lat":33.05382,"lng":-112.17687,"website":"http://www.skydivephoenix.com","uspa_id":247178},{"name":"Bay Area Skydiving","city":"Byron","state":"CA","lat":37.83516,"lng":-121.63264,"website":"http://www.bayareaskydiving.com","uspa_id":100788},{"name":"GoJump Oceanside","city":"Oceanside","state":"CA","lat":33.21715,"lng":-117.35231,"website":"http://www.gojump-oceanside.com","uspa_id":260943},{"name":"iSkydive America \u2013 Los Angeles","city":"Oxnard","state":"CA","lat":34.20841,"lng":-119.07928,"website":"https://iskydive.com/los-angeles","uspa_id":230395},{"name":"NorCal Skydiving","city":"Cloverdale","state":"CA","lat":38.77597,"lng":-122.99242,"website":"http://www.norcalskydiving.com","uspa_id":228310},{"name":"Pacific Coast Skydiving","city":"San Diego","state":"CA","lat":32.57162,"lng":-116.99328,"website":"http://www.pacificcoastskydiving.com","uspa_id":201619},{"name":"Porterville Training Facility","city":"Porterville","state":"CA","lat":36.03048,"lng":-119.05868,"website":"http://skydiveelsinore.com","uspa_id":377922},{"name":"Silicon Valley Skydiving","city":"San Martin","state":"CA","lat":37.07866,"lng":-121.59886,"website":"https://www.siliconvalleyskydiving.com","uspa_id":100834},{"name":"SkyDance SkyDiving","city":"Davis","state":"CA","lat":38.57939,"lng":-121.85694,"website":"https://skydanceskydiving.com","uspa_id":100791},{"name":"Skydive California","city":"Tracy","state":"CA","lat":37.73125,"lng":-121.33523,"website":"http://www.skydivecalifornia.com","uspa_id":301745},{"name":"Skydive Elsinore","city":"Lake Elsinore","state":"CA","lat":33.63149,"lng":-117.29576,"website":"http://www.skydiveelsinore.com","uspa_id":101344},{"name":"Skydive Golden Gate","city":"Novato","state":"CA","lat":38.14171,"lng":-122.55808,"website":"http://www.skydivegoldengate.com","uspa_id":301837},{"name":"Skydive Monterey Bay","city":"Marina","state":"CA","lat":36.68153,"lng":-121.76167,"website":"http://www.skydivemontereybay.com","uspa_id":118530},{"name":"Skydive Perris","city":"Perris","state":"CA","lat":33.76464,"lng":-117.219,"website":"http://www.skydiveperris.com","uspa_id":100778},{"name":"Skydive San Joaquin Valley","city":"Bakersfield","state":"CA","lat":35.09577,"lng":-119.07503,"website":"http://www.skydivesanjoaquinvalley.com","uspa_id":214766},{"name":"Skydive Santa Barbara, LLC","city":"Lompoc","state":"CA","lat":34.66562,"lng":-120.4675,"website":"http://www.skydivesantabarbara.com","uspa_id":100783},{"name":"Skydive Surfcity-Santa Cruz","city":"Watsonville","state":"CA","lat":36.95477,"lng":-121.7847,"website":"http://www.santacruz-skydiving.com","uspa_id":241369},{"name":"High Sky Adventure Parachute Club","city":"Penrose","state":"CO","lat":38.43376,"lng":-105.10256,"website":"","uspa_id":370692},{"name":"Mile-Hi Skydiving Center, Inc.","city":"Longmont","state":"CO","lat":40.1643,"lng":-105.16373,"website":"http://www.milehiskydiving.com","uspa_id":112530},{"name":"Skydive Colorado","city":"Limon","state":"CO","lat":39.33962,"lng":-103.69099,"website":"http://skydivecolorado.co","uspa_id":377993},{"name":"Skydive Colorado Springs","city":"Penrose","state":"CO","lat":38.43205,"lng":-105.10337,"website":"https://www.skydivecoloradosprings.com","uspa_id":377961},{"name":"Connecticut Parachutists, Inc.","city":"Ellington","state":"CT","lat":41.92542,"lng":-72.45711,"website":"http://www.skydivect.com","uspa_id":100483},{"name":"Skydive Danielson","city":"Danielson","state":"CT","lat":41.81974,"lng":-71.90096,"website":"http://www.skydivedanielson.com","uspa_id":201509},{"name":"Florida Skydive","city":"Coleman","state":"FL","lat":28.80487,"lng":-82.0678,"website":"http://www.floridaskydive.co","uspa_id":377976},{"name":"iSkydive America \u2013 Miami","city":"Homestead","state":"FL","lat":25.49923,"lng":-80.55424,"website":"http://www.iskydive.com/miami","uspa_id":138230},{"name":"Jump Florida Skydiving","city":"Lake Wales","state":"FL","lat":27.89605,"lng":-81.61935,"website":"http://www.jumpfloridaskydiving.com","uspa_id":101345},{"name":"Skydive Amelia Island","city":"Fernandina Beach","state":"FL","lat":30.61708,"lng":-81.46777,"website":"http://www.skydiveameliaisland.com","uspa_id":245007},{"name":"Skydive City Zephyrhills","city":"Zephyrhills","state":"FL","lat":28.22814,"lng":-82.15592,"website":"http://www.skydivecity.com","uspa_id":105454},{"name":"Skydive DeLand, Inc.","city":"DeLand","state":"FL","lat":29.06373,"lng":-81.27934,"website":"http://www.skydivedeland.com","uspa_id":100546},{"name":"Skydive Emerald Coast","city":"DeFuniak Springs","state":"FL","lat":30.4693,"lng":-87.5474,"website":"https://skydiveemeraldcoast.com","uspa_id":378052},{"name":"Skydive Key West","city":"Summerland Key","state":"FL","lat":24.64875,"lng":-81.57981,"website":"http://www.skydivekeywest.com","uspa_id":255694},{"name":"Skydive Palatka","city":"Palatka","state":"FL","lat":29.66074,"lng":-81.68243,"website":"https://sky-palatka.squarespace.com","uspa_id":120052},{"name":"Skydive Palm Beach","city":"Pahokee","state":"FL","lat":26.78503,"lng":-80.69336,"website":"http://www.skydivepalmbeach.com","uspa_id":231597},{"name":"Skydive Panama City","city":"Bonifay","state":"FL","lat":30.84948,"lng":-85.60415,"website":"http://www.skydivepanamacity.com","uspa_id":248202},{"name":"Skydive Sebastian","city":"Sebastian","state":"FL","lat":27.81323,"lng":-80.49558,"website":"http://www.skydiveseb.com","uspa_id":100549},{"name":"Skydive Space Center","city":"Titusville","state":"FL","lat":28.6206,"lng":-80.83207,"website":"http://www.skydivespacecenter.com","uspa_id":117482},{"name":"Skydive Spaceland-Clewiston","city":"Clewiston","state":"FL","lat":26.73563,"lng":-81.04807,"website":"http://skydivespaceland.com","uspa_id":100552},{"name":"Skydive SW Florida Club","city":"Punta Gorda","state":"FL","lat":26.96756,"lng":-81.91532,"website":"http://www.skydiveswflorida.com","uspa_id":197696},{"name":"Jump Georgia Skydiving","city":"Sylvania","state":"GA","lat":32.64971,"lng":-81.59237,"website":"http://www.jumpgeorgia.com","uspa_id":301825},{"name":"Skydive Atlanta","city":"Thomaston","state":"GA","lat":32.95181,"lng":-84.26261,"website":"http://www.skydiveatlanta.com","uspa_id":100538},{"name":"Skydive Georgia","city":"Cedartown","state":"GA","lat":34.01869,"lng":-85.14647,"website":"http://www.skydivegeorgia.com","uspa_id":135746},{"name":"Skydive Monroe","city":"Monroe","state":"GA","lat":33.78252,"lng":-83.6928,"website":"http://www.skydivemonroe.com","uspa_id":102600},{"name":"Skydive The Farm","city":"Cedartown","state":"GA","lat":34.01869,"lng":-85.14647,"website":"http://www.skydivethefarm.com","uspa_id":193132},{"name":"Big Island Gravity, LLC","city":"Hawii","state":"HI","lat":20.26519,"lng":-155.85994,"website":"http://www.skydivebig.com","uspa_id":301821},{"name":"GoJump Hawaii","city":"Waialua","state":"HI","lat":21.65357,"lng":-158.2063,"website":"http://www.gojump-america.com","uspa_id":101662},{"name":"Maui Skydiving","city":"Hana","state":"HI","lat":20.79521,"lng":-156.01477,"website":"http://www.mauiskydiving.info","uspa_id":344155},{"name":"Des Moines Skydivers","city":"Knoxville","state":"IA","lat":41.2967,"lng":-93.11054,"website":"http://www.desmoinesskydivers.com","uspa_id":100624},{"name":"Skydive Iowa","city":"Brooklyn","state":"IA","lat":41.74583,"lng":-92.40935,"website":"http://www.skydiveIA.com","uspa_id":100836},{"name":"DZONE Skydiving - Boise","city":"Parma","state":"ID","lat":43.77864,"lng":-116.93548,"website":"https://dzoneskydiving.com/idaho-boise/","uspa_id":128994},{"name":"Skydive Skydown","city":"Caldwell","state":"ID","lat":43.64186,"lng":-116.63578,"website":"https://skydiveskydown.com","uspa_id":377970},{"name":"Chicagoland Skydiving Center","city":"Rochelle","state":"IL","lat":41.893,"lng":-89.07829,"website":"http://www.perfectlygoodairplane.com","uspa_id":100856},{"name":"Mid-America Sport Parachute Club","city":"Taylorville","state":"IL","lat":39.53712,"lng":-89.32608,"website":"http://www.skydivetaylorville.net","uspa_id":100670},{"name":"SEMO Skydiving","city":"Cairo","state":"IL","lat":37.06238,"lng":-89.22115,"website":"https://www.semoskydiving.com","uspa_id":201082},{"name":"Skydive Chicago, Inc.","city":"Ottawa","state":"IL","lat":41.39978,"lng":-88.79392,"website":"http://www.skydivechicago.com","uspa_id":100665},{"name":"Blue Skies Skydiving Club","city":"Terre Haute","state":"IN","lat":39.45981,"lng":-87.30313,"website":"","uspa_id":363265},{"name":"Skydive Indianapolis","city":"Frankfort","state":"IN","lat":40.27616,"lng":-86.56273,"website":"http://www.skydiveindianapolis.com","uspa_id":119004},{"name":"Kansas State University Parachute Club","city":"Abilene","state":"KS","lat":38.90646,"lng":-97.23309,"website":"http://www.skydivekstate.com","uspa_id":100677},{"name":"Skydive Kentucky","city":"Elizabethtown","state":"KY","lat":37.686,"lng":-85.92503,"website":"https://skydivekentucky.com/","uspa_id":217961},{"name":"Cloud Chasers","city":"Slidell","state":"LA","lat":30.34447,"lng":-89.82303,"website":"http://cloudchasers-skydiving.com","uspa_id":343940},{"name":"Jumptown/MSPC, Inc.","city":"Orange","state":"MA","lat":42.57013,"lng":-72.28861,"website":"http://www.jumptown.com","uspa_id":100475},{"name":"Pepperell Skydiving Center","city":"Pepperell","state":"MA","lat":42.69862,"lng":-71.55006,"website":"http://www.skyjump.com","uspa_id":100477},{"name":"Skydive Chesapeake","city":"Ridgely","state":"MD","lat":38.96853,"lng":-75.84999,"website":"http://www.skydivechesapeake.com/","uspa_id":378003},{"name":"Skydive Coastal Maine","city":"Biddeford","state":"ME","lat":43.46391,"lng":-70.47289,"website":"http://www.skydivecoastalmaine.com","uspa_id":327678},{"name":"Skydive New England","city":"Lebanon","state":"ME","lat":43.37508,"lng":-70.92923,"website":"http://www.skydivenewengland.com","uspa_id":100478},{"name":"iSkydive America \u2013 Charlevoix","city":"Charlevoix","state":"MI","lat":45.30328,"lng":-85.26853,"website":"http://www.SkydiveCharlevoix.com","uspa_id":179778},{"name":"iSkydive America \u2013 Detroit","city":"Fowlerville","state":"MI","lat":42.71449,"lng":-84.05732,"website":"https://iskydive.com/detroit/","uspa_id":202337},{"name":"Midwest Freefall Sport Parachute Club, Inc.","city":"Ray","state":"MI","lat":42.76011,"lng":-82.94137,"website":"http://www.midwestfreefall.com","uspa_id":178560},{"name":"Skydive Broncos at Western Michigan University","city":"Michigan City","state":"MI","lat":42.16967,"lng":-84.2628,"website":"https://www.skydivebroncos.org","uspa_id":301805},{"name":"Skydive Tecumseh","city":"Jackson","state":"MI","lat":42.16967,"lng":-84.2628,"website":"http://www.skydivetecumseh.com","uspa_id":100622},{"name":"Skydive Adventures","city":"Luverne","state":"MN","lat":43.623,"lng":-96.21443,"website":"http://www.skydiveadventures.net","uspa_id":100658},{"name":"Skydive Northstar","city":"Waseca","state":"MN","lat":44.07346,"lng":-93.55294,"website":"http://www.skydivenorthstar.com","uspa_id":239916},{"name":"Flight Providers LLC","city":"Bolivar","state":"MO","lat":37.59821,"lng":-93.3495,"website":"http://www.flightproviders.com","uspa_id":322541},{"name":"Ozark Skydive Center","city":"Miller","state":"MO","lat":37.23175,"lng":-93.92901,"website":"http://OZSkydive.com","uspa_id":378086},{"name":"Skydive STL","city":"Sullivan","state":"MO","lat":38.23152,"lng":-91.16443,"website":"http://skydivingstl.com","uspa_id":338241},{"name":"DZONE Skydiving - Bozeman","city":"Three Forks","state":"MT","lat":45.88556,"lng":-111.56285,"website":"https://bozeman.dzoneskydiving.com/","uspa_id":342326},{"name":"Meadow Peak Skydiving","city":"Marion","state":"MT","lat":48.09808,"lng":-114.85294,"website":"http://www.meadowpeakskydiving.com","uspa_id":248343},{"name":"Skydive Glacier Country LLC","city":"Kalispell","state":"MT","lat":48.17857,"lng":-114.30374,"website":"https://skydiveglaciercountry.com/","uspa_id":378046},{"name":"Skydive Missoula","city":"Stevensville","state":"MT","lat":46.31304,"lng":-114.3101,"website":"http://www.skydivemissoula.com","uspa_id":378002},{"name":"Crystal Coast Skydiving","city":"Beaufort","state":"NC","lat":34.73407,"lng":-76.65439,"website":"http://crystalcoastskydiving.com","uspa_id":350014},{"name":"Piedmont Skydiving","city":"Salisbury","state":"NC","lat":35.64831,"lng":-80.51749,"website":"https://piedmontskydiving.com","uspa_id":249639},{"name":"Skydive Central North Carolina, LLC","city":"Maiden","state":"NC","lat":35.57638,"lng":-81.1137,"website":"","uspa_id":301771},{"name":"Skydive Coastal Carolinas","city":"Southport","state":"NC","lat":33.93081,"lng":-78.07336,"website":"http://www.skydivecoastalcarolinas.com","uspa_id":119011},{"name":"Skydive OBX","city":"Manteo","state":"NC","lat":35.91898,"lng":-75.69554,"website":"http://www.skydiveobx.com","uspa_id":246224},{"name":"Skydive Paraclete XP","city":"Raeford","state":"NC","lat":35.01866,"lng":-79.1892,"website":"http://www.skydiveparacletexp.com","uspa_id":301743},{"name":"Skydive Fargo! Inc.","city":"West Fargo","state":"ND","lat":46.90055,"lng":-96.91658,"website":"http://www.skydivefargo.com","uspa_id":100660},{"name":"Jump Omaha","city":"Plattsmouith","state":"NE","lat":40.95,"lng":-95.91778,"website":"https://jumpomaha.com/","uspa_id":370822},{"name":"Lincoln Sport Parachute Club","city":"Weeping Water","state":"NE","lat":40.8675,"lng":-96.11001,"website":"http://www.skydivelspc.com","uspa_id":100683},{"name":"iSkydive America - Philadelphia","city":"Lakewood","state":"NJ","lat":40.07005,"lng":-74.1718,"website":"http://iskydive.com/philadelphia","uspa_id":378017},{"name":"iSkydive America \u2013 New York City","city":"West Milford","state":"NJ","lat":41.12946,"lng":-74.34277,"website":"https://iskydive.com/new-york-city","uspa_id":360281},{"name":"Skydive Cross Keys","city":"Williamstown","state":"NJ","lat":39.70548,"lng":-75.033,"website":"http://www.skydivecrosskeys.com","uspa_id":100503},{"name":"Skydive East Coast","city":"West Creek","state":"NJ","lat":39.66508,"lng":-74.30756,"website":"http://www.skydiveeastcoast.com","uspa_id":265807},{"name":"Skydive Sussex","city":"Sussex","state":"NJ","lat":41.20028,"lng":-74.62305,"website":"http://www.skydivesussex.com","uspa_id":110335},{"name":"Southwest Skydive LLC","city":"Santa Teresa","state":"NM","lat":31.87674,"lng":-106.70837,"website":"http://southwestskydive.com","uspa_id":378019},{"name":"Viva Skydive","city":"Belen","state":"NM","lat":34.64611,"lng":-106.82819,"website":"https://www.vivaskydive.com","uspa_id":377945},{"name":"Fyrosity\u00ae","city":"Overton","state":"NV","lat":36.56148,"lng":-114.4406,"website":"http://www.skydivefyrositylasvegas.com","uspa_id":301811},{"name":"GoJump Las Vegas LLC","city":"Jean","state":"NV","lat":35.76827,"lng":-115.32964,"website":"http://www.gojump.vegas","uspa_id":186691},{"name":"Sin City Skydiving","city":"Jean","state":"NV","lat":35.7723,"lng":-115.3291,"website":"http://www.sincityskydiving.com","uspa_id":205432},{"name":"Skydive Lake Tahoe","city":"Minden","state":"NV","lat":39.0069,"lng":-119.75649,"website":"https://www.skydivelaketahoe.com","uspa_id":367507},{"name":"Skydive Las Vegas","city":"Boulder City","state":"NV","lat":35.94944,"lng":-114.85795,"website":"http://www.skydivelasvegas.com","uspa_id":100771},{"name":"Skydive Mesquite","city":"Mesquite","state":"NV","lat":36.83376,"lng":-114.05794,"website":"http://www.skydivemesquite.com","uspa_id":183847},{"name":"GoJump New York","city":"Shirley","state":"NY","lat":40.81533,"lng":-72.86603,"website":"http://gojump-newyork.com","uspa_id":378010},{"name":"Just Jump Skydiving","city":"Norwich","state":"NY","lat":42.56559,"lng":-75.54071,"website":"https://www.justjumpskydiving.com","uspa_id":368800},{"name":"Skydive Central New York, LLC.","city":"Weedsport","state":"NY","lat":43.08069,"lng":-76.53862,"website":"http://www.skydivecny.com","uspa_id":248772},{"name":"Skydive Saratoga","city":"Gansevoort","state":"NY","lat":43.18341,"lng":-73.63317,"website":"","uspa_id":338961},{"name":"Skydive Seneca Lake","city":"Ovid","state":"NY","lat":42.6542,"lng":-76.79595,"website":"https://skydivesenecalake.com","uspa_id":377960},{"name":"Skydive The Falls (Downtown Niagara)","city":"Niagara Falls","state":"NY","lat":43.10133,"lng":-78.95125,"website":"https://skydivethefalls.com/","uspa_id":378042},{"name":"Skydive The Falls (Youngstown)","city":"Youngstown","state":"NY","lat":43.26396,"lng":-78.96603,"website":"http://www.skydivethefalls.com","uspa_id":338705},{"name":"Skydive The Ranch","city":"Gardiner","state":"NY","lat":41.67425,"lng":-74.15023,"website":"http://www.skydivetheranch.com","uspa_id":150777},{"name":"WNYSkydiving","city":"Albion","state":"NY","lat":43.17353,"lng":-78.27463,"website":"http://www.wnyskydiving.com","uspa_id":234681},{"name":"Aerohio Skydiving Center","city":"Ashland","state":"OH","lat":40.89825,"lng":-82.25664,"website":"http://www.aerohio.com","uspa_id":100603},{"name":"Alliance Sport Parachute Club/Skydive Rick's","city":"Petersburg","state":"OH","lat":40.90062,"lng":-80.55535,"website":"http://www.skydivericks.com","uspa_id":100604},{"name":"Canton Air Sports","city":"Alliance","state":"OH","lat":40.97406,"lng":-81.10071,"website":"http://cantonairsports.com","uspa_id":100606},{"name":"Cleveland Skydiving Center","city":"Garrettsville","state":"OH","lat":41.35117,"lng":-81.09954,"website":"http://www.skydivecle.com","uspa_id":269032},{"name":"Start Skydiving","city":"Middletown","state":"OH","lat":39.53024,"lng":-84.39281,"website":"http://startskydiving.com","uspa_id":213955},{"name":"Oklahoma Skydiving Center","city":"Cushing","state":"OK","lat":35.95003,"lng":-96.77342,"website":"http://www.skydiveok.com","uspa_id":202953},{"name":"Skydive Airtight","city":"Skiatook","state":"OK","lat":36.35511,"lng":-96.01096,"website":"http://www.skydiveairtight.com","uspa_id":182532},{"name":"Eugene Skydivers","city":"Creswell","state":"OR","lat":43.93075,"lng":-123.00667,"website":"http://www.eugeneskydivers.com","uspa_id":100802},{"name":"Pacific Northwest Skydiving Center","city":"Mulino","state":"OR","lat":45.21632,"lng":-122.59008,"website":"http://www.pnwskydiving.com","uspa_id":301747},{"name":"Above the Poconos Skydivers / PA Skydive Center, Inc.","city":"Hazle Township","state":"PA","lat":40.98842,"lng":-75.9936,"website":"https://paskydive.com","uspa_id":373191},{"name":"Maytown Sport Parachute Club","city":"Marietta","state":"PA","lat":40.09221,"lng":-76.57436,"website":"http://www.skydivemspc.com","uspa_id":100501},{"name":"Pegasus Skydive Center","city":"Saylorsburg","state":"PA","lat":40.93353,"lng":-75.35294,"website":"https://skydivepegasus.com","uspa_id":374667},{"name":"Skydive Pennsylvania","city":"Mercer","state":"PA","lat":41.14603,"lng":-80.16775,"website":"http://www.skydivePA.com","uspa_id":108581},{"name":"Skydive Philadelphia","city":"Perkasie","state":"PA","lat":40.39217,"lng":-75.2861,"website":"http://www.skydivephiladelphia.com","uspa_id":193301},{"name":"Boston Skydive Center","city":"Smithfield","state":"RI","lat":41.92386,"lng":-71.48635,"website":"https://bostonskydivecenter.com/","uspa_id":247813},{"name":"Skydive Newport","city":"Middletown","state":"RI","lat":41.53244,"lng":-71.28154,"website":"http://www.skydivenewport.com","uspa_id":153827},{"name":"Flying Tigers SPC","city":"Anderson","state":"SC","lat":34.49354,"lng":-82.71126,"website":"http://www.ftspc.com","uspa_id":100534},{"name":"iSkydive Charleston SC","city":"Moncks Corner","state":"SC","lat":33.18863,"lng":-80.03631,"website":"http://iskydive.com/Charleston","uspa_id":378032},{"name":"Skydive Carolina!","city":"Chester","state":"SC","lat":34.78933,"lng":-81.19578,"website":"http://www.skydivecarolina.com","uspa_id":100525},{"name":"Upstate Skydiving, LLC","city":"Union","state":"SC","lat":34.68787,"lng":-81.64131,"website":"","uspa_id":355380},{"name":"Skydive South Dakota","city":"Hot Springs","state":"SD","lat":43.36894,"lng":-103.39255,"website":"https://www.skydivesouthdakota.com","uspa_id":378070},{"name":"Go Skydive Nashville","city":"Nashville","state":"TN","lat":36.17724,"lng":-86.8829,"website":"http://www.goskydivenashville.com","uspa_id":378047},{"name":"Jump TN","city":"Greeneville","state":"TN","lat":36.19601,"lng":-82.81099,"website":"http://www.jumptn.com","uspa_id":301770},{"name":"Middle Tennessee Skydiving","city":"McMinnville","state":"TN","lat":35.7003,"lng":-85.84259,"website":"http://MiddleTennesseeskydive.com","uspa_id":378049},{"name":"Music City Skydiving","city":"Waverly","state":"TN","lat":36.11186,"lng":-87.74158,"website":"http://www.musiccityskydiving.com","uspa_id":301769},{"name":"Skydive East Tennessee","city":"New Market","state":"TN","lat":36.0125,"lng":-83.5465,"website":"http://www.skydiveET.com","uspa_id":228388},{"name":"iSkydive America \u2013 Dallas","city":"Ennis","state":"TX","lat":32.32821,"lng":-96.66702,"website":"https://iskydive.com/dallas-fort-worth/","uspa_id":335399},{"name":"Skydive Castroville","city":"Castroville","state":"TX","lat":29.34344,"lng":-98.84816,"website":"http://skydivecastroville.com","uspa_id":337776},{"name":"Skydive East Texas","city":"Gladewater","state":"TX","lat":32.52952,"lng":-94.96815,"website":"https://www.skydiveeasttx.com/","uspa_id":100722},{"name":"Skydive Spaceland-Dallas","city":"Whitewright","state":"TX","lat":33.45428,"lng":-96.38165,"website":"http://dallas.skydivespaceland.com","uspa_id":100865},{"name":"Skydive Spaceland-Houston","city":"Rosharon","state":"TX","lat":29.35694,"lng":-95.4594,"website":"https://houston.skydivespaceland.com","uspa_id":159183},{"name":"Skydive Spaceland-San Marcos","city":"Fentress","state":"TX","lat":29.76828,"lng":-97.77528,"website":"http://sanmarcos.skydivespaceland.com","uspa_id":100738},{"name":"Texas Skydiving","city":"Lexington","state":"TX","lat":30.4167,"lng":-96.9675,"website":"https://texasskydiving.com","uspa_id":301839},{"name":"Ogden Skydiving Center","city":"Ogden","state":"UT","lat":41.19567,"lng":-112.01294,"website":"http://www.skydiveogden.com","uspa_id":110926},{"name":"Skydive Moab","city":"Moab","state":"UT","lat":38.75496,"lng":-109.75484,"website":"http://www.skydivemoab.com","uspa_id":190455},{"name":"Skydive the Wasatch","city":"Nephi","state":"UT","lat":39.73711,"lng":-111.86667,"website":"http://www.skydivethewasatch.com","uspa_id":301785},{"name":"Skydive Utah","city":"Erda","state":"UT","lat":40.86561,"lng":-112.30278,"website":"http://www.skydiveutah.com","uspa_id":150778},{"name":"iSkydive America \u2013 Washington, D.C.","city":"Midland","state":"VA","lat":38.59329,"lng":-77.71288,"website":"https://iskydive.com/dc/","uspa_id":240858},{"name":"No Limits Skydiving - West Point","city":"Mattaponi","state":"VA","lat":37.52133,"lng":-76.76275,"website":"http://www.nolimitsskydiving.com","uspa_id":254879},{"name":"Skydive Front Royal","city":"Front Royal","state":"VA","lat":38.91906,"lng":-78.25246,"website":"https://skydivefrontroyal.com","uspa_id":373221},{"name":"Skydive Orange, Inc.","city":"Orange","state":"VA","lat":38.24907,"lng":-78.04813,"website":"http://www.skydiveorange.com","uspa_id":100515},{"name":"Skydive Suffolk","city":"Suffolk","state":"VA","lat":36.67992,"lng":-76.60903,"website":"http://www.skydivesuffolk.com","uspa_id":100517},{"name":"Malone Parachute Club","city":"Swanton","state":"VT","lat":44.94028,"lng":-73.09746,"website":"https://skydive-vermont.com/","uspa_id":100481},{"name":"Vermont Skydiving Adventures Inc","city":"Addison","state":"VT","lat":44.06867,"lng":-73.37344,"website":"http://www.vermont-skydiving.com","uspa_id":100482},{"name":"Kapowsin Air Sports","city":"Shelton","state":"WA","lat":47.23356,"lng":-123.14756,"website":"http://www.skydivekapowsin.com","uspa_id":100814},{"name":"Rattlesnake Mountain Skydiving","city":"Prosser","state":"WA","lat":46.21311,"lng":-119.79077,"website":"http://www.rattlesnakemountainskydiving.com","uspa_id":335951},{"name":"Skydive Chelan","city":"Chelan","state":"WA","lat":47.86281,"lng":-119.9459,"website":"http://www.skydivechelan.com","uspa_id":269042},{"name":"Skydive Snohomish","city":"Snohomish","state":"WA","lat":47.90487,"lng":-122.10275,"website":"http://www.skydivesnohomish.com","uspa_id":377997},{"name":"Skydive Toledo","city":"Toledo","state":"WA","lat":46.47717,"lng":-122.80648,"website":"http://www.skydivetoledo.com","uspa_id":119092},{"name":"Skydive West Plains","city":"Ritzville","state":"WA","lat":47.16056,"lng":-118.29028,"website":"http://skydivewestplains.com","uspa_id":100819},{"name":"Seven Hills Skydivers of Madison, WI","city":"York Center","state":"WI","lat":43.2608,"lng":-89.06777,"website":"http://sevenhillsskydivers.org","uspa_id":100642},{"name":"Skydive Duluth","city":"Superior","state":"WI","lat":46.68113,"lng":-92.09778,"website":"http://skydiveduluth.com","uspa_id":301831},{"name":"Skydive Midwest","city":"Sturtevant","state":"WI","lat":42.70312,"lng":-87.95587,"website":"https://skydivemidwest.com/","uspa_id":192783},{"name":"Skydive Twin Cities","city":"Baldwin","state":"WI","lat":44.96464,"lng":-92.39054,"website":"https://www.skydivetwincities.com","uspa_id":140685},{"name":"Skydive Wissota / Indianhead SPC","city":"Chippewa Falls","state":"WI","lat":44.93351,"lng":-91.27313,"website":"http://www.skydivewissota.org","uspa_id":100647},{"name":"West Virginia Skydivers Inc","city":"Huntington","state":"WV","lat":38.50448,"lng":-82.32046,"website":"https://www.wvskydivers.com","uspa_id":238789},{"name":"Skydive Buckeye","city":"Buckeye","state":"AZ","lat":33.42253,"lng":-112.68623,"website":"https://skydivebuckeye.com/","uspa_id":null}];</script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
// SkyManuals rigger locator map. Leaflet (BSD-2-Clause) hosted at /dropzones/leaflet/.
// Riggers come from #rl-data (the page's own server); dropzones (window.DZ) are filled in by the builder.
// Searching a place asks Photon (OpenStreetMap data) for its position; "Near me" uses this device's location
// and sends it nowhere.
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var riggers = [];
  try { riggers = JSON.parse($("rl-data").textContent) || []; } catch (e) { riggers = []; }
  // Unclaimed: rigging businesses we listed from their own websites (src/riggers-unclaimed.json), until they claim or remove it.
  var unc = [];
  try { unc = JSON.parse($("rl-unc").textContent) || []; } catch (e) { unc = []; }
  unc.forEach(function (u) { u.unclaimed = true; u.name = u.business; });
  var dzs = window.DZ || [];
  L.Icon.Default.imagePath = "/dropzones/leaflet/images/";
  var map = L.map("rl-map", { scrollWheelZoom: false }).setView([39.5, -98.35], 4);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" rel="noopener" target="_blank">Leaflet</a>');
  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 18, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> contributors | Dropzones: USPA'
  }).addTo(map);
  map.on("focus", function () { map.scrollWheelZoom.enable(); });
  map.on("blur", function () { map.scrollWheelZoom.disable(); });

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function link(href, text, ext) { var a = el("a", "", text); a.href = href; if (ext) { a.target = "_blank"; a.rel = "noopener"; } return a; }
  function dirs(lat, lng) { return link("https://www.google.com/maps/dir/?api=1&destination=" + lat + "," + lng, "Directions", true); }
  function miles(m) { return m == null ? "" : " · " + (m < 10 ? m.toFixed(1) : Math.round(m)) + " mi"; }

  function uCard(r, mi) {
    var d = el("div", "rl-card rl-unc");
    d.appendChild(el("b", "", r.business));
    d.appendChild(el("span", "rl-utag", "Unclaimed"));
    d.appendChild(el("div", "meta", (r.dz ? "At " + r.dz : r.city + ", " + r.state) + miles(mi)));
    if (r.services && r.services.length) d.appendChild(el("div", "rl-svcs", r.services.join(" · ")));
    if (r.note) d.appendChild(el("div", "", r.note));
    var c = el("div", "rl-contact");
    if (r.phone) c.appendChild(link("tel:" + r.phone.replace(/[^0-9+]/g, ""), r.phone));
    if (r.website) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link(r.website, "Website", true)); }
    if (r.contact_url) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link(r.contact_url, "Contact details", true)); }
    if (c.childNodes.length) c.appendChild(document.createTextNode(" · "));
    c.appendChild(dirs(r.lat, r.lng));
    d.appendChild(c);
    var n = el("div", "rl-unote", "Unclaimed listing, from the business's own website, not checked by us" + (r.checked ? " (read " + r.checked + ")" : "") + ". ");
    if (r.source) n.appendChild(link(r.source, "Source", true));
    d.appendChild(n);
    var cl = el("div", "rl-unote"); cl.appendChild(link("/riggers/find/add/?claim=" + encodeURIComponent(r.id), "Is this your business? Claim or remove it"));
    d.appendChild(cl);
    return d;
  }
  function card(r, mi) {
    if (r.unclaimed) return uCard(r, mi);
    var d = el("div", "rl-card");
    d.appendChild(el("b", "", r.name));
    if (r.rating) d.appendChild(el("span", "rl-rate", r.rating));
    if (r.business) d.appendChild(el("div", "", r.business));
    d.appendChild(el("div", "meta", (r.dz ? "At " + r.dz : r.city + ", " + r.state) + miles(mi)));
    if (r.services && r.services.length) d.appendChild(el("div", "rl-svcs", r.services.join(" · ")));
    if (r.about) d.appendChild(el("div", "rl-about", r.about));
    var c = el("div", "rl-contact");
    if (r.phone) c.appendChild(link("tel:" + r.phone.replace(/[^0-9+]/g, ""), r.phone));
    if (r.email) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link("mailto:" + r.email, "Email")); }
    if (r.website) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link(r.website, "Website", true)); }
    if (c.childNodes.length) c.appendChild(document.createTextNode(" · "));
    c.appendChild(dirs(r.lat, r.lng));
    d.appendChild(c);
    return d;
  }
  function dzPop(dz) {
    var d = el("div", "rl-card");
    d.appendChild(el("b", "", dz.name));
    d.appendChild(el("div", "meta", dz.city + ", " + dz.state));
    d.appendChild(el("div", "", "Rigging: ask the dropzone. Most have a rigger on the field or can point you to one."));
    var c = el("div", "rl-contact");
    c.appendChild(dz.website ? link(dz.website, "Website", true) : link("https://www.uspa.org/DZdetails?accountnumber=" + dz.uspa_id, "View on USPA", true));
    c.appendChild(document.createTextNode(" · ")); c.appendChild(dirs(dz.lat, dz.lng));
    d.appendChild(c);
    return d;
  }

  var rMarks = riggers.map(function (r) { var m = L.marker([r.lat, r.lng], { title: r.name, zIndexOffset: 1000 }).bindPopup(function () { return card(r); }); m.r = r; return m; })
    // A loft at a dropzone sits a little east of the dropzone's grey dot, so both can be clicked.
    .concat(unc.map(function (r) { var m = L.circleMarker([r.lat, r.lng + (r.dz ? 0.012 : 0)], { radius: 9, color: "#7a3d00", weight: 2, fillColor: "#f28c28", fillOpacity: 0.95 }).bindPopup(function () { return card(r); }); m.r = r; return m; }));
  var dzLayer = L.layerGroup(dzs.map(function (dz) {
    var m = L.circleMarker([dz.lat, dz.lng], { radius: 6, color: "#555", weight: 1, fillColor: "#999", fillOpacity: 0.8 }).bindPopup(function () { return dzPop(dz); });
    m.dz = dz; return m;
  })).addTo(map);
  var rLayer = L.layerGroup().addTo(map);
  var here = null, hereMark = null;

  function dist(a) { return here ? here.distanceTo(L.latLng(a.lat, a.lng)) / 1609.34 : null; }
  function render() {
    var svc = $("rl-svc").value;
    var shown = rMarks.filter(function (m) { return !svc || (m.r.services || []).indexOf(svc) > -1; });
    rLayer.clearLayers(); shown.forEach(function (m) { rLayer.addLayer(m); });
    var list = $("rl-list"); list.textContent = "";
    var rs = shown.map(function (m) { return { r: m.r, mi: dist(m.r) }; });
    if (here) rs.sort(function (a, b) { return a.mi - b.mi; });
    else rs.sort(function (a, b) { return (a.r.state + a.r.city + a.r.name).localeCompare(b.r.state + b.r.city + b.r.name); });
    var top = here ? rs.slice(0, 10) : rs;
    if (top.length) {
      list.appendChild(el("h2", "", here ? "Riggers nearest you" : "All listed riggers and lofts"));
      top.forEach(function (x) {
        var c = card(x.r, x.mi);
        var b = el("button", "rl-show", "Show on map"); b.type = "button";
        b.addEventListener("click", function () { map.setView([x.r.lat, x.r.lng], 11); rMarks.filter(function (m) { return m.r === x.r; })[0].openPopup(); $("rl-map").scrollIntoView({ behavior: "smooth", block: "center" }); });
        c.appendChild(b); list.appendChild(c);
      });
    } else if (rMarks.length && svc) list.appendChild(el("p", "meta", "No listed rigger offers that service yet."));
    if (here) {
      var near = dzs.map(function (dz) { return { dz: dz, mi: dist(dz) }; }).sort(function (a, b) { return a.mi - b.mi; }).slice(0, 5);
      list.appendChild(el("h2", "", "Nearest dropzones (ask about rigging)"));
      near.forEach(function (x) { list.appendChild(dzPop(x.dz)).querySelector(".meta").textContent += miles(x.mi); });
      var pts = top.slice(0, 5).map(function (x) { return [x.r.lat, x.r.lng]; }).concat(near.slice(0, 3).map(function (x) { return [x.dz.lat, x.dz.lng]; }));
      pts.push([here.lat, here.lng]);
      map.fitBounds(L.latLngBounds(pts).pad(0.15), { maxZoom: 11 });
      var r0 = top[0];
      $("rl-status").textContent = r0 ? "Nearest listed rigger or loft: " + r0.r.name + " (" + Math.round(r0.mi) + " mi). Nearest dropzone: " + near[0].dz.name + " (" + Math.round(near[0].mi) + " mi)."
                                       : "No listed rigger near you yet. Nearest dropzone: " + near[0].dz.name + " (" + Math.round(near[0].mi) + " mi).";
    }
  }
  function setHere(lat, lng, label) {
    here = L.latLng(lat, lng);
    if (hereMark) map.removeLayer(hereMark);
    hereMark = L.circleMarker(here, { radius: 8, color: "#d93025", weight: 3, fillColor: "#fff", fillOpacity: 1 }).addTo(map).bindTooltip(label || "You");
    render();
  }

  $("rl-svc").addEventListener("change", render);
  $("rl-dz").addEventListener("change", function () { if (this.checked) dzLayer.addTo(map); else map.removeLayer(dzLayer); });
  $("rl-near").addEventListener("click", function () {
    var btn = this;
    if (!navigator.geolocation) { btn.textContent = "Location not available"; return; }
    btn.textContent = "Finding you…";
    navigator.geolocation.getCurrentPosition(function (p) { btn.textContent = "Near me"; setHere(p.coords.latitude, p.coords.longitude, "You"); },
      function () { btn.textContent = "Couldn't get your location"; }, { timeout: 10000 });
  });
  function search() {
    var q = $("rl-q").value.trim();
    if (!q) return;
    $("rl-status").textContent = "Looking up " + q + "…";
    fetch("https://photon.komoot.io/api/?limit=1&lang=en&lat=39.5&lon=-98.35&q=" + encodeURIComponent(q))
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var f = (j.features || [])[0];
        if (!f) { $("rl-status").textContent = "We couldn't find " + q + ". Try a town and state, or a ZIP code."; return; }
        var p = f.properties || {};
        setHere(f.geometry.coordinates[1], f.geometry.coordinates[0], [p.name, p.state].filter(Boolean).join(", "));
      })
      .catch(function () { $("rl-status").textContent = "The place search didn't answer. Try again, or use Near me."; });
  }
  $("rl-go").addEventListener("click", search);
  $("rl-q").addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); search(); } });

  // /riggers/find/?near=lat,lng (from a dropzone's popup) starts there.
  var nm = /[?&]near=(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/.exec(location.search);
  $("rl-tools").classList.remove("hidden");
  if (nm) setHere(+nm[1], +nm[2], "Here"); else render();
})();

</script>

</body>
</html>
