// SkyManuals lazy PDF preview. Uses PDF.js (Apache-2.0, Mozilla) hosted at /viewer/pdfjs/.
// Only the bytes needed for the pages on screen are downloaded (HTTP range requests).
import * as pdfjsLib from "/viewer/pdfjs/pdf.min.mjs";
pdfjsLib.GlobalWorkerOptions.workerSrc = "/viewer/pdfjs/pdf.worker.min.mjs";

const $ = (id) => document.getElementById(id);
const params = new URLSearchParams(location.search);
// On a manual's own page the file is in the markup; the old /viewer/ page takes ?file=.
const fixedFile = document.getElementById("pv-pages").dataset.file || "";
const file = fixedFile || params.get("file") || "";
const status = $("pv-status");

function fail(msg) {
  status.textContent = msg;
  status.classList.add("show");
}

// Only allow PDFs that live in this site's /download/ folder.
if (!/^\/download\/[^?#]+\.pdf$/i.test(file) || file.includes("..")) {
  fail("That file can't be previewed. Head back to the manuals list and pick one there.");
  throw new Error("bad file param");
}

const url = encodeURI(file);
const name = fixedFile ? $("pv-title").textContent : decodeURIComponent(file.split("/").pop()).replace(/\.pdf$/i, "");
if (!fixedFile) {
  document.title = name + " | Preview | Sky Manuals";
  $("pv-title").textContent = name;
  $("pv-download").href = url;
}
if (typeof gtag === "function") gtag("event", "pdf_preview", { file_name: name });
$("pv-download").addEventListener("click", () => { if (typeof gtag === "function") gtag("event", "pdf_download", { file_name: name }); });
if ($("pv-print")) $("pv-print").addEventListener("click", () => { if (typeof gtag === "function") gtag("event", "pdf_print", { file_name: name }); });

// Close: go back to the exact page (and spot) the reader came from. Browsers restore
// the previous page from their back/forward cache, so scroll, search and open
// sections are kept. With no on-site history (opened from a link or new tab), go home.
const cameFromSite = (() => { try { return new URL(document.referrer).host === location.host; } catch (e) { return false; } })();
function closePreview(ev) {
  if (ev) ev.preventDefault();
  if (typeof gtag === "function") gtag("event", "pdf_preview_close", { file_name: name });
  if (cameFromSite && history.length > 1) history.back();
  else location.href = $("pv-close").getAttribute("href") || "/";
}
$("pv-close").addEventListener("click", closePreview);
document.addEventListener("keydown", (e) => { if (e.key === "Escape") closePreview(e); });

const pagesEl = $("pv-pages");
let zoom = 1;
let pdf, baseWidth;
const rendered = new Map(); // pageNumber -> scale it was drawn at

function targetWidth() {
  return Math.min(pagesEl.clientWidth, 1000) * zoom;
}

async function renderPage(num, holder) {
  const scaleKey = targetWidth();
  if (rendered.get(num) === scaleKey) return;
  rendered.set(num, scaleKey);
  const page = await pdf.getPage(num);
  const vp1 = page.getViewport({ scale: 1 });
  const scale = scaleKey / vp1.width;
  const vp = page.getViewport({ scale });
  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  const canvas = document.createElement("canvas");
  canvas.width = Math.floor(vp.width * dpr);
  canvas.height = Math.floor(vp.height * dpr);
  canvas.style.width = Math.floor(vp.width) + "px";
  canvas.style.height = Math.floor(vp.height) + "px";
  await page.render({
    canvas,
    canvasContext: canvas.getContext("2d"),
    viewport: vp,
    transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : null,
  }).promise;
  holder.replaceChildren(canvas);
  holder.style.width = canvas.style.width;
  holder.style.height = canvas.style.height;
  holder.classList.add("done");
}

function layout() {
  const w = targetWidth();
  for (const holder of pagesEl.children) {
    if (!holder.classList.contains("done")) {
      holder.style.width = w + "px";
      holder.style.height = Math.round(w * baseRatio) + "px";
    }
  }
}

let baseRatio = 1.294; // letter-size guess until page 1 loads
const observer = new IntersectionObserver(
  (entries) => {
    for (const e of entries) {
      if (e.isIntersecting) renderPage(+e.target.dataset.page, e.target).catch(() => {});
    }
  },
  { root: null, rootMargin: "600px 0px" }
);

const counter = new IntersectionObserver(
  (entries) => {
    for (const e of entries) {
      if (e.isIntersecting && e.intersectionRatio > 0.3) $("pv-page").textContent = e.target.dataset.page;
    }
  },
  { threshold: [0.3] }
);

function rerenderVisible() {
  for (const holder of pagesEl.children) holder.classList.remove("done");
  rendered.clear();
  layout();
  for (const holder of pagesEl.children) {
    observer.unobserve(holder);
    observer.observe(holder);
  }
}

$("pv-zoomin").addEventListener("click", () => { zoom = Math.min(zoom + 0.25, 3); rerenderVisible(); });
$("pv-zoomout").addEventListener("click", () => { zoom = Math.max(zoom - 0.25, 0.5); rerenderVisible(); });
let resizeTimer;
window.addEventListener("resize", () => { clearTimeout(resizeTimer); resizeTimer = setTimeout(rerenderVisible, 250); });

status.textContent = "Loading the first page…";
status.classList.add("show");

try {
  pdf = await pdfjsLib.getDocument({
    url,
    disableAutoFetch: true, // don't download the rest of the file in the background
    disableStream: true,    // fetch in chunks with range requests instead of one long stream
    rangeChunkSize: 262144,
    isEvalSupported: false,
    enableXfa: false,
    cMapUrl: "/viewer/pdfjs/cmaps/",
    cMapPacked: true,
    standardFontDataUrl: "/viewer/pdfjs/standard_fonts/",
    wasmUrl: "/viewer/pdfjs/wasm/",
    iccUrl: "/viewer/pdfjs/iccs/",
  }).promise;
} catch (err) {
  fail("Sorry, this preview couldn't load. Use the Download button instead.");
  throw err;
}

const first = await pdf.getPage(1);
const v = first.getViewport({ scale: 1 });
baseRatio = v.height / v.width;
$("pv-total").textContent = pdf.numPages;
status.classList.remove("show");

for (let i = 1; i <= pdf.numPages; i++) {
  const holder = document.createElement("div");
  holder.className = "pv-pg";
  holder.dataset.page = i;
  pagesEl.appendChild(holder);
}
layout();
for (const holder of pagesEl.children) {
  observer.observe(holder);
  counter.observe(holder);
}

// Open at a page: /viewer/?file=...&page=N (or #page=N)
const startPage = parseInt(params.get("page") || (location.hash.match(/page=(\d+)/) || [])[1], 10);
if (startPage > 1 && startPage <= pdf.numPages) {
  pagesEl.children[startPage - 1].scrollIntoView({ block: "start" });
  $("pv-page").textContent = startPage;
}
