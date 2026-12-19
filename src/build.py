#!/usr/bin/env python3
"""SkyManuals.com site builder.

Inputs (all in this folder):
  index.master.html   homepage source, with <!-- NAV --> and <!-- UPDATES --> markers
  updates.json        "Recently Updated" entries: [{"date": "YYYY-MM-DD", "text": "...", "url": "optional"}]
                      An entry that lists several changes links each one in its text: "[Vigil Cuatro](/manuals/vigil/vigil-cuatro/)"
  news.json           news posts: [{"slug", "date", "title", "summary": [paragraphs], "why_it_matters",
                                     "sources": [{"name", "url"}], "related_manual": {"name", "query"} | null}]
  pages/start.html    body HTML of the Start Skydiving guide (first line may be <!-- title: ... | description: ... | updated: YYYY-MM-DD -->)

Output: ../public_html (the live web root mirror): index.html, start/index.html, news/index.html,
news/<slug>/index.html, sitemap.xml.

Usage: python3 -I build.py   (run from this folder)
"""
import html, json, os, re, sys, datetime, hashlib, base64

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.environ.get("SM_OUT") or os.path.join(os.path.dirname(HERE), "public_html")  # SM_OUT: dev builds (tools/deploy_dev.py)
SITE = "https://www.skymanuals.com"
E = html.escape


def _web_only(o):
    """Data files feed links into pages: keep "website" and "official" only when they are plain http(s) URLs."""
    if isinstance(o, dict):
        for k, v in o.items():
            if k in ("website", "official") and isinstance(v, str) and v and not re.match(r"https?://[^\s<>\"']+$", v):
                print(f"build: dropped a {k} link that is not a plain http(s) URL: {v[:80]!r}")
                o[k] = ""
            else:
                _web_only(v)
    elif isinstance(o, list):
        for v in o: _web_only(v)
    return o


def jload(text):
    return _web_only(json.loads(text))


def read(p):
    with open(os.path.join(HERE, p), encoding="utf-8") as f:
        return f.read()


_EXT_A = re.compile(r'<a\s(?![^>]*\btarget=)([^>]*\bhref="https?://(?![^"/]*skymanuals\.com[/"])[^"]*"[^>]*)>')


# Pieces every page shares (header menus, footer, their styles and scripts) live once in /_inc/ and each page
# pulls them in when it is served: .html pages by a server-side include, .php pages by readfile. So a menu
# change uploads three small files, not every page. Filled in once the pieces are defined (see SHARED below).
SHARED = []


def ext_links(text):
    return _EXT_A.sub(lambda m: '<a ' + m.group(1) + (' target="_blank"' if 'rel=' in m.group(1) else ' target="_blank" rel="noopener"') + '>', text)


SEARCH_PLACES = []     # dropzones and state pages for the search box
SEARCH_SECTIONS = []   # [heading, url#anchor, page name, "p", keywords] for the search box
SECTION_PAGES = {"start/index.html": ("/start/", "Start Skydiving"), "safety/index.html": ("/safety/", "Load organizing and DZ safety")}

def _anchor_h2(rel, text):
    # give each plain <h2> on a guide page an id, so the search box can link straight to that part
    base, name = SECTION_PAGES[rel]
    def one(m):
        head = re.sub(r"<[^>]+>", "", m.group(1)).strip()
        aid = re.sub(r"[^a-z0-9]+", "-", re.sub(r"^\d+\.\s*", "", head).lower()).strip("-")
        SEARCH_SECTIONS.append([html.unescape(head), f"{base}#{aid}", name, "p", name])
        return f'<h2 id="{aid}">{m.group(1)}</h2>'
    text = re.sub(r"<h2>(.*?)</h2>", one, text)
    for m in re.finditer(r'<h2 id="([^"]+)">(.*?)</h2>', text):
        if not any(x[1].endswith("#" + m.group(1)) for x in SEARCH_SECTIONS):
            SEARCH_SECTIONS.append([html.unescape(re.sub(r"<[^>]+>", "", m.group(2)).strip()), f"{base}#{m.group(1)}", name, "p", name])
    return text

def write(rel, text):
    if rel in SECTION_PAGES:
        text = _anchor_h2(rel, text)
    # Links to other sites always open in a new tab, so people keep their place here.
    if rel.endswith((".html", ".php")) and not rel.startswith("_inc/"):
        text = ext_links(text)
        for name, piece in SHARED:
            if rel.endswith(".php"):
                inc = "<?php readfile($_SERVER['DOCUMENT_ROOT'] . '/_inc/%s.html'); ?>" % name
            else:
                inc = '<!--#include virtual="/_inc/%s.html" -->' % name
            text = text.replace(piece, inc)
    # PHP pages get a fresh random CSP nonce on every request: the page is sent through a filter that swaps the
    # fixed build-time nonces (also in /_inc/ pieces read at run time) for new ones. Static pages keep the fixed ones.
    if rel.endswith(".php") and any(n in text for n in FIXED_NONCES):
        text = ("<?php $_smn = [" + ", ".join("'%s' => bin2hex(random_bytes(16))" % n for n in FIXED_NONCES)
                + "]; ob_start(function ($b) use ($_smn) { return strtr($b, $_smn); }); unset($_smn); ?>\n" + text)
    p = os.path.join(OUT, rel)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, "w", encoding="utf-8") as f:
        f.write(text)


def fmt_date(d):
    return datetime.date.fromisoformat(d).strftime("%B %-d, %Y")


master = read("index.master.html")
updates = jload(read("updates.json"))
news = sorted(jload(read("news.json")), key=lambda n: n["date"], reverse=True)

# ---------- pieces shared by every page, lifted from the homepage ----------
def grab(pattern):
    m = re.search(pattern, master, re.S)
    if not m:
        sys.exit("builder: could not find " + pattern)
    return m.group(0)

CSP = grab(r'<meta http-equiv="Content-Security-Policy".*?">')
GA = grab(r'<!-- Google tag \(gtag\.js\) -->.*?</script>\s*<script nonce="[^"]+">.*?</script>\s*<!-- Microsoft Clarity -->\s*<script nonce="[^"]+">.*?</script>')
STYLE = grab(r'<style nonce="[^"]+">.*?</style>').replace("url(media/", "url(/media/")
DARK = grab(r'<script nonce="[^"]+">\s*\(function \(\) \{.*?</script>')
# Signed-in bar on every page: shows "My rigs", "Rigger portal" and "Log out" while a jumper or rigger is signed in on this
# device. It reads only the harmless smj/smr flags; the real sign-in cookies are HttpOnly and never reach scripts.

SNONCE = re.search(r'<style nonce="([^"]+)"', master).group(1)
FIXED_NONCES = sorted(set(re.findall(r'nonce[=-]"?([0-9a-f]{8}-[0-9a-f-]{27})', master)))
assert len(FIXED_NONCES) >= 2, FIXED_NONCES
_AN = re.search(r'<script nonce="([^"]+)"', DARK).group(1)
ACCT = (f'<style nonce="{SNONCE}">#acct{{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 16px;font:14px Verdana,sans-serif;'
        f'padding:7px 12px;background-color:var(--bg2);border-bottom:1px solid var(--bt1);}}#acct span{{color:var(--tx2);}}#acct a{{font-weight:bold;}}</style>\n'
        f'<script nonce="{_AN}">document.addEventListener("DOMContentLoaded",function(){{var c=document.cookie,j=/(?:^|; )smj=1/.test(c),r=/(?:^|; )smr=1/.test(c);'
        'if(!j&&!r)return;document.querySelectorAll(".signin-link").forEach(function(e){{e.remove();}});var b=document.createElement("div");b.id="acct";'
        'var h="<span>Signed in on this device</span>";if(j)h+=\' <a href="/my/">My dashboard</a> <a href="/myrig/">My Rig</a>\';if(r)h+=\' <a href="/riggers/">Rigger portal</a>\';'
        f'h+=\' <a href="/signout/">Log out</a>\';b.innerHTML=h;var hd=document.getElementById("header");if(hd)hd.parentNode.insertBefore(b,hd.nextSibling);}});</script>\n'
        # People counter: a real browser that keeps the page open a few seconds, or scrolls, taps or types, asks for
        # /hi.gif once a day. Bots rarely run scripts and wait, and test browsers (navigator.webdriver) never ask.
        # Nothing is stored in the browser but the date; the stats job counts it from the server log (no IPs kept).
        f'<script nonce="{_AN}">(function(){{if(navigator.webdriver)return;var d=new Date(),k=d.getFullYear()+"-"+(d.getMonth()+1)+"-"+d.getDate(),s=0;'
        f'try{{if(localStorage.getItem("smhi")===k)return;}}catch(e){{}}'
        f'function go(){{if(s||document.visibilityState!=="visible")return;s=1;try{{localStorage.setItem("smhi",k);}}catch(e){{}}(new Image()).src="/hi.gif?d="+k;}}'
        f'setTimeout(go,4000);["scroll","pointerdown","keydown"].forEach(function(t){{addEventListener(t,go,{{once:true,passive:true}});}});}})();</script>\n'
        f'<script nonce="{_AN}">(function(){{function rs(){{return document.querySelectorAll("#roles details[open]");}}'
        f'function shut(k){{rs().forEach(function(d){{if(d!==k)d.open=false;}});}}'
        f'document.addEventListener("toggle",function(e){{var d=e.target;if(d.matches&&d.matches("#roles details")&&d.open)shut(d);}},true);'
        f'document.addEventListener("click",function(e){{if(!e.target.closest||!e.target.closest("#roles"))shut(null);}});'
        f'document.addEventListener("keydown",function(e){{if(e.key==="Escape")shut(null);}});'
        f'document.addEventListener("click",function(e){{var a=e.target.closest&&e.target.closest("a[href]");if(!a||a.target||!/^https?:$/.test(a.protocol))return;'
        f'if(!/(^|\\.)skymanuals\\.com$/.test(a.hostname)&&a.hostname!==location.hostname){{a.target="_blank";a.rel="noopener";}}}},true);}})();</script>'
        # Roles a signed-in person picked on /my/ (the smroles cookie) come first in the role menu row.
        f'<script nonce="{_AN}">document.addEventListener("DOMContentLoaded",function(){{var m=document.cookie.match(/(?:^|; )smroles=([^;]*)/),n=document.getElementById("roles");if(!m||!n)return;'
        f'var want=decodeURIComponent(m[1]).split("|").reverse(),ds=n.querySelectorAll("details.role");want.forEach(function(w){{for(var i=0;i<ds.length;i++){{var t=ds[i].querySelector("summary").textContent.replace("&","and");'
        f'if(t===w){{n.insertBefore(ds[i],n.firstChild);ds[i].classList.add("mine");}}}}}});}});</script>'
        # The menus are shared by every page, so the page you are on is underlined here, not in the HTML.
        f'<script nonce="{_AN}">document.addEventListener("DOMContentLoaded",function(){{var p=location.pathname.replace(/index\\.(html|php)$/,"");'
        f'var a=document.querySelectorAll("#nav a");for(var i=0;i<a.length;i++){{var h=a[i].getAttribute("href");'
        f'if(h===p||(h==="/news/"&&p.indexOf("/news/")===0))a[i].className="on";}}}});</script>')

# Site search on every page: suggestions, shorthand, typos (src/search.js and src/search.css). Shared through /_inc/,
# so a change to search uploads one small file. The header button that opens it is HSEARCH.
SEARCH_PIECE = (f'<style nonce="{SNONCE}">\n' + read("search.css") + '</style>\n'
                f'<script nonce="{_AN}">\n' + read("search.js") + '</script>')
HSEARCH = ('<button type="button" id="hsearch" aria-label="Search the site" aria-expanded="false">'
           '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">'
           '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21"/></svg><span>Search</span></button>')


def self_connect(c):
    """Every page may fetch from this site (the search list at /manuals/search.json)."""
    c = re.sub(r"connect-src\s*(?=[;\"])", "connect-src 'self'", c)  # private pages lose every analytics host
    m = re.search(r"connect-src ([^;\"]*)", c)
    if m and "'self'" not in m.group(1).split():
        c = c[:m.start(1)] + "'self' " + c[m.start(1):]
    return c


EXTRA_CSS = f"""<style nonce="{SNONCE}">
		header{{flex-direction:column;align-items:center;}}
		#nav{{display:flex;justify-content:center;flex-wrap:wrap;}}
		#nav a{{color:var(--tx1);font-family:Verdana,sans-serif;font-weight:bold;}}
		#nav a:hover,#nav a.on{{text-decoration:underline;}}
		body.sub header{{display:flex;}}
		#roles{{display:flex;justify-content:center;flex-wrap:wrap;position:relative;align-self:stretch;background-color:var(--bg2);border-top:1px solid var(--bt1);font-family:Verdana,sans-serif;}}
		#roles summary{{list-style:none;cursor:pointer;color:var(--tx1);font-weight:bold;white-space:nowrap;border-radius:8px;}}
		#roles summary::-webkit-details-marker{{display:none;}}
		#roles summary::after{{content:"\\00a0\\25BE";font-size:0.75em;color:var(--tx2);}}
		#roles summary:hover,#roles details[open] summary{{background-color:var(--bg1);}}
		#roles .rolep{{position:absolute;left:50%;top:100%;transform:translateX(-50%);z-index:2000;display:flex;flex-direction:column;background-color:var(--bg1);border:1px solid var(--bt1);border-radius:14px;box-shadow:0 8px 24px rgba(0,0,0,0.25);box-sizing:border-box;text-align:left;}}
		#roles .rolep b{{color:var(--tx2);font-weight:bold;text-transform:uppercase;letter-spacing:0.04em;}}
		#roles .rolep a{{color:var(--tx1);text-decoration:none;border-radius:8px;}}
		#roles .ext{{color:var(--tx2);font-size:0.85em;}}
		#roles .rolep a:hover{{background-color:var(--bg2);text-decoration:underline;}}
		#updates{{display:none;margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}}
		body.sub #updates{{display:block;}}
		#updates h2,.article h1,.article h2{{font-family:caveat;color:var(--tx1);font-weight:bold;}}
		#updates ul{{list-style:none;}}
		#updates li,.article{{font-family:Verdana,sans-serif;line-height:1.55;}}
		#updates .d{{color:var(--tx2);font-weight:bold;}}
		#updates .pin{{border-left:4px solid #d6336c;padding-left:10px;margin:0 0 8px -14px;}}
		#updates .pin .d{{color:#d6336c;}}
		#updates .more{{font-family:Verdana,sans-serif;font-weight:bold;margin:12px 0 4px;}}
		#updates a,.article a{{color:#004c9e;text-decoration:underline;}}
		.dark #updates a,.dark .article a{{color:#8fc1ff;}}
		.dark .leaflet-container a{{color:#0078a8 !important;}}.dark .article a.give-btn{{color:#fff;}}
		.article{{margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}}
		.article p,.article ul,.article ol{{margin-bottom:1em;}}
		.article ul,.article ol{{padding-left:1.4em;}}
		.article .meta{{color:var(--tx2);font-size:0.85em;}}
		.article .callout{{border-left:4px solid #0073e5;padding-left:1em;}}
		.article .sources{{font-size:0.85em;color:var(--tx2);}}
		.newslist li{{list-style:none;margin-bottom:1.2em;}}
		.newslist a{{font-weight:bold;}}
		.hdr-r{{display:flex;align-items:center;}}
		.support-pill{{font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#d6336c;border-radius:999px;text-decoration:none;white-space:nowrap;}}
		.support-pill:hover{{background-color:#b02457;}}
		.signin-link{{font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx1);text-decoration:underline;white-space:nowrap;display:inline-block;padding:4px 2px;}}
		#site-footer{{text-align:center;font-family:Verdana,sans-serif;color:var(--tx2);padding:0 16px 30px;}}
		#site-footer p{{margin:4px 0;}}
		#site-footer a{{color:var(--tx1);}}
		@media(max-width:600px){{#nav .nl{{display:none;}}}}
		@media(min-width:1px) and (max-width:900px){{
			#nav{{gap:1.5vw 2.5vw;padding:0 1.5vw 2.223vw;}}
			.hdr-r{{gap:2.5vw;}}
			.support-pill{{font-size:3vw;padding:1.2vw 2.8vw;}}.signin-link{{font-size:3.2vw;}}
			#site-footer{{font-size:3vw;}}
			#nav a{{font-size:3.2vw;}}
			#nav.n7 a{{font-size:2.95vw;}}
			#nav.n7 .nl{{display:none;}}
			#roles{{gap:0 0.2vw;padding:1vw 0.4vw;}}
			#roles summary{{font-size:2.8vw;padding:1.4vw 0.55vw;}}
			#roles .rolep{{width:92vw;padding:2.5vw 3vw;gap:0.5vw;}}
			#roles .rolep b{{font-size:2.6vw;padding:0 1.5vw 1vw;}}
			#roles .rolep a{{font-size:3.8vw;padding:2vw 1.5vw;}}
			#updates{{width:88.89vw;margin-bottom:5.556vw;padding:3.889vw 5.556vw;box-sizing:border-box;}}
			#updates h2{{font-size:5vw;}}
			#updates li{{font-size:2.778vw;margin-top:1.112vw;}}
			.article{{width:88.89vw;margin-top:5.556vw;margin-bottom:5.556vw;padding:4.445vw 5.556vw;box-sizing:border-box;font-size:3.6vw;}}
			.article h1{{font-size:7.223vw;margin-bottom:2.223vw;}}
			.article h2{{font-size:5.556vw;margin:4.445vw 0 1.112vw;}}
		}}
		@media(min-width:901px){{
			#nav{{gap:32px;padding:0 0 12px;}}
			.hdr-r{{gap:16px;}}
			.support-pill{{font-size:17px;padding:8px 18px;}}.signin-link{{font-size:16px;}}
			#site-footer{{font-size:14px;}}
			#nav a{{font-size:19px;}}
			#roles{{gap:0 10px;padding:6px 0;}}
			#roles summary{{font-size:15px;padding:6px 12px;}}
			#roles .rolep{{width:420px;padding:14px 16px;gap:2px;}}
			#roles .rolep b{{font-size:12px;padding:0 10px 6px;}}
			#roles .rolep a{{font-size:16px;padding:8px 10px;}}
			#updates{{width:800px;margin-bottom:50px;padding:30px 50px;box-sizing:border-box;}}
			#updates h2{{font-size:38px;}}
			#updates li{{font-size:18px;margin-top:8px;}}
			.article{{width:800px;margin-top:50px;margin-bottom:50px;padding:40px 60px;box-sizing:border-box;font-size:18px;}}
			.article h1{{font-size:52px;margin-bottom:12px;}}
			.article h2{{font-size:36px;margin:32px 0 8px;}}
		}}
		/* ---------- UI system: one button shape, visible focus, touch-sized targets, readable minimum text ---------- */
		:root{{--btn-h:40px;}}
		@media(pointer:coarse){{:root{{--btn-h:44px;}}}}
		html body :is(button,input,select,textarea){{font-family:Verdana,sans-serif;}}
		/* every action button is a pill: filled blue for the main action, outlined grey for the rest */
		html body :is(.rm-btn,.rbtn,.wbtn,.wretry,.wdemo,#w-near,#d-near,#c-near,#dz-tools button,#rl-tools button,.wqform button,#w-tools button:not(.wunits button):not(.wlink),#d-tools button:not(.wlink),#c-tools button:not(.wlink),.whours button,.c-plan button){{
			border-radius:999px;min-height:var(--btn-h);padding:6px 18px;text-align:center;text-wrap:balance;font-weight:bold;display:inline-flex;align-items:center;justify-content:center;gap:6px;line-height:1.2;box-sizing:border-box;
			cursor:pointer;text-decoration:none;transition:filter .15s,box-shadow .15s,transform .05s;}}
		html body :is(.rm-btn,.rbtn,.wbtn,.wretry,.wdemo,#w-near,#d-near,#c-near,#dz-tools button,#rl-tools button,.wqform button,#w-tools button,#d-tools button,#c-tools button,.whours button,.c-plan button,.support-pill,.tile,.give-btn,.downloadbtn,.previewbtn,.forwardbtn):hover{{filter:brightness(0.92);}}
		html body :is(.rm-btn,.rbtn,.wbtn,.wretry,.wdemo,#w-near,#d-near,#c-near,#dz-tools button,#rl-tools button,.wqform button,#w-tools button,#d-tools button,#c-tools button,.whours button,.c-plan button,.support-pill,.tile,.give-btn):active{{transform:translateY(1px);}}
		html body :is(.rm-btn,.rbtn){{background-color:#0073e5;color:#fff;border:0;font-size:16px;}}
		html body .wunits button{{min-height:var(--btn-h);padding:0 16px;font-weight:bold;}}
		html body .wunits button:first-child{{border-radius:999px 0 0 999px;}}
		html body .wunits button:last-child{{border-radius:0 999px 999px 0;}}
		html body :is(button,input[type=submit]):disabled{{opacity:0.55;cursor:not-allowed;filter:none;}}
		/* text fields share one look and one height */
		html body :is(input[type=text],input[type=email],input[type=search],input[type=tel],input[type=number],input[type=date],input[type=time],input[type=datetime-local],input[type=url],input[type=password],select):not(#search){{min-height:var(--btn-h);box-sizing:border-box;}}
		html body input:is([type=checkbox],[type=radio]){{width:20px;height:20px;accent-color:#0073e5;vertical-align:-4px;cursor:pointer;}}
		/* keyboard users always see where they are */
		html body :is(a,button,input,select,textarea,summary,[tabindex]):focus-visible{{outline:3px solid var(--lk1);outline-offset:2px;border-radius:6px;}}
		html body #search:focus-visible{{outline:none;}}
		/* small print never drops below 13px, and long text gets room to breathe */
		html body .meta,html body .article .meta,html body .article .sources{{font-size:max(13px,0.85em);}}
		html body :is(.psub,.rig-note,.filename,.rm-box p,.sb-meta,.sb-sum,.article li){{line-height:1.45;}}
		html body .sb-links a,html body .sb-links{{font-size:max(14px,0.9em);}}
		@media(prefers-reduced-motion:reduce){{*{{transition:none !important;animation:none !important;scroll-behavior:auto !important;}}}}
		/* phones: menus and header controls big enough to read and tap */
		@media(max-width:900px){{
			html body #roles .rolep{{left:3vw;right:3vw;width:auto;transform:none;padding:12px 14px;gap:2px;}}
			html body #roles .rolep b{{font-size:12px;padding:4px 8px 6px;}}
			html body #roles .rolep a{{font-size:16px;padding:10px 8px;}}
			html body .support-pill{{font-size:clamp(13px,3.4vw,17px);padding:8px 14px;}}
			html body .signin-link{{font-size:clamp(14px,3.6vw,16px);padding:8px 2px;}}
			html body #toggle{{width:max(36px,5.556vw);height:max(36px,5.556vw);}}
			html body #site-footer{{font-size:14px;line-height:1.5;}}
			html body #site-footer a{{display:inline-block;padding:6px 2px;}}
			html body .article{{font-size:max(15px,3.6vw);}}
			html body #updates li{{font-size:max(14px,2.778vw);}}
			/* phones zoom into any field under 16px when it is tapped: keep fields at 16px */
			html body :is(input,select,textarea),html body #search{{font-size:16px;}}
			html body #search{{padding:10px 14px;}}
			html body .messagetext{{font-size:max(14px,2.778vw);line-height:1.5;}}
			html body #noresults{{font-size:15px;}}
			html body .buttons{{width:auto;height:auto;min-height:36px;padding:0 18px;font-size:14px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;}}
			html body :is(.downloadbtn,.previewbtn){{width:auto;height:auto;min-height:30px;font-size:13px;padding:0 10px 0 2px;align-items:center;}}
			html body :is(.downloadsvg,.previewsvg){{margin-top:0;}}
			html body #pv-bar :is(a,button){{min-height:36px;display:inline-flex;align-items:center;}}
			html body .wqform{{max-width:100%;flex-wrap:wrap;}}
			html body .wqform input{{min-width:0;flex:1 1 140px;}}
			html body .sb-tag,html body .dz-tc{{font-size:12px;}}
			html body .article li{{margin-bottom:0.4em;}}
			/* wide tables scroll inside their box instead of pushing the page sideways */
			html body .article table{{display:block;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;}}
			html body :is(.wgridwrap,.c-wtwrap,.rg-scroll) table{{display:table;max-width:none;overflow:visible;}}
			html body .article td a{{display:inline-block;padding:4px 0;}}
			html body .psub{{font-size:max(15px,2.9vw);}}
			html body .rig-note{{font-size:max(13px,2.4vw);}}
			html body .rig-f{{font-size:max(13px,2.7vw);}}
			html body .tile{{font-size:max(14px,3.1vw);}}
			html body .sbb{{font-size:max(12px,2.5vw);white-space:normal;display:inline-block;max-width:100%;line-height:1.35;}}
			html body #downloadbox .filename{{font-size:max(14px,2.778vw);line-height:1.4;}}
			html body .filemeta{{font-size:12px;}}
			html body .card-more{{font-size:max(14px,2.7vw);}}
			html body .card-name{{font-size:max(15px,3.6vw);}}
			html body .tg{{font-size:max(12px,2.3vw);}}
			html body :is(#rig-out .rk,#rig-out .rmeta){{font-size:max(13px,2.5vw);}}
			html body #rig-out li{{font-size:max(14px,3vw);}}
			html body .rp-out{{font-size:max(14px,3.2vw);}}
			html body .rm-msg{{font-size:max(14px,2.9vw);}}
		}}
		html body .header{{gap:8px;}}
		/* buttons that read as links look like links on every page */
		html body :is(.rg-link,.rm-link,.wlink){{background:none;border:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font-family:inherit;}}
		html body .rg-link{{padding:6px 2px;min-height:28px;}}
		html body :is(.rig-note,.psub,.messagetext,.rm-box,#noresults,.nf-links) a:not([class]){{color:var(--lk1);}}
		html body .article summary{{padding:6px 0;cursor:pointer;}}
		/* Scrolling tables: the key column (altitude, item, rig, date) stays put while the data scrolls sideways,
		   and on the wind grids the time row stays put if the grid is taller than the screen. */
		html body :where(:is(.wgridwrap,.c-wtwrap,.rg-scroll) > table,.article table:not(:is(td,th,.wgridwrap,.c-wtwrap,.rg-scroll) table)) > * > tr > :is(th,td):first-child{{position:sticky;left:0;z-index:1;background-color:var(--bg1);box-shadow:inset -1px 0 0 var(--bt1);}}
		html body .wgridwrap{{max-height:72vh;overflow:auto;overscroll-behavior-x:contain;}}
		html body .wgridwrap thead th{{position:sticky;top:0;z-index:2;background-color:var(--bg1);box-shadow:inset 0 -1px 0 var(--bt1);}}
		html body .wgridwrap thead th:first-child{{left:0;z-index:3;box-shadow:inset -1px -1px 0 var(--bt1);}}
		html body .wgridwrap thead th.on{{background-color:var(--bg1);background-image:linear-gradient(rgba(0,115,229,0.12),rgba(0,115,229,0.12));}}
		html body :is(.c-wtwrap,.rg-scroll){{overscroll-behavior-x:contain;}}
		@media(max-width:600px){{
			html body #nav{{gap:0;padding:0 4px 6px;}}
			html body #nav a,html body #nav.n7 a{{font-size:clamp(13px,3.6vw,16px);padding:8px 9px;}}
			html body #roles{{gap:0;padding:4px 4px;}}
			html body #roles summary{{font-size:clamp(13px,3.5vw,15px);padding:8px 9px;}}
		}}
		@media(max-width:420px){{html body .header{{flex-wrap:wrap;justify-content:center;row-gap:6px;}}}}
		@media(max-width:440px){{html body:not(.sub) .header{{flex-wrap:wrap;justify-content:center;row-gap:6px;}}}}
		@media(min-width:901px){{html body #nav a{{padding:4px 2px;}}}}
	</style>"""


