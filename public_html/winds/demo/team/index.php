<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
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
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Demo Team Briefing | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/winds/demo/team/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="One link for your demo team: location, live winds at TOT, schedule, contacts, ground crew, jumpers and paperwork.">
<meta name="robots" content="noindex, nofollow">
<meta property="og:url" content="https://www.skymanuals.com/winds/demo/team/">
<meta property="og:type" content="website">
<meta property="og:title" content="Demo Team Briefing | Sky Manuals">
<meta property="og:description" content="One link for your demo team: location, live winds at TOT, schedule, contacts, ground crew, jumpers and paperwork.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src 'self' https://api.weather.gov https://api.rainviewer.com https://api.open-meteo.com https://photon.komoot.io;
		default-src 'none';
		font-src 'self';
		form-action 'self';
		frame-src 'none';
		img-src 'self' data: https://tile.openstreetmap.org https://server.arcgisonline.com https://tilecache.rainviewer.com;
		manifest-src 'none';
		media-src 'self';
		object-src 'none';
		script-src 'self' 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline';
		script-src-elem 'self' 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef';
		script-src-attr 'none';
		style-src 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171' 'unsafe-inline';
		style-src-elem 'self' 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171';
		style-src-attr 'none';
		worker-src 'self';
	">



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
		#w-tools{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;}
		#w-tools.hidden,#w-out.hidden{display:none;}
		#w-tools select,#w-tools button,.wbox select,.wbox input,.whours button{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		#w-tools select{max-width:100%;}
		#w-near{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}
		.wunits button{cursor:pointer;}
		.wunits button.on,.whours button.on{background-color:#0073e5;border-color:#0073e5;color:#fff;}
		.wunits button:first-child{border-radius:8px 0 0 8px;} .wunits button:last-child{border-radius:0 8px 8px 0;}
		.whours{display:flex;gap:6px;overflow-x:auto;padding-bottom:6px;margin-bottom:10px;}
		.whours button{cursor:pointer;padding:4px 10px;flex:0 0 auto;}
		.wbox{border:2px solid var(--bt1);border-radius:12px;padding:12px 16px;margin-bottom:14px;}
		.wbox h2{margin-top:0;}
		.wbox label{display:inline-block;margin:0 16px 8px 0;}
		.wbox input{width:80px;}
		.wfacts{list-style:none;padding-left:0;display:flex;flex-wrap:wrap;gap:8px 24px;}
		.wfacts span{display:block;font-size:13px;opacity:0.75;}
		.wbrief{border:1px solid #d6dde6;border-radius:10px;padding:10px 14px;margin:12px 0;background-color:#f7fafc;}
		.wbrief h3{margin:0 0 6px;font-size:17px;}
		.wbrief-list{list-style:none;padding-left:0;margin:0;}
		.wbrief-list li{margin-left:0;display:flex;align-items:center;gap:12px;padding:6px 0;border-top:1px solid #e3e8ee;}
		.wbrief-list li:first-child{border-top:0;}
		.wb-k{flex:0 0 170px;}
		.wb-k b{display:block;}
		.wb-k span{font-size:13px;opacity:0.75;}
		.wb-v{display:flex;align-items:center;gap:8px;}
		.wbrief-next{margin:8px 0 4px;padding:8px 12px;border-radius:8px;background-color:#e8f4ea;color:#1d4d27;}
		.wbrief-next.warn{background-color:#fff3cd;color:#5c4400;}
		.wbrief-next ul{margin:4px 0 0;padding-left:20px;}
		@media (max-width:520px){.wbrief-list li{flex-direction:column;align-items:flex-start;gap:2px;}.wb-k{flex:none;}}
		.wflag{background-color:#fff3cd;color:#5c4400;border-radius:8px;padding:8px 12px;margin:8px 0;}
		.wwarn{border-left:4px solid #a85a0c;padding-left:12px;}
		.wrow{display:grid;grid-template-columns:90px 36px 80px 1fr 1fr;gap:6px 10px;align-items:center;padding:5px 0;border-bottom:1px solid var(--bt1);}
		.wrow .wbar{grid-column:1 / -1;height:6px;background-color:var(--bg2);border-radius:3px;overflow:hidden;}
		.wrow .wbar span{display:block;height:100%;}
		.walt{font-weight:bold;}
		.wdir,.wtmp{font-size:14px;}
		.warrow{width:30px;height:30px;}
		.warrow path{fill:currentColor;}
		.wgridwrap{overflow-x:auto;}
		.wgrid{border-collapse:collapse;font-size:13px;}
		.wgrid th,.wgrid td{padding:3px 6px;text-align:center;white-space:nowrap;border-bottom:1px solid var(--bt1);}
		.wgrid tbody th{text-align:right;}
		.wgrid td .warrow{width:18px;height:18px;vertical-align:middle;}
		.wgrid .on{background-color:rgba(0,115,229,0.12);}
		.w0{color:#1f9d55;} .w1{color:#6aa61b;} .w2{color:#c99a00;} .w3{color:#e06c00;} .w4{color:#d0312d;} .w5{color:#8e3ccb;}
		.wbar .w0{background-color:#1f9d55;} .wbar .w1{background-color:#6aa61b;} .wbar .w2{background-color:#c99a00;} .wbar .w3{background-color:#e06c00;} .wbar .w4{background-color:#d0312d;} .wbar .w5{background-color:#8e3ccb;}
		.wraw{margin:14px 0;border:2px solid var(--bt1);border-radius:12px;padding:10px 16px;}
		.wraw summary{cursor:pointer;font-weight:bold;}
		.wrawt td{font-variant-numeric:tabular-nums;}
		.wrawt tr.under td{opacity:0.45;}
		.wbtn,.wretry{font-family:Verdana,sans-serif;font-size:15px;padding:6px 12px;border-radius:8px;border:2px solid #0073e5;background-color:#0073e5;color:#fff;cursor:pointer;}
		#w-tools a.wdemo,#w-tools a.wdemo:visited{color:#fff;text-decoration:none;}
		#w-tools .wlink,#d-tools .wlink{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;font-size:inherit;}
		.wdemo{font-family:Verdana,sans-serif;font-size:15px;padding:6px 12px;border-radius:8px;border:2px solid #a85a0c;background-color:#a85a0c;color:#fff;text-decoration:none;font-weight:bold;}
		.wdemo:hover{background-color:#b86a1f;border-color:#b86a1f;color:#fff;}
		.wqform{display:flex;gap:6px;flex:1 1 100%;max-width:560px;}
		.wqform input{flex:1;min-width:0;font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		.wqform button{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}
		.wqres{flex:1 1 100%;}
		.wqres p{margin:0;}
		.wqlist{list-style:none;padding-left:0;margin:4px 0;}
		.wqlist li{margin:2px 0;}
		.wlink{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font:inherit;text-align:left;}
		.wcoords{font-variant-numeric:tabular-nums;}
		.wobs h3{margin:0 0 4px 0;font-size:18px;}
		.wobs p{margin:4px 0;}
		.wobs-now{display:flex;align-items:center;gap:8px;}
		.wobs-now .warrow{width:26px;height:26px;flex:0 0 auto;}
		.wraw-ob{display:block;font-size:12px;opacity:0.8;word-break:break-word;margin:4px 0;}
		.wmore summary{cursor:pointer;}
		.wmore ul{padding-left:18px;font-size:14px;}
		.hidden{display:none;}
		@media (max-width:600px){.wrow{grid-template-columns:72px 30px 62px 1fr;gap:2px 8px;} .wtmp{grid-column:4;font-size:12px;opacity:0.8;} .wdir{font-size:13px;}}
	</style>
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
		#d-tools{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;}
		#d-tools.hidden,#d-out.hidden,#d-target.hidden{display:none;}
		.d-embed .d-standalone,.d-ro .d-edonly,.d-ro #d-tools{display:none !important;}
		#d-sendto{display:flex;flex-wrap:wrap;gap:8px;align-items:center;}#d-sendto:empty{display:none;}
		#d-tools button,.d-plan input,.d-outname{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		#d-near{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}
		#d-map{height:65vh;min-height:380px;border-radius:12px;margin:8px 0;z-index:0;}
		#d-map.d-adding{cursor:crosshair;}
		.d-maptools{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;margin-bottom:6px;}
		.d-maptools label{white-space:nowrap;}
		.wbtn2{background-color:var(--bg2);color:var(--tx1);}
		#d-addout.on{background-color:#a85a0c;border-color:#a85a0c;color:#fff;}
		.d-totok{font-size:13px;color:#1d6b2f;opacity:0;transition:opacity .3s;}
		.d-totok.on{opacity:1;}
		.d-plan .d-row{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;margin-bottom:8px;}
		.d-plan input[type=number]{width:90px;}
		.d-coords{display:grid;grid-template-columns:max-content 1fr;gap:2px 12px;margin:6px 0;}
		.d-coords dt{font-weight:bold;}
		.d-coords dd{margin:0;font-variant-numeric:tabular-nums;word-break:break-word;}
		.d-driftbox{border-top:1px solid var(--bt1);margin-top:10px;padding-top:6px;}
		.d-driftbox h3,.d-taf h3{margin:4px 0;font-size:17px;}
		.d-ok{color:#1f7a45;}
		.d-alert b{display:block;}
		.d-stnlist{list-style:none;padding-left:0;}
		.d-stnlist li{margin-bottom:10px;}
		.d-outlist li{margin-bottom:8px;}
		.d-outname{width:150px;}
		.d-outinfo{font-size:14px;}
		.d-cond th,.d-cond td{font-size:12px;}
		.d-cond:first-of-type th,.d-cond:first-of-type td{border-top:2px solid var(--bt1);}
		.d-pinwrap,.d-stnwrap,.d-ringwrap{background:none;border:none;}
		.d-pin{width:26px;height:26px;border-radius:50%;border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,0.5);display:flex;align-items:center;justify-content:center;font:bold 12px Verdana,sans-serif;color:#fff;box-sizing:border-box;}
		.d-tgt{background-color:#d0312d;}
		.d-tgt::after{content:"";width:6px;height:6px;border-radius:50%;background:#fff;}
		.d-out{background-color:#1f9d55;}
		.d-exitpin,.d-openpin{background-color:#ff9f1c;color:#222;}
		.d-finpin{background-color:#00b4d8;color:#111;}
		.d-refreshrow{margin:4px 0 8px;}
		#d-toast{position:fixed;left:50%;bottom:16px;transform:translate(-50%,20px);opacity:0;pointer-events:none;z-index:2000;background-color:#1d4d27;color:#fff;font:bold 14px Verdana,sans-serif;padding:8px 14px;border-radius:20px;box-shadow:0 2px 8px rgba(0,0,0,0.35);transition:opacity 0.2s,transform 0.2s;max-width:90vw;text-align:center;}
		#d-toast.on{opacity:1;transform:translate(-50%,0);}
		@media print{#d-toast{display:none;}}
		.d-refreshbtn:disabled{opacity:0.6;cursor:wait;}
		.d-wdipin{background-color:#7c4dff;}
		.leaflet-tooltip.d-lbl{background-color:rgba(0,0,0,0.65);color:#fff;border:none;box-shadow:none;font:bold 11px Verdana,sans-serif;padding:2px 6px;}
		.leaflet-tooltip.d-lbl::before{display:none;}
		.d-plan select{font-family:Verdana,sans-serif;font-size:15px;padding:6px 8px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		#d-wdir{width:90px;}
		#d-wpin.on{background-color:#7c4dff;border-color:#7c4dff;color:#fff;}
		.d-wdires{border-radius:8px;padding:8px 12px;margin:8px 0;}
		.d-wdires h3{margin:0 0 4px;font-size:16px;}
		.d-wdires p{margin:4px 0;}
		.d-wdires.ok{background-color:#e8f4ea;color:#1d4d27;}
		.d-wdires.fix{background-color:#fff3cd;color:#5c4400;}
		.d-warnli{color:#b3261e;font-weight:bold;}
		.d-ringlbl{display:block;text-align:center;font:bold 11px Verdana,sans-serif;color:#fff;text-shadow:0 0 3px #000,0 0 3px #000;}
		.d-stn{display:flex;align-items:center;gap:2px;font:bold 11px Verdana,sans-serif;color:#fff;text-shadow:0 0 3px #000,0 0 3px #000;white-space:nowrap;}
		.d-stn .warrow{width:22px;height:22px;filter:drop-shadow(0 0 2px #000);}
		.d-stn.c-ifr span,.d-stn.c-lifr span{color:#ff8a80;}
		.d-stn.c-mvfr span{color:#9fc5ff;}
		.d-windctl{background-color:rgba(255,255,255,0.92);color:#222;border-radius:8px;padding:6px 8px;font:12px Verdana,sans-serif;box-shadow:0 1px 4px rgba(0,0,0,0.4);}
		.d-wrow{display:flex;align-items:center;gap:4px;}
		.d-wrow .warrow{width:20px;height:20px;}
		.d-pop{font-family:Verdana,sans-serif;font-size:13px;}
		.d-pop .wbtn{display:block;width:100%;margin-top:6px;font-size:13px;}
		@media print{body>header,body>footer,nav,.d-noprint,#d-tools,.crumbs,.leaflet-control-layers{display:none !important;} #d-map{height:420px;} .wbox{break-inside:avoid;}}
		@media (max-width:600px){#d-map{height:55vh;} .d-outname{width:120px;} .d-windctl{font-size:10px;padding:3px 5px;} .d-wrow .warrow{width:14px;height:14px;}}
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
	
		.t-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px;}
		.t-rows{display:block;}
		.t-row{display:grid;grid-template-columns:1fr 1.3fr 1fr 2fr;gap:0 10px;border-bottom:1px dashed var(--bt1);margin-bottom:6px;}
		.t-row2{grid-template-columns:1fr 1.4fr;}
		@media(max-width:700px){.t-row{grid-template-columns:1fr 1fr;}}
		.article form input[type=url],.article form input[type=date],.article form input[type=time],.article form input[type=number]{width:100%;max-width:100%;box-sizing:border-box;}
		.t-share{border:2px solid #1f7a52;}
		.t-copy{display:flex;gap:8px;margin:8px 0;}
		.t-copy input{flex:1;min-width:0;font-size:15px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		.t-when{font-size:18px;line-height:1.5;}
		.t-btns{display:flex;flex-wrap:wrap;gap:8px;}
		.t-btns .wbtn{text-decoration:none;font-size:15px;}
		.t-facts{display:grid;grid-template-columns:max-content 1fr;gap:4px 14px;margin:12px 0;}
		.t-facts dt{font-weight:bold;}.t-facts dd{margin:0;}
		.t-pre{white-space:normal;}
		.t-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px;}
		.t-card{border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;display:flex;flex-direction:column;gap:2px;}
		.t-tel{font-size:18px;font-weight:bold;}
		.t-docs li{margin:6px 0;}
		.t-inline{display:inline;}
		.t-up{margin-top:10px;}
		.t-wt{border-collapse:collapse;margin:8px 0;}
		.t-wt th,.t-wt td{text-align:left;padding:4px 12px 4px 0;border-bottom:1px solid var(--bt1);}
		.t-wkt{white-space:nowrap;}.t-wkt svg{width:20px;height:20px;vertical-align:-5px;}
		.t-edit summary{cursor:pointer;font-size:18px;}
		.t-chips{line-height:2.2;}.t-chip{font:14px Verdana,sans-serif;padding:3px 10px;border-radius:14px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);cursor:pointer;}.t-chip:disabled{opacity:0.45;}
		.t-mine{margin:8px 0;}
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
<?php if ($planOn) { ?>
<div class="d-embed<?php echo $edit ? '' : ' d-ro'; ?>">
<div id="d-tools" class="hidden">
<form id="d-qform" class="wqform" role="search"><input id="d-q" type="search" placeholder="Landing area: address, place, lat/long or MGRS" aria-label="Find the landing area" autocomplete="off" enterkeyhint="search"><button type="submit">Go</button></form>
<button id="d-near" type="button">My location</button>
<span class="wunits"><button id="d-kt" type="button">kt</button><button id="d-mph" type="button">mph</button></span>
<div id="d-qres" class="wqres"></div>
</div>
<p id="d-status" class="meta">Loading…</p>
<div id="d-toast" role="status" aria-live="polite"></div>
<p class="d-refreshrow d-noprint"><button id="d-refresh" type="button" class="wbtn wbtn2 d-refreshbtn" title="Re-reads everything you entered, reloads the weather and redraws the plan">Page not updating? Tap to refresh</button> <span id="d-updated" class="meta"></span></p>
<div id="d-map" aria-label="Map of the landing area"></div>
<div class="d-maptools d-noprint">
<button id="d-addout" type="button" class="wbtn wbtn2 d-edonly">Add a landing out</button>
<label><input type="checkbox" id="d-rings" checked> Distance rings</label>
<label><input type="checkbox" id="d-driftchk" checked> Drift estimate</label>
<label><input type="checkbox" id="d-stations" checked> Airport winds</label>
<label><input type="checkbox" id="d-radar"> Radar</label>
<span id="d-radarinfo" class="meta"></span>
</div>
<p class="meta d-noprint d-edonly">Tap the map to set the target or add an out. Drag the pins to fine-tune. Switch between satellite, map and topo with the layer button.</p>
<div id="d-target" class="wbox hidden"></div>
<p id="d-sendto" class="d-noprint d-standalone"></p>
<div class="wbox d-plan">
<h2>Time on target and jump</h2>
<div class="d-row"><label>Date <input type="date" id="d-date"></label><label>TOT <input type="time" id="d-time" step="60"></label><span id="d-tz" class="meta"></span><button id="d-now" type="button" class="wbtn wbtn2">Now</button><span id="d-totok" class="d-totok" role="status" aria-live="polite"></span></div>
<div class="d-row"><label>Exit <input id="d-exit" type="number" value="5000" min="1000" max="18000" step="500" inputmode="numeric"> ft AGL</label><label>Opening <input id="d-open" type="number" value="3000" min="1000" max="15000" step="500" inputmode="numeric"> ft AGL</label></div>
<div class="d-row"><label>Freefall <input id="d-vf" type="number" value="120" min="60" max="250" step="5" inputmode="numeric"> mph</label><label>Canopy descent <input id="d-vc" type="number" value="1000" min="300" max="3000" step="50" inputmode="numeric"> ft/min</label></div>
<div class="d-row"><label>Canopy forward speed <input id="d-fs" type="number" value="20" min="5" max="60" step="1" inputmode="numeric"> mph</label><label>Turn to final at <input id="d-fa" type="number" value="150" min="50" max="2000" step="10" inputmode="numeric"> ft AGL</label></div>
<div class="d-row"><label>Final approach <select id="d-ftype"><option value="left">90° left turn onto final</option><option value="right">90° right turn onto final</option><option value="straight">Straight in</option></select></label></div>
<div class="d-edonly"><h3>WDI check</h3>
<p class="meta">Throw the WDI over the target, then tell the planner where it landed. It checks the forecast against it and, if they differ, uses the WDI as the real wind below the altitude you threw it from, so the opening point, drop point and setup for final follow what the WDI actually did.</p>
<div class="d-row"><label>WDI landed <input id="d-wdist" type="number" min="0" max="20000" step="10" inputmode="decimal" aria-label="Distance the WDI landed from the target"></label><select id="d-wunit" aria-label="Distance unit"><option value="m">m</option><option value="ft">ft</option></select><label>toward <input id="d-wdir" type="text" placeholder="E or 87" autocomplete="off" autocapitalize="characters" aria-label="Direction the WDI drifted toward, such as E or 87 degrees"></label><span class="meta">of the target</span></div>
<div class="d-row"><label>Thrown at <input id="d-walt" type="number" min="300" max="15000" step="100" placeholder="opening" inputmode="numeric"> ft AGL</label><label><input type="checkbox" id="d-wuse" checked> Correct the plan with it</label></div>
<div class="d-row d-noprint"><button id="d-wpin" type="button" class="wbtn wbtn2">Mark where it landed on the map</button><button id="d-wclear" type="button" class="wbtn wbtn2">Clear WDI</button></div>
<div id="d-wres"></div>
</div>
<p class="d-refreshrow d-noprint"><button id="d-refresh2" type="button" class="wbtn wbtn2 d-refreshbtn">Page not updating? Tap to refresh</button></p>
</div>
<div id="d-out" class="hidden">
<div id="d-summary" class="wbox"></div>
<h2>Winds around TOT</h2>
<p class="meta">Above ground level at the target. Arrows point the way the wind blows. The highlighted column is your TOT.</p>
<div class="wgridwrap"><table id="d-grid" class="wgrid"></table></div>
<h2>Winds by altitude at TOT</h2>
<div id="d-ladder"></div>
<h2>Weather nearby</h2>
<div id="d-alerts"></div>
<div id="d-obs"></div>
<h2>Landing outs</h2>
<div id="d-outs"></div>
<p class="d-noprint"><button id="d-share" type="button" class="wbtn d-standalone">Copy share link</button> <button id="d-print" type="button" class="wbtn wbtn2">Print plan</button> <button id="d-team" type="button" class="wbtn wbtn2 d-standalone">Make a team briefing</button></p>
<p class="meta d-noprint d-standalone">The link saves the target, TOT, jump settings and outs, so your team opens the same plan. A team briefing adds the schedule, points of contact, ground crew, jumpers and paperwork, all behind one link.</p>
</div>
</div>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">window.DEMO_EMBED=<?php echo json_encode($emb, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<?php } ?>
<?php echo $viewB; ?>
</main>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/foot.html'); ?>
<?php if ($planOn) { ?><script src="/dropzones/leaflet/leaflet.js"></script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">window.DZ=[{"name":"Alaska Skydive Center","city":"Palmer","state":"AK","lat":61.595,"lng":-149.0886},{"name":"Skydive Alabama","city":"Vinemont","state":"AL","lat":34.26826,"lng":-86.86099},{"name":"Skydive The Gulf","city":"Elberta","state":"AL","lat":30.4262,"lng":-87.5367},{"name":"Paradise Valley Skydiving","city":"Clarksville","state":"AR","lat":35.4698,"lng":-93.4338},{"name":"Skydive Fayetteville","city":"Fayetteville","state":"AR","lat":36.00508,"lng":-94.16993},{"name":"Skydive Arizona","city":"Eloy","state":"AZ","lat":32.80405,"lng":-111.58194},{"name":"Skydive Marana","city":"Marana","state":"AZ","lat":32.41072,"lng":-111.22038},{"name":"Skydive Phoenix","city":"Maricopa","state":"AZ","lat":33.05382,"lng":-112.17687},{"name":"Bay Area Skydiving","city":"Byron","state":"CA","lat":37.83516,"lng":-121.63264},{"name":"GoJump Oceanside","city":"Oceanside","state":"CA","lat":33.21715,"lng":-117.35231},{"name":"iSkydive America \u2013 Los Angeles","city":"Oxnard","state":"CA","lat":34.20841,"lng":-119.07928},{"name":"NorCal Skydiving","city":"Cloverdale","state":"CA","lat":38.77597,"lng":-122.99242},{"name":"Pacific Coast Skydiving","city":"San Diego","state":"CA","lat":32.57162,"lng":-116.99328},{"name":"Porterville Training Facility","city":"Porterville","state":"CA","lat":36.03048,"lng":-119.05868},{"name":"Silicon Valley Skydiving","city":"San Martin","state":"CA","lat":37.07866,"lng":-121.59886},{"name":"SkyDance SkyDiving","city":"Davis","state":"CA","lat":38.57939,"lng":-121.85694},{"name":"Skydive California","city":"Tracy","state":"CA","lat":37.73125,"lng":-121.33523},{"name":"Skydive Elsinore","city":"Lake Elsinore","state":"CA","lat":33.63149,"lng":-117.29576},{"name":"Skydive Golden Gate","city":"Novato","state":"CA","lat":38.14171,"lng":-122.55808},{"name":"Skydive Monterey Bay","city":"Marina","state":"CA","lat":36.68153,"lng":-121.76167},{"name":"Skydive Perris","city":"Perris","state":"CA","lat":33.76464,"lng":-117.219},{"name":"Skydive San Joaquin Valley","city":"Bakersfield","state":"CA","lat":35.09577,"lng":-119.07503},{"name":"Skydive Santa Barbara, LLC","city":"Lompoc","state":"CA","lat":34.66562,"lng":-120.4675},{"name":"Skydive Surfcity-Santa Cruz","city":"Watsonville","state":"CA","lat":36.95477,"lng":-121.7847},{"name":"High Sky Adventure Parachute Club","city":"Penrose","state":"CO","lat":38.43376,"lng":-105.10256},{"name":"Mile-Hi Skydiving Center, Inc.","city":"Longmont","state":"CO","lat":40.1643,"lng":-105.16373},{"name":"Skydive Colorado","city":"Limon","state":"CO","lat":39.33962,"lng":-103.69099},{"name":"Skydive Colorado Springs","city":"Penrose","state":"CO","lat":38.43205,"lng":-105.10337},{"name":"Connecticut Parachutists, Inc.","city":"Ellington","state":"CT","lat":41.92542,"lng":-72.45711},{"name":"Skydive Danielson","city":"Danielson","state":"CT","lat":41.81974,"lng":-71.90096},{"name":"Florida Skydive","city":"Coleman","state":"FL","lat":28.80487,"lng":-82.0678},{"name":"iSkydive America \u2013 Miami","city":"Homestead","state":"FL","lat":25.49923,"lng":-80.55424},{"name":"Jump Florida Skydiving","city":"Lake Wales","state":"FL","lat":27.89605,"lng":-81.61935},{"name":"Skydive Amelia Island","city":"Fernandina Beach","state":"FL","lat":30.61708,"lng":-81.46777},{"name":"Skydive City Zephyrhills","city":"Zephyrhills","state":"FL","lat":28.22814,"lng":-82.15592},{"name":"Skydive DeLand, Inc.","city":"DeLand","state":"FL","lat":29.06373,"lng":-81.27934},{"name":"Skydive Emerald Coast","city":"DeFuniak Springs","state":"FL","lat":30.4693,"lng":-87.5474},{"name":"Skydive Key West","city":"Summerland Key","state":"FL","lat":24.64875,"lng":-81.57981},{"name":"Skydive Palatka","city":"Palatka","state":"FL","lat":29.66074,"lng":-81.68243},{"name":"Skydive Palm Beach","city":"Pahokee","state":"FL","lat":26.78503,"lng":-80.69336},{"name":"Skydive Panama City","city":"Bonifay","state":"FL","lat":30.84948,"lng":-85.60415},{"name":"Skydive Sebastian","city":"Sebastian","state":"FL","lat":27.81323,"lng":-80.49558},{"name":"Skydive Space Center","city":"Titusville","state":"FL","lat":28.6206,"lng":-80.83207},{"name":"Skydive Spaceland-Clewiston","city":"Clewiston","state":"FL","lat":26.73563,"lng":-81.04807},{"name":"Skydive SW Florida Club","city":"Punta Gorda","state":"FL","lat":26.96756,"lng":-81.91532},{"name":"Jump Georgia Skydiving","city":"Sylvania","state":"GA","lat":32.64971,"lng":-81.59237},{"name":"Skydive Atlanta","city":"Thomaston","state":"GA","lat":32.95181,"lng":-84.26261},{"name":"Skydive Georgia","city":"Cedartown","state":"GA","lat":34.01869,"lng":-85.14647},{"name":"Skydive Monroe","city":"Monroe","state":"GA","lat":33.78252,"lng":-83.6928},{"name":"Skydive The Farm","city":"Cedartown","state":"GA","lat":34.01869,"lng":-85.14647},{"name":"Big Island Gravity, LLC","city":"Hawii","state":"HI","lat":20.26519,"lng":-155.85994},{"name":"GoJump Hawaii","city":"Waialua","state":"HI","lat":21.65357,"lng":-158.2063},{"name":"Maui Skydiving","city":"Hana","state":"HI","lat":20.79521,"lng":-156.01477},{"name":"Des Moines Skydivers","city":"Knoxville","state":"IA","lat":41.2967,"lng":-93.11054},{"name":"Skydive Iowa","city":"Brooklyn","state":"IA","lat":41.74583,"lng":-92.40935},{"name":"DZONE Skydiving - Boise","city":"Parma","state":"ID","lat":43.77864,"lng":-116.93548},{"name":"Skydive Skydown","city":"Caldwell","state":"ID","lat":43.64186,"lng":-116.63578},{"name":"Chicagoland Skydiving Center","city":"Rochelle","state":"IL","lat":41.893,"lng":-89.07829},{"name":"Mid-America Sport Parachute Club","city":"Taylorville","state":"IL","lat":39.53712,"lng":-89.32608},{"name":"SEMO Skydiving","city":"Cairo","state":"IL","lat":37.06238,"lng":-89.22115},{"name":"Skydive Chicago, Inc.","city":"Ottawa","state":"IL","lat":41.39978,"lng":-88.79392},{"name":"Blue Skies Skydiving Club","city":"Terre Haute","state":"IN","lat":39.45981,"lng":-87.30313},{"name":"Skydive Indianapolis","city":"Frankfort","state":"IN","lat":40.27616,"lng":-86.56273},{"name":"Kansas State University Parachute Club","city":"Abilene","state":"KS","lat":38.90646,"lng":-97.23309},{"name":"Skydive Kentucky","city":"Elizabethtown","state":"KY","lat":37.686,"lng":-85.92503},{"name":"Cloud Chasers","city":"Slidell","state":"LA","lat":30.34447,"lng":-89.82303},{"name":"Jumptown/MSPC, Inc.","city":"Orange","state":"MA","lat":42.57013,"lng":-72.28861},{"name":"Pepperell Skydiving Center","city":"Pepperell","state":"MA","lat":42.69862,"lng":-71.55006},{"name":"Skydive Chesapeake","city":"Ridgely","state":"MD","lat":38.96853,"lng":-75.84999},{"name":"Skydive Coastal Maine","city":"Biddeford","state":"ME","lat":43.46391,"lng":-70.47289},{"name":"Skydive New England","city":"Lebanon","state":"ME","lat":43.37508,"lng":-70.92923},{"name":"iSkydive America \u2013 Charlevoix","city":"Charlevoix","state":"MI","lat":45.30328,"lng":-85.26853},{"name":"iSkydive America \u2013 Detroit","city":"Fowlerville","state":"MI","lat":42.71449,"lng":-84.05732},{"name":"Midwest Freefall Sport Parachute Club, Inc.","city":"Ray","state":"MI","lat":42.76011,"lng":-82.94137},{"name":"Skydive Broncos at Western Michigan University","city":"Michigan City","state":"MI","lat":42.16967,"lng":-84.2628},{"name":"Skydive Tecumseh","city":"Jackson","state":"MI","lat":42.16967,"lng":-84.2628},{"name":"Skydive Adventures","city":"Luverne","state":"MN","lat":43.623,"lng":-96.21443},{"name":"Skydive Northstar","city":"Waseca","state":"MN","lat":44.07346,"lng":-93.55294},{"name":"Flight Providers LLC","city":"Bolivar","state":"MO","lat":37.59821,"lng":-93.3495},{"name":"Ozark Skydive Center","city":"Miller","state":"MO","lat":37.23175,"lng":-93.92901},{"name":"Skydive STL","city":"Sullivan","state":"MO","lat":38.23152,"lng":-91.16443},{"name":"DZONE Skydiving - Bozeman","city":"Three Forks","state":"MT","lat":45.88556,"lng":-111.56285},{"name":"Meadow Peak Skydiving","city":"Marion","state":"MT","lat":48.09808,"lng":-114.85294},{"name":"Skydive Glacier Country LLC","city":"Kalispell","state":"MT","lat":48.17857,"lng":-114.30374},{"name":"Skydive Missoula","city":"Stevensville","state":"MT","lat":46.31304,"lng":-114.3101},{"name":"Crystal Coast Skydiving","city":"Beaufort","state":"NC","lat":34.73407,"lng":-76.65439},{"name":"Piedmont Skydiving","city":"Salisbury","state":"NC","lat":35.64831,"lng":-80.51749},{"name":"Skydive Central North Carolina, LLC","city":"Maiden","state":"NC","lat":35.57638,"lng":-81.1137},{"name":"Skydive Coastal Carolinas","city":"Southport","state":"NC","lat":33.93081,"lng":-78.07336},{"name":"Skydive OBX","city":"Manteo","state":"NC","lat":35.91898,"lng":-75.69554},{"name":"Skydive Paraclete XP","city":"Raeford","state":"NC","lat":35.01866,"lng":-79.1892},{"name":"Skydive Fargo! Inc.","city":"West Fargo","state":"ND","lat":46.90055,"lng":-96.91658},{"name":"Jump Omaha","city":"Plattsmouith","state":"NE","lat":40.95,"lng":-95.91778},{"name":"Lincoln Sport Parachute Club","city":"Weeping Water","state":"NE","lat":40.8675,"lng":-96.11001},{"name":"iSkydive America - Philadelphia","city":"Lakewood","state":"NJ","lat":40.07005,"lng":-74.1718},{"name":"iSkydive America \u2013 New York City","city":"West Milford","state":"NJ","lat":41.12946,"lng":-74.34277},{"name":"Skydive Cross Keys","city":"Williamstown","state":"NJ","lat":39.70548,"lng":-75.033},{"name":"Skydive East Coast","city":"West Creek","state":"NJ","lat":39.66508,"lng":-74.30756},{"name":"Skydive Sussex","city":"Sussex","state":"NJ","lat":41.20028,"lng":-74.62305},{"name":"Southwest Skydive LLC","city":"Santa Teresa","state":"NM","lat":31.87674,"lng":-106.70837},{"name":"Viva Skydive","city":"Belen","state":"NM","lat":34.64611,"lng":-106.82819},{"name":"Fyrosity\u00ae","city":"Overton","state":"NV","lat":36.56148,"lng":-114.4406},{"name":"GoJump Las Vegas LLC","city":"Jean","state":"NV","lat":35.76827,"lng":-115.32964},{"name":"Sin City Skydiving","city":"Jean","state":"NV","lat":35.7723,"lng":-115.3291},{"name":"Skydive Lake Tahoe","city":"Minden","state":"NV","lat":39.0069,"lng":-119.75649},{"name":"Skydive Las Vegas","city":"Boulder City","state":"NV","lat":35.94944,"lng":-114.85795},{"name":"Skydive Mesquite","city":"Mesquite","state":"NV","lat":36.83376,"lng":-114.05794},{"name":"GoJump New York","city":"Shirley","state":"NY","lat":40.81533,"lng":-72.86603},{"name":"Just Jump Skydiving","city":"Norwich","state":"NY","lat":42.56559,"lng":-75.54071},{"name":"Skydive Central New York, LLC.","city":"Weedsport","state":"NY","lat":43.08069,"lng":-76.53862},{"name":"Skydive Saratoga","city":"Gansevoort","state":"NY","lat":43.18341,"lng":-73.63317},{"name":"Skydive Seneca Lake","city":"Ovid","state":"NY","lat":42.6542,"lng":-76.79595},{"name":"Skydive The Falls (Downtown Niagara)","city":"Niagara Falls","state":"NY","lat":43.10133,"lng":-78.95125},{"name":"Skydive The Falls (Youngstown)","city":"Youngstown","state":"NY","lat":43.26396,"lng":-78.96603},{"name":"Skydive The Ranch","city":"Gardiner","state":"NY","lat":41.67425,"lng":-74.15023},{"name":"WNYSkydiving","city":"Albion","state":"NY","lat":43.17353,"lng":-78.27463},{"name":"Aerohio Skydiving Center","city":"Ashland","state":"OH","lat":40.89825,"lng":-82.25664},{"name":"Alliance Sport Parachute Club/Skydive Rick's","city":"Petersburg","state":"OH","lat":40.90062,"lng":-80.55535},{"name":"Canton Air Sports","city":"Alliance","state":"OH","lat":40.97406,"lng":-81.10071},{"name":"Cleveland Skydiving Center","city":"Garrettsville","state":"OH","lat":41.35117,"lng":-81.09954},{"name":"Start Skydiving","city":"Middletown","state":"OH","lat":39.53024,"lng":-84.39281},{"name":"Oklahoma Skydiving Center","city":"Cushing","state":"OK","lat":35.95003,"lng":-96.77342},{"name":"Skydive Airtight","city":"Skiatook","state":"OK","lat":36.35511,"lng":-96.01096},{"name":"Eugene Skydivers","city":"Creswell","state":"OR","lat":43.93075,"lng":-123.00667},{"name":"Pacific Northwest Skydiving Center","city":"Mulino","state":"OR","lat":45.21632,"lng":-122.59008},{"name":"Above the Poconos Skydivers / PA Skydive Center, Inc.","city":"Hazle Township","state":"PA","lat":40.98842,"lng":-75.9936},{"name":"Maytown Sport Parachute Club","city":"Marietta","state":"PA","lat":40.09221,"lng":-76.57436},{"name":"Pegasus Skydive Center","city":"Saylorsburg","state":"PA","lat":40.93353,"lng":-75.35294},{"name":"Skydive Pennsylvania","city":"Mercer","state":"PA","lat":41.14603,"lng":-80.16775},{"name":"Skydive Philadelphia","city":"Perkasie","state":"PA","lat":40.39217,"lng":-75.2861},{"name":"Boston Skydive Center","city":"Smithfield","state":"RI","lat":41.92386,"lng":-71.48635},{"name":"Skydive Newport","city":"Middletown","state":"RI","lat":41.53244,"lng":-71.28154},{"name":"Flying Tigers SPC","city":"Anderson","state":"SC","lat":34.49354,"lng":-82.71126},{"name":"iSkydive Charleston SC","city":"Moncks Corner","state":"SC","lat":33.18863,"lng":-80.03631},{"name":"Skydive Carolina!","city":"Chester","state":"SC","lat":34.78933,"lng":-81.19578},{"name":"Upstate Skydiving, LLC","city":"Union","state":"SC","lat":34.68787,"lng":-81.64131},{"name":"Skydive South Dakota","city":"Hot Springs","state":"SD","lat":43.36894,"lng":-103.39255},{"name":"Go Skydive Nashville","city":"Nashville","state":"TN","lat":36.17724,"lng":-86.8829},{"name":"Jump TN","city":"Greeneville","state":"TN","lat":36.19601,"lng":-82.81099},{"name":"Middle Tennessee Skydiving","city":"McMinnville","state":"TN","lat":35.7003,"lng":-85.84259},{"name":"Music City Skydiving","city":"Waverly","state":"TN","lat":36.11186,"lng":-87.74158},{"name":"Skydive East Tennessee","city":"New Market","state":"TN","lat":36.0125,"lng":-83.5465},{"name":"iSkydive America \u2013 Dallas","city":"Ennis","state":"TX","lat":32.32821,"lng":-96.66702},{"name":"Skydive Castroville","city":"Castroville","state":"TX","lat":29.34344,"lng":-98.84816},{"name":"Skydive East Texas","city":"Gladewater","state":"TX","lat":32.52952,"lng":-94.96815},{"name":"Skydive Spaceland-Dallas","city":"Whitewright","state":"TX","lat":33.45428,"lng":-96.38165},{"name":"Skydive Spaceland-Houston","city":"Rosharon","state":"TX","lat":29.35694,"lng":-95.4594},{"name":"Skydive Spaceland-San Marcos","city":"Fentress","state":"TX","lat":29.76828,"lng":-97.77528},{"name":"Texas Skydiving","city":"Lexington","state":"TX","lat":30.4167,"lng":-96.9675},{"name":"Ogden Skydiving Center","city":"Ogden","state":"UT","lat":41.19567,"lng":-112.01294},{"name":"Skydive Moab","city":"Moab","state":"UT","lat":38.75496,"lng":-109.75484},{"name":"Skydive the Wasatch","city":"Nephi","state":"UT","lat":39.73711,"lng":-111.86667},{"name":"Skydive Utah","city":"Erda","state":"UT","lat":40.86561,"lng":-112.30278},{"name":"iSkydive America \u2013 Washington, D.C.","city":"Midland","state":"VA","lat":38.59329,"lng":-77.71288},{"name":"No Limits Skydiving - West Point","city":"Mattaponi","state":"VA","lat":37.52133,"lng":-76.76275},{"name":"Skydive Front Royal","city":"Front Royal","state":"VA","lat":38.91906,"lng":-78.25246},{"name":"Skydive Orange, Inc.","city":"Orange","state":"VA","lat":38.24907,"lng":-78.04813},{"name":"Skydive Suffolk","city":"Suffolk","state":"VA","lat":36.67992,"lng":-76.60903},{"name":"Malone Parachute Club","city":"Swanton","state":"VT","lat":44.94028,"lng":-73.09746},{"name":"Vermont Skydiving Adventures Inc","city":"Addison","state":"VT","lat":44.06867,"lng":-73.37344},{"name":"Kapowsin Air Sports","city":"Shelton","state":"WA","lat":47.23356,"lng":-123.14756},{"name":"Rattlesnake Mountain Skydiving","city":"Prosser","state":"WA","lat":46.21311,"lng":-119.79077},{"name":"Skydive Chelan","city":"Chelan","state":"WA","lat":47.86281,"lng":-119.9459},{"name":"Skydive Snohomish","city":"Snohomish","state":"WA","lat":47.90487,"lng":-122.10275},{"name":"Skydive Toledo","city":"Toledo","state":"WA","lat":46.47717,"lng":-122.80648},{"name":"Skydive West Plains","city":"Ritzville","state":"WA","lat":47.16056,"lng":-118.29028},{"name":"Seven Hills Skydivers of Madison, WI","city":"York Center","state":"WI","lat":43.2608,"lng":-89.06777},{"name":"Skydive Duluth","city":"Superior","state":"WI","lat":46.68113,"lng":-92.09778},{"name":"Skydive Midwest","city":"Sturtevant","state":"WI","lat":42.70312,"lng":-87.95587},{"name":"Skydive Twin Cities","city":"Baldwin","state":"WI","lat":44.96464,"lng":-92.39054},{"name":"Skydive Wissota / Indianhead SPC","city":"Chippewa Falls","state":"WI","lat":44.93351,"lng":-91.27313},{"name":"West Virginia Skydivers Inc","city":"Huntington","state":"WV","lat":38.50448,"lng":-82.32046},{"name":"Skydive Buckeye","city":"Buckeye","state":"AZ","lat":33.42253,"lng":-112.68623}];window.STATES={"AL":"Alabama","AK":"Alaska","AZ":"Arizona","AR":"Arkansas","CA":"California","CO":"Colorado","CT":"Connecticut","DE":"Delaware","FL":"Florida","GA":"Georgia","HI":"Hawaii","ID":"Idaho","IL":"Illinois","IN":"Indiana","IA":"Iowa","KS":"Kansas","KY":"Kentucky","LA":"Louisiana","ME":"Maine","MD":"Maryland","MA":"Massachusetts","MI":"Michigan","MN":"Minnesota","MS":"Mississippi","MO":"Missouri","MT":"Montana","NE":"Nebraska","NV":"Nevada","NH":"New Hampshire","NJ":"New Jersey","NM":"New Mexico","NY":"New York","NC":"North Carolina","ND":"North Dakota","OH":"Ohio","OK":"Oklahoma","OR":"Oregon","PA":"Pennsylvania","RI":"Rhode Island","SC":"South Carolina","SD":"South Dakota","TN":"Tennessee","TX":"Texas","UT":"Utah","VT":"Vermont","VA":"Virginia","WA":"Washington","WV":"West Virginia","WI":"Wisconsin","WY":"Wyoming","PR":"Puerto Rico","VI":"U.S. Virgin Islands","GU":"Guam","DC":"District of Columbia"};</script><?php } ?>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
// SkyManuals wind tools, shared by /winds/ and /winds/demo/.
// Forecast data: Open-Meteo (CC BY 4.0), NOAA GFS and HRRR models. Place search: Photon (OpenStreetMap data).
// Exposes window.WX.
(function () {
  var LEVELS = [1000, 975, 950, 925, 900, 850, 800, 700, 600, 500, 400];
  var ALTS = [0, 1000, 2000, 3000, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 11000, 12000, 13000, 14000, 15000, 16000, 18000];
  var FT = 3.28084, KT_MPH = 1.15078, KT_FTS = 1.68781, D2R = Math.PI / 180;

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function fmtAlt(ft) { return ft === 0 ? "Surface" : ft.toLocaleString("en-US") + " ft"; }
  function speedClass(kt) { return kt < 10 ? "w0" : kt < 20 ? "w1" : kt < 30 ? "w2" : kt < 40 ? "w3" : kt < 60 ? "w4" : "w5"; }
  function cardinal(deg) { return ["N", "NNE", "NE", "ENE", "E", "ESE", "SE", "SSE", "S", "SSW", "SW", "WSW", "W", "WNW", "NW", "NNW"][Math.round(((deg % 360) + 360) % 360 / 22.5) % 16]; }
  function uv(kt, deg) { var r = deg * D2R; return [-kt * Math.sin(r), -kt * Math.cos(r)]; }  // u east, v north (where it blows to)
  function fromUV(u, v) { return [Math.sqrt(u * u + v * v), (Math.atan2(-u, -v) / D2R + 360) % 360]; }

  // Arrow points the way the wind blows (downwind), like a drift arrow on a spot.
  function arrow(fromDeg, kt) {
    var ns = "http://www.w3.org/2000/svg";
    var svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "-12 -12 24 24"); svg.setAttribute("class", "warrow " + speedClass(kt));
    svg.setAttribute("aria-hidden", "true");
    var p = document.createElementNS(ns, "path");
    p.setAttribute("d", "M0,-9 L6,3 L1.5,1.5 L1.5,9 L-1.5,9 L-1.5,1.5 L-6,3 Z");
    p.setAttribute("transform", "rotate(" + ((fromDeg + 180) % 360) + ")");
    svg.appendChild(p);
    return svg;
  }

  // Profile for hour index i (may be fractional: linear blend of the two hours around it).
  // Returns [{alt (ft AGL), kt, dir (from, deg true), t (C), u, v}] at ALTS.
  function rawPoints(d, i) {
    var h = d.hourly, elev = d.elevation, pts = [];
    var s = uv(h.wind_speed_10m[i], h.wind_direction_10m[i]);
    pts.push({ z: 0, u: s[0], v: s[1], t: h.temperature_2m[i] });
    LEVELS.forEach(function (L) {
      var gh = h["geopotential_height_" + L + "hPa"][i], ws = h["wind_speed_" + L + "hPa"][i], wd = h["wind_direction_" + L + "hPa"][i];
      if (gh == null || ws == null || wd == null) return;
      var z = (gh - elev) * FT;
      if (z <= 30) return; // level is underground here
      var c = uv(ws, wd);
      pts.push({ z: z, u: c[0], v: c[1], t: h["temperature_" + L + "hPa"][i] });
    });
    pts.sort(function (a, b) { return a.z - b.z; });
    return pts;
  }
  function interp(pts, a) {
    var j = 0; while (j < pts.length - 2 && pts[j + 1].z < a) j++;
    var p0 = pts[j], p1 = pts[j + 1] || p0, f = p1.z === p0.z ? 0 : Math.max(0, Math.min(1, (a - p0.z) / (p1.z - p0.z)));
    return { u: p0.u + f * (p1.u - p0.u), v: p0.v + f * (p1.v - p0.v), t: p0.t + f * (p1.t - p0.t) };
  }
  function profileOne(d, i, alts) {
    var pts = rawPoints(d, i), top = pts[pts.length - 1].z;
    return (alts || ALTS).filter(function (a) { return a <= top; }).map(function (a) {
      var q = interp(pts, a), w = fromUV(q.u, q.v);
      return { alt: a, kt: w[0], dir: w[1], t: q.t, u: q.u, v: q.v };
    });
  }
  function profile(d, i, alts) {
    var n = d.hourly.time.length;
    if (i <= 0 || n < 2) return profileOne(d, 0, alts);
    if (i >= n - 1) return profileOne(d, n - 1, alts);
    var i0 = Math.floor(i), f = i - i0;
    var a = profileOne(d, i0, alts);
    if (f < 1e-6) return a;
    var b = profileOne(d, i0 + 1, alts);
    return a.slice(0, b.length).map(function (p, k) {
      var q = b[k], u = p.u + f * (q.u - p.u), v = p.v + f * (q.v - p.v), w = fromUV(u, v);
      return { alt: p.alt, kt: w[0], dir: w[1], t: p.t + f * (q.t - p.t), u: u, v: v };
    });
  }

  function hourLabel(iso) { var hh = +iso.slice(11, 13), ap = hh < 12 ? "am" : "pm"; return ((hh + 11) % 12 + 1) + ap; }
  function timeLabel(iso) { var hh = +iso.slice(11, 13), mm = iso.slice(14, 16); return ((hh + 11) % 12 + 1) + ":" + mm + (hh < 12 ? " am" : " pm"); }
  function dayLabel(iso) { return new Date(iso.slice(0, 10) + "T12:00:00").toLocaleDateString("en-US", { weekday: "short", month: "short", day: "numeric" }); }
  // Local "YYYY-MM-DDTHH:MM" strings to minutes, without time zone math (both sides are the same local zone).
  function mins(iso) { return Date.UTC(+iso.slice(0, 4), +iso.slice(5, 7) - 1, +iso.slice(8, 10), +iso.slice(11, 13), +(iso.slice(14, 16) || 0)) / 60000; }
  function localNow(d) { var t = new Date(Date.now() + d.utc_offset_seconds * 1000); return t.toISOString().slice(0, 16); }

  function forecastURL(lat, lng, opts) {
    opts = opts || {};
    var v = ["wind_speed_10m", "wind_direction_10m", "wind_gusts_10m", "temperature_2m", "freezing_level_height"].concat(opts.extra || []);
    LEVELS.forEach(function (L) { ["wind_speed_", "wind_direction_", "temperature_", "geopotential_height_"].forEach(function (k) { v.push(k + L + "hPa"); }); });
    return "https://api.open-meteo.com/v1/forecast?latitude=" + lat.toFixed(4) + "&longitude=" + lng.toFixed(4) +
      "&hourly=" + v.join(",") + "&wind_speed_unit=kn&timezone=auto&models=gfs_seamless" +
      (opts.days ? "&forecast_days=" + opts.days + (opts.past ? "&past_days=" + opts.past : "") : "&forecast_hours=" + (opts.hours || 13)) +
      (opts.m15 ? "&minutely_15=wind_speed_10m,wind_direction_10m,wind_gusts_10m&forecast_minutely_15=" + opts.m15 : "");
  }
  function getJSON(url, tries) {
    tries = tries || 3;
    return fetch(url).then(function (r) { if (!r.ok) throw new Error("HTTP " + r.status); return r.json(); }).catch(function (e) {
      if (tries <= 1) throw e;
      return new Promise(function (res) { setTimeout(res, 1500); }).then(function () { return getJSON(url, tries - 1); });
    });
  }
  function forecast(lat, lng, opts) {
    var url = forecastURL(lat, lng, opts), key = "winds:" + url, cached = null;
    try { cached = JSON.parse(sessionStorage.getItem(key) || "null"); } catch (e) {}
    if (cached && !opts.fresh && Date.now() - cached.at < 15 * 60 * 1000) { cached.d._at = cached.at; return Promise.resolve(cached.d); }
    return getJSON(url).then(function (d) {
      try { sessionStorage.setItem(key, JSON.stringify({ at: Date.now(), d: d })); } catch (e) {}
      d._at = Date.now();  // when this copy was fetched
      return d;
    });
  }

  // ---------- distances ----------
  function distMi(la1, lo1, la2, lo2) {
    var dLa = (la2 - la1) * D2R, dLo = (lo2 - lo1) * D2R;
    var a = Math.sin(dLa / 2) * Math.sin(dLa / 2) + Math.cos(la1 * D2R) * Math.cos(la2 * D2R) * Math.sin(dLo / 2) * Math.sin(dLo / 2);
    return 3958.8 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  }
  function bearing(la1, lo1, la2, lo2) {
    var y = Math.sin((lo2 - lo1) * D2R) * Math.cos(la2 * D2R);
    var x = Math.cos(la1 * D2R) * Math.sin(la2 * D2R) - Math.sin(la1 * D2R) * Math.cos(la2 * D2R) * Math.cos((lo2 - lo1) * D2R);
    return (Math.atan2(y, x) / D2R + 360) % 360;
  }
  function offset(lat, lng, eastFt, northFt) {  // small offsets, flat earth is fine for a few miles
    var m = 0.3048;
    return [lat + northFt * m / 111320, lng + eastFt * m / (111320 * Math.cos(lat * D2R))];
  }

  // ---------- UTM / MGRS (WGS84) ----------
  var A = 6378137, F = 1 / 298.257223563, K0 = 0.9996, E2 = F * (2 - F), EP2 = E2 / (1 - E2);
  var BANDS = "CDEFGHJKLMNPQRSTUVWX", ROWS = "ABCDEFGHJKLMNPQRSTUV", COLS = ["ABCDEFGH", "JKLMNPQR", "STUVWXYZ"];
  function utmZone(lat, lng) {
    var z = Math.floor((lng + 180) / 6) + 1;
    if (lat >= 56 && lat < 64 && lng >= 3 && lng < 12) z = 32;
    if (lat >= 72 && lat < 84) { if (lng >= 0 && lng < 9) z = 31; else if (lng >= 9 && lng < 21) z = 33; else if (lng >= 21 && lng < 33) z = 35; else if (lng >= 33 && lng < 42) z = 37; }
    return z;
  }
  function toUTM(lat, lng, zone) {
    zone = zone || utmZone(lat, lng);
    var phi = lat * D2R, lam0 = ((zone - 1) * 6 - 180 + 3) * D2R, lam = lng * D2R;
    var s = Math.sin(phi), c = Math.cos(phi), t = Math.tan(phi);
    var N = A / Math.sqrt(1 - E2 * s * s), T = t * t, C = EP2 * c * c, Aa = c * (lam - lam0);
    var e4 = E2 * E2, e6 = e4 * E2;
    var M = A * ((1 - E2 / 4 - 3 * e4 / 64 - 5 * e6 / 256) * phi - (3 * E2 / 8 + 3 * e4 / 32 + 45 * e6 / 1024) * Math.sin(2 * phi)
      + (15 * e4 / 256 + 45 * e6 / 1024) * Math.sin(4 * phi) - (35 * e6 / 3072) * Math.sin(6 * phi));
    var x = K0 * N * (Aa + (1 - T + C) * Math.pow(Aa, 3) / 6 + (5 - 18 * T + T * T + 72 * C - 58 * EP2) * Math.pow(Aa, 5) / 120) + 500000;
    var y = K0 * (M + N * t * (Aa * Aa / 2 + (5 - T + 9 * C + 4 * C * C) * Math.pow(Aa, 4) / 24 + (61 - 58 * T + T * T + 600 * C - 330 * EP2) * Math.pow(Aa, 6) / 720));
    if (lat < 0) y += 10000000;
    return { zone: zone, e: x, n: y, south: lat < 0 };
  }
  function fromUTM(zone, e, n, south) {
    var x = e - 500000, y = south ? n - 10000000 : n;
    var e4 = E2 * E2, e6 = e4 * E2, e1 = (1 - Math.sqrt(1 - E2)) / (1 + Math.sqrt(1 - E2));
    var mu = (y / K0) / (A * (1 - E2 / 4 - 3 * e4 / 64 - 5 * e6 / 256));
    var p1 = mu + (3 * e1 / 2 - 27 * Math.pow(e1, 3) / 32) * Math.sin(2 * mu) + (21 * e1 * e1 / 16 - 55 * Math.pow(e1, 4) / 32) * Math.sin(4 * mu)
      + (151 * Math.pow(e1, 3) / 96) * Math.sin(6 * mu) + (1097 * Math.pow(e1, 4) / 512) * Math.sin(8 * mu);
    var s = Math.sin(p1), c = Math.cos(p1), t = Math.tan(p1);
    var N1 = A / Math.sqrt(1 - E2 * s * s), T1 = t * t, C1 = EP2 * c * c, R1 = A * (1 - E2) / Math.pow(1 - E2 * s * s, 1.5), D = x / (N1 * K0);
    var lat = p1 - (N1 * t / R1) * (D * D / 2 - (5 + 3 * T1 + 10 * C1 - 4 * C1 * C1 - 9 * EP2) * Math.pow(D, 4) / 24
      + (61 + 90 * T1 + 298 * C1 + 45 * T1 * T1 - 252 * EP2 - 3 * C1 * C1) * Math.pow(D, 6) / 720);
    var lng = (D - (1 + 2 * T1 + C1) * Math.pow(D, 3) / 6 + (5 - 2 * C1 + 28 * T1 - 3 * C1 * C1 + 8 * EP2 + 24 * T1 * T1) * Math.pow(D, 5) / 120) / c;
    return [lat / D2R, ((zone - 1) * 6 - 180 + 3) + lng / D2R];
  }
  function toMGRS(lat, lng, digits) {
    if (lat < -80 || lat > 84) return "";
    digits = digits || 5;
    var u = toUTM(lat, lng), band = BANDS[Math.min(19, Math.floor((lat + 80) / 8))];
    var col = COLS[(u.zone - 1) % 3][Math.floor(u.e / 100000) - 1];
    var r = Math.floor(u.n / 100000) % 20; if (u.zone % 2 === 0) r = (r + 5) % 20;
    var div = Math.pow(10, 5 - digits);
    var pad = function (v) { var s = String(Math.floor((v % 100000) / div)); while (s.length < digits) s = "0" + s; return s; };
    return u.zone + band + " " + col + ROWS[r] + " " + pad(u.e) + " " + pad(u.n);
  }
  function fromMGRS(str) {
    var s = String(str).toUpperCase().replace(/\s+/g, "");
    var m = s.match(/^(\d{1,2})([C-HJ-NP-X])([A-HJ-NP-Z])([A-HJ-NP-V])(\d*)$/);
    if (!m || m[5].length % 2) return null;
    var zone = +m[1]; if (zone < 1 || zone > 60) return null;
    var band = m[2], digits = m[5].length / 2;
    var ci = COLS[(zone - 1) % 3].indexOf(m[3]); if (ci < 0) return null;
    var ri = ROWS.indexOf(m[4]); if (ri < 0) return null;
    if (zone % 2 === 0) ri = (ri - 5 + 20) % 20;
    var mul = digits ? Math.pow(10, 5 - digits) : 0;
    var e = (ci + 1) * 100000 + (digits ? +m[5].slice(0, digits) * mul : 50000);
    var n = ri * 100000 + (digits ? +m[5].slice(digits) * mul : 50000);
    if (digits) { e += mul / 2; n += mul / 2; }  // center of the square, so it reads back as typed
    var bi = BANDS.indexOf(band), south = bi < 10, bandLat = -80 + bi * 8;
    var cm = (zone - 1) * 6 - 180 + 3;  // lowest northing in the band: central meridian up north, zone edge down south
    var minN = Math.min(toUTM(bandLat, cm, zone).n, toUTM(bandLat, cm + 3, zone).n);
    while (n < minN - 1) n += 2000000;
    var ll = fromUTM(zone, e, n, south);
    return { lat: ll[0], lng: ll[1] };
  }

  function dms(v, pos, neg) {
    var h = v < 0 ? neg : pos; v = Math.abs(v);
    var d = Math.floor(v), mf = (v - d) * 60, m = Math.floor(mf), s = (mf - m) * 60;
    if (s >= 59.95) { s = 0; m += 1; } if (m === 60) { m = 0; d += 1; }
    return d + "°" + (m < 10 ? "0" : "") + m + "'" + (s < 10 ? "0" : "") + s.toFixed(1) + "\"" + h;
  }
  function fmtLL(lat, lng) { return lat.toFixed(5) + ", " + lng.toFixed(5); }
  function fmtDMS(lat, lng) { return dms(lat, "N", "S") + " " + dms(lng, "E", "W"); }

  // Coordinates typed by hand: decimal ("33.45, -112.07"), degrees minutes ("N33 27.0 W112 04.2"),
  // degrees minutes seconds (33°27'00"N 112°04'12"W) or MGRS ("12S VC 12345 67890").
  function parseCoords(q) {
    var s = String(q || "").trim().toUpperCase();
    if (!s) return null;
    var mg = fromMGRS(s);
    if (mg) return { lat: mg.lat, lng: mg.lng, kind: "MGRS" };
    if (/[^0-9NSEW\s.,°º'′"″:+\-]/.test(s.replace(/DEG/g, ""))) return null;
    var tok = s.replace(/DEG/g, " ").match(/[NSEW]|,|[-+]?\d+(?:\.\d+)?/g);
    if (!tok) return null;
    var groups = [], cur = { n: [], h: null }, hasLetters = tok.some(function (t) { return /[NSEW]/.test(t); });
    var prefix = hasLetters && /[NSEW]/.test(tok[0]);
    function close() { if (cur.n.length || cur.h) groups.push(cur); cur = { n: [], h: null }; }
    tok.forEach(function (t) {
      if (t === ",") { close(); return; }
      if (/[NSEW]/.test(t)) {
        if (prefix) { close(); cur.h = t; } else { cur.h = t; close(); }
        return;
      }
      cur.n.push(parseFloat(t));
    });
    close();
    if (!hasLetters && groups.length === 1) {  // no comma, no letters: split numbers evenly
      var ns = groups[0].n, half = ns.length / 2;
      if (ns.length % 2 || ns.length > 6) return null;
      groups = [{ n: ns.slice(0, half), h: null }, { n: ns.slice(half), h: null }];
    }
    if (groups.length !== 2) return null;
    var vals = groups.map(function (g) {
      if (!g.n.length || g.n.length > 3) return null;
      var d = g.n[0], m = g.n[1] || 0, sec = g.n[2] || 0;
      if (m < 0 || m >= 60 || sec < 0 || sec >= 60) return null;
      var v = Math.abs(d) + m / 60 + sec / 3600;
      if (d < 0 || g.h === "S" || g.h === "W") v = -v;
      return { v: v, h: g.h };
    });
    if (!vals[0] || !vals[1]) return null;
    var lat = vals[0], lng = vals[1];
    if (lat.h === "E" || lat.h === "W" || lng.h === "N" || lng.h === "S") { var t = lat; lat = lng; lng = t; }
    if (Math.abs(lat.v) > 90 || Math.abs(lng.v) > 180) return null;
    return { lat: lat.v, lng: lng.v, kind: "coordinates" };
  }

  // Place and address search (Photon, OpenStreetMap data), biased toward the US.
  function geocode(q, near) {
    var url = "https://photon.komoot.io/api/?limit=6&lang=en&q=" + encodeURIComponent(q) +
      (near ? "&lat=" + near.lat.toFixed(2) + "&lon=" + near.lng.toFixed(2) : "&lat=39.5&lon=-98.35");
    return getJSON(url, 2).then(function (r) {
      return (r.features || []).map(function (f) {
        var p = f.properties || {}, c = f.geometry.coordinates;
        var street = [p.housenumber, p.street].filter(Boolean).join(" ");
        var parts = [p.name, street !== p.name ? street : "", p.city || p.town || p.village || p.county, p.state, p.countrycode !== "US" ? p.country : ""].filter(Boolean);
        var seen = {}; parts = parts.filter(function (x) { if (seen[x]) return false; seen[x] = 1; return true; });
        return { name: parts.join(", "), lat: c[1], lng: c[0] };
      });
    });
  }

  // Nearby airport observations (METAR) and forecasts (TAF) through our own relay.
  function airports(lat, lng, fresh) {
    return getJSON("/winds/metar.php?lat=" + lat.toFixed(2) + "&lng=" + lng.toFixed(2) + (fresh ? "&t=" + Date.now() : ""), 2).then(function (r) {
      (r.stations || []).forEach(function (s) { s.mi = distMi(lat, lng, s.lat, s.lon); s.brg = bearing(lat, lng, s.lat, s.lon); });
      (r.stations || []).sort(function (a, b) { return a.mi - b.mi; });
      return r;
    });
  }
  function ceiling(st) {
    var c = (st.clouds || []).filter(function (x) { return /BKN|OVC|OVX/.test(x.cover) && x.base != null; });
    return c.length ? c[0].base : null;
  }
  function obsLine(st, unit) {
    var sp = function (kt) { return unit === "mph" ? Math.round(kt * KT_MPH) + " mph" : Math.round(kt) + " kt"; };
    var w = st.wspd == null ? "wind not reported" : st.wspd === 0 ? "calm" :
      (st.wdir === "VRB" ? "variable at " : "from " + st.wdir + "° at ") + sp(st.wspd) + (st.wgst ? ", gusts " + sp(st.wgst) : "");
    var ce = ceiling(st);
    return w + " · visibility " + (st.visib != null ? st.visib + " mi" : "?") + " · " + (ce != null ? "ceiling " + ce.toLocaleString("en-US") + " ft" : "no ceiling");
  }
  function ago(iso) {
    var m = Math.round((Date.now() - Date.parse(iso)) / 60000);
    return m < 1 ? "just now" : m < 60 ? m + " min ago" : Math.round(m / 60) + " hr ago";
  }

  window.WX = {
    LEVELS: LEVELS, ALTS: ALTS, FT: FT, KT_MPH: KT_MPH, KT_FTS: KT_FTS,
    el: el, fmtAlt: fmtAlt, speedClass: speedClass, cardinal: cardinal, uv: uv, fromUV: fromUV, arrow: arrow,
    rawPoints: rawPoints, profile: profile, hourLabel: hourLabel, timeLabel: timeLabel, dayLabel: dayLabel, mins: mins, localNow: localNow,
    forecast: forecast, getJSON: getJSON, distMi: distMi, bearing: bearing, offset: offset,
    toMGRS: toMGRS, fromMGRS: fromMGRS, toUTM: toUTM, fromUTM: fromUTM, fmtLL: fmtLL, fmtDMS: fmtDMS, parseCoords: parseCoords,
    geocode: geocode, airports: airports, ceiling: ceiling, obsLine: obsLine, ago: ago
  };
})();

</script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
// SkyManuals demo team briefing: copy the team link, and show the forecast winds at TOT (Open-Meteo via windcore.js).
(function () {
  var WX = window.WX, $ = function (id) { return document.getElementById(id); };
  var cp = $("t-copy");
  if (cp) cp.addEventListener("click", function () {
    var i = $("t-link"), t = i.value, done = function () { cp.textContent = "Copied"; setTimeout(function () { cp.textContent = "Copy"; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { i.select(); });
    else { i.select(); document.execCommand("copy"); done(); }
  });
  // The planner on this page: the organizer's changes save to the briefing a moment after they stop.
  var EMB = window.DEMO_EMBED;
  if (EMB && !EMB.ro) {
    var last = EMB.plan || "", timer = null, st = $("t-plansave");
    var show = function (t) { if (st) st.textContent = t; };
    EMB.save = function (plan) {
      if (plan === last) return;
      clearTimeout(timer); show("Saving…");
      timer = setTimeout(function () {
        var body = new URLSearchParams({ a: "plan", b: EMB.b, k: EMB.k, plan: plan, js: "1" });
        fetch("/winds/demo/team/", { method: "POST", body: body, credentials: "same-origin" })
          .then(function (r) { return r.json(); })
          .then(function (j) { if (j.ok) { last = plan; show("Saved to the briefing"); setTimeout(function () { if (st.textContent === "Saved to the briefing") show(""); }, 2500); } else show("Couldn't save the plan. Try again."); })
          .catch(function () { show("Couldn't save: check your connection. Your changes are still on this screen."); });
      }, 800);
    };
    // Remember this briefing on this device, so the stand-alone planner can send a plan to it.
    if (EMB.k) try {
      var list = JSON.parse(localStorage.getItem("sm-briefs") || "[]").filter(function (x) { return x.b !== EMB.b; });
      list.unshift({ b: EMB.b, k: EMB.k, t: EMB.title || "Demo jump" });
      localStorage.setItem("sm-briefs", JSON.stringify(list.slice(0, 8)));
    } catch (e) {}
  }
  // Saved people (signed-in organizers): a picked name fills that row's role, phone and note when they are empty.
  var ppl = $("t-ppl-data");
  if (ppl) {
    var P = JSON.parse(ppl.textContent || "[]");
    document.addEventListener("change", function (e) {
      var m = (e.target.name || "").match(/^contacts\[(\d+)\]\[name\]$/); if (!m) return;
      var hit = P.filter(function (x) { return x.name.toLowerCase() === e.target.value.trim().toLowerCase(); })[0]; if (!hit) return;
      ["role", "phone", "note"].forEach(function (f) { var i = e.target.form.elements["contacts[" + m[1] + "][" + f + "]"]; if (i && (!i.value || f === "role" && i.defaultValue === i.value)) i.value = hit[f] || ""; });
    });
  }
  document.addEventListener("click", function (e) {
    var c = e.target.closest && e.target.closest(".t-chip"); if (!c) return;
    var ta = c.form.elements.jumpers, lines = ta.value.split("\n").filter(function (l) { return l.trim(); });
    if (lines.some(function (l) { return l.replace(/^\s*\d+[.)]\s*/, "").toLowerCase() === c.getAttribute("data-line").toLowerCase(); })) return;
    lines.push((lines.length + 1) + ". " + c.getAttribute("data-line")); ta.value = lines.join("\n"); c.disabled = true;
  });
  var box = $("t-winds");
  if (!box || !WX) return;
  var lat = parseFloat(box.dataset.lat), lng = parseFloat(box.dataset.lng), date = box.dataset.date, tot = box.dataset.tot || "12:00", exit = parseInt(box.dataset.exit, 10) || 5000;
  var msg = box.querySelector("p");
  function say(t) { msg.textContent = t; }
  var days = date ? Math.round((Date.parse(date + "T12:00:00Z") - Date.now()) / 86400000) : 0;
  if (date && days > 15) { say("The forecast reaches about 16 days ahead. Check back closer to the jump."); return; }
  if (date && days < -2) { say("This jump date has passed."); return; }
  WX.forecast(lat, lng, { days: 16, past: 1 }).then(function (d) {
    var when = (date || WX.localNow(d).slice(0, 10)) + "T" + tot;
    var i = (WX.mins(when) - WX.mins(d.hourly.time[0])) / 60;
    if (i < 0 || i > d.hourly.time.length - 1) { say("No forecast for that time yet."); return; }
    var alts = [0, 1000, 3000, 6000, exit].filter(function (a, k, arr) { return arr.indexOf(a) === k; }).sort(function (a, b) { return a - b; });
    var prof = WX.profile(d, i, alts);
    msg.remove();
    var tbl = WX.el("table", "t-wt"), hr = WX.el("tr");
    ["Altitude", "Wind", "From"].forEach(function (h) { hr.appendChild(WX.el("th", null, h)); });
    tbl.appendChild(hr);
    prof.forEach(function (p) {
      var tr = WX.el("tr"); tr.appendChild(WX.el("td", null, WX.fmtAlt(p.alt)));
      var w = WX.el("td", "t-wkt"); w.appendChild(WX.arrow(p.dir, p.kt)); w.appendChild(document.createTextNode(" " + Math.round(p.kt) + " kt"));
      tr.appendChild(w); tr.appendChild(WX.el("td", null, WX.cardinal(p.dir) + " (" + Math.round(p.dir) + "°)")); tbl.appendChild(tr);
    });
    box.appendChild(tbl);
    var g = d.hourly.wind_gusts_10m ? d.hourly.wind_gusts_10m[Math.round(i)] : null;
    box.appendChild(WX.el("p", "meta", "Forecast for " + WX.dayLabel(when) + " " + WX.timeLabel(when) + " local" + (g != null ? ", surface gusts to " + Math.round(g) + " kt" : "") + ". Arrows point the way the wind blows. Open the live plan for the full picture, and check with a WDI on the day."));
  }).catch(function () { say("Couldn't load the forecast just now. Open the live plan or try again in a minute."); });
})();

</script>
<?php if ($planOn) { ?><script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">
// SkyManuals demo jump planner. Shared helpers from windcore.js (window.WX); map by Leaflet (BSD-2-Clause).
// Forecast: Open-Meteo (NOAA GFS/HRRR). Airport weather: NOAA Aviation Weather Center via /winds/metar.php.
// Alerts: National Weather Service. Radar: RainViewer. Imagery: Esri. Place search: Photon (OpenStreetMap).
(function () {
  var WX = window.WX, DZ = window.DZ || [];
  var $ = function (id) { return document.getElementById(id); };
  // On a team briefing the planner is part of the page: the plan comes from the briefing, the organizer's
  // changes save back to it (EMB.save), and the team sees it read-only (EMB.ro).
  var EMB = window.DEMO_EMBED || null, RO = !!(EMB && EMB.ro);
  var el = WX.el, arrow = WX.arrow, speedClass = WX.speedClass, cardinal = WX.cardinal, fmtAlt = WX.fmtAlt, FT = WX.FT, KT_MPH = WX.KT_MPH;
  var S = {
    unit: localStorage.getItem("winds_unit") || "kt", target: null, data: null, wx: null, alerts: null,
    tot: null, outs: [], addingOut: false, addingWdi: false, dataFor: null
  };
  function spd(kt) { return S.unit === "mph" ? Math.round(kt * KT_MPH) : Math.round(kt); }
  function u() { return S.unit; }
  function num(id, def, lo, hi) { var v = parseFloat($(id).value); return isFinite(v) ? Math.max(lo, Math.min(hi, v)) : def; }
  function mi(ft) { return ft >= 2640 ? (ft / 5280).toFixed(ft >= 26400 ? 0 : 1) + " mi" : comma(Math.round(ft / 10) * 10) + " ft"; }
  function comma(n) { return Math.round(n).toLocaleString("en-US"); }
  function track(name, p) { if (typeof gtag === "function") gtag("event", name, p || {}); }

  // ---------- map ----------
  var map = L.map("d-map", { scrollWheelZoom: false }).setView([39.5, -98.35], 4);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" rel="noopener" target="_blank">Leaflet</a>');
  map.on("focus", function () { map.scrollWheelZoom.enable(); });
  map.on("blur", function () { map.scrollWheelZoom.disable(); });
  var esri = "https://server.arcgisonline.com/ArcGIS/rest/services/";
  var bases = {
    "Satellite": L.layerGroup([
      L.tileLayer(esri + "World_Imagery/MapServer/tile/{z}/{y}/{x}", { maxZoom: 19, attribution: "Imagery &copy; Esri, Maxar, Earthstar Geographics" }),
      L.tileLayer(esri + "Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}", { maxZoom: 19 }),
      L.tileLayer(esri + "Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}", { maxZoom: 19 })
    ]),
    "Map": L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> contributors' }),
    "Topo": L.tileLayer(esri + "World_Topo_Map/MapServer/tile/{z}/{y}/{x}", { maxZoom: 19, attribution: "Topo &copy; Esri" })
  };
  bases.Satellite.addTo(map);
  L.control.layers(bases, null, { position: "topleft" }).addTo(map);
  L.control.scale({ imperial: true, metric: false }).addTo(map);

  var gTarget = L.layerGroup().addTo(map), gRings = L.layerGroup(), gDrift = L.layerGroup(), gStations = L.layerGroup(), gOuts = L.layerGroup().addTo(map);
  var radar = null, targetMarker = null;

  // Wind panel on the map: arrows for surface, opening and exit altitude at the time on target.
  var WindCtl = L.Control.extend({
    options: { position: "topright" },
    onAdd: function () { var d = L.DomUtil.create("div", "d-windctl"); L.DomEvent.disableClickPropagation(d); d.id = "d-windctl"; d.textContent = "Winds at TOT"; return d; }
  });
  map.addControl(new WindCtl());

  function pinIcon(cls, label) {
    var d = el("div", "d-pin " + cls); if (label != null) d.appendChild(el("span", null, label));
    return L.divIcon({ html: d, className: "d-pinwrap", iconSize: [26, 26], iconAnchor: [13, 13] });
  }

  map.on("click", function (e) {
    if (RO) return;
    if (S.addingWdi) { setWdiFrom(e.latlng.lat, e.latlng.lng); setWdiMode(false); return; }
    if (S.addingOut) { addOut(e.latlng.lat, e.latlng.lng); setAdding(false); return; }
    var box = el("div", "d-pop");
    var b1 = el("button", "wbtn", "Set target here"); b1.type = "button";
    var b2 = el("button", "wbtn wbtn2", "Add landing out here"); b2.type = "button";
    b1.addEventListener("click", function () { map.closePopup(); setTarget(e.latlng.lat, e.latlng.lng, null, false); });
    b2.addEventListener("click", function () { map.closePopup(); addOut(e.latlng.lat, e.latlng.lng); });
    box.appendChild(el("div", "meta", WX.toMGRS(e.latlng.lat, e.latlng.lng)));
    box.appendChild(b1); box.appendChild(b2);
    if (!S.target) box.removeChild(b2);
    L.popup().setLatLng(e.latlng).setContent(box).openOn(map);
  });

  // ---------- target ----------
  function nearestDZ(la, lo) {
    var best = null, bd = 1e9;
    DZ.forEach(function (dz) { var m = WX.distMi(la, lo, dz.lat, dz.lng); if (m < bd) { bd = m; best = dz; } });
    return best ? { dz: best, mi: bd } : null;
  }
  function setTarget(lat, lng, name, fly) {
    var moved = !S.target || WX.distMi(S.target.lat, S.target.lng, lat, lng) > 0.5;
    S.target = { lat: lat, lng: lng, name: name || "" };
    $("d-q").value = ""; $("d-qres").textContent = "";
    if (!targetMarker) {
      targetMarker = L.marker([lat, lng], { draggable: !RO, icon: pinIcon("d-tgt", "") , zIndexOffset: 1000, title: "Target (drag to move)" }).addTo(gTarget);
      targetMarker.on("dragend", function () { var p = targetMarker.getLatLng(); setTarget(p.lat, p.lng, null, false); });
    } else targetMarker.setLatLng([lat, lng]);
    if (fly !== false) map.setView([lat, lng], Math.max(map.getZoom(), 15));
    renderTarget(); drawRings(); renderOuts(); saveURL();
    if (moved || !S.data) loadWeather(); else { drawDrift(); renderAll(); }
  }

  function renderTarget() {
    var t = S.target, box = $("d-target"); box.textContent = "";
    if (!t) return;
    box.classList.remove("hidden");
    box.appendChild(el("h2", null, t.name || "Target"));
    var dl = el("dl", "d-coords");
    function row(k, v) { dl.appendChild(el("dt", null, k)); dl.appendChild(el("dd", null, v)); }
    row("Lat/long", WX.fmtLL(t.lat, t.lng));
    row("DMS", WX.fmtDMS(t.lat, t.lng));
    row("MGRS", WX.toMGRS(t.lat, t.lng));
    if (S.data && S.dataFor === key(t)) row("Elevation", comma(S.data.elevation * FT) + " ft MSL (model terrain)");
    var n = nearestDZ(t.lat, t.lng);
    if (n && n.mi < 60) row("Nearest dropzone", n.dz.name + " (" + Math.round(n.mi * 10) / 10 + " mi " + cardinal(WX.bearing(t.lat, t.lng, n.dz.lat, n.dz.lng)) + ")");
    box.appendChild(dl);
    var a = el("a", null, "Directions to the target"); a.href = "https://www.google.com/maps/dir/?api=1&destination=" + t.lat.toFixed(6) + "," + t.lng.toFixed(6); a.target = "_blank"; a.rel = "noopener";
    var p = el("p", "meta"); p.appendChild(a); box.appendChild(p);
  }
  function key(t) { return t.lat.toFixed(3) + "," + t.lng.toFixed(3); }

  function drawRings() {
    gRings.clearLayers();
    if (!S.target) return;
    [[0.25, "¼ mi"], [0.5, "½ mi"], [1, "1 mi"], [2, "2 mi"]].forEach(function (r) {
      var c = L.circle([S.target.lat, S.target.lng], { radius: r[0] * 1609.34, color: "#ffffff", weight: 1.5, dashArray: "4 6", fill: false, interactive: false }).addTo(gRings);
      var top = WX.offset(S.target.lat, S.target.lng, 0, r[0] * 5280);
      L.marker(top, { icon: L.divIcon({ html: el("span", "d-ringlbl", r[1]), className: "d-ringwrap", iconSize: [40, 14], iconAnchor: [20, 7] }), interactive: false }).addTo(gRings);
    });
  }

  // ---------- landing outs ----------
  function addOut(lat, lng, name) {
    S.outs.push({ lat: lat, lng: lng, name: name || "Out " + (S.outs.length + 1) });
    renderOuts(); saveURL(); track("demo_out");
  }
  function setAdding(on) {
    S.addingOut = on; if (on && S.addingWdi) setWdiMode(false);
    $("d-addout").classList.toggle("on", on);
    $("d-addout").textContent = on ? "Tap the map to place the out (or tap here to cancel)" : "Add a landing out";
    $("d-map").classList.toggle("d-adding", on);
  }
  function renderOuts() {
    gOuts.clearLayers();
    var box = $("d-outs"); box.textContent = "";
    if (!S.outs.length && RO) { box.appendChild(el("p", "meta", "No outs marked.")); return; }
    if (!S.outs.length) { box.appendChild(el("p", "meta", "No outs marked yet. Tap \"Add a landing out\", then tap the map, or tap the map and choose \"Add landing out here\". Drag an out to move it.")); return; }
    var ol = el("ol", "d-outlist");
    S.outs.forEach(function (o, i) {
      var m = L.marker([o.lat, o.lng], { draggable: !RO, icon: pinIcon("d-out", String(i + 1)), title: o.name }).addTo(gOuts);
      m.on("dragend", function () { var p = m.getLatLng(); o.lat = p.lat; o.lng = p.lng; renderOuts(); saveURL(); });
      m.bindTooltip(el("span", null, o.name), { direction: "top", offset: [0, -12] });  // a node, never a string: Leaflet renders strings as HTML
      var li = el("li");
      if (RO) { var li0 = el("li"); li0.appendChild(el("b", null, o.name)); if (S.target) { var d0 = WX.distMi(S.target.lat, S.target.lng, o.lat, o.lng), b0 = WX.bearing(S.target.lat, S.target.lng, o.lat, o.lng); li0.appendChild(el("span", "d-outinfo", " " + mi(d0 * 5280) + " " + cardinal(b0) + " (" + Math.round(b0) + "°) of target · " + WX.toMGRS(o.lat, o.lng))); } ol.appendChild(li0); return; }
      var nm = el("input", "d-outname"); nm.type = "text"; nm.value = o.name; nm.maxLength = 40; nm.setAttribute("aria-label", "Name of out " + (i + 1));
      nm.addEventListener("change", function () { o.name = nm.value.trim() || "Out " + (i + 1); renderOuts(); saveURL(); });
      li.appendChild(nm);
      if (S.target) {
        var d = WX.distMi(S.target.lat, S.target.lng, o.lat, o.lng), b = WX.bearing(S.target.lat, S.target.lng, o.lat, o.lng);
        li.appendChild(el("span", "d-outinfo", " " + mi(d * 5280) + " " + cardinal(b) + " (" + Math.round(b) + "°) of target · " + WX.toMGRS(o.lat, o.lng)));
      }
      var rm = el("button", "wlink", "Remove"); rm.type = "button";
      rm.addEventListener("click", function () { S.outs.splice(i, 1); renderOuts(); saveURL(); });
      li.appendChild(document.createTextNode(" ")); li.appendChild(rm);
      ol.appendChild(li);
    });
    box.appendChild(ol);
  }

  // ---------- weather ----------
  // fresh: a refresh of the same landing area. It skips the saved copy, keeps the plan on screen while it loads,
  // and only swaps in the new data once it arrives.
  var loadedAt = 0;
  function loadWeather(fresh) {
    var t = S.target, k = key(t); fresh = fresh === true && S.data && S.dataFor === k;
    if (!fresh) { S.data = null; S.wx = "loading"; S.alerts = "loading"; S.dataFor = null; $("d-out").classList.add("hidden"); }
    $("d-status").textContent = fresh ? "Refreshing the weather…" : "Loading the forecast…";
    setRefreshing(true);
    WX.forecast(t.lat, t.lng, { days: 7, past: 1, fresh: fresh, extra: ["cloud_cover_low", "cloud_cover", "precipitation_probability", "visibility", "cape"] }).then(function (d) {
      if (key(S.target) !== k) return;
      S.data = d; S.dataFor = k; $("d-status").textContent = ""; loadedAt = d._at || Date.now(); showUpdated();
      if (fresh) setTimeout(function () { toast("Refreshed with the latest weather"); }, 0);
      if (!S.tot) S.tot = defaultTOT(d);
      setTOTInputs();
      renderTarget(); renderAll();
      track("demo_view");
    }).catch(function () {
      if (key(S.target) !== k) return;
      setRefreshing(false);
      var st = $("d-status"); st.textContent = fresh ? "Couldn't refresh the weather right now, so the plan still shows the earlier data. " : "Couldn't load the forecast right now. ";
      var b = el("button", "wretry", "Try again"); b.type = "button"; b.addEventListener("click", function () { loadWeather(true); }); st.appendChild(b);
    });
    WX.airports(t.lat, t.lng, fresh).then(function (r) { if (key(S.target) === k) { S.wx = r; renderStations(); } })
      .catch(function () { if (key(S.target) === k) { S.wx = null; renderStations(); } });
    WX.getJSON("https://api.weather.gov/alerts/active?point=" + t.lat.toFixed(4) + "," + t.lng.toFixed(4), 2)
      .then(function (r) { if (key(S.target) === k) { S.alerts = r.features || []; renderAlerts(); } })
      .catch(function () { if (key(S.target) === k) { S.alerts = null; renderAlerts(); } });
    renderStations(); renderAlerts();
  }
  function setRefreshing(on) { ["d-refresh", "d-refresh2"].forEach(function (id) { $(id).disabled = on; }); }
  function showUpdated() {
    setRefreshing(false);
    if (!loadedAt) { $("d-updated").textContent = ""; return; }
    var m = Math.floor((Date.now() - loadedAt) / 60000);
    $("d-updated").textContent = "Weather updated " + (m < 1 ? "just now" : m === 1 ? "1 min ago" : m + " min ago") + ".";
  }
  // Keep the data current: refresh when the page comes back into view after 10 minutes or more (phones keep a
  // page in memory for hours), and every 15 minutes while it stays open.
  function refreshIfOld(mins) { if (S.target && S.data && loadedAt && Date.now() - loadedAt >= mins * 60000) loadWeather(true); }
  document.addEventListener("visibilitychange", function () { if (!document.hidden) { showUpdated(); refreshIfOld(10); } });
  window.addEventListener("pageshow", function (e) { if (e.persisted) { showUpdated(); refreshIfOld(10); } });
  setInterval(function () { if (!document.hidden) { showUpdated(); refreshIfOld(15); } }, 60000);

  function defaultTOT(d) {  // next whole hour, local time at the target
    var n = WX.localNow(d), t = new Date(Date.UTC(+n.slice(0, 4), +n.slice(5, 7) - 1, +n.slice(8, 10), +n.slice(11, 13) + 1));
    return t.toISOString().slice(0, 13) + ":00";
  }
  function setTOTInputs() {
    if (!S.tot) return;
    $("d-date").value = S.tot.slice(0, 10); $("d-time").value = S.tot.slice(11, 16);
    if (S.data) $("d-tz").textContent = "local time (" + S.data.timezone_abbreviation + ")";
  }
  function totIndex() {
    var h = S.data.hourly.time;
    return (WX.mins(S.tot) - WX.mins(h[0])) / 60;
  }

  // ---------- WDI (wind drift indicator) ----------
  var CARD = { N: 0, NNE: 22.5, NE: 45, ENE: 67.5, E: 90, ESE: 112.5, SE: 135, SSE: 157.5, S: 180, SSW: 202.5, SW: 225, WSW: 247.5, W: 270, WNW: 292.5, NW: 315, NNW: 337.5 };
  // The WDI's average wind: drift over time in the air at canopy descent rate, as "N kt from DIR".
  function wdiWind(w) {
    var t = w.alt / (num("d-vc", 1000, 300, 3000) / 60), kt = w.obs.ft / t / WX.KT_FTS;
    return kt < 0.5 ? "calm" : (kt < 10 ? Math.round(kt * 10) / 10 : Math.round(kt)) + " kt from " + cardinal((w.obs.b + 180) % 360);
  }
  function parseDir(t) {
    t = String(t || "").trim().toUpperCase().replace(/DEGREES?|DEG|°|TRUE/g, "").trim();
    var words = { NORTH: "N", SOUTH: "S", EAST: "E", WEST: "W" };
    t = t.replace(/NORTH|SOUTH|EAST|WEST/g, function (w) { return words[w]; }).replace(/[\s-]/g, "");
    if (/^\d{1,3}(\.\d+)?$/.test(t)) { var v = parseFloat(t); return v >= 0 && v <= 360 ? v % 360 : null; }
    return CARD.hasOwnProperty(t) ? CARD[t] : null;
  }
  // Where the WDI landed, as feet east and north of the target (null if not entered).
  function wdiObs() {
    var dist = parseFloat($("d-wdist").value), b = parseDir($("d-wdir").value);
    if (!isFinite(dist) || dist < 0 || b == null) return null;
    var ft = $("d-wunit").value === "m" ? dist / 0.3048 : dist;
    return { ft: ft, b: b, e: ft * Math.sin(b * Math.PI / 180), n: ft * Math.cos(b * Math.PI / 180) };
  }
  function fmtDist(ft) { return $("d-wunit").value === "m" ? comma(Math.round(ft * 0.3048 / 10) * 10) + " m" : comma(Math.round(ft / 10) * 10) + " ft"; }

  // Drift: integrate the wind through freefall (exit to opening) and canopy flight (opening to ground).
  // With a WDI entered, the winds below its release altitude are shifted so the model's WDI lands where
  // the real one did; the opening point, drop point and final setup then use those corrected winds.
  function drift() {
    var ti = totIndex(), exitAlt = num("d-exit", 5000, 1000, 18000), openAlt = num("d-open", 3000, 1000, 15000);
    if (openAlt >= exitAlt) openAlt = Math.max(1000, exitAlt - 500);
    var vf = num("d-vf", 120, 60, 250) * 1.46667, vc = num("d-vc", 1000, 300, 3000) / 60;
    var fs = num("d-fs", 20, 5, 60) * 1.46667, fa = num("d-fa", 150, 50, 2000);
    var obs = wdiObs(), wAlt = obs ? Math.min(exitAlt, num("d-walt", openAlt, 300, 15000)) : 0;
    var set = {}, alts = [];
    for (var a = 0; a <= exitAlt; a += 250) set[a] = 1;
    [exitAlt, openAlt, fa, wAlt].forEach(function (x) { if (x > 0 && x <= exitAlt) set[x] = 1; });
    Object.keys(set).forEach(function (k) { alts.push(+k); }); alts.sort(function (x, y) { return x - y; });
    var prof = WX.profile(S.data, ti, alts);
    if (!prof.length || prof[prof.length - 1].alt < exitAlt) return null;
    // The model's own WDI: same descent rate as a canopy, from the release altitude down.
    var we = 0, wn = 0, segs = [];
    for (var i = 1; i < prof.length; i++) {
      var lo = prof[i - 1], hi = prof[i];
      segs.push({ mid: (lo.alt + hi.alt) / 2, dz: hi.alt - lo.alt, ue: (lo.u + hi.u) / 2 * WX.KT_FTS, vn: (lo.v + hi.v) / 2 * WX.KT_FTS });
    }
    segs.forEach(function (g) { if (g.mid < wAlt) { var dt = g.dz / vc; we += g.ue * dt; wn += g.vn * dt; } });
    var use = !!obs && $("d-wuse").checked && wAlt > 0, dU = 0, dV = 0;
    // The WDI is a live read of the wind: its drift divided by its time in the air is the real average wind
    // below the release altitude. Use that wind for every layer it fell through (canopy flight and final).
    if (use) { var tw = wAlt / vc; dU = obs.e / tw; dV = obs.n / tw; }
    function wind(g) { return use && g.mid < wAlt ? [dU, dV] : [g.ue, g.vn]; }
    var fe = 0, fn = 0, ce = 0, cn = 0, tf = 0, tc = 0, me = 0, mn = 0, mz = 0;
    segs.forEach(function (g) {
      var w = wind(g);
      if (g.mid > openAlt) { var dt = g.dz / vf; fe += w[0] * dt; fn += w[1] * dt; tf += dt; }
      else { var dt2 = g.dz / vc; ce += w[0] * dt2; cn += w[1] * dt2; tc += dt2; }
      if (g.mid < fa) { me += w[0] * g.dz; mn += w[1] * g.dz; mz += g.dz; }
    });
    var t = S.target, open = WX.offset(t.lat, t.lng, -ce, -cn), exit = WX.offset(open[0], open[1], -fe, -fn);
    // Setup for final: fly straight into the low wind for the time it takes to descend from the final turn altitude.
    me /= mz || 1; mn /= mz || 1;
    // Final heading: into the wind. With a WDI below the final turn, into the WDI's wind even when it is light.
    var ws = Math.sqrt(me * me + mn * mn), wdiFinal = use && fa <= wAlt && obs.ft > 0;
    var hd = wdiFinal ? Math.atan2(-obs.e, -obs.n) : ws > 0.5 ? Math.atan2(-me, -mn) : (prof[0].dir) * Math.PI / 180;
    var ge = fs * Math.sin(hd) + me, gn = fs * Math.cos(hd) + mn, tF = fa / vc;
    var head = -(me * Math.sin(hd) + mn * Math.cos(hd));  // headwind component on final, ft/s
    // The path from the setup point to the target, in feet east/north of the target. Straight in: one leg into
    // the wind. 90 degree turn: fly base across the wind, turn 90 degrees onto final, then a short final into the
    // wind. Roughly a third of the canopy's air distance goes into the turn's radius.
    var ftype = $("d-ftype").value, D = fs * tF, f = [Math.sin(hd), Math.cos(hd)], lft = [-Math.cos(hd), Math.sin(hd)];
    var r90 = ftype === "straight" ? 0 : 0.35 * D, Lf = D - Math.PI / 2 * r90, sgn = ftype === "right" ? -1 : 1;
    var b = [-sgn * lft[0], -sgn * lft[1]];  // base heading: from the setup side across toward the final line
    var air = [], N = 12;
    for (var k = 0; k <= N && r90 > 0; k++) { var th = Math.PI / 2 * k / N; air.push([b[0] * r90 * Math.sin(th) + f[0] * r90 * (1 - Math.cos(th)), b[1] * r90 * Math.sin(th) + f[1] * r90 * (1 - Math.cos(th)), r90 * th]); }
    if (!air.length) air.push([0, 0, 0]);
    var last = air[air.length - 1];
    air.push([last[0] + f[0] * Lf, last[1] + f[1] * Lf, last[2] + Lf]);
    var endA = air[air.length - 1], fE = -endA[0] - me * tF, fN = -endA[1] - mn * tF;  // setup point, ft from target
    var path = air.map(function (q) { var tt = q[2] / fs; return WX.offset(t.lat, t.lng, fE + q[0] + me * tt, fN + q[1] + mn * tt); });
    var setup = path[0], back = -(fE * f[0] + fN * f[1]), off = Math.abs(fE * lft[0] + fN * lft[1]);
    return {
      exitAlt: exitAlt, openAlt: openAlt, canopy: [ce, cn], ff: [fe, fn], open: open, exit: exit, tf: tf, tc: tc, exitW: prof[prof.length - 1],
      wdi: obs ? { obs: obs, model: [we, wn], alt: wAlt, used: use } : null,
      final: { pt: setup, alt: fa, hdg: (hd * 180 / Math.PI + 360) % 360, gs: fs - head, dist: (fs - head) * tF, head: head, fs: fs, t: tF, wkt: ws / WX.KT_FTS, wdi: wdiFinal,
        type: ftype, path: path, e: fE, n: fN, back: back, off: off, bhdg: (Math.atan2(b[0], b[1]) * 180 / Math.PI + 360) % 360, lf: Lf }
    };
  }
  function vecTxt(e, n) { var d = Math.sqrt(e * e + n * n), b = (Math.atan2(e, n) * 180 / Math.PI + 360) % 360; return { d: d, b: b }; }

  // Labels go on different sides of their pins, so they do not pile up when the points are close together.
  var LOFF = { left: [-12, 0], right: [12, 0], top: [0, -14], bottom: [0, 14] };
  function lbl(m, text, dir) { dir = dir || "right"; return m.bindTooltip(text, { permanent: true, direction: dir, offset: LOFF[dir], className: "d-lbl" }); }
  var wdiMarker = null;
  function drawDrift() {
    gDrift.clearLayers(); wdiMarker = null;
    if (!S.data || !S.target) return;
    var r = drift(); if (!r) return;
    var t = [S.target.lat, S.target.lng];
    if (r.wdi) {
      var o = r.wdi.obs, me = r.wdi.model, land = WX.offset(t[0], t[1], o.e, o.n), mland = WX.offset(t[0], t[1], me[0], me[1]);
      L.polyline([t, mland], { color: "#b388ff", weight: 2, dashArray: "3 6" }).addTo(gDrift);
      L.circleMarker(mland, { radius: 7, color: "#b388ff", weight: 2, fill: false }).bindTooltip("Where the forecast says the WDI should land", { direction: "top" }).addTo(gDrift);
      L.polyline([t, land], { color: "#7c4dff", weight: 3 }).addTo(gDrift);
      wdiMarker = L.marker(land, { icon: pinIcon("d-wdipin", "W"), draggable: true }).addTo(gDrift);
      lbl(wdiMarker, "WDI landed", "top");
      wdiMarker.on("dragend", function (e) { var p = e.target.getLatLng(); setWdiFrom(p.lat, p.lng); });
    }
    if (!$("d-driftchk").checked) return;
    L.polyline([r.exit, r.open], { color: "#ff9f1c", weight: 3, dashArray: "6 6" }).addTo(gDrift);
    L.polyline([r.open, t], { color: "#ff9f1c", weight: 3 }).addTo(gDrift);
    lbl(L.marker(r.exit, { icon: pinIcon("d-exitpin", "X") }).addTo(gDrift), "Drop point (" + comma(r.exitAlt) + " ft)", Math.sin(r.final.hdg * Math.PI / 180) >= 0 ? "right" : "left");  // on the upwind side, clear of the final
    lbl(L.marker(r.open, { icon: pinIcon("d-openpin", "O") }).addTo(gDrift), "Opening (" + comma(r.openAlt) + " ft)", "bottom");
    var f = r.final;
    if (f.type !== "straight") {
      var bb = f.bhdg * Math.PI / 180;  // short dashed base leg leading into the setup point
      L.polyline([WX.offset(f.pt[0], f.pt[1], -Math.sin(bb) * 250, -Math.cos(bb) * 250), f.pt], { color: "#00b4d8", weight: 3, dashArray: "5 6" }).addTo(gDrift);
    }
    L.polyline(f.path, { color: "#00b4d8", weight: 4 }).addTo(gDrift);
    lbl(L.marker(f.pt, { icon: pinIcon("d-finpin", "F") }).addTo(gDrift), "Setup for final (" + comma(f.alt) + " ft)");
  }

  function renderWindCtl(prof, r) {
    var box = $("d-windctl"); if (!box) return; box.textContent = "";
    box.appendChild(el("b", null, "Winds at TOT"));
    var want = [0, 1000, 3000];
    if (r) { want.push(r.openAlt); want.push(r.exitAlt); }
    var seen = {};
    want.sort(function (a, b) { return b - a; }).forEach(function (a) {
      if (seen[a]) return; seen[a] = 1;
      var p = WX.profile(S.data, totIndex(), [a])[0]; if (!p) return;
      var row = el("div", "d-wrow"); row.appendChild(arrow(p.dir, p.kt));
      row.appendChild(el("span", null, (a === 0 ? "Sfc" : (a / 1000) + "k") + " " + spd(p.kt) + " " + u()));
      box.appendChild(row);
    });
  }

  // Does the WDI confirm the forecast? Compare it with where the forecast says it should have landed.
  function wdiResult(r) {
    var w = r.wdi, o = w.obs, m = vecTxt(w.model[0], w.model[1]);
    var dErr = Math.sqrt(Math.pow(o.e - w.model[0], 2) + Math.pow(o.n - w.model[1], 2));
    var turn = ((o.b - m.b + 540) % 360) - 180, ratio = m.d > 1 ? o.ft / m.d : Infinity;
    var ok = dErr <= Math.max(330, 0.25 * Math.max(o.ft, m.d)) && (Math.abs(turn) <= 20 || Math.max(o.ft, m.d) < 330);
    var box = el("div", "d-wdires " + (ok ? "ok" : "fix"));
    box.appendChild(el("h3", null, ok ? "WDI confirms the forecast" : "WDI differs from the forecast"));
    box.appendChild(el("p", null, "Thrown at " + comma(w.alt) + " ft. It landed " + fmtDist(o.ft) + " toward " + Math.round(o.b) + "° (" + cardinal(o.b) + "). The forecast says " + fmtDist(m.d) + " toward " + Math.round(m.b) + "° (" + cardinal(m.b) + ")."));
    if (!ok) {
      var bits = [];
      if (isFinite(ratio) && Math.abs(ratio - 1) >= 0.15) bits.push(ratio > 1 ? Math.round((ratio - 1) * 100) + "% farther" : Math.round((1 - ratio) * 100) + "% shorter");
      if (Math.abs(turn) >= 135) bits.push("in nearly the opposite direction");
      else if (Math.abs(turn) >= 10) bits.push(Math.abs(Math.round(turn)) + "° to the " + (turn > 0 ? "right" : "left"));
      box.appendChild(el("p", null, "The real winds below " + comma(w.alt) + " ft are carrying it " + (bits.join(" and ") || "differently") + " compared with the forecast. " +
        (w.used ? "The plan now uses the WDI's wind below " + comma(w.alt) + " ft: about " + wdiWind(w) + ". The opening point, drop point and setup for final all use it." : "Tick \"Correct the plan with it\" to use the WDI's wind for the opening point, drop point and setup for final.")));
    } else box.appendChild(el("p", null, w.used ? "The plan uses the WDI's wind (about " + wdiWind(w) + "), which barely changes it." : "The forecast plan stands."));
    if (Math.abs(w.alt - r.openAlt) < 1) box.appendChild(el("p", "meta", "Classic WDI spot: open the same distance upwind of the target as the WDI drifted, about " + fmtDist(o.ft) + " toward " + cardinal((o.b + 180) % 360) + "."));
    return box;
  }
  function renderWdiBox(r) {
    var box = $("d-wres"); if (!box) return; box.textContent = "";
    if (r && r.wdi) box.appendChild(wdiResult(r));
    else if ($("d-wdist").value || $("d-wdir").value) box.appendChild(el("p", "meta", "Enter the distance and a direction such as E, ENE or 87 (degrees true the WDI drifted toward)."));
  }
  function setWdiFrom(lat, lng) {
    var t = S.target; if (!t) return;
    var ft = WX.distMi(t.lat, t.lng, lat, lng) * 5280, b = WX.bearing(t.lat, t.lng, lat, lng);
    $("d-wdist").value = $("d-wunit").value === "m" ? Math.round(ft * 0.3048 / 5) * 5 : Math.round(ft / 10) * 10;
    $("d-wdir").value = Math.round(b);
    saveURL(); renderAll();
  }
  function setWdiMode(on) {
    S.addingWdi = on; if (on) setAdding(false);
    $("d-wpin").classList.toggle("on", on);
    $("d-wpin").textContent = on ? "Tap the map where the WDI landed" : "Mark where it landed on the map";
    $("d-map").classList.toggle("d-adding", on || S.addingOut);
  }

  function renderAll() {
    if (!S.data || !S.target || S.dataFor !== key(S.target)) return;
    var h = S.data.hourly, ti = totIndex(), n = h.time.length;
    if (ti < 0 || ti > n - 1) {
      $("d-status").textContent = "The time on target is outside the forecast window (from yesterday up to about 7 days ahead). Pick a time inside it.";
      $("d-out").classList.add("hidden"); gDrift.clearLayers(); return;
    }
    $("d-status").textContent = "";
    var prof = WX.profile(S.data, ti), r = drift();
    renderSummary(prof, r, ti); renderWdiBox(r); renderLadder(prof); renderGrid(ti); renderWindCtl(prof, r); drawDrift(); renderStations();
    $("d-out").classList.remove("hidden");
  }

  function at(arr, ti) {  // value of an hourly series at a fractional index
    var i0 = Math.floor(ti), f = ti - i0, a = arr[i0], b = arr[Math.min(arr.length - 1, i0 + 1)];
    if (a == null) return b; if (b == null || f < 1e-6) return a;
    return a + f * (b - a);
  }

  function renderSummary(prof, r, ti) {
    var d = S.data, h = d.hourly, box = $("d-summary"); box.textContent = "";
    box.appendChild(el("h2", null, "At time on target: " + WX.dayLabel(S.tot) + ", " + WX.timeLabel(S.tot) + " " + d.timezone_abbreviation));
    var facts = el("ul", "wfacts");
    function fact(k, v) { var li = el("li"); li.appendChild(el("span", null, k)); li.appendChild(el("b", null, v)); facts.appendChild(li); }
    var sfc = prof[0], g = at(h.wind_gusts_10m, ti);
    fact("Surface wind", "from " + Math.round(sfc.dir) + "° " + cardinal(sfc.dir) + " at " + spd(sfc.kt) + " " + u() + (g != null ? ", gusts " + spd(g) : ""));
    if (r) {
      fact("Exit altitude wind (" + comma(r.exitAlt) + " ft)", "from " + Math.round(r.exitW.dir) + "° at " + spd(r.exitW.kt) + " " + u());
      fact("Jump run into the wind", "heading about " + (Math.round(r.exitW.dir / 5) * 5 % 360) + "° true (your pilot converts to magnetic)");
    }
    var cl = at(h.cloud_cover_low || [], ti), pp = at(h.precipitation_probability || [], ti), vis = at(h.visibility || [], ti), cape = at(h.cape || [], ti);
    if (cl != null) fact("Low clouds", Math.round(cl) + "% cover");
    if (pp != null) fact("Chance of rain", Math.round(pp) + "%");
    if (vis != null) fact("Visibility", (vis / 1609.34 >= 10 ? "10+ " : (vis / 1609.34).toFixed(1) + " ") + "mi");
    var fz = at(h.freezing_level_height, ti);
    if (fz != null) { var fza = (fz - d.elevation) * FT; fact("Freezing level", fza <= 200 ? "at the surface" : comma(Math.round(fza / 100) * 100) + " ft AGL"); }
    box.appendChild(facts);
    if (r) {
      var c = vecTxt(r.canopy[0], r.canopy[1]), f = vecTxt(r.ff[0], r.ff[1]);
      var oT = vecTxt(-r.canopy[0], -r.canopy[1]), eT = vecTxt(-r.canopy[0] - r.ff[0], -r.canopy[1] - r.ff[1]);
      var dbox = el("div", "d-driftbox");
      dbox.appendChild(el("h3", null, "Drift estimate (no steering)"));
      var ul = el("ul");
      ul.appendChild(el("li", null, "Under canopy from " + comma(r.openAlt) + " ft: drifts " + mi(c.d) + " toward " + cardinal(c.b) + " in about " + Math.round(r.tc / 60 * 10) / 10 + " min."));
      ul.appendChild(el("li", null, "Freefall from " + comma(r.exitAlt) + " ft: drifts " + mi(f.d) + " toward " + cardinal(f.b) + " in about " + Math.round(r.tf) + " s."));
      ul.appendChild(el("li", null, "So with no canopy input, open about " + mi(oT.d) + " " + cardinal(oT.b) + " of the target. Drop point (exit): about " + mi(eT.d) + " " + cardinal(eT.b) + " of it (" + WX.toMGRS(r.exit[0], r.exit[1], 4) + ")."));
      var fi = r.final;
      if (fi.gs <= 0) ul.appendChild(el("li", "d-warnli", "Setup for final: the wind below " + comma(fi.alt) + " ft is stronger than your canopy's forward speed, so you would back up on final. Plan to land well upwind of the target, or reconsider the jump."));
      else {
        var hm = Math.round(Math.abs(fi.head) / 1.46667);
        var fv = vecTxt(fi.e, fi.n), r5 = function (x) { return Math.round(x / 5) * 5 % 360; };
        ul.appendChild(el("li", null, fi.type === "straight"
          ? "Setup for final (straight in): at " + comma(fi.alt) + " ft be about " + mi(fv.d) + " " + cardinal(fv.b) + " of the target, heading about " + r5(fi.hdg) + "° true into the wind" + (fi.wdi ? " as the WDI read it" : "") + "."
          : "Setup for final (90° " + fi.type + " turn): at " + comma(fi.alt) + " ft be about " + mi(fv.d) + " " + cardinal(fv.b) + " of the target (" + mi(Math.max(0, fi.back)) + " downwind and " + mi(fi.off) + " off to the " + fi.type + " of the final line), flying base heading about " + r5(fi.bhdg) + "°. Turn 90° " + fi.type + " onto final, heading about " + r5(fi.hdg) + "° true into the wind" + (fi.wdi ? " as the WDI read it" : "") + ", with about " + mi(Math.max(0, fi.lf)) + " of final to the target."));
        ul.appendChild(el("li", null, "On final: ground speed about " + Math.round(fi.gs / 1.46667) + " mph" + (hm < 1 ? " in near calm winds" : fi.head >= 0 ? " against a " + hm + " mph headwind" : " with a " + hm + " mph tailwind") + ", for about " + Math.round(fi.t) + " s."));
      }
      dbox.appendChild(ul);
      if (r.wdi) dbox.appendChild(wdiResult(r));
      dbox.appendChild(el("p", "meta", "This is a wind drift estimate like a WDI throw, worked from the forecast" + (r.wdi && r.wdi.used ? " and corrected with your WDI" : "") + ", assuming " + num("d-vf", 120, 60, 250) + " mph in freefall and " + comma(num("d-vc", 1000, 300, 3000)) + " ft/min under canopy with no forward drive (and " + num("d-fs", 20, 5, 60) + " mph forward speed on final). It ignores the aircraft's forward throw and your canopy's own speed. Your jumpmaster, pilot and a real WDI or streamer on the day decide the spot."));
      box.appendChild(dbox);
    }
    var flags = el("div", "wflags");
    if (Math.max(sfc.kt, g || 0) * KT_MPH > 14) flags.appendChild(el("p", "wflag", "Surface winds or gusts over 14 mph at TOT. The S&TA or Examiner advising your demo may set wind limits for it (SIM 6-1 B), so check with them."));
    if (cape != null && cape >= 1000) flags.appendChild(el("p", "wflag", "The atmosphere is unstable at TOT (CAPE " + Math.round(cape) + " J/kg), so thunderstorms are possible. Watch the radar and the alerts below; storms bring sudden gust fronts well ahead of the rain."));
    if (pp != null && pp >= 40) flags.appendChild(el("p", "wflag", "Rain is likely around TOT (" + Math.round(pp) + "%)."));
    if (cl != null && cl >= 60) flags.appendChild(el("p", "wflag", "Low clouds may cover most of the sky at TOT (" + Math.round(cl) + "%). Check the airport ceilings and the TAF below against your exit altitude and cloud clearance requirements."));
    var low = prof.filter(function (p) { return p.alt <= 3000; });
    if (low.length > 1) {
      var lo = low[0], hi = low[low.length - 1], diff = Math.abs(((hi.dir - lo.dir + 540) % 360) - 180);
      if (diff >= 90 && hi.kt >= 10) flags.appendChild(el("p", "wflag", "The wind direction turns about " + Math.round(diff) + "° between the ground and 3,000 ft. Plan the holding area and pattern for the low winds, not the upper ones."));
    }
    if (flags.childNodes.length) box.appendChild(flags);
  }

  function renderLadder(prof) {
    var box = $("d-ladder"); box.textContent = "";
    var exitAlt = num("d-exit", 5000, 1000, 18000);
    prof.filter(function (p) { return p.alt <= Math.max(exitAlt + 2000, 6000); }).reverse().forEach(function (p) {
      var row = el("div", "wrow");
      row.appendChild(el("div", "walt", fmtAlt(p.alt)));
      var a = el("div", "warr"); a.appendChild(arrow(p.dir, p.kt)); row.appendChild(a);
      var s = el("div", "wspd " + speedClass(p.kt)); s.appendChild(el("b", null, String(spd(p.kt)))); s.appendChild(document.createTextNode(" " + u())); row.appendChild(s);
      row.appendChild(el("div", "wdir", "from " + Math.round(p.dir) + "° " + cardinal(p.dir)));
      row.appendChild(el("div", "wtmp", Math.round(p.t * 9 / 5 + 32) + "°F / " + Math.round(p.t) + "°C"));
      var bar = el("div", "wbar"); var fill = el("span", speedClass(p.kt)); fill.style.width = Math.min(100, p.kt / 70 * 100) + "%"; bar.appendChild(fill); row.appendChild(bar);
      box.appendChild(row);
    });
  }

  // Grid of the hours around TOT, with an extra column at TOT itself when it isn't on the hour.
  function renderGrid(ti) {
    var d = S.data, h = d.hourly, n = h.time.length, cols = [];
    var first = Math.max(0, Math.floor(ti) - 3), last = Math.min(n - 1, Math.ceil(ti) + 3);
    for (var i = first; i <= last; i++) {
      if (ti > i - 1 && ti < i && Math.abs(ti - Math.round(ti)) > 1e-6) cols.push({ i: ti, tot: true, label: "TOT " + WX.timeLabel(S.tot) });
      cols.push({ i: i, tot: Math.abs(i - ti) < 1e-6, label: (Math.abs(i - ti) < 1e-6 ? "TOT " : "") + WX.hourLabel(h.time[i]) });
    }
    var profs = cols.map(function (c) { return WX.profile(d, c.i); });
    var alts = profs[0].map(function (p) { return p.alt; }).reverse();
    var tbl = $("d-grid"); tbl.textContent = "";
    var thead = el("thead"), tr = el("tr"); tr.appendChild(el("th", null, "Above ground"));
    var days = {}; cols.forEach(function (c) { days[h.time[Math.floor(c.i)].slice(0, 10)] = 1; });
    var multiDay = Object.keys(days).length > 1;
    cols.forEach(function (c) {
      var th = el("th", c.tot ? "on" : "", c.label);
      if (multiDay) { th.appendChild(el("br")); th.appendChild(el("small", null, WX.dayLabel(h.time[Math.floor(c.i)]).split(",")[0])); }
      tr.appendChild(th);
    });
    thead.appendChild(tr); tbl.appendChild(thead);
    var tb = el("tbody");
    alts.forEach(function (a) {
      var r = el("tr"); r.appendChild(el("th", null, fmtAlt(a)));
      profs.forEach(function (pr, k) {
        var p = pr.filter(function (x) { return x.alt === a; })[0];
        var td = el("td", cols[k].tot ? "on" : "");
        if (p) { td.appendChild(arrow(p.dir, p.kt)); td.appendChild(el("span", "g " + speedClass(p.kt), String(spd(p.kt)))); td.title = "From " + Math.round(p.dir) + "° at " + spd(p.kt) + " " + u(); }
        r.appendChild(td);
      });
      tb.appendChild(r);
    });
    function extra(label, fn) {
      var r = el("tr", "d-cond"); r.appendChild(el("th", null, label));
      cols.forEach(function (c) { var v = fn(c.i); r.appendChild(el("td", c.tot ? "on" : "", v == null ? "" : v)); });
      tb.appendChild(r);
    }
    extra("Gusts (sfc)", function (i) { var v = at(h.wind_gusts_10m, i); return v == null ? null : String(spd(v)); });
    if (h.cloud_cover_low) extra("Low clouds", function (i) { var v = at(h.cloud_cover_low, i); return v == null ? null : Math.round(v) + "%"; });
    if (h.precipitation_probability) extra("Rain chance", function (i) { var v = at(h.precipitation_probability, i); return v == null ? null : Math.round(v) + "%"; });
    if (h.visibility) extra("Visibility", function (i) { var v = at(h.visibility, i); return v == null ? null : (v / 1609.34 >= 10 ? "10+" : (v / 1609.34).toFixed(1)) + " mi"; });
    if (h.cape) extra("Storm energy", function (i) { var v = at(h.cape, i); return v == null ? null : v >= 1000 ? "High" : v >= 300 ? "Some" : "Low"; });
    tbl.appendChild(tb);
  }

  function renderAlerts() {
    var box = $("d-alerts"); box.textContent = "";
    if (S.alerts === "loading") { box.appendChild(el("p", "meta", "Checking National Weather Service alerts…")); return; }
    if (S.alerts === null) { box.appendChild(el("p", "meta", "National Weather Service alerts aren't available for this spot (US only) or right now.")); return; }
    if (!S.alerts.length) { box.appendChild(el("p", "d-ok", "No active National Weather Service watches, warnings or advisories for this spot.")); return; }
    S.alerts.forEach(function (f) {
      var p = f.properties || {}, div = el("div", "wflag d-alert");
      div.appendChild(el("b", null, p.event || "Alert"));
      if (p.headline) div.appendChild(el("div", null, p.headline));
      if (p.instruction) { var det = el("details"); det.appendChild(el("summary", null, "What to do")); det.appendChild(el("p", null, p.instruction)); div.appendChild(det); }
      box.appendChild(div);
    });
  }

  function renderStations() {
    var box = $("d-obs"); box.textContent = ""; gStations.clearLayers();
    var r = S.wx;
    if (r === "loading") { box.appendChild(el("p", "meta", "Checking nearby airport weather…")); return; }
    if (!r || !r.stations) { box.appendChild(el("p", "meta", "Airport weather isn't available right now.")); return; }
    if (!r.stations.length) box.appendChild(el("p", "meta", "No airport weather stations report within about 50 miles."));
    r.stations.forEach(function (st) {
      var ic = el("div", "d-stn " + (st.cat ? "c-" + st.cat.toLowerCase() : ""));
      if (st.wdir !== "VRB" && st.wspd) ic.appendChild(arrow(+st.wdir || 0, st.wspd));
      ic.appendChild(el("span", null, st.id + (st.wspd != null ? " " + spd(st.wspd) : "")));
      var m = L.marker([st.lat, st.lon], { icon: L.divIcon({ html: ic, className: "d-stnwrap", iconSize: [70, 22], iconAnchor: [11, 11] }) });
      var pop = el("div", "d-pop"); pop.appendChild(el("b", null, st.id + " " + st.name)); pop.appendChild(el("div", null, WX.obsLine(st, u()))); pop.appendChild(el("code", "wraw-ob", st.raw));
      m.bindPopup(pop).addTo(gStations);
    });
    var ul = el("ul", "d-stnlist");
    r.stations.slice(0, 6).forEach(function (st) {
      var li = el("li");
      li.appendChild(el("b", null, st.id + " " + st.name.replace(/, [A-Z]{2}$/, "")));
      li.appendChild(document.createTextNode(" · " + Math.round(st.mi) + " mi " + cardinal(st.brg) + " · " + WX.ago(st.time) + (st.cat ? " · " + st.cat : "")));
      li.appendChild(el("div", null, WX.obsLine(st, u())));
      li.appendChild(el("code", "wraw-ob", st.raw));
      ul.appendChild(li);
    });
    if (r.stations.length) box.appendChild(ul);
    var tafs = (r.tafs || []).map(function (t) { t.mi = WX.distMi(S.target.lat, S.target.lng, t.lat, t.lon); return t; }).sort(function (a, b) { return a.mi - b.mi; });
    if (tafs.length) {
      var t = tafs[0], tb = el("div", "d-taf");
      tb.appendChild(el("h3", null, "Nearest airport forecast (TAF): " + t.id + " " + (t.name || "").replace(/, US$/, "") + ", " + Math.round(t.mi) + " mi"));
      tb.appendChild(el("code", "wraw-ob", t.raw));
      tb.appendChild(el("p", "meta", "TAFs cover about 5 miles around the airport. Read the group that covers your TOT (times are Zulu/UTC) for forecast ceilings, visibility and wind."));
      box.appendChild(tb);
    }
    if (r.stale) box.appendChild(el("p", "meta", "Showing the last saved airport weather; the live feed didn't answer."));
    if ($("d-stations").checked && !map.hasLayer(gStations)) gStations.addTo(map);
  }

  // ---------- radar ----------
  function toggleRadar(on) {
    if (!on) { if (radar) map.removeLayer(radar); $("d-radarinfo").textContent = ""; return; }
    $("d-radarinfo").textContent = "Loading radar…";
    WX.getJSON("https://api.rainviewer.com/public/weather-maps.json", 2).then(function (r) {
      var fr = r.radar && r.radar.past && r.radar.past[r.radar.past.length - 1];
      if (!fr) throw new Error("no radar");
      if (radar) map.removeLayer(radar);
      radar = L.tileLayer(r.host + fr.path + "/256/{z}/{x}/{y}/2/1_1.png", { opacity: 0.65, maxNativeZoom: 7, maxZoom: 19, attribution: '<a href="https://www.rainviewer.com/" rel="noopener" target="_blank">RainViewer</a>' });
      if ($("d-radar").checked) radar.addTo(map);
      var t = new Date(fr.time * 1000);
      $("d-radarinfo").textContent = "Radar as of " + t.toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit" }) + " your time (live, not at TOT). Zoom out to see storms nearby.";
      track("demo_radar");
    }).catch(function () { $("d-radarinfo").textContent = "Radar isn't available right now."; });
  }

  // ---------- URL (share link) ----------
  function saveURL() {
    if (!S.target) return;
    var q = new URLSearchParams();
    q.set("lat", S.target.lat.toFixed(5)); q.set("lng", S.target.lng.toFixed(5));
    if (S.target.name) q.set("name", S.target.name);
    if (S.tot) q.set("tot", S.tot);
    ["exit", "open", "vc", "vf", "fs", "fa"].forEach(function (k) { var v = $("d-" + k).value, def = $("d-" + k).defaultValue; if (v && v !== def) q.set(k, v); });
    if ($("d-ftype").value !== "left") q.set("ftype", $("d-ftype").value);
    if ($("d-wdist").value && $("d-wdir").value) q.set("wdi", [$("d-wdist").value, $("d-wunit").value, $("d-wdir").value.replace(/[,;]/g, " "), $("d-walt").value, $("d-wuse").checked ? 1 : 0].join(","));
    if (S.outs.length) q.set("outs", S.outs.map(function (o) { return o.lat.toFixed(5) + "," + o.lng.toFixed(5) + "," + o.name.replace(/[,;]/g, " "); }).join(";"));
    if (EMB) { if (EMB.save) EMB.save(q.toString()); return; }
    history.replaceState(null, "", location.pathname + "?" + q.toString());
  }
  // Briefings this device has edited: send the plan straight to one of them.
  (function () {
    var box = $("d-sendto"); if (!box || EMB) return;
    var list = []; try { list = JSON.parse(localStorage.getItem("sm-briefs") || "[]"); } catch (e) {}
    list.forEach(function (x) {
      if (!x || !/^[a-z0-9]{14}$/.test(x.b) || !/^([a-f0-9]{40})?$/.test(x.k || "")) return;
      var btn = el("button", "wbtn wbtn2", "Send to: " + String(x.t || "Demo jump").slice(0, 60)); btn.type = "button";
      btn.addEventListener("click", function () {
        saveURL(); track("demo_send");
        var f = document.createElement("form"); f.method = "post"; f.action = "/winds/demo/team/";
        [["a", "plan"], ["b", x.b], ["k", x.k], ["plan", location.search.replace(/^\?/, "")]].forEach(function (kv) { var i = document.createElement("input"); i.type = "hidden"; i.name = kv[0]; i.value = kv[1]; f.appendChild(i); });
        document.body.appendChild(f); f.submit();
      });
      box.appendChild(btn); box.appendChild(document.createTextNode(" "));
    });
    if (box.childNodes.length) box.insertBefore(el("span", "meta", "Update a briefing you made on this device: "), box.firstChild);
  })();
  var teamBtn = $("d-team");
  if (teamBtn && /(?:^|; )smj=1/.test(document.cookie)) teamBtn.textContent = "Save to my demo jumps";   // signed in: the briefing goes to their account
  if (teamBtn) teamBtn.addEventListener("click", function () {
    saveURL(); track("demo_team");
    location.href = "/winds/demo/team/?plan=" + encodeURIComponent(location.search.replace(/^\?/, ""));
  });
  function loadURL() {
    var q = new URLSearchParams(EMB ? EMB.plan || "" : location.search);
    ["exit", "open", "vc", "vf", "fs", "fa"].forEach(function (k) { var v = parseFloat(q.get(k)); if (isFinite(v)) $("d-" + k).value = v; });
    if (/^(left|right|straight)$/.test(q.get("ftype") || "")) $("d-ftype").value = q.get("ftype");
    var wq = (q.get("wdi") || "").split(",");
    if (wq.length >= 3 && isFinite(parseFloat(wq[0]))) {
      $("d-wdist").value = parseFloat(wq[0]); $("d-wunit").value = wq[1] === "ft" ? "ft" : "m"; $("d-wdir").value = wq[2].slice(0, 12);
      if (isFinite(parseFloat(wq[3]))) $("d-walt").value = parseFloat(wq[3]);
      $("d-wuse").checked = wq[4] !== "0";
    }
    var tot = q.get("tot"); if (tot && /^\d{4}-\d\d-\d\dT\d\d:\d\d$/.test(tot)) S.tot = tot;
    (q.get("outs") || "").split(";").forEach(function (s, i) {
      var p = s.split(","), la = parseFloat(p[0]), lo = parseFloat(p[1]);
      if (isFinite(la) && isFinite(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180 && S.outs.length < 20) S.outs.push({ lat: la, lng: lo, name: (p.slice(2).join(" ").trim() || "Out " + (i + 1)).slice(0, 40) });
    });
    var la = parseFloat(q.get("lat")), lo = parseFloat(q.get("lng"));
    if (isFinite(la) && isFinite(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180) { setTarget(la, lo, (q.get("name") || "").slice(0, 120), true); return true; }
    return false;
  }

  // ---------- inputs ----------
  function search(ev) {
    if (ev) ev.preventDefault();
    var q = $("d-q").value.trim(), res = $("d-qres");
    if (!q) return;
    var c = WX.parseCoords(q);
    if (c) { setTarget(c.lat, c.lng, c.kind === "MGRS" ? "MGRS " + WX.toMGRS(c.lat, c.lng) : null, true); return; }
    var ql = q.toLowerCase(), hits = DZ.filter(function (dz) { return q.length >= 3 && dz.name.toLowerCase().indexOf(ql) >= 0; });
    res.textContent = ""; res.appendChild(el("p", "meta", "Searching…"));
    WX.geocode(q, S.target).then(function (list) {
      res.textContent = "";
      var all = hits.slice(0, 4).map(function (dz) { return { name: dz.name + " (dropzone), " + dz.city + ", " + dz.state, lat: dz.lat, lng: dz.lng }; }).concat(list);
      if (!all.length) { res.appendChild(el("p", "meta", "Nothing found. Try a full address, a stadium or field name with the city, coordinates or an MGRS grid. You can also tap the map.")); return; }
      if (all.length === 1) { setTarget(all[0].lat, all[0].lng, all[0].name, true); return; }
      var ul = el("ul", "wqlist");
      all.forEach(function (r) {
        var li = el("li"), b = el("button", "wlink", r.name); b.type = "button";
        b.addEventListener("click", function () { setTarget(r.lat, r.lng, r.name, true); });
        li.appendChild(b); ul.appendChild(li);
      });
      res.appendChild(ul);
    }).catch(function () { res.textContent = ""; res.appendChild(el("p", "meta", "Place search isn't available right now. Coordinates, MGRS and tapping the map still work.")); });
  }
  $("d-qform").addEventListener("submit", search);
  $("d-near").addEventListener("click", function () {
    var btn = this;
    if (!navigator.geolocation) { btn.textContent = "Location not available"; return; }
    btn.textContent = "Finding you…";
    navigator.geolocation.getCurrentPosition(function (pos) { btn.textContent = "My location"; setTarget(pos.coords.latitude, pos.coords.longitude, "My location", true); },
      function () { btn.textContent = "Couldn't get your location"; }, { timeout: 10000, enableHighAccuracy: true });
  });
  function onTOT() {
    var dv = $("d-date").value, tv = $("d-time").value;
    if (!/^\d{4}-\d\d-\d\d$/.test(dv) || !/^\d\d:\d\d/.test(tv)) return;
    var t = dv + "T" + tv.slice(0, 5);
    if (t === S.tot && !$("d-out").classList.contains("hidden")) return;
    S.tot = t; saveURL(); renderAll(); totFlash(); toast();
  }
  // Update as soon as the date or time changes: typing, spinning the phone picker, or leaving the field.
  var totTimer = null;
  function onTOTSoon() { clearTimeout(totTimer); totTimer = setTimeout(onTOT, 350); }
  ["d-date", "d-time"].forEach(function (id) {
    ["input", "change", "blur"].forEach(function (ev) { $(id).addEventListener(ev, onTOTSoon); });
  });
  // A short "Plan updated" note at the bottom of the screen, so a change shows even when the plan is scrolled away.
  var toastTimer = null;
  function toast(msg) {
    var t = $("d-toast"); if (!t || !S.data || $("d-out").classList.contains("hidden")) return;
    t.textContent = msg || ("Plan updated for " + WX.dayLabel(S.tot) + ", " + WX.timeLabel(S.tot));
    t.classList.add("on"); clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.classList.remove("on"); }, 1800);
  }
  var flashTimer = null;
  function totFlash() {
    var f = $("d-totok"); if (!f || !S.data || $("d-out").classList.contains("hidden")) return;
    f.textContent = "Updated for " + WX.dayLabel(S.tot) + ", " + WX.timeLabel(S.tot);
    f.classList.add("on"); clearTimeout(flashTimer);
    flashTimer = setTimeout(function () { f.classList.remove("on"); }, 2500);
  }
  $("d-now").addEventListener("click", function () {
    if (!S.data) return;
    S.tot = WX.localNow(S.data); setTOTInputs(); saveURL(); renderAll(); totFlash(); toast();
  });
  // Settings: update as you type (phones often never fire "change" until the keyboard closes).
  var setTimer = null;
  function onSettings() { clearTimeout(setTimer); setTimer = setTimeout(function () { saveURL(); renderAll(); toast(); }, 350); }
  ["d-exit", "d-open", "d-vc", "d-vf", "d-fs", "d-fa", "d-ftype", "d-wdist", "d-wdir", "d-walt", "d-wuse"].forEach(function (id) {
    ["input", "change"].forEach(function (ev) { $(id).addEventListener(ev, onSettings); });
  });
  var lastUnit = $("d-wunit").value;
  $("d-wunit").addEventListener("change", function () {
    var v = parseFloat($("d-wdist").value), now = $("d-wunit").value;
    if (isFinite(v) && now !== lastUnit) $("d-wdist").value = now === "m" ? Math.round(v * 0.3048 / 5) * 5 : Math.round(v / 0.3048 / 10) * 10;
    lastUnit = now; onSettings();
  });
  $("d-wpin").addEventListener("click", function () { if (!S.target) { $("d-status").textContent = "Set the target first."; return; } setWdiMode(!S.addingWdi); if (S.addingWdi) $("d-map").scrollIntoView({ behavior: "smooth", block: "center" }); });
  $("d-wclear").addEventListener("click", function () { $("d-wdist").value = ""; $("d-wdir").value = ""; $("d-walt").value = ""; setWdiMode(false); saveURL(); renderAll(); });
  // The manual fix: re-read every box (date and time included), cancel any half-finished map tap, reload the
  // weather and redraw the whole plan.
  function refreshAll() {
    if (!S.target) { $("d-status").textContent = "Set the target first."; return; }
    clearTimeout(totTimer); clearTimeout(setTimer);
    if (S.addingWdi) setWdiMode(false);
    if (S.addingOut) setAdding(false);
    var dv = $("d-date").value, tv = $("d-time").value;
    if (/^\d{4}-\d\d-\d\d$/.test(dv) && /^\d\d:\d\d/.test(tv)) S.tot = dv + "T" + tv.slice(0, 5);
    saveURL(); renderAll(); loadWeather(true); track("demo_refresh");
  }
  $("d-refresh").addEventListener("click", refreshAll);
  $("d-refresh2").addEventListener("click", refreshAll);
  $("d-addout").addEventListener("click", function () { if (!S.target) { $("d-status").textContent = "Set the target first."; return; } setAdding(!S.addingOut); });
  function layerChk(id, layer) {
    var f = function () { if ($(id).checked) layer.addTo(map); else map.removeLayer(layer); };
    $(id).addEventListener("change", f); f();
  }
  layerChk("d-rings", gRings); layerChk("d-stations", gStations); layerChk("d-driftchk", gDrift);
  $("d-driftchk").addEventListener("change", drawDrift);
  $("d-radar").addEventListener("change", function () { toggleRadar(this.checked); });
  function setUnit(v) {
    S.unit = v; localStorage.setItem("winds_unit", v);
    $("d-kt").classList.toggle("on", v === "kt"); $("d-mph").classList.toggle("on", v === "mph");
    renderAll();
  }
  $("d-kt").addEventListener("click", function () { setUnit("kt"); });
  $("d-mph").addEventListener("click", function () { setUnit("mph"); });
  $("d-kt").classList.toggle("on", S.unit === "kt"); $("d-mph").classList.toggle("on", S.unit === "mph");
  $("d-share").addEventListener("click", function () {
    var b = this, url = location.href;
    function done(ok) { b.textContent = ok ? "Link copied" : "Copy failed: the link is in your address bar"; setTimeout(function () { b.textContent = "Copy share link"; }, 2500); }
    if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { done(true); }, function () { done(false); }); else done(false);
    track("demo_share");
  });
  $("d-print").addEventListener("click", function () { track("demo_print"); window.print(); });

  if (RO) Array.prototype.forEach.call(document.querySelectorAll(".d-plan input,.d-plan select,.d-plan button"), function (x) { x.disabled = true; });
  if (!RO) $("d-tools").classList.remove("hidden");
  renderOuts();
  if (!loadURL()) $("d-status").textContent = "Search for the landing area, enter coordinates or an MGRS grid, or tap the map to drop the target pin.";
})();

</script><?php } ?>

</body>
</html>
