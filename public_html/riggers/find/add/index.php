<?php $_smn = ['6deb3689-77e5-45aa-96dc-9c00b8c91cef' => bin2hex(random_bytes(16)), '8833aaad-f004-4fd9-88b6-bc3e6ded9171' => bin2hex(random_bytes(16))]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>
<?php
// /riggers/find/add/ : riggers list themselves on the rigger locator, and later update or remove the listing.
// New listings: we email a confirm link (?k=), then the site owner checks the certificate and approves.
// A rigger signed in to the rigger portal (already approved) is listed at once and can edit without a link.
// Every change is a POST from this site; the link only shows a button, since mail scanners open links.
require '/home/skymanuals/reminders/locator.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // the address can hold a manage key
const RL_DZS = '{"Alaska Skydive Center (Palmer, AK)": [61.595, -149.0886], "Skydive Alabama (Vinemont, AL)": [34.26826, -86.86099], "Skydive The Gulf (Elberta, AL)": [30.4262, -87.5367], "Paradise Valley Skydiving (Clarksville, AR)": [35.4698, -93.4338], "Skydive Fayetteville (Fayetteville, AR)": [36.00508, -94.16993], "Skydive Arizona (Eloy, AZ)": [32.80405, -111.58194], "Skydive Buckeye (Buckeye, AZ)": [33.42253, -112.68623], "Skydive Marana (Marana, AZ)": [32.41072, -111.22038], "Skydive Phoenix (Maricopa, AZ)": [33.05382, -112.17687], "Bay Area Skydiving (Byron, CA)": [37.83516, -121.63264], "GoJump Oceanside (Oceanside, CA)": [33.21715, -117.35231], "iSkydive America – Los Angeles (Oxnard, CA)": [34.20841, -119.07928], "NorCal Skydiving (Cloverdale, CA)": [38.77597, -122.99242], "Pacific Coast Skydiving (San Diego, CA)": [32.57162, -116.99328], "Porterville Training Facility (Porterville, CA)": [36.03048, -119.05868], "Silicon Valley Skydiving (San Martin, CA)": [37.07866, -121.59886], "SkyDance SkyDiving (Davis, CA)": [38.57939, -121.85694], "Skydive California (Tracy, CA)": [37.73125, -121.33523], "Skydive Elsinore (Lake Elsinore, CA)": [33.63149, -117.29576], "Skydive Golden Gate (Novato, CA)": [38.14171, -122.55808], "Skydive Monterey Bay (Marina, CA)": [36.68153, -121.76167], "Skydive Perris (Perris, CA)": [33.76464, -117.219], "Skydive San Joaquin Valley (Bakersfield, CA)": [35.09577, -119.07503], "Skydive Santa Barbara, LLC (Lompoc, CA)": [34.66562, -120.4675], "Skydive Surfcity-Santa Cruz (Watsonville, CA)": [36.95477, -121.7847], "High Sky Adventure Parachute Club (Penrose, CO)": [38.43376, -105.10256], "Mile-Hi Skydiving Center, Inc. (Longmont, CO)": [40.1643, -105.16373], "Skydive Colorado (Limon, CO)": [39.33962, -103.69099], "Skydive Colorado Springs (Penrose, CO)": [38.43205, -105.10337], "Connecticut Parachutists, Inc. (Ellington, CT)": [41.92542, -72.45711], "Skydive Danielson (Danielson, CT)": [41.81974, -71.90096], "Florida Skydive (Coleman, FL)": [28.80487, -82.0678], "iSkydive America – Miami (Homestead, FL)": [25.49923, -80.55424], "Jump Florida Skydiving (Lake Wales, FL)": [27.89605, -81.61935], "Skydive Amelia Island (Fernandina Beach, FL)": [30.61708, -81.46777], "Skydive City Zephyrhills (Zephyrhills, FL)": [28.22814, -82.15592], "Skydive DeLand, Inc. (DeLand, FL)": [29.06373, -81.27934], "Skydive Emerald Coast (DeFuniak Springs, FL)": [30.4693, -87.5474], "Skydive Key West (Summerland Key, FL)": [24.64875, -81.57981], "Skydive Palatka (Palatka, FL)": [29.66074, -81.68243], "Skydive Palm Beach (Pahokee, FL)": [26.78503, -80.69336], "Skydive Panama City (Bonifay, FL)": [30.84948, -85.60415], "Skydive Sebastian (Sebastian, FL)": [27.81323, -80.49558], "Skydive Space Center (Titusville, FL)": [28.6206, -80.83207], "Skydive Spaceland-Clewiston (Clewiston, FL)": [26.73563, -81.04807], "Skydive SW Florida Club (Punta Gorda, FL)": [26.96756, -81.91532], "Jump Georgia Skydiving (Sylvania, GA)": [32.64971, -81.59237], "Skydive Atlanta (Thomaston, GA)": [32.95181, -84.26261], "Skydive Georgia (Cedartown, GA)": [34.01869, -85.14647], "Skydive Monroe (Monroe, GA)": [33.78252, -83.6928], "Skydive The Farm (Cedartown, GA)": [34.01869, -85.14647], "Big Island Gravity, LLC (Hawii, HI)": [20.26519, -155.85994], "GoJump Hawaii (Waialua, HI)": [21.65357, -158.2063], "Maui Skydiving (Hana, HI)": [20.79521, -156.01477], "Des Moines Skydivers (Knoxville, IA)": [41.2967, -93.11054], "Skydive Iowa (Brooklyn, IA)": [41.74583, -92.40935], "DZONE Skydiving - Boise (Parma, ID)": [43.77864, -116.93548], "Skydive Skydown (Caldwell, ID)": [43.64186, -116.63578], "Chicagoland Skydiving Center (Rochelle, IL)": [41.893, -89.07829], "Mid-America Sport Parachute Club (Taylorville, IL)": [39.53712, -89.32608], "SEMO Skydiving (Cairo, IL)": [37.06238, -89.22115], "Skydive Chicago, Inc. (Ottawa, IL)": [41.39978, -88.79392], "Blue Skies Skydiving Club (Terre Haute, IN)": [39.45981, -87.30313], "Skydive Indianapolis (Frankfort, IN)": [40.27616, -86.56273], "Kansas State University Parachute Club (Abilene, KS)": [38.90646, -97.23309], "Skydive Kentucky (Elizabethtown, KY)": [37.686, -85.92503], "Cloud Chasers (Slidell, LA)": [30.34447, -89.82303], "Jumptown/MSPC, Inc. (Orange, MA)": [42.57013, -72.28861], "Pepperell Skydiving Center (Pepperell, MA)": [42.69862, -71.55006], "Skydive Chesapeake (Ridgely, MD)": [38.96853, -75.84999], "Skydive Coastal Maine (Biddeford, ME)": [43.46391, -70.47289], "Skydive New England (Lebanon, ME)": [43.37508, -70.92923], "iSkydive America – Charlevoix (Charlevoix, MI)": [45.30328, -85.26853], "iSkydive America – Detroit (Fowlerville, MI)": [42.71449, -84.05732], "Midwest Freefall Sport Parachute Club, Inc. (Ray, MI)": [42.76011, -82.94137], "Skydive Broncos at Western Michigan University (Michigan City, MI)": [42.16967, -84.2628], "Skydive Tecumseh (Jackson, MI)": [42.16967, -84.2628], "Skydive Adventures (Luverne, MN)": [43.623, -96.21443], "Skydive Northstar (Waseca, MN)": [44.07346, -93.55294], "Flight Providers LLC (Bolivar, MO)": [37.59821, -93.3495], "Ozark Skydive Center (Miller, MO)": [37.23175, -93.92901], "Skydive STL (Sullivan, MO)": [38.23152, -91.16443], "DZONE Skydiving - Bozeman (Three Forks, MT)": [45.88556, -111.56285], "Meadow Peak Skydiving (Marion, MT)": [48.09808, -114.85294], "Skydive Glacier Country LLC (Kalispell, MT)": [48.17857, -114.30374], "Skydive Missoula (Stevensville, MT)": [46.31304, -114.3101], "Crystal Coast Skydiving (Beaufort, NC)": [34.73407, -76.65439], "Piedmont Skydiving (Salisbury, NC)": [35.64831, -80.51749], "Skydive Central North Carolina, LLC (Maiden, NC)": [35.57638, -81.1137], "Skydive Coastal Carolinas (Southport, NC)": [33.93081, -78.07336], "Skydive OBX (Manteo, NC)": [35.91898, -75.69554], "Skydive Paraclete XP (Raeford, NC)": [35.01866, -79.1892], "Skydive Fargo! Inc. (West Fargo, ND)": [46.90055, -96.91658], "Jump Omaha (Plattsmouith, NE)": [40.95, -95.91778], "Lincoln Sport Parachute Club (Weeping Water, NE)": [40.8675, -96.11001], "iSkydive America - Philadelphia (Lakewood, NJ)": [40.07005, -74.1718], "iSkydive America – New York City (West Milford, NJ)": [41.12946, -74.34277], "Skydive Cross Keys (Williamstown, NJ)": [39.70548, -75.033], "Skydive East Coast (West Creek, NJ)": [39.66508, -74.30756], "Skydive Sussex (Sussex, NJ)": [41.20028, -74.62305], "Southwest Skydive LLC (Santa Teresa, NM)": [31.87674, -106.70837], "Viva Skydive (Belen, NM)": [34.64611, -106.82819], "Fyrosity® (Overton, NV)": [36.56148, -114.4406], "GoJump Las Vegas LLC (Jean, NV)": [35.76827, -115.32964], "Sin City Skydiving (Jean, NV)": [35.7723, -115.3291], "Skydive Lake Tahoe (Minden, NV)": [39.0069, -119.75649], "Skydive Las Vegas (Boulder City, NV)": [35.94944, -114.85795], "Skydive Mesquite (Mesquite, NV)": [36.83376, -114.05794], "GoJump New York (Shirley, NY)": [40.81533, -72.86603], "Just Jump Skydiving (Norwich, NY)": [42.56559, -75.54071], "Skydive Central New York, LLC. (Weedsport, NY)": [43.08069, -76.53862], "Skydive Saratoga (Gansevoort, NY)": [43.18341, -73.63317], "Skydive Seneca Lake (Ovid, NY)": [42.6542, -76.79595], "Skydive The Falls (Downtown Niagara) (Niagara Falls, NY)": [43.10133, -78.95125], "Skydive The Falls (Youngstown) (Youngstown, NY)": [43.26396, -78.96603], "Skydive The Ranch (Gardiner, NY)": [41.67425, -74.15023], "WNYSkydiving (Albion, NY)": [43.17353, -78.27463], "Aerohio Skydiving Center (Ashland, OH)": [40.89825, -82.25664], "Alliance Sport Parachute Club/Skydive Rick\'s (Petersburg, OH)": [40.90062, -80.55535], "Canton Air Sports (Alliance, OH)": [40.97406, -81.10071], "Cleveland Skydiving Center (Garrettsville, OH)": [41.35117, -81.09954], "Start Skydiving (Middletown, OH)": [39.53024, -84.39281], "Oklahoma Skydiving Center (Cushing, OK)": [35.95003, -96.77342], "Skydive Airtight (Skiatook, OK)": [36.35511, -96.01096], "Eugene Skydivers (Creswell, OR)": [43.93075, -123.00667], "Pacific Northwest Skydiving Center (Mulino, OR)": [45.21632, -122.59008], "Above the Poconos Skydivers / PA Skydive Center, Inc. (Hazle Township, PA)": [40.98842, -75.9936], "Maytown Sport Parachute Club (Marietta, PA)": [40.09221, -76.57436], "Pegasus Skydive Center (Saylorsburg, PA)": [40.93353, -75.35294], "Skydive Pennsylvania (Mercer, PA)": [41.14603, -80.16775], "Skydive Philadelphia (Perkasie, PA)": [40.39217, -75.2861], "Boston Skydive Center (Smithfield, RI)": [41.92386, -71.48635], "Skydive Newport (Middletown, RI)": [41.53244, -71.28154], "Flying Tigers SPC (Anderson, SC)": [34.49354, -82.71126], "iSkydive Charleston SC (Moncks Corner, SC)": [33.18863, -80.03631], "Skydive Carolina! (Chester, SC)": [34.78933, -81.19578], "Upstate Skydiving, LLC (Union, SC)": [34.68787, -81.64131], "Skydive South Dakota (Hot Springs, SD)": [43.36894, -103.39255], "Go Skydive Nashville (Nashville, TN)": [36.17724, -86.8829], "Jump TN (Greeneville, TN)": [36.19601, -82.81099], "Middle Tennessee Skydiving (McMinnville, TN)": [35.7003, -85.84259], "Music City Skydiving (Waverly, TN)": [36.11186, -87.74158], "Skydive East Tennessee (New Market, TN)": [36.0125, -83.5465], "iSkydive America – Dallas (Ennis, TX)": [32.32821, -96.66702], "Skydive Castroville (Castroville, TX)": [29.34344, -98.84816], "Skydive East Texas (Gladewater, TX)": [32.52952, -94.96815], "Skydive Spaceland-Dallas (Whitewright, TX)": [33.45428, -96.38165], "Skydive Spaceland-Houston (Rosharon, TX)": [29.35694, -95.4594], "Skydive Spaceland-San Marcos (Fentress, TX)": [29.76828, -97.77528], "Texas Skydiving (Lexington, TX)": [30.4167, -96.9675], "Ogden Skydiving Center (Ogden, UT)": [41.19567, -112.01294], "Skydive Moab (Moab, UT)": [38.75496, -109.75484], "Skydive the Wasatch (Nephi, UT)": [39.73711, -111.86667], "Skydive Utah (Erda, UT)": [40.86561, -112.30278], "iSkydive America – Washington, D.C. (Midland, VA)": [38.59329, -77.71288], "No Limits Skydiving - West Point (Mattaponi, VA)": [37.52133, -76.76275], "Skydive Front Royal (Front Royal, VA)": [38.91906, -78.25246], "Skydive Orange, Inc. (Orange, VA)": [38.24907, -78.04813], "Skydive Suffolk (Suffolk, VA)": [36.67992, -76.60903], "Malone Parachute Club (Swanton, VT)": [44.94028, -73.09746], "Vermont Skydiving Adventures Inc (Addison, VT)": [44.06867, -73.37344], "Kapowsin Air Sports (Shelton, WA)": [47.23356, -123.14756], "Rattlesnake Mountain Skydiving (Prosser, WA)": [46.21311, -119.79077], "Skydive Chelan (Chelan, WA)": [47.86281, -119.9459], "Skydive Snohomish (Snohomish, WA)": [47.90487, -122.10275], "Skydive Toledo (Toledo, WA)": [46.47717, -122.80648], "Skydive West Plains (Ritzville, WA)": [47.16056, -118.29028], "Seven Hills Skydivers of Madison, WI (York Center, WI)": [43.2608, -89.06777], "Skydive Duluth (Superior, WI)": [46.68113, -92.09778], "Skydive Midwest (Sturtevant, WI)": [42.70312, -87.95587], "Skydive Twin Cities (Baldwin, WI)": [44.96464, -92.39054], "Skydive Wissota / Indianhead SPC (Chippewa Falls, WI)": [44.93351, -91.27313], "West Virginia Skydivers Inc (Huntington, WV)": [38.50448, -82.32046]}';   // dropzone name => [lat, lng], written by src/build.py
const RL_UNC = '[{"id": "az-desert-skies-rigging", "business": "Desert Skies Rigging (Pin Check LLC)", "city": "Eloy", "state": "AZ", "dz": "Skydive Arizona (Eloy, AZ)", "lat": 32.80405, "lng": -111.58194, "services": ["reserve"], "note": "The \\"Pin Check Rigging Loft\\" on the Skydive Arizona field: reserve repacks and gear maintenance.", "phone": "", "website": "", "contact_url": "https://www.skydiveaz.com/facilities/", "source": "https://www.skydiveaz.com/facilities/", "checked": "2026-12-14"}, {"id": "az-western-parachute-service", "business": "Western Parachute Service", "city": "Phoenix area", "state": "AZ", "dz": "", "lat": 33.4484, "lng": -112.074, "services": ["reserve", "repair", "sales"], "note": "Parachute repacking and repair, custom sewing, new and used rigs. Sport, pilot bailout and military gear. No street address published; pin is approximate.", "phone": "602-617-4464", "website": "https://westernparachuteservice.com/", "contact_url": "", "source": "https://westernparachuteservice.com/", "checked": "2026-12-14"}, {"id": "az-rigger-please", "business": "Rigger Please LLC", "city": "Phoenix area", "state": "AZ", "dz": "", "lat": 33.4684, "lng": -112.074, "services": ["reserve", "inspect"], "note": "Reserve inspection and repack for sport and pilot rigs; repairs quoted per job. Contact through the website form. The site has not been updated in a while, so call ahead. No street address published; pin is approximate.", "phone": "", "website": "http://riggerpleasellc.com/", "contact_url": "http://riggerpleasellc.com/?page_id=12", "source": "http://riggerpleasellc.com/?page_id=18", "checked": "2026-12-14"}]';   // unclaimed business listings (src/riggers-unclaimed.json), written by src/build.py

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
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>List Your Rigging Services on the Rigger Locator | Sky Manuals</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="https://www.skymanuals.com/riggers/find/add/">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="Free listing for FAA-certificated parachute riggers, so jumpers near you can find you.">
<meta name="robots" content="noindex">
<meta property="og:url" content="https://www.skymanuals.com/riggers/find/add/">
<meta property="og:type" content="website">
<meta property="og:title" content="List Your Rigging Services on the Rigger Locator | Sky Manuals">
<meta property="og:description" content="Free listing for FAA-certificated parachute riggers, so jumpers near you can find you.">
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
	
		#rl-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px;}
		#rl-tools.hidden{display:none;}
		#rl-tools input,#rl-tools select,#rl-tools button{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		#rl-tools input{flex:1 1 220px;}
		#rl-tools button{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}
		#rl-tools .rl-dzt{font-size:14px;display:flex;gap:4px;align-items:center;}
		#rl-map{height:60vh;min-height:360px;border-radius:12px;margin-bottom:8px;z-index:0;}
		.rl-card{font-family:Verdana,sans-serif;font-size:14px;line-height:1.5;}
		#rl-list .rl-card{border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;margin:0 0 10px;}
		.rl-rate{display:inline-block;font-size:12px;font-weight:bold;color:#fff;background-color:#1f7a52;border-radius:999px;padding:0 8px;margin-left:6px;}
		.rl-svcs{font-size:13px;}
		.rl-about{font-style:italic;}
		.rl-contact{margin-top:4px;font-weight:bold;}
		.rl-show{margin-top:6px;font-size:13px;background:none;border:0;color:var(--lk1);text-decoration:underline;cursor:pointer;padding:0;}
		.rl-cta{margin-top:18px;}
		.rl-utag{display:inline-block;font-size:12px;font-weight:bold;color:#fff;background-color:#b85c00;border-radius:999px;padding:0 8px;margin-left:6px;}
		#rl-list .rl-unc{border-color:#f28c28;}
		.rl-unote{font-size:12px;margin-top:4px;}
		.rl-claim{margin-bottom:16px;border-color:#f28c28;}
		.rl-cta .rm-btn{display:inline-block;text-decoration:none !important;color:#fff !important;}
		.rl-live{color:var(--ok);font-weight:bold;} .rl-wait{color:var(--warn);font-weight:bold;} .rl-off{color:#d93025;font-weight:bold;}
		.hidden{display:none;}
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


</body>
</html>