# A page only appears in the menu (and gets built) once its source exists.
HAS_START = os.path.exists(os.path.join(HERE, "pages", "start.html"))
HAS_NEWS = bool(news) or os.path.exists(os.path.join(HERE, "pages", "news.php"))
HAS_DZ = os.path.exists(os.path.join(HERE, "dropzones.json"))
NAV = [("/", "Manuals")]
if HAS_START: NAV.append(("/start/", "Start Skydiving"))
if HAS_NEWS: NAV.append(("/news/", "News"))
if HAS_DZ: NAV.append(("/dropzones/", "Dropzones"))
HAS_CUTAWAY = False
HAS_WINDS = HAS_DZ and os.path.exists(os.path.join(HERE, "pages", "winds.js"))
if HAS_WINDS: NAV.append(("/winds/", "Winds"))
HAS_SAFETY = os.path.exists(os.path.join(HERE, "pages", "safety.html"))
if HAS_SAFETY: NAV.append(("/safety/", "Safety"))
HAS_SB = os.path.exists(os.path.join(HERE, "bulletins.json"))
if HAS_SB: NAV.append(("/bulletins/", "Bulletins"))


def nav(active):
    if len(NAV) < 2:
        return ""
    items = NAV
    links = "".join(
        f'<a href="{u}">{t.replace("Start Skydiving", "Start<span class=\"nl\"> Skydiving</span>")}</a>' for u, t in items
    )
    return f'<nav id="nav"{" class=\"n7\"" if len(items) >= 7 else ""}>{links}</nav>' + roles_nav()


