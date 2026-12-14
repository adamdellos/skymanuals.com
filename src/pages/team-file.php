<?php
// /winds/demo/team/file.php?b=ID&f=FILE : a team briefing's uploaded PDF or photo, for anyone with the team link.
require '/home/skymanuals/reminders/teams.php';
$b = tb_get((string)($_GET['b'] ?? ''));
$fid = (string)($_GET['f'] ?? '');
$f = ($b && preg_match('/^[a-f0-9]{20}$/', $fid)) ? tb_q('SELECT * FROM team_files WHERE id = ? AND brief_id = ?', [$fid, $b['id']])->fetch(PDO::FETCH_ASSOC) : null;
$path = $f ? tb_dir() . '/' . $f['id'] : '';
if (!$f || !is_file($path)) { http_response_code(404); header('Content-Type: text/plain'); exit('Not found'); }
$types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
header('Content-Type: ' . $types[$f['kind']]);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9 ._()-]/', '_', $f['name']) . '.' . $f['kind'] . '"');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('Content-Security-Policy: sandbox');   // an uploaded PDF can't run anything on this site
readfile($path);
