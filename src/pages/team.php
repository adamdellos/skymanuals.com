<?php
// /winds/demo/team/ : demo team briefings.
//   no ?b      : start a new briefing (the demo planner passes its plan in ?plan=)
//   ?b=ID      : the team's read-only briefing
//   ?b=ID&k=K  : the organizer's edit view (K is secret; only its hash is stored)
// Signed in (the My Rig / dashboard sign-in), a briefing can be saved to the account's "My demo jumps":
// the owner edits it without the key, it stays after the jump, and it can be copied for the next one.
require '/home/skymanuals/reminders/account.php';
ac_db();   // makes sure team_briefs.owner_sub exists before it is read below
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$id = (string)($_GET['b'] ?? $_POST['b'] ?? '');
$k = (string)($_GET['k'] ?? $_POST['k'] ?? '');
$b = $id !== '' ? tb_get($id) : null;
$me = ac_current();
if ($b) $b['owner_sub'] = (int)tb_q('SELECT owner_sub FROM team_briefs WHERE id = ?', [$b['id']])->fetchColumn();
$edit = tb_can_edit($b, $k) || ac_owns($me, $b);
if ($edit && !tb_can_edit($b, $k)) $k = '';
$err = ''; $msg = '';
$OK = ['new' => 'Your briefing is ready. Copy the team link below and send it to everyone on the jump.', 'saved' => 'Saved. Everyone with the team link sees the changes.',
       'plan' => 'The plan from the planner is now part of this briefing.', 'claimed' => 'Saved to My demo jumps on your dashboard. It stays after the jump, and you can copy it for the next one.',
       'copied' => 'A copy of that jump, ready for a new date. Set the date and time on target in the planner below.', 'file' => 'File added.', 'gone' => 'File removed.', 'deleted' => 'Briefing deleted.',
       'travel' => 'Your travel is on the briefing. You can change it from this device any time.', 'travel-gone' => 'Travel line removed.'];
if (isset($_GET['ok'], $OK[$_GET['ok']])) $msg = $OK[$_GET['ok']];
function here($b, $k, $ok = '', $hash = '') { return '/winds/demo/team/?b=' . $b . '&k=' . $k . ($ok ? '&ok=' . $ok : '') . $hash; }
function go($u) { header('Location: ' . $u, true, 303); exit; }

