# SkyManuals.com

Free library of skydiving and aviation manuals, hosted on GreenGeeks (cPanel).

- `public_html/` mirrors the live web root, except `download/` (the PDFs and videos, about 380 MB), which stays on the server only.
- `downloads-manifest.json` lists every file in `public_html/download/` with its size and date, so changes to the library are tracked here even though the files aren't.
