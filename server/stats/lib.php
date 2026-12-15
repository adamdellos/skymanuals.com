<?php
// Site stats database: daily counts only (no IP addresses, no personal data).
// Lives outside the web root in /home/skymanuals/stats/data/stats.sqlite.

function st_db() {
    static $db = null;
    if ($db) return $db;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $db = new PDO('sqlite:' . $dir . '/stats.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('CREATE TABLE IF NOT EXISTS doc_day (day TEXT NOT NULL, file TEXT NOT NULL, views INTEGER NOT NULL DEFAULT 0,
        downloads INTEGER NOT NULL DEFAULT 0, prints INTEGER NOT NULL DEFAULT 0, direct INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE INDEX IF NOT EXISTS doc_day_i ON doc_day (day)');
    $db->exec('CREATE TABLE IF NOT EXISTS page_day (day TEXT NOT NULL, path TEXT NOT NULL, views INTEGER NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS page_day_i ON page_day (day)');
    $db->exec('CREATE TABLE IF NOT EXISTS site_day (day TEXT PRIMARY KEY, pageviews INTEGER NOT NULL, visitors INTEGER NOT NULL, bot_hits INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS ref_day (day TEXT NOT NULL, source TEXT NOT NULL, visits INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS miss_day (day TEXT NOT NULL, path TEXT NOT NULL, hits INTEGER NOT NULL)');
    // How many log lines each day was last counted from. A log line, once written, never goes away, so a day
    // is only recounted when at least as many lines are found for it (see cron.php).
    $db->exec('CREATE TABLE IF NOT EXISTS day_lines (day TEXT PRIMARY KEY, lines INTEGER NOT NULL)');
    // Estimated people (added 2026-12-15): people_js = browsers that sent the /hi.gif ping (a real browser that stayed
    // a few seconds or scrolled, tapped or typed); people_assets = page visitors that also loaded the site's fonts or
    // icons, which most bots skip. Older days only have the second.
    $cols = [];
    foreach ($db->query('PRAGMA table_info(site_day)') as $c) $cols[$c['name']] = 1;
    if (!isset($cols['people_js'])) $db->exec('ALTER TABLE site_day ADD COLUMN people_js INTEGER NOT NULL DEFAULT 0');
    if (!isset($cols['people_assets'])) $db->exec('ALTER TABLE site_day ADD COLUMN people_assets INTEGER NOT NULL DEFAULT 0');
    return $db;
}
