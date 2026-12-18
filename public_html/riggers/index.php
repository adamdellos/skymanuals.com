<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /riggers/ : the rigger portal. Signed out: what it is, sign up, sign in by emailed link.
// Signed in: due-soon list, customers, rigs with digital data cards, pack log, reminder note.
// Every change is a POST with a form key; sign-in links only show a button (mail scanners open links).
require '/home/skymanuals/reminders/myrigger.php';   // loads riggers.php too (jumpers who name their rigger in My Rig)
require '/home/skymanuals/reminders/rgsb.php';       // service bulletins for customers' gear: status per rig, alert emails
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$me = rg_current();
$msg = ''; $err = ''; $view = ''; $invBox = '';
$v = (string)($_GET['v'] ?? '');
$id = (int)($_GET['id'] ?? 0);
$OK = ['in' => 'You are signed in.', 'out' => 'You are signed out.', 'outall' => 'You are signed out everywhere. Every device that was signed in, and every sign-in link not used yet, no longer works.', 'saved' => 'Saved.', 'added' => 'Customer added.',
       'added-asked' => 'Customer added. We emailed them to ask if they want reminders.', 'added-noask' => 'Customer added. No email was sent.',
       'added-limit' => 'Customer added, but you have sent the most "do you want reminders" emails for today. Use "Ask again" tomorrow.',
       'asked' => 'We emailed them to ask if they want reminders.', 'deleted' => 'Deleted.', 'packed' => 'Repack saved. Their reminders start over from this date.',
       'rig' => 'Rig added.', 'named-added' => 'Customer added. We emailed them to ask if they want reminders from you.', 'named-noask' => 'Customer added. You have sent the most "do you want reminders" emails for today: use "Ask again" tomorrow.',
       'named-gone' => 'Hidden from your list.', 'sbsaved' => 'Saved.', 'photo' => 'Photo added. Your customer sees it on their page too.', 'test' => 'Test reminder sent to your email.', 'profile' => 'Profile saved.'];
if (isset($_GET['ok'], $OK[$_GET['ok']])) $msg = $OK[$_GET['ok']];

// Spreadsheet apps run a cell that starts with = + - @ as a formula: make those plain text.
function csv_safe($row) { return array_map(function ($v) { $v = (string)$v; return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }, $row); }
function go($q = '') { header('Location: /riggers/' . ($q !== '' ? '?' . $q : ''), true, 303); exit; }
function ip() { return $_SERVER['REMOTE_ADDR'] ?? ''; }

// ---------- signed out: sign-in link, sign up, ask for a link ----------
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$a = (string)($_POST['a'] ?? '');
// a data card photo, only for the rigger who keeps that rig
if ($me && isset($_GET['photo'])) {
    $ph = rg_photo((int)$_GET['photo']);
    if ($ph && $ph['rg_rig_id'] > 0 && rg_rig((int)$me['id'], (int)$ph['rg_rig_id'])) rg_photo_send($ph);
    http_response_code(404); exit;
}
$tooBig = $post && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;   // over the server's upload limit: PHP drops the whole form
if ($tooBig) $err = 'That photo is too big for the upload. Please try a smaller one.';

// "Don't email me again" from a My Rig invitation (?inv=TOKEN). Mail apps' one-click unsubscribe POSTs here too.
if (isset($_GET['inv'])) {
    $inv = mr_by_token((string)$_GET['inv']);
    if ($post && $inv && (($_POST['a'] ?? '') === 'inv_optout' || isset($_POST['List-Unsubscribe']))) {
        mr_optout($inv); rm_log(null, 'rigger invitation ' . $inv['id'] . ' opted out');
        if (isset($_POST['List-Unsubscribe'])) { echo 'Unsubscribed'; exit; }
        $msg = 'Done. We won\'t email you again about joining SkyManuals.com.';
    } elseif ($inv && $inv['status'] === 'optout') $msg = 'You are already off our list. We won\'t email you again about joining.';
    elseif ($inv) $invBox = '<div class="rm-rig rm-new"><h2>Stop these emails?</h2><p>We won\'t send another invitation to this address, however many jumpers name you as their rigger.</p>'
        . '<form method="post" action="/riggers/?inv=' . rm_h($_GET['inv']) . '"><input type="hidden" name="a" value="inv_optout"><button class="rm-btn stop">Don\'t email me again</button></form></div>';
    else $err = 'That link doesn\'t work any more. If you want us to stop emailing you, reply to the email and say so.';
}
if ($post && $a === 'login') {
    if (rg_use_login((string)($_POST['t'] ?? ''))) go('ok=in');
    $err = 'That sign-in link has expired or was already used. Enter your email below and we will send a new one.';
    $me = null;
} elseif ($post && $a === 'signin') {
    $e = rg_email($_POST['email'] ?? '');
    if ($e === '') $err = 'Please enter the email address you signed up with.';
    elseif (!rm_rate_ok(ip(), 8, 3600, 'rg-in')) $err = 'Too many tries from here. Please wait an hour and try again.';
    else {
        $r = rg_rigger_by_email($e);
        if ($r && $r['status'] === 'approved' && rm_rate_ok($r['email'], 3, 3600, 'rg-in-to')) rg_send_login($r);   // 3 an hour to one rigger
        $msg = 'If that email belongs to an approved rigger account, a sign-in link is on its way. It works once, within ' . RM_LINK_HOURS . ' hours.';
    }
} elseif ($post && $a === 'signup') {
    $f = ['name' => rg_text($_POST['name'] ?? '', 60), 'email' => rg_email($_POST['email'] ?? ''), 'loft' => rg_text($_POST['loft'] ?? '', 80),
          'city' => rg_text($_POST['city'] ?? '', 60), 'phone' => rg_text($_POST['phone'] ?? '', 30), 'cert' => rg_text($_POST['cert'] ?? '', 30),
          'seal' => rg_text($_POST['seal'] ?? '', 12), 'ratings' => rg_ratings_post($_POST['ratings'] ?? [])];
    if (!empty($_POST['website'])) { $msg = 'Thanks! We will email you once your account is approved.'; }
    elseif ($f['name'] === '' || $f['email'] === '' || $f['cert'] === '') $err = 'Please fill in your name, email and rigger certificate number.';
    elseif (empty($_POST['agree'])) $err = 'Please confirm you hold a current rigger certificate.';
    elseif (!rm_rate_ok(ip(), 4, 3600, 'rg-up')) $err = 'Too many sign-ups from here. Please wait an hour and try again.';
    else {
        $r = rg_rigger_by_email($f['email']);
        if ($r && $r['status'] === 'approved') { rg_send_login($r); $msg = 'You already have an account. We emailed you a sign-in link.'; }
        elseif ($r) $msg = 'You already signed up. We will email you once your account is approved.';
        else {
            rg_q('INSERT INTO riggers (email, name, loft, city, phone, cert, seal, ratings, created) VALUES (?,?,?,?,?,?,?,?,?)',
                 [$f['email'], $f['name'], $f['loft'], $f['city'], $f['phone'], $f['cert'], $f['seal'], $f['ratings'], gmdate('c')]);
            $r = rg_rigger_by_email($f['email']);
            rm_log(null, 'rigger ' . $r['id'] . ' signed up');
            rg_notify_owner_signup($r);
            rg_send_signup_ack($r);
            $msg = 'Thanks! We check every rigger by hand. You will get an email as soon as your account is approved, usually within a day or two.';
        }
    }
}