// Accept a pasted planner link as the plan.
if (isset($_POST['plan_url']) && is_string($_POST['plan_url']) && trim($_POST['plan_url']) !== '' && ($q = parse_url(trim($_POST['plan_url']), PHP_URL_QUERY))) $_POST['plan'] = $q;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['a'] ?? '');
    $same = rm_same_origin();
    if (!$same) $err = 'That form did not come from this page.';
    elseif ($a === 'create') {
        $d = tb_clean($_POST);
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!empty($_POST['website'])) go('/winds/demo/team/');
        if ($d['title'] === '') $err = 'Please give the jump a name.';
        elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'That email address doesn\'t look right.';
        elseif (!rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 10, 3600, 'tb')) $err = 'Too many new briefings from here. Please wait an hour.';
        else {
            if ($me && $email === '') $email = $me['email'];
            [$nid, $nk] = tb_create($d, $email);
            if ($me) { tb_q('UPDATE team_briefs SET owner_sub = ? WHERE id = ?', [$me['id'], $nid]); ac_learn_people($me['id'], $d); }
            if ($email !== '') tb_send_links($email, $nid, $nk, $d['title']);
            rm_log(null, 'team briefing created');
            go(here($nid, $nk, 'new'));
        }
    } elseif ($edit && $a === 'plan') {
        // The planner on the briefing saves here as the organizer works (or "Send to briefing" on the planner).
        $plan = tb_plan($_POST['plan'] ?? '');
        if ($plan !== '' || trim((string)($_POST['plan'] ?? '')) === '') tb_save($b['id'], tb_apply_plan($b['d'], $plan));
        if (!empty($_POST['js'])) { header('Content-Type: application/json'); echo json_encode(['ok' => $plan !== '']); exit; }
        go(here($b['id'], $k, 'plan', '#t-plan'));
    } elseif ($edit && $me && $a === 'claim') {
        ac_claim($me, $b);
        go(here($b['id'], $k, 'claimed'));
    } elseif ($edit && $me && $a === 'copy') {
        [$nid, $nk] = ac_copy_jump($me, $b);
        go(here($nid, '', 'copied', '#t-plan'));
    } elseif ($edit && $a === 'save') {
        $nd = tb_clean($_POST);
        if ($b['d']['plan'] ?? '') { foreach (['date', 'tot', 'exit'] as $f) $nd[$f] = $b['d'][$f] ?? ''; $nd = tb_apply_plan($nd, $b['d']['plan']); $nd['place'] = tb_line($_POST['place'] ?? '', 120); }
        tb_save($b['id'], $nd);
        if (ac_owns($me, $b)) ac_learn_people($me['id'], $nd);
        go(here($b['id'], $k, 'saved'));
    } elseif ($edit && $a === 'upload') {
        $e = tb_add_file($b['id'], $_FILES['file'] ?? null);
        if ($e === '') go(here($b['id'], $k, 'file', '#t-files'));
        $err = $e;
    } elseif ($edit && $a === 'delfile') {
        tb_del_file($b['id'], (string)($_POST['f'] ?? ''));
        go(here($b['id'], $k, 'gone', '#t-files'));
    } elseif ($b && in_array($a, ['tt_add', 'tt_save', 'tt_del'], true)) {   // travel: anyone with the team link adds their own line
        $back = '/winds/demo/team/?b=' . $b['id'] . ($edit && $k !== '' ? '&k=' . $k : '');
        $t = $a === 'tt_add' ? null : tt_get($b['id'], (int)($_POST['tid'] ?? 0));
        $f = tt_clean($_POST);
        if (!empty($_POST['website'])) go($back . '#t-travel');
        elseif ($a !== 'tt_add' && (!$t || !($edit || tt_mine($t)))) $err = 'Only the person who added that line, or the organizer, can change it.';
        elseif ($a === 'tt_del') { tt_delete($t); go($back . '&ok=travel-gone#t-travel'); }
        elseif ($f['name'] === '') $err = 'Please add your name.';
        elseif ($f['arrive'] === '') $err = 'Please add when you expect to arrive.';
        elseif ($f['depart'] !== '' && $f['depart'] < $f['arrive']) $err = 'Leaving is before arriving. Check the dates.';
        elseif ($a === 'tt_add' && !rm_rate_ok($_SERVER['REMOTE_ADDR'] ?? '', 20, 3600, 'tt')) $err = 'Too many from here in the last hour. Please try again later.';
        elseif ($a === 'tt_add' && !tt_add($b['id'], $f)) $err = 'This briefing has as many travel lines as we keep. Ask the organizer to remove old ones.';
        else { if ($t) tt_update($t, $f); go($back . '&ok=travel#t-travel'); }
    } elseif ($edit && $a === 'delete') {
        tb_delete($b['id']);
        go('/winds/demo/team/?ok=deleted');
    } else $err = 'That link can\'t make changes. Use the organizer\'s edit link.';
}

function nl($s) { return nl2br(rm_h($s)); }

