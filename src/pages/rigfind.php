<?php
// /riggers/find/ : the rigger locator. Riggers who listed themselves (confirmed and approved), plus every dropzone
// as an "ask about rigging" pin. The listings come from server/reminders/locator.php; the map is rigfind.js.
require '/home/skymanuals/reminders/locator.php';
header('Cache-Control: no-cache');   // a listing approved or removed shows at once
const RL_UNC = '/*UNC_JSON*/';   // unclaimed business listings (src/riggers-unclaimed.json), written by src/build.py
$rl = []; $ru = [];
try { $rl = rl_public(); } catch (Throwable $e) { $rl = []; }
try { $ru = rl_unc_public(json_decode(RL_UNC, true) ?: []); } catch (Throwable $e) { $ru = []; }
$n = count($rl);
$states = [];
foreach ($rl as $r) $states[$r['state']] = 1;
$view = '<h1>Find a Parachute Rigger Near You</h1>'
    . '<p>Need a reserve repack, an AAD service, a repair or a service bulletin inspection? <b>Blue pins</b> are FAA-certificated riggers who listed themselves here; we check each one against their certificate. '
    . ($ru ? '<b>Orange dots</b> are rigging businesses we added from their own websites; they have not claimed their listing yet, so call to check. ' : '')
    . '<b>Grey dots</b> are dropzones: most have a rigger on the field or can point you to one, so call ahead.</p>'
    . '<div id="rl-tools" class="hidden"><input id="rl-q" type="search" placeholder="Town, ZIP code or address" aria-label="Find riggers near a place"><button id="rl-go" type="button">Search</button>'
    . '<button id="rl-near" type="button">Near me</button><select id="rl-svc" aria-label="Service"><option value="">Any service</option>'
    . implode('', array_map(function ($s) { return '<option>' . rm_h($s) . '</option>'; }, RL_SERVICES)) . '</select>'
    . '<label class="rl-dzt"><input type="checkbox" id="rl-dz" checked> Show dropzones</label></div>'
    . '<div id="rl-map" role="region" aria-label="Map of riggers and dropzones"></div>'
    . '<p id="rl-status" class="meta" aria-live="polite">' . ($n ? $n . ' rigger' . ($n === 1 ? '' : 's') . ' listed in ' . count($states) . ' state' . (count($states) === 1 ? '' : 's') . '.' : 'No riggers have listed yet. Be the first!') . '</p>'
    . '<div id="rl-list"></div>'
    . '<div class="rm-box rl-cta"><h2>Are you a rigger?</h2><p>Put your loft on the map for free, so jumpers near you can find you. <a class="rm-btn ok" href="/riggers/find/add/">List my rigging services</a></p>'
    . '<p class="meta">Already listed? <a href="/riggers/find/add/">Update or remove your listing</a>. Riggers can also keep customer data cards and send repack reminders in the free <a href="/riggers/">rigger portal</a>.</p></div>'
    . '<script type="application/json" id="rl-data">' . json_encode($rl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>'
    . '<script type="application/json" id="rl-unc">' . json_encode($ru, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
?>
<!-- RIGFIND_BODY -->
