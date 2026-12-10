"""Tell IndexNow engines (Bing, Yahoo, DuckDuckGo via Bing, Yandex, Seznam, Naver...) about our URLs.

Usage: python3 -I tools/indexnow.py            # every URL in the built sitemap
       python3 -I tools/indexnow.py /winds/    # just these paths
Run after a deploy, so the key file is live.
"""
import json, os, re, sys, urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SITE = "https://www.skymanuals.com"
KEY = open(os.path.join(ROOT, "src", "indexnow-key.txt")).read().strip()
if len(sys.argv) > 1:
    urls = [SITE + p if p.startswith("/") else p for p in sys.argv[1:]]
else:
    urls = re.findall(r"<loc>(.*?)</loc>", open(os.path.join(ROOT, "public_html", "sitemap.xml")).read())
body = json.dumps({"host": "www.skymanuals.com", "key": KEY, "keyLocation": f"{SITE}/{KEY}.txt", "urlList": urls}).encode()
ok = True
for ep in ("https://api.indexnow.org/indexnow", "https://www.bing.com/indexnow", "https://yandex.com/indexnow"):
    try:
        r = urllib.request.urlopen(urllib.request.Request(ep, data=body, headers={"Content-Type": "application/json; charset=utf-8"}), timeout=30)
        print(f"{ep}: {r.status} ({len(urls)} urls)")
    except Exception as e:
        ok = False
        print(f"{ep}: FAILED {getattr(e, 'code', '')} {e}")
sys.exit(0 if ok else 1)
