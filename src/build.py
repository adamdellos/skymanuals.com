#!/usr/bin/env python3
"""SkyManuals.com site builder.

Inputs (all in this folder):
  index.master.html   homepage source, with <!-- NAV --> and <!-- UPDATES --> markers
  updates.json        "Recently Updated" entries: [{"date": "YYYY-MM-DD", "text": "...", "url": "optional"}]
  news.json           news posts: [{"slug", "date", "title", "summary": [paragraphs], "why_it_matters",
                                     "sources": [{"name", "url"}], "related_manual": {"name", "query"} | null}]
  pages/start.html    body HTML of the Start Skydiving guide (first line may be <!-- title: ... | description: ... | updated: YYYY-MM-DD -->)

Output: ../public_html (the live web root mirror): index.html, start/index.html, news/index.html,
news/<slug>/index.html, sitemap.xml.

Usage: python3 -I build.py   (run from this folder)
"""
import html, json, os, re, sys, datetime

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(os.path.dirname(HERE), "public_html")
SITE = "https://www.skymanuals.com"
E = html.escape


def read(p):
    with open(os.path.join(HERE, p), encoding="utf-8") as f:
        return f.read()


def write(rel, text):
    p = os.path.join(OUT, rel)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, "w", encoding="utf-8") as f:
        f.write(text)


def fmt_date(d):
    return datetime.date.fromisoformat(d).strftime("%B %-d, %Y")


master = read("index.master.html")
updates = json.loads(read("updates.json"))
news = sorted(json.loads(read("news.json")), key=lambda n: n["date"], reverse=True)

# ---------- pieces shared by every page, lifted from the homepage ----------
def grab(pattern):
    m = re.search(pattern, master, re.S)
    if not m:
        sys.exit("builder: could not find " + pattern)
    return m.group(0)

CSP = grab(r'<meta http-equiv="Content-Security-Policy".*?">')
GA = grab(r'<!-- Google tag \(gtag\.js\) -->.*?</script>\s*<script nonce="[^"]+">.*?</script>')
STYLE = grab(r'<style nonce="[^"]+">.*?</style>').replace("url(media/", "url(/media/")
DARK = grab(r'<script nonce="[^"]+">\s*\(function \(\) \{.*?</script>')
SNONCE = re.search(r'<style nonce="([^"]+)"', master).group(1)

EXTRA_CSS = f"""<style nonce="{SNONCE}">
		header{{flex-direction:column;align-items:center;}}
		#nav{{display:flex;justify-content:center;flex-wrap:wrap;}}
		#nav a{{color:var(--tx1);font-family:Verdana,sans-serif;font-weight:bold;}}
		#nav a:hover,#nav a.on{{text-decoration:underline;}}
		body.sub header{{display:flex;}}
		#updates{{display:none;margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}}
		body.sub #updates{{display:block;}}
		#updates h2,.article h1,.article h2{{font-family:caveat;color:var(--tx1);font-weight:bold;}}
		#updates ul{{list-style:none;}}
		#updates li,.article{{font-family:Verdana,sans-serif;line-height:1.55;}}
		#updates .d{{color:var(--tx2);font-weight:bold;}}
		#updates a,.article a{{color:#0057b8;text-decoration:underline;}}
		.dark #updates a,.dark .article a{{color:#7fb8ff;}}
		.article{{margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}}
		.article p,.article ul,.article ol{{margin-bottom:1em;}}
		.article ul,.article ol{{padding-left:1.4em;}}
		.article .meta{{color:var(--tx2);font-size:0.85em;}}
		.article .callout{{border-left:4px solid #0073e5;padding-left:1em;}}
		.article .sources{{font-size:0.85em;color:var(--tx2);}}
		.newslist li{{list-style:none;margin-bottom:1.2em;}}
		.newslist a{{font-weight:bold;}}
		@media(min-width:1px) and (max-width:900px){{
			#nav{{gap:4.445vw;padding:0 0 2.223vw;}}
			#nav a{{font-size:3.334vw;}}
			#updates{{width:88.89vw;margin-bottom:5.556vw;padding:3.889vw 5.556vw;box-sizing:border-box;}}
			#updates h2{{font-size:5vw;}}
			#updates li{{font-size:2.778vw;margin-top:1.112vw;}}
			.article{{width:88.89vw;margin-top:5.556vw;margin-bottom:5.556vw;padding:4.445vw 5.556vw;box-sizing:border-box;font-size:3.6vw;}}
			.article h1{{font-size:7.223vw;margin-bottom:2.223vw;}}
			.article h2{{font-size:5.556vw;margin:4.445vw 0 1.112vw;}}
		}}
		@media(min-width:901px){{
			#nav{{gap:40px;padding:0 0 12px;}}
			#nav a{{font-size:19px;}}
			#updates{{width:800px;margin-bottom:50px;padding:30px 50px;box-sizing:border-box;}}
			#updates h2{{font-size:38px;}}
			#updates li{{font-size:18px;margin-top:8px;}}
			.article{{width:800px;margin-top:50px;margin-bottom:50px;padding:40px 60px;box-sizing:border-box;font-size:18px;}}
			.article h1{{font-size:52px;margin-bottom:12px;}}
			.article h2{{font-size:36px;margin:32px 0 8px;}}
		}}
	</style>"""


