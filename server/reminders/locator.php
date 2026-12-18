<?php
// Rigger locator: riggers who choose to be listed on /riggers/find/. Lives next to lib.php OUTSIDE public_html and
// uses the same database. A listing goes on the map only when its email is confirmed (the emailed link) AND the site
// owner approved it (certificate checked). Riggers already approved in the rigger portal are confirmed and approved
// at once. The certificate number and the email (unless they ask to show it) are never published.
require_once __DIR__ . '/riggers.php';

const RL_SERVICES = [
    'reserve' => 'Reserve repacks',
    'main' => 'Main packing',
    'aad' => 'AAD installs and service',
    'repair' => 'Canopy and container repairs',
    'lines' => 'Relines and riser work',
    'inspect' => 'Inspections and service bulletins',
    'tandem' => 'Tandem gear',
    'sales' => 'Gear sales and ordering',
];
const RL_RATINGS = ['Master Rigger', 'Senior Rigger', 'Rigger (other)'];
const RL_STATES = ['AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut',
    'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana',
    'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts', 'MI' => 'Michigan',
    'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire',
    'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
    'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas',
    'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
    'PR' => 'Puerto Rico', 'GU' => 'Guam', 'VI' => 'U.S. Virgin Islands'];
const RL_MAX_PENDING_DAY = 40;   // new listings from everyone together per day: a cap on a flood of junk

function rl_db() {
    static $done = false;
    $db = rg_db();
    if ($done) return $db;
    $db->exec("CREATE TABLE IF NOT EXISTS rl_listings (
        id INTEGER PRIMARY KEY, rigger_id INTEGER, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL, business TEXT NOT NULL DEFAULT '',
        rating TEXT NOT NULL DEFAULT '', services TEXT NOT NULL DEFAULT '', city TEXT NOT NULL, state TEXT NOT NULL, dz TEXT NOT NULL DEFAULT '',
        lat REAL, lng REAL, phone TEXT NOT NULL DEFAULT '', show_email INTEGER NOT NULL DEFAULT 0, website TEXT NOT NULL DEFAULT '',
        about TEXT NOT NULL DEFAULT '', cert TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'pending', confirmed INTEGER NOT NULL DEFAULT 0,
        key_hash TEXT NOT NULL DEFAULT '', link_sends TEXT NOT NULL DEFAULT '', created TEXT NOT NULL, updated TEXT, approved_at TEXT)");
    // Unclaimed listings (src/riggers-unclaimed.json, built into the pages): ids taken off the map by their business
    // (kind 'removed', at once), or claimed by a rigger's own listing (kind 'claimed': hidden once that listing is public).
    $db->exec("CREATE TABLE IF NOT EXISTS rl_hidden (uid TEXT PRIMARY KEY, kind TEXT NOT NULL, listing_id INTEGER, created TEXT NOT NULL)");
    $done = true;
    return $db;
}
function rl_q($sql, $args = []) { $st = rl_db()->prepare($sql); $st->execute($args); return $st; }
function rl_khash($k) { return hash('sha256', 'sm-rl|' . $k); }
function rl_by_key($k) {
    if (!is_string($k) || !preg_match('/^[a-f0-9]{40}$/', $k)) return null;
    return rl_q('SELECT * FROM rl_listings WHERE key_hash = ?', [rl_khash($k)])->fetch(PDO::FETCH_ASSOC) ?: null;
}
function rl_by_email($e) { return rl_q('SELECT * FROM rl_listings WHERE email = ?', [rg_norm_email($e)])->fetch(PDO::FETCH_ASSOC) ?: null; }
function rl_get($id) { return rl_q('SELECT * FROM rl_listings WHERE id = ?', [(int)$id])->fetch(PDO::FETCH_ASSOC) ?: null; }
// A fresh manage link. Every new one replaces the last, so an old email stops working once a new link is asked for.
function rl_new_key($id) {
    $k = bin2hex(random_bytes(20));
    rl_q('UPDATE rl_listings SET key_hash = ? WHERE id = ?', [rl_khash($k), (int)$id]);
    return $k;
}
function rl_manage_url($k) { return RM_SITE . '/riggers/find/add/?k=' . $k; }

