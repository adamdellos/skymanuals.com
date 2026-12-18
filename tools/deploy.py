#!/usr/bin/env python3
"""Deploy public_html/ from this repo to the live server (GreenGeeks cPanel).

Only files that changed in git since the last deploy are sent. The last deployed
commit is stored on the server in ~/site-deploy/DEPLOYED_COMMIT (outside the web root).

Access: requests go to https://cpanel.<domain>/ ; the session's network secret adds the
Authorization header ("cpanel <user>:<token>"), so no credentials live in this repo.

Usage:
  python3 -I tools/deploy.py            # deploy changes since the last deployed commit
  python3 -I tools/deploy.py --dry-run  # show what would change
  python3 -I tools/deploy.py --base <commit>  # first deploy, or override the starting point
"""
import argparse, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request
import uuid

CP = "https://cpanel.skymanuals.com"
REPO = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
STATE_DIR, STATE_FILE = "site-deploy", "DEPLOYED_COMMIT"


def api(path, params=None, data=None, files=None):
    url = CP + path + ("?" + urllib.parse.urlencode(params) if params else "")
    body, headers = None, {}
    if files is not None or data is not None:
        boundary = uuid.uuid4().hex
        parts = []
        for k, v in (data or {}).items():
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n'.encode() + str(v).encode() + b"\r\n")
        for k, (fname, content) in (files or {}).items():
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"; filename="{fname}"\r\n'
                         f'Content-Type: application/octet-stream\r\n\r\n'.encode() + content + b"\r\n")
        body = b"".join(parts) + f"--{boundary}--\r\n".encode()
        headers["Content-Type"] = f"multipart/form-data; boundary={boundary}"
    # cPanel now and then answers with a redirect or an HTML page instead of JSON; every call here is safe
    # to repeat (uploads overwrite, deletes of a missing file do nothing), so try again a few times.
    for attempt in range(4):
        req = urllib.request.Request(url, data=body, headers=headers, method="POST" if body else "GET")
        try:
            with urllib.request.urlopen(req, timeout=300) as r:
                return json.load(r)
        except (urllib.error.URLError, json.JSONDecodeError, TimeoutError, ConnectionError) as e:
            if attempt == 3:
                raise
            print(f"  (cPanel hiccup: {type(e).__name__}; retrying)", file=sys.stderr)
            time.sleep(3 * (attempt + 1))


def uapi_ok(res, what):
    if res.get("status") != 1:
        sys.exit(f"deploy: {what} failed: {res.get('errors')}")
    return res


def mkdirs(rel_dir, made):
    """Create public_html/<rel_dir> and its parents on the server."""
    parts = [p for p in rel_dir.split("/") if p]
    cur = "public_html"
    for p in parts:
        nxt = cur + "/" + p
        if nxt not in made:
            api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                                     "cpanel_jsonapi_func": "mkdir", "path": "/home/skymanuals/" + cur, "name": p})
            made.add(nxt)
        cur = nxt


HOME = "/home/skymanuals"
ZIP_STAGE = "site-deploy/incoming"   # zips wait here (outside every web root) only while they are unpacked
ZIP_MAX = 40 * 1024 * 1024           # split bigger pushes into several zips


def zip_push(dest_rel, items, tag="deploy"):
    """Send many files in a few requests: zip them, upload the zip, have cPanel unpack it into HOME/dest_rel
    (unzip overwrites and makes folders), then delete the zip. items: [(path under dest_rel, bytes)].
    Returns True when every file is in place, False when the caller should fall back to one upload per file.
    Speed: 300 files went up and unpacked in under 2 seconds, against roughly 2 seconds per file before."""
    if not items:
        return True
    import io, zipfile
    api2 = lambda func, **kw: api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                                                        "cpanel_jsonapi_func": func, **kw})
    api2("mkdir", path=HOME, name="site-deploy")
    api2("mkdir", path=HOME + "/site-deploy", name="incoming")
    groups, cur, size = [], [], 0
    for it in items:
        if cur and size + len(it[1]) > ZIP_MAX:
            groups.append(cur); cur, size = [], 0
        cur.append(it); size += len(it[1])
    groups.append(cur)
    for gi, group in enumerate(groups):
        buf = io.BytesIO()
        # every file gets the time of this deploy: the host's compressed-file cache and browsers go by a file's
        # date, so a fixed or old date would keep serving the previous copy
        stamp = time.localtime()[:6]
        with zipfile.ZipFile(buf, "w", zipfile.ZIP_DEFLATED) as z:
            for rel, content in group:
                zi = zipfile.ZipInfo(rel, date_time=stamp)
                zi.external_attr = 0o644 << 16
                zi.compress_type = zipfile.ZIP_DEFLATED
                z.writestr(zi, content)
        name = f"{tag}-{uuid.uuid4().hex[:12]}.zip"
        zpath = f"{HOME}/{ZIP_STAGE}/{name}"
        try:
            res = api("/execute/Fileman/upload_files", data={"dir": ZIP_STAGE, "overwrite": 1}, files={"file-1": (name, buf.getvalue())})
            if res.get("status") != 1 or res["data"].get("failed"):
                print(f"  (zip upload refused: {res.get('errors')}; falling back)", file=sys.stderr); return False
            res = api2("fileop", op="extract", sourcefiles=zpath, destfiles=f"{HOME}/{dest_rel}")
            out = ((res.get("cpanelresult") or {}).get("data") or [{}])[0]
            done = len(re.findall(r"^\s*(?:inflating|extracting): ", out.get("output", ""), re.M))
            if out.get("result") != 1 or done != len(group):
                print(f"  (unpack placed {done} of {len(group)} files; falling back)", file=sys.stderr); return False
        finally:
            api2("fileop", op="unlink", sourcefiles=zpath)
        # spot check: the first and last text files read back exactly as sent (cPanel's file viewer rewrites a
        # <meta charset> line when it shows a page, so pages with one are left out of this check)
        texts = [it for it in group if it[0].endswith((".html", ".php", ".css", ".js", ".json", ".txt", ".xml", ".htaccess"))
                 and b"charset" not in it[1].lower()]
        for rel, content in (texts[:1] + texts[-1:]) if texts else []:
            d, n = os.path.split(rel)
            got = api("/execute/Fileman/get_file_content", {"dir": dest_rel + ("/" + d if d else ""), "file": n})
            if got.get("status") != 1 or got["data"]["content"].encode("utf-8") != content:
                print(f"  (read-back of {rel} did not match; falling back)", file=sys.stderr); return False
        print(f"  unpacked {len(group)} file(s) from one zip" + (f" (part {gi + 1} of {len(groups)})" if len(groups) > 1 else ""))
    return True


