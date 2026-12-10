# SkyManuals.com

Free library of skydiving and aviation manuals, hosted on GreenGeeks (cPanel, PHP 7.4).

- `public_html/` mirrors the live web root, except `download/` (the PDFs and videos), which stays on the server only.
- `downloads-manifest.json` lists every file in `public_html/download/` with its size and date, so changes to the library are tracked here even though the files aren't.
- `server/` holds PHP code that runs outside the web root (today: email repack reminders).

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

Pages it makes: the homepage (rig drawing picker, maker cards, My Rig), `/manuals/` and one page per maker, `/bulletins/`, `/dropzones/` and state pages, `/winds/`, `/start/`, `/safety/`, `/news/`, `/privacy/`, `/viewer/` (PDF.js, Apache-2.0) and `/reminders/`. Every page uses a strict CSP with fixed nonces, and no inline `style` attributes.

## Repack reminders

- `public_html/reminders/api.php` takes signups from My Rig. `public_html/reminders/index.php` is each person's manage page (confirm, add or update rigs, change repack dates, unsubscribe).
- `server/reminders/lib.php` and `cron.php` live on the server in `/home/skymanuals/reminders/`. The SQLite database is in `/home/skymanuals/reminders/data/` (outside the web root, never in git). Database backups go in `~/site-backups/`.
- A daily cron job runs `cron.php`: reminders 30, 7 and 1 days before the due date and once when overdue; it deletes unconfirmed signups after 7 days and unsubscribed ones after 30. It writes a one-line summary (counts only) to `data/cron-last.txt`.
- Never print names or email addresses from the database in reports or logs.

## Publishing

- `python3 -I tools/deploy.py` sends the files that changed in git since the last deploy. Commit first (or `--dry-run`).
- `python3 -I tools/deploy_server.py reminders` uploads `server/reminders/*.php`.
- `python3 -I tools/upload_downloads.py <subdir> <files>` uploads PDFs to `download/<subdir>` and updates the manifest. Replaced files are backed up in `~/site-backups/download-<date>/` first.
- `python3 -I tools/indexnow.py [paths]` asks Bing, Yandex and the other IndexNow engines to recrawl.
- cPanel access works only through the environment's network secret for `cpanel.skymanuals.com`. Never print or commit credentials.

## Docs

- `docs/weekly-update.md`: the Friday automatic update runbook.
- `docs/manual-gaps.md`: manuals we don't host yet.
- `docs/ideas.md`: parked ideas.
