// SkyManuals rigger locator map. Leaflet (BSD-2-Clause) hosted at /dropzones/leaflet/.
// Riggers come from #rl-data (the page's own server); dropzones (window.DZ) are filled in by the builder.
// Searching a place asks Photon (OpenStreetMap data) for its position; "Near me" uses this device's location
// and sends it nowhere.
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var riggers = [];
  try { riggers = JSON.parse($("rl-data").textContent) || []; } catch (e) { riggers = []; }
  // Unclaimed: rigging businesses we listed from their own websites (src/riggers-unclaimed.json), until they claim or remove it.
  var unc = [];
  try { unc = JSON.parse($("rl-unc").textContent) || []; } catch (e) { unc = []; }
  unc.forEach(function (u) { u.unclaimed = true; u.name = u.business; });
  var dzs = window.DZ || [];
  L.Icon.Default.imagePath = "/dropzones/leaflet/images/";
  var map = L.map("rl-map", { scrollWheelZoom: false }).setView([39.5, -98.35], 4);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" rel="noopener" target="_blank">Leaflet</a>');
  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 18, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> contributors | Dropzones: USPA'
  }).addTo(map);
  map.on("focus", function () { map.scrollWheelZoom.enable(); });
  map.on("blur", function () { map.scrollWheelZoom.disable(); });

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function link(href, text, ext) { var a = el("a", "", text); a.href = href; if (ext) { a.target = "_blank"; a.rel = "noopener"; } return a; }
  function dirs(lat, lng) { return link("https://www.google.com/maps/dir/?api=1&destination=" + lat + "," + lng, "Directions", true); }
  function miles(m) { return m == null ? "" : " · " + (m < 10 ? m.toFixed(1) : Math.round(m)) + " mi"; }

  function uCard(r, mi) {
    var d = el("div", "rl-card rl-unc");
    d.appendChild(el("b", "", r.business));
    d.appendChild(el("span", "rl-utag", "Unclaimed"));
    d.appendChild(el("div", "meta", (r.dz ? "At " + r.dz : r.city + ", " + r.state) + miles(mi)));
    if (r.services && r.services.length) d.appendChild(el("div", "rl-svcs", r.services.join(" · ")));
    if (r.note) d.appendChild(el("div", "", r.note));
    var c = el("div", "rl-contact");
    if (r.phone) c.appendChild(link("tel:" + r.phone.replace(/[^0-9+]/g, ""), r.phone));
    if (r.website) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link(r.website, "Website", true)); }
    if (r.contact_url) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link(r.contact_url, "Contact details", true)); }
    if (c.childNodes.length) c.appendChild(document.createTextNode(" · "));
    c.appendChild(dirs(r.lat, r.lng));
    d.appendChild(c);
    var n = el("div", "rl-unote", "Unclaimed listing, from the business's own website, not checked by us" + (r.checked ? " (read " + r.checked + ")" : "") + ". ");
    if (r.source) n.appendChild(link(r.source, "Source", true));
    d.appendChild(n);
    var cl = el("div", "rl-unote"); cl.appendChild(link("/riggers/find/add/?claim=" + encodeURIComponent(r.id), "Is this your business? Claim or remove it"));
    d.appendChild(cl);
    return d;
  }
  function card(r, mi) {
    if (r.unclaimed) return uCard(r, mi);
    var d = el("div", "rl-card");
    d.appendChild(el("b", "", r.name));
    if (r.rating) d.appendChild(el("span", "rl-rate", r.rating));
    if (r.business) d.appendChild(el("div", "", r.business));
    d.appendChild(el("div", "meta", (r.dz ? "At " + r.dz : r.city + ", " + r.state) + miles(mi)));
    if (r.services && r.services.length) d.appendChild(el("div", "rl-svcs", r.services.join(" · ")));
    if (r.about) d.appendChild(el("div", "rl-about", r.about));
    var c = el("div", "rl-contact");
    if (r.phone) c.appendChild(link("tel:" + r.phone.replace(/[^0-9+]/g, ""), r.phone));
    if (r.email) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link("mailto:" + r.email, "Email")); }
    if (r.website) { if (c.childNodes.length) c.appendChild(document.createTextNode(" · ")); c.appendChild(link(r.website, "Website", true)); }
    if (c.childNodes.length) c.appendChild(document.createTextNode(" · "));
    c.appendChild(dirs(r.lat, r.lng));
    d.appendChild(c);
    return d;
  }
  function dzPop(dz) {
    var d = el("div", "rl-card");
    d.appendChild(el("b", "", dz.name));
    d.appendChild(el("div", "meta", dz.city + ", " + dz.state));
    d.appendChild(el("div", "", "Rigging: ask the dropzone. Most have a rigger on the field or can point you to one."));
    var c = el("div", "rl-contact");
    c.appendChild(dz.website ? link(dz.website, "Website", true) : link("https://www.uspa.org/DZdetails?accountnumber=" + dz.uspa_id, "View on USPA", true));
    c.appendChild(document.createTextNode(" · ")); c.appendChild(dirs(dz.lat, dz.lng));
    d.appendChild(c);
    return d;
  }

  var rMarks = riggers.map(function (r) { var m = L.marker([r.lat, r.lng], { title: r.name, zIndexOffset: 1000 }).bindPopup(function () { return card(r); }); m.r = r; return m; })
    // A loft at a dropzone sits a little east of the dropzone's grey dot, so both can be clicked.
    .concat(unc.map(function (r) { var m = L.circleMarker([r.lat, r.lng + (r.dz ? 0.012 : 0)], { radius: 9, color: "#7a3d00", weight: 2, fillColor: "#f28c28", fillOpacity: 0.95 }).bindPopup(function () { return card(r); }); m.r = r; return m; }));
  var dzLayer = L.layerGroup(dzs.map(function (dz) {
    var m = L.circleMarker([dz.lat, dz.lng], { radius: 6, color: "#555", weight: 1, fillColor: "#999", fillOpacity: 0.8 }).bindPopup(function () { return dzPop(dz); });
    m.dz = dz; return m;
  })).addTo(map);
  var rLayer = L.layerGroup().addTo(map);
  var here = null, hereMark = null;

  function dist(a) { return here ? here.distanceTo(L.latLng(a.lat, a.lng)) / 1609.34 : null; }
  function render() {
    var svc = $("rl-svc").value;
    var shown = rMarks.filter(function (m) { return !svc || (m.r.services || []).indexOf(svc) > -1; });
    rLayer.clearLayers(); shown.forEach(function (m) { rLayer.addLayer(m); });
    var list = $("rl-list"); list.textContent = "";
    var rs = shown.map(function (m) { return { r: m.r, mi: dist(m.r) }; });
    if (here) rs.sort(function (a, b) { return a.mi - b.mi; });
    else rs.sort(function (a, b) { return (a.r.state + a.r.city + a.r.name).localeCompare(b.r.state + b.r.city + b.r.name); });
    var top = here ? rs.slice(0, 10) : rs;
    if (top.length) {
      list.appendChild(el("h2", "", here ? "Riggers nearest you" : "All listed riggers and lofts"));
      top.forEach(function (x) {
        var c = card(x.r, x.mi);
        var b = el("button", "rl-show", "Show on map"); b.type = "button";
        b.addEventListener("click", function () { map.setView([x.r.lat, x.r.lng], 11); rMarks.filter(function (m) { return m.r === x.r; })[0].openPopup(); $("rl-map").scrollIntoView({ behavior: "smooth", block: "center" }); });
        c.appendChild(b); list.appendChild(c);
      });
    } else if (rMarks.length && svc) list.appendChild(el("p", "meta", "No listed rigger offers that service yet."));
    if (here) {
      var near = dzs.map(function (dz) { return { dz: dz, mi: dist(dz) }; }).sort(function (a, b) { return a.mi - b.mi; }).slice(0, 5);
      list.appendChild(el("h2", "", "Nearest dropzones (ask about rigging)"));
      near.forEach(function (x) { list.appendChild(dzPop(x.dz)).querySelector(".meta").textContent += miles(x.mi); });
      var pts = top.slice(0, 5).map(function (x) { return [x.r.lat, x.r.lng]; }).concat(near.slice(0, 3).map(function (x) { return [x.dz.lat, x.dz.lng]; }));
      pts.push([here.lat, here.lng]);
      map.fitBounds(L.latLngBounds(pts).pad(0.15), { maxZoom: 11 });
      var r0 = top[0];
      $("rl-status").textContent = r0 ? "Nearest listed rigger or loft: " + r0.r.name + " (" + Math.round(r0.mi) + " mi). Nearest dropzone: " + near[0].dz.name + " (" + Math.round(near[0].mi) + " mi)."
                                       : "No listed rigger near you yet. Nearest dropzone: " + near[0].dz.name + " (" + Math.round(near[0].mi) + " mi).";
    }
  }
  function setHere(lat, lng, label) {
    here = L.latLng(lat, lng);
    if (hereMark) map.removeLayer(hereMark);
    hereMark = L.circleMarker(here, { radius: 8, color: "#d93025", weight: 3, fillColor: "#fff", fillOpacity: 1 }).addTo(map).bindTooltip(label || "You");
    render();
  }

  $("rl-svc").addEventListener("change", render);
  $("rl-dz").addEventListener("change", function () { if (this.checked) dzLayer.addTo(map); else map.removeLayer(dzLayer); });
  $("rl-near").addEventListener("click", function () {
    var btn = this;
    if (!navigator.geolocation) { btn.textContent = "Location not available"; return; }
    btn.textContent = "Finding you…";
    navigator.geolocation.getCurrentPosition(function (p) { btn.textContent = "Near me"; setHere(p.coords.latitude, p.coords.longitude, "You"); },
      function () { btn.textContent = "Couldn't get your location"; }, { timeout: 10000 });
  });
  function search() {
    var q = $("rl-q").value.trim();
    if (!q) return;
    $("rl-status").textContent = "Looking up " + q + "…";
    fetch("https://photon.komoot.io/api/?limit=1&lang=en&lat=39.5&lon=-98.35&q=" + encodeURIComponent(q))
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var f = (j.features || [])[0];
        if (!f) { $("rl-status").textContent = "We couldn't find " + q + ". Try a town and state, or a ZIP code."; return; }
        var p = f.properties || {};
        setHere(f.geometry.coordinates[1], f.geometry.coordinates[0], [p.name, p.state].filter(Boolean).join(", "));
      })
      .catch(function () { $("rl-status").textContent = "The place search didn't answer. Try again, or use Near me."; });
  }
  $("rl-go").addEventListener("click", search);
  $("rl-q").addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); search(); } });

  // /riggers/find/?near=lat,lng (from a dropzone's popup) starts there.
  var nm = /[?&]near=(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/.exec(location.search);
  $("rl-tools").classList.remove("hidden");
  if (nm) setHere(+nm[1], +nm[2], "Here"); else render();
})();
