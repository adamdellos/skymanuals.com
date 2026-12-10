// SkyManuals winds aloft. Forecast data: Open-Meteo (CC BY 4.0), NOAA GFS and HRRR models.
// window.DZ is filled in by the builder from the dropzone lists.
(function () {
  var DZ = window.DZ || [];
  var $ = function (id) { return document.getElementById(id); };
  var LEVELS = [1000, 975, 950, 925, 900, 850, 800, 700, 600, 500, 400];
  var ALTS = [0, 1000, 2000, 3000, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 11000, 12000, 13000, 14000, 15000, 16000, 18000];
  var FT = 3.28084, KT_MPH = 1.15078, KT_FTS = 1.68781;
  var state = { unit: localStorage.getItem("winds_unit") || "kt", hour: 0, data: null, place: null };

  function slug(dz) { return (dz.name + " " + dz.state).toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, ""); }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function spd(kt) { return state.unit === "mph" ? Math.round(kt * KT_MPH) : Math.round(kt); }
  function fmtAlt(ft) { return ft === 0 ? "Surface" : ft.toLocaleString("en-US") + " ft"; }
  function speedClass(kt) { return kt < 10 ? "w0" : kt < 20 ? "w1" : kt < 30 ? "w2" : kt < 40 ? "w3" : kt < 60 ? "w4" : "w5"; }
  function cardinal(deg) { return ["N", "NNE", "NE", "ENE", "E", "ESE", "SE", "SSE", "S", "SSW", "SW", "WSW", "W", "WNW", "NW", "NNW"][Math.round(deg / 22.5) % 16]; }

  // Arrow points the way the wind blows (downwind), like a drift arrow on a spot.
  function arrow(fromDeg, kt) {
    var ns = "http://www.w3.org/2000/svg";
    var svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "-12 -12 24 24"); svg.setAttribute("class", "warrow " + speedClass(kt));
    svg.setAttribute("aria-hidden", "true");
    var p = document.createElementNS(ns, "path");
    p.setAttribute("d", "M0,-9 L6,3 L1.5,1.5 L1.5,9 L-1.5,9 L-1.5,1.5 L-6,3 Z");
    p.setAttribute("transform", "rotate(" + ((fromDeg + 180) % 360) + ")");
    svg.appendChild(p);
    return svg;
  }

  function uv(kt, deg) { var r = deg * Math.PI / 180; return [-kt * Math.sin(r), -kt * Math.cos(r)]; }
  function fromUV(u, v) { return [Math.sqrt(u * u + v * v), (Math.atan2(-u, -v) * 180 / Math.PI + 360) % 360]; }

  // Build a profile (height AGL in ft, u, v, temp C) for hour i, then interpolate to ALTS.
  function profile(d, i) {
    var h = d.hourly, elev = d.elevation, pts = [];
    var s = uv(h.wind_speed_10m[i], h.wind_direction_10m[i]);
    pts.push({ z: 0, u: s[0], v: s[1], t: h.temperature_2m[i] });
    LEVELS.forEach(function (L) {
      var gh = h["geopotential_height_" + L + "hPa"][i], ws = h["wind_speed_" + L + "hPa"][i], wd = h["wind_direction_" + L + "hPa"][i];
      if (gh == null || ws == null || wd == null) return;
      var z = (gh - elev) * FT;
      if (z <= 30) return; // level is underground here
      var c = uv(ws, wd);
      pts.push({ z: z, u: c[0], v: c[1], t: h["temperature_" + L + "hPa"][i] });
    });
    pts.sort(function (a, b) { return a.z - b.z; });
    var top = pts[pts.length - 1].z;
    return ALTS.filter(function (a) { return a <= top; }).map(function (a) {
      var j = 0; while (j < pts.length - 2 && pts[j + 1].z < a) j++;
      var p0 = pts[j], p1 = pts[j + 1], f = p1.z === p0.z ? 0 : Math.max(0, Math.min(1, (a - p0.z) / (p1.z - p0.z)));
      var u = p0.u + f * (p1.u - p0.u), v = p0.v + f * (p1.v - p0.v), w = fromUV(u, v);
      return { alt: a, kt: w[0], dir: w[1], t: p0.t + f * (p1.t - p0.t) };
    });
  }

  function hourLabel(iso) {
    var hh = +iso.slice(11, 13), ap = hh < 12 ? "am" : "pm";
    return ((hh + 11) % 12 + 1) + ap;
  }
  function dayLabel(iso) {
    var d = new Date(iso.slice(0, 10) + "T12:00:00");
    return d.toLocaleDateString("en-US", { weekday: "short", month: "short", day: "numeric" });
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
    d.hourly.time.slice(0, n).forEach(function (t, i) { var th = el("th", i === state.hour ? "on" : "", i === 0 ? "Now" : hourLabel(t)); tr.appendChild(th); });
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
    var t = h.time[i];
    box.appendChild(el("h2", null, state.place.name));
    box.appendChild(el("p", "meta", dayLabel(t) + ", " + hourLabel(t) + " local (" + d.timezone_abbreviation + ") · ground elevation " + Math.round(d.elevation * FT).toLocaleString("en-US") + " ft MSL"));
    var g = h.wind_gusts_10m[i], s = h.wind_speed_10m[i];
    var facts = el("ul", "wfacts");
    function fact(k, v) { var li = el("li"); li.appendChild(el("span", null, k)); li.appendChild(el("b", null, v)); facts.appendChild(li); }
    fact("Surface wind", "from " + Math.round(h.wind_direction_10m[i]) + "° at " + spd(s) + " " + state.unit + (g != null ? ", gusts " + spd(g) : ""));
    var fz = h.freezing_level_height[i];
    if (fz != null) { var fza = (fz - d.elevation) * FT; fact("Freezing level", fza <= 200 ? "at the surface" : Math.round(fza / 100) * 100 + " ft above ground"); }
    var up = prof.filter(function (p) { return p.alt >= 10000 && p.alt <= 14000; });
    if (up.length) { var mx = up.reduce(function (a, b) { return b.kt > a.kt ? b : a; }); fact("Strongest 10k to 14k ft", spd(mx.kt) + " " + state.unit + " at " + fmtAlt(mx.alt)); }
    box.appendChild(facts);
    var flags = el("div", "wflags");
    if (Math.max(s, g || 0) * KT_MPH > 14) flags.appendChild(el("p", "wflag", "Surface winds or gusts are over 14 mph, the student wind limit in the USPA Basic Safety Requirements (an S&TA can file a waiver). Licensed jumpers have no set limit, so use good judgment."));
    if (up.length && mx.kt >= 40) flags.appendChild(el("p", "wflag", "Strong upper winds. Expect a longer spot and allow more time between groups on exit (SIM 4-7 C)."));
    var low = prof.filter(function (p) { return p.alt <= 3000; });
    if (low.length > 1) {
      var lo = low[0], hi = low[low.length - 1], diff = Math.abs(((hi.dir - lo.dir + 540) % 360) - 180);
      if (diff >= 90 && hi.kt >= 10) flags.appendChild(el("p", "wflag", "The wind direction changes by about " + Math.round(diff) + "° between the ground and 3,000 ft. Expect your canopy to drift differently in the pattern than up high."));
    }
    if (flags.childNodes.length) box.appendChild(flags);
    renderSeparation(prof);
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
    function row(cells, under) {
      var tr = el("tr", under ? "under" : "");
      cells.forEach(function (c) { tr.appendChild(el("td", null, c)); });
      tb.appendChild(tr);
    }
    var rows = [];
    LEVELS.forEach(function (L) {
      var gh = h["geopotential_height_" + L + "hPa"][i];
      if (gh == null) return;
      rows.push({ lvl: L + " hPa", msl: gh * FT, agl: (gh - d.elevation) * FT, dir: h["wind_direction_" + L + "hPa"][i], kt: h["wind_speed_" + L + "hPa"][i], t: h["temperature_" + L + "hPa"][i] });
    });
    rows.sort(function (a, b) { return b.msl - a.msl; });
    rows.push({ lvl: "10 m (surface)", msl: d.elevation * FT + 33, agl: 33, dir: h.wind_direction_10m[i], kt: h.wind_speed_10m[i], t: h.temperature_2m[i] });
    rows.forEach(function (r) {
      var c = function (v, n) { return v == null ? "" : n ? v.toFixed(n) : String(Math.round(v)); };
      row([r.lvl, c(r.msl).replace(/\B(?=(\d{3})+(?!\d))/g, ","), r.agl <= 0 ? "below ground" : c(r.agl).replace(/\B(?=(\d{3})+(?!\d))/g, ","),
           c(r.dir), c(r.kt), c(state.unit === "mph" ? r.kt * KT_MPH : r.kt * 1.852), c(r.t, 1)], r.agl <= 0);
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
    renderHours(); renderSummary(prof); renderLadder(prof); renderGrid(); renderRaw();
    $("w-out").classList.remove("hidden");
  }

  function load(place) {
    state.place = place; state.hour = 0;
    $("w-status").textContent = "Loading the forecast for " + place.name + "…";
    $("w-out").classList.add("hidden");
    var v = ["wind_speed_10m", "wind_direction_10m", "wind_gusts_10m", "temperature_2m", "freezing_level_height"];
    LEVELS.forEach(function (L) { ["wind_speed_", "wind_direction_", "temperature_", "geopotential_height_"].forEach(function (k) { v.push(k + L + "hPa"); }); });
    var url = "https://api.open-meteo.com/v1/forecast?latitude=" + place.lat.toFixed(4) + "&longitude=" + place.lng.toFixed(4) +
      "&hourly=" + v.join(",") + "&wind_speed_unit=kn&timezone=auto&forecast_hours=13&models=gfs_seamless";
    var key = "winds:" + url, cached = null;
    try { cached = JSON.parse(sessionStorage.getItem(key) || "null"); } catch (e) {}
    function show(d) {
      if (state.place !== place) return;
      state.data = d;
      $("w-status").textContent = "";
      render();
    }
    if (cached && Date.now() - cached.at < 15 * 60 * 1000) { show(cached.d); return; }
    function get(tries) {
      return fetch(url).then(function (r) { if (!r.ok) throw new Error("HTTP " + r.status); return r.json(); }).catch(function (e) {
        if (tries <= 1) throw e;
        return new Promise(function (res) { setTimeout(res, 1500); }).then(function () { return get(tries - 1); });
      });
    }
    get(3).then(function (d) {
      try { sessionStorage.setItem(key, JSON.stringify({ at: Date.now(), d: d })); } catch (e) {}
      show(d);
      if (typeof gtag === "function") gtag("event", "winds_view", { place: place.name });
    }).catch(function () {
      if (state.place !== place) return;
      var st = $("w-status"); st.textContent = "Couldn't load the forecast right now. ";
      var b = el("button", "wretry", "Try again"); b.type = "button";
      b.addEventListener("click", function () { load(place); });
      st.appendChild(b);
    });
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
    sel.value = s;
    history.replaceState(null, "", "?dz=" + s);
    document.title = "Winds Aloft: " + dz.name + " | Sky Manuals";
    load({ name: dz.name + ", " + dz.city + ", " + dz.state, lat: dz.lat, lng: dz.lng });
    return true;
  }
  sel.addEventListener("change", function () { if (sel.value) pickDZ(sel.value); });

  $("w-near").addEventListener("click", function () {
    var btn = this;
    if (!navigator.geolocation) { btn.textContent = "Location not available"; return; }
    btn.textContent = "Finding you…";
    navigator.geolocation.getCurrentPosition(function (pos) {
      btn.textContent = "Near me";
      var la = pos.coords.latitude, lo = pos.coords.longitude, best = null, bd = 1e9;
      DZ.forEach(function (dz) { var dd = Math.pow(dz.lat - la, 2) + Math.pow((dz.lng - lo) * Math.cos(la * Math.PI / 180), 2); if (dd < bd) { bd = dd; best = dz; } });
      var miles = Math.sqrt(bd) * 69;
      if (best && miles < 25) pickDZ(slug(best));
      else { sel.value = ""; history.replaceState(null, "", location.pathname); load({ name: "Your location", lat: la, lng: lo }); }
    }, function () { btn.textContent = "Couldn't get your location"; }, { timeout: 10000 });
  });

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
    if (isFinite(la) && isFinite(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180) load({ name: la.toFixed(3) + ", " + lo.toFixed(3), lat: la, lng: lo });
    else $("w-status").textContent = "Pick a dropzone or tap Near me to see the winds.";
  }
})();