SNAP_DIRS = ("reminders/data", "stats/data")  # the only live data that is not in git


def snapshot(label):
    """Incremental backup before a live deploy: copy the server-only data (databases, briefing
    files) into ~/site-backups/snap-<UTC time>-<label>/. Pages and server code are in git, so a
    rollback is a redeploy of an older commit; this keeps the data that git does not have.
    Small (KB to a few MB), so every snapshot is kept. Stops the deploy if the copy fails."""
    name = "snap-" + time.strftime("%Y%m%d-%H%M%S", time.gmtime()) + "-" + label
    def api2(func, **kw):
        return api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                                       "cpanel_jsonapi_func": func, **kw})
    api2("mkdir", path="/home/skymanuals/site-backups", name=name)
    dest = f"/home/skymanuals/site-backups/{name}"
    for d in SNAP_DIRS:
        top = d.split("/")[0]
        api2("mkdir", path=dest, name=top)
        api2("fileop", op="copy", sourcefiles=f"/home/skymanuals/{d}", destfiles=f"{dest}/{top}", doubledecode=0)
        got = api("/execute/Fileman/list_files", {"dir": f"{dest}/{d}"})
        if got.get("status") != 1 or not got.get("data"):
            sys.exit(f"deploy: snapshot of {d} failed; nothing deployed. {got.get('errors')}")
    print(f"deploy: data snapshot saved in ~/site-backups/{name}")
    return name


def git(*a):
    return subprocess.run(["git", "-C", REPO, *a], check=True, capture_output=True, text=True).stdout


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--dry-run", action="store_true")
    ap.add_argument("--base")
    a = ap.parse_args()

    branch = git("rev-parse", "--abbrev-ref", "HEAD").strip()
    if branch != "main":
        sys.exit(f"deploy: this deploys the LIVE site and only runs from main (you are on {branch}). "
                 "For the test copy use tools/deploy_dev.py.")
    if git("status", "--porcelain", "--", "public_html").strip():
        sys.exit("deploy: public_html has uncommitted changes; commit first so the deploy matches git.")
    head = git("rev-parse", "HEAD").strip()

    base = a.base
    if not base:
        res = api("/execute/Fileman/get_file_content", {"dir": STATE_DIR, "file": STATE_FILE})
        if res.get("status") != 1:
            sys.exit("deploy: no DEPLOYED_COMMIT on the server yet; run once with --base <commit>.")
        base = res["data"]["content"].strip()
    if base == head:
        print("deploy: server is already at", head[:8]); return
    if not a.dry_run:
        snapshot(head[:8])

    changes = [l.split("\t") for l in git("diff", "--name-status", "--no-renames", f"{base}..{head}", "--", "public_html").splitlines() if l]
    if not changes:
        print("deploy: no changes under public_html between", base[:8], "and", head[:8])
    for st, path in changes:
        print(f"  {st} {path[len('public_html/'):]}")
    if not a.dry_run:
        sends = [(p[len("public_html/"):], open(os.path.join(REPO, p), "rb").read()) for st, p in changes if st != "D"]
        # one zip for everything (fast); if cPanel will not unpack it, send each file on its own as before
        if not zip_push("public_html", sends, "live"):
            made = set()
            for rel, content in sends:
                d, name = os.path.split(rel)
                if d:
                    mkdirs(d, made)
                res = api("/execute/Fileman/upload_files", data={"dir": "public_html/" + d if d else "public_html", "overwrite": 1},
                          files={"file-1": (name, content)})
                uapi_ok(res, "upload " + rel)
                if res["data"].get("failed"):
                    sys.exit(f"deploy: upload {rel} failed: {res['data']}")
                print("  sent", rel)
        for st, path in changes:
            if st == "D":
                api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                                         "cpanel_jsonapi_func": "fileop", "op": "unlink", "sourcefiles": path})
                print("  removed", path[len("public_html/"):])

    if a.dry_run:
        print("deploy: dry run, nothing sent"); return
    api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                             "cpanel_jsonapi_func": "mkdir", "path": "/home/skymanuals", "name": STATE_DIR})
    uapi_ok(api("/execute/Fileman/save_file_content", data={"dir": STATE_DIR, "file": STATE_FILE, "content": head}), "save state")
    print("deploy: server now at", head[:8], f"({len(changes)} files)")


if __name__ == "__main__":
    main()