// City and state to a map point (the town, not an address), through Photon (OpenStreetMap data), the geocoder
// the winds page already uses. Returns [lat, lng] or null.
function rl_geocode($city, $state) {
    $name = RL_STATES[$state] ?? '';
    if ($name === '' || $city === '') return null;
    $url = 'https://photon.komoot.io/api/?limit=8&lang=en&osm_tag=place&q=' . rawurlencode($city . ', ' . $name . ', USA');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'SkyManuals.com rigger locator (https://www.skymanuals.com/riggers/find/)']);
    $b = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 || !$b) return null;
    $j = json_decode($b, true);
    foreach ($j['features'] ?? [] as $f) {
        $p = $f['properties'] ?? [];
        $c = $f['geometry']['coordinates'] ?? null;
        if (!$c || strtoupper($p['countrycode'] ?? '') !== 'US') continue;
        if (strcasecmp((string)($p['state'] ?? ''), $name) !== 0 && !in_array($state, ['PR', 'GU', 'VI', 'DC'], true)) continue;
        return [round((float)$c[1], 4), round((float)$c[0], 4)];
    }
    return null;
}

// The form's fields, cleaned. Returns [fields, error].
function rl_clean($in, $dzs) {
    $f = [];
    $f['name'] = rm_clean_text($in['name'] ?? '', 60);
    $f['business'] = rm_clean_text($in['business'] ?? '', 80);
    $f['rating'] = in_array($in['rating'] ?? '', RL_RATINGS, true) ? $in['rating'] : '';
    $f['services'] = implode(',', array_values(array_intersect(array_keys(RL_SERVICES), (array)($in['services'] ?? []))));
    $f['city'] = rm_clean_text($in['city'] ?? '', 60);
    $f['state'] = isset(RL_STATES[$in['state'] ?? '']) ? $in['state'] : '';
    $f['dz'] = '';
    $dz = (string)($in['dz'] ?? '');
    if ($dz !== '' && isset($dzs[$dz])) $f['dz'] = $dz;
    $f['phone'] = preg_match('/^[0-9 ()+.\-]{7,25}$/', trim((string)($in['phone'] ?? ''))) ? trim($in['phone']) : '';
    $f['show_email'] = !empty($in['show_email']) ? 1 : 0;
    $w = trim((string)($in['website'] ?? ''));
    if ($w !== '' && !preg_match('~^https?://~i', $w)) $w = 'https://' . $w;
    $f['website'] = ($w !== '' && filter_var($w, FILTER_VALIDATE_URL) && preg_match('~^https?://[a-z0-9.-]+\.[a-z]{2,}(/[^\s<>"]*)?$~i', $w) && strlen($w) <= 200) ? $w : '';
    $a = trim(preg_replace('/\s+/', ' ', (string)($in['about'] ?? '')));
    $f['about'] = (mb_strlen($a) <= 300 && !preg_match('/[<>]|https?:|www\./i', $a)) ? $a : '';
    $f['cert'] = preg_match('/^[A-Za-z0-9 \-]{4,20}$/', trim((string)($in['cert'] ?? ''))) ? trim($in['cert']) : '';
    if ($f['name'] === '') return [$f, 'Please enter your name (no web addresses).'];
    if ($f['rating'] === '') return [$f, 'Please pick your rigger rating.'];
    if ($f['city'] === '' || $f['state'] === '') return [$f, 'Please enter your city and state.'];
    if ($f['services'] === '') return [$f, 'Please tick at least one service.'];
    if ($f['cert'] === '') return [$f, 'Please enter your FAA rigger certificate number (we only use it to check your listing; it is never shown).'];
    if (trim((string)($in['phone'] ?? '')) !== '' && $f['phone'] === '') return [$f, 'That phone number does not look right.'];
    if (trim((string)($in['website'] ?? '')) !== '' && $f['website'] === '') return [$f, 'That website address does not look right.'];
    if (trim((string)($in['about'] ?? '')) !== '' && $f['about'] === '') return [$f, 'Please keep "about" under 300 characters, with no web addresses.'];
    if ($f['phone'] === '' && !$f['show_email'] && $f['website'] === '') return [$f, 'Please give jumpers at least one way to reach you: a phone, a website, or show your email.'];
    return [$f, ''];
}

