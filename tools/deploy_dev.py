#!/usr/bin/env python3
"""Build and upload the password-protected TEST copy of the site: https://dev.skymanuals.com

Usage: python3 -I tools/deploy_dev.py [--dry-run]

Run it from any branch (normally `dev`); uncommitted changes are included, so you can try things before
committing. The live site is never touched: production is tools/deploy.py, from main only.

What makes the dev copy different from the live site (all done here, after a normal build):
  - the whole site asks for a password (cPanel > Directory Privacy > public_html/dev.skymanuals.com);
  - search engines are told to stay out (robots.txt, a noindex tag on every page, an X-Robots-Tag header);
  - no Google Analytics and no Microsoft Clarity, so testing never shows up in the real numbers;
  - a "DEV" bar across the top of every page;
  - the reminders and admin pages use their own data in /home/skymanuals/dev-data/ (no real subscribers,
    and no reminder cron, so dev never emails anyone on its own);
  - /download is a link on the server to the live site's PDFs (nothing copied); this tool never touches it.

On the server:
  /home/skymanuals/public_html/dev.skymanuals.com/  web root of the dev copy (the host only allows web roots
                                                inside public_html; requests that reach it through
                                                www.skymanuals.com get a 404)
  /home/skymanuals/dev-data/site-deploy/        manifest.json (what is uploaded) and DEPLOYED_COMMIT
  /home/skymanuals/dev-data/reminders/          dev copy of the reminders library and its database
"""
import argparse, hashlib, json, os, re, shutil, subprocess, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from deploy import api, uapi_ok, zip_push, REPO  # noqa: E402

HOME = "/home/skymanuals"
ROOT = "public_html/dev.skymanuals.com"  # web root, relative to HOME (this host keeps every web root in public_html)
DATA = "dev-data"                    # dev-only data, relative to HOME (outside every web root)
HOST = "https://dev.skymanuals.com"
BUILD = os.path.join(REPO, ".dev-build")
SKIP_TOP = {"download"}              # the server-side link to the live PDFs

GA_RE = re.compile(r'<!-- Google tag \(gtag\.js\) -->.*?</script>\s*<script nonce="[^"]+">.*?</script>\s*'
                   r'<!-- Microsoft Clarity -->\s*<script nonce="[^"]+">.*?</script>', re.S)
BAR_CSS = (".devbar{position:sticky;top:0;z-index:5000;background-color:#b3261e;color:#fff;text-align:center;"
           "font:bold 13px Verdana,sans-serif;padding:4px 8px;}.devbar a,.dark .devbar a{color:#fff;text-decoration:underline;}")
BAR = '<div class="devbar">DEV SITE: for testing only. Changes here are not live. <a class="devlive" href="https://www.skymanuals.com/">Live site</a></div>'

ADMIN_HTACCESS = """# Dev admin page, written by tools/deploy_dev.py: same password as the live admin page.
AuthType Basic
AuthName "SkyManuals admin"
AuthUserFile "/home/skymanuals/.htpasswds/public_html/admin/passwd"
Require valid-user
Options -Indexes
"""

HTACCESS = """# DEV COPY of SkyManuals.com, written by tools/deploy_dev.py. Do not edit on the server.
# Password: cPanel > Directory Privacy > public_html/dev.skymanuals.com (the password file lives outside the web root).
# With no password file the server refuses every request, so the copy is never open to the public.
RewriteEngine On
# The folder sits inside the live site's folder: only answer on the dev address.
RewriteCond %{HTTP_HOST} !^dev\\.skymanuals\\.com$ [NC]
RewriteRule ^ - [R=404,L]
RewriteCond %{HTTPS} off
RewriteCond %{REQUEST_URI} !^/\\.well-known/
RewriteRule ^(.*)$ https://dev.skymanuals.com/$1 [L,R=301]

AuthType Basic
AuthName "SkyManuals dev"
AuthUserFile "/home/skymanuals/.htpasswds/public_html/dev.skymanuals.com/passwd"
# Certificate checks (AutoSSL) must still reach /.well-known/ without the password.
SetEnvIf Request_URI "^/\\.well-known/" SM_WELLKNOWN
<RequireAny>
Require env SM_WELLKNOWN
Require valid-user
</RequireAny>
Options -Indexes +SymLinksIfOwnerMatch +IncludesNOEXEC
# Pages pull the shared header and footer from /_inc/ (server-side includes; see write() in src/build.py).
AddOutputFilter INCLUDES .html
# The dev copy runs a newer PHP than the live site (the host picks the version per folder this way).
AddHandler application/x-httpd-alt-php83___lsphp .php
ErrorDocument 404 /404.html

<IfModule mod_headers.c>
Header always set X-Robots-Tag "noindex, nofollow"
<FilesMatch "\\.html$">
Header set Cache-Control "no-cache"
</FilesMatch>
</IfModule>

# Security: never serve dotfiles, sources, databases, backups or logs if one ever lands here by mistake
# (/.well-known/ stays open for certificate checks).
<FilesMatch "(^\\.(?!well-known)|\\.(sqlite|sqlite3|db|py|md|bak|orig|old|swp|log|ini|sh|sql|zip|tar)$|~$)">
Require all denied
</FilesMatch>
Options -Indexes
<IfModule mod_headers.c>
Header always set X-Content-Type-Options "nosniff"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set Permissions-Policy "camera=(), microphone=(), payment=(), usb=(), geolocation=(self)"
</IfModule>
"""