# A page only appears in the menu (and gets built) once its source exists.
HAS_START = os.path.exists(os.path.join(HERE, "pages", "start.html"))
HAS_NEWS = bool(news) or os.path.exists(os.path.join(HERE, "pages", "news.php"))
HAS_DZ = os.path.exists(os.path.join(HERE, "dropzones.json"))
NAV = [("/", "Manuals")]
if HAS_START: NAV.append(("/start/", "Start Skydiving"))
if HAS_NEWS: NAV.append(("/news/", "News"))
if HAS_DZ: NAV.append(("/dropzones/", "Dropzones"))


def nav(active):
    if len(NAV) < 2:
        return ""
    items = NAV
    links = "".join(
        f'<a href="{u}"{" class=\"on\"" if u == active else ""}>{t}</a>' for u, t in items
    )
    return f'<nav id="nav">{links}</nav>'


def updates_box(limit=6):
    if not updates:
        return ""
    rows = []
    for u in sorted(updates, key=lambda x: x["date"], reverse=True)[:limit]:
        text = E(u["text"])
        if u.get("url"):
            text = f'<a href="{E(u["url"])}">{text}</a>'
        rows.append(f'<li><span class="d">{E(fmt_date(u["date"]))}:</span> {text}</li>')
    return '<section id="updates">\n<h2>Recently Updated</h2>\n<ul>\n' + "\n".join(rows) + "\n</ul>\n</section>"


def page(path, title, description, body, og_type="website", csp=None, scripts="", main_class="article", robots=""):
    url = SITE + path
    return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{E(title)}</title>
<link rel="icon" href="/favicon.ico">
<link rel="canonical" href="{url}">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#121212">
<meta name="description" content="{E(description)}">{robots}
<meta property="og:url" content="{url}">
<meta property="og:type" content="{og_type}">
<meta property="og:title" content="{E(title)}">
<meta property="og:description" content="{E(description)}">
<meta property="og:site_name" content="Sky Manuals">
<meta property="og:image" content="{SITE}/media/facebook.jpg">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="@dankswoops">
<meta name="twitter:image" content="{SITE}/media/twitter.jpg">

{csp or CSP}

{GA}

{STYLE}
{EXTRA_CSS}

{DARK.replace('media/moon.svg', '/media/moon.svg').replace('media/sun.svg', '/media/sun.svg')}
</head>

<body class="sub">

<header id="header">
<div class="header">
<a href="/"><b class="title" draggable="false">SkyManuals.com</b></a>
<button id="toggle"><img src="/media/sun.svg" alt="Toggle dark mode"></button>
</div>
{nav(path if path in [u for u, _ in NAV] else "/news/" if path.startswith("/news/") else "")}
</header>

<main class="{main_class}">
{body}
</main>
{scripts}

