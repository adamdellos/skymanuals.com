<?php
// /riggers/find/add/ : riggers list themselves on the rigger locator, and later update or remove the listing.
// New listings: we email a confirm link (?k=), then the site owner checks the certificate and approves.
// A rigger signed in to the rigger portal (already approved) is listed at once and can edit without a link.
// Every change is a POST from this site; the link only shows a button, since mail scanners open links.
require '/home/skymanuals/reminders/locator.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // the address can hold a manage key
const RL_DZS = '/*DZS_JSON*/';   // dropzone name => [lat, lng], written by src/build.py
const RL_UNC = '/*UNC_JSON*/';   // unclaimed business listings (src/riggers-unclaimed.json), written by src/build.py

$dzs = [];
foreach (json_decode(RL_DZS, true) ?: [] as $n => $p) $dzs[$n] = ['lat' => $p[0], 'lng' => $p[1]];
$unc = json_decode(RL_UNC, true) ?: [];
$cid = (string)($_POST['claim'] ?? $_GET['claim'] ?? '');
$claimU = preg_match('/^[a-z0-9-]{3,80}$/', $cid) ? rl_unc_by_id($unc, $cid) : null;
$claimH = $claimU ? rl_unc_state($claimU['id']) : null;
$me = rg_current();
$me = ($me && $me['status'] === 'approved') ? $me : null;
$k = (string)($_POST['k'] ?? $_GET['k'] ?? '');
$l = $k !== '' ? rl_by_key($k) : null;
if (!$l && $me) $l = rl_by_email($me['email']);   // a signed-in rigger edits their own listing without a link
$byKey = $l && $k !== '' && rl_by_key($k);
$a = (string)($_POST['a'] ?? '');
$msg = ''; $err = '';
$f = $l ?: ['name' => $me['name'] ?? '', 'business' => $me['loft'] ?? '', 'rating' => '', 'services' => 'reserve', 'city' => '', 'state' => '', 'dz' => '',
            'phone' => $me['phone'] ?? '', 'show_email' => 0, 'website' => '', 'about' => '', 'cert' => $me['cert'] ?? ''];