// Where the pin goes: the dropzone you work at, or your town.
function rl_place(&$f, $dzs) {
    if ($f['dz'] !== '' && isset($dzs[$f['dz']])) { [$f['lat'], $f['lng']] = [$dzs[$f['dz']]['lat'], $dzs[$f['dz']]['lng']]; return true; }
    $p = rl_geocode($f['city'], $f['state']);
    if (!$p) return false;
    [$f['lat'], $f['lng']] = $p;
    return true;
}

function rl_save_new($email, $f, $rigger_id = null, $approved = false) {
    $now = gmdate('c');
    rl_q('INSERT INTO rl_listings (rigger_id, email, name, business, rating, services, city, state, dz, lat, lng, phone, show_email, website, about, cert, status, confirmed, created, updated, approved_at)
          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$rigger_id, rg_norm_email($email), $f['name'], $f['business'], $f['rating'], $f['services'], $f['city'], $f['state'], $f['dz'], $f['lat'], $f['lng'],
         $f['phone'], $f['show_email'], $f['website'], $f['about'], $f['cert'], $approved ? 'approved' : 'pending', $approved ? 1 : 0, $now, $now, $approved ? $now : null]);
    return (int)rl_db()->lastInsertId();
}
function rl_save_edit($id, $f) {
    rl_q('UPDATE rl_listings SET name=?, business=?, rating=?, services=?, city=?, state=?, dz=?, lat=?, lng=?, phone=?, show_email=?, website=?, about=?, cert=?, updated=? WHERE id=?',
        [$f['name'], $f['business'], $f['rating'], $f['services'], $f['city'], $f['state'], $f['dz'], $f['lat'], $f['lng'], $f['phone'], $f['show_email'], $f['website'],
         $f['about'], $f['cert'], gmdate('c'), (int)$id]);
}
function rl_delete($id) { rl_q('DELETE FROM rl_listings WHERE id = ?', [(int)$id]); }

