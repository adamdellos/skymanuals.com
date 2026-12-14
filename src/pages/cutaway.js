// SkyManuals cutaway finder. Shared helpers from windcore.js (window.WX); map by Leaflet (BSD-2-Clause).
// Forecast winds: Open-Meteo (NOAA GFS/HRRR). Imagery: Esri. Place search: Photon (OpenStreetMap).
// Each item falls at its own speed, set by its weight and drag: v = sqrt(2 m g / (rho Cd A)).
// We step down from the cutaway altitude, letting the forecast wind at each height carry it, and repeat
// for slow and fast fall rates, stronger and weaker wind, wind turned either way, and the uncertainty in
// the cutaway spot. The outline around all those answers is the search area.
(function () {
  var WX = window.WX, DZ = window.DZ || [];
  var $ = function (id) { return document.getElementById(id); };
  var el = WX.el, cardinal = WX.cardinal, FT = WX.FT, KT_FTS = WX.KT_FTS;
  var LB_KG = 0.45359237, SQFT_M2 = 0.09290304, G = 9.80665;
  // Starting numbers, all editable under "Weights and drag". Drag area is Cd x A (sq ft): low = falls fast, high = falls slow.
  var ITEMS = [
    { id: "main", name: "Main canopy", color: "#e53935", lb: 7.5, lo: 5, hi: 45,
      note: "Canopy, slider, lines, risers, D-bag and pilot chute together. A cutaway main can partly reinflate and glide, so search well past the area downwind." },
    { id: "bag", name: "Reserve free bag and pilot chute", color: "#8e24aa", lb: 1.5, lo: 2, hi: 6,
      note: "On most current rigs the free bag stays on the reserve bridle and lands with you. Only include it if yours came off." },
    { id: "cut", name: "Cutaway handle", color: "#fdd835", lb: 0.25, lo: 0.08, hi: 0.25, note: "The pillow and its cables tumble and fall fast." },
    { id: "res", name: "Reserve handle", color: "#43a047", lb: 0.2, lo: 0.05, hi: 0.2, note: "Small and heavy for its size: it lands closest to below where you let go." }
  ];
  // What the main was doing when it was cut away sets how fast it falls and how straight it drifts.
  // lo/hi: the main's drag area range (sq ft). rot: how far (degrees) the drift may turn off the wind line. sc: how much the wind may be off (+/-).
  var MALS = [
    { id: "unknown", name: "Not sure", lo: 5, hi: 45, rot: 10, sc: 0.12,
      note: "A wide range, from a main still in its bag to one that partly reinflates." },
    { id: "baglock", name: "Bag lock", lo: 3, hi: 8, rot: 4, sc: 0.08,
      note: "The canopy never left its bag: only the pilot chute slows it. It falls fast and lands close to straight downwind of the cutaway." },
    { id: "streamer", name: "Streamer or horseshoe", lo: 6, hi: 20, rot: 7, sc: 0.1,
      note: "Out of the bag but barely open: it falls fairly fast and mostly straight." },
    { id: "lineover", name: "Lineover or partial inflation", lo: 12, hi: 40, rot: 10, sc: 0.12,
      note: "Part of the canopy holds air: it falls slower and wanders more. It can reinflate and glide, so look past the area downwind too." },
    { id: "twists", name: "Line twists or spinning", lo: 15, hi: 50, rot: 12, sc: 0.12,
      note: "A mostly open canopy: the slowest fall and the most drift. It often reinflates and can glide well past the area downwind." }
  ];
  function mal() { var v = $("c-mal") ? $("c-mal").value : "unknown"; return MALS.filter(function (m) { return m.id === v; })[0] || MALS[0]; }
  var S = { spot: null, data: null, dataFor: null, timeSet: false };

  function num(id, def, lo, hi) { var v = parseFloat($(id).value); return isFinite(v) ? Math.max(lo, Math.min(hi, v)) : def; }
  function comma(n) { return Math.round(n).toLocaleString("en-US"); }
  function dist(ft) { return ft >= 2640 ? (ft / 5280).toFixed(ft >= 26400 ? 0 : 1) + " mi" : comma(Math.round(ft / 10) * 10) + " ft"; }
  function track(name, p) { if (typeof gtag === "function") gtag("event", name, p || {}); }
  function mmss(s) { var m = Math.floor(s / 60), r = Math.round(s - m * 60); if (r === 60) { m++; r = 0; } return m ? m + " min " + (r < 10 ? "0" : "") + r + " s" : r + " s"; }

  // ---------- map ----------
  var map = L.map("c-map", { scrollWheelZoom: false }).setView([39.5, -98.35], 4);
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
  var gSpot = L.layerGroup().addTo(map), gOut = L.layerGroup().addTo(map), spotMarker = null;

  function pin(color, label) {
    var d = el("div", "c-pin"); d.style.backgroundColor = color; if (label) d.appendChild(el("span", null, label));
    return L.divIcon({ html: d, className: "c-pinwrap", iconSize: [24, 24], iconAnchor: [12, 12] });
  }
  map.on("click", function (e) { setSpot(e.latlng.lat, e.latlng.lng, false); });

  function setSpot(lat, lng, fly) {
    S.spot = { lat: lat, lng: lng };
    gSpot.clearLayers();
    var d = el("div", "c-x", "✖");
    spotMarker = L.marker([lat, lng], { icon: L.divIcon({ html: d, className: "c-pinwrap", iconSize: [26, 26], iconAnchor: [13, 13] }), draggable: true, title: "Cutaway point (drag to move)" }).addTo(gSpot);
    spotMarker.bindTooltip("Cutaway point", { direction: "top", offset: [0, -12] });
    spotMarker.on("dragend", function () { var p = spotMarker.getLatLng(); setSpot(p.lat, p.lng, false); });
    $("c-spot").textContent = WX.fmtLL(lat, lng) + "  ·  MGRS " + WX.toMGRS(lat, lng, 5);
    if (fly) map.setView([lat, lng], Math.max(map.getZoom(), 15));
    $("c-hint").classList.add("hidden");
    load();
  }

  // ---------- winds ----------
  function load() {
    if (!S.spot) return;
    var key = S.spot.lat.toFixed(2) + "," + S.spot.lng.toFixed(2);
    if (S.data && S.dataFor === key) { compute(); return; }
    $("c-status").textContent = "Getting the winds…";
    WX.forecast(S.spot.lat, S.spot.lng, { days: 2, past: 2 }).then(function (d) {
      S.data = d; S.dataFor = key;
      if (!S.timeSet) { var n = WX.localNow(d); $("c-date").value = n.slice(0, 10); $("c-time").value = n.slice(11, 16); }
      $("c-tz").textContent = "local time there (" + (d.timezone_abbreviation || d.timezone || "") + ")";
      compute();
    }).catch(function () { $("c-status").textContent = "Couldn't get the winds just now. Check your connection and try again in a minute."; });
  }

  function hourIndex(d) {
    var t = $("c-date").value + "T" + ($("c-time").value || "12:00");
    var i = (WX.mins(t) - WX.mins(d.hourly.time[0])) / 60;
    return { i: i, ok: i >= 0 && i <= d.hourly.time.length - 1 };
  }

  // Air density (kg/m3) at a height above sea level in feet (standard atmosphere).
  function rho(ftMSL) { return 1.225 * Math.pow(Math.max(0.2, 1 - 6.8756e-6 * ftMSL), 4.2559); }
  // Fall speed in ft/s for weight (lb), drag area (sq ft) and height above sea level (ft).
  function vfall(lb, sqft, ftMSL) { return Math.sqrt(2 * lb * LB_KG * G / (rho(ftMSL) * sqft * SQFT_M2)) * FT; }

  function windAt(prof, z) {
    var j = 0; while (j < prof.length - 2 && prof[j + 1].alt < z) j++;
    var a = prof[j], b = prof[j + 1] || a, f = b.alt === a.alt ? 0 : Math.max(0, Math.min(1, (z - a.alt) / (b.alt - a.alt)));
    return [a.u + f * (b.u - a.u), a.v + f * (b.v - a.v)];
  }

  // Drift from height h (ft AGL) to the ground. Returns [east ft, north ft, seconds].
  function fall(prof, elevFt, h, lb, sqft, scale, rot) {
    var e = 0, n = 0, t = 0, step = 25, c = Math.cos(rot), s = Math.sin(rot);
    for (var z = h; z > 0; z -= step) {
      var dz = Math.min(step, z), zm = z - dz / 2;
      var v = vfall(lb, sqft, elevFt + zm), dt = dz / v, w = windAt(prof, zm);
      var u = w[0] * scale * KT_FTS, vn = w[1] * scale * KT_FTS;
      e += (u * c + vn * s) * dt; n += (-u * s + vn * c) * dt; t += dt;
    }
    return [e, n, t];
  }

  function hull(pts) {
    pts = pts.slice().sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; });
    if (pts.length < 3) return pts;
    function cr(o, a, b) { return (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]); }
    var lo = [], up = [];
    pts.forEach(function (p) { while (lo.length >= 2 && cr(lo[lo.length - 2], lo[lo.length - 1], p) <= 0) lo.pop(); lo.push(p); });
    for (var k = pts.length - 1; k >= 0; k--) { var p = pts[k]; while (up.length >= 2 && cr(up[up.length - 2], up[up.length - 1], p) <= 0) up.pop(); up.push(p); }
    lo.pop(); up.pop();
    return lo.concat(up);
  }

  function settings(it) {
    return { lb: num("c-lb-" + it.id, it.lb, 0.01, 100), lo: num("c-lo-" + it.id, it.lo, 0.01, 400), hi: num("c-hi-" + it.id, it.hi, 0.01, 400) };
  }

  function compute() {
    var d = S.data; if (!d || !S.spot) return;
    gOut.clearLayers();
    var out = $("c-out"); out.textContent = "";
    var hi = hourIndex(d);
    if (!hi.ok) { $("c-status").textContent = "We only have winds from 2 days ago to 2 days ahead. Pick a date and time in that window."; $("c-res").classList.add("hidden"); return; }
    var H = num("c-alt", 2500, 100, 15000), Hh = $("c-hsame").checked ? H : num("c-halt", H, 0, 15000);
    var R = num("c-unc", 150, 0, 5000), elevFt = (d.elevation || 0) * FT;
    var alts = []; for (var a = 0; a <= Math.max(H, Hh) + 250; a += 250) alts.push(a);
    var prof = WX.profile(d, hi.i, alts);
    if (prof.length < 2) { $("c-status").textContent = "No wind data for this spot."; return; }
    var skyhook = $("c-skyhook").checked;
    var on = ITEMS.filter(function (it) { return $("c-on-" + it.id).checked && !(it.id === "bag" && skyhook); });
    if (!on.length) { $("c-status").textContent = "Tick at least one item to look for."; $("c-res").classList.add("hidden"); return; }
    $("c-status").textContent = "";
    $("c-res").classList.remove("hidden");
    var ring = [[0, 0]]; if (R > 0) for (var k = 0; k < 12; k++) ring.push([R * Math.sin(k * Math.PI / 6), R * Math.cos(k * Math.PI / 6)]);
    var bounds = L.latLngBounds([[S.spot.lat, S.spot.lng]]);
    var rows = [];
    on.forEach(function (it) {
      var st = settings(it), lb = st.lb, lo = Math.min(st.lo, st.hi), hiA = Math.max(st.lo, st.hi);
      if (it.id === "main" && skyhook) { var b = settings(ITEMS[1]); lb += b.lb; lo += Math.min(b.lo, b.hi); hiA += Math.max(b.lo, b.hi); }
      var h = (it.id === "cut" || it.id === "res") ? Hh : H;
      var mid = Math.sqrt(lo * hiA), best = fall(prof, elevFt, h, lb, mid, 1, 0), pts = [];
      // how wide the cone is: the main's depends on the malfunction; the small, dense handles fall fast and true
      var m = mal(), rotS = it.id === "main" ? m.rot : (it.id === "bag" ? 10 : 6), scS = it.id === "main" ? m.sc : 0.1;
      [lo, mid, hiA].forEach(function (A) {
        [1 - scS, 1, 1 + scS].forEach(function (sc) {
          [-rotS, 0, rotS].forEach(function (r) {
            var f = fall(prof, elevFt, h, lb, A, sc, r * Math.PI / 180);
            ring.forEach(function (o) { pts.push([f[0] + o[0], f[1] + o[1]]); });
          });
        });
      });
      var poly = hull(pts).map(function (p) { return WX.offset(S.spot.lat, S.spot.lng, p[0], p[1]); });
      L.polygon(poly, { color: it.color, weight: 2, fillOpacity: 0.18 }).addTo(gOut).bindTooltip(it.name + ": search area", { sticky: true });
      var c = WX.offset(S.spot.lat, S.spot.lng, best[0], best[1]);
      L.polyline([[S.spot.lat, S.spot.lng], c], { color: it.color, weight: 2, dashArray: "6 6" }).addTo(gOut);
      L.marker(c, { icon: pin(it.color), title: it.name }).addTo(gOut).bindTooltip(it.name + ": most likely", { direction: "top", offset: [0, -10] });
      poly.forEach(function (p) { bounds.extend(p); });
      var span = 0; pts.forEach(function (p) { pts.forEach(function (q) { span = Math.max(span, Math.hypot(p[0] - q[0], p[1] - q[1])); }); });
      var vS = vfall(lb, hiA, elevFt + h / 2), vF = vfall(lb, lo, elevFt + h / 2);
      rows.push({ it: it, c: c, best: best, span: span, vS: vS, vF: vF, h: h });
    });
    map.fitBounds(bounds.pad(0.25), { maxZoom: 17 });
    rows.forEach(function (r) {
      var dft = Math.hypot(r.best[0], r.best[1]), brg = (Math.atan2(r.best[0], r.best[1]) * 180 / Math.PI + 360) % 360;
      var box = el("div", "c-item");
      var h3 = el("h3"); var sw = el("span", "c-sw"); sw.style.backgroundColor = r.it.color; h3.appendChild(sw); h3.appendChild(document.createTextNode(r.it.name + (r.it.id === "main" && $("c-skyhook").checked ? " (with free bag and reserve pilot chute)" : ""))); box.appendChild(h3);
      box.appendChild(el("p", null, "Most likely about " + dist(dft) + (dft > 30 ? " " + cardinal(brg) + " (" + Math.round(brg) + "° true)" : "") + " of the cutaway point. Search area about " + dist(r.span) + " across."));
      box.appendChild(el("p", "meta", "Falls about " + Math.round(r.vS) + " to " + Math.round(r.vF) + " ft/s (" + comma(r.vS * 60) + " to " + comma(r.vF * 60) + " ft/min) from " + comma(r.h) + " ft, about " + mmss(r.best[2]) + " to the ground. " + r.it.note));
      var ll = el("p", "c-ll", WX.fmtLL(r.c[0], r.c[1]) + "  ·  MGRS " + WX.toMGRS(r.c[0], r.c[1], 5)); box.appendChild(ll);
      var a = el("a", "wbtn wbtn2", "Directions"); a.href = "https://www.google.com/maps/dir/?api=1&destination=" + r.c[0].toFixed(6) + "," + r.c[1].toFixed(6); a.target = "_blank"; a.rel = "noopener";
      var cp = el("button", "wbtn wbtn2", "Copy coordinates"); cp.type = "button";
      cp.addEventListener("click", function () { copy(r.c[0].toFixed(6) + ", " + r.c[1].toFixed(6), cp); });
      var p = el("p", "c-btns"); p.appendChild(a); p.appendChild(cp); box.appendChild(p);
      out.appendChild(box);
    });
    var top = windAt(prof, H), sfc = windAt(prof, 0), wt = WX.fromUV(top[0], top[1]), ws = WX.fromUV(sfc[0], sfc[1]);
    $("c-winds").textContent = "Forecast wind for " + WX.dayLabel($("c-date").value + "T12:00") + " " + WX.timeLabel($("c-date").value + "T" + $("c-time").value)
      + ": " + Math.round(wt[0]) + " kt from " + cardinal(wt[1]) + " at " + comma(H) + " ft, " + Math.round(ws[0]) + " kt from " + cardinal(ws[1]) + " at the surface.";
    saveURL();
    track("cutaway_compute", { items: on.length });
  }

  function copy(text, btn) {
    var done = function () { var t = btn.textContent; btn.textContent = "Copied"; setTimeout(function () { btn.textContent = t; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () { prompt("Copy this:", text); });
    else prompt("Copy this:", text);
  }

  // ---------- settings table ----------
  // the malfunction picker: sets the main's drag range and shows what it means
  function buildMals() {
    var sel = $("c-mal");
    MALS.forEach(function (m) { var o = el("option", null, m.name); o.value = m.id; sel.appendChild(o); });
  }
  function setMal() {
    var m = mal();
    $("c-lo-main").value = m.lo; $("c-hi-main").value = m.hi;
    $("c-malnote").textContent = m.note;
  }
  function buildItems() {
    var list = $("c-items"), tb = $("c-wtbody");
    ITEMS.forEach(function (it) {
      var lab = el("label", "c-chk"), cb = el("input"); cb.type = "checkbox"; cb.id = "c-on-" + it.id; cb.checked = it.id !== "bag";
      var sw = el("span", "c-sw"); sw.style.backgroundColor = it.color;
      lab.appendChild(cb); lab.appendChild(sw); lab.appendChild(document.createTextNode(it.name)); list.appendChild(lab);
      var tr = el("tr"); tr.appendChild(el("th", null, it.name));
      [["lb", it.lb, "Weight in pounds"], ["lo", it.lo, "Drag area, low (falls fastest)"], ["hi", it.hi, "Drag area, high (falls slowest)"]].forEach(function (f) {
        var td = el("td"), inp = el("input"); inp.type = "number"; inp.step = "any"; inp.min = "0.01"; inp.id = "c-" + f[0] + "-" + it.id; inp.value = f[1]; inp.setAttribute("aria-label", it.name + ": " + f[2]); inp.inputMode = "decimal";
        td.appendChild(inp); tr.appendChild(td);
      });
      var rate = el("td", "c-rate"); rate.id = "c-rate-" + it.id; tr.appendChild(rate);
      tb.appendChild(tr);
    });
  }
  function rates() {
    ITEMS.forEach(function (it) {
      var s = settings(it), a = vfall(s.lb, Math.max(s.lo, s.hi), 2000), b = vfall(s.lb, Math.min(s.lo, s.hi), 2000);
      $("c-rate-" + it.id).textContent = Math.round(a) + "–" + Math.round(b) + " ft/s";
    });
  }
  function mainWeight() {   // canopy about 0.035 lb per sq ft, plus about 1.5 lb of risers, D-bag and pilot chute
    var sq = num("c-size", 170, 60, 400), lb = Math.round((sq * 0.035 + 1.5) * 10) / 10;
    $("c-lb-main").value = lb; $("c-mainlb").textContent = lb + " lb";
  }

  // ---------- share link ----------
  function saveURL() {
    var p = new URLSearchParams();
    if (S.spot) { p.set("lat", S.spot.lat.toFixed(6)); p.set("lng", S.spot.lng.toFixed(6)); }
    p.set("alt", $("c-alt").value); p.set("d", $("c-date").value); p.set("t", $("c-time").value);
    if ($("c-unc").value !== "150") p.set("unc", $("c-unc").value);
    if ($("c-size").value !== "170") p.set("size", $("c-size").value);
    if (!$("c-hsame").checked) p.set("halt", $("c-halt").value);
    if ($("c-skyhook").checked) p.set("sky", "1");
    if ($("c-mal").value !== "unknown") p.set("mal", $("c-mal").value);
    p.set("items", ITEMS.filter(function (it) { return $("c-on-" + it.id).checked; }).map(function (it) { return it.id; }).join("."));
    ITEMS.forEach(function (it) { ["lb", "lo", "hi"].forEach(function (k) { var v = $("c-" + k + "-" + it.id).value; var dv = it.id === "main" && k !== "lb" ? mal()[k] : it[k]; if (String(v) !== String(dv) && !(it.id === "main" && k === "lb")) p.set(k + "-" + it.id, v); }); });
    history.replaceState(null, "", "?" + p.toString());
  }
  function loadURL() {
    var p = new URLSearchParams(location.search);
    ["alt", "unc", "size", "halt"].forEach(function (k) { if (p.get(k)) $("c-" + k).value = p.get(k); });
    if (p.get("d") && p.get("t")) { $("c-date").value = p.get("d"); $("c-time").value = p.get("t"); S.timeSet = true; }
    if (p.get("halt")) $("c-hsame").checked = false;
    if (p.get("sky")) $("c-skyhook").checked = true;
    if (p.get("mal") && MALS.some(function (m) { return m.id === p.get("mal"); })) { $("c-mal").value = p.get("mal"); setMal(); }
    if (p.get("items") !== null) { var on = (p.get("items") || "").split("."); ITEMS.forEach(function (it) { $("c-on-" + it.id).checked = on.indexOf(it.id) >= 0; }); }
    mainWeight();
    ITEMS.forEach(function (it) { ["lb", "lo", "hi"].forEach(function (k) { var v = p.get(k + "-" + it.id); if (v) $("c-" + k + "-" + it.id).value = v; }); });
    $("c-haltrow").classList.toggle("hidden", $("c-hsame").checked);
    var lat = parseFloat(p.get("lat")), lng = parseFloat(p.get("lng"));
    if (isFinite(lat) && isFinite(lng)) setSpot(lat, lng, true);
  }

  // ---------- finding the area: same as the winds page and demo planner ----------
  // Our dropzone list first (pick from the menu or type part of a name), then any address or place, coordinates or MGRS.
  function slug(dz) { return (dz.name + " " + dz.state).toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, ""); }
  function msg(t) { var r = $("c-qres"); r.textContent = ""; if (t) r.appendChild(el("p", "meta", t)); }
  var sel = $("c-dz"), byState = {}, dzMarker = L.layerGroup().addTo(map);
  DZ.forEach(function (dz, i) { (byState[dz.state] = byState[dz.state] || []).push(i); });
  Object.keys(byState).sort(function (a, b) { return ((window.STATES || {})[a] || a).localeCompare((window.STATES || {})[b] || b); }).forEach(function (st) {
    var g = document.createElement("optgroup"); g.label = (window.STATES || {})[st] || st;
    byState[st].sort(function (a, b) { return DZ[a].name.localeCompare(DZ[b].name); }).forEach(function (i) {
      var o = el("option", null, DZ[i].name + " (" + DZ[i].city + ")"); o.value = slug(DZ[i]); g.appendChild(o);
    });
    sel.appendChild(g);
  });
  // Show an area to tap in. The cutaway point itself is only set by tapping (or by typed coordinates).
  // Leaflet renders a string tooltip as HTML, so names from data go in as a text node.
  function txt(t) { var e = document.createElement("span"); e.textContent = t; return e; }
  function showArea(lat, lng, name, isDZ) {
    map.setView([lat, lng], isDZ ? 14 : 15);
    dzMarker.clearLayers();
    if (isDZ) L.circleMarker([lat, lng], { radius: 7, color: "#fff", weight: 2, fillColor: "#d9822b", fillOpacity: 1 }).addTo(dzMarker).bindTooltip(txt(name), { direction: "top" });
    msg("Showing " + name + ". Now tap where you cut away.");
  }
  function pickDZ(s) {
    var dz = DZ.filter(function (x) { return slug(x) === s; })[0];
    if (!dz) return false;
    sel.value = s; $("c-q").value = "";
    showArea(dz.lat, dz.lng, dz.name + ", " + dz.city + ", " + dz.state, true);
    return true;
  }
  sel.addEventListener("change", function () { if (sel.value) pickDZ(sel.value); });
  function search(e) {
    if (e) e.preventDefault();
    var q = $("c-q").value.trim();
    if (!q) return;
    var c = WX.parseCoords(q);
    if (c) { msg(""); sel.value = ""; setSpot(c.lat, c.lng, true); return; }
    var ql = q.toLowerCase(), hits = DZ.filter(function (dz) { return q.length >= 3 && dz.name.toLowerCase().indexOf(ql) >= 0; });
    if (hits.length === 1) { pickDZ(slug(hits[0])); return; }
    msg("Searching…");
    WX.geocode(q, S.spot).then(function (list) {
      msg("");
      var all = hits.slice(0, 4).map(function (dz) { return { name: dz.name + " (dropzone), " + dz.city + ", " + dz.state, dz: dz }; }).concat(list);
      if (!all.length) { msg("Nothing found. Try a city and state, a full address, coordinates or an MGRS grid, or tap the map."); return; }
      var ul = el("ul", "wqlist");
      all.forEach(function (r) {
        var li = el("li"), b = el("button", "wlink", r.name); b.type = "button";
        b.addEventListener("click", function () { if (r.dz) pickDZ(slug(r.dz)); else { sel.value = ""; showArea(r.lat, r.lng, r.name, false); } });
        li.appendChild(b); ul.appendChild(li);
      });
      $("c-qres").appendChild(ul);
    }).catch(function () { msg(hits.length ? "" : "Place search isn't available right now. Coordinates, MGRS, the dropzone menu and tapping the map still work."); if (hits.length) pickDZ(slug(hits[0])); });
  }

  // ---------- wire up ----------
  buildItems();
  buildMals(); setMal();
  $("c-tools").classList.remove("hidden");
  $("c-qform").addEventListener("submit", search);
  $("c-near").addEventListener("click", function () {
    if (!navigator.geolocation) return;
    msg("Finding you…");
    navigator.geolocation.getCurrentPosition(function (p) { sel.value = ""; showArea(p.coords.latitude, p.coords.longitude, "where you are", false); },
      function () { msg("Couldn't get your location. Search, pick a dropzone or tap the map instead."); }, { enableHighAccuracy: true, timeout: 10000 });
  });
  $("c-now").addEventListener("click", function () { S.timeSet = false; if (S.data) { var n = WX.localNow(S.data); $("c-date").value = n.slice(0, 10); $("c-time").value = n.slice(11, 16); } compute(); });
  ["c-date", "c-time"].forEach(function (id) { $(id).addEventListener("change", function () { S.timeSet = true; compute(); }); });
  ["c-alt", "c-unc", "c-halt"].forEach(function (id) { $(id).addEventListener("change", compute); });
  $("c-size").addEventListener("change", function () { mainWeight(); rates(); compute(); });
  $("c-hsame").addEventListener("change", function () { $("c-haltrow").classList.toggle("hidden", $("c-hsame").checked); if (!$("c-hsame").checked && !$("c-halt").value) $("c-halt").value = $("c-alt").value; compute(); });
  $("c-skyhook").addEventListener("change", compute);
  $("c-mal").addEventListener("change", function () { setMal(); rates(); compute(); track("cutaway_malfunction", { type: $("c-mal").value }); });
  ITEMS.forEach(function (it) {
    $("c-on-" + it.id).addEventListener("change", compute);
    ["lb", "lo", "hi"].forEach(function (k) { $("c-" + k + "-" + it.id).addEventListener("change", function () { rates(); compute(); }); });
  });
  $("c-reset").addEventListener("click", function () { ITEMS.forEach(function (it) { ["lo", "hi", "lb"].forEach(function (k) { $("c-" + k + "-" + it.id).value = it[k]; }); }); setMal(); mainWeight(); rates(); compute(); });
  $("c-share").addEventListener("click", function () { saveURL(); copy(location.href, $("c-share")); track("cutaway_share"); });
  var now = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString();
  $("c-date").value = now.slice(0, 10); $("c-time").value = now.slice(11, 16);
  loadURL();
  rates();
})();
