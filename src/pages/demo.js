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
