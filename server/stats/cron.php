<?php
// Hourly job (cPanel cron): count site traffic and manual use from the web server's access logs.
// It re-reads the current and previous month (monthly archive in ~/logs plus the live log) and
// rebuilds those days, so running it again never double counts. No IP addresses are stored:
// visitors are only told apart in memory while counting.
//
// Manual counts, per PDF per day:
//   views     the manual's page (or the old /viewer/?file= link) was opened
//   downloads the Download button (?dl=1) or an on-site download link
//   prints    the Print button (?print=1)
//   direct    the PDF itself was opened from outside the site (Google, a bookmark, a shared link)
// Each kind counts once per visitor per PDF per day, and only for people: visitors who sent the /hi.gif ping or
// loaded the site's fonts and icons that day, or who came to the PDF from a link elsewhere. Our own test tools add "SkyManualsTest" to their browser
// name and are skipped like bots.
//
// Safety: once a day the host empties the live log and only writes those lines into the monthly archive some
// minutes later. A run in that gap sees fewer lines than really exist. So each day remembers how many log lines
// it was counted from, and a day is only replaced when this run found at least as many; otherwise the earlier,
// fuller counts are kept and the next run fills it in.

require __DIR__ . '/lib.php';
date_default_timezone_set('America/Phoenix');
$started = microtime(true);
$home = '/home/skymanuals';

$catalog = json_decode((string)@file_get_contents($home . '/public_html/manuals/catalog.json'), true) ?: [];
$byUrl = [];
$byFile = [];
foreach ($catalog as $c) { $byUrl[$c['url']] = $c['file']; $byFile['/download/' . $c['file']] = $c['file']; }

$bot = '~skymanualstest|bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|httpclient|java/|go-http|headless|lighthouse|monitor|scan|fetch|okhttp|axios|ahrefs|semrush|mj12|dotbot|petal|yandex|baidu|applebot|gpt|claude|anthropic|perplexity|bytespider|meta-externalagent|meta-webindexer|amazon|dataforseo|bing|google(?!.*chrome)|^-$|^$~i';
$line_re = '~^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) (\S+) "([^"]*)" "([^"]*)"~';

// Months to (re)build: this one and the last one.
$now = new DateTime('now');
$months = [(clone $now)->modify('first day of last month'), (clone $now)->modify('first day of this month')];
$keep = [];
foreach ($months as $m) $keep[$m->format('Y-m')] = true;
$sources = [];
foreach ($months as $m) $sources[] = $home . '/logs/skymanuals.com-ssl_log-' . $m->format('M-Y') . '.gz';
$sources[] = $home . '/access-logs/skymanuals.com-ssl_log';

$seen = [];
$doc = [];      // day|file => [views, downloads, prints, direct]
$docU = [];     // dedupe keys
$docEv = [];    // [day, file, kind, who, from a link elsewhere]: counted at the end, people only (see below)
$pages = [];    // day|path => views
$site = [];     // day => [pageviews, visitors set, bot hits]
$pingers = [];  // day => set of visitors that sent the /hi.gif people ping
$assets = [];   // day => set of visitors that loaded fonts or icons from /media/
$refs = [];     // day|source => count
$miss = [];     // day|path => count (404s from people)
$lines = 0;
$dayLines = []; // day => log lines seen for it this run

function bump(&$a, $k, $i = null) { if ($i === null) { $a[$k] = ($a[$k] ?? 0) + 1; } else { if (!isset($a[$k])) $a[$k] = [0, 0, 0, 0]; $a[$k][$i]++; } }

