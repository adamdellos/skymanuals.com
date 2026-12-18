<?php
// /ideas/ : the ideas board. People vote on features and build on them with a "Yes, and...".
// Everything shown here was approved by the owner in admin (server/reminders/ideas.php).
require '/home/skymanuals/reminders/ideas.php';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ajax = ($_SERVER['HTTP_X_SM'] ?? '') === 'vote';
$err = []; $added = (int)($_GET['added'] ?? 0);
$keep = ['id' => 0, 'message' => '', 'name' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $act = (string)($_POST['act'] ?? '');
    if (!rm_same_origin()) {
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'msg' => 'Please vote from this page.']); exit; }
        $err[$id] = 'Please send this from the form on this page.';
    } elseif ($act === 'vote') {
        [$ok, $voted, $n, $msg] = id_vote($id, $ip);
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => $ok, 'voted' => $voted, 'votes' => $n, 'msg' => $msg]); exit; }
        if (!$ok) $err[$id] = $msg; else { header('Location: /ideas/#idea-' . $id, true, 303); exit; }
    } elseif ($act === 'yes') {
        $keep = ['id' => $id, 'message' => (string)($_POST['message'] ?? ''), 'name' => (string)($_POST['name'] ?? '')];
        if (($_POST['website'] ?? '') !== '') { header('Location: /ideas/?added=' . $id . '#idea-' . $id, true, 303); exit; }   // a bot filled the hidden field
        if (!rm_rate_ok($ip, 6, 3600, 'iy')) $err[$id] = 'You have added several ideas in the last hour. Please try again a bit later.';
        else {
            $e = id_add_yes($id, $keep['message'], $keep['name']);
            if ($e === '') { header('Location: /ideas/?added=' . $id . '#idea-' . $id, true, 303); exit; }
            $err[$id] = $e;
        }
    }
}

$ideas = id_public();
$adds = id_adds('shown');
$mine = id_my_votes();
$cards = '';
foreach ($ideas as $i) {
    $id = (int)$i['id']; $done = $i['status'] === 'done'; $on = isset($mine[$id]);
    $n = (int)$i['votes']; $nv = $n . ($n === 1 ? ' vote' : ' votes');
    $vote = $done
        ? '<div class="iv-done"><b>' . $n . '</b><span>' . ($n === 1 ? 'vote' : 'votes') . '</span></div>'
        : '<form method="post" action="/ideas/" class="iv-f"><input type="hidden" name="act" value="vote"><input type="hidden" name="id" value="' . $id . '">'
          . '<button type="submit" class="iv' . ($on ? ' on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="Vote for this idea, ' . $nv . '">'
          . '<span class="ia" aria-hidden="true">&#9650;</span><b>' . $n . '</b><span class="il">' . ($on ? 'Voted' : 'Vote') . '</span></button></form>';
    $ya = '';
    foreach ($adds[$id] ?? [] as $a)
        $ya .= '<li><b>Yes, and</b> ' . nl2br(rm_h(preg_replace('/^\s*yes\s*,?\s*and\b[\s,.:;\x{2026}-]*/iu', '', $a['message']))) . ($a['name'] !== '' ? ' <span class="meta">&middot; ' . rm_h($a['name']) . '</span>' : '') . '</li>';
    $mine_err = $err[$id] ?? '';
    $form = $done ? '' : '<details class="ya"' . ($keep['id'] === $id || $mine_err !== '' ? ' open' : '') . '><summary>Yes, and...</summary>'
        . '<form method="post" action="/ideas/#idea-' . $id . '" class="ya-f"><input type="hidden" name="act" value="yes"><input type="hidden" name="id" value="' . $id . '">'
        . '<label for="ya-' . $id . '">Build on this idea</label>'
        . '<textarea id="ya-' . $id . '" name="message" rows="4" maxlength="1500" required placeholder="Yes, and... how would you use it, or what would make it even better?">' . ($keep['id'] === $id ? rm_h($keep['message']) : '') . '</textarea>'
        . '<label for="yn-' . $id . '">First name <span class="meta">(optional, shown with your addition)</span></label>'
        . '<input id="yn-' . $id . '" name="name" type="text" maxlength="40" autocomplete="given-name" value="' . ($keep['id'] === $id ? rm_h($keep['name']) : '') . '">'
        . '<div class="sg-hp" aria-hidden="true"><label for="yw-' . $id . '">Leave this empty</label><input id="yw-' . $id . '" name="website" type="text" tabindex="-1" autocomplete="off"></div>'
        . '<button type="submit" class="rm-btn">Add my &ldquo;yes, and&rdquo;</button>'
        . '<p class="meta">Like improv: build on the idea, don\'t knock it down. Additions show up after a quick review.</p></form></details>';
    $cards .= '<article class="idea' . ($done ? ' is-done' : '') . '" id="idea-' . $id . '">' . $vote . '<div class="ib">'
        . '<p class="ist st-' . rm_h($i['status']) . '">' . rm_h(ID_STATUS[$i['status']] ?? 'Open for votes') . '</p>'
        . '<h2>' . rm_h($i['title']) . '</h2>'
        . ($i['body'] !== '' ? '<p>' . nl2br(rm_h($i['body'])) . '</p>' : '')
        . ($i['link'] !== '' ? '<p><a href="' . rm_h($i['link']) . '"><b>' . ($done ? 'See it on the site' : 'Take a look') . '</b></a></p>' : '')
        . ($mine_err !== '' ? '<p class="sg-err" role="alert">' . rm_h($mine_err) . '</p>' : '')
        . ($added === $id ? '<p class="ya-ok" role="status">Thanks! Your &ldquo;yes, and&rdquo; will show here after a quick review.</p>' : '')
        . ($ya !== '' ? '<ul class="yes">' . $ya . '</ul>' : '')
        . $form . '</div></article>';
}
$view = '<h1>Ideas board</h1>'
      . '<p>Vote for what we build next. Tap <b>&#9650; Vote</b> on the ideas you want most, and tap again to take it back. Got something to add? Hit <b>Yes, and...</b> and build on it. Think improv: every idea gets better with a &ldquo;yes, and&rdquo;.</p>'
      . '<p>Have a new idea? <a href="/suggest/?topic=idea&amp;from=/ideas/">Send it in</a> and we\'ll put it on the board. See what already made it onto the site on <a href="/updates/">What\'s New</a>.</p>'
      . ($cards !== '' ? '<div class="ideas">' . $cards . '</div>' : '<p class="meta">The first ideas are on their way. <a href="/suggest/?topic=idea&amp;from=/ideas/">Send yours</a>.</p>')
      . '<p class="meta">Voting needs no sign-in and stores no personal details, just a random id in a cookie on this device so you can\'t vote twice. See our <a href="/privacy/">privacy page</a>.</p>';
?>
<!-- IDEAS_BODY -->
