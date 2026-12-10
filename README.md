# SkyManuals.com

Free library of skydiving and aviation manuals, hosted on GreenGeeks (cPanel).

- `public_html/` mirrors the live web root, except `download/` (the PDFs and videos, about 380 MB), which stays on the server only.
- `downloads-manifest.json` lists every file in `public_html/download/` with its size and date, so changes to the library are tracked here even though the files aren't.

## Making changes

- `src/build.py` builds the pages in `public_html/` from `src/index.master.html`, `src/manuals.json` (the homepage manual library: categories, maker groups and the Most used row), `src/updates.json`, `src/news.json` and `src/pages/`. Run `python3 -I src/build.py`, then commit both `src/` and `public_html/`.
- `src/library.json` holds the edition label and official source link for each hosted file; the builder shows them under each manual on the homepage. Replaced files are backed up on the server in `~/site-backups/download-<date>/` before upload.
- `src/dropzones.json` is the USPA Group Member list (refreshed weekly). `src/dropzones-extra.json` holds dropzones the owner added by hand; the weekly refresh never removes them. The builder makes `/dropzones/` plus one page per state, like `/dropzones/arizona/`.
- `public_html/viewer/` is the PDF preview page. It uses PDF.js (Apache-2.0) in `public_html/viewer/pdfjs/`.
- `tools/deploy.py` sends the files that changed in git since the last deploy to the server. Commit first, then run `python3 -I tools/deploy.py` (or `--dry-run`).