foreach ($sources as $src) {
    if (!is_readable($src)) continue;
    $fh = substr($src, -3) === '.gz' ? @gzopen($src, 'rb') : @fopen($src, 'rb');
    if (!$fh) continue;
    $gz = substr($src, -3) === '.gz';
    while (($ln = $gz ? gzgets($fh, 16384) : fgets($fh, 16384)) !== false) {
        $h = md5($ln, true);
        if (isset($seen[$h])) continue;
        $seen[$h] = 1;
        if (!preg_match($line_re, $ln, $m)) continue;
        $lines++;
        [, $ip, $ts, $method, $target, $status, , $ref, $ua] = $m;
        $dt = DateTime::createFromFormat('d/M/Y:H:i:s O', $ts);
        if (!$dt) continue;
        $dt->setTimezone(new DateTimeZone('America/Phoenix'));
        if (!isset($keep[$dt->format('Y-m')])) continue;
        $day = $dt->format('Y-m-d');
        $dayLines[$day] = ($dayLines[$day] ?? 0) + 1;
        if (!isset($site[$day])) $site[$day] = [0, [], 0];
        if (preg_match($bot, $ua)) { $site[$day][2]++; continue; }
        if ($method !== 'GET') continue;
        $who = md5($ip . '|' . $ua);
        $parts = explode('?', $target, 2);
        $path = rawurldecode($parts[0]);
        $query = $parts[1] ?? '';
        $st = (int)$status;
        $refHost = strtolower((string)parse_url($ref, PHP_URL_HOST));
        $onSite = $refHost === 'www.skymanuals.com' || $refHost === 'skymanuals.com';

        // A PDF itself
        if (preg_match('~^/download/.+\.pdf$~i', $path)) {
            if (!in_array($st, [200, 206, 304], true)) continue;
            $file = $byFile[$path] ?? substr($path, strlen('/download/'));
            if (preg_match('~(^|&)dl=1~', $query)) $kind = 1;
            elseif (preg_match('~(^|&)print=1~', $query)) $kind = 2;
            elseif ($onSite) {
                $rp = rawurldecode((string)parse_url($ref, PHP_URL_PATH));
                if (isset($byUrl[$rp]) || strpos($rp, '/viewer/') === 0) continue;  // the page's own viewer loading it
                $kind = 1;                                                           // an older on-site download link
            } else $kind = 3;
            $k = $day . '|' . $file . '|' . $kind . '|' . $who;
            if (isset($docU[$k])) continue;
            $docU[$k] = 1;
            $docEv[] = [$day, $file, $kind, $who, $refHost !== '' && !$onSite];
            continue;
        }
        // People signals (see lib.php): the ping and the site's own fonts and icons
        if ($path === '/hi.gif') { if ($st === 200 || $st === 304) $pingers[$day][$who] = 1; continue; }
        if (preg_match('~^/media/[^/]+\.(ttf|svg)$~', $path)) { if ($st === 200 || $st === 304) $assets[$day][$who] = 1; continue; }
        // Pages people look at
        $isPage = substr($path, -1) === '/' || preg_match('~\.(html|php)$~', $path);
        if (!$isPage || strpos($path, '/admin/') === 0 || strpos($path, '/winds/metar.php') === 0 || strpos($path, '/reminders/') === 0 || strpos($path, '/myrig/') === 0) continue;
        if ($st === 404) { bump($miss, $day . '|' . substr($path, 0, 200)); continue; }
        if ($st !== 200 && $st !== 304) continue;
        $site[$day][0]++;
        $site[$day][1][$who] = 1;
        bump($pages, $day . '|' . substr($path, 0, 200));
        if ($refHost && !$onSite) {
            $srcName = preg_replace('~^(www\.|m\.|l\.|lm\.)~', '', $refHost);
            if (preg_match('~(^|\.)google\.~', $srcName)) $srcName = 'Google';
            elseif (preg_match('~(^|\.)bing\.com$~', $srcName)) $srcName = 'Bing';
            elseif (preg_match('~duckduckgo~', $srcName)) $srcName = 'DuckDuckGo';
            elseif (preg_match('~facebook\.com$~', $srcName)) $srcName = 'Facebook';
            elseif (preg_match('~instagram\.com$~', $srcName)) $srcName = 'Instagram';
            elseif (preg_match('~(chatgpt\.com|openai\.com)$~', $srcName)) $srcName = 'ChatGPT';
            bump($refs, $day . '|' . $srcName);
        }
        $vf = null;
        if (isset($byUrl[$path])) $vf = $byUrl[$path];
        elseif ($path === '/viewer/' && preg_match('~(^|&)file=([^&]+)~', $query, $q)) $vf = $byFile[rawurldecode($q[2])] ?? null;
        if ($vf !== null) {
            $k = $day . '|' . $vf . '|0|' . $who;
            if (!isset($docU[$k])) { $docU[$k] = 1; $docEv[] = [$day, $vf, 0, $who, false]; }
        }
    }
    $gz ? gzclose($fh) : fclose($fh);
}

// Manuals opened and downloaded count people only: a visitor who sent the people ping or loaded the site's own fonts
// and icons that day. Scrapers posing as browsers (one pulled the whole library on 2026-12-17) never do either.
// A PDF opened straight from a link elsewhere (a Google result) counts too: those visitors never load our pages.
$skipped = 0;
foreach ($docEv as [$d, $f, $kind, $who, $fromLink]) {
    if (isset($pingers[$d][$who]) || isset($assets[$d][$who]) || ($kind === 3 && $fromLink)) bump($doc, $d . '|' . $f, $kind);
    else $skipped++;
}

