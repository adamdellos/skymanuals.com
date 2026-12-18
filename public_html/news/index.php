<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Skydiving &amp; Aviation News | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/news/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="News for skydivers, riggers and pilots: FAA rules, gear bulletins, USPA updates, records and live aviation headlines.">
<meta property="og:url" content="https://www.skymanuals.com/news/">
<meta property="og:type" content="website">
<meta property="og:title" content="Skydiving &amp; Aviation News | Sky Manuals">
<meta property="og:description" content="News for skydivers, riggers and pilots: FAA rules, gear bulletins, USPA updates, records and live aviation headlines.">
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
		form-action 'none';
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
<style nonce="8833aaad-f004-4fd9-88b6-bc3e6ded9171">.headlines li{list-style:none;margin-bottom:0.9em;}.headlines{padding-left:0;}.article h3{font-family:Verdana,sans-serif;color:var(--tx1);margin:1.2em 0 0.6em;}</style>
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
<h1>News</h1>
<p>What's new in skydiving, rigging and aviation: our own write-ups on the big stories, plus live headlines from the sources we follow.</p>
<h2>Our Coverage</h2>
<p class="meta">The stories that matter most to skydivers, riggers and jump pilots, summarized with sources.</p>
<ul class="newslist">
<li><span class="meta">December 17, 2026</span><br><a href="/news/house-passes-rotor-act-ads-b-in-mandate-heads-to-president/">House passes ROTOR Act: ADS-B In mandate heads to the president</a><br>Once it is signed, jump plane owners and operators have a fixed deadline to plan for. The final FAA rules will set the details, including exactly which aircraft can use a portable receiver.</li>
<li><span class="meta">December 7, 2026</span><br><a href="/news/congress-strikes-deal-on-aviation-safety-bill-ads-b-in/">Congress strikes deal on aviation safety bill: ADS-B In required by 2031</a><br>Jump planes and other GA aircraft that operate in ADS-B Out airspace will need a traffic-receiving solution within five years, though a portable unit may be enough for lighter aircraft.</li>
<li><span class="meta">November 26, 2026</span><br><a href="/news/women-s-head-up-formation-record-raised-to-34-in-eloy/">Women&#x27;s head-up formation record raised to 34 in Eloy</a><br>It is a new benchmark for women&#x27;s vertical formation flying and a reminder of the planning, oxygen and breakoff discipline that big-way jumps demand.</li>
<li><span class="meta">November 25, 2026</span><br><a href="/news/faa-updates-airworthiness-limitations-for-pilatus-pc-6/">FAA updates airworthiness limitations for Pilatus PC-6 Porter</a><br>The PC-6 Porter is a common jump plane, so drop zones that run one need to update its maintenance program before the effective date.</li>
<li><span class="meta">November 10, 2026</span><br><a href="/news/faa-final-rule-lets-single-engine-turbine-owners-use/">FAA final rule lets single-engine turbine owners use alternative inspection programs</a><br>Drop zones flying turbine Caravans may be able to move to a manufacturer inspection program that fits high-utilization jump operations better than the 100-hour cycle.</li>
<li><span class="meta">November 9, 2026</span><br><a href="/news/revised-lycoming-ad-widens-piston-pin-replacement-to/">Revised Lycoming AD widens piston-pin replacement to more engines</a><br>O-540 and IO-540 engines power many piston jump planes and GA aircraft, so owners should check whether their engine has the affected pin.</li>
<li><span class="meta">October 24, 2026</span><br><a href="/news/france-and-usa-share-top-honors-as-five-fai-world/">France and USA share top honors as five FAI world championships wrap up at Skydive Arizona</a><br>These results set the competitive standard across formation, artistic, canopy and speed disciplines for the next world-meet cycle.</li>
<li><span class="meta">October 19, 2026</span><br><a href="/news/upt-issues-information-bulletin-and-free-pin-cover-flap/">UPT issues information bulletin and free pin-cover flap upgrade for larger Vector SE containers</a><br>Riggers and owners of larger Vector SE rigs should plan the flap retrofit and pay close attention to reserve closing-loop length and pack volume.</li>
</ul>
<?php define('FEEDS_JSON', '[{"name":"Skydive Mag","url":"https://www.skydivemag.com/new/feed/","group":"sky","max":10},{"name":"CYPRES","url":"https://www.cypres.aero/feed/","group":"sky","max":5},{"name":"UPT","url":"https://uptvector.com/feed/","group":"sky","max":5},{"name":"Federal Register (Part 105)","url":"https://www.federalregister.gov/api/v1/documents.rss?conditions%5Bcfr%5D%5Btitle%5D=14&conditions%5Bcfr%5D%5Bpart%5D=105","group":"sky","max":5},{"name":"Federal Register","url":"https://www.federalregister.gov/api/v1/documents.rss?conditions%5Bterm%5D=parachute","group":"sky","max":5,"exclude":"golden|compensation|executive|securities|exchange|bank|pension"},{"name":"Federal Register (FAA rules)","url":"https://www.federalregister.gov/api/v1/documents.rss?conditions%5Bagencies%5D%5B%5D=federal-aviation-administration&conditions%5Btype%5D%5B%5D=RULE","group":"av","max":6,"include":"Pilatus|Textron|Cessna|Viking|Havilland|Twin Otter|Caravan|King Air|Beech|Lycoming|Pratt|Continental|parachute|Part 105"},{"name":"FAA","url":"https://www.faa.gov/rss.xml","group":"av","max":6},{"name":"AOPA","url":"https://www.aopa.org/rss","group":"av","max":8},{"name":"AVweb","url":"https://avweb.com/feed/","group":"av","max":8},{"name":"FLYING","url":"https://www.flyingmag.com/feed/","group":"av","max":6},{"name":"General Aviation News","url":"https://generalaviationnews.com/feed/atom","group":"av","max":6},{"name":"Plane & Pilot","url":"https://www.planeandpilotmag.com/feed/","group":"av","max":4}]'); ?>
<?php
// Live headlines for /news/. Built into public_html/news/index.php by src/build.py.
// Feeds come from src/feeds.json (embedded below by the builder as FEEDS_JSON).
// Results are cached for 30 minutes outside the web root, so visitors never wait on slow feeds.
header('Cache-Control: no-cache');   // browsers check for fresh headlines each visit
$feeds = json_decode(FEEDS_JSON, true);
// Public headlines only: the cache sits outside the web root whatever the server sets (dev and live share it).
$cacheDir = is_writable('/home/skymanuals') ? '/home/skymanuals/news-cache' : sys_get_temp_dir() . '/skymanuals-news';
$cacheFile = $cacheDir . '/headlines.json';
$ttl = 1800;

