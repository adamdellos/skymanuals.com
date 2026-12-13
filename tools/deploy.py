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
import argparse, json, os, subprocess, sys, time, urllib.error, urllib.parse, urllib.request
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

    changes = [l.split("\t") for l in git("diff", "--name-status", "--no-renames", f"{base}..{head}", "--", "public_html").splitlines() if l]
    if not changes:
        print("deploy: no changes under public_html between", base[:8], "and", head[:8])
    made = set()
    for st, path in changes:
        rel = path[len("public_html/"):]
        d, name = os.path.split(rel)
        print(f"  {st} {rel}")
        if a.dry_run:
            continue
        if st == "D":
            api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                                     "cpanel_jsonapi_func": "fileop", "op": "unlink", "sourcefiles": "public_html/" + rel})
            continue
        if d:
            mkdirs(d, made)
        with open(os.path.join(REPO, path), "rb") as f:
            content = f.read()
        res = api("/execute/Fileman/upload_files", data={"dir": "public_html/" + d if d else "public_html", "overwrite": 1},
                  files={"file-1": (name, content)})
        uapi_ok(res, "upload " + rel)
        if res["data"].get("failed"):
            sys.exit(f"deploy: upload {rel} failed: {res['data']}")

    if a.dry_run:
        print("deploy: dry run, nothing sent"); return
    api("/json-api/cpanel", {"cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": "Fileman",
                             "cpanel_jsonapi_func": "mkdir", "path": "/home/skymanuals", "name": STATE_DIR})
    uapi_ok(api("/execute/Fileman/save_file_content", data={"dir": STATE_DIR, "file": STATE_FILE, "content": head}), "save state")
    print("deploy: server now at", head[:8], f"({len(changes)} files)")


if __name__ == "__main__":
    main()