// ---------- signed in: changes ----------
if ($me && $post && $a !== '' && !in_array($a, ['login', 'signin', 'signup'], true)) {
    if (!rg_csrf_ok()) { $err = 'That form had expired. Please try again.'; }
    else {
        $now = gmdate('c');
        $mid = (int)$me['id'];
        $cid = (int)($_POST['cid'] ?? 0);
        $rid = (int)($_POST['rid'] ?? 0);
        if ($a === 'signout') { rg_sign_out(); go('ok=out'); }
        if ($a === 'signout_all') { rg_sign_out_everywhere($me); go('ok=outall'); }

        if ($a === 'profile') {
            $note = rg_lines($_POST['note'] ?? '', 600);
            $p = ['name' => rg_text($_POST['name'] ?? '', 60), 'loft' => rg_text($_POST['loft'] ?? '', 80), 'city' => rg_text($_POST['city'] ?? '', 60),
                  'phone' => rg_text($_POST['phone'] ?? '', 30), 'cert' => rg_text($_POST['cert'] ?? '', 30), 'seal' => rg_text($_POST['seal'] ?? '', 12),
                  'ratings' => rg_ratings_post($_POST['ratings'] ?? [])];
            if ($p['name'] === '') $err = 'Please enter your name.';
            elseif ($note === null) $err = 'The reminder note can\'t contain web links.';
            else {
                rg_q('UPDATE riggers SET name=?, loft=?, city=?, phone=?, cert=?, seal=?, ratings=?, note=?, findable=?, updated=? WHERE id=?',
                     [$p['name'], $p['loft'], $p['city'], $p['phone'], $p['cert'], $p['seal'], $p['ratings'], $note === rtrim(RG_NOTE_DEFAULT) ? '' : $note, empty($_POST['findable']) ? 0 : 1, $now, $mid]);
                if (!empty($_POST['test'])) {
                    $me = rg_rigger($mid);
                    $fc = ['id' => 0, 'first' => rg_first_name($me), 'token' => str_repeat('0', 40), 'email' => $me['email']];
                    $fr = ['label' => 'Sport rig', 'repack' => gmdate('Y-m-d', time() - (RM_REPACK_DAYS - 7) * 86400), 'card' => json_encode(['container' => ['mfr' => 'Sun Path', 'model' => 'Javelin J4'], 'reserve' => ['mfr' => 'Precision Aerodynamics', 'model' => 'Raven II'], 'aad' => ['mfr' => 'Cypres', 'model' => 'Cypres 2']])];
                    if (rg_send_reminder($me, $fc, $fr, 7, $me['email'])) go('v=profile&ok=test');
                    $err = 'We could not send the test email just now. Please try again later.';
                } else go('v=profile&ok=profile');
            }
        }

        if ($a === 'sb') {   // one bulletin: save each rig's status and note, and/or email the customers ticked
            $k = (string)($_POST['b'] ?? '');
            [$sbAll] = rgsb_scan($mid);
            $it = $sbAll[$k] ?? null;
            $msgIn = rg_lines($_POST['msg'] ?? '', 1500);
            if (!$it) $err = 'That bulletin no longer matches any of your customers\' rigs.';
            elseif (($_POST['do'] ?? '') === 'email' && $msgIn === null) $err = 'The message can\'t contain web links. The bulletin link is added for you.';
            else {
                $states = rgsb_states($mid);
                foreach ($it['rigs'] as $x) {
                    $gid = (int)$x['g']['id'];
                    $st = (string)($_POST['st'][$gid] ?? rgsb_status_of($states, $k, $gid));
                    $nt = rg_text($_POST['nt'][$gid] ?? '', 120);
                    if ($st !== rgsb_status_of($states, $k, $gid) || $nt !== ($states[$k][$gid]['note'] ?? '')) rgsb_set($mid, $gid, $k, $st, $nt);
                }
                if (($_POST['do'] ?? '') !== 'email') go('v=sb&b=' . $k . '&ok=sbsaved');
                $pick = array_map('intval', (array)($_POST['rig'] ?? []));
                $sent = 0; $skip = 0; $capped = false;
                $msgT = trim((string)$msgIn) !== '' ? $msgIn : RGSB_MSG_DEFAULT;
                foreach ($it['rigs'] as $x) {
                    $gid = (int)$x['g']['id'];
                    if (!in_array($gid, $pick, true)) continue;
                    if (!rg_customer_on($x['c'])) { $skip++; continue; }
                    if (!rm_rate_ok('rg' . $mid, RGSB_PER_DAY, 86400, 'rgsb')) { $capped = true; break; }
                    if (rgsb_send($me, $x['c'], $x['g'], $it['b'], $msgT)) {
                        $sent++;
                        $cur = rgsb_status_of(rgsb_states($mid), $k, $gid);
                        rgsb_set($mid, $gid, $k, $cur === 'open' ? 'contacted' : $cur, null, true);
                    } else $skip++;
                }
                rm_log(null, "rigger $mid emailed bulletin $k to $sent customers");
                go('v=sb&b=' . $k . '&sent=' . $sent . '&skip=' . $skip . ($capped ? '&cap=1' : ''));
            }
        }
        if ($a === 'named_add' || $a === 'named_hide') {   // a jumper named you as their rigger in My Rig
            $nid = (int)($_POST['nid'] ?? 0);
            $x = null; foreach (mr_for_rigger($me) as $y) if ((int)$y['id'] === $nid) $x = $y;
            if (!$x) $err = 'That jumper is no longer waiting on your list.';
            elseif ($a === 'named_hide') { mr_dismiss($me, $nid); go('ok=named-gone'); }
            elseif ((int)rg_q('SELECT COUNT(*) FROM rg_customers WHERE rigger_id = ?', [$mid])->fetchColumn() >= RG_MAX_CUSTOMERS) $err = 'You have reached the most customers we can keep for one rigger.';
            else {
                $first = $x['name'] !== '' && $x['name'] !== 'there' ? rg_text($x['name'], 40) : 'Jumper';
                rg_q('INSERT INTO rg_customers (rigger_id, first, last, email, phone, notes, token, created) VALUES (?,?,?,?,?,?,?,?)',
                     [$mid, $first, '', rg_norm_email($x['email']), '', 'Named you as their rigger on SkyManuals.com', rg_token(), $now]);
                $newc = (int)rg_db()->lastInsertId();
                // a data card for each rig the jumper said you pack, with their gear and repack date; it links to their rig once they say yes
                $given = array_slice($x['rigs'], 0, RG_MAX_RIGS_PER_CUSTOMER);
                foreach ($given as $jr) {
                    rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, repack, created) VALUES (?,?,?,?,?,?)',
                         [$newc, $mid, $jr['label'], json_encode(rg_card_from_parts(rm_rig_parts($jr))), $jr['repack'], $now]);
                    mr_q('UPDATE mr_rig_named SET rg_rig_id = ? WHERE rig_id = ? AND nid = ?', [(int)rg_db()->lastInsertId(), (int)$jr['id'], (int)$x['id']]);
                }
                if (!$given) rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, created) VALUES (?,?,?,?,?)', [$newc, $mid, 'Main rig', '{}', $now]);
                rm_log(null, "rigger $mid added a jumper who named them");
                $ok = rg_consent_budget_ok($me) && rg_send_consent($me, rg_customer($mid, $newc)) ? 'named-added' : 'named-noask';
                go('v=c&id=' . $newc . '&ok=' . $ok);
            }
        }
        if ($a === 'cust_add') {
            $c = ['first' => rg_text($_POST['first'] ?? '', 40), 'last' => rg_text($_POST['last'] ?? '', 40), 'email' => trim((string)($_POST['email'] ?? '')),
                  'phone' => rg_text($_POST['phone'] ?? '', 30), 'notes' => rg_text($_POST['notes'] ?? '', 300)];
            $em = rg_email($c['email']);
            $label = rg_text($_POST['label'] ?? '', 40) ?: 'Main rig';
            $last = rg_date($_POST['repack'] ?? '');
            $count = (int)rg_q('SELECT COUNT(*) FROM rg_customers WHERE rigger_id = ?', [$mid])->fetchColumn();
            if ($c['first'] === '') $err = 'Please enter the customer\'s first name.';
            elseif ($c['email'] !== '' && $em === '') $err = 'That email address doesn\'t look right.';
            elseif (($_POST['repack'] ?? '') !== '' && $last === '') $err = 'Please pick a real repack date, not in the future.';
            elseif ($em !== '' && rg_row('SELECT id FROM rg_customers WHERE rigger_id = ? AND email = ?', [$mid, $em])) $err = 'You already have a customer with that email. Open them from your list to add another rig.';
            elseif ($count >= RG_MAX_CUSTOMERS) $err = 'You have reached the most customers we can keep for one rigger. Email suggestions@skymanuals.com and we will raise it.';
            else {
                // (looked up before the customer is saved: the list leaves out jumpers already on your customer list)
                $named = null;
                if ($em !== '') foreach (mr_for_rigger($me) as $y) if (rg_norm_email($y['email']) === $em) $named = $y;
                rg_q('INSERT INTO rg_customers (rigger_id, first, last, email, phone, notes, token, created) VALUES (?,?,?,?,?,?,?,?)',
                     [$mid, $c['first'], $c['last'], $em, $c['phone'], $c['notes'], rg_token(), $now]);
                $newc = (int)rg_db()->lastInsertId();
                // this jumper already named you in My Rig: start from the rigs they gave you (linked once they say yes),
                // not a blank rig, so they don't end up with two records of the same rig
                $newr = 0;
                if ($named && $named['rigs']) {
                    $norm = function ($t) { return strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', $t))); };
                    $given = array_slice($named['rigs'], 0, RG_MAX_RIGS_PER_CUSTOMER);
                    foreach ($given as $jr) {
                        rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, repack, created) VALUES (?,?,?,?,?,?)',
                             [$newc, $mid, $jr['label'], json_encode(rg_card_from_parts(rm_rig_parts($jr))), $jr['repack'], $now]);
                        $gid = (int)rg_db()->lastInsertId();
                        mr_q('UPDATE mr_rig_named SET rg_rig_id = ? WHERE rig_id = ? AND nid = ?', [$gid, (int)$jr['id'], (int)$named['id']]);
                        // the rig you typed is this one when it is their only rig, or the names match ("Red" and "Red Boiiiii")
                        $a1 = $norm($label); $b1 = $norm($jr['label']);
                        if (!$newr && (count($given) === 1 || ($a1 !== '' && $b1 !== '' && (strpos($b1, $a1) === 0 || strpos($a1, $b1) === 0)))) $newr = $gid;
                    }
                    rm_log(null, "rigger $mid added a jumper who named them (by email)");
                }
                if (!$newr) {
                    rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, created) VALUES (?,?,?,?,?)', [$newc, $mid, $label, '{}', $now]);
                    $newr = (int)rg_db()->lastInsertId();
                }
                if ($last !== '') {
                    rg_q('INSERT INTO rg_packs (rig_id, rigger_id, day, place, remarks, cert, seal, by_name, created) VALUES (?,?,?,?,?,?,?,?,?)',
                         [$newr, $mid, $last, rg_text($_POST['place'] ?? '', 60), rg_text($_POST['remarks'] ?? '', 60), $me['cert'], $me['seal'], $me['name'], $now]);
                    rg_sync_repack($newr);
                }
                $ok = 'added-noask';
                if ($em !== '' && !empty($_POST['ask'])) {
                    if (rg_consent_budget_ok($me)) { $ok = rg_send_consent($me, rg_customer($mid, $newc)) ? 'added-asked' : 'added-noask'; }
                    else $ok = 'added-limit';
                }
                go('v=c&id=' . $newc . '&ok=' . $ok);
            }
        }

        $c = $cid ? rg_customer($mid, $cid) : null;
        if (in_array($a, ['cust_save', 'cust_ask', 'cust_del', 'rig_add'], true) && !$c) $err = 'That customer is no longer on your list.';
        elseif ($a === 'cust_save') {
            $em = rg_email($_POST['email'] ?? '');
            $first = rg_text($_POST['first'] ?? '', 40);
            if ($first === '') $err = 'Please enter the customer\'s first name.';
            elseif (trim((string)($_POST['email'] ?? '')) !== '' && $em === '') $err = 'That email address doesn\'t look right.';
            elseif ($em !== '' && $em !== $c['email'] && rg_row('SELECT id FROM rg_customers WHERE rigger_id = ? AND email = ? AND id != ?', [$mid, $em, $cid])) $err = 'Another of your customers already has that email.';
            else {
                $changed = $em !== $c['email'];
                rg_q('UPDATE rg_customers SET first=?, last=?, email=?, phone=?, notes=?, updated=?' . ($changed ? ', consent=0, consent_at=NULL, asked_at=NULL, unsubscribed=0, share_history=0, token=?' : '') . ' WHERE id=?',
                     // A new address gets a new private link: the old one must not open the new person's page.
                     array_merge([$first, rg_text($_POST['last'] ?? '', 40), $em, rg_text($_POST['phone'] ?? '', 30), rg_text($_POST['notes'] ?? '', 300), $now], $changed ? [rg_token()] : [], [$cid]));
                if ($changed) { rg_check_moves($c['email']); rg_check_moves($em); }
                go('v=c&id=' . $cid . '&ok=saved');
            }
        } elseif ($a === 'cust_ask') {
            if ($c['email'] === '') $err = 'Add an email address first.';
            elseif ($c['consent'] == 1 && !$c['unsubscribed']) $err = 'They already said yes.';
            elseif ($c['unsubscribed']) $err = 'This customer stopped the emails, so we won\'t ask again. They can turn reminders back on from the link in any earlier email.';
            elseif ($c['asked_at'] && strtotime($c['asked_at']) > time() - 86400) $err = 'We already asked them in the last day. Try again tomorrow.';
            elseif (!rg_consent_budget_ok($me)) $err = 'You have sent the most of these emails for today. Try again tomorrow.';
            elseif (!rg_send_consent($me, $c)) $err = 'We could not send the email just now. Please try again later.';
            else go('v=c&id=' . $cid . '&ok=asked');
        } elseif ($a === 'cust_del') {
            foreach (rg_rigs_of($cid) as $g) { rg_q('DELETE FROM rg_packs WHERE rig_id = ?', [$g['id']]); rg_photos_drop($g['id']); }
            rg_q('DELETE FROM rg_rigs WHERE customer_id = ?', [$cid]);
            rg_q('DELETE FROM rg_customers WHERE id = ?', [$cid]);
            go('ok=deleted');
        } elseif ($a === 'rig_add') {
            if (count(rg_rigs_of($cid)) >= RG_MAX_RIGS_PER_CUSTOMER) $err = 'That is the most rigs we can keep for one customer.';
            else {
                $label = rg_text($_POST['label'] ?? '', 40) ?: 'Rig ' . (count(rg_rigs_of($cid)) + 1);
                rg_q('INSERT INTO rg_rigs (customer_id, rigger_id, label, card, created) VALUES (?,?,?,?,?)', [$cid, $mid, $label, '{}', $now]);
                go('v=c&id=' . $cid . '&ok=rig#rig-' . rg_db()->lastInsertId());
            }
        }

        $g = $rid ? rg_rig($mid, $rid) : null;
        if (in_array($a, ['rig_save', 'rig_del', 'pack_add', 'pack_del', 'photo_add', 'photo_del'], true) && !$g) $err = 'That rig is no longer on your list.';
        elseif ($a === 'rig_save') {
            rg_q('UPDATE rg_rigs SET label=?, card=?, aad_eol=?, updated=? WHERE id=?',
                 [rg_text($_POST['label'] ?? '', 40) ?: $g['label'], json_encode(rg_card_clean($_POST['card'] ?? [], rg_card($g))), rg_future_date($_POST['aad_eol'] ?? ''), $now, $rid]);
            rg_check_moves(rg_rig_email($g));   // a serial number may now match another rigger's record of the same rig
            rg_sync_card($rid);                  // the customer's own linked rig shows the same gear
            rg_q('UPDATE rg_rigs SET jumper_edit = \'\' WHERE id = ?', [$rid]);   // the rigger has seen the customer's change
            go('v=c&id=' . $g['customer_id'] . '&ok=saved#rig-' . $rid);
        } elseif ($a === 'rig_del') {
            rg_q('DELETE FROM rg_packs WHERE rig_id = ?', [$rid]);
            rg_photos_drop($rid);
            rg_q('DELETE FROM rg_rigs WHERE id = ?', [$rid]);
            rg_check_moves(rg_rig_email($g));
            go('v=c&id=' . $g['customer_id'] . '&ok=deleted');
        } elseif ($a === 'pack_add') {
            $d = rg_date($_POST['day'] ?? '');
            if ($d === '') $err = 'Please pick the repack date (today or earlier).';
            else {
                rg_q('INSERT INTO rg_packs (rig_id, rigger_id, day, place, remarks, cert, seal, by_name, created) VALUES (?,?,?,?,?,?,?,?,?)',
                     [$rid, $mid, $d, rg_text($_POST['place'] ?? '', 60), rg_text($_POST['remarks'] ?? '', 60),
                      rg_text($_POST['cert'] ?? $me['cert'], 30), rg_text($_POST['seal'] ?? $me['seal'], 12), rg_text($_POST['by'] ?? $me['name'], 60), $now]);
                rg_sync_repack($rid);
                go('v=c&id=' . $g['customer_id'] . '&ok=packed#rig-' . $rid);
            }
        } elseif ($a === 'photo_add') {
            $err = rg_photo_add($_FILES['photo'] ?? null, $rid, 0, 'rigger', $me['name']);
            if ($err === '') go('v=c&id=' . $g['customer_id'] . '&ok=photo#rig-' . $rid);
        } elseif ($a === 'photo_del') {
            $ph = rg_photo((int)($_POST['phid'] ?? 0));
            if ($ph && (int)$ph['rg_rig_id'] === $rid && $ph['by_who'] === 'rigger') rg_photo_del($ph);
            go('v=c&id=' . $g['customer_id'] . '&ok=deleted#rig-' . $rid);
        } elseif ($a === 'pack_del') {
            rg_q('DELETE FROM rg_packs WHERE id = ? AND rig_id = ?', [(int)($_POST['pid'] ?? 0), $rid]);
            rg_sync_repack($rid);
            go('v=c&id=' . $g['customer_id'] . '&ok=deleted#rig-' . $rid);
        }
    }
}

