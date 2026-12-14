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