// ---- Travel: who arrives when, where everyone stays, who leaves when ----
function tt_when($dt) { return $dt ? date('D M j, g:i a', strtotime($dt)) : ''; }
function tt_form($b, $k, $a, $t, $label) {
    $t = $t ?: ['name' => '', 'arrive' => '', 'arrive_how' => '', 'hotel' => '', 'depart' => '', 'depart_how' => '', 'phone' => '', 'notes' => ''];
    return '<form method="post" action="/winds/demo/team/"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="' . $a . '">'
        . (isset($t['id']) ? '<input type="hidden" name="tid" value="' . (int)$t['id'] . '">' : '') . '<div class="t-grid">'
        . inp('tname', 'Your name', $t['name'], 'text', ' maxlength="60" required')
        . inp('arrive', 'Arriving (local time)', $t['arrive'], 'datetime-local', ' required')
        . inp('arrive_how', 'How: flight number, or driving from', $t['arrive_how'], 'text', ' maxlength="80" placeholder="AA 1234 into PHX, or driving from Tucson"')
        . inp('hotel', 'Hotel', $t['hotel'], 'text', ' maxlength="120" placeholder="Hampton Inn, Casa Grande"')
        . inp('depart', 'Leaving (local time)', $t['depart'], 'datetime-local')
        . inp('depart_how', 'How you leave', $t['depart_how'], 'text', ' maxlength="80" placeholder="WN 567 from PHX"')
        . inp('tphone', 'Phone on the day (optional)', $t['phone'], 'tel', ' maxlength="30"')
        . inp('tnotes', 'Notes (optional)', $t['notes'], 'text', ' maxlength="200" placeholder="Need a ride from the airport"') . '</div>'
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">' . $label . '</button></form>';
}
function travel_box($b, $d, $edit, $k) {
    $list = tt_list($b['id']);
    $v = '<h2 id="t-travel">Travel</h2><p class="meta">Everyone adds their own arrival, hotel and departure, so the organizer sees who is in when. Anyone with the team link can see these lines.</p>';
    // when the team needs to be there: the meet time, else the time on target, on the jump date
    $need = $d['date'] ? $d['date'] . 'T' . ($d['meet_time'] ?: ($d['tot'] ?: '23:59')) : '';
    if ($list) {
        $late = array_filter($list, function ($t) use ($need) { return $need && $t['arrive'] > $need; });
        $last = end($list); reset($list);
        $hotels = array_count_values(array_filter(array_map(function ($t) { return $t['hotel']; }, $list)));
        $v .= '<p><b>' . count($list) . '</b> travelling. ' . ($last['arrive'] ? 'Last in: <b>' . rm_h($last['name']) . '</b>, ' . rm_h(tt_when($last['arrive'])) . '.' : '')
            . ($late ? ' <span class="rm-due over">' . count($late) . ' arriving after the ' . ($d['meet_time'] ? 'meet time' : 'time on target') . '</span>' : '') . '</p>';
        if (count($hotels) > 0) { arsort($hotels); $v .= '<p class="meta">Hotels: ' . implode(' &middot; ', array_map(function ($h, $n) { return '<a href="https://www.google.com/maps/search/?api=1&amp;query=' . rawurlencode($h) . '" target="_blank" rel="noopener">' . rm_h($h) . '</a> (' . $n . ')'; }, array_keys($hotels), $hotels)) . '</p>'; }
        $v .= '<div class="rg-scroll"><table class="rg-log t-travel"><tr><th>Who</th><th>Arrives</th><th>Hotel</th><th>Leaves</th><th></th></tr>';
        foreach ($list as $t) {
            $fl = tt_flight($t['arrive_how']); $fl2 = tt_flight($t['depart_how']);
            $how = function ($txt, $f) { return $txt === '' ? '' : '<br><span class="meta">' . rm_h($txt) . ($f ? ' &middot; <a href="https://www.flightaware.com/live/flight/' . rawurlencode($f) . '" target="_blank" rel="noopener">flight status</a>' : '') . '</span>'; };
            $can = $edit || tt_mine($t);
            $v .= '<tr><td><b>' . rm_h($t['name']) . '</b>' . ($t['phone'] ? '<br><a href="tel:' . rm_h(tb_tel($t['phone'])) . '">' . rm_h($t['phone']) . '</a>' : '') . ($t['notes'] ? '<br><span class="meta">' . rm_h($t['notes']) . '</span>' : '') . '</td>'
                . '<td>' . rm_h(tt_when($t['arrive'])) . ($need && $t['arrive'] > $need ? ' <span class="rm-due over">late</span>' : '') . $how($t['arrive_how'], $fl) . '</td>'
                . '<td>' . rm_h($t['hotel']) . '</td>'
                . '<td>' . rm_h(tt_when($t['depart'])) . $how($t['depart_how'], $fl2) . '</td>'
                . '<td>' . ($can ? '<details><summary>Change</summary>' . tt_form($b, $k, 'tt_save', $t, 'Save')
                    . '<form method="post" action="/winds/demo/team/"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="tt_del"><input type="hidden" name="tid" value="' . (int)$t['id'] . '"><button class="rg-link">Remove</button></form></details>' : '') . '</td></tr>';
        }
        $v .= '</table></div>';
    } else $v .= '<p class="meta">No travel added yet.</p>';
    $v .= '<details class="wbox"' . (!$list && !$edit ? ' open' : '') . '><summary><b>+ Add my travel</b></summary>' . tt_form($b, $k, 'tt_add', null, 'Add my travel')
        . '<p class="meta">You can change or remove your line later from this device. Travel lines are removed 30 days after the jump.</p></details>';
    return $v;
}
function inp($name, $label, $val, $type = 'text', $x = '') { return '<label>' . rm_h($label) . ' <input type="' . $type . '" name="' . $name . '" value="' . rm_h($val) . '"' . $x . '></label>'; }
function ta($name, $label, $val, $rows, $ph = '') { return '<label>' . rm_h($label) . ' <textarea name="' . $name . '" rows="' . $rows . '" placeholder="' . rm_h($ph) . '">' . rm_h($val) . '</textarea></label>'; }

