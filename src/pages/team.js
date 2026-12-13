// SkyManuals demo team briefing: copy the team link, and show the forecast winds at TOT (Open-Meteo via windcore.js).
(function () {
  var WX = window.WX, $ = function (id) { return document.getElementById(id); };
  var cp = $("t-copy");
  if (cp) cp.addEventListener("click", function () {
    var i = $("t-link"), t = i.value, done = function () { cp.textContent = "Copied"; setTimeout(function () { cp.textContent = "Copy"; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { i.select(); });
    else { i.select(); document.execCommand("copy"); done(); }
  });
  var box = $("t-winds");
  if (!box || !WX) return;
  var lat = parseFloat(box.dataset.lat), lng = parseFloat(box.dataset.lng), date = box.dataset.date, tot = box.dataset.tot || "12:00", exit = parseInt(box.dataset.exit, 10) || 5000;
  var msg = box.querySelector("p");
  function say(t) { msg.textContent = t; }
  var days = date ? Math.round((Date.parse(date + "T12:00:00Z") - Date.now()) / 86400000) : 0;
  if (date && days > 15) { say("The forecast reaches about 16 days ahead. Check back closer to the jump."); return; }
  if (date && days < -2) { say("This jump date has passed."); return; }
  WX.forecast(lat, lng, { days: 16, past: 1 }).then(function (d) {
    var when = (date || WX.localNow(d).slice(0, 10)) + "T" + tot;
    var i = (WX.mins(when) - WX.mins(d.hourly.time[0])) / 60;
    if (i < 0 || i > d.hourly.time.length - 1) { say("No forecast for that time yet."); return; }
    var alts = [0, 1000, 3000, 6000, exit].filter(function (a, k, arr) { return arr.indexOf(a) === k; }).sort(function (a, b) { return a - b; });
    var prof = WX.profile(d, i, alts);
    msg.remove();
    var tbl = WX.el("table", "t-wt"), hr = WX.el("tr");
    ["Altitude", "Wind", "From"].forEach(function (h) { hr.appendChild(WX.el("th", null, h)); });
    tbl.appendChild(hr);
    prof.forEach(function (p) {
      var tr = WX.el("tr"); tr.appendChild(WX.el("td", null, WX.fmtAlt(p.alt)));
      var w = WX.el("td", "t-wkt"); w.appendChild(WX.arrow(p.dir, p.kt)); w.appendChild(document.createTextNode(" " + Math.round(p.kt) + " kt"));
      tr.appendChild(w); tr.appendChild(WX.el("td", null, WX.cardinal(p.dir) + " (" + Math.round(p.dir) + "°)")); tbl.appendChild(tr);
    });
    box.appendChild(tbl);
    var g = d.hourly.wind_gusts_10m ? d.hourly.wind_gusts_10m[Math.round(i)] : null;
    box.appendChild(WX.el("p", "meta", "Forecast for " + WX.dayLabel(when) + " " + WX.timeLabel(when) + " local" + (g != null ? ", surface gusts to " + Math.round(g) + " kt" : "") + ". Arrows point the way the wind blows. Open the live plan for the full picture, and check with a WDI on the day."));
  }).catch(function () { say("Couldn't load the forecast just now. Open the live plan or try again in a minute."); });
})();