if (!$l && $claimU) {   // claiming an unclaimed listing: start from what it shows
    $f['business'] = $claimU['business']; $f['state'] = $claimU['state']; $f['dz'] = $claimU['dz'];
    $f['city'] = $claimU['dz'] !== '' || strpos($claimU['city'], ' area') === false ? $claimU['city'] : '';
    $f['services'] = implode(',', $claimU['services'] ?? []); $f['website'] = $claimU['website'] ?? '';
    if (($claimU['phone'] ?? '') !== '') $f['phone'] = $claimU['phone'];
}
function go($q) { header('Location: /riggers/find/add/' . ($q !== '' ? '?' . $q : ''), true, 303); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!rm_same_origin()) $err = 'That form did not come from this page.';
    elseif (!empty($_POST['website2'])) $msg = 'Check your email.';   // a bot filled the hidden field
    elseif ($a === 'unc_remove') {
        if (!$claimU) $err = 'We could not find that listing. It may already be gone.';
        elseif (($_POST['sure'] ?? '') !== '1') $err = 'Please tick the box to confirm.';
        elseif (!rm_rate_ok($ip, 5, 3600, 'rl-unc')) $err = 'Too many requests from here in the last hour. Please try again later.';
        else {
            if (!$claimH || $claimH['kind'] !== 'removed') { rl_unc_remove($claimU['id']); rl_unc_notify_owner($claimU, 'removed'); rm_log(null, 'rigger locator: unclaimed listing removed: ' . $claimU['id']); }
            go('ok=unc_removed');
        }
    }
    elseif ($a === 'new' && !$l) {
        [$f, $err] = rl_clean($_POST, $dzs);
        $email = $me ? $me['email'] : strtolower(trim((string)($_POST['email'] ?? '')));
        if ($err === '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Please enter a valid email address.';
        if ($err === '' && !rm_rate_ok($ip, 4, 3600, 'rl')) $err = 'We have had several listings from here in the last hour. Please try again later.';
        if ($err === '' && ($old = rl_by_email($email))) {
            if (rl_link_budget_ok($old)) rl_send_link($old, !$old['confirmed']);
            $msg = 'There is already a listing for that email. We emailed you a link to update it.';
        } elseif ($err === '') {
            $n = (int)rl_q('SELECT COUNT(*) FROM rl_listings WHERE created > ?', [gmdate('c', time() - 86400)])->fetchColumn();
            if ($n >= RL_MAX_PENDING_DAY) $err = 'We have had a lot of new listings today. Please try again tomorrow.';
            elseif (!rl_place($f, $dzs)) $err = 'We could not find that town on the map. Check the spelling and the state, or pick the dropzone you work at.';
            else {
                $id = rl_save_new($email, $f, $me['id'] ?? null, (bool)$me);
                if ($claimU) rl_unc_claim($claimU['id'], $id);
                if ($me) { rm_log(null, "rigger locator: rigger {$me['id']} listed"); go('ok=live'); }
                $new = rl_get($id);
                rl_link_budget_ok($new);
                rl_send_link($new, true);
                rm_log(null, 'rigger locator: listing waiting for email confirm');
                go('ok=sent');
            }
        }
    } elseif ($a === 'link') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && rm_rate_ok($ip, 6, 3600, 'rl-link') && ($old = rl_by_email($email)) && rl_link_budget_ok($old)) rl_send_link($old, !$old['confirmed']);
        go('ok=link');
    } elseif (!$l) $err = 'That link no longer works. Ask for a new one below.';
    elseif ($a === 'confirm' && $byKey) {
        if (!$l['confirmed']) {
            rl_q('UPDATE rl_listings SET confirmed = 1, updated = ? WHERE id = ?', [gmdate('c'), $l['id']]);
            if ($l['status'] === 'pending') rl_notify_owner($l);
        }
        go('k=' . rawurlencode($k) . '&ok=confirmed');
    } elseif ($a === 'edit') {
        [$f, $err] = rl_clean($_POST, $dzs);
        if ($err === '') {
            $moved = $f['city'] !== $l['city'] || $f['state'] !== $l['state'] || $f['dz'] !== $l['dz'] || $l['lat'] === null;
            if ($moved && !rl_place($f, $dzs)) $err = 'We could not find that town on the map. Check the spelling and the state, or pick the dropzone you work at.';
            else {
                if (!$moved) { $f['lat'] = $l['lat']; $f['lng'] = $l['lng']; }
                rl_save_edit($l['id'], $f);
                if ($claimU) rl_unc_claim($claimU['id'], $l['id']);
                go(($byKey ? 'k=' . rawurlencode($k) . '&' : '') . 'ok=saved');
            }
        }
    } elseif ($a === 'remove' && ($_POST['sure'] ?? '') === '1') {
        rl_delete($l['id']);
        rm_log(null, 'rigger locator: listing removed by its rigger');
        go('ok=removed');
    }
}

$OK = ['sent' => 'Almost done: check your email and press the button to confirm your listing. Then we check your certificate and put you on the map, usually within a day or two.',
       'live' => 'You are on the rigger locator. Jumpers can find you on the map now.',
       'link' => 'If there is a listing for that email, we just emailed a link to update it. Check your spam folder too.',
       'confirmed' => 'Thanks, your email is confirmed. We will check your certificate and email you when your listing is on the map.',
       'saved' => 'Saved.', 'removed' => 'Your listing is removed from the rigger locator.',
       'unc_removed' => 'Done: that listing is off the rigger locator map. Sorry for the bother. If you change your mind, you can list your loft any time.'];
if (isset($_GET['ok'], $OK[$_GET['ok']])) $msg = $OK[$_GET['ok']];

