// /my/: read membership and rating dates from a USPA card photo, screenshot or PDF, on the person's own device.
// The file never leaves the browser: PDF text comes from PDF.js (/viewer/pdfjs/), photos are read by Tesseract.js (/viewer/ocr/).
(function () {
  var inp = document.getElementById("my-card");
  if (!inp) return;
  var st = document.getElementById("my-scan-st"), form = document.getElementById("my-scan-form"), rowsEl = document.getElementById("my-scan-rows");
  var NONCE = (document.currentScript && document.currentScript.nonce) || "";
  function say(t) { st.textContent = t; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }

  // Most specific first: an examiner line also says "Tandem", "AFF" and so on.
  var KEYS = [
    [/tandem[^\n]{0,30}examiner|\bTIE\b|\bTAN-?IE\b/i, "USPA Tandem Instructor Examiner"],
    [/\bAFF[^\n]{0,30}examiner|\bAFF-?IE\b/i, "USPA AFF Instructor Examiner"],
    [/\bIAD[^\n]{0,30}examiner|\bIAD-?IE\b/i, "USPA IAD Instructor Examiner"],
    [/static[ -]?line[^\n]{0,30}examiner|\bSL-?IE\b/i, "USPA Static-Line Instructor Examiner"],
    [/coach[^\n]{0,30}examiner/i, "USPA Coach Examiner"],
    [/tandem|\bTAN\b/i, "USPA Tandem Instructor"],
    [/\bAFF\b|accelerated free ?fall/i, "USPA AFF Instructor"],
    [/\bIAD\b|instructor[- ]assisted/i, "USPA IAD Instructor"],
    [/static[ -]?line|\bSL\b/i, "USPA Static-Line Instructor"],
    [/\bcoach\b/i, "USPA Coach"],
    [/\bPRO\b|professional exhibition/i, "USPA PRO rating"],
    [/S\s?&\s?TA\b|safety (and|&) training/i, "USPA Safety and Training Advisor"],
    [/member(ship)?|\bexp(ires|iration|\.)?\b|valid (thru|through|until)/i, "USPA membership"]
  ];
  var MON = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };
  function pad(n) { return (n < 10 ? "0" : "") + n; }
  function ymd(y, m, d) {
    y = +y; m = +m; d = +d;
    if (y < 100) y += 2000;
    if (!d) d = new Date(y, m, 0).getDate();   // month and year only: the last day of that month
    var t = new Date(y, m - 1, d);
    if (y < 1990 || y > 2100 || t.getMonth() !== m - 1 || t.getDate() !== d) return "";
    return y + "-" + pad(m) + "-" + pad(d);
  }
  // Every date in a line, in order.
  function dates(s) {
    var out = [], m, re = /\b(\d{4})-(\d{1,2})-(\d{1,2})\b|\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4}|\d{2})\b|\b([A-Za-z]{3})[a-z]*\.?\s+(\d{1,2}),?\s+(\d{4})\b|\b(\d{1,2})\s+([A-Za-z]{3})[a-z]*\.?,?\s+(\d{4})\b|\b(\d{1,2})[\/\-](\d{4})\b/g;
    while ((m = re.exec(s))) {
      var v = "";
      if (m[1]) v = ymd(m[1], m[2], m[3]);
      else if (m[4]) v = ymd(m[6], m[4], m[5]);   // US cards: month first
      else if (m[7] && MON[m[7].toLowerCase()]) v = ymd(m[9], MON[m[7].toLowerCase()], m[8]);
      else if (m[11] && MON[m[11].toLowerCase()]) v = ymd(m[12], MON[m[11].toLowerCase()], m[10]);
      else if (m[13]) v = ymd(m[14], m[13], 0);
      if (v) out.push(v);
    }
    return out;
  }
  // The date that goes with a line: the latest on the line (an "issued" date usually comes first), else the next line or two.
  function lineDate(L, i) {
    for (var k = i; k < Math.min(L.length, i + 3); k++) {
      var d = dates(L[k]);
      if (k > i && d.length && KEYS.some(function (x) { return x[0].test(L[k].replace(/exp\w*|valid\s+\w+/ig, "")); })) break;   // that date belongs to the next rating
      if (d.length) return d.sort().pop();
    }
    return "";
  }
  function parse(text) {
    var L = text.split(/\r?\n/).map(function (s) { return s.replace(/\s+/g, " ").trim(); }).filter(Boolean);
    var found = {}, order = [];
    L.forEach(function (line, i) {
      if (/=/.test(line)) return;   // the key on the back of the card ("TAN = Tandem", "E = Examiner") is no rating
      for (var j = 0; j < KEYS.length; j++) {
        if (!KEYS[j][0].test(line)) continue;
        var lab = KEYS[j][1];
        if (lab === "USPA membership" && !/member|exp|valid/i.test(line)) continue;
        var d = lineDate(L, i);
        if (!(lab in found)) { order.push(lab); found[lab] = d; }
        else if (d > found[lab]) found[lab] = d;
        if (lab !== "USPA membership") break;   // one rating per line
      }
    });
    // USPA ratings run with the membership: a rating with no date of its own gets the membership date, flagged to check.
    var mem = found["USPA membership"] || "";
    if (!mem) {   // no "membership" word: the latest date on the card is the best guess
      var all = dates(L.join("\n")).sort();
      if (all.length) { mem = all.pop(); if (!("USPA membership" in found)) order.unshift("USPA membership"); found["USPA membership"] = mem; found._guess = 1; }
    }
    return order.map(function (lab) {
      var own = !!found[lab] && !(lab === "USPA membership" && found._guess);
      return { label: lab, expires: found[lab] || mem, sure: own };
    });
  }

  function show(rows) {
    if (!rows.length) {
      form.classList.add("hidden");
      say("We couldn't find any dates on that card. Add them by hand with the Add form above, or try a sharper photo.");
      return;
    }
    var h = '<p class="meta">Here is what we read. Check each date against your card, untick anything wrong, then save.</p><table>';
    rows.forEach(function (r, i) {
      h += '<tr><td><input type="checkbox" name="r[' + i + '][use]" value="1"' + (r.expires ? " checked" : "") + ' aria-label="Save this one"></td>'
        + '<td><input type="text" name="r[' + i + '][label]" value="' + esc(r.label) + '" maxlength="80" list="my-rl"></td>'
        + '<td><input type="date" name="r[' + i + '][expires]" value="' + esc(r.expires) + '"></td>'
        + '<td class="meta">' + (r.sure ? "" : "Check this date") + "</td></tr>";
    });
    rowsEl.innerHTML = h + "</table>";
    form.classList.remove("hidden");
    say("Done. Nothing was uploaded.");
  }

  function load(src) {
    return new Promise(function (ok, bad) {
      var s = document.createElement("script");
      s.src = src; if (NONCE) s.nonce = NONCE;
      s.onload = ok; s.onerror = function () { bad(new Error("load")); };
      document.head.appendChild(s);
    });
  }
  var ocrWorker = null;
  function ocr(img) {
    var p = window.Tesseract ? Promise.resolve() : load("/viewer/ocr/tesseract.min.js");
    return p.then(function () {
      if (ocrWorker) return ocrWorker;
      say("Getting the reader ready (a few MB, once)...");
      return (ocrWorker = window.Tesseract.createWorker("eng", 1, {
        workerPath: "/viewer/ocr/worker.min.js", corePath: "/viewer/ocr/tesseract-core-lstm.js", langPath: "/viewer/ocr",
        workerBlobURL: false,
        logger: function (m) { if (m.status === "recognizing text") say("Reading the card... " + Math.round(m.progress * 100) + "%"); }
      }));
    // Mode 4 reads the card as one column of lines, which keeps each rating beside its own date.
    }).then(function (w) { ocrWorker = Promise.resolve(w); return w.setParameters({ tessedit_pageseg_mode: "4" }).then(function () { return w.recognize(img); }); })
      .then(function (r) { return r.data.text || ""; });
  }
  // The reader picks one light/dark cut-off for the whole picture. A card sitting in a white page (a PDF or a screenshot
  // of the USPA card page) then splits into "white page" and "grey card", and the text inside the card is lost.
  // So cut away the plain light margins first, then size the card to about 2200 px on its long side
  // (big phone photos are slow to read and no more accurate; small ones read better a little larger).
  function fit(src, w, h) {
    var c = document.createElement("canvas"); c.width = w; c.height = h;
    var g = c.getContext("2d");
    g.fillStyle = "#fff"; g.fillRect(0, 0, w, h);
    g.drawImage(src, 0, 0, w, h);
    var d = g.getImageData(0, 0, w, h).data, x0 = w, y0 = h, x1 = -1, y1 = -1;
    var rowMin = Math.max(2, w * 0.004), colMin = Math.max(2, h * 0.004), cols = new Uint32Array(w);
    for (var y = 0; y < h; y++) {
      var n = 0;
      for (var x = 0; x < w; x++) {
        var i = (y * w + x) * 4;
        if (d[i] < 236 || d[i + 1] < 236 || d[i + 2] < 236) { n++; cols[x]++; }
      }
      if (n >= rowMin) { if (y < y0) y0 = y; y1 = y; }
    }
    for (x = 0; x < w; x++) if (cols[x] >= colMin) { if (x < x0) x0 = x; x1 = x; }
    if (x1 < 0 || y1 < 0) { x0 = 0; y0 = 0; x1 = w - 1; y1 = h - 1; }
    var m = Math.round(Math.max(w, h) * 0.01);
    x0 = Math.max(0, x0 - m); y0 = Math.max(0, y0 - m); x1 = Math.min(w - 1, x1 + m); y1 = Math.min(h - 1, y1 + m);
    var cw = x1 - x0 + 1, ch = y1 - y0 + 1, k = Math.min(3, 2200 / Math.max(cw, ch)), out = document.createElement("canvas");
    out.width = Math.round(cw * k); out.height = Math.round(ch * k);
    var og = out.getContext("2d");
    og.imageSmoothingQuality = "high";
    og.drawImage(c, x0, y0, cw, ch, 0, 0, out.width, out.height);
    // Grey cards (the USPA card is light grey with dark grey text) confuse the reader's own light/dark guess:
    // turn the picture grey-scale and stretch it so the card's background reads as white and the text as near black.
    var im = og.getImageData(0, 0, out.width, out.height), px = im.data, hist = new Uint32Array(256), L = new Uint8Array(px.length / 4);
    for (i = 0, n = 0; i < px.length; i += 4, n++) { L[n] = (px[i] * 299 + px[i + 1] * 587 + px[i + 2] * 114) / 1000; hist[L[n]]++; }
    function pct(q) { var want = L.length * q, acc = 0; for (var v = 0; v < 256; v++) { acc += hist[v]; if (acc >= want) return v; } return 255; }
    var lo = pct(0.01), bg = pct(0.5) - 6;   // most of a card is background: the middle value is the background shade
    if (bg > 110 && bg - lo > 30) {
      for (i = 0, n = 0; i < px.length; i += 4, n++) {
        var v = Math.max(0, Math.min(255, Math.round((L[n] - lo) * 255 / (bg - lo))));
        px[i] = px[i + 1] = px[i + 2] = v;
      }
      og.putImageData(im, 0, 0);
    }
    return out;
  }
  function imageCanvas(file) {
    return createImageBitmap(file).then(function (bm) {
      var k = Math.min(1, 2200 / Math.max(bm.width, bm.height));   // keep the trim step quick on big photos
      return fit(bm, Math.round(bm.width * k), Math.round(bm.height * k));
    });
  }
  function pdfText(file) {
    return import("/viewer/pdfjs/pdf.min.mjs").then(function (lib) {
      lib.GlobalWorkerOptions.workerSrc = "/viewer/pdfjs/pdf.worker.min.mjs";
      return file.arrayBuffer().then(function (buf) { return lib.getDocument({ data: buf, isEvalSupported: false }).promise; });
    }).then(function (pdf) {
      var n = Math.min(pdf.numPages, 3), jobs = [];
      for (var i = 1; i <= n; i++) jobs.push(pdf.getPage(i).then(function (pg) {
        return pg.getTextContent().then(function (tc) {
          var t = tc.items.map(function (it) { return it.str + (it.hasEOL ? "\n" : " "); }).join("");
          if (t.replace(/\s/g, "").length > 15) return t;
          // A scanned PDF has no text layer: draw the page and read it like a photo.
          var vp = pg.getViewport({ scale: 3 }), c = document.createElement("canvas");
          c.width = vp.width; c.height = vp.height;
          return pg.render({ canvasContext: c.getContext("2d"), viewport: vp }).promise.then(function () { return ocr(fit(c, c.width, c.height)); });
        });
      }));
      return Promise.all(jobs).then(function (a) { return a.join("\n"); });
    });
  }

  inp.addEventListener("change", function () {
    var f = inp.files && inp.files[0];
    form.classList.add("hidden"); rowsEl.innerHTML = "";
    if (!f) return;
    say("Reading...");
    var isPdf = f.type === "application/pdf" || /\.pdf$/i.test(f.name);
    (isPdf ? pdfText(f) : imageCanvas(f).then(ocr))
      .then(function (t) { show(parse(t)); })
      .catch(function () { say("We couldn't read that file. Try a screenshot or photo of the card, or add the dates by hand above."); });
  });
  window.SM_CARD_PARSE = parse;   // for the site's own tests
})();