def sh(*a, **kw):
    return subprocess.run(a, check=True, capture_output=True, text=True, **kw).stdout


def build():
    """Tracked public_html files (minus the PDFs) + a fresh build on top, in .dev-build/."""
    if os.path.isdir(BUILD):
        shutil.rmtree(BUILD)
    for rel in sh("git", "-C", REPO, "ls-files", "public_html").splitlines():
        sub = rel[len("public_html/"):]
        if sub.split("/")[0] in SKIP_TOP:
            continue
        dst = os.path.join(BUILD, sub)
        os.makedirs(os.path.dirname(dst), exist_ok=True)
        shutil.copy2(os.path.join(REPO, rel), dst)
    env = dict(os.environ, SM_OUT=BUILD)
    print(sh(sys.executable, "-I", os.path.join(REPO, "src", "build.py"), env=env).strip())
    for top in SKIP_TOP:
        shutil.rmtree(os.path.join(BUILD, top), ignore_errors=True)
    # Live, the admin page has its own address (admin.skymanuals.com). Dev keeps it at /admin/,
    # behind the dev password and then the admin password.
    adm = os.path.join(BUILD, "admin.skymanuals.com")
    os.makedirs(os.path.join(BUILD, "admin"), exist_ok=True)
    shutil.move(os.path.join(adm, "index.php"), os.path.join(BUILD, "admin", "index.php"))
    shutil.rmtree(adm)
    with open(os.path.join(BUILD, "admin", ".htaccess"), "w") as f:
        f.write(ADMIN_HTACCESS)


def devify():
    for name in os.listdir(BUILD):  # no sitemap and no IndexNow key: dev is not for search engines
        if name == "sitemap.xml" or re.fullmatch(r"[0-9a-f]{32}\.txt", name):
            os.remove(os.path.join(BUILD, name))
    with open(os.path.join(BUILD, "robots.txt"), "w") as f:
        f.write("User-agent: *\nDisallow: /\n")
    with open(os.path.join(BUILD, ".htaccess"), "w") as f:
        f.write(HTACCESS)
    pages = 0
    for dp, _, files in os.walk(BUILD):
        for fn in files:
            if not fn.endswith((".html", ".php")):
                continue
            p = os.path.join(dp, fn)
            rel = os.path.relpath(p, BUILD)
            s = open(p, encoding="utf-8").read()
            s = GA_RE.sub("", s)
            if "<head>" in s and 'name="robots"' not in s:
                s = s.replace("<head>", '<head>\n<meta name="robots" content="noindex, nofollow">', 1)
            if re.search(r"<body[^>]*>", s) and "devbar" not in s:
                s = re.sub(r'(<style nonce="[^"]+">)', lambda m: m.group(1) + BAR_CSS, s, count=1)
                s = re.sub(r"(<body[^>]*>)", lambda m: m.group(1) + BAR, s, count=1)
            # Server-side pages read dev data, never the live site's.
            s = s.replace("'/home/skymanuals/reminders/", "'/home/skymanuals/dev-data/reminders/")
            if rel == os.path.join("admin", "index.php"):
                s = s.replace("$home = '/home/skymanuals';", "$home = '/home/skymanuals/dev-data';")
                s = s.replace("$home . '/public_html/manuals/catalog.json'", "'/home/skymanuals/public_html/dev.skymanuals.com/manuals/catalog.json'")
                s = s.replace("https://www.skymanuals.com", HOST)
                s = s.replace(HOST + '/">Live site', 'https://www.skymanuals.com/">Live site')  # the dev bar
            if "gtag/js?id=" in s or "clarity.ms/tag" in s:
                sys.exit(f"deploy_dev: analytics still in {rel}; refusing to upload")
            if "/home/skymanuals/reminders/" in s or "$home = '/home/skymanuals';" in s:
                sys.exit(f"deploy_dev: {rel} still points at live data; refusing to upload")
            open(p, "w", encoding="utf-8").write(s)
            pages += 1
    print(f"deploy_dev: dev settings applied to {pages} pages")


