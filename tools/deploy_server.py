#!/usr/bin/env python3
"""Upload server-side code that lives OUTSIDE public_html (server/<dir>/* -> /home/skymanuals/<dir>/).

Usage: python3 -I tools/deploy_server.py reminders
Only .php files are uploaded; the data/ folder on the server (the database) is never touched.
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from deploy import api, uapi_ok, REPO  # noqa: E402


def main():
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    sub = sys.argv[1].strip("/")
    src = os.path.join(REPO, "server", sub)
    r = api("/json-api/cpanel", params={"cpanel_jsonapi_version": 2, "cpanel_jsonapi_module": "Fileman",
                                        "cpanel_jsonapi_func": "mkdir", "path": "/home/skymanuals", "name": sub, "permissions": "0700"})
    for name in sorted(os.listdir(src)):
        if not name.endswith(".php"):
            continue
        res = api("/execute/Fileman/upload_files", data={"dir": sub, "overwrite": 1},
                  files={"file-1": (name, open(os.path.join(src, name), "rb").read())})
        uapi_ok(res, "upload " + name)
        if res["data"].get("failed"):
            sys.exit(f"deploy_server: {name} failed: {res['data']}")
        print(f"  uploaded {sub}/{name}")


if __name__ == "__main__":
    main()