$db = st_db();
$db->beginTransaction();
// Which days to replace: only those this run saw at least as many log lines for as the last time they were counted.
$had = [];
foreach ($db->query('SELECT day, lines FROM day_lines') as $r) $had[$r['day']] = (int)$r['lines'];
$write = [];
$kept = 0;
foreach ($dayLines as $d => $n) { if ($n >= ($had[$d] ?? 0)) $write[$d] = true; else $kept++; }
foreach (['doc_day', 'page_day', 'site_day', 'ref_day', 'miss_day'] as $t) {
    $del = $db->prepare("DELETE FROM $t WHERE day = ?");
    foreach ($write as $d => $_) $del->execute([$d]);
}
$ins = $db->prepare('INSERT OR REPLACE INTO day_lines (day, lines) VALUES (?, ?)');
foreach ($write as $d => $_) $ins->execute([$d, $dayLines[$d]]);
$ins = $db->prepare('INSERT INTO doc_day (day, file, views, downloads, prints, direct) VALUES (?, ?, ?, ?, ?, ?)');
foreach ($doc as $k => $v) { [$d, $f] = explode('|', $k, 2); if (isset($write[$d])) $ins->execute([$d, $f, $v[0], $v[1], $v[2], $v[3]]); }
$ins = $db->prepare('INSERT INTO page_day (day, path, views) VALUES (?, ?, ?)');
foreach ($pages as $k => $v) { [$d, $p] = explode('|', $k, 2); if (isset($write[$d])) $ins->execute([$d, $p, $v]); }
$ins = $db->prepare('INSERT INTO site_day (day, pageviews, visitors, bot_hits, people_js, people_assets) VALUES (?, ?, ?, ?, ?, ?)');
foreach ($site as $d => $v) if (isset($write[$d])) $ins->execute([$d, $v[0], count($v[1]), $v[2], count($pingers[$d] ?? []), count(array_intersect_key($v[1], $assets[$d] ?? []))]);
$ins = $db->prepare('INSERT INTO ref_day (day, source, visits) VALUES (?, ?, ?)');
foreach ($refs as $k => $v) { [$d, $s] = explode('|', $k, 2); if (isset($write[$d])) $ins->execute([$d, $s, $v]); }
$ins = $db->prepare('INSERT INTO miss_day (day, path, hits) VALUES (?, ?, ?)');
foreach ($miss as $k => $v) { [$d, $p] = explode('|', $k, 2); if (isset($write[$d])) $ins->execute([$d, $p, $v]); }
$db->commit();

$summary = gmdate('c') . ' lines=' . $lines . ' days=' . count($site) . ' doc_rows=' . count($doc) . ' doc_not_people=' . $skipped . ' kept_days=' . $kept . ' secs=' . round(microtime(true) - $started, 1) . "\n";
file_put_contents(__DIR__ . '/data/cron-last.txt', $summary);

// Short report for the weekly summary: last 7 days, top documents and totals (titles and counts only).
$since = date('Y-m-d', strtotime('-6 days'));
$titles = [];
foreach ($catalog as $c) $titles[$c['file']] = $c['title'];
$rep = 'Last 7 days (since ' . $since . ")\n";
$t = $db->prepare('SELECT SUM(pageviews), SUM(visitors) FROM site_day WHERE day >= ?'); $t->execute([$since]); $r = $t->fetch(PDO::FETCH_NUM);
$rep .= 'page views=' . (int)$r[0] . ' visitors=' . (int)$r[1] . "\n";
$t = $db->prepare('SELECT file, SUM(views), SUM(direct), SUM(downloads + prints), SUM(views + direct + downloads + prints) n FROM doc_day WHERE day >= ? GROUP BY file ORDER BY n DESC LIMIT 10');
$t->execute([$since]);
foreach ($t->fetchAll(PDO::FETCH_NUM) as $r) $rep .= ($titles[$r[0]] ?? $r[0]) . ': page=' . $r[1] . ' direct=' . $r[2] . ' downloads=' . $r[3] . "\n";
file_put_contents(__DIR__ . '/data/week.txt', $rep);
if (PHP_SAPI === 'cli' && in_array('-v', $argv ?? [], true)) echo $summary;