</body>
</html>
"""


# ---------- PDF preview buttons ----------
import urllib.parse
PREVIEW_CSS = f"""<style nonce="{SNONCE}">
		.previewbtn{{color:#fff;cursor:pointer;display:flex;border-radius:13px;background-color:#6b5bb5;}}
		.previewbtn:hover{{background-color:#54479a;}}
		.previewsvg{{background-size:cover;background-position:center;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath fill='%23ffffff' d='M12 5C6.5 5 2.2 8.6 1 12c1.2 3.4 5.5 7 11 7s9.8-3.6 11-7c-1.2-3.4-5.5-7-11-7zm0 11.5a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9zm0-7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z'/%3E%3C/svg%3E");}}
		@media(min-width:1px) and (max-width:900px){{
			.previewbtn{{width:17.779vw;height:4.223vw;font-size:2.5555vw;margin-right:1.112vw;}}
			.previewsvg{{width:2.89vw;height:2.89vw;margin-top:0.6667vw;margin-left:1.1111vw;margin-right:0.5555vw;}}
		}}
		@media(min-width:901px){{
			.previewbtn{{width:160px;height:38px;font-size:23px;margin-right:10px;}}
			.previewsvg{{width:26px;height:26px;margin-top:6px;margin-left:10px;margin-right:5px;}}
		}}
	</style>"""


def add_preview_buttons(h):
    def addbtn(m):
        href = html.unescape(m.group(1))
        if not href.lower().endswith(".pdf"):
            return m.group(0)
        q = urllib.parse.quote("/" + href, safe="/")
        return (m.group(0) + f'<a href="/viewer/?file={q}"><button class="previewbtn"><div class="previewsvg"></div>'
                f'<div class="downloadtext" draggable="false"><b>Preview</b></div></button></a>')
    out, n = re.subn(r'<a href="(download/[^"]+)" download=""><button class="downloadbtn">.*?</button></a>', addbtn, h)
    return out


LIB_CSS = f"""<style nonce="{SNONCE}">
		.filemeta{{display:block;font-family:sans-serif;font-size:max(11px,0.55em);opacity:0.75;margin-top:2px;}}
		.filemeta a{{color:inherit;}}
		.filemeta a:hover{{opacity:1;color:#2f53bd;}}
	</style>"""


def add_library_meta(h):
    lib = json.loads(read("library.json"))["files"]

    def meta(m):
        path = html.unescape(m.group(2))[len("download/"):]
        info = lib.get(path)
        if not info:
            return m.group(0)
        parts = []
        if info.get("edition"):
            parts.append(html.escape(info["edition"]))
        if info.get("official"):
            parts.append(f'<a rel="noopener" target="_blank" href="{html.escape(info["official"])}">check official source</a>')
        return m.group(1) + m.group(3) + '<span class="filemeta">' + " &middot; ".join(parts) + "</span>" + m.group(4)
    return re.sub(r'(<a href="(download/[^"]+)" download="">.*?</a>\n<div class="filename" draggable="false">)(.*?)(</div>)', meta, h)


# ---------- homepage ----------
home = master.replace("<!-- NAV -->", nav("/")).replace("<!-- UPDATES -->", updates_box())
home = add_preview_buttons(add_library_meta(home)).replace("</style>", "</style>\n" + LIB_CSS, 1)
home = home.replace("</style>", "</style>\n" + PREVIEW_CSS, 1)
home = home.replace("</style>", "</style>\n" + EXTRA_CSS, 1)
write("index.html", home)

# ---------- start guide ----------
start = read("pages/start.html") if HAS_START else ""
m = re.match(r"<!--\s*title:(.*?)\|\s*description:(.*?)\|\s*updated:\s*(\S+)\s*-->", start)
s_title, s_desc, s_updated = (m.group(1).strip(), m.group(2).strip(), m.group(3)) if m else ("Start Skydiving | Sky Manuals", "How to start skydiving.", datetime.date.today().isoformat())
if HAS_START:
    write("start/index.html", page("/start/", s_title, s_desc, start))

# ---------- news ----------
def news_body(n):
    paras = "\n".join(f"<p>{E(p)}</p>" for p in n["summary"])
    srcs = "".join(f'<li><a href="{E(s["url"])}" rel="noopener" target="_blank">{E(s["name"])}</a></li>' for s in n["sources"])
    rel = ""
    if n.get("related_manual"):
        r = n["related_manual"]
        rel = f'<p>Related in our library: <a href="/?q={E(r["query"])}">{E(r["name"])}</a></p>'
    return f"""<p class="meta"><a href="/news/">News</a> · {E(fmt_date(n["date"]))}</p>
<h1>{E(n["title"])}</h1>
{paras}
<p class="callout"><b>Why it matters:</b> {E(n["why_it_matters"])}</p>
{rel}
<div class="sources"><b>Sources</b><ul>{srcs}</ul></div>"""

for n in news:
    assert re.fullmatch(r"[a-z0-9-]+", n["slug"]), n["slug"]
    write(f'news/{n["slug"]}/index.html',
          page(f'/news/{n["slug"]}/', f'{n["title"]} | Sky Manuals News', n["summary"][0][:155], news_body(n), "article"))

if HAS_NEWS:
    items = "\n".join(
        f'<li><span class="meta">{E(fmt_date(n["date"]))}</span><br><a href="/news/{n["slug"]}/">{E(n["title"])}</a><br>{E(n["why_it_matters"])}</li>'
        for n in news)
    ours = f'<h2>Our Coverage</h2>\n<p class="meta">The stories that matter most to skydivers, riggers and jump pilots, summarized with sources.</p>\n<ul class="newslist">\n{items}\n</ul>' if news else ""
    live = ""
    if os.path.exists(os.path.join(HERE, "pages", "news.php")):
        feeds_json = json.dumps(json.loads(read("feeds.json")), separators=(",", ":"))
        live = ("<?php define('FEEDS_JSON', '" + feeds_json.replace("\\", "\\\\").replace("'", "\\'") + "'); ?>\n"
                + read("pages/news.php"))
    body = ('<h1>News</h1>\n<p>What\'s new in skydiving, rigging and aviation: our own write-ups on the big stories, plus live headlines from the sources we follow.</p>\n'
            + ours + "\n" + live)
    html_out = page("/news/", "Skydiving & Aviation News | Sky Manuals",
                    "News for skydivers, riggers and pilots: FAA rules, gear bulletins, USPA updates, records and live aviation headlines.", body)
    html_out = html_out.replace("</head>", f'<style nonce="{SNONCE}">.headlines li{{list-style:none;margin-bottom:0.9em;}}.headlines{{padding-left:0;}}.article h3{{font-family:Verdana,sans-serif;color:var(--tx1);margin:1.2em 0 0.6em;}}</style>\n</head>', 1)
    write("news/index.php" if live else "news/index.html", html_out)

# ---------- PDF viewer ----------
NONCE = re.search(r"script-src 'nonce-([^']+)'", CSP).group(1)
VCSP = (CSP.replace("script-src 'nonce-", "script-src 'self' 'wasm-unsafe-eval' 'nonce-")
           .replace("script-src-elem 'nonce-", "script-src-elem 'self' 'nonce-")
           .replace("connect-src ", "connect-src 'self' ")
           .replace("img-src 'self' data:", "img-src 'self' data: blob:"))
assert VCSP.count("'self' 'wasm-unsafe-eval'") == 1 and VCSP.count("connect-src 'self'") == 1
VIEWER_CSS = f"""<style nonce="{SNONCE}">
		.pv{{width:100%;}}
		#pv-bar{{position:sticky;top:0;z-index:5;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:10px;padding:10px;background-color:var(--bg1);font-family:Verdana,sans-serif;color:var(--tx1);}}
		#pv-title{{font-family:merienda;font-weight:bold;flex:1 1 100%;text-align:center;}}
		#pv-bar a,#pv-bar button{{color:var(--tx1);background-color:var(--bt1);border-radius:6px;padding:4px 12px;cursor:pointer;font-family:Verdana,sans-serif;font-size:15px;}}
		#pv-bar #pv-download{{background-color:#0073e5;color:#fff;}}
		#pv-status{{display:none;text-align:center;padding:40px 20px;font-family:merienda;color:var(--tx1);}}
		#pv-status.show{{display:block;}}
		#pv-pages{{display:flex;flex-direction:column;align-items:center;gap:14px;padding:14px 0 40px;overflow-x:auto;}}
		.pv-pg{{background-color:#fff;box-shadow:0 1px 6px rgba(0,0,0,.35);flex:none;}}
		.pv-pg canvas{{display:block;}}
		@media(min-width:901px){{#pv-title{{font-size:22px;}}}}
		@media(max-width:900px){{#pv-title{{font-size:4.2vw;}}}}
	</style>"""
viewer_body = """<div id="pv-bar">
<span id="pv-title">Preview</span>
<a href="/">&larr; Manuals</a>
<span>Page <span id="pv-page">1</span> of <span id="pv-total">?</span></span>
<button id="pv-zoomout" aria-label="Zoom out">&minus;</button>
<button id="pv-zoomin" aria-label="Zoom in">+</button>
<a id="pv-download" href="/" download="">Download</a>
</div>
<div id="pv-status"></div>
<div id="pv-pages"></div>"""
vhtml = page("/viewer/", "Preview | Sky Manuals", "Preview a manual before downloading it.", viewer_body,
             csp=VCSP, main_class="pv", robots='\n<meta name="robots" content="noindex">',
             scripts=f'<script type="module" nonce="{NONCE}">\n' + read("pages/viewer.js") + "\n</script>")
vhtml = vhtml.replace("</head>", VIEWER_CSS + "\n</head>", 1)
write("viewer/index.html", vhtml)

# ---------- dropzone map and state pages ----------
DZ_STATE_PAGES = []
if HAS_DZ:
    DZD = json.loads(read("dropzones.json"))
    uspa_dzs = DZD["dropzones"]
    extra_dzs = json.loads(read("dropzones-extra.json"))["dropzones"] if os.path.exists(os.path.join(HERE, "dropzones-extra.json")) else []
    known = {(d["name"].lower(), d["state"]) for d in uspa_dzs}
    extra_dzs = [d for d in extra_dzs if (d["name"].lower(), d["state"]) not in known]
    dzs = uspa_dzs + extra_dzs
    DCSP = (CSP.replace("script-src 'nonce-", "script-src 'self' 'nonce-")
               .replace("script-src-elem 'nonce-", "script-src-elem 'self' 'nonce-")
               .replace("style-src-elem 'nonce-", "style-src-elem 'self' 'nonce-")
               .replace("img-src 'self' data:", "img-src 'self' data: https://tile.openstreetmap.org"))
    assert DCSP.count("style-src-elem 'self'") == 1 and DCSP.count("tile.openstreetmap.org") == 1
    STATES = {"AL":"Alabama","AK":"Alaska","AZ":"Arizona","AR":"Arkansas","CA":"California","CO":"Colorado","CT":"Connecticut","DE":"Delaware","FL":"Florida","GA":"Georgia","HI":"Hawaii","ID":"Idaho","IL":"Illinois","IN":"Indiana","IA":"Iowa","KS":"Kansas","KY":"Kentucky","LA":"Louisiana","ME":"Maine","MD":"Maryland","MA":"Massachusetts","MI":"Michigan","MN":"Minnesota","MS":"Mississippi","MO":"Missouri","MT":"Montana","NE":"Nebraska","NV":"Nevada","NH":"New Hampshire","NJ":"New Jersey","NM":"New Mexico","NY":"New York","NC":"North Carolina","ND":"North Dakota","OH":"Ohio","OK":"Oklahoma","OR":"Oregon","PA":"Pennsylvania","RI":"Rhode Island","SC":"South Carolina","SD":"South Dakota","TN":"Tennessee","TX":"Texas","UT":"Utah","VT":"Vermont","VA":"Virginia","WA":"Washington","WV":"West Virginia","WI":"Wisconsin","WY":"Wyoming","PR":"Puerto Rico","VI":"U.S. Virgin Islands","GU":"Guam","DC":"District of Columbia"}
    SN = lambda c: STATES.get(c, c)
    slug = lambda c: re.sub(r"[^a-z0-9]+", "-", SN(c).lower()).strip("-")
    present = sorted({d["state"] for d in dzs}, key=SN)
    retrieved = fmt_date(DZD["retrieved"])
    newest_dz = max([DZD["retrieved"]] + [d.get("added", "") for d in extra_dzs])

    def dz_link(d):
        if d.get("website"):
            return f'<a href="{E(d["website"])}" rel="noopener" target="_blank">website</a>'
        return f'<a href="https://www.uspa.org/DZdetails?accountnumber={d["uspa_id"]}" rel="noopener" target="_blank">USPA listing</a>'

    def dz_row(d, i, heading=None):
        search = E((d["name"] + " " + d["city"] + " " + d["airport"]).lower())
        tc = ' <span class="dz-tc">USPA Training Center</span>' if d["training_center"] else ""
        name = f'<a href="#dz-map" class="dz-show">{E(d["name"])}</a>'
        name = f"<{heading}>{name}</{heading}>" if heading else f"<b>{name}</b>"
        return (f'<li class="dz-row" data-i="{i}" data-state="{d["state"]}" data-search="{search}">'
                f'{name}{tc}{"" if heading else "<br>"}'
                f'<span class="meta">{E(d["city"])}, {SN(d["state"])}{" · " + E(d["airport"]) if d["airport"] else ""}</span> · {dz_link(d)}</li>')

    def words(items):
        items = list(items)
        return items[0] if len(items) == 1 else ", ".join(items[:-1]) + " and " + items[-1]

    def tools_html(with_state):
        opts = "".join(f'<option value="{c}">{E(SN(c))}</option>' for c in present)
        sel = f'<select id="dz-filter-state" aria-label="Filter by state"><option value="">All states</option>{opts}</select>\n' if with_state else ""
        return (f'<div id="dz-tools" class="hidden">\n{sel}'
                '<input type="search" id="dz-filter-text" placeholder="Name, city or airport" aria-label="Search dropzones" autocomplete="off">\n'
                '<button id="dz-near" type="button">Near me</button>\n<span id="dz-count" class="meta"></span>\n</div>\n'
                '<div id="dz-map" tabindex="0" aria-label="Map of dropzones"></div>')

    sources_html = (f'<p class="sources">Source: <a href="https://www.uspa.org/dzlocator" rel="noopener" target="_blank">USPA Group Member Dropzone Locator</a>, retrieved {retrieved}'
                    + (f', plus {len(extra_dzs)} dropzone{"s" if len(extra_dzs) != 1 else ""} we added from {"their" if len(extra_dzs) != 1 else "its"} own website' if extra_dzs else "")
                    + '. Always confirm details with the dropzone before you go. Know of a change or a dropzone we missed? Email suggestions@skymanuals.com.</p>')
    state_links = "".join(f'<li><a href="/dropzones/{slug(c)}/">{E(SN(c))}</a> <span class="meta">({sum(1 for d in dzs if d["state"] == c)})</span></li>' for c in present)

    DZ_CSS = f"""<link rel="stylesheet" href="/dropzones/leaflet/leaflet.css">
<style nonce="{SNONCE}">
		#dz-tools{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px;}}
		#dz-tools.hidden{{display:none;}}
		#dz-tools select,#dz-tools input,#dz-tools button{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		#dz-tools button{{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}}
		#dz-map{{height:60vh;min-height:360px;border-radius:12px;margin-bottom:12px;z-index:0;}}
		.dz-state h2{{font-size:30px;}}
		.dz-state ul,.dz-list{{list-style:none;padding-left:0;}}
		.dz-row{{margin-bottom:10px;}}
		.dz-list .dz-row{{margin-bottom:18px;}}
		.dz-list h2{{font-size:24px;margin-bottom:2px;}}
		.dz-states{{columns:3 160px;list-style:none;padding-left:0;}}
		.dz-states li{{margin-bottom:4px;}}
		.dz-tc{{font-size:0.75em;background-color:#2ea372;color:#fff;border-radius:6px;padding:1px 6px;margin-right:6px;}}
		.dz-pop{{font-family:Verdana,sans-serif;font-size:13px;line-height:1.5;}}
		.dz-pop .dz-tc{{display:inline-block;margin-top:2px;}}
		.dz-pop .dz-go{{display:inline-block;margin-top:6px;font-weight:bold;}}
		.dz-pop .dz-warn{{color:#a15c00;font-size:12px;}}
		.crumbs{{font-size:14px;}}
		.hidden{{display:none;}}
	</style>"""

    def ld(obj):
        return f'<script type="application/ld+json" nonce="{NONCE}">' + json.dumps(obj, ensure_ascii=False).replace("</", "<\\/") + "</script>"

    def place(d):
        o = {"@type": "SportsActivityLocation", "name": d["name"],
             "address": {"@type": "PostalAddress", "addressLocality": d["city"], "addressRegion": d["state"], "addressCountry": "US"},
             "geo": {"@type": "GeoCoordinates", "latitude": d["lat"], "longitude": d["lng"]}}
        if d.get("website"): o["url"] = d["website"]
        return o

    def dz_page(path, title, desc, body, subset, fit, extra_head=""):
        data_js = ("window.DZ=" + json.dumps(subset, separators=(",", ":")).replace("</", "<\\/") + ";"
                   + ("window.DZ_FIT=true;" if fit else ""))
        h = page(path, title, desc, body, csp=DCSP,
                 scripts=(f'<script src="/dropzones/leaflet/leaflet.js"></script>\n'
                          f'<script nonce="{NONCE}">{data_js}</script>\n'
                          f'<script nonce="{NONCE}">\n' + read("pages/dropzones.js") + "\n</script>"))
        return h.replace("</head>", DZ_CSS + "\n" + extra_head + "\n</head>", 1)

    # All-US page
    order = sorted(range(len(dzs)), key=lambda i: (SN(dzs[i]["state"]), dzs[i]["name"].lower()))
    blocks, cur = [], None
    for i in order:
        d = dzs[i]
        if d["state"] != cur:
            if cur: blocks.append("</ul></section>")
            cur = d["state"]
            blocks.append(f'<section class="dz-state"><h2><a href="/dropzones/{slug(cur)}/">Skydiving in {E(SN(cur))}</a></h2><ul>')
        blocks.append(dz_row(d, i))
    blocks.append("</ul></section>")
    dz_body = f"""<h1>Find a Skydiving Dropzone Near You</h1>
<p>Every skydiving dropzone in the United States that we know of: {len(dzs)} of them, across {len(present)} states and territories. That covers all {len(uspa_dzs)} USPA Group Members{f" plus {len(extra_dzs)} more" if extra_dzs else ""}. Tap a pin or a name, then head straight to the dropzone's own website. Group Members agree to follow USPA's Basic Safety Requirements. First jump? Read our <a href="/start/">Start Skydiving guide</a>.</p>
{tools_html(True)}
{sources_html}
<h2>Dropzones by state</h2>
<ul class="dz-states">{state_links}</ul>
{"".join(blocks)}"""
    dz_ld = ld({"@context": "https://schema.org", "@type": "ItemList", "name": "Skydiving dropzones in the United States",
                "numberOfItems": len(present),
                "itemListElement": [{"@type": "ListItem", "position": n + 1, "url": f"{SITE}/dropzones/{slug(c)}/", "name": f"Skydiving in {SN(c)}"} for n, c in enumerate(present)]})
    write("dropzones/index.html", dz_page("/dropzones/", "Skydiving Dropzones Near You: Map of All US Dropzones | Sky Manuals",
          f"Find a skydiving dropzone near you. Interactive map of {len(dzs)} US skydiving centers in {len(present)} states, with links to each dropzone's website.",
          dz_body, dzs, False, dz_ld))

    # One page per state
    for c in present:
        sub = sorted([d for d in dzs if d["state"] == c], key=lambda d: d["name"].lower())
        n, name, sp = len(sub), SN(c), f"/dropzones/{slug(c)}/"
        cities = sorted({d["city"] for d in sub})
        tcs = [d["name"] for d in sub if d["training_center"]]
        airports = [d for d in sub if d["airport"]]
        intro = [f"{name} has {n} skydiving {'dropzone' if n == 1 else 'dropzones'} on our map"
                 + (f", in {words(cities)}." if n > 1 else f": {E(sub[0]['name'])} in {E(sub[0]['city'])}.")]
        if tcs:
            intro.append(f"{words([E(t) for t in tcs])} {'is a USPA Training Center' if len(tcs) == 1 else 'are USPA Training Centers'}, which means {'it meets' if len(tcs) == 1 else 'they meet'} extra USPA standards for student training.")
        if airports and n > 1:
            intro.append(f"{'All' if len(airports) == n else len(airports)} of them list the airport they jump from, so you can look up the field before you drive out.")
        elif airports:
            intro.append(f"It jumps from {E(sub[0]['airport'])}.")
        intro.append("Most dropzones offer tandem skydives for first-timers and a student program for anyone working toward a USPA A license. Hours, prices and weight limits vary, so check each dropzone's website before you go.")
        rows = "".join(dz_row(d, i, "h2") for i, d in enumerate(sub))
        others = "".join(f'<li><a href="/dropzones/{slug(o)}/">{E(SN(o))}</a></li>' for o in present if o != c)
        body = f"""<p class="crumbs"><a href="/">Home</a> › <a href="/dropzones/">Dropzones</a> › {E(name)}</p>
<h1>Skydiving in {E(name)}: {n} {'Dropzone' if n == 1 else 'Dropzones'}</h1>
<p>{" ".join(intro)}</p>
{tools_html(False)}
<ul class="dz-list">{rows}</ul>
<h2>Before your first jump in {E(name)}</h2>
<p>New to skydiving? Our <a href="/start/">Start Skydiving guide</a> covers your first tandem, the training paths to a USPA A license, what it costs and what gear to buy later. Every licensed skydiver should know the <a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf">Skydiver's Information Manual</a>, and you can find gear manuals for most rigs and AADs in our <a href="/">free manual library</a>.</p>
{sources_html}
<h2>Skydiving in other states</h2>
<ul class="dz-states">{others}</ul>"""
        head = ld({"@context": "https://schema.org", "@graph": [
            {"@type": "BreadcrumbList", "itemListElement": [
                {"@type": "ListItem", "position": 1, "name": "Home", "item": SITE + "/"},
                {"@type": "ListItem", "position": 2, "name": "Dropzones", "item": SITE + "/dropzones/"},
                {"@type": "ListItem", "position": 3, "name": name, "item": SITE + sp}]},
            {"@type": "ItemList", "name": f"Skydiving dropzones in {name}", "numberOfItems": n,
             "itemListElement": [{"@type": "ListItem", "position": k + 1, "item": place(d)} for k, d in enumerate(sub)]}]})
        title = f"Skydiving in {name}: {n} {'Dropzone' if n == 1 else 'Dropzones'} and Map | Sky Manuals"
        desc = (f"Where to skydive in {name}: " + (f"all {n} dropzones" if n > 1 else "the dropzone") + f" in {words(cities)}, with a map, airports and links to each dropzone's website.")
        write(f"dropzones/{slug(c)}/index.html", dz_page(sp, title, desc, body, sub, True, head))
        DZ_STATE_PAGES.append((sp, max([DZD["retrieved"]] + [d.get("added", "") for d in sub])))

# ---------- sitemap ----------
today = datetime.date.today().isoformat()
newest_update = max([u["date"] for u in updates] + [today if not updates else updates[0]["date"]])
urls = [("/", newest_update)]
if HAS_START: urls.append(("/start/", s_updated))
if HAS_NEWS: urls.append(("/news/", news[0]["date"] if news else today))
if HAS_DZ: urls += [("/dropzones/", newest_dz)] + DZ_STATE_PAGES
urls += [(f'/news/{n["slug"]}/', n["date"]) for n in news]
sm = "\n".join(f"  <url>\n    <loc>{SITE}{u}</loc>\n    <lastmod>{d}</lastmod>\n  </url>" for u, d in urls)
write("sitemap.xml", f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n{sm}\n</urlset>\n')

print("built: index.html, viewer/index.html, sitemap.xml" + (", start/" if HAS_START else "") + (", news/" if HAS_NEWS else "") + (", dropzones/" if HAS_DZ else ""))
