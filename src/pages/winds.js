// SkyManuals winds aloft. Forecast data: Open-Meteo (CC BY 4.0), NOAA GFS and HRRR models.
// Shared helpers come from windcore.js (window.WX). window.DZ is filled in by the builder.
(function () {
  var WX = window.WX, DZ = window.DZ || [];
  var $ = function (id) { return document.getElementById(id); };
  var el = WX.el, arrow = WX.arrow, speedClass = WX.speedClass, cardinal = WX.cardinal, fmtAlt = WX.fmtAlt;
  var hourLabel = WX.hourLabel, dayLabel = WX.dayLabel, LEVELS = WX.LEVELS, FT = WX.FT, KT_MPH = WX.KT_MPH, KT_FTS = WX.KT_FTS;
  var state = { unit: localStorage.getItem("winds_unit") || "kt", hour: 0, data: null, place: null, wx: null };

  function slug(dz) { return (dz.name + " " + dz.state).toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, ""); }
  function spd(kt) { return state.unit === "mph" ? Math.round(kt * KT_MPH) : Math.round(kt); }
  function profile(d, i) { return WX.profile(d, i); }
  function nearestDZ(la, lo) {
    var best = null, bd = 1e9;
    DZ.forEach(function (dz) { var m = WX.distMi(la, lo, dz.lat, dz.lng); if (m < bd) { bd = m; best = dz; } });
    return best ? { dz: best, mi: bd } : null;
  }

  function renderHours() {
    var box = $("w-hours"); box.textContent = "";
    state.data.hourly.time.slice(0, 13).forEach(function (t, i) {
      var b = el("button", i === state.hour ? "on" : "", i === 0 ? "Now" : hourLabel(t));
      b.type = "button";
      b.addEventListener("click", function () { state.hour = i; render(); });
      box.appendChild(b);
    });
  }

  function renderLadder(prof) {
    var box = $("w-ladder"); box.textContent = "";
    var u = state.unit;
    prof.slice().reverse().forEach(function (p) {
      var row = el("div", "wrow");
      row.appendChild(el("div", "walt", fmtAlt(p.alt)));
      var a = el("div", "warr"); a.appendChild(arrow(p.dir, p.kt)); row.appendChild(a);
      var s = el("div", "wspd " + speedClass(p.kt)); s.appendChild(el("b", null, String(spd(p.kt)))); s.appendChild(document.createTextNode(" " + u)); row.appendChild(s);
      row.appendChild(el("div", "wdir", "from " + Math.round(p.dir) + "° " + cardinal(p.dir)));
      row.appendChild(el("div", "wtmp", Math.round(p.t * 9 / 5 + 32) + "°F / " + Math.round(p.t) + "°C"));
      var bar = el("div", "wbar"); var fill = el("span", speedClass(p.kt)); fill.style.width = Math.min(100, p.kt / 70 * 100) + "%"; bar.appendChild(fill); row.appendChild(bar);
      box.appendChild(row);
    });
  }

  function renderGrid() {
    var d = state.data, n = Math.min(13, d.hourly.time.length), profs = [];
    for (var i = 0; i < n; i++) profs.push(profile(d, i));
    var alts = profs[0].map(function (p) { return p.alt; }).reverse();
    var tbl = $("w-grid"); tbl.textContent = "";
    var thead = el("thead"), tr = el("tr"); tr.appendChild(el("th", null, "Above ground"));
    d.hourly.time.slice(0, n).forEach(function (t, i) { tr.appendChild(el("th", i === state.hour ? "on" : "", i === 0 ? "Now" : hourLabel(t))); });
    thead.appendChild(tr); tbl.appendChild(thead);
    var tb = el("tbody");
    alts.forEach(function (a) {
      var r = el("tr"); r.appendChild(el("th", null, fmtAlt(a)));
      profs.forEach(function (pr, i) {
        var p = pr.filter(function (x) { return x.alt === a; })[0];
        var td = el("td", i === state.hour ? "on" : "");
        if (p) { td.appendChild(arrow(p.dir, p.kt)); td.appendChild(el("span", "g " + speedClass(p.kt), String(spd(p.kt)))); td.title = "From " + Math.round(p.dir) + "° at " + spd(p.kt) + " " + state.unit; }
        r.appendChild(td);
      });
      tb.appendChild(r);
    });
    tbl.appendChild(tb);
  }

  function renderSummary(prof) {
    var d = state.data, h = d.hourly, i = state.hour, box = $("w-summary"); box.textContent = "";
    var t = h.time[i], pl = state.place;
    box.appendChild(el("h2", null, pl.name));
    box.appendChild(el("p", "meta", dayLabel(t) + ", " + hourLabel(t) + " local (" + d.timezone_abbreviation + ") · ground elevation " + Math.round(d.elevation * FT).toLocaleString("en-US") + " ft MSL"));
    box.appendChild(el("p", "meta wcoords", WX.fmtLL(pl.lat, pl.lng) + " · MGRS " + WX.toMGRS(pl.lat, pl.lng)));
    var g = h.wind_gusts_10m[i], s = h.wind_speed_10m[i];
    var facts = el("ul", "wfacts");
    function fact(k, v) { var li = el("li"); li.appendChild(el("span", null, k)); li.appendChild(el("b", null, v)); facts.appendChild(li); }
    fact("Surface wind (forecast)", "from " + Math.round(h.wind_direction_10m[i]) + "° at " + spd(s) + " " + state.unit + (g != null ? ", gusts " + spd(g) : ""));
    var fz = h.freezing_level_height[i];
    if (fz != null) { var fza = (fz - d.elevation) * FT; fact("Freezing level", fza <= 200 ? "at the surface" : (Math.round(fza / 100) * 100).toLocaleString("en-US") + " ft above ground"); }
    var up = prof.filter(function (p) { return p.alt >= 10000 && p.alt <= 14000; }), mx = null;
    if (up.length) { mx = up.reduce(function (a, b) { return b.kt > a.kt ? b : a; }); fact("Strongest 10k to 14k ft", spd(mx.kt) + " " + state.unit + " at " + fmtAlt(mx.alt)); }
    box.appendChild(facts);
    renderBrief(box);
    var flags = el("div", "wflags");
    if (Math.max(s, g || 0) * KT_MPH > 14) flags.appendChild(el("p", "wflag", "Surface winds or gusts are over 14 mph, the student wind limit in the USPA Basic Safety Requirements (an S&TA can file a waiver). Licensed jumpers have no set limit, so use good judgment."));
    if (mx && mx.kt >= 40) flags.appendChild(el("p", "wflag", "Strong upper winds. Expect a longer spot and allow more time between groups on exit (SIM 4-7 C)."));
    var low = prof.filter(function (p) { return p.alt <= 3000; });
    if (low.length > 1) {
      var lo = low[0], hi = low[low.length - 1], diff = Math.abs(((hi.dir - lo.dir + 540) % 360) - 180);
      if (diff >= 90 && hi.kt >= 10) flags.appendChild(el("p", "wflag", "The wind direction changes by about " + Math.round(diff) + "° between the ground and 3,000 ft. Expect your canopy to drift differently in the pattern than up high."));
    }
    if (flags.childNodes.length) box.appendChild(flags);
    renderSeparation(prof);
  }

  // Quick briefing: the four altitudes a jumper cares about, plus what changes in the next 30 minutes
  // (people usually read this about half an hour before they jump).
  var BRIEF = [
    { k: "Jump altitude", sub: "13,000 ft AGL", alts: [13000] },
    { k: "Deployment", sub: "6,000 ft AGL", alts: [6000] },
    { k: "Decision altitude", sub: "2,500 ft AGL", alts: [2500] },
    { k: "Pattern", sub: "1,000 to 300 ft AGL", alts: [300, 1000] },
    { k: "Final", sub: "300 ft AGL to landing", alts: [0, 300] }
  ];
  function angDiff(a, b) { return Math.abs(((b - a + 540) % 360) - 180); }
  function isoAt(m) { return new Date(m * 60000).toISOString().slice(0, 16); }
  function baseIndex() {
    var d = state.data, h = d.hourly, n = h.time.length;
    if (state.hour !== 0) return state.hour;
    var f = (WX.mins(WX.localNow(d)) - WX.mins(h.time[0])) / 60;
    return Math.max(0, Math.min(n - 1, f));
  }
  // Surface wind at a local time in minutes: 15-minute data (HRRR in the US) when it covers it, else the hourly forecast.
  function surfAt(m) {
    var d = state.data, q = d.minutely_15, h = d.hourly;
    if (q && q.time && q.time.length > 1) {
      var t0 = WX.mins(q.time[0]), k = (m - t0) / 15;
      if (k >= 0 && k <= q.time.length - 1 && q.wind_speed_10m[Math.floor(k)] != null) {
        var i0 = Math.floor(k), i1 = Math.min(q.time.length - 1, i0 + 1), f = k - i0;
        var g0 = q.wind_gusts_10m[i0], g1 = q.wind_gusts_10m[i1];
        var a = WX.uv(q.wind_speed_10m[i0], q.wind_direction_10m[i0]), b = WX.uv(q.wind_speed_10m[i1] != null ? q.wind_speed_10m[i1] : q.wind_speed_10m[i0], q.wind_direction_10m[i1] != null ? q.wind_direction_10m[i1] : q.wind_direction_10m[i0]);
        var w = WX.fromUV(a[0] + f * (b[0] - a[0]), a[1] + f * (b[1] - a[1]));
        return { kt: w[0], dir: w[1], g: g0 == null ? null : g0 + f * ((g1 == null ? g0 : g1) - g0) };
      }
    }
    var x = Math.max(0, Math.min(h.time.length - 1, (m - WX.mins(h.time[0])) / 60)), j = Math.floor(x), j1 = Math.min(h.time.length - 1, j + 1), ff = x - j;
    var c = WX.uv(h.wind_speed_10m[j], h.wind_direction_10m[j]), e = WX.uv(h.wind_speed_10m[j1], h.wind_direction_10m[j1]);
    var ww = WX.fromUV(c[0] + ff * (e[0] - c[0]), c[1] + ff * (e[1] - c[1]));
    var gj = h.wind_gusts_10m[j], gj1 = h.wind_gusts_10m[j1];
    return { kt: ww[0], dir: ww[1], g: gj == null ? null : gj + ff * ((gj1 == null ? gj : gj1) - gj) };
  }
  function renderBrief(box) {
    var d = state.data, h = d.hourly, n = h.time.length, u = state.unit;
    var i0 = baseIndex(), i1 = Math.min(n - 1, i0 + 0.5);
    var m0 = state.hour === 0 ? WX.mins(WX.localNow(d)) : WX.mins(h.time[i0]), m1 = m0 + 30;
    var alts = [13000, 6000, 2500, 1000, 300, 0];
    function byAlt(pr) { var o = {}; pr.forEach(function (p) { o[p.alt] = p; }); return o; }
    var now = byAlt(WX.profile(d, i0, alts)), later = byAlt(WX.profile(d, i1, alts));
    var wrap = el("div", "wbrief");
    wrap.appendChild(el("h3", null, "Quick briefing" + (state.hour === 0 ? " for right now (" + WX.timeLabel(isoAt(m0)) + ")" : " for " + hourLabel(h.time[i0]))));
    var ul = el("ul", "wbrief-list");
    BRIEF.forEach(function (b) {
      var ps = b.alts.map(function (a) { return now[a]; }).filter(Boolean);
      var li = el("li");
      var lab = el("div", "wb-k"); lab.appendChild(el("b", null, b.k)); lab.appendChild(el("span", null, b.sub)); li.appendChild(lab);
      if (!ps.length) { li.appendChild(el("div", "wb-v", "not available")); ul.appendChild(li); return; }
      var top = ps[ps.length - 1], v = el("div", "wb-v");
      v.appendChild(arrow(top.dir, top.kt));
      var txt;
      if (ps.length > 1) {
        var lo = ps[0], d1 = Math.round(lo.dir), d2 = Math.round(top.dir), s1 = spd(lo.kt), s2 = spd(top.kt);
        txt = "from " + (angDiff(lo.dir, top.dir) < 10 ? d2 + "° " + cardinal(top.dir) : d1 + "° to " + d2 + "°") + " at " + (s1 === s2 ? s1 : Math.min(s1, s2) + " to " + Math.max(s1, s2)) + " " + u;
      } else txt = "from " + Math.round(top.dir) + "° " + cardinal(top.dir) + " at " + spd(top.kt) + " " + u;
      var sp = el("b", speedClass(Math.max.apply(null, ps.map(function (p) { return p.kt; }))), txt);
      v.appendChild(sp); li.appendChild(v); ul.appendChild(li);
    });
    wrap.appendChild(ul);

    // What changes in the next 30 minutes.
    var notes = [];
    BRIEF.forEach(function (b) {
      // One note per band: for Final, the altitude with the bigger change.
      var best = null;
      b.alts.forEach(function (a) {
        var p = now[a], q = later[a]; if (!p || !q) return;
        var name = b.k + (b.alts.length > 1 ? " (" + fmtAlt(a) + ")" : "");
        var dk = q.kt - p.kt, turn = angDiff(p.dir, q.dir), t = null, score = 0;
        if (Math.abs(dk) >= 5) { t = name + ": " + (dk > 0 ? "picking up" : "easing") + " from " + spd(p.kt) + " to " + spd(q.kt) + " " + u + "."; score = Math.abs(dk) * 10; }
        else if (turn >= 45 && Math.min(p.kt, q.kt) >= 7) { t = name + ": direction shifting from " + Math.round(p.dir) + "° to " + Math.round(q.dir) + "°."; score = turn; }
        if (t && (!best || score > best.score)) best = { t: t, score: score };
      });
      if (best) notes.push(best.t);
    });
    var s0 = surfAt(m0), mx = { kt: s0.kt, g: s0.g || 0, dir: s0.dir }, turned = 0;
    for (var m = m0 + 5; m <= m1; m += 5) {
      var sx = surfAt(m);
      if (sx.kt > mx.kt) mx.kt = sx.kt;
      if ((sx.g || 0) > mx.g) mx.g = sx.g;
      if (Math.min(sx.kt, s0.kt) >= 5) turned = Math.max(turned, angDiff(s0.dir, sx.dir));
    }
    var nowMax = Math.max(s0.kt, s0.g || 0), laterMax = Math.max(mx.kt, mx.g);
    if (nowMax * KT_MPH <= 14 && laterMax * KT_MPH > 14) notes.push("Surface: winds or gusts climb past 14 mph, the student limit (up to " + spd(laterMax) + " " + u + ").");
    else if (mx.g - (s0.g || 0) >= 5) notes.push("Surface: gusts building from " + spd(s0.g || 0) + " to " + spd(mx.g) + " " + u + ".");
    else if (mx.kt - s0.kt >= 5) notes.push("Surface: wind picking up from " + spd(s0.kt) + " to " + spd(mx.kt) + " " + u + ".");
    if (turned >= 45) notes.push("Surface: wind direction shifting by about " + Math.round(turned) + "°. Recheck the windsock before you land.");
    var nb = el("div", "wbrief-next" + (notes.length ? " warn" : ""));
    nb.appendChild(el("b", null, "Next 30 minutes (until " + WX.timeLabel(isoAt(m1)) + "): "));
    if (notes.length) { var nl = el("ul"); notes.forEach(function (t) { nl.appendChild(el("li", null, t)); }); nb.appendChild(nl); }
    else nb.appendChild(document.createTextNode("no significant changes expected."));
    wrap.appendChild(nb);
    wrap.appendChild(el("p", "meta", "Forecast winds, not measurements. Check the windsock and the latest observation before you board."));
    box.appendChild(wrap);
  }

  // Nearest airport weather station: what the wind is actually doing on the ground right now.
  function renderObs() {
    var box = $("w-obs"); box.textContent = "";
    var r = state.wx, pl = state.place;
    if (r === "loading") { box.appendChild(el("p", "meta", "Checking the nearest airport weather station…")); return; }
    if (!r || !r.stations || !r.stations.length) { box.appendChild(el("p", "meta", r ? "No airport weather station reports within about 50 miles." : "Airport weather isn't available right now.")); return; }
    var st = r.stations[0];
    box.appendChild(el("h3", null, "Nearest weather station: " + st.id + (st.name ? " " + st.name.replace(/, [A-Z]{2}$/, "") : "")));
    box.appendChild(el("p", "meta", Math.round(st.mi * 10) / 10 + " mi " + cardinal(st.brg) + " of " + (pl.short || "here") + " · observed " + WX.ago(st.time) + (st.cat ? " · " + st.cat : "")));
    var p = el("p", "wobs-now"); var a = arrow(+st.wdir || 0, st.wspd || 0);
    if (st.wdir !== "VRB" && st.wspd) p.appendChild(a);
    p.appendChild(el("b", null, WX.obsLine(st, state.unit)));
    box.appendChild(p);
    box.appendChild(el("code", "wraw-ob", st.raw));
    if (r.stations.length > 1) {
      var more = el("details", "wmore"); more.appendChild(el("summary", null, "Other stations nearby (" + (r.stations.length - 1) + ")"));
      var ul = el("ul");
      r.stations.slice(1, 8).forEach(function (x) { ul.appendChild(el("li", null, x.id + " (" + Math.round(x.mi) + " mi " + cardinal(x.brg) + "): " + WX.obsLine(x, state.unit))); });
      more.appendChild(ul); box.appendChild(more);
    }
    box.appendChild(el("p", "meta", "The forecast above is the weather model's estimate for this exact spot. The station is a real measurement at the airport, so it can differ, especially near terrain or storms."));
  }

  // Exit separation, per SIM 4-7 C: 1,000 ft between solo jumpers, 1,500 ft between small groups.
  function renderSeparation(prof) {
    var exitAlt = +$("w-exit").value, airspeed = +$("w-ias").value;
    var p = prof.filter(function (x) { return x.alt === exitAlt; })[0] || prof[prof.length - 1];
    var gs = Math.max(20, airspeed - p.kt);
    var out = $("w-sep-out"); out.textContent = "";
    out.appendChild(el("p", null, "Headwind at " + fmtAlt(p.alt) + " (jump run flown into the wind): " + spd(p.kt) + " " + state.unit + ". Estimated ground speed: " + Math.round(gs) + " kt."));
    var ul = el("ul");
    ul.appendChild(el("li", null, "Solo jumpers (1,000 ft): about " + Math.round(1000 / (gs * KT_FTS)) + " seconds apart"));
    ul.appendChild(el("li", null, "Small groups (1,500 ft): about " + Math.round(1500 / (gs * KT_FTS)) + " seconds apart, more for bigger groups"));
    out.appendChild(ul);
    if (airspeed - p.kt < 20) out.appendChild(el("p", "wflag", "The headwind is close to the jump-run airspeed. Talk to your pilot and S&TA before planning anything."));
  }

  // Raw model levels for the selected hour, for jumpers who work the spot by hand.
  function renderRaw() {
    var d = state.data, h = d.hourly, i = state.hour, tb = $("w-raw-body"); tb.textContent = "";
    var rows = [];
    LEVELS.forEach(function (L) {
      var gh = h["geopotential_height_" + L + "hPa"][i];
      if (gh == null) return;
      rows.push({ lvl: L + " hPa", msl: gh * FT, agl: (gh - d.elevation) * FT, dir: h["wind_direction_" + L + "hPa"][i], kt: h["wind_speed_" + L + "hPa"][i], t: h["temperature_" + L + "hPa"][i] });
    });
    rows.sort(function (a, b) { return b.msl - a.msl; });
    rows.push({ lvl: "10 m (surface)", msl: d.elevation * FT + 33, agl: 33, dir: h.wind_direction_10m[i], kt: h.wind_speed_10m[i], t: h.temperature_2m[i] });
    var c = function (v, n) { return v == null ? "" : n ? v.toFixed(n) : String(Math.round(v)); };
    var comma = function (s) { return s.replace(/\B(?=(\d{3})+(?!\d))/g, ","); };
    rows.forEach(function (r) {
      var tr = el("tr", r.agl <= 0 ? "under" : "");
      [r.lvl, comma(c(r.msl)), r.agl <= 0 ? "below ground" : comma(c(r.agl)), c(r.dir), c(r.kt), c(state.unit === "mph" ? r.kt * KT_MPH : r.kt * 1.852), c(r.t, 1)]
        .forEach(function (x) { tr.appendChild(el("td", null, x)); });
      tb.appendChild(tr);
    });
    $("w-raw-speed2").textContent = state.unit === "mph" ? "mph" : "km/h";
    $("w-raw-when").textContent = h.time[i].replace("T", " ") + " local (" + d.timezone_abbreviation + "), grid point " + d.latitude.toFixed(3) + ", " + d.longitude.toFixed(3) + ", model ground elevation " + Math.round(d.elevation * FT).toLocaleString("en-US") + " ft MSL.";
  }

  function csv() {
    var d = state.data, h = d.hourly, out = [["time_local", "level", "height_msl_ft", "height_agl_ft", "wind_from_deg_true", "wind_kt", "temp_c"].join(",")];
    h.time.forEach(function (t, i) {
      out.push([t, "10m", Math.round(d.elevation * FT + 33), 33, h.wind_direction_10m[i], h.wind_speed_10m[i], h.temperature_2m[i]].join(","));
      LEVELS.forEach(function (L) {
        var gh = h["geopotential_height_" + L + "hPa"][i];
        if (gh == null) return;
        out.push([t, L + "hPa", Math.round(gh * FT), Math.round((gh - d.elevation) * FT), h["wind_direction_" + L + "hPa"][i], h["wind_speed_" + L + "hPa"][i], h["temperature_" + L + "hPa"][i]].join(","));
      });
    });
    var a = document.createElement("a");
    a.href = URL.createObjectURL(new Blob([out.join("\n") + "\n"], { type: "text/csv" }));
    a.download = "winds-" + (state.place.name.split(",")[0] || "location").toLowerCase().replace(/[^a-z0-9]+/g, "-") + "-" + h.time[0].slice(0, 13).replace("T", "-") + ".csv";
    document.body.appendChild(a); a.click(); a.remove();
    if (typeof gtag === "function") gtag("event", "winds_csv", { place: state.place.name });
  }
  $("w-csv").addEventListener("click", function () { if (state.data) csv(); });

  function render() {
    if (!state.data) return;
    var prof = profile(state.data, state.hour);
    renderHours(); renderSummary(prof); renderObs(); renderLadder(prof); renderGrid(); renderRaw();
    $("w-out").classList.remove("hidden");
  }

  function demoLink(place) {
    var q = "?lat=" + place.lat.toFixed(5) + "&lng=" + place.lng.toFixed(5) + (place.name ? "&name=" + encodeURIComponent(place.name) : "");
    $("w-demo").href = "/winds/demo/" + q;
  }

  function load(place) {
    state.place = place; state.hour = 0; state.wx = "loading";
    demoLink(place);
    $("w-status").textContent = "Loading the forecast for " + place.name + "…";
    $("w-out").classList.add("hidden");
    WX.forecast(place.lat, place.lng, { hours: 13, m15: 60 }).then(function (d) {
      if (state.place !== place) return;
      state.data = d; $("w-status").textContent = ""; render();
      if (typeof gtag === "function") gtag("event", "winds_view", { place: place.name });
    }).catch(function () {
      if (state.place !== place) return;
      var st = $("w-status"); st.textContent = "Couldn't load the forecast right now. ";
      var b = el("button", "wretry", "Try again"); b.type = "button";
      b.addEventListener("click", function () { load(place); });
      st.appendChild(b);
    });
    WX.airports(place.lat, place.lng).then(function (r) { if (state.place === place) { state.wx = r; if (state.data) renderObs(); } })
      .catch(function () { if (state.place === place) { state.wx = null; if (state.data) renderObs(); } });
  }

  // Dropzone picker
  var sel = $("w-dz"), byState = {};
  DZ.forEach(function (dz, i) { (byState[dz.state] = byState[dz.state] || []).push(i); });
  Object.keys(byState).sort(function (a, b) { return (window.STATES[a] || a).localeCompare(window.STATES[b] || b); }).forEach(function (st) {
    var g = document.createElement("optgroup"); g.label = window.STATES[st] || st;
    byState[st].sort(function (a, b) { return DZ[a].name.localeCompare(DZ[b].name); }).forEach(function (i) {
      var o = el("option", null, DZ[i].name + " (" + DZ[i].city + ")"); o.value = slug(DZ[i]); g.appendChild(o);
    });
    sel.appendChild(g);
  });
  function pickDZ(s) {
    var dz = DZ.filter(function (x) { return slug(x) === s; })[0];
    if (!dz) return false;
    sel.value = s; $("w-q").value = ""; $("w-qres").textContent = "";
    history.replaceState(null, "", "?dz=" + s);
    document.title = "Winds Aloft: " + dz.name + " | Sky Manuals";
    load({ name: dz.name + ", " + dz.city + ", " + dz.state, short: dz.name, lat: dz.lat, lng: dz.lng });
    return true;
  }
  sel.addEventListener("change", function () { if (sel.value) pickDZ(sel.value); });

  // Any location: exact coordinates, with the nearest dropzone offered as a shortcut.
  function pickPoint(lat, lng, name) {
    sel.value = ""; $("w-q").value = "";
    var near = nearestDZ(lat, lng), hint = $("w-qres"); hint.textContent = "";
    var label = name || WX.fmtLL(lat, lng);
    history.replaceState(null, "", "?lat=" + lat.toFixed(5) + "&lng=" + lng.toFixed(5) + (name ? "&name=" + encodeURIComponent(name) : ""));
    document.title = "Winds Aloft: " + label.split(",")[0] + " | Sky Manuals";
    if (near && near.mi < 30) {
      var p = el("p", "meta", "Nearest dropzone: " + near.dz.name + ", " + Math.round(near.mi * 10) / 10 + " mi away. ");
      var b = el("button", "wlink", "Show its winds"); b.type = "button";
      b.addEventListener("click", function () { pickDZ(slug(near.dz)); });
      p.appendChild(b); hint.appendChild(p);
    }
    load({ name: label, short: name ? name.split(",")[0] : "this spot", lat: lat, lng: lng });
  }

  $("w-near").addEventListener("click", function () {
    var btn = this;
    if (!navigator.geolocation) { btn.textContent = "Location not available"; return; }
    btn.textContent = "Finding you…";
    navigator.geolocation.getCurrentPosition(function (pos) {
      btn.textContent = "Near me";
      pickPoint(pos.coords.latitude, pos.coords.longitude, "Your location");
    }, function () { btn.textContent = "Couldn't get your location"; }, { timeout: 10000, enableHighAccuracy: true });
  });

  // Search: coordinates and MGRS are read directly; anything else is a place or address.
  function search(ev) {
    if (ev) ev.preventDefault();
    var q = $("w-q").value.trim(), res = $("w-qres");
    if (!q) return;
    var c = WX.parseCoords(q);
    if (c) { pickPoint(c.lat, c.lng, c.kind === "MGRS" ? "MGRS " + WX.toMGRS(c.lat, c.lng) : null); return; }
    var ql = q.toLowerCase(), hits = DZ.filter(function (dz) { return q.length >= 3 && dz.name.toLowerCase().indexOf(ql) >= 0; });
    res.textContent = "";
    if (hits.length === 1) { pickDZ(slug(hits[0])); return; }
    res.appendChild(el("p", "meta", "Searching…"));
    WX.geocode(q, state.place).then(function (list) {
      res.textContent = "";
      var all = hits.slice(0, 4).map(function (dz) { return { name: dz.name + " (dropzone), " + dz.city + ", " + dz.state, dz: dz }; }).concat(list);
      if (!all.length) { res.appendChild(el("p", "meta", "Nothing found. Try a city and state, a full address, coordinates or an MGRS grid.")); return; }
      var ul = el("ul", "wqlist");
      all.forEach(function (r) {
        var li = el("li"), b = el("button", "wlink", r.name); b.type = "button";
        b.addEventListener("click", function () { if (r.dz) pickDZ(slug(r.dz)); else pickPoint(r.lat, r.lng, r.name); });
        li.appendChild(b); ul.appendChild(li);
      });
      res.appendChild(ul);
    }).catch(function () { res.textContent = ""; res.appendChild(el("p", "meta", "Place search isn't available right now. Coordinates and MGRS still work.")); });
  }
  $("w-qform").addEventListener("submit", search);

  // Units
  function setUnit(u) {
    state.unit = u; localStorage.setItem("winds_unit", u);
    $("w-kt").classList.toggle("on", u === "kt"); $("w-mph").classList.toggle("on", u === "mph");
    render();
  }
  $("w-kt").addEventListener("click", function () { setUnit("kt"); });
  $("w-mph").addEventListener("click", function () { setUnit("mph"); });
  $("w-exit").addEventListener("change", render);
  $("w-ias").addEventListener("input", render);
  $("w-kt").classList.toggle("on", state.unit === "kt"); $("w-mph").classList.toggle("on", state.unit === "mph");

  $("w-tools").classList.remove("hidden");
  var q = new URLSearchParams(location.search), qs = q.get("dz");
  if (!(qs && pickDZ(qs))) {
    var la = parseFloat(q.get("lat")), lo = parseFloat(q.get("lng"));
    if (isFinite(la) && isFinite(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180) pickPoint(la, lo, (q.get("name") || "").slice(0, 120) || null);
    else $("w-status").textContent = "Pick a dropzone, search any location, or tap Near me to see the winds.";
  }
})();
