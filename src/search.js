// SkyManuals site search, shared by every page (built into /_inc/search.html, so a change here uploads one file).
// Matches every word you type (any order, start of a word), understands shorthand like SIM and IRM
// (src/search_aliases.json), forgives one typo, and suggests the best pages while you type.
// The homepage box also filters the library below it (that part stays in index.master.html).
// Every page gets a Search button in the header (and the "/" key) that opens a search box under the header.
window.SMS = (function () {
	var SD = null, loading = false, hay = null, boxes = [];
	function norm(t) { return (t || "").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/[.'\u2019&]/g, "").replace(/[^a-z0-9]+/g, " ").trim(); }
	function load() {
		if (SD || loading) return; loading = true;
		fetch("/manuals/search.json").then(function (r) { return r.json(); }).then(function (d) {
			SD = d; hay = d.d.map(function (x) { var t = norm(x[0]); return { t: t, tw: t.split(" "), w: (t + " " + norm(x[2] + " " + x[4])).split(" ") }; });
			boxes.forEach(function (b) { if (b.input.value) b.input.dispatchEvent(new Event("input")); });
		}).catch(function () { loading = false; });
	}
	// the ways to read what was typed: as typed, and as each shorthand it spells out (SIM -> Skydiver Information Manual)
	function alts(q) {
		var n = norm(q), out = [{ w: n ? n.split(" ") : [], b: 0 }], hint = "", egg = false;
		var A = SD ? SD.a : null; if (!A || !n) return { alts: out, hint: hint, egg: egg };
		var hit = A[n] || A[n.replace(/ /g, "")];
		if (hit) { hit.to.forEach(function (p) { out.push({ w: norm(p).split(" "), b: 40 }); }); hint = hit.hint || ""; egg = !!hit.egg; }
		else { var ws = n.split(" "); ws.forEach(function (w, i) { var h = A[w]; if (h && ws.length > 1) h.to.forEach(function (p) { var c = ws.slice(); c.splice(i, 1, norm(p)); out.push({ w: c.join(" ").split(" "), b: 10 }); }); }); }
		return { alts: out, hint: hint, egg: egg };
	}
	function near(a, b) { // one typo: a letter wrong, missing or extra
		if (Math.abs(a.length - b.length) > 1) return false; var i = 0, j = 0, e = 0;
		while (i < a.length && j < b.length) { if (a[i] === b[j]) { i++; j++; continue; } if (++e > 1) return false; if (a.length > b.length) i++; else if (b.length > a.length) j++; else { i++; j++; } }
		return e + (a.length - i) + (b.length - j) <= 1;
	}
	function wordHit(tok, words) { for (var i = 0; i < words.length; i++) { if (words[i].indexOf(tok) === 0) return true; } return false; }
	function rank(q) {
		var R = alts(q), best = [];
		SD.d.forEach(function (x, k) {
			var H = hay[k], top = -1, fz = false;
			R.alts.forEach(function (al) {
				if (!al.w.length) return; var sc = al.b, f = false;
				for (var i = 0; i < al.w.length; i++) {
					var t = al.w[i];
					if (H.tw.indexOf(t) > -1) sc += 6; else if (wordHit(t, H.tw)) sc += 4; else if (wordHit(t, H.w)) sc += 2;
					else if (t.length >= 4 && (H.tw.some(function (w) { return near(t, w) || (w.length > t.length && near(t, w.slice(0, t.length))); }))) { sc += 1.5; f = true; }
					else return;
				}
				if (H.t.indexOf(al.w.join(" ")) === 0) sc += 8;
				sc += ({ k: 3, t: 2, s: 2, z: 1.5, m: 1, p: 0.5, b: 0 })[x[3]] || 0; sc -= H.t.length / 200;
				if (sc > top) { top = sc; fz = f; }
			});
			if (top >= 0) best.push([top, k, fz]);
		});
		// typo matches only when nothing matches as typed
		var ex = best.filter(function (b) { return !b[2]; });
		if (ex.length || R.egg) best = ex;
		best.sort(function (a, b) { return (a[2] - b[2]) || (b[0] - a[0]); });
		return { best: best.slice(0, 8), R: R };
	}
	var KIND = { m: "Manual", b: "Bulletin", k: "Maker", t: "", s: "State", z: "Dropzone", p: "Section" };
	function render(b) {
		var box = b.box, q = b.input.value, pre = b.box.id;
		b.act = -1; b.input.removeAttribute("aria-activedescendant");
		if (!norm(q)) { box.innerHTML = ""; box.classList.remove("show"); return; }
		if (!SD) { load(); return; }
		var r = rank(q), best = r.best, R = r.R, h = "";
		best.forEach(function (x, i) { h += '<a role="option" id="' + pre + '-' + i + '" href="' + SD.d[x[1]][1] + '"><span class="st"></span><span class="ss"></span></a>'; });
		var any = best.length || R.egg;
		box.innerHTML = any ? (best.length ? '<p class="sh">Suggested based on what you typed</p>' : '') + (R.hint ? '<p class="si' + (R.egg ? ' egg' : '') + '"></p>' : '') + '<div class="sl" role="listbox">' + h + '</div>'
			: (b.empty ? '<p class="sh">' + b.empty + '</p>' : "");
		if (R.hint) box.querySelector(".si").textContent = R.hint;
		best.forEach(function (x, i) { var d = SD.d[x[1]], a = document.getElementById(pre + "-" + i); a.querySelector(".st").textContent = d[0]; a.querySelector(".ss").textContent = [d[2], KIND[d[3]]].filter(Boolean).join(" \u00b7 "); });
		box.classList.toggle("show", !!(any || b.empty));
	}
	var TIPS = ["Search manuals, dropzones, winds and more", "Try: SIM", "Try: Skydive Phoenix", "Try: sigma owner", "Try: Arizona", "Try: javlin (typos are fine)", "Try: AAD", "Try: exit order"];
	// attach(input, box, {empty: text when nothing matches, enter: function(q) when Enter is pressed on no suggestion})
	function attach(input, box, opts) {
		opts = opts || {};
		var b = { input: input, box: box, act: -1, empty: opts.empty || "" };
		boxes.push(b);
		box.classList.add("sugg"); box.setAttribute("aria-live", "polite");
		input.setAttribute("aria-controls", box.id);
		input.addEventListener("focus", load);
		input.addEventListener("input", function () { render(b); });
		// the placeholder shows what the search can do, one example at a time, until someone types
		var i = 0, t = setInterval(function () { if (input.value || document.activeElement === input) return; i = (i + 1) % TIPS.length; input.setAttribute("placeholder", TIPS[i]); }, 2600);
		input.addEventListener("input", function () { if (input.value) { clearInterval(t); input.setAttribute("placeholder", TIPS[0]); } });
		input.addEventListener("keydown", function (e) {
			var it = box.querySelectorAll("a[role=option]");
			if ((e.key === "ArrowDown" || e.key === "ArrowUp") && it.length) {
				e.preventDefault(); b.act += e.key === "ArrowDown" ? 1 : -1;
				if (b.act >= it.length) b.act = -1; if (b.act < -1) b.act = it.length - 1;
				for (var k = 0; k < it.length; k++) it[k].classList.toggle("on", k === b.act);
				if (b.act > -1) input.setAttribute("aria-activedescendant", it[b.act].id); else input.removeAttribute("aria-activedescendant");
			}
			else if (e.key === "Enter") {
				if (b.act > -1 && it[b.act]) { e.preventDefault(); location.href = it[b.act].getAttribute("href"); }
				else if (opts.enter && norm(input.value)) { e.preventDefault(); opts.enter(input.value, it); }
			}
			else if (e.key === "Escape") { box.classList.remove("show"); if (opts.escape) opts.escape(); }
		});
		return b;
	}
	// Header search: the button (and the "/" key) opens a box under the header on every page.
	// On the homepage it jumps to the big search box instead.
	function openHeader() {
		var home = document.getElementById("search");
		if (home && !home.classList.contains("hidden")) { home.scrollIntoView({ block: "center" }); home.focus(); return; }
		var p = document.getElementById("hsrch"), btn = document.getElementById("hsearch");
		if (p) { p.hidden = !p.hidden; if (btn) btn.setAttribute("aria-expanded", String(!p.hidden)); if (!p.hidden) p.querySelector("input").focus(); return; }
		p = document.createElement("div"); p.id = "hsrch"; p.setAttribute("role", "search");
		p.innerHTML = '<div class="hs-row"><input type="search" id="hq" autocomplete="off" aria-label="Search manuals, dropzones and more" placeholder="' + TIPS[0] + '"><button type="button" class="hs-x" aria-label="Close search">&times;</button></div><div id="hsugg"></div>';
		var anchor = document.getElementById("acct") || document.getElementById("header");
		anchor.parentNode.insertBefore(p, anchor.nextSibling);
		var input = p.querySelector("input");
		function close() { p.hidden = true; if (btn) { btn.setAttribute("aria-expanded", "false"); btn.focus(); } }
		attach(input, p.querySelector("#hsugg"), {
			empty: "Nothing matches yet. Press Enter to search the manuals list.",
			enter: function (q, it) { location.href = it.length ? it[0].getAttribute("href") : "/?q=" + encodeURIComponent(q); },
			escape: function () { if (!input.value) close(); }
		});
		p.querySelector(".hs-x").addEventListener("click", close);
		if (btn) btn.setAttribute("aria-expanded", "true");
		load(); input.focus();
	}
	document.addEventListener("DOMContentLoaded", function () {
		var btn = document.getElementById("hsearch");
		if (btn) btn.addEventListener("click", openHeader);
	});
	document.addEventListener("keydown", function (e) {
		if (e.key !== "/" || e.ctrlKey || e.metaKey || e.altKey) return;
		var t = e.target, tag = t && t.tagName;
		if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT" || (t && t.isContentEditable)) return;
		e.preventDefault(); openHeader();
	});
	return { norm: norm, alts: alts, wordHit: wordHit, load: load, attach: attach, open: openHeader };
})();