function sel($a, $b) { return (string)$a === (string)$b ? ' selected' : ''; }
function fld($name, $label, $val, $type = 'text', $extra = '') {
    return '<label>' . $label . ' <input type="' . $type . '" name="' . $name . '" value="' . rm_h($val) . '"' . $extra . '></label>';
}
$form = function ($mode) use ($f, $k, $byKey, $me, $dzs, $claimU) {
    $st = '<option value="">State</option>';
    foreach (RL_STATES as $c => $n) $st .= '<option value="' . $c . '"' . sel($f['state'], $c) . '>' . rm_h($n) . '</option>';
    $rt = '<option value="">Pick one</option>';
    foreach (RL_RATINGS as $r) $rt .= '<option' . sel($f['rating'], $r) . '>' . rm_h($r) . '</option>';
    $dz = '<option value="">No, use my town</option>';
    foreach (array_keys($dzs) as $n) $dz .= '<option' . sel($f['dz'], $n) . '>' . rm_h($n) . '</option>';
    $sv = '';
    $have = explode(',', (string)$f['services']);
    foreach (RL_SERVICES as $c => $n) $sv .= '<label class="rg-check"><input type="checkbox" name="services[]" value="' . $c . '"' . (in_array($c, $have, true) ? ' checked' : '') . '> ' . rm_h($n) . '</label>';
    return '<form method="post" action="/riggers/find/add/" class="rl-form"><input type="hidden" name="a" value="' . $mode . '">'
        . ($byKey ? '<input type="hidden" name="k" value="' . rm_h($k) . '">' : '')
        . ($claimU ? '<input type="hidden" name="claim" value="' . rm_h($claimU['id']) . '">' : '')
        . '<div class="rg-grid">' . fld('name', 'Your name', $f['name'], 'text', ' maxlength="60" required autocomplete="name"')
        . '<label>Rigger rating <select name="rating" required>' . $rt . '</select></label>'
        . fld('business', 'Loft or business name <span class="meta">(optional)</span>', $f['business'], 'text', ' maxlength="80"')
        . fld('cert', 'FAA rigger certificate number <span class="meta">(never shown; we use it to check you)</span>', $f['cert'], 'text', ' maxlength="20" required')
        . fld('city', 'City or town', $f['city'], 'text', ' maxlength="60" required autocomplete="address-level2"')
        . '<label>State <select name="state" required>' . $st . '</select></label></div>'
        . '<label>Do you work at a dropzone? <span class="meta">(your pin goes there instead of your town)</span> <select name="dz">' . $dz . '</select></label>'
        . '<fieldset class="rg-ratings"><legend>Services</legend><div class="rg-rgroup">' . $sv . '</div></fieldset>'
        . '<p><b>How jumpers reach you</b> <span class="meta">(at least one)</span></p><div class="rg-grid">'
        . fld('phone', 'Phone <span class="meta">(shown)</span>', $f['phone'], 'tel', ' maxlength="25" autocomplete="tel"')
        . fld('website', 'Website <span class="meta">(shown)</span>', $f['website'], 'url', ' maxlength="200" placeholder="https://"')
        . ($mode === 'new' && !$me ? fld('email', 'Your email <span class="meta">(we send a confirm link)</span>', (string)($_POST['email'] ?? ''), 'email', ' maxlength="120" required autocomplete="email"') : '')
        . '</div><label class="rg-check"><input type="checkbox" name="show_email" value="1"' . (!empty($f['show_email']) ? ' checked' : '') . '> Show my email on my listing too</label>'
        . '<label>About <span class="meta">(optional, up to 300 characters: hours, turnaround, specialties)</span> <textarea name="about" rows="3" maxlength="300">' . rm_h($f['about']) . '</textarea></label>'
        . '<label class="rm-hp" aria-hidden="true">Leave empty <input type="text" name="website2" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">' . ($mode === 'new' ? 'List me on the map' : 'Save my listing') . '</button></form>';
};

$view = '<p class="crumbs"><a href="/riggers/find/">&larr; Find a rigger</a></p>'
      . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err" role="alert">' . rm_h($err) . '</p>' : '');