// No more than 3 manage-link emails to one listing per day.
function rl_link_budget_ok($l) {
    $today = gmdate('Y-m-d');
    $sends = array_values(array_filter(explode(',', $l['link_sends']), function ($d) use ($today) { return $d === $today; }));
    if (count($sends) >= 3) return false;
    $sends[] = $today;
    rl_q('UPDATE rl_listings SET link_sends = ? WHERE id = ?', [implode(',', $sends), $l['id']]);
    return true;
}
function rl_send_link($l, $new) {
    $u = rl_manage_url(rl_new_key($l['id']));
    $first = preg_split('/\s+/', $l['name'])[0];
    $lead = $new ? 'Thanks for listing your rigging services on the SkyManuals.com rigger locator. Please confirm this is your email:'
                 : 'Here is the link to update or remove your listing on the SkyManuals.com rigger locator:';
    $after = $new ? 'After you confirm, we check your rigger certificate and put your listing on the map, usually within a day or two. Keep this email: the same link lets you update or remove your listing any time.'
                  : 'This link replaces any earlier one. Keep this email to update or remove your listing later.';
    $text = "Hi $first,\r\n\r\n$lead\r\n$u\r\n\r\n$after\r\n\r\nDidn't ask for this? Ignore this email: nothing is published unless the link is used.";
    $html = rm_html_wrap($new ? 'Confirm your rigger listing' : 'Your rigger listing', '<p>Hi ' . rm_h($first) . ',</p><p>' . rm_h($lead) . '</p>'
        . rm_button($u, $new ? 'Confirm my listing' : 'Update my listing') . '<p>' . rm_h($after) . '</p>'
        . '<p style="font-size:13px;color:#555;">Didn\'t ask for this? Ignore this email: nothing is published unless the link is used.</p>');
    return rm_mail($l['email'], $new ? 'Confirm your rigger locator listing' : 'Your rigger locator listing', $text, $html);
}
function rl_notify_owner($l) {
    $url = 'https://admin.skymanuals.com/#locator';
    $text = "A rigger confirmed a listing for the rigger locator and is waiting for your approval:\r\n\r\n"
          . "{$l['name']} ({$l['rating']})\r\n{$l['business']}\r\n{$l['city']}, {$l['state']}\r\nCertificate: {$l['cert']}\r\n"
          . (($c = rl_unc_claim_of($l['id'])) !== '' ? "Claims the unclaimed listing: $c\r\n" : '') . "\r\nApprove or turn down: $url";
    $html = rm_html_wrap('Rigger listing waiting for approval', '<p><b>' . rm_h($l['name']) . '</b> (' . rm_h($l['rating']) . ')<br>' . rm_h($l['business']) . '<br>'
        . rm_h($l['city'] . ', ' . $l['state']) . '<br>Certificate ' . rm_h($l['cert']) . '</p>' . rm_button($url, 'Open admin'));
    return rm_mail(RM_REPLY_TO, 'Rigger listing waiting for approval: ' . $l['name'], $text, $html);
}
function rl_send_approved($l) {
    $first = preg_split('/\s+/', $l['name'])[0];
    $u = RM_SITE . '/riggers/find/';
    $text = "Hi $first,\r\n\r\nYour listing is now on the SkyManuals.com rigger locator:\r\n$u\r\n\r\nTo update or remove it, use the link in the email you confirmed, or ask for a new one on that page.\r\n\r\nBlue skies,\r\nSkyManuals.com" . rm_ideas_text();
    $html = rm_html_wrap('You are on the rigger locator', '<p>Hi ' . rm_h($first) . ',</p><p>Your listing is now on the SkyManuals.com rigger locator, so jumpers near you can find you.</p>'
        . rm_button($u, 'See the map') . '<p>To update or remove it, use the link in the email you confirmed, or ask for a new one on that page.</p><p>Blue skies,<br>SkyManuals.com</p>' . rm_ideas_html());
    return rm_mail($l['email'], 'You are on the SkyManuals.com rigger locator', $text, $html);
}

// What the public map shows: confirmed and approved listings only, without the certificate and, unless asked, the email.
function rl_public() {
    $out = [];
    foreach (rl_q("SELECT * FROM rl_listings WHERE status = 'approved' AND confirmed = 1 AND lat IS NOT NULL ORDER BY state, city, name")->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $out[] = ['name' => $l['name'], 'business' => $l['business'], 'rating' => $l['rating'],
            'services' => array_values(array_map(function ($k) { return RL_SERVICES[$k] ?? $k; }, array_filter(explode(',', $l['services'])))),
            'city' => $l['city'], 'state' => $l['state'], 'dz' => $l['dz'], 'lat' => (float)$l['lat'], 'lng' => (float)$l['lng'],
            'phone' => $l['phone'], 'email' => $l['show_email'] ? $l['email'] : '', 'website' => $l['website'], 'about' => $l['about']];
    }
    return $out;
}
function rl_admin_list() {
    return rl_q("SELECT * FROM rl_listings ORDER BY CASE WHEN status = 'pending' AND confirmed = 1 THEN 0 WHEN status = 'pending' THEN 1 WHEN status = 'approved' THEN 2 ELSE 3 END, created DESC")->fetchAll(PDO::FETCH_ASSOC);
}
function rl_set_status($id, $st) {
    if (!in_array($st, ['approved', 'off'], true)) return;
    rl_q('UPDATE rl_listings SET status = ?, updated = ?, approved_at = CASE WHEN ? = \'approved\' THEN COALESCE(approved_at, ?) ELSE approved_at END WHERE id = ?',
        [$st, gmdate('c'), $st, gmdate('c'), (int)$id]);
}

