// SkyManuals wind tools, shared by /winds/ and /winds/demo/.
// Forecast data: Open-Meteo (CC BY 4.0), NOAA GFS and HRRR models. Place search: Photon (OpenStreetMap data).
// Exposes window.WX.
(function () {
  var LEVELS = [1000, 975, 950, 925, 900, 850, 800, 700, 600, 500, 400];
  var ALTS = [0, 1000, 2000, 3000, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 11000, 12000, 13000, 14000, 15000, 16000, 18000];
  var FT = 3.28084, KT_MPH = 1.15078, KT_FTS = 1.68781, D2R = Math.PI / 180;

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function fmtAlt(ft) { return ft === 0 ? "Surface" : ft.toLocaleString("en-US") + " ft"; }
  function speedClass(kt) { return kt < 10 ? "w0" : kt < 20 ? "w1" : kt < 30 ? "w2" : kt < 40 ? "w3" : kt < 60 ? "w4" : "w5"; }
  function cardinal(deg) { return ["N", "NNE", "NE", "ENE", "E", "ESE", "SE", "SSE", "S", "SSW", "SW", "WSW", "W", "WNW", "NW", "NNW"][Math.round(((deg % 360) + 360) % 360 / 22.5) % 16]; }
  function uv(kt, deg) { var r = deg * D2R; return [-kt * Math.sin(r), -kt * Math.cos(r)]; }  // u east, v north (where it blows to)
  function fromUV(u, v) { return [Math.sqrt(u * u + v * v), (Math.atan2(-u, -v) / D2R + 360) % 360]; }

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

  // Profile for hour index i (may be fractional: linear blend of the two hours around it).
  // Returns [{alt (ft AGL), kt, dir (from, deg true), t (C), u, v}] at ALTS.
  function rawPoints(d, i) {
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
    return pts;
  }
  function interp(pts, a) {
    var j = 0; while (j < pts.length - 2 && pts[j + 1].z < a) j++;
    var p0 = pts[j], p1 = pts[j + 1] || p0, f = p1.z === p0.z ? 0 : Math.max(0, Math.min(1, (a - p0.z) / (p1.z - p0.z)));
    return { u: p0.u + f * (p1.u - p0.u), v: p0.v + f * (p1.v - p0.v), t: p0.t + f * (p1.t - p0.t) };
  }
  function profileOne(d, i, alts) {
    var pts = rawPoints(d, i), top = pts[pts.length - 1].z;
    return (alts || ALTS).filter(function (a) { return a <= top; }).map(function (a) {
      var q = interp(pts, a), w = fromUV(q.u, q.v);
      return { alt: a, kt: w[0], dir: w[1], t: q.t, u: q.u, v: q.v };
    });
  }
  function profile(d, i, alts) {
    var n = d.hourly.time.length;
    if (i <= 0 || n < 2) return profileOne(d, 0, alts);
    if (i >= n - 1) return profileOne(d, n - 1, alts);
    var i0 = Math.floor(i), f = i - i0;
    var a = profileOne(d, i0, alts);
    if (f < 1e-6) return a;
    var b = profileOne(d, i0 + 1, alts);
    return a.slice(0, b.length).map(function (p, k) {
      var q = b[k], u = p.u + f * (q.u - p.u), v = p.v + f * (q.v - p.v), w = fromUV(u, v);
      return { alt: p.alt, kt: w[0], dir: w[1], t: p.t + f * (q.t - p.t), u: u, v: v };
    });
  }

  function hourLabel(iso) { var hh = +iso.slice(11, 13), ap = hh < 12 ? "am" : "pm"; return ((hh + 11) % 12 + 1) + ap; }
  function timeLabel(iso) { var hh = +iso.slice(11, 13), mm = iso.slice(14, 16); return ((hh + 11) % 12 + 1) + ":" + mm + (hh < 12 ? " am" : " pm"); }
  function dayLabel(iso) { return new Date(iso.slice(0, 10) + "T12:00:00").toLocaleDateString("en-US", { weekday: "short", month: "short", day: "numeric" }); }
  // Local "YYYY-MM-DDTHH:MM" strings to minutes, without time zone math (both sides are the same local zone).
  function mins(iso) { return Date.UTC(+iso.slice(0, 4), +iso.slice(5, 7) - 1, +iso.slice(8, 10), +iso.slice(11, 13), +(iso.slice(14, 16) || 0)) / 60000; }
  function localNow(d) { var t = new Date(Date.now() + d.utc_offset_seconds * 1000); return t.toISOString().slice(0, 16); }

  function forecastURL(lat, lng, opts) {
    opts = opts || {};
    var v = ["wind_speed_10m", "wind_direction_10m", "wind_gusts_10m", "temperature_2m", "freezing_level_height"].concat(opts.extra || []);
    LEVELS.forEach(function (L) { ["wind_speed_", "wind_direction_", "temperature_", "geopotential_height_"].forEach(function (k) { v.push(k + L + "hPa"); }); });
    return "https://api.open-meteo.com/v1/forecast?latitude=" + lat.toFixed(4) + "&longitude=" + lng.toFixed(4) +
      "&hourly=" + v.join(",") + "&wind_speed_unit=kn&timezone=auto&models=gfs_seamless" +
      (opts.days ? "&forecast_days=" + opts.days + (opts.past ? "&past_days=" + opts.past : "") : "&forecast_hours=" + (opts.hours || 13)) +
      (opts.m15 ? "&minutely_15=wind_speed_10m,wind_direction_10m,wind_gusts_10m&forecast_minutely_15=" + opts.m15 : "");
  }
  function getJSON(url, tries) {
    tries = tries || 3;
    return fetch(url).then(function (r) { if (!r.ok) throw new Error("HTTP " + r.status); return r.json(); }).catch(function (e) {
      if (tries <= 1) throw e;
      return new Promise(function (res) { setTimeout(res, 1500); }).then(function () { return getJSON(url, tries - 1); });
    });
  }
  function forecast(lat, lng, opts) {
    var url = forecastURL(lat, lng, opts), key = "winds:" + url, cached = null;
    try { cached = JSON.parse(sessionStorage.getItem(key) || "null"); } catch (e) {}
    if (cached && !opts.fresh && Date.now() - cached.at < 15 * 60 * 1000) { cached.d._at = cached.at; return Promise.resolve(cached.d); }
    return getJSON(url).then(function (d) {
      try { sessionStorage.setItem(key, JSON.stringify({ at: Date.now(), d: d })); } catch (e) {}
      d._at = Date.now();  // when this copy was fetched
      return d;
    });
  }

  // ---------- distances ----------
  function distMi(la1, lo1, la2, lo2) {
    var dLa = (la2 - la1) * D2R, dLo = (lo2 - lo1) * D2R;
    var a = Math.sin(dLa / 2) * Math.sin(dLa / 2) + Math.cos(la1 * D2R) * Math.cos(la2 * D2R) * Math.sin(dLo / 2) * Math.sin(dLo / 2);
    return 3958.8 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  }
  function bearing(la1, lo1, la2, lo2) {
    var y = Math.sin((lo2 - lo1) * D2R) * Math.cos(la2 * D2R);
    var x = Math.cos(la1 * D2R) * Math.sin(la2 * D2R) - Math.sin(la1 * D2R) * Math.cos(la2 * D2R) * Math.cos((lo2 - lo1) * D2R);
    return (Math.atan2(y, x) / D2R + 360) % 360;
  }
  function offset(lat, lng, eastFt, northFt) {  // small offsets, flat earth is fine for a few miles
    var m = 0.3048;
    return [lat + northFt * m / 111320, lng + eastFt * m / (111320 * Math.cos(lat * D2R))];
  }

  // ---------- UTM / MGRS (WGS84) ----------
  var A = 6378137, F = 1 / 298.257223563, K0 = 0.9996, E2 = F * (2 - F), EP2 = E2 / (1 - E2);
  var BANDS = "CDEFGHJKLMNPQRSTUVWX", ROWS = "ABCDEFGHJKLMNPQRSTUV", COLS = ["ABCDEFGH", "JKLMNPQR", "STUVWXYZ"];
  function utmZone(lat, lng) {
    var z = Math.floor((lng + 180) / 6) + 1;
    if (lat >= 56 && lat < 64 && lng >= 3 && lng < 12) z = 32;
    if (lat >= 72 && lat < 84) { if (lng >= 0 && lng < 9) z = 31; else if (lng >= 9 && lng < 21) z = 33; else if (lng >= 21 && lng < 33) z = 35; else if (lng >= 33 && lng < 42) z = 37; }
    return z;
  }
  function toUTM(lat, lng, zone) {
    zone = zone || utmZone(lat, lng);
    var phi = lat * D2R, lam0 = ((zone - 1) * 6 - 180 + 3) * D2R, lam = lng * D2R;
    var s = Math.sin(phi), c = Math.cos(phi), t = Math.tan(phi);
    var N = A / Math.sqrt(1 - E2 * s * s), T = t * t, C = EP2 * c * c, Aa = c * (lam - lam0);
    var e4 = E2 * E2, e6 = e4 * E2;
    var M = A * ((1 - E2 / 4 - 3 * e4 / 64 - 5 * e6 / 256) * phi - (3 * E2 / 8 + 3 * e4 / 32 + 45 * e6 / 1024) * Math.sin(2 * phi)
      + (15 * e4 / 256 + 45 * e6 / 1024) * Math.sin(4 * phi) - (35 * e6 / 3072) * Math.sin(6 * phi));
    var x = K0 * N * (Aa + (1 - T + C) * Math.pow(Aa, 3) / 6 + (5 - 18 * T + T * T + 72 * C - 58 * EP2) * Math.pow(Aa, 5) / 120) + 500000;
    var y = K0 * (M + N * t * (Aa * Aa / 2 + (5 - T + 9 * C + 4 * C * C) * Math.pow(Aa, 4) / 24 + (61 - 58 * T + T * T + 600 * C - 330 * EP2) * Math.pow(Aa, 6) / 720));
    if (lat < 0) y += 10000000;
    return { zone: zone, e: x, n: y, south: lat < 0 };
  }
  function fromUTM(zone, e, n, south) {
    var x = e - 500000, y = south ? n - 10000000 : n;
    var e4 = E2 * E2, e6 = e4 * E2, e1 = (1 - Math.sqrt(1 - E2)) / (1 + Math.sqrt(1 - E2));
    var mu = (y / K0) / (A * (1 - E2 / 4 - 3 * e4 / 64 - 5 * e6 / 256));
    var p1 = mu + (3 * e1 / 2 - 27 * Math.pow(e1, 3) / 32) * Math.sin(2 * mu) + (21 * e1 * e1 / 16 - 55 * Math.pow(e1, 4) / 32) * Math.sin(4 * mu)
      + (151 * Math.pow(e1, 3) / 96) * Math.sin(6 * mu) + (1097 * Math.pow(e1, 4) / 512) * Math.sin(8 * mu);
    var s = Math.sin(p1), c = Math.cos(p1), t = Math.tan(p1);
    var N1 = A / Math.sqrt(1 - E2 * s * s), T1 = t * t, C1 = EP2 * c * c, R1 = A * (1 - E2) / Math.pow(1 - E2 * s * s, 1.5), D = x / (N1 * K0);
    var lat = p1 - (N1 * t / R1) * (D * D / 2 - (5 + 3 * T1 + 10 * C1 - 4 * C1 * C1 - 9 * EP2) * Math.pow(D, 4) / 24
      + (61 + 90 * T1 + 298 * C1 + 45 * T1 * T1 - 252 * EP2 - 3 * C1 * C1) * Math.pow(D, 6) / 720);
    var lng = (D - (1 + 2 * T1 + C1) * Math.pow(D, 3) / 6 + (5 - 2 * C1 + 28 * T1 - 3 * C1 * C1 + 8 * EP2 + 24 * T1 * T1) * Math.pow(D, 5) / 120) / c;
    return [lat / D2R, ((zone - 1) * 6 - 180 + 3) + lng / D2R];
  }
  function toMGRS(lat, lng, digits) {
    if (lat < -80 || lat > 84) return "";
    digits = digits || 5;
    var u = toUTM(lat, lng), band = BANDS[Math.min(19, Math.floor((lat + 80) / 8))];
    var col = COLS[(u.zone - 1) % 3][Math.floor(u.e / 100000) - 1];
    var r = Math.floor(u.n / 100000) % 20; if (u.zone % 2 === 0) r = (r + 5) % 20;
    var div = Math.pow(10, 5 - digits);
    var pad = function (v) { var s = String(Math.floor((v % 100000) / div)); while (s.length < digits) s = "0" + s; return s; };
    return u.zone + band + " " + col + ROWS[r] + " " + pad(u.e) + " " + pad(u.n);
  }
  function fromMGRS(str) {
    var s = String(str).toUpperCase().replace(/\s+/g, "");
    var m = s.match(/^(\d{1,2})([C-HJ-NP-X])([A-HJ-NP-Z])([A-HJ-NP-V])(\d*)$/);
    if (!m || m[5].length % 2) return null;
    var zone = +m[1]; if (zone < 1 || zone > 60) return null;
    var band = m[2], digits = m[5].length / 2;
    var ci = COLS[(zone - 1) % 3].indexOf(m[3]); if (ci < 0) return null;
    var ri = ROWS.indexOf(m[4]); if (ri < 0) return null;
    if (zone % 2 === 0) ri = (ri - 5 + 20) % 20;
    var mul = digits ? Math.pow(10, 5 - digits) : 0;
    var e = (ci + 1) * 100000 + (digits ? +m[5].slice(0, digits) * mul : 50000);
    var n = ri * 100000 + (digits ? +m[5].slice(digits) * mul : 50000);
    if (digits) { e += mul / 2; n += mul / 2; }  // center of the square, so it reads back as typed
    var bi = BANDS.indexOf(band), south = bi < 10, bandLat = -80 + bi * 8;
    var cm = (zone - 1) * 6 - 180 + 3;  // lowest northing in the band: central meridian up north, zone edge down south
    var minN = Math.min(toUTM(bandLat, cm, zone).n, toUTM(bandLat, cm + 3, zone).n);
    while (n < minN - 1) n += 2000000;
    var ll = fromUTM(zone, e, n, south);
    return { lat: ll[0], lng: ll[1] };
  }

  function dms(v, pos, neg) {
    var h = v < 0 ? neg : pos; v = Math.abs(v);
    var d = Math.floor(v), mf = (v - d) * 60, m = Math.floor(mf), s = (mf - m) * 60;
    if (s >= 59.95) { s = 0; m += 1; } if (m === 60) { m = 0; d += 1; }
    return d + "°" + (m < 10 ? "0" : "") + m + "'" + (s < 10 ? "0" : "") + s.toFixed(1) + "\"" + h;
  }
  function fmtLL(lat, lng) { return lat.toFixed(5) + ", " + lng.toFixed(5); }
  function fmtDMS(lat, lng) { return dms(lat, "N", "S") + " " + dms(lng, "E", "W"); }

  // Coordinates typed by hand: decimal ("33.45, -112.07"), degrees minutes ("N33 27.0 W112 04.2"),
  // degrees minutes seconds (33°27'00"N 112°04'12"W) or MGRS ("12S VC 12345 67890").
  function parseCoords(q) {
    var s = String(q || "").trim().toUpperCase();
    if (!s) return null;
    var mg = fromMGRS(s);
    if (mg) return { lat: mg.lat, lng: mg.lng, kind: "MGRS" };
    if (/[^0-9NSEW\s.,°º'′"″:+\-]/.test(s.replace(/DEG/g, ""))) return null;
    var tok = s.replace(/DEG/g, " ").match(/[NSEW]|,|[-+]?\d+(?:\.\d+)?/g);
    if (!tok) return null;
    var groups = [], cur = { n: [], h: null }, hasLetters = tok.some(function (t) { return /[NSEW]/.test(t); });
    var prefix = hasLetters && /[NSEW]/.test(tok[0]);
    function close() { if (cur.n.length || cur.h) groups.push(cur); cur = { n: [], h: null }; }
    tok.forEach(function (t) {
      if (t === ",") { close(); return; }
      if (/[NSEW]/.test(t)) {
        if (prefix) { close(); cur.h = t; } else { cur.h = t; close(); }
        return;
      }
      cur.n.push(parseFloat(t));
    });
    close();
    if (!hasLetters && groups.length === 1) {  // no comma, no letters: split numbers evenly
      var ns = groups[0].n, half = ns.length / 2;
      if (ns.length % 2 || ns.length > 6) return null;
      groups = [{ n: ns.slice(0, half), h: null }, { n: ns.slice(half), h: null }];
    }
    if (groups.length !== 2) return null;
    var vals = groups.map(function (g) {
      if (!g.n.length || g.n.length > 3) return null;
      var d = g.n[0], m = g.n[1] || 0, sec = g.n[2] || 0;
      if (m < 0 || m >= 60 || sec < 0 || sec >= 60) return null;
      var v = Math.abs(d) + m / 60 + sec / 3600;
      if (d < 0 || g.h === "S" || g.h === "W") v = -v;
      return { v: v, h: g.h };
    });
    if (!vals[0] || !vals[1]) return null;
    var lat = vals[0], lng = vals[1];
    if (lat.h === "E" || lat.h === "W" || lng.h === "N" || lng.h === "S") { var t = lat; lat = lng; lng = t; }
    if (Math.abs(lat.v) > 90 || Math.abs(lng.v) > 180) return null;
    return { lat: lat.v, lng: lng.v, kind: "coordinates" };
  }

  // Place and address search (Photon, OpenStreetMap data), biased toward the US.
  function geocode(q, near) {
    var url = "https://photon.komoot.io/api/?limit=6&lang=en&q=" + encodeURIComponent(q) +
      (near ? "&lat=" + near.lat.toFixed(2) + "&lon=" + near.lng.toFixed(2) : "&lat=39.5&lon=-98.35");
    return getJSON(url, 2).then(function (r) {
      return (r.features || []).map(function (f) {
        var p = f.properties || {}, c = f.geometry.coordinates;
        var street = [p.housenumber, p.street].filter(Boolean).join(" ");
        var parts = [p.name, street !== p.name ? street : "", p.city || p.town || p.village || p.county, p.state, p.countrycode !== "US" ? p.country : ""].filter(Boolean);
        var seen = {}; parts = parts.filter(function (x) { if (seen[x]) return false; seen[x] = 1; return true; });
        return { name: parts.join(", "), lat: c[1], lng: c[0] };
      });
    });
  }

  // Nearby airport observations (METAR) and forecasts (TAF) through our own relay.
  function airports(lat, lng, fresh) {
    return getJSON("/winds/metar.php?lat=" + lat.toFixed(2) + "&lng=" + lng.toFixed(2) + (fresh ? "&t=" + Date.now() : ""), 2).then(function (r) {
      (r.stations || []).forEach(function (s) { s.mi = distMi(lat, lng, s.lat, s.lon); s.brg = bearing(lat, lng, s.lat, s.lon); });
      (r.stations || []).sort(function (a, b) { return a.mi - b.mi; });
      return r;
    });
  }
  function ceiling(st) {
    var c = (st.clouds || []).filter(function (x) { return /BKN|OVC|OVX/.test(x.cover) && x.base != null; });
    return c.length ? c[0].base : null;
  }
  function obsLine(st, unit) {
    var sp = function (kt) { return unit === "mph" ? Math.round(kt * KT_MPH) + " mph" : Math.round(kt) + " kt"; };
    var w = st.wspd == null ? "wind not reported" : st.wspd === 0 ? "calm" :
      (st.wdir === "VRB" ? "variable at " : "from " + st.wdir + "° at ") + sp(st.wspd) + (st.wgst ? ", gusts " + sp(st.wgst) : "");
    var ce = ceiling(st);
    return w + " · visibility " + (st.visib != null ? st.visib + " mi" : "?") + " · " + (ce != null ? "ceiling " + ce.toLocaleString("en-US") + " ft" : "no ceiling");
  }
  function ago(iso) {
    var m = Math.round((Date.now() - Date.parse(iso)) / 60000);
    return m < 1 ? "just now" : m < 60 ? m + " min ago" : Math.round(m / 60) + " hr ago";
  }

  window.WX = {
    LEVELS: LEVELS, ALTS: ALTS, FT: FT, KT_MPH: KT_MPH, KT_FTS: KT_FTS,
    el: el, fmtAlt: fmtAlt, speedClass: speedClass, cardinal: cardinal, uv: uv, fromUV: fromUV, arrow: arrow,
    rawPoints: rawPoints, profile: profile, hourLabel: hourLabel, timeLabel: timeLabel, dayLabel: dayLabel, mins: mins, localNow: localNow,
    forecast: forecast, getJSON: getJSON, distMi: distMi, bearing: bearing, offset: offset,
    toMGRS: toMGRS, fromMGRS: fromMGRS, toUTM: toUTM, fromUTM: fromUTM, fmtLL: fmtLL, fmtDMS: fmtDMS, parseCoords: parseCoords,
    geocode: geocode, airports: airports, ceiling: ceiling, obsLine: obsLine, ago: ago
  };
})();