// ---------- pages ----------
function due_chip($days) {
    if ($days === null) return '<span class="rm-due none">No repack date</span>';
    if ($days < 0) return '<span class="rm-due over">Overdue ' . (-$days) . ' days</span>';
    return '<span class="rm-due' . ($days <= 30 ? ' warn' : '') . '">' . $days . ' days left</span>';
}
function cust_status($c) {
    if ($c['email'] === '') return '<span class="rg-st off">No email</span>';
    if ($c['unsubscribed']) return '<span class="rg-st bad">Stopped emails</span>';
    if ($c['consent'] == 1) return '<span class="rg-st ok">Reminders on</span>';
    if ($c['asked_at']) return '<span class="rg-st wait">Asked, waiting for yes</span>';
    return '<span class="rg-st off">Not asked yet</span>';
}
function f($name, $label, $val = '', $type = 'text', $extra = '') {
    return '<label>' . rm_h($label) . ' <input type="' . $type . '" name="' . $name . '" value="' . rm_h($val) . '"' . $extra . '></label>';
}

if ($me) {
    $k = '<input type="hidden" name="k" value="' . rg_csrf() . '">';
    $form = function ($a, $extra = '') use ($k) { return '<form method="post" action="/riggers/' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . rm_h(preg_replace('/(^|&)ok=[^&]*/', '', $_SERVER['QUERY_STRING'])) : '') . '">' . $k . '<input type="hidden" name="a" value="' . $a . '">' . $extra; };
    $hid = function ($n, $v) { return '<input type="hidden" name="' . $n . '" value="' . (int)$v . '">'; };
    $today = gmdate('Y-m-d');
    $nav = '<p class="rg-nav"><a href="/riggers/">Dashboard</a> &middot; <a href="/riggers/?v=sb">Service bulletins</a> &middot; <a href="/riggers/?v=profile">Profile and reminder note</a> &middot; <a href="/riggers/?v=csv">Download customers (CSV)</a></p>';
    $out = $form('signout') . '<button class="rg-link">Sign out</button></form>'
         . $form('signout_all') . '<button class="rg-link" title="Ends every signed-in device and every sign-in link not used yet">Sign out everywhere</button></form>';
    $view = '<div class="rg-top"><h1>Rigger portal</h1>' . $out . '</div>' . $nav
        . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . ' <a href="/suggest/?topic=help&amp;from=/riggers/">Get help</a></p>' : '') . $invBox;
    $mid = (int)$me['id'];

    if ($v === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="skymanuals-customers.csv"');
        $o = fopen('php://output', 'w');
        fputcsv($o, csv_safe(['First', 'Last', 'Email', 'Phone', 'Reminders', 'Rig', 'Last repack', 'Due by', 'Reserve', 'Main', 'Container', 'AAD', 'AAD end of life', 'Notes']));
        foreach (rg_rows('SELECT * FROM rg_customers WHERE rigger_id = ? ORDER BY last, first', [$mid]) as $c) {
            $st = $c['email'] === '' ? 'no email' : ($c['unsubscribed'] ? 'stopped' : ($c['consent'] == 1 ? 'on' : 'waiting'));
            $rigs = rg_rigs_of($c['id']) ?: [['label' => '', 'repack' => '', 'card' => '{}', 'aad_eol' => '']];
            foreach ($rigs as $g) {
                $cd = rg_card($g);
                $p = function ($x) use ($cd) { $y = $cd[$x] ?? []; return trim(implode(' ', array_filter([rg_part_text($y), isset($y['serial']) ? 'SN ' . $y['serial'] : '', isset($y['dom']) ? 'DOM ' . $y['dom'] : '']))); };
                fputcsv($o, csv_safe([$c['first'], $c['last'], $c['email'], $c['phone'], $st, $g['label'], $g['repack'], $g['repack'] ? rm_due($g['repack'])->format('Y-m-d') : '', $p('reserve'), $p('main'), $p('container'), $p('aad'), $g['aad_eol'], $c['notes']]));
            }
        }
        exit;
    }

    if ($v === 'sb') {
        [$sbAll, $unknown] = rgsb_scan($mid);
        $states = rgsb_states($mid);
        $chip = function ($t) { return '<span class="rm-due' . (in_array($t, ['mand', 'ad'], true) ? ' over' : ($t === 'adv' ? ' warn' : '')) . '">' . rm_h(RGSB_TYPES[$t] ?? 'Notice') . '</span>'; };
        $bk = (string)($_GET['b'] ?? '');
        if ($bk !== '' && isset($sbAll[$bk])) {
            $it = $sbAll[$bk]; $b = $it['b'];
            if (isset($_GET['sent'])) $view .= '<p class="callout">Emailed ' . (int)$_GET['sent'] . ' customer' . ((int)$_GET['sent'] === 1 ? '' : 's') . '.'
                . ((int)($_GET['skip'] ?? 0) ? ' ' . (int)$_GET['skip'] . ' ticked could not be emailed (no email, or they have not said yes to emails from you): call them instead.' : '')
                . (!empty($_GET['cap']) ? ' You reached today\'s limit of ' . RGSB_PER_DAY . ' bulletin emails; send the rest tomorrow.' : '') . '</p>';
            $view .= '<p><a href="/riggers/?v=sb">&larr; All bulletins</a></p><h2>' . rm_h($b[2]) . '</h2>'
                . '<p>' . $chip($b[4]) . ' ' . rm_h($b[1]) . ' &middot; ' . rm_h($b[0]) . ' &middot; <a href="' . rm_h($b[3]) . '" target="_blank" rel="noopener">Read the bulletin</a></p>'
                . '<p class="meta">These rigs have gear on their data card that this bulletin names. Check each one against the bulletin (serial numbers and dates often narrow it down), set where it stands, and email the customers you pick. Only customers who said yes to emails from you can be emailed; for the rest, call them.</p>'
                . $form('sb') . '<input type="hidden" name="b" value="' . rm_h($bk) . '"><div class="rg-scroll"><table class="rg-log rg-sb"><tr><th>Email</th><th>Customer and rig</th><th>Status</th><th>Note</th></tr>';
            foreach ($it['rigs'] as $x) {
                $g = $x['g']; $c = $x['c']; $gid = (int)$g['id'];
                $cur = rgsb_status_of($states, $bk, $gid); $row = $states[$bk][$gid] ?? null;
                $sel = ''; foreach (RGSB_STATUS as $sk => $sl) $sel .= '<option value="' . $sk . '"' . ($sk === $cur ? ' selected' : '') . '>' . rm_h($sl) . '</option>';
                $on = rg_customer_on($c);
                $view .= '<tr><td>' . ($on ? '<input type="checkbox" name="rig[]" value="' . $gid . '"' . ($cur === 'open' ? ' checked' : '') . ' aria-label="Email ' . rm_h($c['first']) . '">' : '<span class="meta">Call</span>') . '</td>'
                    . '<td><a href="/riggers/?v=c&amp;id=' . (int)$c['id'] . '">' . rm_h(trim($c['first'] . ' ' . $c['last'])) . '</a><br>' . rm_h($g['label']) . ' <span class="meta">(' . rm_h($x['part']) . ')</span>'
                    . (!$on ? '<br><span class="meta">' . ($c['phone'] !== '' ? rm_h($c['phone']) : 'No email consent or phone') . '</span>' : '')
                    . ($row && $row['emailed_at'] ? '<br><span class="meta">Emailed ' . rm_h(substr($row['emailed_at'], 0, 10)) . '</span>' : '') . '</td>'
                    . '<td><select name="st[' . $gid . ']" aria-label="Status">' . $sel . '</select></td>'
                    . '<td><input type="text" name="nt[' . $gid . ']" maxlength="120" value="' . rm_h($row['note'] ?? '') . '" placeholder="SN checked, booked in..." aria-label="Note"></td></tr>';
            }
            $view .= '</table></div><button class="rm-btn" name="do" value="save">Save statuses and notes</button>'
                . '<details class="rm-rig" open><summary><b>Email the ticked customers</b></summary>'
                . '<p class="meta">Your note goes first. We add the bulletin\'s title, date and link below it, and your name, loft and phone. <b>{first}</b> becomes the customer\'s first name, <b>{rig}</b> the rig name, <b>{rigger}</b> your first name. Replies come to you. A ticked rig marked "Not contacted" becomes "Contacted".</p>'
                . '<label>Your note <textarea name="msg" rows="7" maxlength="1500">' . rm_h(RGSB_MSG_DEFAULT) . '</textarea></label>'
                . '<button class="rm-btn ok" name="do" value="email">Save and email the ticked customers</button></details></form>';
        } else {
            $view .= '<h2>Service bulletins for your customers\' gear</h2>'
                . '<p class="meta">We match every bulletin in our library against the gear on your customers\' data cards. Open one to see which rigs it may apply to, keep track of each (not contacted, contacted, repair in progress, done, not affected), and email those customers in one go.</p>';
            if ($unknown) $view .= '<p class="callout">' . $unknown . ' rig' . ($unknown === 1 ? ' has' : 's have') . ' no gear on the data card we can match (typed in by hand, or empty), so bulletins can\'t be checked for ' . ($unknown === 1 ? 'it' : 'them') . '. Pick the gear from the lists on each data card.</p>';
            $rows = ['new' => '', 'old' => ''];
            foreach ($sbAll as $k => $it) {
                $b = $it['b']; $n = rgsb_counts($it, $states, $k);
                $open = $n['open'] + $n['contacted'] + $n['progress'];
                $rows[rgsb_recent($b) ? 'new' : 'old'] .= '<tr' . ($open ? '' : ' class="rg-done"') . '><td>' . rm_h($b[1]) . '<br>' . $chip($b[4]) . '</td><td><a href="/riggers/?v=sb&amp;b=' . $k . '"><b>' . rm_h($b[2]) . '</b></a><br><span class="meta">' . rm_h($b[0]) . '</span></td>'
                    . '<td>' . count($it['rigs']) . '</td><td>' . ($n['open'] ? '<b>' . $n['open'] . '</b> not contacted<br>' : '') . ($n['contacted'] ? $n['contacted'] . ' contacted<br>' : '') . ($n['progress'] ? $n['progress'] . ' in progress<br>' : '')
                    . (!$open ? '<span class="meta">All done</span>' : '') . '</td></tr>';
            }
            $head = '<div class="rg-scroll"><table class="rg-log"><tr><th>Date</th><th>Bulletin</th><th>Rigs</th><th>Where it stands</th></tr>';
            if (!$sbAll) $view .= '<p>No bulletins in our library match your customers\' gear right now.</p>';
            if ($rows['new'] !== '') $view .= '<h3>Last ' . RGSB_RECENT_YEARS . ' years</h3>' . $head . $rows['new'] . '</table></div>';
            if ($rows['old'] !== '') $view .= '<details><summary>Older bulletins</summary>' . $head . $rows['old'] . '</table></div></details>';
            $view .= '<p class="meta">Matching goes by manufacturer and model, so a bulletin listed here may not apply to a particular serial number or date. Always check the bulletin itself. The full list is on our <a href="/bulletins/">service bulletins page</a>.</p>';
        }
    } elseif ($v === 'profile') {
        $view .= '<p class="callout">Want jumpers near you to find you? <a href="/riggers/find/add/">Put your loft on the rigger locator map</a>. It is free, and as a portal rigger your listing goes live right away.</p>'
            . '<h2>Your profile</h2><p class="meta">Customers see your name, loft, city and phone in their emails. Replies to reminder emails go to ' . rm_h($me['email']) . '.</p>'
            . $form('profile') . '<div class="rg-grid">'
            . f('name', 'Your name', $me['name'], 'text', ' maxlength="60" required') . f('loft', 'Loft or business name', $me['loft'], 'text', ' maxlength="80"')
            . f('city', 'City and state', $me['city'], 'text', ' maxlength="60"') . f('phone', 'Phone (shown to customers)', $me['phone'], 'tel', ' maxlength="30"')
            . f('cert', 'Rigger certificate number', $me['cert'], 'text', ' maxlength="30"') . f('seal', 'Seal symbol', $me['seal'], 'text', ' maxlength="12"')
            . '</div>' . rg_ratings_box($me['ratings'])
            . '<label class="rg-check"><input type="checkbox" name="findable" value="1"' . ((int)($me['findable'] ?? 1) ? ' checked' : '') . '> Let jumpers find me by name, loft or city in My Rig, so they can name me as their rigger. (They see only your name, loft and city.)</label>'
            . '<h2>Your reminder note</h2><p class="meta">This note goes in every reminder, in your words. <b>{rigger}</b> becomes your first name, <b>{first}</b> the customer\'s first name, '
            . '<b>{when}</b> "due in 12 days" (or "due tomorrow", "overdue"), and <b>{rig}</b> the rig name. Web links are not allowed.</p>'
            . '<label>Note <textarea name="note" rows="6" maxlength="600">' . rm_h(trim($me['note']) !== '' ? $me['note'] : RG_NOTE_DEFAULT) . '</textarea></label>'
            . '<p class="meta">Example with your note: <i>' . nl2br(rm_h(strtr(trim($me['note']) !== '' ? $me['note'] : RG_NOTE_DEFAULT, ['{rigger}' => rg_first_name($me), '{first}' => 'Sam', '{when}' => 'due in 12 days', '{rig}' => 'Sport rig']))) . '</i></p>'
            . '<button class="rm-btn ok">Save</button> <button class="rm-btn" name="test" value="1">Save and email me a test reminder</button></form>';
    } elseif ($v === 'c' && ($c = rg_customer($mid, $id))) {
        $rigs = rg_rigs_of($c['id']);
        $view .= '<p><a href="/riggers/">&larr; All customers</a></p><h2>' . rm_h(trim($c['first'] . ' ' . $c['last'])) . ' ' . cust_status($c) . '</h2>';
        if ($c['email'] !== '' && !$c['unsubscribed'] && $c['consent'] != 1) {
            $view .= '<p class="meta">' . ($c['asked_at'] ? 'We asked on ' . rm_h(substr($c['asked_at'], 0, 10)) . '. They get no reminders until they tap yes in that email.' : 'They get no reminders until you ask and they say yes.') . '</p>'
                . $form('cust_ask', $hid('cid', $c['id'])) . '<button class="rm-btn">' . ($c['asked_at'] ? 'Ask again' : 'Email them to ask') . '</button></form>';
        }
        foreach ($rigs as $g) {
            $card = rg_card($g);
            $days = rg_days_left($g);
            $packs = rg_packs($g['id']);
            $eol = $g['aad_eol'] ? (int)floor((strtotime($g['aad_eol']) - strtotime($today)) / 86400) : null;
            $view .= '<div class="rm-rig" id="rig-' . (int)$g['id'] . '"><h3>' . rm_h($g['label']) . ' ' . due_chip($days) . '</h3>'
                . ($g['repack'] ? '<p>Last repack <b>' . rm_h($g['repack']) . '</b>, due by <b>' . rm_h(rm_fmt(rm_due($g['repack']))) . '</b></p>'
                    . (!$packs ? '<p class="meta">This date came from ' . rm_h($c['first']) . '\'s own records. Record your repack below once you pack it.</p>' : '') : '<p class="meta">No repack recorded yet. Record one below to start reminders.</p>')
                . (function () use ($g, $c) {
                    $pz = rg_rig_paused($g);
                    if ($pz) return '<p class="callout rm-err">' . rm_h($c['first']) . ' told us on ' . rm_h($pz[1]) . ' that this rig is now packed by another rigger. Your reminders to ' . rm_h($c['first']) . ' for it are paused. Log a repack here and they pick up again.</p>';
                    $n = rg_newer_elsewhere($g);
                    return $n !== '' ? '<p class="callout">Repacked by another rigger on <b>' . rm_h($n) . '</b>. Your reminders carry on unless ' . rm_h($c['first']) . ' tells us the rig moved.</p>' : '';
                })()
                . ((string)($g['jumper_edit'] ?? '') !== '' ? (function () use ($g, $c) { $j = array_pad(explode('|', $g['jumper_edit'], 2), 2, ''); return '<p class="callout">' . rm_h($c['first']) . ' changed the gear on ' . rm_h($j[0]) . ': ' . rm_h($j[1]) . '. Check it against the rig next time you have it; saving the data card clears this note.</p>'; })() : '')
                . ($eol !== null && $eol <= 183 ? '<p class="callout rm-err">AAD end of life ' . ($eol < 0 ? 'passed on ' : 'is ') . rm_h($g['aad_eol']) . '.</p>' : '')
                . '<h4>Record a repack</h4>' . $form('pack_add', $hid('rid', $g['id'])) . '<div class="rg-grid">'
                . f('day', 'Date', $today, 'date', ' max="' . $today . '" required') . f('place', 'Place', $me['city'], 'text', ' maxlength="60"')
                . f('remarks', 'Remarks (for example I+R, A.I.R., new loop)', '', 'text', ' maxlength="60"') . f('cert', 'Certificate number', $me['cert'], 'text', ' maxlength="30"')
                . f('seal', 'Seal', $me['seal'], 'text', ' maxlength="12"') . f('by', 'Rigger', $me['name'], 'text', ' maxlength="60"')
                . '</div><button class="rm-btn ok">Save repack</button></form>';
            $view .= '<details' . ($packs ? '' : ' open') . '><summary>Data card</summary>' . $form('rig_save', $hid('rid', $g['id']))
                . f('label', 'Rig name', $g['label'], 'text', ' maxlength="40"') . '<table class="rg-card"><tr><th></th>';
            foreach (RG_FIELDS as $fn => $fl) $view .= '<th>' . rm_h($fl) . '</th>';
            $view .= '</tr>';
            foreach (RG_PARTS as $p => $pl) {
                $view .= '<tr><th>' . rm_h($pl) . '</th>';
                foreach (RG_FIELDS as $fn => $fl) $view .= ($fn === 'size' && !in_array($p, RG_SIZED, true)) ? '<td></td>'
                    : ($fn === 'mfr' ? '<td>' . rg_maker_select($p, (string)($card[$p]['mfr'] ?? ''), (string)($card[$p]['mfr_other'] ?? ''), $pl . ' ' . $fl) . '</td>' : '<td><input type="text" name="card[' . $p . '][' . $fn . ']" maxlength="60" aria-label="' . rm_h($pl . ' ' . $fl) . '"' . ($fn === 'model' ? ' data-model-for="' . $p . '" autocomplete="off"' . (($dl = rm_model_list_id($p, (string)($card[$p]['mfr'] ?? ''))) !== '' ? ' list="' . $dl . '"' : '') : '') . ' value="' . rm_h($card[$p][$fn] ?? '') . '" placeholder="' . ($fn === 'dom' ? 'Date of manufacture (MM/YYYY)' : ($fn === 'size' ? 'sq ft' : rm_h($fl))) . '"></td>');
                $view .= '</tr>';
            }
            $view .= '</table>' . rm_model_lists() . f('aad_eol', 'AAD end of life or next service (optional)', $g['aad_eol'], 'date') . '<button class="rm-btn">Save data card</button></form></details>';
            $photos = rg_photos($g['id']);
            $view .= '<details' . ($photos ? ' open' : '') . '><summary>Data card photos (' . count($photos) . ')</summary>'
                . rg_photo_grid($photos, function ($i) { return '/riggers/?photo=' . $i; }, function ($ph) use ($form, $hid, $g) {
                    return $ph['by_who'] === 'rigger' ? $form('photo_del', $hid('rid', $g['id']) . $hid('phid', $ph['id'])) . '<button class="rg-link">Remove</button></form>' : ''; })
                . (count($photos) < RG_PHOTO_MAX ? str_replace('<form method="post"', '<form method="post" enctype="multipart/form-data"', $form('photo_add', $hid('rid', $g['id'])))
                    . '<label>Add a photo of the data card <input type="file" name="photo" accept="image/*" data-shrink required></label><button class="rm-btn">Upload photo</button></form>' : '')
                . '<p class="meta">' . rm_h($c['first']) . ' sees these photos too, and can add their own. Photos you add, you can remove.</p></details>';
            $view .= '<details' . ($packs ? ' open' : '') . '><summary>Pack log (' . count($packs) . ')</summary>';
            if ($packs) {
                $view .= '<div class="rg-scroll"><table class="rg-log"><tr><th>Date</th><th>Place</th><th>Certificate and seal</th><th>Rigger</th><th>Remarks</th><th></th></tr>';
                foreach ($packs as $p) $view .= '<tr><td>' . rm_h($p['day']) . '</td><td>' . rm_h($p['place']) . '</td><td>' . rm_h(trim($p['cert'] . ' ' . $p['seal'])) . '</td><td>' . rm_h($p['by_name']) . '</td><td>' . rm_h($p['remarks']) . '</td><td>'
                    . $form('pack_del', $hid('rid', $g['id']) . $hid('pid', $p['id'])) . '<button class="rg-link">Delete</button></form></td></tr>';
                $view .= '</table></div>';
            } else $view .= '<p class="meta">Nothing logged yet. You can add older entries from their paper data card with an earlier date.</p>';
            $same = rg_same_rigs($g);
            if ($same && $c['share_history']) {
                $all = rg_shared_packs($g);
                $view .= '<h4>Full pack history, all riggers</h4><p class="meta">' . rm_h($c['first']) . ' shares the full history of this rig (container SN ' . rm_h(trim((string)($card['container']['serial'] ?? ''))) . ') with you.</p>'
                    . '<div class="rg-scroll"><table class="rg-log"><tr><th>Date</th><th>Place</th><th>Certificate and seal</th><th>Rigger</th><th>Remarks</th></tr>';
                foreach ($all as $p) $view .= '<tr><td>' . rm_h($p['day']) . '</td><td>' . rm_h($p['place']) . '</td><td>' . rm_h(trim($p['cert'] . ' ' . $p['seal'])) . '</td><td>' . rm_h($p['by_name']) . '</td><td>' . rm_h($p['remarks']) . '</td></tr>';
                $view .= '</table></div>';
            } elseif ($same) {
                $view .= '<p class="meta">Other riggers on SkyManuals also pack this rig (same container serial). ' . rm_h($c['first']) . ' can share the full pack history with you from their own page.</p>';
            }
            $view .= '</details><details><summary>Remove this rig</summary>' . $form('rig_del', $hid('rid', $g['id'])) . '<button class="rm-btn stop">Remove ' . rm_h($g['label']) . ' and its pack log</button></form></details></div>';
        }
        if (count($rigs) < RG_MAX_RIGS_PER_CUSTOMER) $view .= '<details class="rm-rig"><summary><b>+ Add another rig</b></summary>' . $form('rig_add', $hid('cid', $c['id'])) . f('label', 'Rig name', '', 'text', ' maxlength="40" placeholder="Wingsuit rig, Tandem 2..."') . '<button class="rm-btn ok">Add rig</button></form></details>';
        $view .= '<h3>Customer details</h3>' . $form('cust_save', $hid('cid', $c['id'])) . '<div class="rg-grid">'
            . f('first', 'First name', $c['first'], 'text', ' maxlength="40" required') . f('last', 'Last name', $c['last'], 'text', ' maxlength="40"')
            . f('email', 'Email', $c['email'], 'email', ' maxlength="120"') . f('phone', 'Phone', $c['phone'], 'tel', ' maxlength="30"') . '</div>'
            . f('notes', 'Private notes (only you see these)', $c['notes'], 'text', ' maxlength="300"')
            . '<p class="meta">Changing the email turns reminders off until they say yes again at the new address.</p><button class="rm-btn">Save</button></form>'
            . '<details><summary>Delete this customer</summary><p class="meta">Removes them, their rigs and pack logs from your list. Their emails stop.</p>' . $form('cust_del', $hid('cid', $c['id'])) . '<button class="rm-btn stop">Delete ' . rm_h($c['first']) . '</button></form></details>';
    } else {
        $q = rg_text($_GET['q'] ?? '', 60);
        $custs = rg_rows('SELECT * FROM rg_customers WHERE rigger_id = ? ORDER BY lower(last), lower(first)', [$mid]);
        $allRigs = rg_rows('SELECT * FROM rg_rigs WHERE rigger_id = ?', [$mid]);
        $byC = [];
        foreach ($allRigs as $g) $byC[$g['customer_id']][] = $g;
        $cById = [];
        foreach ($custs as $c) $cById[$c['id']] = $c;
        $soon = [];
        foreach ($allRigs as $g) { $d = rg_days_left($g); if ($d !== null && $d <= 45 && !rg_rig_paused($g)) $soon[] = [$d, $g]; }
        usort($soon, function ($x, $y) { return $x[0] <=> $y[0]; });
        $on = 0; foreach ($custs as $c) if ($c['consent'] == 1 && !$c['unsubscribed'] && $c['email'] !== '') $on++;
        $view .= '<p>Hi ' . rm_h(rg_first_name($me)) . '. You have <b>' . count($custs) . '</b> customers and <b>' . count($allRigs) . '</b> rigs. <b>' . $on . '</b> customers get reminders.</p>';
        $at = rgsb_attention($me, $allRigs, $custs);
        $items = [];
        if ($at['mand']) $items[] = '<li><a href="/riggers/?v=sb"><b>' . $at['mand'] . ' mandatory bulletin' . ($at['mand'] === 1 ? '' : 's') . '</b></a> or airworthiness directive' . ($at['mand'] === 1 ? '' : 's') . ' with ' . $at['mand_rigs'] . ' customer rig' . ($at['mand_rigs'] === 1 ? '' : 's') . ' not marked done or not affected</li>';
        elseif ($at['recent']) $items[] = '<li><a href="/riggers/?v=sb">' . $at['recent'] . ' recent bulletin' . ($at['recent'] === 1 ? '' : 's') . '</a> that may apply to customer rigs</li>';
        if ($at['overdue']) $items[] = '<li><b>' . $at['overdue'] . ' rig' . ($at['overdue'] === 1 ? '' : 's') . '</b> past the 180-day repack date</li>';
        if ($at['aad']) $items[] = '<li><b>' . $at['aad'] . ' AAD' . ($at['aad'] === 1 ? '' : 's') . '</b> at end of life or due for service within 60 days (from the dates on your data cards)</li>';
        if ($at['unknown']) $items[] = '<li>' . $at['unknown'] . ' rig' . ($at['unknown'] === 1 ? '' : 's') . ' with no gear we can match, so bulletins can\'t be checked: pick the gear on the data card</li>';
        if ($at['no_yes']) $items[] = '<li>' . $at['no_yes'] . ' customer' . ($at['no_yes'] === 1 ? ' has' : 's have') . ' not said yes to emails yet, so reminders and bulletin alerts can\'t reach them</li>';
        if ($items) $view .= '<div class="rm-rig rg-attn"><h2>Needs your attention</h2><ul>' . implode('', $items) . '</ul></div>';
        $named = mr_for_rigger($me);
        if ($named) {
            $view .= '<h2>Jumpers who named you as their rigger</h2><p class="meta">They picked you in My Rig, for the rigs shown. Add them and you get a data card for each of those rigs with their gear and repack date, and we email them once to ask if they want repack reminders from you.</p><table class="rg-log">';
            foreach ($named as $x) $view .= '<tr><td>' . rm_h($x['name'] !== 'there' ? $x['name'] : '') . '</td><td><a href="mailto:' . rm_h($x['email']) . '">' . rm_h($x['email']) . '</a></td>'
                . '<td>' . ($x['rigs'] ? 'For: ' . rm_h(implode(', ', array_column($x['rigs'], 'label'))) : '<span class="meta">No rigs picked yet</span>') . '</td><td>'
                . $form('named_add') . '<input type="hidden" name="nid" value="' . (int)$x['id'] . '"><button class="rm-btn ok">Add as customer</button></form> '
                . $form('named_hide') . '<input type="hidden" name="nid" value="' . (int)$x['id'] . '"><button class="rm-link">Not my customer</button></form></td></tr>';
            $view .= '</table>';
        }
        $view .= '<h2>Due in the next 45 days</h2>';
        if (!$soon) $view .= '<p class="meta">Nothing due soon.</p>';
        else {
            $view .= '<table class="rg-log"><tr><th>Customer</th><th>Rig</th><th>Due by</th><th></th></tr>';
            foreach ($soon as $s) { $g = $s[1]; $c = $cById[$g['customer_id']] ?? null; if (!$c) continue;
                $view .= '<tr><td><a href="/riggers/?v=c&amp;id=' . (int)$c['id'] . '">' . rm_h(trim($c['first'] . ' ' . $c['last'])) . '</a></td><td>' . rm_h($g['label']) . '</td><td>' . rm_h(rm_due($g['repack'])->format('M j, Y')) . '</td><td>' . due_chip($s[0]) . '</td></tr>'; }
            $view .= '</table>';
        }
        $view .= '<h2>Add a customer</h2>' . ($named ? '<p class="meta">Is your customer in "Jumpers who named you" above? Use "Add as customer" there, so you share the rigs they already keep instead of making new ones.</p>' : '')
            . '<details class="rm-rig"' . (!$custs ? ' open' : '') . '><summary><b>+ New customer</b></summary>' . $form('cust_add') . '<div class="rg-grid">'
            . f('first', 'First name', '', 'text', ' maxlength="40" required') . f('last', 'Last name', '', 'text', ' maxlength="40"')
            . f('email', 'Email', '', 'email', ' maxlength="120"') . f('phone', 'Phone', '', 'tel', ' maxlength="30"')
            . f('label', 'Rig name', 'Main rig', 'text', ' maxlength="40"') . f('repack', 'Last reserve repack (optional)', '', 'date', ' max="' . $today . '"')
            . f('place', 'Place of that repack', $me['city'], 'text', ' maxlength="60"') . f('remarks', 'Remarks', '', 'text', ' maxlength="60" placeholder="I+R"')
            . '</div>' . f('notes', 'Private notes (only you see these)', '', 'text', ' maxlength="300"')
            . '<label class="rg-check"><input type="checkbox" name="ask" value="1" checked> Email them to ask if they want repack reminders from you (they get nothing else until they say yes)</label>'
            . '<button class="rm-btn ok">Add customer</button></form><p class="meta">You can fill in the full data card and older pack log entries on the next screen.</p></details>';
        $view .= '<h2>Your customers</h2><form method="get" action="/riggers/" class="rg-search"><label>Search <input type="search" name="q" value="' . rm_h($q) . '" maxlength="60" placeholder="Name, email or rig"></label> <button class="rm-btn">Find</button></form>';
        $shown = 0;
        $rows = '';
        foreach ($custs as $c) {
            $rl = $byC[$c['id']] ?? [];
            $hay = strtolower($c['first'] . ' ' . $c['last'] . ' ' . $c['email'] . ' ' . implode(' ', array_column($rl, 'label')) . ' ' . implode(' ', array_map(function ($g) { return rg_card_summary(rg_card($g)); }, $rl)));
            if ($q !== '' && strpos($hay, strtolower($q)) === false) continue;
            $next = null;
            foreach ($rl as $g) { $d = rg_days_left($g); if ($d !== null && ($next === null || $d < $next)) $next = $d; }
            $rows .= '<tr><td><a href="/riggers/?v=c&amp;id=' . (int)$c['id'] . '">' . rm_h(trim($c['first'] . ' ' . $c['last'])) . '</a></td><td>' . cust_status($c) . '</td><td>' . count($rl) . '</td><td>' . ($rl ? due_chip($next) : '') . '</td></tr>';
            $shown++;
        }
        $view .= $shown ? '<table class="rg-log"><tr><th>Customer</th><th>Reminders</th><th>Rigs</th><th>Next due</th></tr>' . $rows . '</table>' : '<p class="meta">' . ($q !== '' ? 'No customers match.' : 'No customers yet. Add your first one above.') . '</p>';
    }
} else {
    // signed out
    $t = (string)($_GET['login'] ?? '');
    $view = '<h1>Rigger portal</h1>' . ($msg ? '<p class="callout">' . rm_h($msg) . '</p>' : '') . ($err ? '<p class="callout rm-err">' . rm_h($err) . ' <a href="/suggest/?topic=help&amp;from=/riggers/">Get help</a></p>' : '') . $invBox;
    if ($t !== '' && !$post) {
        $view .= rg_login_valid($t)
            ? '<div class="rm-rig rm-new"><h2>Sign in</h2><form method="post" action="/riggers/"><input type="hidden" name="a" value="login"><input type="hidden" name="t" value="' . rm_h($t) . '"><button class="rm-btn ok">Sign me in</button></form></div>'
            : '<p class="callout rm-err">That sign-in link has expired or was already used. Enter your email below for a new one. Still stuck? <a href="/suggest/?topic=help&amp;from=/riggers/">Get help</a>.</p>';
    }
    $view .= '<p>A free tool for parachute riggers. Keep your customers, their rigs and every repack in one place, and let SkyManuals.com email them a friendly reminder, with your name and your note, 30 days, 7 days and 1 day before each reserve repack is due.</p>'
        . '<ul><li><b>Digital data card</b> for each rig: reserve, harness and container, and AAD, with serial numbers, dates of manufacture and the full pack log.</li>'
        . '<li><b>Your name on every reminder.</b> Replies come straight to you.</li>'
        . '<li><b>Customers say yes first.</b> When you add someone, they get one email asking if they want reminders, and nothing else unless they say yes. Every email has a one-click way to stop.</li>'
        . '<li><b>Due-soon list</b> so you can see who is coming up, and a spreadsheet download of everything any time.</li>'
        . '<li><b>Free.</b> No ads, no selling of your customer list. Your customers are yours: only you see them.</li></ul>'
        . '<p class="meta">The paper data card that stays with the rig is still the official record. This is your copy and your customers\' reminder service.</p>'
        . '<div class="rg-two"><div class="rm-rig"><h2>Sign in</h2><form method="post" action="/riggers/"><input type="hidden" name="a" value="signin">'
        . f('email', 'Email', '', 'email', ' maxlength="120" required autocomplete="email"') . '<button class="rm-btn ok">Email me a sign-in link</button></form>'
        . '<p class="meta">No password to remember: we email you a link that signs you in on this device for 24 hours.</p></div>'
        . '<div class="rm-rig" id="signup"><h2>Sign up</h2><form method="post" action="/riggers/"><input type="hidden" name="a" value="signup">'
        . f('name', 'Your name', '', 'text', ' maxlength="60" required autocomplete="name"') . f('email', 'Email', rg_email($_GET['join'] ?? ''), 'email', ' maxlength="120" required autocomplete="email"')
        . f('loft', 'Loft or business name', '', 'text', ' maxlength="80"') . f('city', 'City and state', '', 'text', ' maxlength="60"')
        . f('phone', 'Phone (shown to your customers)', '', 'tel', ' maxlength="30"') . f('cert', 'Rigger certificate number', '', 'text', ' maxlength="30" required')
        . f('seal', 'Seal symbol', '', 'text', ' maxlength="12"') . rg_ratings_box('')
        . '<label class="rm-hp" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '<label class="rg-check"><input type="checkbox" name="agree" value="1" required> I hold a current parachute rigger certificate.</label>'
        . '<button class="rm-btn ok">Sign up</button></form><p class="meta">We check every rigger by hand before the account opens. See our <a href="/privacy/">privacy page</a>.</p></div></div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Rigger Portal: Repack Reminders for Your Customers | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/riggers/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="A free tool for parachute riggers: digital data cards, pack logs and repack reminders sent to your customers with your name on them.">
<meta property="og:url" content="https://www.skymanuals.com/riggers/">
<meta property="og:type" content="website">
<meta property="og:title" content="Rigger Portal: Repack Reminders for Your Customers | Sky Manuals">
<meta property="og:description" content="A free tool for parachute riggers: digital data cards, pack logs and repack reminders sent to your customers with your name on them.">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="https://www.skymanuals.com/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="https://www.skymanuals.com/media/twitter.jpg">

<meta http-equiv="Content-Security-Policy" content="
		base-uri 'none';
		child-src 'none';
		connect-src;
		default-src 'none';
		font-src 'self';
		form-action 'self';
		frame-src 'none';
		img-src 'self' data: blob:;
		manifest-src 'none';
		media-src 'self';
		object-src 'none';
		script-src 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef' 'unsafe-inline';
		script-src-elem 'nonce-6deb3689-77e5-45aa-96dc-9c00b8c91cef';
		script-src-attr 'none';
		style-src 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171' 'unsafe-inline';
		style-src-elem 'nonce-8833aaad-f004-4fd9-88b6-bc3e6ded9171';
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
</main>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/foot.html'); ?>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">document.addEventListener("change",function(e){var s=e.target,m;if(s.tagName!=="SELECT"||!(m=(s.name||"").match(/^(?:parts|card)\[(\w+?)\](?:\[mfr\])?$/)))return;var i=s.form&&s.form.querySelector('[data-model-for="'+m[1]+'"]');if(!i)return;var o=s.options[s.selectedIndex],dl=o&&o.getAttribute("data-dl");if(!dl&&o){var mk=o.value.indexOf("mk:")===0?o.value.slice(3):o.value;[].forEach.call(document.querySelectorAll('datalist[id^="rmm-'+m[1]+'-"]'),function(d){if(d.getAttribute("data-mk")===mk)dl=d.id;});}if(dl)i.setAttribute("list",dl);else i.removeAttribute("list");});</script>
<script nonce="6deb3689-77e5-45aa-96dc-9c00b8c91cef">document.addEventListener("change",function(e){var i=e.target;if(!i.matches||!i.matches("input[data-shrink]")||!i.files||!i.files[0]||!window.DataTransfer)return;
    var f=i.files[0];if(!/^image\//.test(f.type)||f.size<1500000)return;var u=URL.createObjectURL(f),m=new Image();m.onload=function(){var k=Math.min(1,2000/Math.max(m.width,m.height)),c=document.createElement("canvas");
    c.width=Math.round(m.width*k);c.height=Math.round(m.height*k);c.getContext("2d").drawImage(m,0,0,c.width,c.height);URL.revokeObjectURL(u);c.toBlob(function(b){if(!b)return;var d=new DataTransfer();
    d.items.add(new File([b],"card.jpg",{type:"image/jpeg"}));i.files=d.files;},"image/jpeg",0.85);};m.src=u;});</script>

</body>
</html>