function sm_fetch_all($feeds) {
    $mh = curl_multi_init();
    $handles = [];
    foreach ($feeds as $i => $f) {
        $c = curl_init($f['url']);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'SkyManuals.com headline reader (+https://www.skymanuals.com/news/)']);
        curl_multi_add_handle($mh, $c);
        $handles[$i] = $c;
    }
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st == CURLM_OK);
    $items = [];
    foreach ($handles as $i => $c) {
        $body = curl_multi_getcontent($c);
        $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $c);
        curl_close($c);
        if ($code != 200 || !$body) continue;
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        if (!$xml) continue;
        $f = $feeds[$i];
        $entries = [];
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $it) $entries[] = [(string)$it->title, (string)$it->link, (string)$it->pubDate];
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $it) {
                $href = '';
                foreach ($it->link as $l) { $a = $l->attributes(); if (!isset($a['rel']) || (string)$a['rel'] === 'alternate') { $href = (string)$a['href']; break; } }
                $entries[] = [(string)$it->title, $href, (string)($it->published ?: $it->updated)];
            }
        }
        $n = 0;
        foreach ($entries as $e) {
            list($title, $link, $date) = $e;
            $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($title === '' || !preg_match('#^https?://#i', $link)) continue;
            if (!empty($f['include']) && !preg_match('/' . $f['include'] . '/i', $title)) continue;
            if (!empty($f['exclude']) && preg_match('/' . $f['exclude'] . '/i', $title)) continue;
            $ts = strtotime($date) ?: 0;
            if ($ts < time() - 60 * 86400) continue; // nothing older than 60 days
            $items[] = ['title' => $title, 'link' => $link, 'ts' => $ts, 'source' => $f['name'], 'group' => $f['group']];
            if (++$n >= ($f['max'] ?? 8)) break;
        }
    }
    curl_multi_close($mh);
    usort($items, function ($a, $b) { return $b['ts'] - $a['ts']; });
    return $items;
}

$data = null;
if (is_readable($cacheFile)) $data = json_decode((string)file_get_contents($cacheFile), true);
$stale = !$data || (time() - ($data['fetched'] ?? 0)) > $ttl;
if ($stale) {
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $lock = @fopen($cacheFile . '.lock', 'c');
    if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {          // one visitor refreshes; others get the cached copy
        $fresh = sm_fetch_all($feeds);
        if ($fresh) {
            $data = ['fetched' => time(), 'items' => $fresh];
            @file_put_contents($cacheFile . '.tmp', json_encode($data));
            @rename($cacheFile . '.tmp', $cacheFile);
        }
        flock($lock, LOCK_UN);
    }
    if ($lock) fclose($lock);
}
$items = $data['items'] ?? [];
$h = function ($s) { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); };
$groups = ['sky' => ['Skydiving & Gear', []], 'av' => ['Aviation', []]];
$seen = [];
foreach ($items as $it) {
    $key = strtolower($it['link']);
    if (isset($seen[$key]) || !isset($groups[$it['group']])) continue;
    $seen[$key] = 1;
    if (count($groups[$it['group']][1]) < 25) $groups[$it['group']][1][] = $it;
}
?>
<h2 id="live">Live Headlines</h2>
<p class="meta">Pulled automatically from the sources below<?php if (!empty($data['fetched'])) echo ', updated ' . $h(gmdate('M j, g:i a', $data['fetched'])) . ' UTC'; ?>. Links go to the original publisher.</p>
<?php foreach ($groups as $g): ?>
<h3><?php echo $h($g[0]); ?></h3>
<?php if (!$g[1]): ?><p class="meta">No new headlines right now. Check back soon.</p><?php else: ?>
<ul class="headlines">
<?php foreach ($g[1] as $it): ?>
<li><a href="<?php echo $h($it['link']); ?>" rel="noopener nofollow" target="_blank"><?php echo $h($it['title']); ?></a><br><span class="meta"><?php echo $h($it['source']); ?><?php if ($it['ts']) echo ' · ' . $h(gmdate('M j, Y', $it['ts'])); ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; endforeach; ?>

</main>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/foot.html'); ?>


</body>
</html>
