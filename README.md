# SkyManuals.com

Free library of skydiving and aviation manuals, hosted on GreenGeeks (cPanel, PHP 7.4).

- `public_html/` mirrors the live web root, except `download/` (the PDFs and videos), which stays on the server only.
- `downloads-manifest.json` lists every file in `public_html/download/` with its size and date, so changes to the library are tracked here even though the files aren't.
- `server/` holds PHP code that runs outside the web root (email repack reminders and the hourly stats job).

## Making changes

Run `python3 -I src/build.py`, then commit both `src/` and `public_html/`. The build is deterministic: running it on a clean checkout changes nothing.

Sources the builder reads:

- `src/index.master.html`: the homepage shell (search, catbar, scripts).
- `src/manuals.json`: the manual library. `makers` (name, about, bulletin names), `sections` (categories with maker groups and items), `most_used`, and `my_rig` (the gear choices for My Rig and the reminder dropdowns). An item's `kind` must match its link (`download/` means download); the build stops if not.
- `src/library.json`: edition label and official source link for each hosted file.
- `src/bulletins.json`: service bulletins and FAA ADs per maker, shown on `/bulletins/`, maker cards and My Rig.
- `src/updates.json` and `src/news.json`: the Recently Updated box and `/news/`.
- `src/dropzones.json` (USPA Group Member list, refreshed weekly) and `src/dropzones-extra.json` (added by hand, never removed by the refresh).
- `src/pages/`: page bodies and scripts (`myrig.js`, `dropzones.js`, `winds.js`, `viewer.js`, `privacy.html`, `reminders.php`, `reminders-api.php`, ...).

Pages it makes: the homepage (rig drawing picker, maker cards, My Rig), `/manuals/` and one page per maker, `/bulletins/`, `/dropzones/` and state pages, `/winds/`, `/start/`, `/safety/`, `/news/`, `/privacy/`, `/viewer/` (PDF.js, Apache-2.0), `/reminders/`, one page per PDF (`/manuals/<maker>/<doc>/` and `/bulletins/<maker>/<id>/`, the viewer with the document already open) and the private `/admin/`. Every page uses a strict CSP with fixed nonces, and no inline `style` attributes.

## Repack reminders

- `public_html/reminders/api.php` takes signups from My Rig. `public_html/reminders/index.php` is each person's manage page (confirm, add or update rigs, change repack dates, unsubscribe).
- `server/reminders/lib.php` and `cron.php` live on the server in `/home/skymanuals/reminders/`. The SQLite database is in `/home/skymanuals/reminders/data/` (outside the web root, never in git). Database backups go in `~/site-backups/`.
- A daily cron job runs `cron.php`: reminders 30, 7 and 1 days before the due date and once when overdue; it deletes unconfirmed signups after 7 days and unsubscribed ones after 30. It writes a one-line summary (counts only) to `data/cron-last.txt`.
- Never print names or email addresses from the database in reports or logs.

## Manual pages, PDF headers and stats

- Every hosted PDF gets its own page with the viewer open, an "About" section (facts and cover text from `src/pdfmeta.json`, refreshed with `python3 -I tools/pdfmeta.py`) and links to related documents. Old `/viewer/?file=` links redirect to it.
- The build writes `public_html/download/.htaccess`: each PDF sends `Link: <its page>; rel="canonical"` so search engines list the page instead of the bare file, and `?dl=1` (the Download buttons) forces a download. It also repeats the https + www redirect, because its rewrite rules replace the site-wide ones.
- `public_html/manuals/catalog.json` lists every PDF with its page; the stats job reads it.
- `server/stats/cron.php` runs hourly from cPanel cron and lives in `/home/skymanuals/stats/` (upload with `python3 -I tools/deploy_server.py stats`). It rebuilds the current and previous month from the access logs (monthly archive in `~/logs/` plus the live log) into `data/stats.sqlite`: daily counts only, no IP addresses. Per PDF: page views, direct opens (from Google or a link), downloads and prints, once per visitor per day. Also page views, visitors, sources, 404s and bot hits.
- `/admin/` (built from `src/pages/admin.php`) shows the stats and the reminder signups. It is locked with cPanel Directory Privacy: the password file is `/home/skymanuals/.htpasswds/public_html/admin/passwd`, set by the owner in cPanel. With no password file the page stays locked.

## Dev and live

- **Live:** https://www.skymanuals.com, from the `main` branch. `tools/deploy.py` refuses to run from any other branch.
- **Dev (test copy):** https://dev.skymanuals.com, normally from the `dev` branch: `python3 -I tools/deploy_dev.py`.
  Uncommitted changes are included, so work can be tried before it is committed.
- The dev copy asks for a password (cPanel > Directory Privacy > `public_html/dev.skymanuals.com`), tells search
  engines to stay out, has no Google Analytics or Clarity, shows a red DEV bar, and uses its own data in
  `~/dev-data/` (no real subscribers and no reminder cron). Its `/download` is a server-side link to the live PDFs.
- The host only allows web roots inside `public_html`, so the dev copy lives in `public_html/dev.skymanuals.com/`;
  requests that reach that folder through www.skymanuals.com get a 404.
- Workflow: build features on `dev`, deploy to dev, test on desktop and phone. When approved, merge `dev` into `main`
  and run `tools/deploy.py`. Merge `main` into `dev` now and then, so dev keeps the weekly content updates.

## Publishing

- `python3 -I tools/deploy.py` sends the files that changed in git since the last deploy. Commit first (or `--dry-run`).
- `python3 -I tools/deploy_server.py reminders` uploads `server/reminders/*.php` (and `stats` uploads `server/stats/*.php`).
- `python3 -I tools/upload_downloads.py <subdir> <files>` uploads PDFs to `download/<subdir>` and updates the manifest. Replaced files are backed up in `~/site-backups/download-<date>/` first.
- `python3 -I tools/indexnow.py [paths]` asks Bing, Yandex and the other IndexNow engines to recrawl.
- cPanel access works only through the environment's network secret for `cpanel.skymanuals.com`. Never print or commit credentials.

## Docs

- `docs/weekly-update.md`: the Friday automatic update runbook.
- `docs/manual-gaps.md`: manuals we don't host yet.
- `docs/ideas.md`: parked ideas.
