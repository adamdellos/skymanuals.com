#!/usr/bin/env python3
"""Upload PDFs that live only on the server (public_html/download/...) and record them.

Usage:
  python3 -I tools/upload_downloads.py <subdir> <file.pdf> [<file.pdf> ...]
    e.g. tools/upload_downloads.py bulletins/airtec /tmp/x/SB-01.pdf

Each file must start with %PDF. It is uploaded to public_html/download/<subdir>/<name>
(overwriting), checked live by Content-Length, and added to downloads-manifest.json.
Back up a file you are replacing first (see docs/weekly-update.md, step 2).
"""
import datetime, json, os, sys, urllib.parse, urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from deploy import api, uapi_ok, mkdirs, REPO  # noqa: E402

SITE = "https://www.skymanuals.com"


def main():
    if len(sys.argv) < 3:
        sys.exit(__doc__)
    sub = sys.argv[1].strip("/")
    if not sub or ".." in sub.split("/") or sub.startswith("."):
        sys.exit("upload: the folder must be a plain path under download/")
    files = sys.argv[2:]
    man_path = os.path.join(REPO, "downloads-manifest.json")
    manifest = json.load(open(man_path))
    by_path = {m["path"]: m for m in manifest}
    made = set()
    mkdirs("download/" + sub, made)
    for f in files:
        data = open(f, "rb").read()
        if not f.lower().endswith(".pdf") or not data.startswith(b"%PDF"):
            sys.exit(f"upload: {f} is not a PDF")
        name = os.path.basename(f)
        res = api("/execute/Fileman/upload_files", data={"dir": f"public_html/download/{sub}", "overwrite": 1},
                  files={"file-1": (name, data)})
        uapi_ok(res, "upload " + name)
        if res["data"].get("failed"):
            sys.exit(f"upload: {name} failed: {res['data']}")
        url = SITE + "/" + urllib.parse.quote(f"download/{sub}/{name}")
        with urllib.request.urlopen(urllib.request.Request(url + "?v=" + str(len(data)), method="HEAD"), timeout=60) as r:
            live = int(r.headers.get("Content-Length", -1))
        if live != len(data):
            sys.exit(f"upload: {name} live size {live} != local {len(data)}")
        rel = f"download/{sub}/{name}"
        entry = {"path": rel, "bytes": len(data), "modified": datetime.date.today().isoformat()}
        if rel in by_path:
            by_path[rel].update(entry)
        else:
            manifest.append(entry)
            by_path[rel] = entry
        print(f"uploaded {rel} ({len(data)} bytes)")
    json.dump(manifest, open(man_path, "w"), indent=2)
    open(man_path, "a").write("\n")


if __name__ == "__main__":
    main()