// ---------- unclaimed listings ----------
// $all is the decoded "listings" array of src/riggers-unclaimed.json, which the builder writes into each page.
function rl_unc_by_id($all, $uid) {
    foreach ($all as $u) if (($u['id'] ?? '') === $uid) return $u;
    return null;
}
function rl_hidden_rows() { return rl_q('SELECT * FROM rl_hidden ORDER BY created DESC')->fetchAll(PDO::FETCH_ASSOC); }
// What the map shows: every unclaimed listing except those removed, and those claimed by a listing that is now public.
function rl_unc_public($all) {
    $hide = [];
    foreach (rl_q("SELECT h.uid, h.kind, l.status, l.confirmed FROM rl_hidden h LEFT JOIN rl_listings l ON l.id = h.listing_id")->fetchAll(PDO::FETCH_ASSOC) as $h) {
        if ($h['kind'] === 'removed' || ($h['kind'] === 'claimed' && $h['status'] === 'approved' && (int)$h['confirmed'] === 1)) $hide[$h['uid']] = 1;
    }
    $out = [];
    foreach ($all as $u) {
        if (isset($hide[$u['id']])) continue;
        $out[] = ['id' => $u['id'], 'business' => $u['business'], 'city' => $u['city'], 'state' => $u['state'], 'dz' => $u['dz'],
            'lat' => (float)$u['lat'], 'lng' => (float)$u['lng'],
            'services' => array_values(array_map(function ($k) { return RL_SERVICES[$k] ?? $k; }, $u['services'] ?? [])),
            'note' => $u['note'] ?? '', 'phone' => $u['phone'] ?? '', 'website' => $u['website'] ?? '', 'contact_url' => $u['contact_url'] ?? '',
            'source' => $u['source'] ?? '', 'checked' => $u['checked'] ?? ''];
    }
    return $out;
}
function rl_unc_state($uid) { return rl_q('SELECT * FROM rl_hidden WHERE uid = ?', [$uid])->fetch(PDO::FETCH_ASSOC) ?: null; }
function rl_unc_remove($uid) { rl_q('INSERT OR REPLACE INTO rl_hidden (uid, kind, listing_id, created) VALUES (?, ?, NULL, ?)', [$uid, 'removed', gmdate('c')]); }
// A claim never brings back a listing its business removed.
function rl_unc_claim($uid, $listing_id) {
    $h = rl_unc_state($uid);
    if ($h && $h['kind'] === 'removed') return;
    rl_q('INSERT OR REPLACE INTO rl_hidden (uid, kind, listing_id, created) VALUES (?, ?, ?, ?)', [$uid, 'claimed', (int)$listing_id, gmdate('c')]);
}
function rl_unc_restore($uid) { rl_q('DELETE FROM rl_hidden WHERE uid = ?', [$uid]); }
function rl_unc_claim_of($listing_id) { $r = rl_q("SELECT uid FROM rl_hidden WHERE kind = 'claimed' AND listing_id = ?", [(int)$listing_id])->fetchColumn(); return $r ?: ''; }
function rl_unc_notify_owner($u, $kind) {
    $url = 'https://admin.skymanuals.com/#locator';
    $what = $kind === 'removed' ? 'was removed from the map by someone using its "remove" link' : 'was claimed';
    $text = "The unclaimed rigger locator listing \"{$u['business']}\" ({$u['city']}, {$u['state']}) $what.\r\n\r\nTo undo it, open the admin: $url";
    $html = rm_html_wrap('Unclaimed listing ' . ($kind === 'removed' ? 'removed' : 'claimed'), '<p>The unclaimed rigger locator listing <b>' . rm_h($u['business']) . '</b> ('
        . rm_h($u['city'] . ', ' . $u['state']) . ') ' . rm_h($what) . '.</p>' . rm_button($url, 'Open admin'));
    return rm_mail(RM_REPLY_TO, 'Unclaimed rigger listing ' . ($kind === 'removed' ? 'removed' : 'claimed') . ': ' . $u['business'], $text, $html);
}