def manifest():
    m = {}
    for dp, _, files in os.walk(BUILD):
        for fn in files:
            p = os.path.join(dp, fn)
            m[os.path.relpath(p, BUILD).replace(os.sep, "/")] = hashlib.sha256(open(p, "rb").read()).hexdigest()
    return m


def mkdir(parent, name):
    api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                             "cpanel_jsonapi_func": "mkdir", "path": HOME + "/" + parent, "name": name})


def ensure_dirs(rel_dir, made):
    cur = ROOT
    for part in [p for p in rel_dir.split("/") if p]:
        nxt = cur + "/" + part
        if nxt not in made:
            mkdir(cur, part)
            made.add(nxt)
        cur = nxt


def upload(dir_rel, items):
    """Upload [(name, bytes)] into HOME/dir_rel in batches."""
    for i in range(0, len(items), 15):
        batch = items[i:i + 15]
        files = {f"file-{j + 1}": (n, c) for j, (n, c) in enumerate(batch)}
        res = api("/execute/Fileman/upload_files", data={"dir": dir_rel, "overwrite": 1}, files=files)
        uapi_ok(res, "upload to " + dir_rel)
        if res["data"].get("failed"):
            sys.exit(f"deploy_dev: upload to {dir_rel} failed: {res['data']}")


def server_side():
    """Dev copy of the reminders and rigger code: same code, links point at the dev site, data in dev-data."""
    src = open(os.path.join(REPO, "server", "reminders", "lib.php"), encoding="utf-8").read()
    s = src.replace("const RM_SITE = 'https://www.skymanuals.com';", f"const RM_SITE = '{HOST}';")
    if s == src:
        sys.exit("deploy_dev: could not point the reminders library at the dev site")
    mkdir("", DATA)
    for d in ("reminders", "site-deploy", "stats"):
        mkdir(DATA, d)
    files = [("lib.php", s.encode())]
    for name in sorted(os.listdir(os.path.join(REPO, "server", "reminders"))):
        if name.endswith(".php") and name != "lib.php":
            b = open(os.path.join(REPO, "server", "reminders", name), "rb").read()
            b = b.replace(b"'https://admin.skymanuals.com/", b"'" + HOST.encode() + b"/admin/")
            files.append((name, b))
    upload(DATA + "/reminders", files)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--dry-run", action="store_true")
    a = ap.parse_args()

    build()
    devify()
    new = manifest()
    res = api("/execute/Fileman/get_file_content", {"dir": DATA + "/site-deploy", "file": "manifest.json"})
    old = json.loads(res["data"]["content"]) if res.get("status") == 1 else {}
    changed = sorted(k for k, v in new.items() if old.get(k) != v)
    gone = sorted(k for k in old if k not in new and k.split("/")[0] not in SKIP_TOP)
    print(f"deploy_dev: {len(changed)} to upload, {len(gone)} to remove ({len(new)} files in the dev copy)")
    if a.dry_run:
        for k in changed[:40]:
            print("  +", k)
        print("deploy_dev: dry run, nothing sent")
        return

    server_side()
    assert not any(k.split("/")[0] in SKIP_TOP for k in changed), "deploy_dev: refusing to write through the /download link"
    sends = [(k, open(os.path.join(BUILD, k), "rb").read()) for k in changed]
    # one zip for everything (fast); if cPanel will not unpack it, upload folder by folder as before
    if not zip_push(ROOT, sends, "dev"):
        by_dir, made = {}, set()
        for k, content in sends:
            d, n = os.path.split(k)
            by_dir.setdefault(d, []).append((n, content))
        for d in sorted(by_dir):
            if d:
                ensure_dirs(d, made)
            upload(ROOT + ("/" + d if d else ""), by_dir[d])
            print(f"  uploaded {len(by_dir[d])} file(s) to /{d}")
    for k in gone:
        api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                                 "cpanel_jsonapi_func": "fileop", "op": "unlink", "sourcefiles": ROOT + "/" + k})
        print("  removed", k)

    head = sh("git", "-C", REPO, "rev-parse", "HEAD").strip()
    dirty = " (with uncommitted changes)" if sh("git", "-C", REPO, "status", "--porcelain").strip() else ""
    branch = sh("git", "-C", REPO, "rev-parse", "--abbrev-ref", "HEAD").strip()
    uapi_ok(api("/execute/Fileman/save_file_content", data={"dir": DATA + "/site-deploy", "file": "manifest.json",
                                                             "content": json.dumps(new, sort_keys=True)}), "save manifest")
    uapi_ok(api("/execute/Fileman/save_file_content", data={"dir": DATA + "/site-deploy", "file": "DEPLOYED_COMMIT",
                                                             "content": head + "\n" + branch + dirty + "\n"}), "save state")
    print(f"deploy_dev: {HOST} now at {head[:8]} on {branch}{dirty}")


if __name__ == "__main__":
    main()