// The form for a new or existing briefing.
// The organizer's usual people (signed in): pick a name and the role, phone and note fill in; tap a jumper to add them.
function people_help() {
    global $me;
    if (!$me) return ['', ''];
    $cs = ac_people($me['id'], 'contact'); $js = ac_people($me['id'], 'jumper');
    $c = $cs ? '<datalist id="t-ppl">' . implode('', array_map(function ($x) { return '<option value="' . rm_h($x['name']) . '">' . rm_h($x['role']) . '</option>'; }, $cs)) . '</datalist>'
        . '<script type="application/json" id="t-ppl-data">' . json_encode($cs, JSON_HEX_TAG | JSON_HEX_AMP) . '</script><p class="meta">Pick a name you used before and the role and phone fill in.</p>' : '';
    $j = $js ? '<p class="meta t-chips">Your jumpers (tap to add): ' . implode(' ', array_map(function ($x) { return '<button type="button" class="t-chip" data-line="' . rm_h($x['name']) . '">' . rm_h(mb_substr($x['name'], 0, 40)) . '</button>'; }, array_slice($js, 0, 30))) . '</p>' : '';
    return [$c, $j];
}

function form_fields($d) {
    [$pplC, $pplJ] = people_help();
    $o = '<h2>The jump</h2><div class="t-grid">'
        . inp('title', 'Name of the jump', $d['title'] ?? '', 'text', ' maxlength="80" required placeholder="Homecoming game flag jump"')
        . inp('organizer', 'Organizer', $d['organizer'] ?? '', 'text', ' maxlength="80"')
        . (($d['plan'] ?? '') && !empty($d['id_known']) ? '' : inp('date', 'Date', $d['date'] ?? '', 'date') . inp('tot', 'Time on target (local)', $d['tot'] ?? '', 'time'))
        . inp('place', 'Landing area', $d['place'] ?? '', 'text', ' maxlength="120" placeholder="Stadium name, field, address"')
        . (($d['plan'] ?? '') && !empty($d['id_known']) ? '' : inp('exit', 'Exit altitude (ft AGL)', $d['exit'] ?? '', 'number', ' min="500" max="30000" step="100" inputmode="numeric"'))
        . inp('meet_place', 'Where to meet', $d['meet_place'] ?? '', 'text', ' maxlength="160" placeholder="Hangar 4, Falcon Field"')
        . inp('meet_time', 'Meet at', $d['meet_time'] ?? '', 'time')
        . inp('aircraft', 'Aircraft', $d['aircraft'] ?? '', 'text', ' maxlength="80" placeholder="Cessna 182 N12345"')
        . inp('pilot', 'Pilot', $d['pilot'] ?? '', 'text', ' maxlength="80"')
        . inp('radio', 'Radio channel or frequency', $d['radio'] ?? '', 'text', ' maxlength="40"') . '</div>'
        . '<input type="hidden" name="plan" value="' . rm_h($d['plan'] ?? '') . '">'
        . (!empty($d['id_known']) ? '<p class="meta">' . (($d['plan'] ?? '') ? 'Date, TOT and exit altitude come from the plan on this page: change them there and the briefing follows.' : 'Set the landing area, TOT and outs in the planner on this page: they save to the briefing as you go.') . '</p>' : (($d['plan'] ?? '') ? '<p class="meta">The landing area, TOT, jump settings and outs from the demo planner are attached. <a href="/winds/demo/?' . rm_h($d['plan']) . '">Open the plan</a> to change them, then make the briefing link again from there or paste it below.</p>' : '<p class="meta">Tip: set up the landing area, TOT and outs in the <a href="/winds/demo/">demo planner</a> first, then tap "Make a team briefing" there so the team gets the live winds and map. Or make the briefing now: the planner is part of it.</p>'))
        . (empty($d['id_known']) ? '<details><summary>Paste a demo planner link</summary><label>Planner link <input type="text" inputmode="url" autocapitalize="off" name="plan_url" placeholder="https://www.skymanuals.com/winds/demo/?lat=..."></label></details>' : '')
        . ta('schedule', 'Schedule', $d['schedule'] ?? '', 5, "1:00 pm Meet at the hangar, gear check\n1:30 pm Briefing and walk-through\n2:15 pm Wheels up\n2:45 pm TOT")
        . '<h2>Points of contact</h2><p class="meta">Include the ground person, LZ controller, event contact, pilot and anyone else the team may need to call. Phone numbers become tap-to-call on the team link.</p><div class="t-rows">';
    $cs = $d['contacts'] ?? [];
    for ($i = 0; $i < max(4, count($cs) + 2); $i++) {
        $c = $cs[$i] ?? [];
        $o .= '<div class="t-row">' . inp("contacts[$i][role]", 'Role', $c['role'] ?? ($i === 0 ? 'Ground person' : ''), 'text', ' maxlength="40"')
            . inp("contacts[$i][name]", 'Name', $c['name'] ?? '', 'text', ' maxlength="60"' . ($pplC ? ' list="t-ppl" autocomplete="off"' : '')) . inp("contacts[$i][phone]", 'Phone', $c['phone'] ?? '', 'tel', ' maxlength="30"')
            . inp("contacts[$i][note]", 'Note', $c['note'] ?? '', 'text', ' maxlength="120" placeholder="Has the smoke, on the 50 yard line"') . '</div>';
    }
    $o .= '</div>' . $pplC . ta('jumpers', 'Jumpers (one per line: name, role, canopy, exit order)', $d['jumpers'] ?? '', 5, "1. Adam, flag, Sabre3 170\n2. Joel, smoke, Pilot 150") . $pplJ
        . ta('lz', 'Landing area, hazards and outs', $d['lz'] ?? '', 5, 'Light poles on the north end. Out 1: practice field east of the stadium. Land facing the crowd only if winds allow.')
        . '<h2>Paperwork and links</h2><p class="meta">Links to the certificate of authorization, landing area permission, insurance, waivers, the USPA PRO card list, NOTAMs or anything else. You can also upload PDFs and photos below once the briefing is made.</p><div class="t-rows">';
    $ls = $d['links'] ?? [];
    for ($i = 0; $i < max(3, count($ls) + 2); $i++) {
        $l = $ls[$i] ?? [];
        $o .= '<div class="t-row t-row2">' . inp("links[$i][label]", 'What it is', $l['label'] ?? '', 'text', ' maxlength="80" placeholder="FAA 7711-1 certificate of authorization"')
            . inp("links[$i][url]", 'Link', $l['url'] ?? '', 'text', ' maxlength="500" inputmode="url" autocapitalize="off" placeholder="https://"') . '</div>';
    }
    return $o . '</div>' . ta('notes', 'Anything else the team should know', $d['notes'] ?? '', 5);
}


