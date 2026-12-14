// SkyManuals dropzone map. Leaflet (BSD-2-Clause) hosted at /dropzones/leaflet/.
// window.DZ is filled in by the builder from src/dropzones.json.
(function () {
  var data = window.DZ || [];
  var $ = function (id) { return document.getElementById(id); };
  L.Icon.Default.imagePath = "/dropzones/leaflet/images/";

  var map = L.map("dz-map", { scrollWheelZoom: false }).setView([39.5, -98.35], 4);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" rel="noopener" target="_blank">Leaflet</a>');
  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 18,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> contributors | Dropzones: USPA',
  }).addTo(map);
  map.on("focus", function () { map.scrollWheelZoom.enable(); });
  map.on("blur", function () { map.scrollWheelZoom.disable(); });

  function popup(dz) {
    var el = document.createElement("div");
    el.className = "dz-pop";
    var b = document.createElement("b"); b.textContent = dz.name; el.appendChild(b);
    var p = document.createElement("div"); p.textContent = dz.city + ", " + dz.state + (dz.airport ? " · " + dz.airport : ""); el.appendChild(p);
    if (dz.training_center) { var t = document.createElement("div"); t.className = "dz-tc"; t.textContent = "USPA Training Center"; el.appendChild(t); }
    var a = document.createElement("a");
    if (dz.website) {
      a.href = dz.website; a.textContent = "Visit website →";
      a.addEventListener("click", function () { if (typeof gtag === "function") gtag("event", "dz_click", { dz_name: dz.name, dz_state: dz.state }); });
    } else {
      a.href = "https://www.uspa.org/DZdetails?accountnumber=" + dz.uspa_id; a.textContent = "View on USPA →";
    }
    a.target = "_blank"; a.rel = "noopener"; a.className = "dz-go";
    el.appendChild(a);
    var links = document.createElement("div"); links.className = "dz-more";
    var dir = document.createElement("a");
    dir.href = "https://www.google.com/maps/dir/?api=1&destination=" + dz.lat + "," + dz.lng;
    dir.target = "_blank"; dir.rel = "noopener"; dir.textContent = "Directions";
    dir.addEventListener("click", function () { if (typeof gtag === "function") gtag("event", "dz_directions", { dz_name: dz.name, dz_state: dz.state }); });
    var wind = document.createElement("a");
    wind.href = "/winds/?dz=" + (dz.name + " " + dz.state).toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
    wind.textContent = "Winds aloft";
    var rig = document.createElement("a");
    rig.href = "/riggers/find/?near=" + dz.lat + "," + dz.lng; rig.textContent = "Riggers nearby";
    links.appendChild(dir); links.appendChild(document.createTextNode(" · ")); links.appendChild(wind);
    links.appendChild(document.createTextNode(" · ")); links.appendChild(rig);
    el.appendChild(links);
    if (dz.website && !dz.website_ok) { var w = document.createElement("div"); w.className = "dz-warn"; w.textContent = "Website didn't respond in our last check."; el.appendChild(w); }
    return el;
  }

  var markers = data.map(function (dz) {
    var m = L.marker([dz.lat, dz.lng], { title: dz.name }).bindPopup(popup(dz));
    m.dz = dz; m.addTo(map); return m;
  });

  // State pages fit the map to their own dropzones instead of the whole US.
  function home() {
    if (window.DZ_FIT && markers.length) map.fitBounds(L.featureGroup(markers).getBounds().pad(0.3), { maxZoom: 9 });
    else map.setView([39.5, -98.35], 4);
  }

  var rows = Array.prototype.slice.call(document.querySelectorAll(".dz-row"));
  var groups = Array.prototype.slice.call(document.querySelectorAll(".dz-state"));
  function apply() {
    var st = $("dz-filter-state") ? $("dz-filter-state").value : "";
    var q = $("dz-filter-text").value.toLowerCase().trim();
    var shown = [];
    markers.forEach(function (m) {
      var dz = m.dz;
      var hit = (!st || dz.state === st) && (!q || (dz.name + " " + dz.city + " " + dz.airport).toLowerCase().indexOf(q) > -1);
      if (hit) { if (!map.hasLayer(m)) m.addTo(map); shown.push(m); } else if (map.hasLayer(m)) map.removeLayer(m);
    });
    rows.forEach(function (r) {
      var hit = (!st || r.dataset.state === st) && (!q || r.dataset.search.indexOf(q) > -1);
      r.classList.toggle("hidden", !hit);
    });
    groups.forEach(function (g) { g.classList.toggle("hidden", !g.querySelector(".dz-row:not(.hidden)")); });
    $("dz-count").textContent = shown.length + (shown.length === 1 ? " dropzone" : " dropzones");
    if ((st || q) && shown.length) map.fitBounds(L.featureGroup(shown).getBounds().pad(0.2), { maxZoom: 9 });
    if (!st && !q) home();
  }
  if ($("dz-filter-state")) $("dz-filter-state").addEventListener("change", apply);
  $("dz-filter-text").addEventListener("input", apply);

  // Click a name in the list to fly to it on the map
  rows.forEach(function (r) {
    var d = r.querySelector(".dz-dir");
    if (d) d.addEventListener("click", function () { var dz = data[+r.dataset.i]; if (typeof gtag === "function") gtag("event", "dz_directions", { dz_name: dz.name, dz_state: dz.state }); });
    r.querySelector(".dz-show").addEventListener("click", function (e) {
      e.preventDefault();
      var m = markers[+r.dataset.i];
      if (!map.hasLayer(m)) m.addTo(map);
      map.setView(m.getLatLng(), 10);
      m.openPopup();
      $("dz-map").scrollIntoView({ behavior: "smooth", block: "center" });
    });
  });

  // Near me: uses the browser's location only on this device; nothing is sent to us.
  $("dz-near").addEventListener("click", function () {
    var btn = this;
    if (!navigator.geolocation) { btn.textContent = "Location not available"; return; }
    btn.textContent = "Finding you…";
    navigator.geolocation.getCurrentPosition(function (pos) {
      var here = L.latLng(pos.coords.latitude, pos.coords.longitude);
      var near = markers.slice().sort(function (a, b) { return here.distanceTo(a.getLatLng()) - here.distanceTo(b.getLatLng()); }).slice(0, 5);
      map.fitBounds(L.featureGroup(near).getBounds().extend(here).pad(0.2));
      near[0].openPopup();
      var miles = Math.round(here.distanceTo(near[0].getLatLng()) / 1609.34);
      btn.textContent = "Nearest: " + near[0].dz.name + " (" + miles + " mi)";
    }, function () { btn.textContent = "Couldn't get your location"; }, { timeout: 10000 });
  });

  $("dz-tools").classList.remove("hidden");
  apply();
})();
