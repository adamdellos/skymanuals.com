<?php
// /suggest/ : a short form for ideas, missing manuals and things that are wrong. Saved for the admin page and
// emailed to the suggestions inbox (server/reminders/suggest.php). Name and email are optional.
require '/home/skymanuals/reminders/suggest.php';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$err = ''; $done = isset($_GET['thanks']);
$f = ['topic' => 'idea', 'message' => '', 'name' => '', 'email' => '', 'page' => ''];
$from = (string)($_GET['from'] ?? '');
if (preg_match('#^/[A-Za-z0-9/_.\-]{0,200}$#', $from)) $f['page'] = $from;
if (isset($_GET['topic'], SG_TOPICS[$_GET['topic']])) $f['topic'] = $_GET['topic'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($f as $k => $v) $f[$k] = (string)($_POST[$k] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!rm_same_origin()) $err = 'Please send this from the form on this page.';
    elseif (($_POST['website'] ?? '') !== '') { header('Location: /suggest/?thanks=1', true, 303); exit; }   // a bot filled the hidden field
    elseif (!rm_rate_ok($ip, 5, 3600, 'sg')) $err = 'You have sent several suggestions in the last hour. Please try again a bit later, or email ' . SG_TO . '.';
    else {
        $err = sg_add($f['topic'], $f['message'], $f['name'], $f['email'], $f['page']);
        if ($err === '') { header('Location: /suggest/?thanks=1', true, 303); exit; }
    }
}

function sel($a, $b) { return $a === $b ? ' selected' : ''; }
if ($done) {
    $view = '<h1>Thank you!</h1><p>We got your message. Every one is read by a real person. If you left your email, we may write back.</p>'
          . '<p>Ideas we pick go on the <a href="/ideas/">ideas board</a>, where everyone can vote on them and add a &ldquo;yes, and&rdquo;.</p>'
          . '<p><a href="/ideas/">Vote on ideas</a> &middot; <a href="/updates/">See what has changed lately</a> &middot; <a href="/suggest/">Send another</a> &middot; <a href="/">Back to the manuals</a></p>';
} else {
    $opts = '';
    foreach (SG_TOPICS as $k => $label) $opts .= '<option value="' . rm_h($k) . '"' . sel($k, $f['topic']) . '>' . rm_h($label) . '</option>';
    $help = $f['topic'] === 'help';
    $view = ($help ? '<h1>Get help</h1><p>Tell us what you were trying to do and what happened instead. A real person reads every message. Leave your email so we can write back.</p>'
                   . '<p class="meta">Sign-in link not arriving? Check your spam folder first, and make sure it is the email you signed up with. Each link works once, within 24 hours.</p>'
                   : '<h1>Send us a suggestion</h1>'
          . '<p>SkyManuals.com grows from what jumpers, instructors, riggers and DZOs ask for. Tell us about a manual we are missing, a tool you wish existed, or anything that is wrong. Need help with something? Pick &ldquo;I need help&rdquo; below.</p>'
          . '<p>Feature ideas we pick go on the <a href="/ideas/">ideas board</a> for everyone to vote on. Your name and email are never shown there.</p>')
          . ($err !== '' ? '<p class="sg-err" role="alert">' . rm_h($err) . '</p>' : '')
          . '<form method="post" action="/suggest/" class="sg-form">'
          . '<label for="sg-topic">What is it about?</label><select id="sg-topic" name="topic">' . $opts . '</select>'
          . '<label for="sg-msg">' . ($help ? 'What happened?' : 'Your suggestion') . '</label><textarea id="sg-msg" name="message" rows="7" maxlength="4000" required>' . rm_h($f['message']) . '</textarea>'
          . '<label for="sg-name">Your name <span class="meta">(optional)</span></label><input id="sg-name" name="name" type="text" maxlength="80" autocomplete="name" value="' . rm_h($f['name']) . '">'
          . '<label for="sg-email">Your email <span class="meta">(' . ($help ? 'so we can reply' : 'optional, only if you would like a reply') . ')</span></label><input id="sg-email" name="email" type="email" maxlength="200" autocomplete="email" value="' . rm_h($f['email']) . '">'
          . '<div class="sg-hp" aria-hidden="true"><label for="sg-web">Leave this empty</label><input id="sg-web" name="website" type="text" tabindex="-1" autocomplete="off"></div>'
          . '<input type="hidden" name="page" value="' . rm_h($f['page']) . '">'
          . '<button type="submit" class="rm-btn">' . ($help ? 'Send' : 'Send suggestion') . '</button>'
          . '</form>'
          . '<p class="meta">We only use your email to reply, never for a mailing list. See our <a href="/privacy/">privacy page</a>. You can also email <a href="mailto:' . SG_TO . '">' . SG_TO . '</a>.</p>'
          . '<p><a href="/updates/">See everything we have added and improved</a></p>';
}
?>
<!-- SUGGEST_BODY -->