$view = ''; $viewB = ''; $planOn = false; $emb = null;
if ($b) {
    $d = $b['d'];
    $pq = $d['plan'] ? tb_plan_parts($d['plan']) : [];
    $lat = isset($pq['lat']) ? (float)$pq['lat'] : null; $lng = isset($pq['lng']) ? (float)$pq['lng'] : null;
    $teamUrl = RM_SITE . '/winds/demo/team/?b=' . $b['id'];
    $when = $d['date'] ? date('l, F j, Y', strtotime($d['date'])) : 'Date not set';
    $tot = $d['tot'] ? date('g:i a', strtotime('2000-01-01 ' . $d['tot'])) : '';
    $v = '<p class="crumbs"><a href="/winds/">Winds aloft</a> / <a href="/winds/demo/">Demo jump planner</a> / Team briefing</p>'
        . '<h1>' . rm_h($d['title'] ?: 'Demo jump') . '</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . ' <a href="/suggest/?topic=help&amp;from=/winds/demo/team/">Get help</a></p>' : '');
    if ($edit) {
        $v .= '<div class="wbox t-share"><b>Team link</b> (send this to everyone on the jump: they can see the briefing, not change it)<div class="t-copy"><input type="text" readonly id="t-link" value="' . rm_h($teamUrl) . '" aria-label="Team link"><button type="button" class="wbtn" id="t-copy">Copy</button></div>'
            . ($k !== '' ? '<p class="meta">You are on your private <b>edit link</b>. Bookmark it: it is the only way to change this briefing' . ($me ? '' : ' (or save it to your demo jumps)') . '. ' : '<p class="meta">')
            . '<a href="' . rm_h('/winds/demo/team/?b=' . $b['id']) . '">See what the team sees</a>.</p>';
        if (ac_owns($me, $b)) $v .= '<div class="meta t-mine">&#10003; In <a href="/my/#demo">My demo jumps</a>. <form method="post" action="/winds/demo/team/" class="t-inline"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="copy"><button class="rg-link">Copy this jump for a new date</button></form></div>';
        elseif ($me) $v .= '<form method="post" action="/winds/demo/team/"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="claim"><button class="rm-btn ok">Save to my demo jumps</button></form>';
        else $v .= '<p class="meta"><a href="/my/">Sign in</a> to save this briefing to your demo jumps: it stays after the jump, you can copy it for next time, and you won\'t need this link.</p>';
        $v .= '</div>';
    }
    $v .= '<p class="t-when"><b>' . rm_h($when) . '</b>' . ($tot ? ' &middot; TOT <b>' . rm_h($tot) . '</b>' : '') . ($d['place'] ? '<br>' . rm_h($d['place']) : '') . ($d['organizer'] ? '<br><span class="meta">Organizer: ' . rm_h($d['organizer']) . '</span>' : '') . '</p>';
    $v .= '<p class="t-btns">' . ($d['plan'] ? '<a class="wbtn" href="#t-plan">Winds and plan</a>' : '')
        . ($lat !== null ? '<a class="wbtn wbtn2" href="https://www.google.com/maps/dir/?api=1&amp;destination=' . $lat . ',' . $lng . '" target="_blank" rel="noopener">Directions to the landing area</a>' : '')
        . ($d['meet_place'] ? '<a class="wbtn wbtn2" href="https://www.google.com/maps/search/?api=1&amp;query=' . rawurlencode($d['meet_place']) . '" target="_blank" rel="noopener">Directions to the meeting place</a>' : '') . '</p>';
    $facts = [];
    if ($d['meet_place'] || $d['meet_time']) $facts[] = ['Meet', trim(($d['meet_time'] ? date('g:i a', strtotime('2000-01-01 ' . $d['meet_time'])) . ', ' : '') . $d['meet_place'], ', ')];
    if ($d['aircraft'] || $d['pilot']) $facts[] = ['Aircraft', trim($d['aircraft'] . ($d['pilot'] ? ', pilot ' . $d['pilot'] : ''), ', ')];
    if ($d['exit']) $facts[] = ['Exit altitude', number_format((int)$d['exit']) . ' ft AGL'];
    if ($d['radio']) $facts[] = ['Radio', $d['radio']];
    if ($facts) { $v .= '<dl class="t-facts">'; foreach ($facts as $f) $v .= '<dt>' . rm_h($f[0]) . '</dt><dd>' . rm_h($f[1]) . '</dd>'; $v .= '</dl>'; }
    // The planner itself sits here (see the page template in build.py): live winds at TOT, drift, outs.
    $planOn = $edit || $d['plan'] !== '';
    if ($planOn) {
        $v .= '<h2 id="t-plan">The plan: winds at TOT, drift and outs</h2>'
            . ($edit ? '<p class="meta">Everything you change in the planner saves to this briefing as you go, and the team link shows it. <b id="t-plansave" role="status"></b></p>'
                     : '<p class="meta">Live forecast for the time on target, with the organizer\'s landing area, jump settings and outs. Reload for the latest. <a href="/winds/demo/?' . rm_h($d['plan']) . '">Open it in the full planner</a></p>');
        $emb = ['plan' => $d['plan'], 'ro' => !$edit, 'b' => $b['id'], 'k' => $edit ? $k : '', 'title' => $d['title']];
    }
    $view = $v; $v = '';
    if ($d['schedule']) $v .= '<h2>Schedule</h2><p class="t-pre">' . nl($d['schedule']) . '</p>';
    if ($d['contacts']) {
        $v .= '<h2>Points of contact</h2><div class="t-cards">';
        foreach ($d['contacts'] as $c) $v .= '<div class="t-card"><span class="meta">' . rm_h($c['role']) . '</span><b>' . rm_h($c['name']) . '</b>'
            . ($c['phone'] ? '<a class="t-tel" href="tel:' . rm_h(tb_tel($c['phone'])) . '">' . rm_h($c['phone']) . '</a>' : '') . ($c['note'] ? '<span>' . rm_h($c['note']) . '</span>' : '') . '</div>';
        $v .= '</div>';
    }
    if ($d['jumpers']) $v .= '<h2>Jumpers</h2><p class="t-pre">' . nl($d['jumpers']) . '</p>';
    $v .= travel_box($b, $d, $edit, $k);
    if ($d['lz']) $v .= '<h2>Landing area, hazards and outs</h2><p class="t-pre">' . nl($d['lz']) . '</p>';
    $files = tb_files($b['id']);
    if ($d['links'] || $files || $edit) {
        $v .= '<h2 id="t-files">Paperwork</h2><ul class="t-docs">';
        foreach ($d['links'] as $l) $v .= '<li><a href="' . rm_h($l['url']) . '" target="_blank" rel="noopener nofollow">' . rm_h($l['label']) . '</a></li>';
        foreach ($files as $f) {
            $v .= '<li><a href="/winds/demo/team/file.php?b=' . $b['id'] . '&amp;f=' . $f['id'] . '" target="_blank">' . rm_h($f['name']) . '</a> <span class="meta">' . strtoupper($f['kind']) . ', ' . max(1, round($f['size'] / 1024)) . ' KB</span>';
            if ($edit) $v .= ' <form method="post" action="/winds/demo/team/" class="t-inline"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="delfile"><input type="hidden" name="f" value="' . $f['id'] . '"><button class="rg-link">Remove</button></form>';
            $v .= '</li>';
        }
        if (!$d['links'] && !$files) $v .= '<li class="meta">No paperwork yet.</li>';
        $v .= '</ul>';
        if ($edit && count($files) < TB_MAX_FILES) $v .= '<form method="post" action="/winds/demo/team/" enctype="multipart/form-data" class="t-up"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="upload">'
            . '<label>Add a PDF or photo (up to ' . TB_MAX_FILE_MB . ' MB) <input type="file" name="file" accept="application/pdf,image/jpeg,image/png" required></label> <button class="rm-btn">Upload</button></form>';
    }
    if ($d['notes']) $v .= '<h2>Notes</h2><p class="t-pre">' . nl($d['notes']) . '</p>';
    $v .= '<p class="meta">Last updated ' . rm_h(date('M j, Y g:i a', strtotime($b['updated']))) . ' UTC. ' . ($edit ? '' : 'Pull down or reload for the latest. ') . (($b['owner_sub'] ?? 0) ? 'Files are removed ' . AC_FILE_DAYS . ' days after the jump (the organizer gets a copy by email); the briefing stays in their demo jumps.' : 'This briefing is deleted ' . TB_KEEP_DAYS . ' days after the jump date, and its files ' . AC_FILE_DAYS . ' days after.') . '</p>';
    if ($edit) {
        $v .= '<details class="wbox t-edit"' . ($msg === $OK['new'] ? '' : '') . '><summary><b>Edit the briefing</b></summary><form method="post" action="/winds/demo/team/"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="save">'
            . form_fields($d + ['id_known' => 1]) . '<button class="rm-btn ok">Save changes</button></form></details>'
            . '<details><summary>Delete this briefing</summary><p class="meta">Removes it and its files for everyone, right away.</p><form method="post" action="/winds/demo/team/"><input type="hidden" name="b" value="' . $b['id'] . '"><input type="hidden" name="k" value="' . rm_h($k) . '"><input type="hidden" name="a" value="delete"><button class="rm-btn stop">Delete briefing</button></form></details>';
    }
    $viewB = $v;
} elseif ($id !== '') {
    http_response_code(404);
    $view = '<h1>Team briefing</h1><p>That briefing isn\'t here. It may have been deleted, or the link was copied only in part. Ask the organizer for the link again.</p>';
} else {
    $d = ['plan' => tb_plan($_GET['plan'] ?? ($_POST['plan'] ?? ''))];
    if ($d['plan']) {
        $pq = tb_plan_parts($d['plan']);
        $d['place'] = tb_line($pq['name'] ?? '', 120);
        if (preg_match('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d)$/', $pq['tot'] ?? '', $m)) { $d['date'] = $m[1]; $d['tot'] = $m[2]; }
        if (!empty($pq['exit'])) $d['exit'] = (int)$pq['exit'];
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') $d = array_merge(tb_clean($_POST), ['plan' => tb_plan($_POST['plan'] ?? '')]);
    $view = '<p class="crumbs"><a href="/winds/">Winds aloft</a> / <a href="/winds/demo/">Demo jump planner</a> / Team briefing</p><h1>Demo Team Briefing</h1>'
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . ' <a href="/suggest/?topic=help&amp;from=/winds/demo/team/">Get help</a></p>' : '')
        . '<p>Put everything your team needs for a demo jump behind one link: where and when, live winds at TOT, the map and outs, the schedule, who to call, the ground person, jumpers, aircraft and paperwork. Send the link once; update it any time and everyone sees the latest.</p>'
        . '<p class="meta">Free, no account. You get a private edit link; the team link is view-only. Anyone with the team link can see what you put here, including phone numbers, so share it only with the team. ' . ($me ? 'This one is saved to your <a href="/my/#demo">demo jumps</a>: it stays after the jump (files are removed ' . AC_FILE_DAYS . ' days after, with a copy emailed to you).' : 'Briefings are deleted ' . TB_KEEP_DAYS . ' days after the jump date. <a href="/my/">Sign in</a> to keep yours in My demo jumps instead.') . '</p>'
        . '<form method="post" action="/winds/demo/team/" class="wbox"><input type="hidden" name="a" value="create">' . form_fields($d)
        . ($me ? '' : '<h2>Your edit link</h2>' . inp('email', 'Email me the links (optional, recommended)', '', 'email', ' maxlength="120" autocomplete="email"')
        . '<p class="meta">Without an email, bookmark the page you land on next: it is your only way back in to edit.</p>')
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="rm-btn ok">Make the team briefing</button></form>';
}
?>
<!-- TEAM_BODY -->