$claimBox = '';
if ($claimU && (!$claimH || $claimH['kind'] !== 'removed')) {
    $claimBox = '<div class="rm-box rl-claim"><h2>Is ' . rm_h($claimU['business']) . ' your business?</h2>'
        . '<p>We listed it on the rigger locator from what it publishes on its own website, so jumpers can find it. You can take it over or take it off.</p>'
        . '<ul><li><b>Claim it:</b> fill in the form below. Once we check your rigger certificate, your own listing replaces this one and you control what it shows.</li>'
        . '<li><b>Remove it:</b> it comes off the map right away.</li></ul>'
        . '<details><summary>Remove this listing from the map</summary><form method="post" action="/riggers/find/add/"><input type="hidden" name="a" value="unc_remove">'
        . '<input type="hidden" name="claim" value="' . rm_h($claimU['id']) . '">'
        . '<label class="rg-check"><input type="checkbox" name="sure" value="1" required> Yes, take ' . rm_h($claimU['business']) . ' off the rigger locator</label>'
        . '<label class="rm-hp" aria-hidden="true">Leave empty <input type="text" name="website2" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn stop">Remove it</button></form></details></div>';
}
if (in_array($_GET['ok'] ?? '', ['removed', 'sent', 'link', 'unc_removed'], true)) {
    $view = '<h1>Rigger locator</h1>' . $view . '<p><a href="/riggers/find/">See the map</a> &middot; <a href="/">Back to the manuals</a></p>';
} elseif ($l && $byKey && !$l['confirmed']) {
    $view = '<h1>Confirm your listing</h1>' . $view . '<p>Press the button to confirm this is your email. Then we check your certificate and put you on the map.</p>'
        . '<form method="post" action="/riggers/find/add/"><input type="hidden" name="a" value="confirm"><input type="hidden" name="k" value="' . rm_h($k) . '"><button class="rm-btn ok">Confirm my listing</button></form>';
} elseif ($l) {
    $state = $l['status'] === 'approved' && $l['confirmed'] ? '<span class="rl-live">On the map</span>'
           : ($l['status'] === 'off' ? '<span class="rl-off">Not shown (switched off)</span>' : '<span class="rl-wait">Waiting for our check</span>');
    $view = '<h1>Your rigger listing</h1>' . $view . $claimBox . '<p>Status: ' . $state . '. Listed with ' . rm_h($l['email']) . '.</p>' . $form('edit')
        . '<details class="rm-box"><summary>Remove my listing</summary><form method="post" action="/riggers/find/add/"><input type="hidden" name="a" value="remove">'
        . ($byKey ? '<input type="hidden" name="k" value="' . rm_h($k) . '">' : '')
        . '<label class="rg-check"><input type="checkbox" name="sure" value="1" required> Yes, take me off the rigger locator</label><button class="rm-btn stop">Remove</button></form></details>';
} else {
    $view = '<h1>List Your Rigging Services</h1>' . $view . $claimBox
        . '<p>Free for every FAA-certificated parachute rigger. Jumpers looking for a reserve repack, an AAD service or a repair near them will find you on the <a href="/riggers/find/">rigger locator map</a>.</p>'
        . '<ul><li>We check every listing against your rigger certificate before it goes live.</li><li>Only what you choose is shown: your name, rating, loft, town, services and the contact details you give. Never your certificate number.</li><li>Update or remove your listing any time.</li></ul>'
        . ($me ? '<p class="meta">You are signed in to the rigger portal as ' . rm_h($me['email']) . ', so your listing goes live as soon as you save it.</p>'
               : '<p class="meta">Use the rigger portal? <a href="/riggers/">Sign in there first</a> and your listing goes live right away.</p>')
        . $form('new')
        . '<details class="rm-box"><summary>Already listed? Get a link to update or remove it</summary><form method="post" action="/riggers/find/add/"><input type="hidden" name="a" value="link">'
        . '<label>Email you listed with <input type="email" name="email" maxlength="120" required autocomplete="email"></label><button class="rm-btn">Email me a link</button></form></details>';
}
?>
<!-- RIGADD_BODY -->