# Second header row: the same site, sorted by who you are. Each role opens a short list (a <details>, so it works
# without scripts; the small script in ACCT closes the others, and closes on Escape or a tap outside).
ROLES = [
    ("Jumper", [("/myrig/", "My Rig: repack dates, gear, manuals and bulletins"), ("/winds/", "Winds aloft"),
                ("/cutaway/", "Cutaway finder"), ("/dropzones/", "Find a dropzone"), ("/riggers/find/", "Find a rigger"), ("/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"),
                ("/manuals/uspa/b-canopy-piloting-proficiency-card/", "Canopy proficiency card (B license)"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("Instructor", [("/manuals/uspa/instructional-rating-manual/", "Instructional Rating Manual (IRM)"), ("/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"),
                    ("/manuals/uspa/", "Proficiency cards: AFF, Coach, Tandem and more"), ("/#cat-training", "Training manuals"),
                    ("/safety/", "Load organizing and safety"), ("/winds/", "Winds aloft"), ("/start/", "Start Skydiving: send it to your students"), ("https://www.uspa.org/OCM", "USPA Online Course Manager (OCM)"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("Examiner", [("https://www.uspa.org/OCM", "USPA Online Course Manager (OCM)"), ("/manuals/uspa/examiner-and-evaluator-manual/", "Examiner and Evaluator Manual (EEM)"), ("/manuals/uspa/instructional-rating-manual/", "Instructional Rating Manual (IRM)"), ("/manuals/uspa/proficiency-card-examiner/", "Examiner proficiency card"),
                  ("/manuals/uspa/proficiency-card-irm-evaluation/", "IRM evaluation card"), ("/manuals/uspa/", "All proficiency cards"),
                  ("/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("Rigger", [("/riggers/", "Rigger portal: customers, data cards, reminders"), ("/riggers/find/add/", "List your loft on the rigger locator"), ("/bulletins/", "Service bulletins and FAA ADs"), ("/manuals/", "Manuals by maker"),
                ("/manuals/faa/parachute-rigger-handbook/", "Parachute Rigger Handbook"), ("/manuals/faa/faa-parachute-rigger-practical-test-standards/", "Rigger Practical Test Standards"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("Pilot", [("/winds/", "Winds aloft"), ("/safety/", "Exit order and separation"), ("/winds/demo/", "Demo jump planner"),
               ("/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"), ("/dropzones/", "Dropzones"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("DZO", [("/dropzones/", "Dropzones"), ("/safety/", "Load organizing and safety"), ("/winds/demo/team/", "Demo team briefings"),
             ("/bulletins/", "Service bulletins and FAA ADs"), ("/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"), ("/riggers/", "Rigger portal for your loft"), ("/riggers/find/", "Find a rigger"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("S&TA", [("/manuals/uspa/sta-handbook/", "S&TA Handbook"), ("/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"), ("/safety/", "Load organizing and safety"),
              ("/bulletins/", "Service bulletins and FAA ADs"), ("/cutaway/", "Cutaway finder"), ("/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
    ("Demo", [("/winds/demo/", "Demo jump planner: winds at time on target"), ("/winds/demo/team/", "Team briefings: one link for the whole team"), ("/winds/", "Winds aloft"),
              ("/manuals/uspa/proficiency-card-pro/", "PRO rating proficiency card"), ("/manuals/faa/faa-ac-105-2e-sport-parachuting/", "AC 105-2E Sport Parachuting"),
              ("/manuals/uspa/skydiver-information-manual/", "Skydiver Information Manual (SIM)"), ("/manuals/uspa/governance-manual/", "USPA Governance Manual"), ("https://www.uspa.org/me", "My USPA profile (log in at USPA)")]),
]


# Typing a role ("instructor", "dzo", "rigger"...) in search shows that role's menu as one short group, so a
# broad word gives the pages that role uses most instead of whichever titles happen to contain the word.
ROLE_WORDS = {
    "Jumper": ["jumper", "jumpers", "fun jumper", "fun jumpers", "skydiver", "skydivers", "licensed jumper"],
    "Instructor": ["instructor", "instructors", "aff instructor", "aff i", "affi", "tandem instructor", "ti", "coach", "coaches", "instruction"],
    "Examiner": ["examiner", "examiners", "evaluator", "evaluators", "course director"],
    "Rigger": ["rigger", "riggers", "senior rigger", "master rigger", "rigging", "loft"],
    "Pilot": ["pilot", "pilots", "jump pilot", "jump pilots"],
    "DZO": ["dzo", "dzos", "dz owner", "dropzone owner", "drop zone owner", "dz operator", "dropzone operator", "manifest"],
    "S&TA": ["s&ta", "sta", "stas", "s ta", "safety and training advisor", "safety advisor"],
    "Demo": ["demo", "demos", "demo jump", "demo jumps", "demo jumper", "demo jumpers", "demo team", "pro rating"],
}


def _search_roles():
    import unicodedata
    def n(t):
        t = unicodedata.normalize("NFD", t.lower())
        t = re.sub(r"[\u0300-\u036f]", "", t)
        t = re.sub(r"[.'\u2019&]", "", t)
        return re.sub(r"[^a-z0-9]+", " ", t).strip()
    groups, words = [], {}
    for name, links in ROLES:
        who = {"DZO": "DZOs", "S&TA": "S&TAs", "Demo": "demo jumpers"}.get(name, name.lower() + "s")
        assert name in ROLE_WORDS, name
        for w in ROLE_WORDS[name]:
            words[n(w)] = len(groups)
        groups.append({"t": f"For {who}", "l": [[t, u] for u, t in links]})
    return {"w": words, "g": groups}


# Every role menu ends with the ideas board: people find it where they already look, without a new header link.
IDEAS_ROLE_LINK = ("/ideas/", "Vote on what we build next")
for _rn, _rl in ROLES:
    _rl.append(IDEAS_ROLE_LINK)


def roles_nav():
    out = []
    for name, links in ROLES:
        items = "".join(f'<a href="{u}" target="_blank" rel="noopener">{E(t)} <span class="ext" aria-label="opens a new tab">&#8599;</span></a>' if u.startswith("http") else f'<a href="{u}">{E(t)}</a>' for u, t in links)
        who = {"DZO": "DZOs", "S&TA": "S&TAs", "Demo": "demo jumpers"}.get(name, name.lower() + "s")
        out.append(f'<details class="role"><summary>{E(name)}</summary><div class="rolep"><b>For {E(who)}</b>{items}</div></details>')
    return '<nav id="roles" aria-label="By role">' + "".join(out) + '</nav>'


# One "Recently Updated" entry as HTML. Text may hold its own links, written [words](/path/): each change in a
# bundled entry then links to its own page. Without them, the whole text links to the entry's url, as before.
_UP_LINK = re.compile(r"\[([^\]]+)\]\((/[^)\s]*|https://[^)\s]+)\)")
def update_html(u):
    t = u["text"]
    if _UP_LINK.search(t):
        out, last = [], 0
        for m in _UP_LINK.finditer(t):
            out.append(E(t[last:m.start()]))
            out.append(f'<a href="{E(m.group(2))}">{E(m.group(1))}</a>')
            last = m.end()
        out.append(E(t[last:]))
        return "".join(out)
    return f'<a href="{E(u["url"])}">{E(t)}</a>' if u.get("url") else E(t)

def update_key(u):
    """Ties a pin made in admin to its "Recently Updated" entry (pins.php ukey), so the homepage can hide the dated copy."""
    return hashlib.sha1((u["date"] + "|" + u["text"]).encode()).hexdigest()[:12]


def updates_box(limit=6):
    if not updates:
        return ""
    rows = []
    for u in sorted(updates, key=lambda x: x["date"], reverse=True)[:limit]:
        text = update_html(u)
        rows.append(f'<li data-u="{update_key(u)}"><span class="d">{E(fmt_date(u["date"]))}:</span> {text}</li>')
    # Pinned items (set in admin, server/reminders/pins.php) come first. The server pulls the file in on every request;
    # errmsg="" keeps the box clean when nothing has been pinned yet and the file does not exist.
    return ('<section id="updates">\n<h2>Recently Updated</h2>\n<ul>\n<!--#config errmsg="" --><!--#include virtual="/_inc/pinned.html" -->\n' + "\n".join(rows) + "\n</ul>\n"
            # A pin made from one of these entries carries its key (data-k): drop the dated copy so it shows once.
            '<script nonce="%s">document.querySelectorAll("#updates li.pin[data-k]").forEach(function(p){var d=document.querySelector(\'#updates li[data-u="\'+p.getAttribute("data-k")+\'"]\');if(d)d.remove();});</script>\n'
            % re.search(r'<script nonce="([^"]+)"', master).group(1) +
            '<p class="more"><a href="/ideas/"><b>Vote on what we build next</b></a> &middot; <a href="/updates/">See all updates</a> &middot; <a href="/suggest/">Send us a suggestion</a></p>\n</section>')


FOOTER = ('<footer id="site-footer"><p>SkyManuals.com is free, forever. Built and kept current by an active skydiving instructor.</p>'
          '<p><a href="/support/">&#9829; Support the site</a> &middot; <a href="/riggers/">For riggers</a> &middot; <a href="/privacy/" target="_blank" rel="noopener">Privacy</a> &middot; <a href="/suggest/?topic=help">Get help</a> &middot; <a href="/updates/">What\'s new</a> &middot; <a href="/ideas/">Vote on ideas</a> &middot; <a href="/suggest/">Send a suggestion</a></p></footer>')


SHARED[:] = [("base", STYLE), ("acct", ACCT), ("search", SEARCH_PIECE), ("css", EXTRA_CSS), ("nav", nav("")), ("foot", FOOTER)]
for _n, _piece in SHARED:
    write("_inc/%s.html" % _n, ext_links(_piece))


# Private pages (sign-in, rigs, customers, team edit links) never load Google Analytics or Clarity: those scripts
# report the full address, which can hold an edit key or a sign-in code, and Clarity would record personal details.
def no_analytics_csp(c):
    """Without analytics a page has no reason to allow Google's or Microsoft's script hosts."""
    out = re.sub(r" https://[^ ;']*(googletagmanager|clarity|google-analytics|analytics\.google|c\.bing)\.[^ ;']*", "", c)
    assert "googletagmanager" not in out and "clarity" not in out, out
    return out


NO_ANALYTICS = {"/myrig/", "/my/", "/riggers/", "/riggers/you/", "/signout/", "/winds/demo/team/", "/suggest/", "/riggers/find/add/"}


def page(path, title, description, body, og_type="website", csp=None, scripts="", main_class="article", robots=""):
    url = SITE + path
    if len(description) > 158:
        description = description[:155].rsplit(" ", 1)[0].rstrip(",;:.") + "..."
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

{self_connect(no_analytics_csp(csp or CSP) if path in NO_ANALYTICS else (csp or CSP))}

{"" if path in NO_ANALYTICS else GA}

{STYLE}
{EXTRA_CSS}

{DARK.replace('media/moon.svg', '/media/moon.svg').replace('media/sun.svg', '/media/sun.svg')}
{ACCT}
{SEARCH_PIECE}
</head>

<body class="sub">

<header id="header">
<div class="header">
<a href="/"><b class="title" draggable="false">SkyManuals.com</b></a>
<div class="hdr-r">{HSEARCH}<a href="/my/#signin" class="signin-link">Sign in</a><a href="/support/" class="support-pill">&#9829; Support</a><button id="toggle" aria-label="Switch between light and dark mode"><img src="/media/sun.svg" alt=""></button></div>
</div>
{nav("")}
</header>

<main class="{main_class}">
{body}
</main>
{FOOTER}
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
		@media(max-width:600px){{#nav .nl{{display:none;}}}}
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
		.filemeta a{{color:inherit;pointer-events:auto;text-decoration:underline;}}
		.filemeta a:hover{{opacity:1;color:#2f53bd;}}
	</style>"""


def add_library_meta(h):
    lib = jload(read("library.json"))["files"]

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


# ---------- homepage manual library (src/manuals.json) ----------
DL_BTN = '<button class="downloadbtn"><div class="downloadsvg"></div><div class="downloadtext" draggable="false"><b>Download</b></div></button></a>'
FW_BTN = '<button class="forwardbtn"><div class="forwardsvg"></div><div class="downloadtext" draggable="false"><b>Forward</b></div></button></a>'
LIBD = jload(read("manuals.json"))
MAKERS = LIBD["makers"]
# The manufacturer lists jumpers and riggers pick from live in server/reminders/lib.php (RG_MAKERS); the
# homepage tool reads the same lists, so all three always match. Models under each maker: src/gear_models.json.
_libphp = open(os.path.join(HERE, "..", "server", "reminders", "lib.php"), encoding="utf-8").read()
_rgm = re.search(r"const RG_MAKERS = \[(.*?)\n\];", _libphp, re.S).group(1)
RG_MAKERS = {m.group(1): re.findall(r"'([^']+)'", m.group(2)) for m in re.finditer(r"'(\w+)' => \[(.*?)\]", _rgm, re.S)}
RG_OTHER = re.search(r"const RG_OTHER = '([^']+)';", _libphp).group(1)
assert set(RG_MAKERS) == {"reserve", "main", "container", "aad"}, RG_MAKERS.keys()
GEAR_MODELS = {k: v for k, v in jload(read("gear_models.json")).items() if not k.startswith("_")}
for _p, _mm in GEAR_MODELS.items():
    _known = set(RG_MAKERS[_p]) | {MAKERS[c["maker"]]["name"] for c in LIBD["my_rig"][_p]}
    assert set(_mm) <= _known, f"gear_models.json {_p}: unknown makers {set(_mm) - _known}"
# A group's "items" show on the homepage card; its "more" (installation sheets, trim charts, retrofits and the like)
# only on the maker's page, their own document pages and in search.
def g_items(g):
    return g["items"] + g.get("more", [])


for _s in LIBD["sections"] + [{"id": "most", "groups": [{"items": LIBD["most_used"]}]}]:
    for _g in _s["groups"]:
        for _i in g_items(_g):
            assert (_i["kind"] == "download") == _i["href"].startswith("download/"), ("manuals.json: kind does not match href", _i)
            assert _i["kind"] in ("download", "forward"), _i
SBD = jload(read("bulletins.json")) if os.path.exists(os.path.join(HERE, "bulletins.json")) else {"makers": []}
SB_BY_NAME = {m["name"]: m for m in SBD["makers"]}
slugify = lambda n: re.sub(r"[^a-z0-9]+", "-", n.lower()).strip("-")
YEAR_AGO = (datetime.date.today() - datetime.timedelta(days=365)).isoformat()


def maker_bulletins(slug):
    """All bulletins for a maker slug, newest first, with the bulletins.json maker they came from."""
    out = []
    for n in MAKERS.get(slug, {}).get("bulletins", []):
        m = SB_BY_NAME.get(n)
        if m:
            out += [(b, m) for b in m.get("bulletins", [])]
    return sorted(out, key=lambda x: x[0].get("date") or "0000", reverse=True)


def sb_badge(slug):
    mk = MAKERS.get(slug)
    if not mk:
        return ""
    bl = maker_bulletins(slug)
    if not bl:
        if mk["full"] in SBD.get("no_bulletins", []) or mk["name"] in SBD.get("no_bulletins", []):
            return '<span class="sbb none">No service bulletins published</span>'
        return ""
    anchor = slugify(MAKERS[slug]["bulletins"][0])
    hot = any((b.get("type") or "").lower().startswith("mand") and (b.get("date") or "") >= YEAR_AGO and not b.get("superseded") for b, _ in bl)
    newest = bl[0][0].get("date_display") or bl[0][0].get("date") or ""
    label = f'&#9888; {len(bl)} service bulletin{"s" if len(bl) != 1 else ""}'
    label += " &middot; mandatory one this year" if hot else (f" &middot; newest {html.escape(newest)}" if newest else "")
    return f'<a class="sbb{" hot" if hot else ""}" href="/bulletins/#{anchor}">{label}</a>'


def lib_row(it, maker=""):
    h, lab = html.escape(it["href"]), html.escape(it["label"])
    if it["kind"] == "download":
        a = f'<a href="{h}" download="">{DL_BTN}'
    elif it["href"].startswith("http"):
        a = f'<a rel="me noopener" target="_blank" href="{h}">{FW_BTN}'
    else:
        a = f'<a href="{h}">{FW_BTN}'
    dm = f' data-m="{html.escape(maker)}"' if maker else ""
    return f'<div class="row box-content"{dm}>\n{a}\n<div class="filename" draggable="false">{lab}</div>\n</div>\n'


def lib_card(g):
    slug = g.get("maker")
    mk = MAKERS.get(slug) if slug else None
    name = g.get("name", "")
    head = ""
    if name:
        badge = sb_badge(slug) if slug else ""
        head = f'<div class="card-h"><span class="card-name">{html.escape(name)}</span>{badge}</div>'
    rows = '<hr class="box-content" draggable="false">\n'.join(lib_row(it, " ".join(filter(None, [name, mk and mk["full"]]))) for it in g["items"])
    more = f'<a class="card-more" href="/manuals/{slug}/">All {html.escape(mk["name"])} manuals and bulletins &rarr;</a>' if mk else ""
    return f'<div class="card box-content">\n{head}\n{rows}{more}</div>\n'


# The clickable rig drawing: each part jumps to its category.
RIG_SVG = """<svg class="rigsvg" viewBox="0 0 380 270" role="img" aria-labelledby="rigsvg-t">
<title id="rigsvg-t">A skydiving rig: tap a part to jump to its manuals</title>
<a href="#cat-canopies" class="hot" aria-label="Main and reserve canopies"><path class="rs-can" d="M40 92 Q190 -14 340 92 L340 100 Q190 34 40 100 Z"/>
<path class="rs-cell" d="M77 70 L80 77 M115 53 L117 61 M152 44 L153 52 M190 41 L190 49 M228 44 L227 52 M265 53 L263 61 M303 70 L300 77"/>
<path class="rs-line" d="M60 98 L172 160 M110 76 L176 160 M160 64 L182 160 M220 64 L198 160 M270 76 L204 160 M320 98 L208 160"/>
<text x="190" y="24" class="rs-lab">Main &amp; reserve canopies</text></a>
<a href="#cat-rigs" class="hot" aria-label="Containers and harness"><rect class="rs-con" x="148" y="158" width="84" height="98" rx="16"/>
<path class="rs-strap" d="M156 166 L140 246 M224 166 L240 246 M148 214 L232 214"/>
<line class="rs-lead" x1="234" y1="236" x2="276" y2="236"/><text x="280" y="232" class="rs-lab rs-l">Containers</text><text x="280" y="250" class="rs-lab rs-l rs-sm">&amp; harness</text></a>
<a href="#cat-aads" class="hot" aria-label="AADs"><rect class="rs-aad" x="170" y="172" width="40" height="22" rx="5"/><circle class="rs-dot" cx="182" cy="183" r="4"/>
<line class="rs-lead" x1="210" y1="183" x2="276" y2="183"/><text x="280" y="188" class="rs-lab rs-l">AAD</text></a>
<a href="#cat-altimeters" class="hot" aria-label="Altimeters"><rect class="rs-band" x="62" y="196" width="48" height="12" rx="6"/><circle class="rs-alti" cx="86" cy="202" r="21"/>
<path class="rs-needle" d="M86 202 L98 191"/><circle class="rs-dot" cx="86" cy="202" r="3"/>
<text x="86" y="248" class="rs-lab">Altimeters</text></a>
</svg>"""

RIG_TILES = [("#cat-most", "Most used"), ("#cat-uspa", "USPA"), ("#cat-tandem", "Tandem"), ("#cat-rigging", "Rigging &amp; FAA"), ("#cat-training", "Training"), ("#myrig", "&#9733; My Rig")]


def rigpick_html():
    tiles = "".join(f'<a class="tile" href="{h}">{t}</a>' for h, t in RIG_TILES)
    return (f'<section id="rigpick" class="panel"><h2 class="ptitle">Find your manual</h2>'
            f'<p class="psub">Tap a part of the rig, or a topic below.</p>{RIG_SVG}<div class="tiles">{tiles}</div></section>')


def myrig_html():
    docs_label = {i["href"]: i["label"] for s in LIBD["sections"] for g in s["groups"] for i in g_items(g)}
    parts = [("container", "Container"), ("main", "Main canopy"), ("reserve", "Reserve canopy"), ("aad", "AAD"), ("altimeter", "Altimeter")]
    data = {"opts": {}, "sb": {}, "makers": {}}
    selects = []
    lists = []
    for p, lab in parts:
        opts = []
        data["opts"][p] = []
        # Same choices as My Rig and the rigger's data card: the library's gear (it brings manuals and bulletins),
        # every other listed maker ("mk:Name"), A to Z, then Other with a typed name. A model box sits under each.
        dls = {}
        for i, mk in enumerate(GEAR_MODELS.get(p, {})):
            dls[mk] = f"hmm-{p}-{i}"
            lists.append(f'<datalist id="hmm-{p}-{i}">' + "".join(f'<option value="{html.escape(m)}">' for m in GEAR_MODELS[p][mk]) + "</datalist>")
        have = set()
        for c in LIBD["my_rig"][p]:
            oid = slugify(c["label"])
            mkname = MAKERS[c["maker"]]["name"]; have.add(mkname.lower())
            data["opts"][p].append({"id": oid, "label": c["label"], "maker": c["maker"], "kw": c["kw"], "nx": c.get("nx", []),
                                    "docs": [[docs_label[h], h] for h in c["docs"]]})
            opts.append((c["label"], oid, dls.get(mkname, "")))
        for mk in RG_MAKERS.get(p, []):
            if mk.lower() not in have:
                opts.append((mk, "mk:" + mk, dls.get(mk, "")))
        opts.sort(key=lambda o: o[0].lower())
        if p in RG_MAKERS:
            opts.append((RG_OTHER, "other", ""))
        oh = "".join(f'<option value="{html.escape(v)}"' + (f' data-dl="{dl}"' if dl else "") + f'>{html.escape(t)}</option>' for t, v, dl in opts)
        extra = ""
        if p in RG_MAKERS:
            extra = (f'<input type="text" class="rig-other" id="rig-other-{p}" maxlength="60" placeholder="Maker and model" aria-label="{lab}: maker and model">'
                     f'<input type="text" class="rig-model" id="rig-model-{p}" maxlength="60" autocomplete="off" placeholder="Model (pick or type)" aria-label="{lab} model">')
        selects.append(f'<label class="rig-f"><span>{lab}</span><select data-part="{p}"><option value="">Choose&hellip;</option>{oh}</select>{extra}</label>')
    selects.append("".join(lists))
    used = {c["maker"] for p in LIBD["my_rig"].values() for c in p}
    for slug in sorted(used):
        mk = MAKERS[slug]
        data["makers"][slug] = {"name": mk["name"], "sb": slugify(mk["bulletins"][0]) if mk.get("bulletins") else "",
                                "none": mk["full"] in SBD.get("no_bulletins", []) or mk["name"] in SBD.get("no_bulletins", [])}
        data["sb"][slug] = [{"id": b.get("id", ""), "t": b["title"], "d": b.get("date") or "", "dd": b.get("date_display") or b.get("date") or "Undated",
                             "a": b.get("applies_to", ""), "ty": (b.get("type") or "").lower()[:4], "x": bool(b.get("superseded")),
                             "u": ("/viewer/?file=" + urllib.parse.quote("/download/" + b["file"], safe="/")) if b.get("file") else b.get("official", "")}
                            for b, _ in maker_bulletins(slug)]
    blob = json.dumps(data, separators=(",", ":"), ensure_ascii=False).replace("<", "\\u003c")   # also lands in .php pages: no "<?" or "</" from data
    return f"""<section id="myrig" class="panel">
<h2 class="ptitle">&#9733; My Rig</h2>
<p class="psub">Pick your gear once. We remember it on this device and show your manuals, every service bulletin that mentions your gear, and when your reserve repack is due.</p>
<div id="rig-me" class="rig-me"></div>
<p class="rig-note rig-open">Already getting repack reminders, or does your rigger keep your records here? <a href="/myrig/#signin">Open My Rig</a></p>
<div class="rig-grid">{"".join(selects)}
<label class="rig-f"><span>Last reserve repack</span><input type="date" id="rp-date"></label></div>
<div id="rp-out" class="rp-out"></div>
<p class="rig-note rp-tip">Repacked early or rode your reserve? Just change the date: the 180 days start over.</p>
<form id="rm-form" class="rm-box" novalidate>
<h3>&#9993; Email me before it's due</h3>
<p class="rig-note">We'll email you 30 days, 7 days and 1 day before your repack is due. You confirm by email first, and every email has a one-click unsubscribe. Have more than one rig? Sign up each one with the same email and give it a name. <a href="/privacy/" target="_blank" rel="noopener">Privacy</a></p>
<div class="rm-fields"><label class="rig-f"><span>Rig name</span><input type="text" id="rm-label" maxlength="40" placeholder="Sport rig"></label>
<label class="rig-f"><span>First name</span><input type="text" id="rm-name" maxlength="60" autocomplete="given-name" required></label>
<label class="rig-f"><span>Email</span><input type="email" id="rm-email" maxlength="120" autocomplete="email" required></label>
<label class="rm-hp" aria-hidden="true">Website <input type="text" id="rm-web" tabindex="-1" autocomplete="off"></label>
<button type="submit" class="rbtn" id="rm-go">Send me reminders</button></div>
<p id="rm-msg" class="rm-msg" role="status"></p>
</form>
<div id="rig-out"></div>
<div class="rig-actions"><button type="button" id="rig-ics" class="rbtn">&#128197; Add repack reminder to my calendar</button><button type="button" id="rig-share" class="rbtn">&#128279; Copy link to my rig</button><button type="button" id="rig-clear" class="rbtn ghost">Clear</button></div>
<p class="rig-note">Reserve repack: in the US a reserve must have been packed by a certificated rigger within the last 180 days (FAA 14 CFR 105.43). Other countries set their own limits, and an AAD has its own service schedule in its manual.</p>
<script type="application/json" id="rigdata">{blob}</script>
</section>"""


def library_html():
    secs = [{"id": "most", "title": "Most used", "heading": "Most Used", "groups": [{"name": "", "items": LIBD["most_used"]}]}] + LIBD["sections"]
    bar = "".join(f'<a href="#cat-{x["id"]}">{html.escape(x["title"])}</a>' for x in secs)
    out = [f'<nav id="catbar" aria-label="Manual categories">{bar}<a href="#myrig">&#9733; My Rig</a></nav>', '<section id="downloadbox">',
           '<div id="noresults">No manuals match that search. Check the spelling, try the maker\'s name, or <a href="/suggest/?topic=manual&amp;from=/">tell us which one is missing</a> and we\'ll add it.</div>']
    for x in secs:
        n = sum(len(g["items"]) for g in x["groups"])
        out.append(f'<div class="box expanded" id="cat-{x["id"]}">\n<div class="category box-header">{html.escape(x["heading"])} <span class="cnt">({n})</span></div>')
        out.append("".join(lib_card(g) for g in x["groups"]))
        out.append("</div>")
    out.append("</section>")
    out.append('<a id="totop" href="#header" aria-label="Back to top">&uarr; Top</a>')
    return "\n".join(out)


LIBRARY_CSS = f"""<style nonce="{SNONCE}">
		h1.title{{font-weight:bold;}}
		.h1-sub{{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;}}
		#catbar{{position:sticky;top:0;z-index:20;display:none;gap:8px;overflow-x:auto;scrollbar-width:none;background-color:var(--bg2);padding:8px 10px;margin-left:auto;margin-right:auto;box-sizing:border-box;}}
		#catbar.show{{display:flex;}}
		#catbar::-webkit-scrollbar{{display:none;}}
		#catbar a{{flex:none;font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx1);background-color:var(--bg1);border:2px solid var(--bt1);border-radius:999px;padding:5px 12px;white-space:nowrap;}}
		#catbar a:hover,#catbar a.on{{background-color:#0073e5;border-color:#0073e5;color:#fff;}}
		#downloadbox .box,#myrig,#rigpick{{scroll-margin-top:64px;}}
		.category .cnt{{font-weight:normal;opacity:0.7;}}
		#downloadbox .category{{color:var(--tx1);}}
		.box.expanded .card{{display:block;}}
		.card{{background-color:var(--bg2);border:2px solid var(--bt1);border-radius:16px;}}
		.card .row{{padding-left:0;}}
		.card hr{{width:100%;}}
		.card-h{{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 10px;border-bottom:2px solid var(--bt1);}}
		.card-name{{font-family:merienda;font-weight:bold;color:var(--tx1);}}
		.sbb{{font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#0073e5;border-radius:999px;white-space:nowrap;}}
		.sbb.hot{{background-color:#d93025;}}
		.sbb.none{{background-color:transparent;color:var(--tx2);border:1px solid var(--bt1);font-weight:normal;}}
		a.sbb:hover{{filter:brightness(1.15);}}
		.card-more{{display:block;font-family:Verdana,sans-serif;color:#004c9e;text-decoration:underline;}}
		.dark .card-more{{color:#8fc1ff;}}
		#cat-most{{border-bottom:3px solid var(--bt1);}}
		#totop{{position:fixed;right:16px;bottom:18px;z-index:30;display:none;font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#0073e5;border-radius:999px;padding:10px 16px;box-shadow:0 2px 8px rgba(0,0,0,.3);}}
		#totop.show{{display:block;}}
		.panel{{display:none;box-sizing:border-box;margin-left:auto;margin-right:auto;border-radius:20px;background-color:var(--bg1);color:var(--tx3);}}
		.panel.on{{display:block;}}
		.ptitle{{font-family:caveat;color:var(--tx1);text-align:center;}}
		.psub{{font-family:merienda;text-align:center;}}
		.rigsvg{{display:block;width:100%;max-width:520px;height:auto;margin:0 auto;}}
		.rigsvg .hot{{cursor:pointer;}}
		.rs-can{{fill:#0073e5;}}
		.rs-cell{{stroke:#fff;stroke-width:2;opacity:0.6;fill:none;}}
		.rs-line{{stroke:var(--tx2);stroke-width:1.2;fill:none;}}
		.rs-con{{fill:#5f6b7a;}}
		.rs-strap{{stroke:#2b2f36;stroke-width:7;stroke-linecap:round;fill:none;}}
		.rs-aad{{fill:#1f7a52;}}
		.rs-dot{{fill:#fff;}}
		.rs-band{{fill:#2b2f36;}}
		.rs-alti{{fill:#fff;stroke:#d93025;stroke-width:5;}}
		.rs-needle{{stroke:#2b2f36;stroke-width:3;stroke-linecap:round;}}
		.rs-lead{{stroke:var(--tx2);stroke-width:1.5;stroke-dasharray:3 3;}}
		.rs-lab{{font-family:Verdana,sans-serif;font-weight:bold;font-size:15px;fill:var(--tx1);text-anchor:middle;}}
		.rs-l{{text-anchor:start;}}
		.rs-sm{{font-size:13px;font-weight:normal;}}
		.rigsvg .hot:hover .rs-can,.rigsvg .hot:hover .rs-con,.rigsvg .hot:hover .rs-aad,.rigsvg .hot:hover .rs-alti{{filter:brightness(1.2);}}
		.rigsvg .hot:hover .rs-lab,.rigsvg .hot:focus .rs-lab{{fill:#0073e5;text-decoration:underline;}}
		.tiles{{display:flex;flex-wrap:wrap;justify-content:center;}}
		.tile{{font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx1);background-color:var(--bg2);border:2px solid var(--bt1);border-radius:999px;white-space:nowrap;}}
		.tile:hover{{background-color:#0073e5;border-color:#0073e5;color:#fff;}}
		.rig-grid{{display:grid;}}
		.rig-f{{display:flex;flex-direction:column;font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx2);}}
		.rig-f select,.rig-f input{{width:100%;box-sizing:border-box;min-width:0;font-family:merienda;color:var(--tx1);background-color:var(--bg2);border:2px solid var(--bt1);border-radius:10px;outline:none;}}
		.rig-f select:focus,.rig-f input:focus{{border-color:#0073e5;}}
		.rig-f .rig-other,.rig-f .rig-model{{margin-top:4px;}}.rig-f .rig-other{{display:none;}}.rig-f .rig-other.on{{display:block;}}.rig-f .rig-model.off{{display:none;}}
		.rp-out{{display:none;font-family:Verdana,sans-serif;border-radius:14px;color:#fff;background-color:#1f7a52;text-align:center;}}
		.rp-out.show{{display:block;}}
		.rig-me{{display:none;font-family:Verdana,sans-serif;border:2px solid var(--bt1);border-radius:14px;padding:10px 16px;margin:14px 0;}}.rig-me.show{{display:block;}}
		.rig-me h3{{margin:4px 0 8px;font-size:17px;}}.rig-me ul{{list-style:none;padding:0;margin:0;}}.rig-me li{{padding:8px 0;border-top:1px solid var(--bt1);font-size:15px;}}
		.rig-me li.on b{{color:var(--lk1);}}.me-g,.me-k{{color:var(--tx2);font-size:13px;}}.me-due{{font-size:12px;font-weight:bold;color:#fff;background:#1f7a52;border-radius:999px;padding:1px 8px;}}.me-due.over{{background:#d93025;}}
		.rig-me .rbtn{{margin-top:6px;font-size:13px;padding:4px 12px;}}
		.rp-out.warn{{background-color:#a15c00;}}
		.rp-out.over{{background-color:#d93025;}}
		.rp-out b{{display:block;}}
		#rig-out h3{{font-family:Verdana,sans-serif;color:var(--tx1);}}
		#rig-out ul{{list-style:none;}}
		#rig-out li{{font-family:merienda;border-top:1px solid var(--bt1);}}
		#rig-out li a{{color:#004c9e;text-decoration:underline;}}
		.dark #rig-out li a{{color:#8fc1ff;}}
		#rig-out .rk{{font-family:Verdana,sans-serif;font-weight:bold;color:var(--tx2);}}
		#rig-out .rmeta{{display:block;font-family:Verdana,sans-serif;color:var(--tx2);}}
		.tg{{font-family:Verdana,sans-serif;font-weight:bold;border-radius:999px;color:#fff;background-color:#5f6b7a;white-space:nowrap;}}
		.tg.mand{{background-color:#d93025;}}.tg.adv{{background-color:#0073e5;}}.tg.new{{background-color:#a15c00;}}.tg.old{{background-color:#5f6368;}}
		li.sup .rt{{text-decoration:line-through;color:var(--tx2);}}
		.rig-actions{{display:flex;flex-wrap:wrap;justify-content:center;}}
		.rbtn{{font-family:Verdana,sans-serif;font-weight:bold;color:#fff;background-color:#0073e5;border-radius:999px;cursor:pointer;}}
		.rbtn:hover{{background-color:#2f53bd;}}
		.rbtn.ghost{{background-color:var(--bt1);color:var(--tx1);}}
		.rbtn.hide,.rig-open.hide{{display:none;}}
		.rm-box{{display:none;border:2px dashed var(--bt1);border-radius:14px;}}
		.rm-box.show{{display:block;}}
		.rm-box h3{{font-family:Verdana,sans-serif;color:var(--tx1);}}
		.rm-fields{{display:grid;align-items:end;}}
		.rm-hp{{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}}
		.rm-msg{{font-family:Verdana,sans-serif;font-weight:bold;}}
		.rm-msg.ok{{color:var(--ok);}}.rm-msg.err{{color:#d93025;}}
		#rig-out li.more{{display:none;}}
		#rig-out.all li.more{{display:list-item;}}
		#rig-out .rmore{{display:block;margin:8px auto 0;}}
		.rig-note{{font-family:Verdana,sans-serif;color:var(--tx2);}}
		.rig-open{{margin-bottom:22px;}}
		@media(max-width:900px){{
			#catbar{{width:100%;}}
			#catbar a{{font-size:3.4vw;}}
			#downloadbox .category{{font-size:4.6vw;padding-top:4vw;}}
			#downloadbox #cat-most .category{{padding-top:0;}}
			.card{{margin:2.5vw 3.3vw 0;padding:1.5vw 3vw 2vw;}}
			.card-h{{padding:1vw 0 1.5vw;margin-bottom:0.5vw;}}
			.card-name{{font-size:3.6vw;}}
			.sbb{{font-size:2.5vw;padding:0.6vw 2.2vw;}}
			.card-more{{font-size:2.7vw;padding-top:1.5vw;}}
			.panel{{width:88.89vw;margin-top:5.556vw;margin-bottom:5.556vw;padding:3.8889vw 4.4vw;}}
			.ptitle{{font-size:7vw;}}
			.psub{{font-size:2.9vw;margin-bottom:2vw;}}
			.tiles{{gap:1.8vw;margin-top:2vw;}}
			.tile{{font-size:3.1vw;padding:1.2vw 3vw;}}
			.rig-grid{{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:2.2vw;}}
			.rig-f{{font-size:2.7vw;gap:0.8vw;}}
			.rig-f select,.rig-f input{{font-size:3.2vw;padding:1.4vw 1.6vw;min-height:9vw;}}
			.rp-out{{font-size:3.2vw;padding:2.5vw;margin-top:3vw;}}
			.rp-out b{{font-size:4.4vw;}}
			#rig-out h3{{font-size:3.6vw;margin-top:3.5vw;}}
			#rig-out li{{font-size:3vw;padding:1.6vw 0;}}
			#rig-out .rk,#rig-out .rmeta{{font-size:2.5vw;}}
			.tg{{font-size:2.3vw;padding:0.3vw 1.6vw;margin-left:1vw;}}
			.rig-actions{{gap:2vw;margin-top:3.5vw;}}
			.rbtn{{font-size:3vw;padding:2vw 3.4vw;}}
			.rig-note{{font-size:2.4vw;margin-top:3vw;}}
			.rm-box{{padding:3vw;margin-top:3.5vw;}}.rm-box h3{{font-size:3.6vw;}}.rm-fields{{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:2.2vw;margin-top:2vw;}}.rm-fields label:nth-of-type(3){{grid-column:1/-1;}}.rm-fields .rbtn{{grid-column:1/-1;}}.rm-msg{{font-size:2.9vw;margin-top:2vw;}}
		}}
		@media(min-width:901px){{
			#catbar{{width:800px;flex-wrap:wrap;justify-content:center;border-radius:0 0 14px 14px;gap:6px;}}
			#catbar a{{font-size:15px;padding:5px 11px;}}
			#downloadbox .category{{font-size:30px;padding-top:28px;}}
			#downloadbox #cat-most .category{{padding-top:0;}}
			.card{{margin:16px 30px 0;padding:8px 22px 14px;}}
			.card-h{{padding:6px 0 8px;margin-bottom:4px;}}
			.card-name{{font-size:24px;}}
			.sbb{{font-size:13px;padding:4px 12px;}}
			.card-more{{font-size:15px;padding-top:8px;}}
			.panel{{width:800px;margin-top:50px;margin-bottom:50px;padding:30px 50px;}}
			.ptitle{{font-size:48px;}}
			.psub{{font-size:19px;margin-bottom:14px;}}
			.tiles{{gap:10px;margin-top:14px;}}
			.tile{{font-size:17px;padding:7px 16px;}}
			.rig-grid{{grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;}}
			.rig-f{{font-size:14px;gap:5px;}}
			.rig-f select,.rig-f input{{font-size:16px;padding:8px 10px;}}
			.rp-out{{font-size:17px;padding:14px;margin-top:20px;}}
			.rp-out b{{font-size:26px;}}
			#rig-out h3{{font-size:20px;margin-top:22px;}}
			#rig-out li{{font-size:17px;padding:9px 0;}}
			#rig-out .rk,#rig-out .rmeta{{font-size:13px;}}
			.tg{{font-size:12px;padding:2px 9px;margin-left:8px;}}
			.rig-actions{{gap:12px;margin-top:22px;}}
			.rbtn{{font-size:15px;padding:10px 18px;}}
			.rig-note{{font-size:13px;margin-top:18px;}}
			.rm-box{{padding:16px 20px;margin-top:20px;}}.rm-box h3{{font-size:20px;}}.rm-box .rig-note{{margin-top:6px;}}.rm-fields{{grid-template-columns:1fr 1fr 1.4fr;gap:12px;margin-top:12px;}}.rm-fields .rbtn{{grid-column:1/-1;justify-self:center;}}.rm-msg{{font-size:15px;margin-top:10px;}}
		}}
	</style>"""

# ---------- homepage ----------
home = master.replace("<!-- NAV -->", nav("")).replace("<!-- UPDATES -->", updates_box())
assert home.count("<!-- LIBRARY -->") == 1
home = home.replace("<!-- LIBRARY -->", library_html())
_si = '<input type="search" id="search"'
assert home.count(_si) == 1
_cs = "connect-src https://*.clarity.ms"
assert home.count(_cs) == 1
home = home.replace(_cs, "connect-src 'self' https://*.clarity.ms", 1)
# The search box is at the top of the page. While a search is on, the panels between it and the library
# (welcome text, Recently Updated, My Rig, Find your manual) step aside, so the results sit right under the box.
_bt = '<div id="buttons">'
assert home.count(_bt) == 1
home = home.replace(_bt, myrig_html() + "\n" + rigpick_html() + "\n" + _bt, 1)
NONCE_HOME = re.search(r"script-src 'nonce-([^']+)'", CSP).group(1)
_tg = '<button id="toggle" aria-label="Switch between light and dark mode"><img src="media/sun.svg" alt=""></button>'
assert home.count(_tg) == 1 and home.count("</body>") == 1
home = home.replace(_tg, '<div class="hdr-r">' + HSEARCH + '<a href="/my/#signin" class="signin-link">Sign in</a><a href="/support/" class="support-pill">&#9829; Support</a>' + _tg + '</div>')
home = home.replace("</body>", FOOTER + "\n</body>")
# Remember the reader's place (scroll, collapsed sections, search) when they open a preview,
# and put it back when they come back, even if the browser reloads the page.
KEEP_PLACE = """<script nonce="%s">
(function(){
  var K="sm-place", boxes=document.querySelectorAll(".box"), search=document.getElementById("search");
  document.addEventListener("click",function(e){
    var a=e.target.closest&&e.target.closest('a[href^="/viewer/"]'); if(!a) return;
    var closed=[]; for(var i=0;i<boxes.length;i++){ if(!boxes[i].classList.contains("expanded")) closed.push(i); }
    try{ sessionStorage.setItem(K, JSON.stringify({y:window.scrollY, closed:closed, q:search?search.value:""})); }catch(err){}
  }, true);
  window.addEventListener("pageshow",function(e){ if(e.persisted){ try{ sessionStorage.removeItem(K); }catch(err){} } });
  var nav=performance.getEntriesByType&&performance.getEntriesByType("navigation")[0];
  var raw=null; try{ raw=sessionStorage.getItem(K); sessionStorage.removeItem(K); }catch(err){}
  if(!raw||!nav||nav.type!=="back_forward") return;
  var st=JSON.parse(raw);
  for(var i=0;i<boxes.length;i++){ boxes[i].classList.toggle("expanded", st.closed.indexOf(i)<0); }
  if(search&&st.q){ search.value=st.q; search.dispatchEvent(new Event("input")); }
  if("scrollRestoration" in history) history.scrollRestoration="manual";
  window.scrollTo(0, st.y); requestAnimationFrame(function(){ window.scrollTo(0, st.y); });
})();
</script>""" % NONCE_HOME
home = home.replace(FOOTER + "\n</body>", FOOTER + "\n" + KEEP_PLACE + "\n" + '<script nonce="%s">\n' % NONCE_HOME + read("pages/myrig.js") + "\n</script>\n</body>")
home = add_preview_buttons(add_library_meta(home)).replace("</style>", "</style>\n" + LIB_CSS, 1)
home = home.replace("</style>", "</style>\n" + PREVIEW_CSS, 1)
home = home.replace("</style>", "</style>\n" + EXTRA_CSS, 1)
home = home.replace("</style>", "</style>\n" + LIBRARY_CSS, 1)
_hs = re.search(r'<style nonce="[^"]+">.*?</style>', home, re.S)
home = home[:_hs.start()] + STYLE + home[_hs.end():]
write("index.html", home.replace("</head>", ACCT + "\n" + SEARCH_PIECE + "\n</head>", 1))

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
          page(f'/news/{n["slug"]}/', f'{n["title"]} | Sky Manuals News' if len(n["title"]) <= 45 else n["title"], n["summary"][0][:155], news_body(n), "article"))

if HAS_NEWS:
    items = "\n".join(
        f'<li><span class="meta">{E(fmt_date(n["date"]))}</span><br><a href="/news/{n["slug"]}/">{E(n["title"])}</a><br>{E(n["why_it_matters"])}</li>'
        for n in news)
    ours = f'<h2>Our Coverage</h2>\n<p class="meta">The stories that matter most to skydivers, riggers and jump pilots, summarized with sources.</p>\n<ul class="newslist">\n{items}\n</ul>' if news else ""
    live = ""
    if os.path.exists(os.path.join(HERE, "pages", "news.php")):
        feeds_json = json.dumps(jload(read("feeds.json")), separators=(",", ":"))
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
		#pv-bar #pv-close{{background-color:#d93025;color:#fff;font-weight:bold;text-decoration:none;}}
		#pv-bar #pv-close:hover{{background-color:#b3261e;}}
		#pv-status{{display:none;text-align:center;padding:40px 20px;font-family:merienda;color:var(--tx1);}}
		#pv-status.show{{display:block;}}
		#pv-pages{{display:flex;flex-direction:column;align-items:center;gap:14px;padding:14px 0 40px;overflow-x:auto;}}
		.pv-pg{{background-color:#fff;box-shadow:0 1px 6px rgba(0,0,0,.35);flex:none;scroll-margin-top:100px;}}
		.pv-pg canvas{{display:block;}}
		@media(min-width:901px){{#pv-title{{font-size:22px;}}}}
		@media(max-width:900px){{#pv-title{{font-size:4.2vw;}}}}
	</style>"""
viewer_body = """<div id="pv-bar">
<span id="pv-title">Preview</span>
<a id="pv-close" href="/" title="Close preview and go back (Esc)">&#10005; Close</a>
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
    DZD = jload(read("dropzones.json"))
    uspa_dzs = DZD["dropzones"]
    # Website corrections for dead USPA links (see the note in the file); "" falls back to the USPA listing.
    if os.path.exists(os.path.join(HERE, "dropzones-fixes.json")):
        _fx = jload(read("dropzones-fixes.json"))["fixes"]
        for _d in uspa_dzs:
            _f = _fx.get(str(_d.get("uspa_id")))
            if _f is not None:
                _d["website"] = _f["website"]
                _d["website_ok"] = bool(_f["website"])
    extra_dzs = jload(read("dropzones-extra.json"))["dropzones"] if os.path.exists(os.path.join(HERE, "dropzones-extra.json")) else []
    known = {(d["name"].lower(), d["state"]) for d in uspa_dzs}
    extra_dzs = [d for d in extra_dzs if (d["name"].lower(), d["state"]) not in known]
    dzs = uspa_dzs + extra_dzs
    # Scraped listings are untrusted: no markup or server-side include in any text, a two-letter state, a numeric USPA id.
    for _d in dzs:
        for _k, _v in list(_d.items()):
            if isinstance(_v, str) and _k not in ("website",):
                _d[_k] = re.sub(r"[<>]", "", _v)
        _d["state"] = _d["state"] if re.fullmatch(r"[A-Z]{2}", str(_d.get("state", ""))) else "XX"
        if _d.get("uspa_id") is not None: _d["uspa_id"] = int(_d["uspa_id"]) if re.fullmatch(r"\d+", str(_d["uspa_id"])) else None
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

    def dz_dir(d):
        return f"https://www.google.com/maps/dir/?api=1&amp;destination={d['lat']},{d['lng']}"

    def dz_slug(d):
        return re.sub(r"[^a-z0-9]+", "-", (d["name"] + " " + d["state"]).lower()).strip("-")

    def dz_row(d, i, heading=None):
        search = E((d["name"] + " " + d["city"] + " " + d["airport"]).lower())
        tc = ' <span class="dz-tc">USPA Training Center</span>' if d["training_center"] else ""
        name = f'<a href="#dz-map" class="dz-show">{E(d["name"])}</a>'
        name = f"<{heading}>{name}</{heading}>" if heading else f"<b>{name}</b>"
        return (f'<li class="dz-row" id="dz-{dz_slug(d)}" data-i="{i}" data-state="{d["state"]}" data-search="{search}">'
                f'{name}{tc}{"" if heading else "<br>"}'
                f'<span class="meta">{E(d["city"])}, {SN(d["state"])}{" · " + E(d["airport"]) if d["airport"] else ""}</span> · {dz_link(d)}'
                f' · <a href="{dz_dir(d)}" rel="noopener" target="_blank" class="dz-dir">directions</a>'
                f' · <a href="/winds/?dz={dz_slug(d)}">winds aloft</a></li>')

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
                    + '. Always confirm details with the dropzone before you go. Know of a change or a dropzone we missed? <a href="/suggest/?topic=other&amp;from=/dropzones/">Tell us</a>.</p>')
    state_links = "".join(f'<li><a href="/dropzones/{slug(c)}/">{E(SN(c))}</a> <span class="meta">({sum(1 for d in dzs if d["state"] == c)})</span></li>' for c in present)

    # Leaflet's CSS is inlined (nonce'd) rather than linked: Safari on iPhone blocked the
    # linked file under our strict CSP, which left the map tiles unclipped and the pins missing.
    LEAFLET_CSS = open(os.path.join(OUT, "dropzones", "leaflet", "leaflet.css")).read().replace("url(images/", "url(/dropzones/leaflet/images/")
    DZ_CSS = f"""<style nonce="{SNONCE}">
{LEAFLET_CSS}
	</style>
<style nonce="{SNONCE}">
		#dz-tools{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px;}}
		#dz-tools.hidden{{display:none;}}
		#dz-tools select,#dz-tools input,#dz-tools button{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		#dz-tools button{{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}}
		#dz-map{{height:60vh;min-height:360px;border-radius:12px;margin-bottom:12px;z-index:0;}}
		.dz-state h2{{font-size:30px;}}
		.dz-state ul,.dz-list{{list-style:none;padding-left:0;}}
		.dz-row{{margin-bottom:10px;scroll-margin-top:80px;}}
		.dz-row:target{{outline:3px solid #0073e5;outline-offset:6px;border-radius:6px;}}
		.dz-list .dz-row{{margin-bottom:18px;}}
		.dz-list h2{{font-size:24px;margin-bottom:2px;}}
		.dz-states{{columns:3 160px;list-style:none;padding-left:0;}}
		.dz-states li{{margin-bottom:4px;}}
		.dz-tc{{font-size:0.75em;background-color:#1f7a52;color:#fff;border-radius:6px;padding:1px 6px;margin-right:6px;}}
		.dz-pop{{font-family:Verdana,sans-serif;font-size:13px;line-height:1.5;}}
		.dz-pop .dz-tc{{display:inline-block;margin-top:2px;}}
		.dz-pop .dz-go{{display:inline-block;margin-top:6px;font-weight:bold;}}
		.dz-pop .dz-more{{margin-top:4px;}}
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
        title = f"Skydiving in {name}: {n} {'Dropzone' if n == 1 else 'Dropzones'} (Map) | Sky Manuals"
        desc = (f"Where to skydive in {name}: " + (f"all {n} dropzones" if n > 1 else "the dropzone") + f" in {words(cities)}, with a map, nearby airports and links to each dropzone for tandem jumps, first-jump courses and fun jumping.")
        write(f"dropzones/{slug(c)}/index.html", dz_page(sp, title, desc, body, sub, True, head))
        SEARCH_PLACES.append([f"Skydiving in {name}", sp, f"{n} dropzone{'s' if n != 1 else ''}", "s", f"{name} {c} state dropzones skydiving"])
        for d in sub:
            SEARCH_PLACES.append([d["name"], f"{sp}#dz-{dz_slug(d)}", f"{d['city']}, {c}", "z",
                                  f"dropzone dz skydiving {d['city']} {name} {c} {d.get('airport', '')}"])
        DZ_STATE_PAGES.append((sp, max([DZD["retrieved"]] + [d.get("added", "") for d in sub])))

# ---------- winds aloft ----------
if HAS_WINDS:
    WCSP = DCSP.replace("connect-src ", "connect-src 'self' https://api.open-meteo.com https://photon.komoot.io ")
    assert WCSP.count("api.open-meteo.com") == 1
    exit_opts = "".join(f'<option value="{a}"{" selected" if a == 13000 else ""}>{a:,} ft</option>' for a in (10000, 11000, 12000, 13000, 14000, 15000, 18000))
    w_body = f"""<h1>Winds Aloft for Skydivers</h1>
<p>Forecast winds from the ground to 18,000 feet, hour by hour. Pick any of our {len(dzs)} US dropzones, search any address, city, coordinates or MGRS grid, or tap Near me. Arrows point the way the wind is blowing, the same way you'd drift.</p>
<div id="w-tools" class="hidden">
<select id="w-dz" aria-label="Choose a dropzone"><option value="">Choose a dropzone</option></select>
<button id="w-near" type="button">Near me</button>
<span class="wunits"><button id="w-kt" type="button">kt</button><button id="w-mph" type="button">mph</button></span>
<a id="w-demo" class="wdemo" href="/winds/demo/">Demo jump planner</a>
<a class="wdemo" href="/cutaway/">Cutaway finder</a>
<form id="w-qform" class="wqform" role="search"><input id="w-q" type="search" placeholder="Any location: address, city, lat/long or MGRS" aria-label="Search any location" autocomplete="off" enterkeyhint="search"><button type="submit">Go</button></form>
<div id="w-qres" class="wqres"></div>
</div>
<p id="w-status" class="meta">Loading…</p>
<div id="w-out" class="hidden">
<div id="w-hours" class="whours" aria-label="Forecast hour"></div>
<div id="w-summary" class="wbox"></div>
<div id="w-obs" class="wbox wobs"></div>
<h2>Winds by altitude</h2>
<p class="meta">Altitudes are above ground level (AGL), the way your altimeter reads at the dropzone.</p>
<div id="w-ladder"></div>
<h2>Exit separation helper</h2>
<div class="wbox">
<label>Exit altitude <select id="w-exit">{exit_opts}</select></label>
<label>Jump run airspeed <input id="w-ias" type="number" min="50" max="160" value="80" inputmode="numeric"> kt</label>
<div id="w-sep-out"></div>
<p class="meta">Based on USPA's guidance in <a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf&amp;page=159">SIM 4-7 C</a>: at least 1,000 ft of ground separation between solo jumpers and at least 1,500 ft between small groups, more for bigger groups. Ground speed is airspeed minus the headwind at exit altitude. This is a rough planning aid. Your pilot, load organizer and the dropzone's own separation chart come first.</p>
</div>
<h2>Next 12 hours</h2>
<div class="wgridwrap"><table id="w-grid" class="wgrid"></table></div>
<details class="wraw">
<summary>Raw model data (for working the spot by hand)</summary>
<p class="meta" id="w-raw-when"></p>
<p class="meta">These are the forecast model's own pressure levels for the selected hour, before we interpolate them to round altitudes. Directions are degrees true, the direction the wind blows from. Speeds are knots. Levels marked below ground sit under the dropzone's elevation and aren't used.</p>
<div class="wgridwrap"><table class="wgrid wrawt">
<thead><tr><th>Level</th><th>Height MSL (ft)</th><th>Height AGL (ft)</th><th>From (°T)</th><th>Speed (kt)</th><th>Speed (<span id="w-raw-speed2">km/h</span>)</th><th>Temp (°C)</th></tr></thead>
<tbody id="w-raw-body"></tbody></table></div>
<p><button id="w-csv" type="button" class="wbtn">Download all hours as CSV</button></p>
</details>
</div>
<h2>How to use winds aloft on jump day</h2>
<p><b>Plan the spot.</b> Upper winds push you downwind in freefall and under canopy, so the exit point moves upwind as they get stronger. The SIM's spotting chapter (<a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf&amp;page=158">4-7</a>) walks through the math.</p>
<p><b>Exit separation.</b> Slower-falling groups are blown farther downwind than faster ones, so when jump run is into the wind they exit first, and stronger upper winds mean more time between groups (<a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf&amp;page=159">SIM 4-7 C</a>). See our <a href="/safety/">load organizing and exit order guide</a>.</p>
<p><b>Canopy flight.</b> Look at the change between 3,000 feet and the ground. A big shift in direction or speed means your holding area and landing pattern need adjusting.</p>
<p><b>Cold.</b> The freezing level tells you how cold it is at altitude. Below 40°F the <a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf&amp;page=54">SIM recommends lightweight gloves</a>, and frost on goggles and altimeters is real on winter loads.</p>
<p><b>Ground winds and students.</b> USPA's <a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf&amp;page=111">Basic Safety Requirements</a> limit solo students to 14 mph ground winds unless an S&amp;TA files a waiver. Licensed jumpers have no set limit and need to use good judgment.</p>
<p class="wwarn"><b>Forecast only.</b> Real winds can differ from any model, especially near storms, terrain and sea breezes. Always check with your dropzone, the pilot and your S&amp;TA before you jump.</p>
<p><b>Planning a demo jump?</b> The <a href="/winds/demo/">demo jump planner</a> works for any landing area: search an address, coordinates or MGRS grid, set your time on target, and see the winds, nearby weather, radar, a drift estimate and your landing outs on a map.</p>
<p class="sources">Weather data by <a href="https://open-meteo.com/" rel="noopener" target="_blank">Open-Meteo.com</a> (<a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener" target="_blank">CC BY 4.0</a>), from NOAA's GFS and HRRR models. Updated about every hour. Airport observations from <a href="https://aviationweather.gov/" rel="noopener" target="_blank">NOAA's Aviation Weather Center</a>. Place search by <a href="https://photon.komoot.io/" rel="noopener" target="_blank">Photon</a> with <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> data. Dropzone locations from the <a href="/dropzones/">SkyManuals dropzone map</a>.</p>"""
    W_CSS = f"""<style nonce="{SNONCE}">
		#w-tools{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;}}
		#w-tools.hidden,#w-out.hidden{{display:none;}}
		#w-tools select,#w-tools button,.wbox select,.wbox input,.whours button{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		#w-tools select{{max-width:100%;}}
		#w-near{{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}}
		.wunits button{{cursor:pointer;}}
		.wunits button.on,.whours button.on{{background-color:#0073e5;border-color:#0073e5;color:#fff;}}
		.wunits button:first-child{{border-radius:8px 0 0 8px;}} .wunits button:last-child{{border-radius:0 8px 8px 0;}}
		.whours{{display:flex;gap:6px;overflow-x:auto;padding-bottom:6px;margin-bottom:10px;}}
		.whours button{{cursor:pointer;padding:4px 10px;flex:0 0 auto;}}
		.wbox{{border:2px solid var(--bt1);border-radius:12px;padding:12px 16px;margin-bottom:14px;}}
		.wbox h2{{margin-top:0;}}
		.wbox label{{display:inline-block;margin:0 16px 8px 0;}}
		.wbox input{{width:80px;}}
		.wfacts{{list-style:none;padding-left:0;display:flex;flex-wrap:wrap;gap:8px 24px;}}
		.wfacts span{{display:block;font-size:13px;opacity:0.75;}}
		.wbrief{{border:1px solid #d6dde6;border-radius:10px;padding:10px 14px;margin:12px 0;background-color:#f7fafc;}}
		.wbrief h3{{margin:0 0 6px;font-size:17px;}}
		.wbrief-list{{list-style:none;padding-left:0;margin:0;}}
		.wbrief-list li{{margin-left:0;display:flex;align-items:center;gap:12px;padding:6px 0;border-top:1px solid #e3e8ee;}}
		.wbrief-list li:first-child{{border-top:0;}}
		.wb-k{{flex:0 0 170px;}}
		.wb-k b{{display:block;}}
		.wb-k span{{font-size:13px;opacity:0.75;}}
		.wb-v{{display:flex;align-items:center;gap:8px;}}
		.wbrief-next{{margin:8px 0 4px;padding:8px 12px;border-radius:8px;background-color:#e8f4ea;color:#1d4d27;}}
		.wbrief-next.warn{{background-color:#fff3cd;color:#5c4400;}}
		.wbrief-next ul{{margin:4px 0 0;padding-left:20px;}}
		@media (max-width:520px){{.wbrief-list li{{flex-direction:column;align-items:flex-start;gap:2px;}}.wb-k{{flex:none;}}}}
		.wflag{{background-color:#fff3cd;color:#5c4400;border-radius:8px;padding:8px 12px;margin:8px 0;}}
		.wwarn{{border-left:4px solid #a85a0c;padding-left:12px;}}
		.wrow{{display:grid;grid-template-columns:90px 36px 80px 1fr 1fr;gap:6px 10px;align-items:center;padding:5px 0;border-bottom:1px solid var(--bt1);}}
		.wrow .wbar{{grid-column:1 / -1;height:6px;background-color:var(--bg2);border-radius:3px;overflow:hidden;}}
		.wrow .wbar span{{display:block;height:100%;}}
		.walt{{font-weight:bold;}}
		.wdir,.wtmp{{font-size:14px;}}
		.warrow{{width:30px;height:30px;}}
		.warrow path{{fill:currentColor;}}
		.wgridwrap{{overflow-x:auto;}}
		.wgrid{{border-collapse:collapse;font-size:13px;}}
		.wgrid th,.wgrid td{{padding:3px 6px;text-align:center;white-space:nowrap;border-bottom:1px solid var(--bt1);}}
		.wgrid tbody th{{text-align:right;}}
		.wgrid td .warrow{{width:18px;height:18px;vertical-align:middle;}}
		.wgrid .on{{background-color:rgba(0,115,229,0.12);}}
		.w0{{color:#1f9d55;}} .w1{{color:#6aa61b;}} .w2{{color:#c99a00;}} .w3{{color:#e06c00;}} .w4{{color:#d0312d;}} .w5{{color:#8e3ccb;}}
		.wbar .w0{{background-color:#1f9d55;}} .wbar .w1{{background-color:#6aa61b;}} .wbar .w2{{background-color:#c99a00;}} .wbar .w3{{background-color:#e06c00;}} .wbar .w4{{background-color:#d0312d;}} .wbar .w5{{background-color:#8e3ccb;}}
		.wraw{{margin:14px 0;border:2px solid var(--bt1);border-radius:12px;padding:10px 16px;}}
		.wraw summary{{cursor:pointer;font-weight:bold;}}
		.wrawt td{{font-variant-numeric:tabular-nums;}}
		.wrawt tr.under td{{opacity:0.45;}}
		.wbtn,.wretry{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 12px;border-radius:8px;border:2px solid #0073e5;background-color:#0073e5;color:#fff;cursor:pointer;}}
		#w-tools a.wdemo,#w-tools a.wdemo:visited{{color:#fff;text-decoration:none;}}
		#w-tools .wlink,#d-tools .wlink{{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;font-size:inherit;}}
		.wdemo{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 12px;border-radius:8px;border:2px solid #a85a0c;background-color:#a85a0c;color:#fff;text-decoration:none;font-weight:bold;}}
		.wdemo:hover{{background-color:#b86a1f;border-color:#b86a1f;color:#fff;}}
		.wqform{{display:flex;gap:6px;flex:1 1 100%;max-width:560px;}}
		.wqform input{{flex:1;min-width:0;font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		.wqform button{{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}}
		.wqres{{flex:1 1 100%;}}
		.wqres p{{margin:0;}}
		.wqlist{{list-style:none;padding-left:0;margin:4px 0;}}
		.wqlist li{{margin:2px 0;}}
		.wlink{{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font:inherit;text-align:left;}}
		.wcoords{{font-variant-numeric:tabular-nums;}}
		.wobs h3{{margin:0 0 4px 0;font-size:18px;}}
		.wobs p{{margin:4px 0;}}
		.wobs-now{{display:flex;align-items:center;gap:8px;}}
		.wobs-now .warrow{{width:26px;height:26px;flex:0 0 auto;}}
		.wraw-ob{{display:block;font-size:12px;opacity:0.8;word-break:break-word;margin:4px 0;}}
		.wmore summary{{cursor:pointer;}}
		.wmore ul{{padding-left:18px;font-size:14px;}}
		.hidden{{display:none;}}
		@media (max-width:600px){{.wrow{{grid-template-columns:72px 30px 62px 1fr;gap:2px 8px;}} .wtmp{{grid-column:4;font-size:12px;opacity:0.8;}} .wdir{{font-size:13px;}}}}
	</style>"""
    wdata = ("window.DZ=" + json.dumps([{k: d[k] for k in ("name", "city", "state", "lat", "lng")} for d in dzs], separators=(",", ":")).replace("</", "<\\/")
             + ";window.STATES=" + json.dumps(STATES, separators=(",", ":")) + ";")
    w_ld = ld({"@context": "https://schema.org", "@type": "WebApplication", "name": "SkyManuals Winds Aloft",
               "url": SITE + "/winds/", "applicationCategory": "WeatherApplication", "operatingSystem": "Any",
               "description": "Free hourly winds aloft forecast for skydiving dropzones in the United States, from the surface to 18,000 feet AGL.",
               "offers": {"@type": "Offer", "price": "0", "priceCurrency": "USD"}})
    wh = page("/winds/", "Winds Aloft for Skydivers by Dropzone | Sky Manuals",
              f"Free winds aloft forecast for skydiving. Hourly wind speed and direction from the ground to 18,000 ft AGL for {len(dzs)} US dropzones, plus freezing level and exit separation.",
              w_body, csp=WCSP,
              scripts=(f'<script nonce="{NONCE}">{wdata}</script>\n<script nonce="{NONCE}">\n' + read("pages/windcore.js") + "\n</script>\n<script nonce=\"{NONCE}\">\n".replace("{NONCE}", NONCE) + read("pages/winds.js") + "\n</script>"))
    write("winds/index.html", wh.replace("</head>", W_CSS + "\n" + w_ld + "\n</head>", 1))
    write("winds/metar.php", read("pages/metar.php"))

    # ---------- demo jump planner ----------
    DMCSP = (WCSP.replace("connect-src 'self' ", "connect-src 'self' https://api.weather.gov https://api.rainviewer.com ")
                 .replace("img-src 'self' data: https://tile.openstreetmap.org", "img-src 'self' data: https://tile.openstreetmap.org https://server.arcgisonline.com https://tilecache.rainviewer.com"))
    assert DMCSP.count("api.rainviewer.com") == 1 and DMCSP.count("server.arcgisonline.com") == 1
    DMCSP = DMCSP.replace("form-action 'none'", "form-action 'self'")  # "Send to: <briefing>" posts the plan
    dm_body = f"""<p class="crumbs"><a href="/winds/">Winds aloft</a> / Demo jump planner</p>
<h1>Demo Jump Planner</h1>
<p>Plan a demonstration jump anywhere: a stadium, a park, a beach. Find the landing area by address, place name, coordinates or MGRS grid, or tap the map. Set your time on target (TOT) and see the winds from the ground to exit altitude for that time, a no-steer drift estimate, nearby airport weather, alerts and radar, with your landing outs marked on the map.</p>
<div id="d-tools" class="hidden">
<form id="d-qform" class="wqform" role="search"><input id="d-q" type="search" placeholder="Landing area: address, place, lat/long or MGRS" aria-label="Find the landing area" autocomplete="off" enterkeyhint="search"><button type="submit">Go</button></form>
<button id="d-near" type="button">My location</button>
<span class="wunits"><button id="d-kt" type="button">kt</button><button id="d-mph" type="button">mph</button></span>
<div id="d-qres" class="wqres"></div>
</div>
<p id="d-status" class="meta">Loading…</p>
<div id="d-toast" role="status" aria-live="polite"></div>
<p class="d-refreshrow d-noprint"><button id="d-refresh" type="button" class="wbtn wbtn2 d-refreshbtn" title="Re-reads everything you entered, reloads the weather and redraws the plan">Page not updating? Tap to refresh</button> <span id="d-updated" class="meta"></span></p>
<div id="d-map" aria-label="Map of the landing area"></div>
<div class="d-maptools d-noprint">
<button id="d-addout" type="button" class="wbtn wbtn2 d-edonly">Add a landing out</button>
<label><input type="checkbox" id="d-rings" checked> Distance rings</label>
<label><input type="checkbox" id="d-driftchk" checked> Drift estimate</label>
<label><input type="checkbox" id="d-stations" checked> Airport winds</label>
<label><input type="checkbox" id="d-radar"> Radar</label>
<span id="d-radarinfo" class="meta"></span>
</div>
<p class="meta d-noprint d-edonly">Tap the map to set the target or add an out. Drag the pins to fine-tune. Switch between satellite, map and topo with the layer button.</p>
<div id="d-target" class="wbox hidden"></div>
<p id="d-sendto" class="d-noprint d-standalone"></p>
<div class="wbox d-plan">
<h2>Time on target and jump</h2>
<div class="d-row"><label>Date <input type="date" id="d-date"></label><label>TOT <input type="time" id="d-time" step="60"></label><span id="d-tz" class="meta"></span><button id="d-now" type="button" class="wbtn wbtn2">Now</button><span id="d-totok" class="d-totok" role="status" aria-live="polite"></span></div>
<div class="d-row"><label>Exit <input id="d-exit" type="number" value="5000" min="1000" max="18000" step="500" inputmode="numeric"> ft AGL</label><label>Opening <input id="d-open" type="number" value="3000" min="1000" max="15000" step="500" inputmode="numeric"> ft AGL</label></div>
<div class="d-row"><label>Freefall <input id="d-vf" type="number" value="120" min="60" max="250" step="5" inputmode="numeric"> mph</label><label>Canopy descent <input id="d-vc" type="number" value="1000" min="300" max="3000" step="50" inputmode="numeric"> ft/min</label></div>
<div class="d-row"><label>Canopy forward speed <input id="d-fs" type="number" value="20" min="5" max="60" step="1" inputmode="numeric"> mph</label><label>Turn to final at <input id="d-fa" type="number" value="150" min="50" max="2000" step="10" inputmode="numeric"> ft AGL</label></div>
<div class="d-row"><label>Final approach <select id="d-ftype"><option value="left">90° left turn onto final</option><option value="right">90° right turn onto final</option><option value="straight">Straight in</option></select></label></div>
<div class="d-edonly"><h3>WDI check</h3>
<p class="meta">Throw the WDI over the target, then tell the planner where it landed. It checks the forecast against it and, if they differ, uses the WDI as the real wind below the altitude you threw it from, so the opening point, drop point and setup for final follow what the WDI actually did.</p>
<div class="d-row"><label>WDI landed <input id="d-wdist" type="number" min="0" max="20000" step="10" inputmode="decimal" aria-label="Distance the WDI landed from the target"></label><select id="d-wunit" aria-label="Distance unit"><option value="m">m</option><option value="ft">ft</option></select><label>toward <input id="d-wdir" type="text" placeholder="E or 87" autocomplete="off" autocapitalize="characters" aria-label="Direction the WDI drifted toward, such as E or 87 degrees"></label><span class="meta">of the target</span></div>
<div class="d-row"><label>Thrown at <input id="d-walt" type="number" min="300" max="15000" step="100" placeholder="opening" inputmode="numeric"> ft AGL</label><label><input type="checkbox" id="d-wuse" checked> Correct the plan with it</label></div>
<div class="d-row d-noprint"><button id="d-wpin" type="button" class="wbtn wbtn2">Mark where it landed on the map</button><button id="d-wclear" type="button" class="wbtn wbtn2">Clear WDI</button></div>
<div id="d-wres"></div>
</div>
<p class="d-refreshrow d-noprint"><button id="d-refresh2" type="button" class="wbtn wbtn2 d-refreshbtn">Page not updating? Tap to refresh</button></p>
</div>
<div id="d-out" class="hidden">
<div id="d-summary" class="wbox"></div>
<h2>Winds around TOT</h2>
<p class="meta">Above ground level at the target. Arrows point the way the wind blows. The highlighted column is your TOT.</p>
<div class="wgridwrap"><table id="d-grid" class="wgrid"></table></div>
<h2>Winds by altitude at TOT</h2>
<div id="d-ladder"></div>
<h2>Weather nearby</h2>
<div id="d-alerts"></div>
<div id="d-obs"></div>
<h2>Landing outs</h2>
<div id="d-outs"></div>
<p class="d-noprint"><button id="d-share" type="button" class="wbtn d-standalone">Copy share link</button> <button id="d-print" type="button" class="wbtn wbtn2">Print plan</button> <button id="d-team" type="button" class="wbtn wbtn2 d-standalone">Make a team briefing</button></p>
<p class="meta d-noprint d-standalone">The link saves the target, TOT, jump settings and outs, so your team opens the same plan. A team briefing adds the schedule, points of contact, ground crew, jumpers and paperwork, all behind one link.</p>
</div>
<!--PLAN_END-->
<h2>Using the planner</h2>
<p><b>Find the target.</b> Type a street address, a stadium or park name with its city, decimal coordinates (33.4255, -111.9400), degrees and minutes (N33 25.5 W111 56.4), or an MGRS grid (12S VC 12345 67890). Every pin shows its lat/long, DMS and MGRS.</p>
<p><b>Set TOT.</b> Enter the time on target in local time at the landing area. The grid shows three hours either side, and every number on the page updates for that time.</p>
<p><b>Check the spot.</b> The orange line is a no-steer drift estimate: where you'd open and exit if you let the wind carry you all the way down. Use it to sanity-check jump run and the opening point, then confirm on the day with a WDI or streamer and your pilot.</p>
<p><b>Mark your outs.</b> Satellite view and the distance rings make it easy to spot open fields, parking lots and water. Add each out so the whole team has the same list.</p>
<p><b>Watch the weather.</b> Turn on radar to see rain and storms nearby, read the alerts, and compare the forecast with the nearest airport observations and TAF. Thunderstorms can push gust fronts miles ahead of the rain.</p>
<p><b>Rules and paperwork.</b> <a href="/viewer/?file=%2Fdownload%2Fuspa%2FSkydiver%20Information%20Manual.pdf&amp;page=215">SIM Chapter 6, Exhibition Jumping and PRO Rating</a>, covers the four landing area types (Open Field, Level 1, Level 2 and Stadium), the experience each needs, the PRO rating, and filing FAA Form 7711-2 with your local FSDO for a certificate of authorization. The BSRs require demo organizers to get advice from the local S&amp;TA or a USPA Examiner, who may also set wind and altitude limits.</p>
<p class="wwarn"><b>Planning aid only.</b> Forecasts and drift estimates can be wrong, especially near storms, terrain, buildings and water. The jumpmaster, pilot and PRO-rated jumpers make the final call with real observations on the day.</p>
<p class="sources">Forecast by <a href="https://open-meteo.com/" rel="noopener" target="_blank">Open-Meteo.com</a> (<a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener" target="_blank">CC BY 4.0</a>) from NOAA's GFS and HRRR models. Airport observations and TAFs from <a href="https://aviationweather.gov/" rel="noopener" target="_blank">NOAA's Aviation Weather Center</a>. Alerts from the <a href="https://www.weather.gov/" rel="noopener" target="_blank">National Weather Service</a>. Radar by <a href="https://www.rainviewer.com/" rel="noopener" target="_blank">RainViewer</a>. Imagery and topo maps by Esri. Street map and place search from <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> contributors via <a href="https://photon.komoot.io/" rel="noopener" target="_blank">Photon</a>.</p>"""
    # The planner itself (search through outs) is also part of every team briefing page.
    PLAN_HTML = dm_body[dm_body.index('<div id="d-tools"'):dm_body.index("<!--PLAN_END-->")]
    DM_CSS = f"""<style nonce="{SNONCE}">
{LEAFLET_CSS}
	</style>
<style nonce="{SNONCE}">
		#d-tools{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;}}
		#d-tools.hidden,#d-out.hidden,#d-target.hidden{{display:none;}}
		.d-embed .d-standalone,.d-ro .d-edonly,.d-ro #d-tools{{display:none !important;}}
		#d-sendto{{display:flex;flex-wrap:wrap;gap:8px;align-items:center;}}#d-sendto:empty{{display:none;}}
		#d-tools button,.d-plan input,.d-outname{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		#d-near{{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}}
		#d-map{{height:65vh;min-height:380px;border-radius:12px;margin:8px 0;z-index:0;}}
		#d-map.d-adding{{cursor:crosshair;}}
		.d-maptools{{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;margin-bottom:6px;}}
		.d-maptools label{{white-space:nowrap;}}
		.wbtn2{{background-color:var(--bg2);color:var(--tx1);}}
		#d-addout.on{{background-color:#a85a0c;border-color:#a85a0c;color:#fff;}}
		.d-totok{{font-size:13px;color:#1d6b2f;opacity:0;transition:opacity .3s;}}
		.d-totok.on{{opacity:1;}}
		.d-plan .d-row{{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;margin-bottom:8px;}}
		.d-plan input[type=number]{{width:90px;}}
		.d-coords{{display:grid;grid-template-columns:max-content 1fr;gap:2px 12px;margin:6px 0;}}
		.d-coords dt{{font-weight:bold;}}
		.d-coords dd{{margin:0;font-variant-numeric:tabular-nums;word-break:break-word;}}
		.d-driftbox{{border-top:1px solid var(--bt1);margin-top:10px;padding-top:6px;}}
		.d-driftbox h3,.d-taf h3{{margin:4px 0;font-size:17px;}}
		.d-ok{{color:#1f7a45;}}
		.d-alert b{{display:block;}}
		.d-stnlist{{list-style:none;padding-left:0;}}
		.d-stnlist li{{margin-bottom:10px;}}
		.d-outlist li{{margin-bottom:8px;}}
		.d-outname{{width:150px;}}
		.d-outinfo{{font-size:14px;}}
		.d-cond th,.d-cond td{{font-size:12px;}}
		.d-cond:first-of-type th,.d-cond:first-of-type td{{border-top:2px solid var(--bt1);}}
		.d-pinwrap,.d-stnwrap,.d-ringwrap{{background:none;border:none;}}
		.d-pin{{width:26px;height:26px;border-radius:50%;border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,0.5);display:flex;align-items:center;justify-content:center;font:bold 12px Verdana,sans-serif;color:#fff;box-sizing:border-box;}}
		.d-tgt{{background-color:#d0312d;}}
		.d-tgt::after{{content:"";width:6px;height:6px;border-radius:50%;background:#fff;}}
		.d-out{{background-color:#1f9d55;}}
		.d-exitpin,.d-openpin{{background-color:#ff9f1c;color:#222;}}
		.d-finpin{{background-color:#00b4d8;color:#111;}}
		.d-refreshrow{{margin:4px 0 8px;}}
		#d-toast{{position:fixed;left:50%;bottom:16px;transform:translate(-50%,20px);opacity:0;pointer-events:none;z-index:2000;background-color:#1d4d27;color:#fff;font:bold 14px Verdana,sans-serif;padding:8px 14px;border-radius:20px;box-shadow:0 2px 8px rgba(0,0,0,0.35);transition:opacity 0.2s,transform 0.2s;max-width:90vw;text-align:center;}}
		#d-toast.on{{opacity:1;transform:translate(-50%,0);}}
		@media print{{#d-toast{{display:none;}}}}
		.d-refreshbtn:disabled{{opacity:0.6;cursor:wait;}}
		.d-wdipin{{background-color:#7c4dff;}}
		.leaflet-tooltip.d-lbl{{background-color:rgba(0,0,0,0.65);color:#fff;border:none;box-shadow:none;font:bold 11px Verdana,sans-serif;padding:2px 6px;}}
		.leaflet-tooltip.d-lbl::before{{display:none;}}
		.d-plan select{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 8px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		#d-wdir{{width:90px;}}
		#d-wpin.on{{background-color:#7c4dff;border-color:#7c4dff;color:#fff;}}
		.d-wdires{{border-radius:8px;padding:8px 12px;margin:8px 0;}}
		.d-wdires h3{{margin:0 0 4px;font-size:16px;}}
		.d-wdires p{{margin:4px 0;}}
		.d-wdires.ok{{background-color:#e8f4ea;color:#1d4d27;}}
		.d-wdires.fix{{background-color:#fff3cd;color:#5c4400;}}
		.d-warnli{{color:#b3261e;font-weight:bold;}}
		.d-ringlbl{{display:block;text-align:center;font:bold 11px Verdana,sans-serif;color:#fff;text-shadow:0 0 3px #000,0 0 3px #000;}}
		.d-stn{{display:flex;align-items:center;gap:2px;font:bold 11px Verdana,sans-serif;color:#fff;text-shadow:0 0 3px #000,0 0 3px #000;white-space:nowrap;}}
		.d-stn .warrow{{width:22px;height:22px;filter:drop-shadow(0 0 2px #000);}}
		.d-stn.c-ifr span,.d-stn.c-lifr span{{color:#ff8a80;}}
		.d-stn.c-mvfr span{{color:#9fc5ff;}}
		.d-windctl{{background-color:rgba(255,255,255,0.92);color:#222;border-radius:8px;padding:6px 8px;font:12px Verdana,sans-serif;box-shadow:0 1px 4px rgba(0,0,0,0.4);}}
		.d-wrow{{display:flex;align-items:center;gap:4px;}}
		.d-wrow .warrow{{width:20px;height:20px;}}
		.d-pop{{font-family:Verdana,sans-serif;font-size:13px;}}
		.d-pop .wbtn{{display:block;width:100%;margin-top:6px;font-size:13px;}}
		@media print{{body>header,body>footer,nav,.d-noprint,#d-tools,.crumbs,.leaflet-control-layers{{display:none !important;}} #d-map{{height:420px;}} .wbox{{break-inside:avoid;}}}}
		@media (max-width:600px){{#d-map{{height:55vh;}} .d-outname{{width:120px;}} .d-windctl{{font-size:10px;padding:3px 5px;}} .d-wrow .warrow{{width:14px;height:14px;}}}}
	</style>"""
    dm_ld = ld({"@context": "https://schema.org", "@type": "WebApplication", "name": "SkyManuals Demo Jump Planner",
                "url": SITE + "/winds/demo/", "applicationCategory": "WeatherApplication", "operatingSystem": "Any",
                "description": "Free demonstration skydive planner: winds aloft at your time on target for any location, MGRS and coordinate search, drift estimate, landing outs, radar and airport weather.",
                "offers": {"@type": "Offer", "price": "0", "priceCurrency": "USD"}})
    dmh = page("/winds/demo/", "Demo Jump Planner: Winds at Time on Target | Sky Manuals",
               "Plan a skydiving demo jump anywhere: winds aloft at your time on target, MGRS and coordinate search, drift estimate, landing outs, radar and nearby airport weather.",
               dm_body, csp=DMCSP,
               scripts=(f'<script src="/dropzones/leaflet/leaflet.js"></script>\n<script nonce="{NONCE}">{wdata}</script>\n'
                        f'<script nonce="{NONCE}">\n' + read("pages/windcore.js") + f'\n</script>\n<script nonce="{NONCE}">\n' + read("pages/demo.js") + "\n</script>"))
    write("winds/demo/index.html", dmh.replace("</head>", W_CSS + "\n" + DM_CSS + "\n" + dm_ld + "\n</head>", 1))

    # ---------- cutaway finder (/cutaway/) ----------
    if os.path.exists(os.path.join(HERE, "pages", "cutaway.js")):
        CW_CSS = f"""<style nonce="{SNONCE}">
{LEAFLET_CSS}
	</style>
<style nonce="{SNONCE}">
		#c-tools{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;}}
		#c-tools.hidden,#c-res.hidden,#c-hint.hidden,.c-plan .c-row.hidden{{display:none;}}
		#c-tools select{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);max-width:100%;}}
		#c-tools .wlink{{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;font-size:inherit;cursor:pointer;}}
		#c-tools button,.c-plan input{{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		#c-near{{background-color:#0073e5 !important;border-color:#0073e5 !important;color:#fff !important;cursor:pointer;}}
		#c-map{{height:62vh;min-height:360px;border-radius:12px;margin:8px 0;z-index:0;cursor:crosshair;}}
		.wbtn2{{background-color:var(--bg2);color:var(--tx1);}}
		.c-hint{{font-family:Verdana,sans-serif;font-weight:bold;color:var(--lk1);}}
		.c-plan .c-row{{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;margin-bottom:8px;}}
		.c-plan input[type=number]{{width:80px;box-sizing:border-box;}}
		.c-plan .c-chk{{display:inline-flex;align-items:center;gap:8px;margin:4px 14px 4px 0;}}
		.c-plan .c-row>label:not(.c-chk){{white-space:nowrap;}}
		.c-plan .c-row>label:has(select){{white-space:normal;display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;max-width:100%;}}.c-plan select{{max-width:100%;}}
		.c-plan input[type=checkbox]{{padding:0;width:22px;height:22px;flex:none;margin:0;}}
		#c-items{{display:flex;flex-wrap:wrap;}}
		.c-sw{{display:inline-block;width:14px;height:14px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 2px #000;vertical-align:-2px;margin-right:6px;}}
		.c-chk .c-sw{{margin-right:0;}}
		.c-pinwrap{{background:none;border:none;}}
		.c-pin{{width:24px;height:24px;border-radius:50%;border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,0.6);box-sizing:border-box;}}
		.c-x{{width:26px;height:26px;display:flex;align-items:center;justify-content:center;font:bold 20px Verdana,sans-serif;color:#fff;text-shadow:0 0 3px #000,0 0 4px #000;}}
		.c-item{{border:2px solid var(--bt1);border-radius:14px;padding:10px 14px;margin:10px 0;}}
		.c-item h3{{margin:2px 0 6px;font-size:18px;}}
		.c-item p{{margin:6px 0;}}
		.c-ll{{font-variant-numeric:tabular-nums;word-break:break-word;}}
		.c-btns{{display:flex;flex-wrap:wrap;gap:8px;}}
		.c-btns .wbtn{{font-size:14px;text-decoration:none;}}
		.c-wt{{border-collapse:collapse;width:100%;font-size:14px;}}
		.c-wt th,.c-wt td{{text-align:left;padding:4px 6px;border-bottom:1px solid var(--bt1);}}
		.c-wt input{{width:64px;box-sizing:border-box;font-size:15px;padding:4px 6px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
		.c-rate{{white-space:nowrap;}}
		.c-wtwrap{{overflow-x:auto;}}
		@media (max-width:600px){{#c-map{{height:52vh;}}}}
	</style>"""
        cw_body = f"""<p class="crumbs"><a href="/winds/">Winds aloft</a> / Cutaway finder</p>
<h1>Cutaway Finder</h1>
<p>Cut away and lost your main, or your handles? Mark where you cut away and how high, and this works out where each piece most likely landed, using the forecast winds for that time and place and how fast each piece falls. Then go search the shaded areas.</p>
<div id="c-tools" class="hidden">
<select id="c-dz" aria-label="Choose a dropzone"><option value="">Choose a dropzone</option></select>
<form id="c-qform" class="wqform" role="search"><input id="c-q" type="search" placeholder="Dropzone, address, lat/long or MGRS" aria-label="Find the area" autocomplete="off" enterkeyhint="search"><button type="submit">Go</button></form>
<button id="c-near" type="button">My location</button>
<div id="c-qres" class="wqres" role="status"></div>
</div>
<p id="c-hint" class="c-hint">Tap the map where you cut away. You can drag the &#10006; to fine-tune it.</p>
<div id="c-map" aria-label="Map: tap where you cut away"></div>
<p id="c-spot" class="meta"></p>
<div class="c-plan wbox">
<h2>The cutaway</h2>
<div class="c-row"><label>Date <input type="date" id="c-date"></label><label>Time <input type="time" id="c-time" step="60"></label><span id="c-tz" class="meta"></span><button id="c-now" type="button" class="wbtn wbtn2">Now</button></div>
<div class="c-row"><label>Cutaway altitude <input id="c-alt" type="number" value="2500" min="100" max="15000" step="100" inputmode="numeric"> ft AGL</label>
<label>Spot is good to within <input id="c-unc" type="number" value="150" min="0" max="5000" step="50" inputmode="numeric"> ft</label></div>
<div class="c-row"><label>Malfunction <select id="c-mal"></select></label></div>
<p id="c-malnote" class="meta"></p>
<div class="c-row"><label>Main canopy size <input id="c-size" type="number" value="170" min="60" max="400" step="1" inputmode="numeric"> sq ft</label><span class="meta">about <span id="c-mainlb"></span> with risers, D-bag and pilot chute</span></div>
<h3>What are you looking for?</h3>
<div id="c-items"></div>
<div class="c-row"><label class="c-chk"><input type="checkbox" id="c-skyhook"> Skyhook or MARD: the free bag and reserve pilot chute came down with the main</label></div>
<div class="c-row"><label class="c-chk"><input type="checkbox" id="c-hsame" checked> Handles were let go at the cutaway altitude</label></div>
<div class="c-row hidden" id="c-haltrow"><label>Handles let go at <input id="c-halt" type="number" min="0" max="15000" step="100" inputmode="numeric"> ft AGL</label></div>
<details><summary>Weights and drag (change them if you know better)</summary>
<p class="meta">Each piece falls at the speed where its drag balances its weight. Drag area is how much air the piece catches (drag coefficient times area, in square feet): the low number is the fastest it could fall, the high number the slowest. We search everything between, so a wider range gives a bigger search area. Fall rates shown at 2,000 ft.</p>
<div class="c-wtwrap"><table class="c-wt"><thead><tr><th>Item</th><th>Weight (lb)</th><th>Drag area low (sq ft)</th><th>Drag area high (sq ft)</th><th>Falls</th></tr></thead><tbody id="c-wtbody"></tbody></table></div>
<p><button id="c-reset" type="button" class="wbtn wbtn2">Back to the starting numbers</button></p>
</details>
<p id="c-status" class="meta" role="status"></p>
</div>
<div id="c-res" class="hidden">
<h2>Where to look</h2>
<p class="meta">Pins are the most likely spots. Shaded areas allow for slower and faster falls, winds 20% weaker or stronger and turned up to 20&deg; either way, and how sure you are of the cutaway spot.</p>
<div id="c-out"></div>
<p id="c-winds" class="meta"></p>
<p><button id="c-share" type="button" class="wbtn">Copy share link</button></p>
<p class="meta">Send the link to whoever is helping you search: it opens this same map.</p>
</div>
<h2>Good to know</h2>
<p><b>These are estimates.</b> The winds are a forecast, not what actually blew, and a main canopy can partly reinflate and fly off on its own. Start at the pin, work the shaded area, then widen out downwind.</p>
<p><b>Where you cut away matters most.</b> Your landing spot is not the cutaway spot: you drifted under your reserve. Ask whoever watched from the ground, check your altimeter or GPS log, or use the jump run and your time under canopy. A FlySight or watch GPS file upload is coming.</p>
<p><b>Ask around.</b> Tell manifest and the pilots, check with neighbors, and leave your number. Lots of gear gets found and turned in.</p>
<p><b>Before your next jump</b>, a rigger has to inspect and reassemble your rig, and you'll need a new main or handles if they aren't found. See the <a href="/safety/">safety page</a> and your <a href="/">manuals</a>.</p>
<p class="sources">Forecast by <a href="https://open-meteo.com/" rel="noopener" target="_blank">Open-Meteo.com</a> (<a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener" target="_blank">CC BY 4.0</a>) from NOAA's GFS and HRRR models. Imagery and topo maps by Esri. Street map and place search from <a href="https://www.openstreetmap.org/copyright" rel="noopener" target="_blank">OpenStreetMap</a> contributors via <a href="https://photon.komoot.io/" rel="noopener" target="_blank">Photon</a>.</p>"""
        cw_ld = ld({"@context": "https://schema.org", "@type": "WebApplication", "name": "SkyManuals Cutaway Finder",
                    "url": SITE + "/cutaway/", "applicationCategory": "UtilitiesApplication", "operatingSystem": "Any",
                    "description": "Free tool for skydivers: estimate where a cutaway main canopy, free bag and handles landed from the cutaway point, altitude and forecast winds.",
                    "offers": {"@type": "Offer", "price": "0", "priceCurrency": "USD"}})
        cwh = page("/cutaway/", "Cutaway Finder: Where Did My Main and Handles Land? | Sky Manuals",
                   "Lost your main or handles after a cutaway? Mark where you cut away and this estimates where your main canopy, free bag and handles landed, using the winds at that time.",
                   cw_body, csp=DMCSP,
                   scripts=(f'<script src="/dropzones/leaflet/leaflet.js"></script>\n<script nonce="{NONCE}">{wdata}</script>\n'
                            f'<script nonce="{NONCE}">\n' + read("pages/windcore.js") + f'\n</script>\n<script nonce="{NONCE}">\n' + read("pages/cutaway.js") + "\n</script>"))
        write("cutaway/index.html", cwh.replace("</head>", W_CSS + "\n" + CW_CSS + "\n" + cw_ld + "\n</head>", 1))
        HAS_CUTAWAY = True

# ---------- load organizing and safety ----------
if HAS_SAFETY:
    sf = read("pages/safety.html")
    m = re.match(r"<!--\s*title:(.*?)\|\s*description:(.*?)\|\s*updated:\s*(\S+)\s*-->", sf)
    sf_title, sf_desc, sf_updated = m.group(1).strip(), m.group(2).strip(), m.group(3)
    for img in ("exit-order.svg", "escalation.svg"):
        write("safety/" + img, read("pages/img/" + img))
    SF_CSS = f"""<style nonce="{SNONCE}">
		.diagram{{margin:0 0 1.2em 0;}}
		.diagram img{{width:100%;height:auto;border-radius:16px;border:1px solid var(--bt1);}}
		.diagram figcaption{{font-size:0.85em;color:var(--tx2);margin-top:4px;}}
		.article h3{{font-family:Verdana,sans-serif;font-size:1.05em;margin:1em 0 0.4em 0;}}
	</style>"""
    sf_ld = ld({"@context": "https://schema.org", "@type": "Article", "headline": "Load Organizing, Exit Order and Everyday DZ Safety",
                "description": sf_desc, "dateModified": sf_updated, "url": SITE + "/safety/",
                "image": [SITE + "/safety/exit-order.svg", SITE + "/safety/escalation.svg"],
                "publisher": {"@type": "Organization", "name": "Sky Manuals", "url": SITE + "/"}})
    write("safety/index.html", page("/safety/", sf_title, sf_desc, sf, og_type="article").replace("</head>", SF_CSS + "\n" + sf_ld + "\n</head>", 1))

# ---------- service bulletins ----------
if HAS_SB:
    sbd = jload(read("bulletins.json"))
    sb_slug = lambda n: re.sub(r"[^a-z0-9]+", "-", n.lower()).strip("-")
    SB_CSS = f"""<style nonce="{SNONCE}">
		#sb-filter{{width:100%;box-sizing:border-box;font-family:Verdana,sans-serif;font-size:16px;padding:10px 14px;border-radius:12px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin:6px 0 4px;}}
		.sb-jump{{font-size:0.85em;line-height:1.9;}}
		.sb-maker{{margin-top:1.6em;}}
		.sb-maker .sb-src{{font-size:0.8em;color:var(--tx2);}}
		.sb-list{{list-style:none;padding-left:0 !important;}}
		.sb-list li{{border-top:1px solid var(--bt1);padding:10px 0;}}
		.sb-head{{line-height:1.5;}}
		.sb-head .sb-tag{{margin-left:8px;vertical-align:2px;}}
		.sb-date{{display:block;font-weight:bold;font-variant-numeric:tabular-nums;color:var(--tx2);font-size:0.85em;white-space:nowrap;}}
		.sb-title{{font-weight:bold;}}
		.sb-tag{{font-size:0.7em;font-weight:bold;border-radius:999px;padding:2px 9px;color:#fff;background-color:#5f6b7a;white-space:nowrap;}}
		.sb-tag.mand{{background-color:#d93025;}}
		.sb-tag.ad{{background-color:#8e3ccb;}}
		.sb-tag.adv{{background-color:#0073e5;}}
		.sb-tag.old{{background-color:#5f6368;}}
		.sb-list li.sup .sb-title{{text-decoration:line-through;color:var(--tx2);}}
		.sb-meta{{font-size:0.85em;color:var(--tx2);margin-top:2px;}}
		.sb-sum{{font-size:0.92em;margin-top:3px;}}
		.sb-links{{font-size:0.8em;margin-top:3px;}}
		.sb-none{{display:none;font-style:italic;}}
		.sb-none.show{{display:block;}}
	</style>"""

    def sb_date_key(b):
        return b.get("date") or "0000"

    def sb_viewer(path):
        return "/viewer/?file=" + urllib.parse.quote("/download/" + path, safe="/")

    def sb_item(b, maker):
        tags = []
        t = (b.get("type") or "").lower()
        if t == "ad":
            tags.append('<span class="sb-tag ad">FAA AD</span>')
        elif t.startswith("mand"):
            tags.append('<span class="sb-tag mand">Mandatory</span>')
        elif t.startswith("adv") or t.startswith("info"):
            tags.append('<span class="sb-tag adv">Advisory</span>')
        if b.get("superseded"):
            tags.append('<span class="sb-tag old">' + html.escape(b.get("superseded_note") or "Superseded") + "</span>")
        title = html.escape(b["title"])
        href = sb_viewer(b["file"]) if b.get("file") else b.get("official", "")
        ext = "" if b.get("file") else ' rel="noopener" target="_blank"'
        title_html = f'<a class="sb-title" href="{html.escape(href)}"{ext}>{title}</a>' if href else f'<span class="sb-title">{title}</span>'
        meta = []
        if b.get("id"):
            meta.append(html.escape(b["id"]))
        if b.get("applies_to"):
            meta.append("Applies to: " + html.escape(b["applies_to"]))
        links = []
        if b.get("file"):
            links.append(f'<a href="{html.escape(sb_viewer(b["file"]))}">Read it here</a>')
            links.append(f'<a href="/download/{html.escape(urllib.parse.quote(b["file"]))}" download="">Download PDF</a>')
        if b.get("official"):
            links.append(f'<a rel="noopener" target="_blank" href="{html.escape(b["official"])}">check official source</a>')
        words = " ".join([maker["name"], b.get("id", ""), b["title"], b.get("applies_to", ""), b.get("summary", "")]).lower()
        return (f'<li class="sb{" sup" if b.get("superseded") else ""}" data-q="{html.escape(words)}">'
                f'<div class="sb-head"><span class="sb-date">{html.escape(b.get("date_display") or b.get("date") or "Undated")}</span>{title_html}{"".join(tags)}</div>'
                + (f'<div class="sb-meta">{" &middot; ".join(meta)}</div>' if meta else "")
                + (f'<div class="sb-sum">{html.escape(b["summary"])}</div>' if b.get("summary") else "")
                + (f'<div class="sb-links">{" &middot; ".join(links)}</div>' if links else "")
                + "</li>")

    makers = [m for m in sbd["makers"] if m.get("bulletins") or m.get("bulletins_page")]
    total = sum(len(m.get("bulletins", [])) for m in makers)
    recent = sorted([(b, m) for m in makers for b in m.get("bulletins", []) if not b.get("superseded")], key=lambda x: sb_date_key(x[0]), reverse=True)[:6]
    secs = []
    for m in makers:
        bl = sorted(m.get("bulletins", []), key=sb_date_key, reverse=True)
        src = (f'<p class="sb-src">Source: <a rel="noopener" target="_blank" href="{html.escape(m["bulletins_page"])}">{html.escape(m["name"])} official bulletins page</a></p>'
               if m.get("bulletins_page") else "")
        body_ = "".join(sb_item(b, m) for b in bl) if bl else f'<li>No bulletins currently published. {html.escape(m.get("empty_note", ""))}</li>'
        secs.append(f'<section class="sb-maker" id="{sb_slug(m["name"])}"><h2>{html.escape(m["name"])}</h2>{src}<ul class="sb-list">{body_}</ul></section>')
    jump = " &middot; ".join(f'<a href="#{sb_slug(m["name"])}">{html.escape(m["name"])}</a>' for m in makers)
    sb_checked = sbd.get("checked", "")
    sb_body = f"""<h1>Service Bulletins</h1>
<p class="meta">{total} bulletins and airworthiness directives from {len(makers)} manufacturers and the FAA. Last checked {datetime.date.fromisoformat(sb_checked).strftime("%B %-d, %Y") if sb_checked else "weekly"}; we check every source weekly.</p>
<p>Manufacturers publish <b>service bulletins</b> when they find a problem with a piece of gear, or a better way to pack, inspect or maintain it. The FAA issues <b>airworthiness directives (ADs)</b>, which are legally required. Many bulletins ask riggers to inspect or modify gear before its next jump, so check this page when you buy used gear and before every reserve repack.</p>
<p class="callout"><b>Does one apply to your gear?</b> Take it to your rigger. A <a href="/safety/#who">qualified rigger</a> can check serial numbers and dates of manufacture, and do any inspection or modification a bulletin calls for. Always follow the manufacturer's own bulletin: the official source wins if anything here differs.</p>
<h2>Most recent</h2>
<ul class="sb-list">{"".join(sb_item(b, m).replace(' class="sb-title"', ' class="sb-title"', 1).replace('<span class="sb-date">', '<span class="sb-date">' + html.escape(m["name"]) + ' &middot; ', 1) for b, m in recent)}</ul>
<h2>All bulletins by manufacturer</h2>
<input type="search" id="sb-filter" placeholder="Filter, e.g. Vector, reserve, CYPRES, closing loop" aria-label="Filter bulletins" autocomplete="off">
<p class="sb-jump">{jump}</p>
<p class="sb-none" id="sb-none">No bulletins match that search.</p>
{"".join(secs)}
<p class="sources">Bulletins are copies of each manufacturer's or the FAA's own documents, kept here so they are easy to find and read. They belong to their publishers. Spot one we're missing? <a href="/suggest/?topic=manual&amp;from=/bulletins/">Tell us</a>.</p>"""
    sb_js = f"""<script nonce="{NONCE}">
(function(){{var f=document.getElementById("sb-filter"),none=document.getElementById("sb-none");
var secs=document.querySelectorAll(".sb-maker");
f.addEventListener("input",function(){{var q=f.value.toLowerCase().trim().split(/\\s+/).filter(Boolean),any=false;
secs.forEach(function(s){{var shown=0;s.querySelectorAll("li.sb").forEach(function(li){{var t=li.getAttribute("data-q");
var ok=q.every(function(w){{return t.indexOf(w)>-1;}});li.style.display=ok?"":"none";if(ok)shown++;}});
s.style.display=(shown||!q.length)?"":"none";if(shown)any=true;}});
none.classList.toggle("show",q.length>0&&!any);}});}})();
</script>"""
    sb_desc = f"Service bulletins and FAA airworthiness directives for skydiving gear in one place: {', '.join(m['name'] for m in makers[:6])} and more. Checked weekly."
    sb_ld = ld({"@context": "https://schema.org", "@type": "CollectionPage", "name": "Skydiving Gear Service Bulletins",
                "url": SITE + "/bulletins/", "description": sb_desc, "dateModified": sb_checked,
                "publisher": {"@type": "Organization", "name": "Sky Manuals", "url": SITE + "/"}})
    write("bulletins/index.html", page("/bulletins/", "Skydiving Service Bulletins and FAA ADs | Sky Manuals",
                                       sb_desc, sb_body, scripts=sb_js).replace("</head>", SB_CSS + "\n" + sb_ld + "\n</head>", 1))

# ---------- maker pages: /manuals/<maker>/ ----------
MAKER_PAGES = []
if HAS_SB:
    LIBINFO = jload(read("library.json"))["files"]
    MK_CSS = f"""<style nonce="{SNONCE}">
		.mk-list{{list-style:none;padding-left:0 !important;}}
		.mk-list li{{border-top:1px solid var(--bt1);padding:10px 0;}}
		.mk-list .mk-t{{font-weight:bold;}}
		.mk-list .mk-m{{display:block;font-size:0.85em;color:var(--tx2);}}
		.mk-list .mk-l{{font-size:0.85em;}}
		.mk-cat{{font-size:0.8em;color:var(--tx2);font-weight:normal;}}
		.mk-grid{{columns:2 220px;}}
	</style>"""
    MK_CSS = MK_CSS.replace("</style>", """		.mk-info{display:grid;grid-template-columns:max-content 1fr;gap:4px 14px;margin:12px 0;padding:10px 14px;border:1px solid var(--bt1);border-radius:8px;}
		.mk-info dt{font-weight:bold;}.mk-info dd{margin:0;}
	</style>""")

    def maker_info(mk, site):
        # Facts about the maker from its own website (manuals.json "info"): who makes it now, where to get help.
        i = mk.get("info", {})
        link = lambda u: f'<a rel="noopener" target="_blank" href="{html.escape(u)}">{html.escape(urllib.parse.urlparse(u).netloc + urllib.parse.urlparse(u).path.rstrip("/"))}</a>'
        rows = [("Official site", link(i.get("site") or site) if (i.get("site") or site) else ""),
                ("Manuals page", link(i["manuals_page"]) if i.get("manuals_page") else ""),
                ("Bulletins page", link(i["bulletins_page"]) if i.get("bulletins_page") else ""),
                ("Company", html.escape(i.get("owner", ""))),
                ("Status", html.escape(i.get("status", ""))),
                ("Support", html.escape(i.get("support", ""))),
                ("Approvals", html.escape(i.get("tso", "")))]
        rows = [(k, v) for k, v in rows if v]
        if len(rows) < 2:
            return ""
        return '<dl class="mk-info">' + "".join(f"<dt>{k}</dt><dd>{v}</dd>" for k, v in rows) + "</dl>"

    by_maker = {}
    for s in LIBD["sections"]:
        for g in s["groups"]:
            if g.get("maker"):
                by_maker.setdefault(g["maker"], []).append((s, g))
    for slug, mk in MAKERS.items():
        groups = by_maker.get(slug, [])
        items, extra = [], []
        for s, g in groups:
            for it in g_items(g):
                h = it["href"]
                links, meta = [], []
                if it["kind"] == "download":
                    links.append(f'<a href="/viewer/?file={html.escape(urllib.parse.quote("/" + h, safe="/"))}">Read it here</a>')
                    links.append(f'<a href="/{html.escape(urllib.parse.quote(h, safe="/"))}" download="">Download PDF</a>')
                    info = LIBINFO.get(h[len("download/"):], {})
                    if info.get("edition"):
                        meta.append(html.escape(info["edition"]))
                    if info.get("official"):
                        links.append(f'<a rel="noopener" target="_blank" href="{html.escape(info["official"])}">check official source</a>')
                else:
                    ext = ' rel="noopener" target="_blank"' if h.startswith("http") else ""
                    links.append(f'<a href="{html.escape(h)}"{ext}>Open</a>')
                (items if it in g["items"] else extra).append(f'<li><span class="mk-t">{html.escape(it["label"])}</span> <span class="mk-cat">{html.escape(s["title"])}</span>'
                             + (f'<span class="mk-m">{" &middot; ".join(meta)}</span>' if meta else "")
                             + f'<div class="mk-l">{" &middot; ".join(links)}</div></li>')
        bl = maker_bulletins(slug)
        sbm = [SB_BY_NAME[n] for n in mk.get("bulletins", []) if n in SB_BY_NAME]
        if bl:
            sb_html = (f'<p>{len(bl)} bulletin{"s" if len(bl) != 1 else ""}, newest first. '
                       + " ".join(f'<a href="/bulletins/#{sb_slug(m["name"])}">See them with every other maker\'s</a>' for m in sbm[:1]) + ".</p>"
                       + '<ul class="sb-list">' + "".join(sb_item(b, m) for b, m in bl) + "</ul>")
        elif mk["full"] in sbd.get("no_bulletins", []) or mk["name"] in sbd.get("no_bulletins", []):
            sb_html = f'<p>{html.escape(mk["full"])} has no service bulletins published. We check every week.</p>'
        else:
            sb_html = ""
        site = next((m.get("site") for m in sbm if m.get("site")), "")
        cats = sorted({s["title"] for s, _ in groups})
        n = len(items) + len(extra)
        title = f'{mk["name"]} Manuals and Service Bulletins | Sky Manuals'
        if len(title) > 60:
            title = f'{mk["name"]} Manuals and Bulletins | Sky Manuals'
        desc = (f'Free {mk["full"]} manuals' + (f' and {len(bl)} service bulletins' if bl else "") + f': {mk["about"]} Read online or download.')[:300]
        body = (f'<p class="meta"><a href="/">All manuals</a> &middot; <a href="/manuals/">All makers</a></p>'
                f'<h1>{html.escape(mk["full"])} Manuals' + (" and Service Bulletins" if sb_html else "") + '</h1>'
                f'<p>{html.escape(mk["about"])}</p>'
                + maker_info(mk, site)
                + (f'<p class="meta">{n} document{"s" if n != 1 else ""} in {", ".join(html.escape(c) for c in cats)}.'
                   + (f' Official website: <a rel="noopener" target="_blank" href="{html.escape(site)}">{html.escape(urllib.parse.urlparse(site).netloc)}</a>.' if site else "") + "</p>")
                + (f'<h2>Manuals</h2><ul class="mk-list">{"".join(items)}</ul>' if items else '<p>We have no manuals from this maker yet. Its bulletins are below.</p>')
                + (f'<h2>{html.escape(mk.get("more_title") or "Rigging, packing and installation documents")}</h2><ul class="mk-list">{"".join(extra)}</ul>' if extra else "")
                + (f'<h2>Service bulletins</h2>{sb_html}' if sb_html else "")
                + '<p class="callout"><b>Save your gear:</b> pick it in <a href="/#myrig">My Rig</a> on the homepage to see your manuals, the bulletins that mention it and your reserve repack date in one place.</p>'
                + '<p class="sources">Manuals and bulletins belong to their publishers and are kept here so they are easy to find. The official source wins if anything here differs.</p>')
        mld = ld({"@context": "https://schema.org", "@type": "CollectionPage", "name": f'{mk["full"]} manuals and service bulletins',
                  "url": f"{SITE}/manuals/{slug}/", "description": desc,
                  "about": {"@type": "Organization", "name": mk["full"], **({"url": site} if site else {})},
                  "publisher": {"@type": "Organization", "name": "Sky Manuals", "url": SITE + "/"}})
        write(f"manuals/{slug}/index.html", page(f"/manuals/{slug}/", title, desc, body).replace("</head>", SB_CSS + "\n" + MK_CSS + "\n" + mld + "\n</head>", 1))
        MAKER_PAGES.append((f"/manuals/{slug}/", sbd.get("checked") or datetime.date.today().isoformat()))
    idx = "".join(f'<li><a href="/manuals/{s}/">{html.escape(m["full"])}</a></li>' for s, m in sorted(MAKERS.items(), key=lambda x: x[1]["full"].lower()))
    write("manuals/index.html", page("/manuals/", "Skydiving Manuals by Manufacturer | Sky Manuals",
                                     "Every skydiving gear maker in our free library: containers, canopies, AADs, altimeters and tandem systems, each with its manuals and service bulletins.",
                                     '<h1>Manuals by maker</h1><p>Every manufacturer in our library, each with its manuals and service bulletins on one page.</p>'
                                     f'<ul class="mk-grid">{idx}</ul><p><a href="/">Back to all manuals</a></p>').replace("</head>", MK_CSS + "\n</head>", 1))
    MAKER_PAGES.insert(0, ("/manuals/", sbd.get("checked") or datetime.date.today().isoformat()))

# ---------- support ----------
HAS_SUPPORT = os.path.exists(os.path.join(HERE, "pages", "support.html"))
if HAS_SUPPORT:
    sp = read("pages/support.html")
    m = re.match(r"<!--\s*title:(.*?)\|\s*description:(.*?)\|\s*updated:\s*(\S+)\s*-->", sp)
    sp_title, sp_desc, sp_updated = m.group(1).strip(), m.group(2).strip(), m.group(3)
    for img in ("venmo-qr.svg", "paypal-qr.svg"):
        write("support/" + img, read("pages/img/" + img))
    SP_CSS = f"""<style nonce="{SNONCE}">
		.article .lead{{font-size:1.15em;font-weight:bold;}}
		.give{{display:flex;flex-wrap:wrap;gap:20px;margin:1.4em 0;}}
		.give-card{{flex:1 1 240px;text-align:center;border:2px solid var(--bt1);border-radius:16px;padding:16px;}}
		.article .give-card h2{{margin-top:0;}}
		.give-card img{{width:200px;max-width:100%;height:auto;border-radius:12px;background-color:#fff;padding:8px;margin-top:12px;}}
		.article .give-btn{{display:inline-block;font-weight:bold;color:#fff;text-decoration:none;border-radius:999px;padding:12px 26px;}}
		.article .give-btn.venmo{{background-color:#0067bd;}}
		.article .give-btn.paypal{{background-color:#003087;}}
		.article .give-btn:hover{{filter:brightness(1.15);}}
	</style>"""
    sp_js = (f'<script nonce="{NONCE}">document.querySelectorAll(".give-btn").forEach(function(a){{a.addEventListener("click",function(){{'
             'if(typeof gtag==="function")gtag("event","donate_click",{method:a.dataset.method});});});</script>')
    write("support/index.html", page("/support/", sp_title, sp_desc, sp, scripts=sp_js).replace("</head>", SP_CSS + "\n</head>", 1))


# ---------- /updates/: every Recently Updated entry, newest first, by month ----------
if updates:
    UP_CSS = f"""<style nonce="{SNONCE}">
		.up-list{{list-style:none;padding-left:0 !important;}}
		.up-list li{{border-left:4px solid var(--bt1);padding:4px 0 4px 12px;margin:0 0 10px;}}
		.up-list .d{{color:var(--tx2);font-weight:bold;font-size:0.9em;display:block;}}
		.up-cta{{border:2px solid var(--bt1);border-radius:16px;padding:10px 16px;margin:1.2em 0;}}
		.up-ideas{{border-color:#0073e5;}}.up-ideas p{{margin:.4em 0;}}
		.up-go{{display:inline-block;background-color:#0073e5;color:#fff !important;font-weight:bold;text-decoration:none;border-radius:999px;padding:8px 18px;margin:4px 6px 4px 0;}}.up-go:hover{{background-color:#005bb5;}}
	</style>"""
    _ups = sorted(updates, key=lambda x: x["date"], reverse=True)
    _months, _out = [], []
    for u in _ups:
        mk = u["date"][:7]
        if mk not in _months:
            if _months: _out.append("</ul>")
            _months.append(mk)
            _out.append(f'<h2>{datetime.date(int(mk[:4]), int(mk[5:7]), 1).strftime("%B %Y")}</h2>\n<ul class="up-list">')
        t = update_html(u)
        _out.append(f'<li><span class="d">{E(fmt_date(u["date"]))}</span>{t}</li>')
    _out.append("</ul>")
    up_body = ('<h1>What\'s New on SkyManuals.com</h1>\n'
               f'<p>Every manual, tool and fix we have added, newest first. {len(_ups)} updates so far, and the library is checked for new editions every week.</p>\n'
               '<div class="up-cta up-ideas"><p><b>Help pick what we build next.</b> Many of the tools below started as someone\'s idea. Vote on the ideas you want most, or add a &ldquo;yes, and&rdquo; to make one better.</p>'
               '<p><a href="/ideas/" class="up-go">Vote on the ideas board</a> <span class="meta">or</span> <a href="/suggest/?topic=idea&amp;from=/updates/">send a new idea</a> &middot; Manual missing? <a href="/suggest/?topic=manual&amp;from=/updates/">Tell us</a>.</p></div>\n'
               + "\n".join(_out))
    write("updates/index.html", page("/updates/", "What's New: Every Update to SkyManuals.com | Sky Manuals",
                                     "Every manual, bulletin, tool and fix added to SkyManuals.com, newest first.", up_body).replace("</head>", UP_CSS + "\n</head>", 1))


# ---------- repack reminders (PHP; server code in server/reminders/) ----------
HAS_REMINDERS = os.path.exists(os.path.join(HERE, "pages", "reminders.php"))
if HAS_REMINDERS:
    rm_src = read("pages/reminders.php")
    rm_head, _ = rm_src.split("<!-- REMINDERS_BODY -->")
    RCSP = CSP.replace("form-action 'none'", "form-action 'self'").replace("img-src 'self' data:", "img-src 'self' data: blob:")
    assert RCSP != CSP
    RM_CSS = f"""<style nonce="{SNONCE}">
		.rm-btn{{font-family:Verdana,sans-serif;font-weight:bold;font-size:16px;color:#fff;background-color:#0073e5;border-radius:999px;padding:10px 20px;cursor:pointer;margin:6px 0;}}
		.rm-btn.ok{{background-color:#1f7a52;}}
		.rm-btn.stop{{background-color:#d93025;}}
		.rm-btn.ghost{{display:inline-block;background-color:var(--bg2);color:var(--tx1) !important;border:2px solid var(--bt1);text-decoration:none !important;font-size:15px;padding:8px 16px;}}
		.rm-glance{{border-collapse:collapse;width:100%;margin:8px 0;font-size:15px;}}
		.rm-glance th,.rm-glance td{{text-align:left;padding:8px 6px;border-bottom:1px solid var(--bt1);vertical-align:top;}}
		.rm-glance .meta{{font-size:13px;}}
		.rm-tag{{white-space:nowrap;}}
		@media(max-width:700px){{
			.rm-glance tr:first-child{{display:none;}}
			.rm-glance tr{{display:block;border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;margin:0 0 10px;}}
			.rm-glance td{{display:block;border:0;padding:3px 0;}}
			.rm-glance td:nth-child(1){{font-size:1.1em;}}
			.rm-glance td:nth-child(3)::before{{content:"Repacked by: ";color:var(--tx2);}}
			.rm-glance td:nth-child(4)::before{{content:"Service bulletins: ";color:var(--tx2);}}
			.rm-glance .meta{{display:inline;}}
			.rm-glance br{{display:none;}}
			.rm-glance .meta::before{{content:" \\00b7  ";}}
		}}
		.rm-tag{{display:inline-block;font-family:Verdana,sans-serif;font-size:12px;font-weight:bold;color:#fff;border-radius:999px;padding:1px 8px;margin-left:4px;vertical-align:1px;}}
		.rm-tag.mand{{background-color:#d93025;}} .rm-tag.adv{{background-color:#0073e5;}} .rm-tag.old{{background-color:#5f6368;}}
		.rm-list{{list-style:none;padding-left:0 !important;}}
		.rm-list li{{margin:0 0 10px;}}
		.rm-sup,.rm-sup a,.rm-sup .meta{{color:var(--tx2) !important;}}
		.rm-refs h4{{margin:10px 0 4px;}}
		.rm-form label,.article form label{{display:block;margin:8px 0;font-weight:bold;}}
		.rm-rig{{border:2px solid var(--bt1);border-radius:16px;padding:14px 18px;margin:14px 0;display:block;}}
		.rm-rig h3{{margin-top:0;}}
		.rm-rig.rm-hl,.rm-new{{border-color:#1f7a52;}}
		.rm-due{{font-family:Verdana,sans-serif;font-size:13px;font-weight:bold;color:#fff;background-color:#1f7a52;border-radius:999px;padding:2px 10px;vertical-align:3px;white-space:nowrap;}}
		.rm-due.warn{{background-color:#a15c00;}}.rm-due.over{{background-color:#d93025;}}
		.rm-err{{border-color:#d93025;}}
		a.rm-btn{{display:inline-block;text-decoration:none;}}
		.rm-link{{background:none;border:none;padding:0;color:var(--lk1);text-decoration:underline;font:inherit;cursor:pointer;}}
		.rm-hp{{position:absolute;left:-9999px;}}
		.rg-linked{{border-left:4px solid #1f7a52;padding:4px 10px;margin:8px 0;}}
		.rg-rec{{border-top:1px solid var(--bt1);padding-top:8px;margin-top:10px;}}
		.rg-rec h4{{margin:4px 0 6px;font-size:17px;}}
		.rg-scroll{{overflow-x:auto;}}
		.rg-info{{border-collapse:collapse;margin:4px 0 10px;}}.rg-info th{{text-align:left;padding:2px 12px 2px 0;font-weight:600;vertical-align:top;}}.rg-info td{{padding:2px 0;}}.rg-photos{{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;}}.rg-photo{{display:flex;flex-direction:column;align-items:flex-start;gap:2px;font-size:13px;}}.rg-photo img{{width:140px;height:105px;object-fit:cover;border-radius:8px;border:1px solid var(--bt1);display:block;}}.article form input[type=file]{{width:100%;max-width:100%;box-sizing:border-box;}}.rg-log{{border-collapse:collapse;font-size:14px;}}.rg-log th,.rg-log td{{text-align:left;padding:3px 8px 3px 0;white-space:nowrap;}}
		.rm-rig summary{{cursor:pointer;margin-top:8px;color:var(--tx2);}}
		.rg-mk{{display:flex;flex-direction:column;gap:4px;}}.rg-mk .rg-other{{display:none;}}.rg-mk:has(option.rg-o:checked) .rg-other{{display:block;}}
		.rm-gear{{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px;}}
		.article form select{{display:block;width:100%;max-width:100%;box-sizing:border-box;font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}}
		.article form input{{font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;}}
	</style>"""
    # Model boxes suggest the models of whichever maker is picked next to them (datalists from rm_model_lists()).
    MODEL_JS = (f'<script nonce="{NONCE}">document.addEventListener("change",function(e){{var s=e.target,m;if(s.tagName!=="SELECT"||!(m=(s.name||"").match(/^(?:parts|card)\\[(\\w+?)\\](?:\\[mfr\\])?$/)))return;'
                'var i=s.form&&s.form.querySelector(\'[data-model-for="\'+m[1]+\'"]\');if(!i)return;var o=s.options[s.selectedIndex],dl=o&&o.getAttribute("data-dl");'
                'if(!dl&&o){var mk=o.value.indexOf("mk:")===0?o.value.slice(3):o.value;[].forEach.call(document.querySelectorAll(\'datalist[id^="rmm-\'+m[1]+\'-"]\'),function(d){if(d.getAttribute("data-mk")===mk)dl=d.id;});}'
                'if(dl)i.setAttribute("list",dl);else i.removeAttribute("list");});</script>\n')
    PHOTO_JS = f"""<script nonce="{NONCE}">document.addEventListener("change",function(e){{var i=e.target;if(!i.matches||!i.matches("input[data-shrink]")||!i.files||!i.files[0]||!window.DataTransfer)return;
    var f=i.files[0];if(!/^image\\//.test(f.type)||f.size<1500000)return;var u=URL.createObjectURL(f),m=new Image();m.onload=function(){{var k=Math.min(1,2000/Math.max(m.width,m.height)),c=document.createElement("canvas");
    c.width=Math.round(m.width*k);c.height=Math.round(m.height*k);c.getContext("2d").drawImage(m,0,0,c.width,c.height);URL.revokeObjectURL(u);c.toBlob(function(b){{if(!b)return;var d=new DataTransfer();
    d.items.add(new File([b],"card.jpg",{{type:"image/jpeg"}}));i.files=d.files;}},"image/jpeg",0.85);}};m.src=u;}});</script>"""
    # /myrig/: one page for a jumper's rigs. Signed in: their rigs, reminders, riggers, manuals and bulletins (from PHP).
    # Not signed in: the same My Rig tool as the homepage (browser only) plus "Email me my link".
    rm_page = page("/myrig/", "My Rig: Repack Dates, Gear, Manuals and Bulletins | Sky Manuals",
                   "Your reserve repack dates and reminders, your gear, its manuals and service bulletins, and your riggers, in one place.", "<?php echo $view; ?>",
                   csp=RCSP, robots='\n<meta name="robots" content="noindex">',
                   scripts=MODEL_JS + PHOTO_JS + '\n<script nonce="' + NONCE + '">(function(){function op(){var e=location.hash&&document.getElementById(location.hash.slice(1));if(e&&e.tagName==="DETAILS"){e.open=true;e.scrollIntoView();}}window.addEventListener("hashchange",op);op();})();</script>'
                   + '\n<?php if (!$p) { ?>\n<script nonce="' + NONCE + '">\n' + read("pages/myrig.js") + '\n</script>\n<?php } ?>')
    rm_page = rm_page.replace("</head>", RM_CSS + "\n<?php if (!$p) { ?>\n" + LIB_CSS + "\n" + LIBRARY_CSS + "\n<?php } ?>\n</head>", 1)
    rm_page = rm_page.replace("</main>", "</main>\n<?php if (!$p) { ?>\n" + myrig_html() + "\n<?php } ?>", 1)
    RM_NAMES = {"container": "Container", "main": "Main canopy", "reserve": "Reserve canopy", "aad": "AAD", "altimeter": "Altimeter"}
    gear_json = json.dumps({"names": RM_NAMES, "opts": {p: [[slugify(c["label"]), c["label"], MAKERS[c["maker"]]["name"]] for c in LIBD["my_rig"][p]] for p in RM_NAMES}, "models": GEAR_MODELS},
                           separators=(",", ":"), ensure_ascii=False)
    gear_php = "<?php define('RM_GEAR', '" + gear_json.replace("\\", "\\\\").replace("'", "\\'") + "'); ?>\n"
    # one copy of the gear lists, next to the server code, so every page and the cron job read the same lists
    with open(os.path.join(HERE, "..", "server", "reminders", "gear.php"), "w", encoding="utf-8") as gf:
        gf.write("<?php\n// Generated by src/build.py from src/manuals.json: do not edit by hand.\n" + gear_php[len("<?php "):].replace(" ?>", ""))
    # "Add your rigger" also finds the unclaimed lofts (src/riggers-unclaimed.json), as a constant like the locator pages
    _mr_unc = json.load(open(os.path.join(HERE, "riggers-unclaimed.json"), encoding="utf-8"))["listings"]
    assert rm_head.count("'/*UNC_JSON*/'") == 1
    rm_head = rm_head.replace("'/*UNC_JSON*/'", "'" + json.dumps(_mr_unc, ensure_ascii=False).replace("\\", "\\\\").replace("'", "\\'") + "'")
    write("myrig/index.php", rm_head.rstrip() + "\n" + rm_page)
    write("reminders/index.php", read("pages/reminders-forward.php"))
    # manuals and service bulletins for every gear choice, matched exactly as My Rig on the homepage matches them
    sbm = {}
    _dl = {i["href"]: i["label"] for sx in LIBD["sections"] for gx in sx["groups"] for i in g_items(gx)}
    for _p, _cs in LIBD["my_rig"].items():
        for c in _cs:
            _kw = [k.lower() for k in c["kw"]]; _nx = [k.lower() for k in c.get("nx", [])]
            _b = []
            for b, _ in maker_bulletins(c["maker"]):
                hay = (b["title"] + " " + b.get("applies_to", "") + " " + b.get("id", "")).lower()
                if any(k in hay for k in _kw) and not any(k in hay for k in _nx):
                    _b.append([b.get("date_display") or b.get("date") or "Undated", b["title"],
                               ("/viewer/?file=" + urllib.parse.quote("/download/" + b["file"], safe="/")) if b.get("file") else b.get("official", ""),
                               (b.get("type") or "").lower()[:4], bool(b.get("superseded")), b.get("date") or ""])
            sbm[slugify(c["label"])] = {"d": [[_dl[h], "/viewer/?file=" + urllib.parse.quote("/" + h, safe="/")] for h in c["docs"]], "b": _b}
    _sbj = json.dumps(sbm, separators=(",", ":"), ensure_ascii=False)
    with open(os.path.join(HERE, "..", "server", "reminders", "sbmatch.php"), "w", encoding="utf-8") as gf:
        gf.write("<?php\n// Generated by src/build.py from src/manuals.json and src/bulletins.json: do not edit by hand.\ndefine('RM_SB', '" + _sbj.replace("\\", "\\\\").replace("'", "\\'") + "');\n")
    write("reminders/api.php", read("pages/reminders-api.php"))
    write("reminders/me.php", read("pages/reminders-me.php"))

    # /my/: the dashboard (same sign-in as My Rig). Roles, rigs at a glance, membership and rating dates, demo jumps.
    MY_CSS = RM_CSS.replace("</style>", """
		.my-roles{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 12px;}
		.my-role{display:flex;align-items:center;gap:6px;border:2px solid var(--bt1);border-radius:20px;padding:6px 14px;cursor:pointer;font-weight:bold;}
		.my-role:has(input:checked){border-color:#1f7a52;background-color:rgba(46,163,114,0.15);}
		.my-panel{border-top:2px solid var(--bt1);margin-top:22px;padding-top:6px;}
		.my-list{padding-left:20px;}.my-list li{margin:8px 0;}
		.my-chip{display:inline-block;font-size:13px;font-weight:bold;border-radius:10px;padding:1px 9px;color:#fff;background-color:#2e7d32;}
		.my-chip.warn{background-color:#a15c00;}.my-chip.over{background-color:#d93025;}
		.my-rt{border-collapse:collapse;width:100%;}.my-rt th,.my-rt td{text-align:left;padding:6px 8px 6px 0;border-bottom:1px solid var(--bt1);vertical-align:top;}
		.my-ed summary,.my-scan summary,.my-pick summary,.my-del summary{cursor:pointer;}
		.my-add{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0;}
		.my-links ul{columns:2 260px;}.my-links li{margin:4px 0;break-inside:avoid;}
		.hidden{display:none;}
		.my-scan table{border-collapse:collapse;margin:8px 0;}.my-scan td{padding:4px 8px 4px 0;}
		.my-del{margin-top:30px;}
	</style>""")
    # The card reader loads PDF.js and Tesseract.js (WebAssembly) from this site, so /my/ allows 'self' scripts and wasm.
    MYCSP = (RCSP.replace("script-src 'nonce-", "script-src 'self' 'wasm-unsafe-eval' 'nonce-")
                 .replace("script-src-elem 'nonce-", "script-src-elem 'self' 'nonce-")
                 .replace("connect-src ", "connect-src 'self' "))
    assert MYCSP.count("'wasm-unsafe-eval'") == 1 and MYCSP.count("connect-src 'self'") == 1
    _myl = {r: [[u, t] for u, t in links if u != "/my/"] for r, links in ROLES}
    my_head, _ = read("pages/my.php").split("<!-- MY_BODY -->")
    assert my_head.count("'/*ROLES_JSON*/'") == 1
    my_head = my_head.replace("'/*ROLES_JSON*/'", "'" + json.dumps(_myl, ensure_ascii=False).replace("\\", "\\\\").replace("'", "\\'") + "'")
    my_page = page("/my/", "My SkyManuals: Dashboard | Sky Manuals", "Your SkyManuals dashboard: rigs and repack dates, USPA membership and rating expirations, demo jumps and quick links for your ratings.",
                   "<?php echo $view; ?>", csp=MYCSP, robots='\n<meta name="robots" content="noindex">',
                   scripts=f'<script nonce="{NONCE}">\n' + read("pages/mycard.js") + "\n</script>")
    write("my/index.php", my_head.rstrip() + "\n" + my_page.replace("</head>", MY_CSS + "\n</head>", 1))

# ---------- rigger portal (PHP; server code in server/reminders/riggers.php) ----------
HAS_RIGGERS = HAS_REMINDERS and os.path.exists(os.path.join(HERE, "pages", "riggers.php"))
if HAS_RIGGERS:
    RG_CSS = RM_CSS.replace("</style>", """
		.rm-due.none{{background-color:#5f6368;}}
		.rg-sb td,.rg-log td a b{{white-space:normal;}} .rg-sb td{{vertical-align:top;}} .rg-sb select,.rg-sb input[type=text]{{font-size:14px;padding:4px;max-width:220px;}}
		tr.rg-done td{{color:var(--tx2);}} .rg-attn{{border-color:#d93025;}} .rg-attn ul{{margin:4px 0;}} .rg-attn h2{{margin-top:0;}} .gl-row{{display:flex;gap:10px;flex-wrap:wrap;}} .gl-hist td{{white-space:normal;}} .gl-list details summary{{white-space:nowrap;}}
		.rg-top{{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;}}
		.rg-nav{{font-family:Verdana,sans-serif;font-size:15px;}}
		.rg-link{{background:none;border:0;color:var(--lk1);text-decoration:underline;cursor:pointer;font-size:15px;padding:0;}}
		.rg-grid{{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:0 14px;}}
		.rg-two{{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:0 18px;}}
		.article form .rg-check{{font-weight:normal;display:flex;gap:8px;align-items:flex-start;}}
		.article form .rg-check input{{margin-top:3px;}}
		.rg-ratings{{border:2px solid var(--bt1);border-radius:10px;padding:6px 12px 8px;margin:4px 0 12px;}}
		.rg-ratings legend{{font-weight:bold;padding:0 4px;}}
		.rg-rgroup{{display:flex;flex-wrap:wrap;align-items:center;gap:2px 18px;margin:4px 0;}}
		.rg-rgroup .meta{{flex-basis:100%;}}
		.rg-rgroup .rg-check{{margin:0;}}
		.article form input[type=text],.article form input[type=email],.article form input[type=tel],.article form input[type=search]{{width:100%;max-width:100%;box-sizing:border-box;}}
		.article form textarea{{display:block;width:100%;box-sizing:border-box;font-size:16px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);margin-top:4px;font-family:inherit;}}
		.rg-card,.rg-log{{border-collapse:collapse;width:100%;margin:8px 0;font-size:15px;}}
		.rg-card th,.rg-card td,.rg-log th,.rg-log td{{text-align:left;padding:4px 6px;border-bottom:1px solid var(--bt1);vertical-align:middle;}}
		.rg-card input,.article form .rg-card select{{width:100%;box-sizing:border-box;margin:0;}}
		.rm-rig details{{margin:8px 0;}}
		.rg-scroll{{overflow-x:auto;}}.rg-log td{{white-space:nowrap;}}
		.rg-st{{font-family:Verdana,sans-serif;font-size:12px;font-weight:bold;border-radius:999px;padding:2px 9px;white-space:nowrap;vertical-align:3px;color:#fff;background-color:#5f6368;}}
		.rg-st.ok{{background-color:#1f7a52;}}.rg-st.wait{{background-color:#a15c00;}}.rg-st.bad{{background-color:#d93025;}}
		.rm-hp{{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}}
		@media(max-width:700px){{.rg-card thead,.rg-card tr:first-child{{display:none;}}.rg-card tr,.rg-card td,.rg-card th{{display:block;}}.rg-card td{{border:0;padding:2px 0;}}.rg-card td input::placeholder{{color:var(--tx2);}}}}
	</style>""".replace("{{", "{").replace("}}", "}"))
    rg_src = read("pages/riggers.php")
    rg_head, _ = rg_src.split("<!-- RIGGERS_BODY -->")
    rg_page = page("/riggers/", "Rigger Portal: Repack Reminders for Your Customers | Sky Manuals",
                   "A free tool for parachute riggers: digital data cards, pack logs and repack reminders sent to your customers with your name on them.",
                   "<?php echo $view; ?>", csp=RCSP, scripts=MODEL_JS + PHOTO_JS).replace("</head>", RG_CSS + "\n</head>", 1)
    write("riggers/index.php", rg_head.rstrip() + "\n" + rg_page)
    ry_head, _ = read("pages/rigger-you.php").split("<!-- RIGGERS_BODY -->")
    ry_page = page("/riggers/you/", "Your Repack Reminders | Sky Manuals", "Your reserve repack dates from your rigger.", "<?php echo $view; ?>",
                   csp=RCSP, robots='\n<meta name="robots" content="noindex">').replace("</head>", RG_CSS + "\n</head>", 1)
    write("riggers/you/index.php", ry_head.rstrip() + "\n" + ry_page)
    so_head, _ = read("pages/signout.php").split("<!-- SIGNOUT_BODY -->")
    write("signout/index.php", so_head.rstrip() + "\n" + page("/signout/", "Logged Out | Sky Manuals", "You are logged out on this device.", "<?php echo $view; ?>",
                                                              csp=RCSP, robots='\n<meta name="robots" content="noindex">'))
    SG_CSS = RM_CSS.replace("</style>", """
		.sg-form label{display:block;font-weight:bold;margin:14px 0 4px;}
		.article .sg-form select,.article .sg-form input,.article .sg-form textarea{display:block;width:100%;max-width:640px;box-sizing:border-box;font-size:16px;padding:8px;border:2px solid var(--bt1);border-radius:8px;background-color:var(--bg2);color:var(--tx1);font-family:Verdana,sans-serif;}
		.sg-form .rm-btn{display:block;margin-top:16px;border:0;}
		.sg-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;}
		.sg-err{border:2px solid #d93025;border-radius:10px;padding:8px 12px;font-weight:bold;}
	</style>""", 1)
    sg_head, _ = read("pages/suggest.php").split("<!-- SUGGEST_BODY -->")
    write("suggest/index.php", sg_head.rstrip() + "\n" + page("/suggest/", "Send a Suggestion | Sky Manuals",
                                                              "Tell us about a missing manual, a tool you would like, or anything that is wrong on SkyManuals.com.",
                                                              "<?php echo $view; ?>", csp=RCSP).replace("</head>", SG_CSS + "\n</head>", 1))

# ---------- ideas board (/ideas/: vote and "yes, and"; server code in server/reminders/ideas.php) ----------
if HAS_RIGGERS and os.path.exists(os.path.join(HERE, "pages", "ideas.php")):
    ID_CSS = SG_CSS.replace("</style>", """
		.ideas{display:flex;flex-direction:column;gap:16px;margin:20px 0;}
		.idea{display:flex;gap:16px;align-items:flex-start;border:2px solid var(--bt1);border-radius:14px;padding:16px;background-color:var(--bg2);scroll-margin-top:90px;}
		.idea:target{border-color:#0073e5;}
		.idea .ib{flex:1;min-width:0;}
		.idea h2{margin:2px 0 8px;font-size:21px;}
		.idea .ib>p{margin:0 0 10px;}
		.iv-f{margin:0;flex:none;}
		.iv,.iv-done{display:flex;flex-direction:column;align-items:center;justify-content:center;width:64px;min-height:72px;box-sizing:border-box;border-radius:12px;font-family:Verdana,sans-serif;color:var(--tx1);}
		.iv{border:2px solid var(--bt1);background-color:var(--bg1);cursor:pointer;padding:6px 4px;}
		.iv:hover{border-color:#0073e5;}
		.iv.on{border-color:#0073e5;background-color:#0073e5;color:#fff;}
		.iv .ia{font-size:16px;line-height:1;}
		.iv b,.iv-done b{font-size:20px;line-height:1.3;}
		.iv .il,.iv-done span{font-size:12px;}
		.iv-done{flex:none;border:2px dashed var(--bt1);}
		.ist{display:inline-block;font:bold 12px Verdana,sans-serif;text-transform:uppercase;letter-spacing:.04em;border-radius:999px;padding:3px 10px;margin:0 0 6px !important;border:1px solid var(--bt1);color:var(--tx2);}
		.ist.st-planned{border-color:#0073e5;color:#0073e5;}
		.ist.st-building{border-color:#b26a00;color:#b26a00;}
		.ist.st-done{border-color:#1e8e3e;color:#1e8e3e;}
		.yes{list-style:none;padding:0;margin:10px 0;}
		.yes li{border-left:3px solid #0073e5;padding:6px 10px;margin:0 0 8px;background-color:var(--bg1);border-radius:0 8px 8px 0;}
		.ya summary{cursor:pointer;font-weight:bold;color:var(--lk1);display:inline-block;padding:4px 0;}
		.ya-f label{display:block;font-weight:bold;margin:10px 0 4px;}
		.article .ya-f textarea,.article .ya-f input{display:block;width:100%;max-width:640px;box-sizing:border-box;font-size:16px;padding:8px;border:2px solid var(--bt1);border-radius:8px;background-color:var(--bg1);color:var(--tx1);font-family:Verdana,sans-serif;}
		.ya-f .rm-btn{display:block;margin-top:12px;border:0;}
		.ya-ok{border:2px solid #1e8e3e;border-radius:10px;padding:8px 12px;font-weight:bold;}
		.iv-msg{font-size:14px;color:#d93025;font-weight:bold;}
		@media(max-width:600px){.idea{gap:12px;padding:12px;}.iv,.iv-done{width:54px;min-height:64px;}.idea h2{font-size:18px;}}
	</style>""", 1)
    # votes go through without a page reload when scripts run; the plain form still works without them
    ID_JS = f'''<script nonce="{NONCE}">document.addEventListener("submit",function(e){{var f=e.target.closest&&e.target.closest(".iv-f");if(!f)return;e.preventDefault();
var b=f.querySelector(".iv");b.disabled=true;
fetch("/ideas/",{{method:"POST",body:new FormData(f),headers:{{"X-SM":"vote"}},credentials:"same-origin"}}).then(function(r){{return r.json();}}).then(function(d){{b.disabled=false;
var card=f.closest(".idea"),m=card.querySelector(".iv-msg");if(m)m.remove();
if(!d.ok){{m=document.createElement("p");m.className="iv-msg";m.setAttribute("role","alert");m.textContent=d.msg||"That vote did not go through.";card.querySelector(".ib").prepend(m);return;}}
b.classList.toggle("on",d.voted);b.setAttribute("aria-pressed",d.voted?"true":"false");b.querySelector("b").textContent=d.votes;b.querySelector(".il").textContent=d.voted?"Voted":"Vote";
b.setAttribute("aria-label","Vote for this idea, "+d.votes+(d.votes===1?" vote":" votes"));}}).catch(function(){{f.submit();}});}});</script>'''
    id_head, _ = read("pages/ideas.php").split("<!-- IDEAS_BODY -->")
    write("ideas/index.php", id_head.rstrip() + "\n" + page("/ideas/", "Ideas Board: Vote on What We Build Next | Sky Manuals",
                                                            "Vote for the SkyManuals.com features you want next, and build on ideas with a yes, and. Free tools for skydivers, instructors, riggers and DZOs.",
                                                            "<?php echo $view; ?>", csp=RCSP, scripts=ID_JS).replace("</head>", ID_CSS + "\n</head>", 1))


# ---------- rigger locator (/riggers/find/ map, /riggers/find/add/ listings; server code in server/reminders/locator.php) ----------
if HAS_RIGGERS and HAS_DZ and os.path.exists(os.path.join(HERE, "pages", "rigfind.php")):
    RLCSP = DCSP.replace("connect-src ", "connect-src 'self' https://photon.komoot.io ", 1)
    assert RLCSP.count("photon.komoot.io") == 1
    RL_CSS = RG_CSS.replace("</style>", """
		#rl-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px;}
		#rl-tools.hidden{display:none;}
		#rl-tools input,#rl-tools select,#rl-tools button{font-family:Verdana,sans-serif;font-size:15px;padding:6px 10px;border-radius:8px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		#rl-tools input{flex:1 1 220px;}
		#rl-tools button{background-color:#0073e5;border-color:#0073e5;color:#fff;cursor:pointer;}
		#rl-tools .rl-dzt{font-size:14px;display:flex;gap:4px;align-items:center;}
		#rl-map{height:60vh;min-height:360px;border-radius:12px;margin-bottom:8px;z-index:0;}
		.rl-card{font-family:Verdana,sans-serif;font-size:14px;line-height:1.5;}
		#rl-list .rl-card{border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;margin:0 0 10px;}
		.rl-rate{display:inline-block;font-size:12px;font-weight:bold;color:#fff;background-color:#1f7a52;border-radius:999px;padding:0 8px;margin-left:6px;}
		.rl-svcs{font-size:13px;}
		.rl-about{font-style:italic;}
		.rl-contact{margin-top:4px;font-weight:bold;}
		.rl-show{margin-top:6px;font-size:13px;background:none;border:0;color:var(--lk1);text-decoration:underline;cursor:pointer;padding:0;}
		.rl-cta{margin-top:18px;}
		.rl-utag{display:inline-block;font-size:12px;font-weight:bold;color:#fff;background-color:#b85c00;border-radius:999px;padding:0 8px;margin-left:6px;}
		#rl-list .rl-unc{border-color:#f28c28;}
		.rl-unote{font-size:12px;margin-top:4px;}
		.rl-claim{margin-bottom:16px;border-color:#f28c28;}
		.rl-cta .rm-btn{display:inline-block;text-decoration:none !important;color:#fff !important;}
		.rl-live{color:var(--ok);font-weight:bold;} .rl-wait{color:var(--warn);font-weight:bold;} .rl-off{color:#d93025;font-weight:bold;}
		.hidden{display:none;}
	</style>""", 1)
    _dzlite = [{k: d.get(k) for k in ("name", "city", "state", "lat", "lng", "website", "uspa_id")} for d in dzs]
    rf_head, _ = read("pages/rigfind.php").split("<!-- RIGFIND_BODY -->")
    # Unclaimed business listings (src/riggers-unclaimed.json) go into both PHP pages as a constant; the pages
    # leave out any that were removed or claimed (rl_hidden in the database).
    _unc = json.load(open(os.path.join(HERE, "riggers-unclaimed.json"), encoding="utf-8"))["listings"]
    assert len({u["id"] for u in _unc}) == len(_unc) and all(re.fullmatch(r"[a-z0-9-]{3,80}", u["id"]) for u in _unc)
    _unc_php = "'" + json.dumps(_unc, ensure_ascii=False).replace("\\", "\\\\").replace("'", "\\'") + "'"
    assert rf_head.count("'/*UNC_JSON*/'") == 1
    rf_head = rf_head.replace("'/*UNC_JSON*/'", _unc_php)
    rf_page = page("/riggers/find/", "Find a Parachute Rigger Near You: Reserve Repacks and Rigging | Sky Manuals",
                   "Find an FAA-certificated parachute rigger near you for reserve repacks, AAD service, repairs and inspections, plus every US dropzone to ask about rigging.",
                   "<?php echo $view; ?>", csp=RLCSP,
                   scripts=(f'<script src="/dropzones/leaflet/leaflet.js"></script>\n'
                            f'<script nonce="{NONCE}">window.DZ=' + json.dumps(_dzlite, separators=(",", ":")).replace("</", "<\\/") + ';</script>\n'
                            f'<script nonce="{NONCE}">\n' + read("pages/rigfind.js") + "\n</script>"))
    write("riggers/find/index.php", rf_head.rstrip() + "\n" + rf_page.replace("</head>", f'<style nonce="{SNONCE}">\n{LEAFLET_CSS}\n</style>\n' + RL_CSS + "\n</head>", 1))
    ra_head, _ = read("pages/rigadd.php").split("<!-- RIGADD_BODY -->")
    _dzpts = {f'{d["name"]} ({d["city"]}, {d["state"]})': [d["lat"], d["lng"]] for d in sorted(dzs, key=lambda d: (d["state"], d["name"].lower()))}
    assert all(u["dz"] == "" or u["dz"] in _dzpts for u in _unc), "unclaimed listing dz must match a dropzone label"
    assert ra_head.count("'/*DZS_JSON*/'") == 1 and ra_head.count("'/*UNC_JSON*/'") == 1
    ra_head = ra_head.replace("'/*UNC_JSON*/'", _unc_php)
    ra_head = ra_head.replace("'/*DZS_JSON*/'", "'" + json.dumps(_dzpts, ensure_ascii=False).replace("\\", "\\\\").replace("'", "\\'") + "'")
    write("riggers/find/add/index.php", ra_head.rstrip() + "\n" + page("/riggers/find/add/", "List Your Rigging Services on the Rigger Locator | Sky Manuals",
                                                                     "Free listing for FAA-certificated parachute riggers, so jumpers near you can find you.",
                                                                     "<?php echo $view; ?>", csp=RCSP, robots='\n<meta name="robots" content="noindex">').replace("</head>", RL_CSS + "\n</head>", 1))


# ---------- demo team briefings (/winds/demo/team/; server code in server/reminders/teams.php) ----------
if HAS_WINDS and HAS_RIGGERS and os.path.exists(os.path.join(HERE, "pages", "team.php")):
    TCSP = DMCSP  # the briefing carries the whole planner (map tiles, radar, alerts)
    assert "form-action 'self'" in TCSP
    TB_CSS = RG_CSS.replace("</style>", """
		.t-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px;}
		.t-rows{display:block;}
		.t-row{display:grid;grid-template-columns:1fr 1.3fr 1fr 2fr;gap:0 10px;border-bottom:1px dashed var(--bt1);margin-bottom:6px;}
		.t-row2{grid-template-columns:1fr 1.4fr;}
		@media(max-width:700px){.t-row{grid-template-columns:1fr 1fr;}}
		.article form input[type=url],.article form input[type=date],.article form input[type=time],.article form input[type=number]{width:100%;max-width:100%;box-sizing:border-box;}
		.t-share{border:2px solid #1f7a52;}
		.t-copy{display:flex;gap:8px;margin:8px 0;}
		.t-copy input{flex:1;min-width:0;font-size:15px;padding:8px 10px;border-radius:10px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}
		.t-when{font-size:18px;line-height:1.5;}
		.t-btns{display:flex;flex-wrap:wrap;gap:8px;}
		.t-btns .wbtn{text-decoration:none;font-size:15px;}
		.t-facts{display:grid;grid-template-columns:max-content 1fr;gap:4px 14px;margin:12px 0;}
		.t-facts dt{font-weight:bold;}.t-facts dd{margin:0;}
		.t-pre{white-space:normal;}
		.t-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px;}
		.t-card{border:2px solid var(--bt1);border-radius:12px;padding:8px 12px;display:flex;flex-direction:column;gap:2px;}
		.t-tel{font-size:18px;font-weight:bold;}
		.t-docs li{margin:6px 0;}
		.t-inline{display:inline;}
		.t-up{margin-top:10px;}
		.t-wt{border-collapse:collapse;margin:8px 0;}
		.t-wt th,.t-wt td{text-align:left;padding:4px 12px 4px 0;border-bottom:1px solid var(--bt1);}
		.t-wkt{white-space:nowrap;}.t-wkt svg{width:20px;height:20px;vertical-align:-5px;}
		.t-edit summary{cursor:pointer;font-size:18px;}
		.t-chips{line-height:2.2;}.t-chip{font:14px Verdana,sans-serif;padding:3px 10px;border-radius:14px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);cursor:pointer;}.t-chip:disabled{opacity:0.45;}
		.t-mine{margin:8px 0;}
	</style>""")
    tb_head, _ = read("pages/team.php").split("<!-- TEAM_BODY -->")
    tb_page = page("/winds/demo/team/", "Demo Team Briefing | Sky Manuals", "One link for your demo team: location, live winds at TOT, schedule, contacts, ground crew, jumpers and paperwork.",
                   "<?php echo $view; ?>\n<?php if ($planOn) { ?>\n<div class=\"d-embed<?php echo $edit ? '' : ' d-ro'; ?>\">\n" + PLAN_HTML
                   + f"</div>\n<script nonce=\"{NONCE}\">window.DEMO_EMBED=<?php echo json_encode($emb, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>\n<?php }} ?>\n<?php echo $viewB; ?>",
                   csp=TCSP, robots='\n<meta name="robots" content="noindex, nofollow">',
                   scripts=(f'<?php if ($planOn) {{ ?><script src="/dropzones/leaflet/leaflet.js"></script>\n<script nonce="{NONCE}">{wdata}</script><?php }} ?>\n'
                            f'<script nonce="{NONCE}">\n' + read("pages/windcore.js") + f'\n</script>\n<script nonce="{NONCE}">\n' + read("pages/team.js") + "\n</script>\n"
                            f'<?php if ($planOn) {{ ?><script nonce="{NONCE}">\n' + read("pages/demo.js") + "\n</script><?php } ?>"))
    write("winds/demo/team/index.php", tb_head.rstrip() + "\n" + tb_page.replace("</head>", W_CSS + "\n" + DM_CSS + "\n" + TB_CSS + "\n</head>", 1))
    write("winds/demo/team/file.php", read("pages/team-file.php"))

HAS_PRIVACY = os.path.exists(os.path.join(HERE, "pages", "privacy.html"))
if HAS_PRIVACY:
    pv = read("pages/privacy.html")
    m = re.match(r"<!--\s*title:(.*?)\|\s*description:(.*?)\|\s*updated:\s*(\S+)\s*-->", pv)
    pv_title, pv_desc, pv_updated = m.group(1).strip(), m.group(2).strip(), m.group(3)
    write("privacy/index.html", page("/privacy/", pv_title, pv_desc, pv))

# ---------- 404: a missing address lands here (ErrorDocument in .htaccess), never on the server's bare page ----------
NF_BODY = """<h1>We can't find that page</h1>
<p>The address may be old, or the page may have moved. Search the library, or pick where you were headed.</p>
<form action="/" method="get" class="nf-search" role="search"><label for="nf-q" class="nf-lab">Search manuals</label>
<input type="search" id="nf-q" name="q" placeholder="Manuals, dropzones, winds... try SIM or Eloy" autocomplete="off"><button type="submit" class="rm-btn">Search</button></form>
<ul class="nf-links">
<li><a href="/">Manual library</a></li>
<li><a href="/bulletins/">Service bulletins</a></li>
<li><a href="/dropzones/">Find a dropzone</a></li>
<li><a href="/winds/">Winds aloft</a></li>
<li><a href="/myrig/">My Rig</a></li>
<li><a href="/riggers/find/">Find a rigger</a></li>
</ul>
<p>Followed a link here from our site or a manual? <a href="/suggest/?topic=wrong">Tell us it's broken</a> and we'll fix it.</p>"""
NF_CSS = f"""<style nonce="{SNONCE}">
.nf-search{{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:16px 0 20px;}}
.nf-lab{{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);}}
.nf-search input{{flex:1 1 220px;font-size:16px;padding:8px 14px;border-radius:999px;border:2px solid var(--bt1);background-color:var(--bg2);color:var(--tx1);}}
.nf-links{{columns:2;column-gap:24px;}}
.nf-links a{{display:inline-block;padding:5px 0;}}
</style>"""
write("404.html", page("/404.html", "Page not found | SkyManuals.com", "That page isn't here. Search the skydiving manual library or pick a section.", NF_BODY,
                       csp=CSP.replace("form-action 'none'", "form-action 'self'"),
                       robots='\n<meta name="robots" content="noindex">').replace("</head>", NF_CSS + "\n</head>", 1))

# ---------- one page per PDF: /manuals/<maker>/<doc>/ and /bulletins/<maker>/<id>/ ----------
# The page IS the viewer (the PDF opens right away), with an "About" section under it for search engines.
# Each PDF also gets a Link rel="canonical" header pointing here (download/.htaccess), so Google lists
# the page instead of the bare file, and a catalog (manuals/catalog.json) the stats job uses.
DOC_PAGES = []      # (url, lastmod) for the sitemap
DOCS = {}           # "uspa/S&TA Handbook.pdf" -> doc dict
PDFMETA = jload(read("pdfmeta.json")) if os.path.exists(os.path.join(HERE, "pdfmeta.json")) else {}
PDFMETA.pop("_about", None)
if HAS_SB:
    def _ld(obj):
        return f'<script type="application/ld+json" nonce="{NONCE}">' + json.dumps(obj, ensure_ascii=False).replace("</", "<\\/") + "</script>"
    LIBFILES = jload(read("library.json"))["files"]
    SB_MAKER_SLUG = {}
    for _slug, _mk in MAKERS.items():
        for _n in _mk.get("bulletins", []):
            SB_MAKER_SLUG.setdefault(_n, _slug)
    used = set()

    def uniq(url):
        base, k = url, 2
        while url in used:
            url = base[:-1] + f"-{k}/"; k += 1
        used.add(url)
        return url

    def human_size(n):
        return f"{n / 1e6:.1f} MB" if n >= 1e6 else f"{max(1, round(n / 1e3))} KB"

    for sec in LIBD["sections"]:
        for g in sec["groups"]:
            for it in g_items(g):
                h = it["href"]
                sib = g["items"] if it in g["items"] else g.get("more", [])
                if it.get("kind") != "download" or not h.lower().endswith(".pdf"):
                    continue
                f = h[len("download/"):]
                if f in DOCS:
                    continue
                mslug = g.get("maker") or sec["id"]
                mk = MAKERS.get(g.get("maker") or "")
                DOCS[f] = {"file": f, "title": it["label"], "kind": "manual",
                           "url": uniq(f"/manuals/{mslug}/{slugify(it['label'].replace('&', ''))}/"),
                           "maker": mk["full"] if mk else "", "maker_url": f"/manuals/{g['maker']}/" if mk else "/",
                           "maker_name": mk["name"] if mk else "", "category": sec["title"], "group": g["name"],
                           "edition": LIBFILES.get(f, {}).get("edition", ""), "official": LIBFILES.get(f, {}).get("official", ""),
                           "siblings": [x["href"][len("download/"):] for x in sib if x.get("kind") == "download" and x["href"] != h and x["href"].lower().endswith(".pdf")][:12]}
    for m in SBD["makers"]:
        mslug = SB_MAKER_SLUG.get(m["name"])
        mk = MAKERS.get(mslug or "")
        dslug = mslug or slugify(m["name"])
        for b in m.get("bulletins", []):
            if not b.get("file") or b["file"] in DOCS:
                continue
            t = (b.get("id") + ": " if b.get("id") and b["id"].lower() not in b["title"].lower() else "") + b["title"]
            DOCS[b["file"]] = {"file": b["file"], "title": t, "kind": "bulletin",
                               "url": uniq(f"/bulletins/{dslug}/{slugify(b.get('id') or b['title'])[:60].strip('-')}/"),
                               "maker": mk["full"] if mk else m["name"], "maker_url": f"/manuals/{mslug}/" if mk else "/bulletins/",
                               "maker_name": mk["name"] if mk else m["name"], "category": "Service bulletins", "group": m["name"],
                               "edition": b.get("date_display", ""), "official": b.get("official", ""), "bulletin": b,
                               "siblings": [x["file"] for x in m.get("bulletins", []) if x.get("file") and x["file"] != b["file"]][:12]}

    DOC_CSS = VIEWER_CSS.replace("</style>", """
		#pv-bar h1{{margin:0;}}
		#pv-bar .pv-sub{{flex:1 1 100%;text-align:center;font-size:13px;color:var(--tx2);}}
		#pv-bar .pv-sub a{{background:none;padding:0;color:var(--tx2);text-decoration:underline;font-size:13px;}}
		.pv-about{{max-width:860px;margin:0 auto;padding:10px 20px 30px;font-family:Verdana,sans-serif;color:var(--tx1);line-height:1.55;}}
		.pv-about h2{{font-family:merienda;font-size:22px;}}
		.pv-about dl{{display:grid;grid-template-columns:max-content 1fr;gap:4px 14px;}}
		.pv-about dt{{font-weight:bold;}}
		.pv-about dd{{margin:0;}}
		.pv-about blockquote{{margin:8px 0;padding:8px 14px;border-left:3px solid var(--bt1);color:var(--tx2);font-size:14px;}}
		.pv-about ul{{columns:2 240px;}}
		.pv-about .sources{{font-size:13px;color:var(--tx2);}}
		@media(max-width:600px){{#pv-bar{{gap:6px;padding:6px;}}#pv-bar .pv-sub{{display:none;}}#pv-bar a,#pv-bar button,#pv-bar span{{font-size:13px;}}#pv-bar a,#pv-bar button{{padding:3px 8px;}}}}
		@media print{{#pv-bar,.pv-about,#header,#site-footer{{display:none;}}}}
	</style>""".replace("{{", "{").replace("}}", "}"))

    def doc_page(d):
        f, meta = d["file"], PDFMETA.get(d["file"], {})
        pdf = "/download/" + urllib.parse.quote(f, safe="/")
        b = d.get("bulletin") or {}
        facts = []
        if d["maker"]: facts.append(("Publisher", f'<a href="{d["maker_url"]}">{E(d["maker"])}</a>'))
        facts.append(("Type", E(d["category"] if d["kind"] == "bulletin" else d["category"] + ", " + d["group"])))
        if b.get("id"): facts.append(("Bulletin", E(b["id"])))
        if b.get("type"): facts.append(("Kind", E(b["type"])))
        if d["edition"]: facts.append(("Date" if d["kind"] == "bulletin" else "Edition", E(d["edition"])))
        if b.get("applies_to"): facts.append(("Applies to", E(b["applies_to"])))
        if b.get("superseded"): facts.append(("Status", E(b.get("superseded_note") or "Superseded")))
        if meta.get("pages"): facts.append(("Pages", str(meta["pages"])))
        if meta.get("bytes"): facts.append(("PDF size", human_size(meta["bytes"])))
        if d["official"]: facts.append(("Official source", f'<a rel="noopener" target="_blank" href="{E(d["official"])}">{E(urllib.parse.urlparse(d["official"]).netloc)}</a>'))
        excerpt = (meta.get("text") or "")[:600]
        if len(meta.get("text") or "") > 600: excerpt = excerpt.rsplit(" ", 1)[0] + " ..."
        sib = [DOCS[x] for x in d["siblings"] if x in DOCS][:12]
        who = d["maker_name"] or "Sky Manuals"
        kindword = "service bulletin" if d["kind"] == "bulletin" else "manual"
        lead = d["title"] if not d["maker_name"] or d["maker_name"].lower() in d["title"].lower() else d["maker_name"] + " " + d["title"]
        title = f'{lead} PDF | Sky Manuals'
        if len(title) > 70: title = f'{lead} | Sky Manuals'
        if len(title) > 70: title = lead
        desc = (f'Read the {d["title"]}' + (f' ({d["maker"]})' if d["maker"] and d["maker_name"].lower() not in d["title"].lower() else "")
                + " online, or download the PDF free." + (f' {d["edition"]}.' if d["edition"] else "")
                + (f' {meta["pages"]} page{"s" if meta["pages"] != 1 else ""}.' if meta.get("pages") else "") + (" " + b["summary"] if b.get("summary") else ""))
        sub = " &middot; ".join(x for x in [E(d["maker"]) if d["maker"] else "", E(d["edition"]), f'{meta["pages"]} page{"s" if meta["pages"] != 1 else ""}' if meta.get("pages") else "", '<a href="#about">About this ' + kindword + '</a>'] if x)
        body = (f'<div id="pv-bar">\n<h1 id="pv-title">{E(d["title"])}</h1>\n<span class="pv-sub">{sub}</span>\n'
                f'<a id="pv-close" href="{d["maker_url"]}" title="Back (Esc)">&#10005; Close</a>\n'
                '<span>Page <span id="pv-page">1</span> of <span id="pv-total">' + str(meta.get("pages") or "?") + '</span></span>\n'
                '<button id="pv-zoomout" aria-label="Zoom out">&minus;</button>\n<button id="pv-zoomin" aria-label="Zoom in">+</button>\n'
                f'<a id="pv-print" href="{pdf}?print=1" target="_blank" rel="noopener" title="Opens the PDF in a new tab so you can print it">Print</a>\n'
                f'<a id="pv-download" href="{pdf}?dl=1" download="">Download PDF</a>\n</div>\n'
                f'<div id="pv-status"></div>\n<div id="pv-pages" data-file="{E("/download/" + f)}"></div>\n'
                f'<section class="pv-about" id="about">\n<h2>About this {kindword}</h2>\n'
                + (f'<p>{E(b["summary"])}</p>' if b.get("summary") else "")
                + "<dl>" + "".join(f"<dt>{k}</dt><dd>{v}</dd>" for k, v in facts) + "</dl>"
                + (f'<p><b>From the first pages:</b></p><blockquote>{E(excerpt)}</blockquote>' if len(excerpt) > 60 else "")
                + (f'<h2>More from {E(d["maker_name"] or d["group"])}</h2><ul>' + "".join(f'<li><a href="{x["url"]}">{E(x["title"])}</a></li>' for x in sib) + "</ul>" if sib else "")
                + '<p><a href="' + d["maker_url"] + '">All ' + E(d["maker_name"] or "") + (' manuals and bulletins' if d["maker_name"] else 'manuals') + '</a> &middot; <a href="/">Full manual library</a> &middot; <a href="/bulletins/">Service bulletins</a> &middot; <a href="/#myrig">My Rig and repack reminders</a></p>'
                + '<p class="sources">This document belongs to its publisher and is kept here so it is easy to find. Always check the official source for the latest version; it wins if anything here differs.</p>\n</section>')
        dld = _ld({"@context": "https://schema.org", "@type": "DigitalDocument", "name": d["title"], "url": SITE + d["url"],
                   "description": desc, "encodingFormat": "application/pdf", "contentUrl": SITE + pdf,
                   **({"author": {"@type": "Organization", "name": d["maker"]}} if d["maker"] else {}),
                   **({"numberOfPages": meta["pages"]} if meta.get("pages") else {}),
                   "isPartOf": {"@type": "WebSite", "name": "Sky Manuals", "url": SITE + "/"}})
        crumbs = _ld({"@context": "https://schema.org", "@type": "BreadcrumbList", "itemListElement": [
            {"@type": "ListItem", "position": 1, "name": "Sky Manuals", "item": SITE + "/"},
            {"@type": "ListItem", "position": 2, "name": d["maker_name"] or d["category"], "item": SITE + d["maker_url"]},
            {"@type": "ListItem", "position": 3, "name": d["title"], "item": SITE + d["url"]}]})
        out = page(d["url"], title, desc, body, csp=VCSP, main_class="pv",
                   scripts=f'<script type="module" nonce="{NONCE}">\n' + read("pages/viewer.js") + "\n</script>")
        return out.replace("</head>", DOC_CSS + "\n" + dld + "\n" + crumbs + "\n</head>", 1)

    doc_day = SBD.get("checked") or datetime.date.today().isoformat()
    for d in DOCS.values():
        write(d["url"].strip("/") + "/index.html", doc_page(d))
        DOC_PAGES.append((d["url"], doc_day))
    # Old /viewer/?file= links (bookmarks, My Rig) jump to the new page.
    _map = {"/download/" + f: d["url"] for f, d in DOCS.items()}
    write("manuals/catalog.json", json.dumps([{"file": f, "url": d["url"], "title": d["title"], "maker": d["maker_name"], "kind": d["kind"]} for f, d in DOCS.items()], ensure_ascii=False, indent=0))
    # the search box's suggestions: every document, maker page and tool, plus the shorthand people type (SIM, IRM...)
    _tools = [["Winds aloft", "/winds/", "Tool", "t", "wind forecast weather uppers jump run spot"],
              ["Demo jump planner", "/winds/demo/", "Tool", "t", "demo wdi time on target landing area"],
              ["Dropzone map", "/dropzones/", "Tool", "t", "dropzone dz map directions where to jump"],
              ["Service bulletins", "/bulletins/", "Tool", "t", "bulletin sb psb ad airworthiness directive"],
              ["My Rig: repack reminders", "/myrig/", "Tool", "t", "my rig repack reminder reserve gear"],
              ["Find a rigger", "/riggers/find/", "Tool", "t", "rigger repack loft near me"],
              ["Rigger portal", "/riggers/", "Tool", "t", "rigger portal data card pack log customers"],
              ["Cutaway finder", "/cutaway/", "Tool", "t", "cutaway lost main freebag handles"],
              ["Start Skydiving", "/start/", "Guide", "t", "tandem aff first jump a license student"],
              ["Load organizing and DZ safety", "/safety/", "Guide", "t", "safety exit order load organizing separation"],
              ["What's new", "/updates/", "Site", "t", "updates new changes"],
              ["Skydiving news", "/news/", "Site", "t", "news headlines faa uspa"],
              ["My SkyManuals", "/my/", "Tool", "t", "my dashboard ratings expiration uspa membership card reminders"],
              ["Demo team briefings", "/winds/demo/team/", "Tool", "t", "demo team briefing time on target paperwork"],
              ["List your rigging loft", "/riggers/find/add/", "For riggers", "t", "rigger loft listing add my loft"],
              ["All manuals by maker", "/manuals/", "Library", "t", "manuals library makers index"],
              ["Support the site", "/support/", "Site", "t", "donate support venmo paypal"],
              ["Ideas board: vote on what we build next", "/ideas/", "Site", "t", "ideas vote voting feature request roadmap wishlist upvote"],
              ["Send a suggestion", "/suggest/", "Site", "t", "suggestion feedback idea contact"],
              ["Get help", "/suggest/?topic=help", "Site", "t", "help sign in problem contact"],
              ["Privacy", "/privacy/", "Site", "t", "privacy data cookies"]]
    _alias = jload(read("search_aliases.json"))["aliases"]
    _sd = {"d": [[d["title"], d["url"], d["maker_name"], "b" if d["kind"] == "bulletin" else "m",
                  " ".join(filter(None, [d.get("maker", ""), d.get("group", ""), d.get("category", "")]))] for d in DOCS.values()]
                + [[m["full"], f"/manuals/{s}/", "All manuals and bulletins", "k", m["name"]] for s, m in MAKERS.items()]
                + _tools + SEARCH_PLACES + SEARCH_SECTIONS,
           "a": _alias,
           "r": _search_roles()}
    write("manuals/search.json", json.dumps(_sd, ensure_ascii=False, separators=(",", ":")))
    _redir = (f'<script nonce="{NONCE}">(function(){{var M=' + json.dumps(_map, ensure_ascii=False).replace("</", "<\\/")
              + ';var q=new URLSearchParams(location.search),k=q.get("file")||"",u=Object.prototype.hasOwnProperty.call(M,k)&&M[k];if(u){var p=q.get("page");location.replace(u+(p?"?page="+encodeURIComponent(p):"")+location.hash);}})();</script>')
    vh = open(os.path.join(OUT, "viewer/index.html"), encoding="utf-8").read()
    write("viewer/index.html", vh.replace("</head>", _redir + "\n</head>", 1))

    # Point every built page's preview links at the new pages, and tag Download buttons (?dl=1) so the stats can tell them apart.
    def _fix_links(text):
        def rep(m):
            fpath = urllib.parse.unquote(html.unescape(m.group(1)))
            d = DOCS.get(fpath[len("/download/"):])
            if not d:
                return m.group(0)
            pg = re.search(r"page=(\d+)", html.unescape(m.group(2) or ""))
            return d["url"] + (f"?page={pg.group(1)}" if pg else "")
        text = re.sub(r'/viewer/\?file=([^"&#\s]+)((?:&amp;|&)page=\d+)?', rep, text)
        def dl(m):
            fpath = urllib.parse.unquote(html.unescape(m.group(2)))
            return m.group(0) if fpath not in DOCS else f'{m.group(1)}{m.group(2)}?dl=1"'
        return re.sub(r'(href="/?download/)([^"?]+\.pdf)"(?=[^>]*download)', dl, text)
    for root, _dirs, files in os.walk(OUT):
        for fn in files:
            if fn.endswith(".html") or (fn.endswith(".php") and fn.startswith("index")):
                fp = os.path.join(root, fn)
                if fp.endswith(os.path.join("viewer", "index.html")):
                    continue
                t = open(fp, encoding="utf-8").read()
                t2 = _fix_links(t)
                if t2 != t:
                    open(fp, "w", encoding="utf-8").write(t2)

    # Apache rules for /download/: canonical Link header per PDF, attachment for ?dl=1.
    def _rx(fp):  # spaces and symbols may arrive decoded or %-encoded
        return "^" + re.sub(r"[^A-Za-z0-9/_-]", "(.|%[0-9A-Fa-f]{2})", fp) + "$"  # decoded or still %-encoded
    ht = ["# Built by src/build.py. Do not edit on the server.",
          "RewriteEngine On",
          "# (rewrite rules here replace the site-wide ones, so repeat the https + www redirect)",
          "# The password-protected dev copy (dev.skymanuals.com) reads these same PDFs through a link: leave it be.",
          "RewriteCond %{HTTP_HOST} ^dev\\.skymanuals\\.com$ [NC]", "RewriteRule ^ - [L]",
          "RewriteCond %{HTTPS} off [OR]", "RewriteCond %{HTTP_HOST} !^www\\. [NC]",
          "RewriteRule ^(.*)$ https://www.skymanuals.com/download/$1 [L,R=301]",
          "# A scraper that pulled the whole library on 2026-12-17 posing as an out-of-date Chrome on Windows (exactly this",
          "# browser string, nothing added): no PDFs for it. Real Chrome updates itself, so people almost never send it.",
          "RewriteCond %{HTTP_USER_AGENT} ^Mozilla/5\\.0\\s\\(Windows\\sNT\\s10\\.0;\\sWin64;\\sx64\\)\\sAppleWebKit/537\\.36\\s\\(KHTML,\\slike\\sGecko\\)\\sChrome/152\\.0\\.0\\.0\\sSafari/537\\.36$",
          "RewriteRule ^ - [F]",
          "# Only documents live here: nothing in this folder ever runs as a program or a page.",
          "Options -Indexes -ExecCGI -Includes",
          '<FilesMatch "\\.(php\\d?|phtml|phar|pht|shtml|s?html?|cgi|pl|py|sh|svg|js)$">', "Require all denied", "</FilesMatch>",
          "# Each PDF names its page as the canonical version, so search results lead to the page."]
    for f, d in DOCS.items():
        ht.append(f'SetEnvIf Request_URI "{_rx("/download/" + f)}" SMDOC={d["url"]}')
    ht += ['<IfModule mod_headers.c>',
           'Header set Link \'<https://www.skymanuals.com%{SMDOC}e>; rel="canonical"\' env=SMDOC',
           '<If "%{QUERY_STRING} =~ /(^|&)dl=1/">', 'Header set Content-Disposition "attachment"', '</If>',
           '</IfModule>']
    write("download/.htaccess", "\n".join(ht) + "\n")

# ---------- private admin page: its own address, https://admin.skymanuals.com/ ----------
# A separate origin, so nothing on www (where the public pages live) can read or drive it. The host keeps every
# web root inside public_html, so it lives in public_html/admin.skymanuals.com and answers only on its own name.
# Locked with the same password file cPanel Directory Privacy made for the old /admin/ folder (outside the web root).
ADMIN_AUTH = """AuthType Basic
AuthName "SkyManuals admin"
AuthUserFile "/home/skymanuals/.htpasswds/public_html/admin/passwd"
"""
# Admin lists the newest "Recently Updated" entries so any of them can be pinned with one click.
_adm_upd = [{"date": u["date"], "text": u["text"], "url": u.get("url", ""), "k": update_key(u)}
            for u in sorted(updates, key=lambda x: x["date"], reverse=True)[:15]]
_adm = read("pages/admin.php")
assert _adm.startswith("<?php\n"), "admin.php must start with <?php"
_adm = _adm.replace("<?php\n", "<?php\n$SM_UPDATES = json_decode(base64_decode('%s'), true);\n" % base64.b64encode(json.dumps(_adm_upd).encode()).decode(), 1)
write("admin.skymanuals.com/index.php", _adm)
write("admin.skymanuals.com/.htaccess", """# admin.skymanuals.com, written by src/build.py. Do not edit on the server.
# With no password file the server refuses every request, so the page is never open.
RewriteEngine On
RewriteCond %{HTTP_HOST} !^admin\\.skymanuals\\.com$ [NC]
RewriteRule ^ - [R=404,L]
RewriteCond %{HTTPS} off
RewriteCond %{REQUEST_URI} !^/\\.well-known/
RewriteRule ^(.*)$ https://admin.skymanuals.com/$1 [L,R=301]
""" + ADMIN_AUTH + """# Certificate checks (AutoSSL) must still reach /.well-known/ without the password.
SetEnvIf Request_URI "^/\\.well-known/" SM_WELLKNOWN
<RequireAny>
Require env SM_WELLKNOWN
Require valid-user
</RequireAny>
Options -Indexes
<IfModule mod_headers.c>
Header always set X-Robots-Tag "noindex, nofollow"
</IfModule>
""")
# The old address forwards to the new one.
write("admin/.htaccess", """# The admin page moved to https://admin.skymanuals.com/ (written by src/build.py).
RewriteEngine On
RewriteRule ^(.*)$ https://admin.skymanuals.com/$1 [L,R=301]
""")

# ---------- sitemap ----------
today = datetime.date.today().isoformat()
newest_update = max([u["date"] for u in updates] + [today if not updates else updates[0]["date"]])
urls = [("/", newest_update)]
if HAS_START: urls.append(("/start/", s_updated))
if HAS_NEWS: urls.append(("/news/", news[0]["date"] if news else today))
if HAS_DZ: urls += [("/dropzones/", newest_dz)] + DZ_STATE_PAGES
if HAS_WINDS: urls += [("/winds/", today), ("/winds/demo/", today)] + ([("/cutaway/", today)] if HAS_CUTAWAY else [])
if HAS_SAFETY: urls.append(("/safety/", sf_updated))
if HAS_SUPPORT: urls.append(("/support/", sp_updated))
if updates: urls.append(("/updates/", max(u["date"] for u in updates)))
if HAS_RIGGERS: urls.append(("/suggest/", today))
if HAS_RIGGERS: urls.append(("/ideas/", today))
if HAS_RIGGERS and HAS_DZ: urls.append(("/riggers/find/", today))
if HAS_PRIVACY: urls.append(("/privacy/", pv_updated))
if HAS_RIGGERS: urls.append(("/riggers/", today))
if HAS_SB: urls.append(("/bulletins/", sbd.get("checked") or datetime.date.today().isoformat()))
urls += MAKER_PAGES
urls += DOC_PAGES
urls += [(f'/news/{n["slug"]}/', n["date"]) for n in news]
sm = "\n".join(f"  <url>\n    <loc>{SITE}{u}</loc>\n    <lastmod>{d}</lastmod>\n  </url>" for u, d in urls)
# IndexNow key file (public by design; lets Bing, Yandex and others accept our URL pings)
if os.path.exists(os.path.join(HERE, "indexnow-key.txt")):
    INDEXNOW_KEY = read("indexnow-key.txt").strip()
    write(INDEXNOW_KEY + ".txt", INDEXNOW_KEY)
write("sitemap.xml", f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n{sm}\n</urlset>\n')

# Every inline script on key pages must parse: a broken one fails silently in the browser
# (the signed-in bar once shipped that way). Skipped where node isn't installed.
import shutil, subprocess, tempfile
if shutil.which("node"):
    bad = []
    for rel in ["_inc/acct.html", "index.html", "start/index.html", "myrig/index.php", "riggers/index.php", "signout/index.php", "winds/index.html", "cutaway/index.html"]:
        fp = os.path.join(OUT, rel)
        if not os.path.exists(fp): continue
        page_src = open(fp, encoding="utf-8").read()
        for n, m in enumerate(re.finditer(r'<script(?![^>]*(?:src=|application/json|ld\+json|type="module"))[^>]*>(.*?)</script>', page_src, re.S)):
            with tempfile.NamedTemporaryFile("w", suffix=".js", delete=False) as tf: tf.write(m.group(1))
            r = subprocess.run(["node", "--check", tf.name], capture_output=True, text=True)
            os.unlink(tf.name)
            if r.returncode: bad.append(f"{rel} script {n}: " + (r.stderr.strip().splitlines() or ["?"])[-1])
    assert not bad, "inline script syntax errors:\n" + "\n".join(bad)

print("built: index.html, viewer/index.html, sitemap.xml" + (", start/" if HAS_START else "") + (", news/" if HAS_NEWS else "") + (", dropzones/" if HAS_DZ else ""))

# Every role menu link must reach a built page (and its #anchor, if it has one).
for _role, _links in ROLES:
    for _u, _t in _links:
        if _u.startswith("http"):
            continue
        _path, _, _frag = _u.partition("#")
        _f = next((os.path.join(OUT, _path.lstrip("/"), n) for n in ("index.html", "index.php") if os.path.exists(os.path.join(OUT, _path.lstrip("/"), n))), None)
        assert _f, f"role menu {_role}: {_u} is not a page"
        assert not _frag or f'id="{_frag}"' in open(_f, encoding="utf-8").read(), f"role menu {_role}: {_u} has no #{_frag}"

# The shared header pieces must come from /_inc/ on every page, never a stale inline copy, and the
# PHP pages that pull them in must still parse.
_inline, _php = [], []
for _dp, _, _fs in os.walk(OUT):
    for _fn in _fs:
        if not _fn.endswith((".html", ".php")): continue
        _rel = os.path.relpath(os.path.join(_dp, _fn), OUT)
        if _rel.startswith("_inc" + os.sep): continue
        _src = open(os.path.join(_dp, _fn), encoding="utf-8").read()
        if 'id="roles"' in _src or 'id="site-footer"' in _src: _inline.append(_rel)
        if _fn.endswith(".php") and "/_inc/" in _src: _php.append(os.path.join(_dp, _fn))
assert not _inline, "shared header still inline in: " + ", ".join(_inline[:10])
if shutil.which("php"):
    for _f in _php:
        _r = subprocess.run(["php", "-l", _f], capture_output=True, text=True)
        assert _r.returncode == 0, _f + ": " + _r.stdout + _r.stderr
