# SkyManuals.com

Free library of skydiving and aviation manuals, hosted on GreenGeeks (cPanel).

- `public_html/` mirrors the live web root, except `download/` (the PDFs and videos, about 380 MB), which stays on the server only.
- `downloads-manifest.json` lists every file in `public_html/download/` with its size and date, so changes to the library are tracked here even though the files aren't.

## Making changes

- `src/build.py` builds the pages in `public_html/` from `src/index.master.html`, `src/updates.json`, `src/news.json` and `src/pages/`. Run `python3 -I src/build.py`, then commit both `src/` and `public_html/`.
- `public_html/viewer/` is the PDF preview page. It uses PDF.js (Apache-2.0) in `public_html/viewer/pdfjs/`.
- `tools/deploy.py` sends the files that changed in git since the last deploy to the server. Commit first, then run `python3 -I tools/deploy.py` (or `--dry-run`).
