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
const RL_DZS = '{"Alaska Skydive Center (Palmer, AK)": [61.595, -149.0886], "Skydive Alabama (Vinemont, AL)": [34.26826, -86.86099], "Skydive The Gulf (Elberta, AL)": [30.4262, -87.5367], "Paradise Valley Skydiving (Clarksville, AR)": [35.4698, -93.4338], "Skydive Fayetteville (Fayetteville, AR)": [36.00508, -94.16993], "Skydive Arizona (Eloy, AZ)": [32.80405, -111.58194], "Skydive Buckeye (Buckeye, AZ)": [33.42253, -112.68623], "Skydive Marana (Marana, AZ)": [32.41072, -111.22038], "Skydive Phoenix (Maricopa, AZ)": [33.05382, -112.17687], "Bay Area Skydiving (Byron, CA)": [37.83516, -121.63264], "GoJump Oceanside (Oceanside, CA)": [33.21715, -117.35231], "iSkydive America – Los Angeles (Oxnard, CA)": [34.20841, -119.07928], "NorCal Skydiving (Cloverdale, CA)": [38.77597, -122.99242], "Pacific Coast Skydiving (San Diego, CA)": [32.57162, -116.99328], "Porterville Training Facility (Porterville, CA)": [36.03048, -119.05868], "Silicon Valley Skydiving (San Martin, CA)": [37.07866, -121.59886], "SkyDance SkyDiving (Davis, CA)": [38.57939, -121.85694], "Skydive California (Tracy, CA)": [37.73125, -121.33523], "Skydive Elsinore (Lake Elsinore, CA)": [33.63149, -117.29576], "Skydive Golden Gate (Novato, CA)": [38.14171, -122.55808], "Skydive Monterey Bay (Marina, CA)": [36.68153, -121.76167], "Skydive Perris (Perris, CA)": [33.76464, -117.219], "Skydive San Joaquin Valley (Bakersfield, CA)": [35.09577, -119.07503], "Skydive Santa Barbara, LLC (Lompoc, CA)": [34.66562, -120.4675], "Skydive Surfcity-Santa Cruz (Watsonville, CA)": [36.95477, -121.7847], "High Sky Adventure Parachute Club (Penrose, CO)": [38.43376, -105.10256], "Mile-Hi Skydiving Center, Inc. (Longmont, CO)": [40.1643, -105.16373], "Skydive Colorado (Limon, CO)": [39.33962, -103.69099], "Skydive Colorado Springs (Penrose, CO)": [38.43205, -105.10337], "Connecticut Parachutists, Inc. (Ellington, CT)": [41.92542, -72.45711], "Skydive Danielson (Danielson, CT)": [41.81974, -71.90096], "Florida Skydive (Coleman, FL)": [28.80487, -82.0678], "iSkydive America – Miami (Homestead, FL)": [25.49923, -80.55424], "Jump Florida Skydiving (Lake Wales, FL)": [27.89605, -81.61935], "Skydive Amelia Island (Fernandina Beach, FL)": [30.61708, -81.46777], "Skydive City Zephyrhills (Zephyrhills, FL)": [28.22814, -82.15592], "Skydive DeLand, Inc. (DeLand, FL)": [29.06373, -81.27934], "Skydive Emerald Coast (DeFuniak Springs, FL)": [30.4693, -87.5474], "Skydive Key West (Summerland Key, FL)": [24.64875, -81.57981], "Skydive Palatka (Palatka, FL)": [29.66074, -81.68243], "Skydive Palm Beach (Pahokee, FL)": [26.78503, -80.69336], "Skydive Panama City (Bonifay, FL)": [30.84948, -85.60415], "Skydive Space Center (Titusville, FL)": [28.6206, -80.83207], "Skydive Spaceland-Clewiston (Clewiston, FL)": [26.73563, -81.04807], "Skydive SW Florida Club (Punta Gorda, FL)": [26.96756, -81.91532], "Jump Georgia Skydiving (Sylvania, GA)": [32.64971, -81.59237], "Skydive Atlanta (Thomaston, GA)": [32.95181, -84.26261], "Skydive Georgia (Cedartown, GA)": [34.01869, -85.14647], "Skydive Monroe (Monroe, GA)": [33.78252, -83.6928], "Skydive The Farm (Cedartown, GA)": [34.01869, -85.14647], "Big Island Gravity, LLC (Hawii, HI)": [20.26519, -155.85994], "GoJump Hawaii (Waialua, HI)": [21.65357, -158.2063], "Maui Skydiving (Hana, HI)": [20.79521, -156.01477], "Des Moines Skydivers (Knoxville, IA)": [41.2967, -93.11054], "Skydive Iowa (Brooklyn, IA)": [41.74583, -92.40935], "DZONE Skydiving - Boise (Parma, ID)": [43.77864, -116.93548], "Skydive Skydown (Caldwell, ID)": [43.64186, -116.63578], "Chicagoland Skydiving Center (Rochelle, IL)": [41.893, -89.07829], "Mid-America Sport Parachute Club (Taylorville, IL)": [39.53712, -89.32608], "SEMO Skydiving (Cairo, IL)": [37.06238, -89.22115], "Skydive Chicago, Inc. (Ottawa, IL)": [41.39978, -88.79392], "Blue Skies Skydiving Club (Terre Haute, IN)": [39.45981, -87.30313], "Skydive Indianapolis (Frankfort, IN)": [40.27616, -86.56273], "Kansas State University Parachute Club (Abilene, KS)": [38.90646, -97.23309], "Skydive Kentucky (Elizabethtown, KY)": [37.686, -85.92503], "Cloud Chasers (Slidell, LA)": [30.34447, -89.82303], "Jumptown/MSPC, Inc. (Orange, MA)": [42.57013, -72.28861], "Pepperell Skydiving Center (Pepperell, MA)": [42.69862, -71.55006], "Skydive Chesapeake (Ridgely, MD)": [38.96853, -75.84999], "Skydive Coastal Maine (Biddeford, ME)": [43.46391, -70.47289], "Skydive New England (Lebanon, ME)": [43.37508, -70.92923], "iSkydive America – Charlevoix (Charlevoix, MI)": [45.30328, -85.26853], "iSkydive America – Detroit (Fowlerville, MI)": [42.71449, -84.05732], "Midwest Freefall Sport Parachute Club, Inc. (Ray, MI)": [42.76011, -82.94137], "Skydive Broncos at Western Michigan University (Michigan City, MI)": [42.16967, -84.2628], "Skydive Tecumseh (Jackson, MI)": [42.16967, -84.2628], "Skydive Adventures (Luverne, MN)": [43.623, -96.21443], "Skydive Northstar (Waseca, MN)": [44.07346, -93.55294], "Flight Providers LLC (Bolivar, MO)": [37.59821, -93.3495], "Ozark Skydive Center (Miller, MO)": [37.23175, -93.92901], "Skydive STL (Sullivan, MO)": [38.23152, -91.16443], "DZONE Skydiving - Bozeman (Three Forks, MT)": [45.88556, -111.56285], "Meadow Peak Skydiving (Marion, MT)": [48.09808, -114.85294], "Skydive Glacier Country LLC (Kalispell, MT)": [48.17857, -114.30374], "Skydive Missoula (Stevensville, MT)": [46.31304, -114.3101], "Crystal Coast Skydiving (Beaufort, NC)": [34.73407, -76.65439], "Piedmont Skydiving (Salisbury, NC)": [35.64831, -80.51749], "Skydive Central North Carolina, LLC (Maiden, NC)": [35.57638, -81.1137], "Skydive Coastal Carolinas (Southport, NC)": [33.93081, -78.07336], "Skydive OBX (Manteo, NC)": [35.91898, -75.69554], "Skydive Paraclete XP (Raeford, NC)": [35.01866, -79.1892], "Skydive Fargo! Inc. (West Fargo, ND)": [46.90055, -96.91658], "Jump Omaha (Plattsmouith, NE)": [40.95, -95.91778], "Lincoln Sport Parachute Club (Weeping Water, NE)": [40.8675, -96.11001], "iSkydive America - Philadelphia (Lakewood, NJ)": [40.07005, -74.1718], "iSkydive America – New York City (West Milford, NJ)": [41.12946, -74.34277], "Skydive Cross Keys (Williamstown, NJ)": [39.70548, -75.033], "Skydive East Coast (West Creek, NJ)": [39.66508, -74.30756], "Skydive Sussex (Sussex, NJ)": [41.20028, -74.62305], "Southwest Skydive LLC (Santa Teresa, NM)": [31.87674, -106.70837], "Viva Skydive (Belen, NM)": [34.64611, -106.82819], "Fyrosity® (Overton, NV)": [36.56148, -114.4406], "GoJump Las Vegas LLC (Jean, NV)": [35.76827, -115.32964], "Sin City Skydiving (Jean, NV)": [35.7723, -115.3291], "Skydive Lake Tahoe (Minden, NV)": [39.0069, -119.75649], "Skydive Las Vegas (Boulder City, NV)": [35.94944, -114.85795], "Skydive Mesquite (Mesquite, NV)": [36.83376, -114.05794], "GoJump New York (Shirley, NY)": [40.81533, -72.86603], "Just Jump Skydiving (Norwich, NY)": [42.56559, -75.54071], "Skydive Central New York, LLC. (Weedsport, NY)": [43.08069, -76.53862], "Skydive Saratoga (Gansevoort, NY)": [43.18341, -73.63317], "Skydive Seneca Lake (Ovid, NY)": [42.6542, -76.79595], "Skydive The Falls (Downtown Niagara) (Niagara Falls, NY)": [43.10133, -78.95125], "Skydive The Falls (Youngstown) (Youngstown, NY)": [43.26396, -78.96603], "Skydive The Ranch (Gardiner, NY)": [41.67425, -74.15023], "WNYSkydiving (Albion, NY)": [43.17353, -78.27463], "Aerohio Skydiving Center (Ashland, OH)": [40.89825, -82.25664], "Alliance Sport Parachute Club/Skydive Rick\'s (Petersburg, OH)": [40.90062, -80.55535], "Canton Air Sports (Alliance, OH)": [40.97406, -81.10071], "Cleveland Skydiving Center (Garrettsville, OH)": [41.35117, -81.09954], "Start Skydiving (Middletown, OH)": [39.53024, -84.39281], "Oklahoma Skydiving Center (Cushing, OK)": [35.95003, -96.77342], "Skydive Airtight (Skiatook, OK)": [36.35511, -96.01096], "Eugene Skydivers (Creswell, OR)": [43.93075, -123.00667], "Pacific Northwest Skydiving Center (Mulino, OR)": [45.21632, -122.59008], "Above the Poconos Skydivers / PA Skydive Center, Inc. (Hazle Township, PA)": [40.98842, -75.9936], "Maytown Sport Parachute Club (Marietta, PA)": [40.09221, -76.57436], "Pegasus Skydive Center (Saylorsburg, PA)": [40.93353, -75.35294], "Skydive Pennsylvania (Mercer, PA)": [41.14603, -80.16775], "Skydive Philadelphia (Perkasie, PA)": [40.39217, -75.2861], "Boston Skydive Center (Smithfield, RI)": [41.92386, -71.48635], "Skydive Newport (Middletown, RI)": [41.53244, -71.28154], "Flying Tigers SPC (Anderson, SC)": [34.49354, -82.71126], "iSkydive Charleston SC (Moncks Corner, SC)": [33.18863, -80.03631], "Skydive Carolina! (Chester, SC)": [34.78933, -81.19578], "Upstate Skydiving, LLC (Union, SC)": [34.68787, -81.64131], "Skydive South Dakota (Hot Springs, SD)": [43.36894, -103.39255], "Go Skydive Nashville (Nashville, TN)": [36.17724, -86.8829], "Jump TN (Greeneville, TN)": [36.19601, -82.81099], "Middle Tennessee Skydiving (McMinnville, TN)": [35.7003, -85.84259], "Music City Skydiving (Waverly, TN)": [36.11186, -87.74158], "Skydive East Tennessee (New Market, TN)": [36.0125, -83.5465], "iSkydive America – Dallas (Ennis, TX)": [32.32821, -96.66702], "Skydive Castroville (Castroville, TX)": [29.34344, -98.84816], "Skydive East Texas (Gladewater, TX)": [32.52952, -94.96815], "Skydive Spaceland-Dallas (Whitewright, TX)": [33.45428, -96.38165], "Skydive Spaceland-Houston (Rosharon, TX)": [29.35694, -95.4594], "Skydive Spaceland-San Marcos (Fentress, TX)": [29.76828, -97.77528], "Texas Skydiving (Lexington, TX)": [30.4167, -96.9675], "Ogden Skydiving Center (Ogden, UT)": [41.19567, -112.01294], "Skydive Moab (Moab, UT)": [38.75496, -109.75484], "Skydive the Wasatch (Nephi, UT)": [39.73711, -111.86667], "Skydive Utah (Erda, UT)": [40.86561, -112.30278], "iSkydive America – Washington, D.C. (Midland, VA)": [38.59329, -77.71288], "No Limits Skydiving - West Point (Mattaponi, VA)": [37.52133, -76.76275], "Skydive Front Royal (Front Royal, VA)": [38.91906, -78.25246], "Skydive Orange, Inc. (Orange, VA)": [38.24907, -78.04813], "Skydive Suffolk (Suffolk, VA)": [36.67992, -76.60903], "Malone Parachute Club (Swanton, VT)": [44.94028, -73.09746], "Vermont Skydiving Adventures Inc (Addison, VT)": [44.06867, -73.37344], "Kapowsin Air Sports (Shelton, WA)": [47.23356, -123.14756], "Rattlesnake Mountain Skydiving (Prosser, WA)": [46.21311, -119.79077], "Skydive Chelan (Chelan, WA)": [47.86281, -119.9459], "Skydive Snohomish (Snohomish, WA)": [47.90487, -122.10275], "Skydive Toledo (Toledo, WA)": [46.47717, -122.80648], "Skydive West Plains (Ritzville, WA)": [47.16056, -118.29028], "Seven Hills Skydivers of Madison, WI (York Center, WI)": [43.2608, -89.06777], "Skydive Duluth (Superior, WI)": [46.68113, -92.09778], "Skydive Midwest (Sturtevant, WI)": [42.70312, -87.95587], "Skydive Twin Cities (Baldwin, WI)": [44.96464, -92.39054], "Skydive Wissota / Indianhead SPC (Chippewa Falls, WI)": [44.93351, -91.27313], "West Virginia Skydivers Inc (Huntington, WV)": [38.50448, -82.32046]}';   // dropzone name => [lat, lng], written by src/build.py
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
		connect-src 'self';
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



<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/base.html'); ?>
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
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/search.html'); ?>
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
<div class="hdr-r"><button type="button" id="hsearch" aria-label="Search the site" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21"/></svg><span>Search</span></button><a href="/my/#signin" class="signin-link">Sign in</a><a href="/support/" class="support-pill">&#9829; Support</a><button id="toggle" aria-label="Switch between light and dark mode"><img src="/media/sun.svg" alt=""></button></div>
</div>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/nav.html'); ?>
</header>

<main class="article">
<?php echo $view; ?>
</main>
<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/foot.html'); ?>


</body>
</html>
