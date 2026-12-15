# Weekly update runbook

This is what the Friday scheduled task does (news has its own daily run: `docs/daily-news.md`). It runs fully automatically: it publishes, then sends the owner a summary. Edit this file to change what it does; the scheduled task reads it on every run.

## Ground rules

- Use official sources only: manufacturers, USPA, FAA, the Federal Register and PIA. For news, also use established aviation and skydiving outlets. Never use forums, mirrors or file-sharing sites.
- Cite every fact. Each news post lists its sources, and each manual records its official page in `src/library.json`.
- Never copy article text. Write news summaries in your own words, skydiver to skydiver: plain, direct and useful to jumpers. Don't invent personal anecdotes, quotes or experiences.
- Don't work around bot checks, CAPTCHAs, 403s or paywalls. If a manufacturer blocks automated downloads (Performance Designs, Vigil and MarS do today), leave the hosted copy alone and mention it in the summary.
- No em dashes anywhere: not in site copy, commit messages or the summary.
- Never print or log credentials. cPanel access works through the environment's network secret for `cpanel.skymanuals.com`, and `tools/deploy.py` already uses it.
- If anything fails partway through, stop, roll back as described below, and say so in the summary. A skipped week is fine. A broken site is not.

## Steps

1. **Set up.** Clone the repo and work on `main`. Run `python3 -I src/build.py` and confirm `git status` is clean. If it isn't, the last run left something uncommitted: stop and report it.
2. **Check the manuals.** For each entry in `src/library.json`, open its `official` page and look for a newer edition or revision. When there is one:
   - Download it into a new empty folder and confirm it starts with `%PDF`.
   - Linearize it losslessly with pikepdf (`linearize=True`, `compress_streams=True`, object streams generate). Keep the original if that makes it bigger.
   - Back up the live file on the server with the cPanel API2 `Fileman::fileop` copy to `/home/skymanuals/site-backups/download-<YYYY-MM-DD>/<subdir>/` (always use absolute paths), then upload with UAPI `Fileman/upload_files` (`overwrite=1`) to `public_html/download/<subdir>`.
   - HEAD the live URL and confirm its Content-Length matches the local file.
   - Update `edition` in `src/library.json` and the entry in `downloads-manifest.json`.
   - **Gap audit.** Compare each maker's full download list with what we host, not just the files we already have. Add useful English owner's, packing, rigging and user manuals: upload with `python3 -I tools/upload_downloads.py <subdir> <files>`, add it to `src/manuals.json` (in the right category and maker group) and an entry in `library.json`, following the existing pattern. Owner's and user manuals go in the group's `items` (the homepage card, keep it to about six); installation sheets, trim charts, retrofits and other rigger documents go in its `more` list (maker page, document pages and search only). A maker's `info` (site, manuals page, bulletins page, company, status, support, approvals) shows on its maker page: fix any link there that moved, and update `status` if a maker closes or is sold. Skip brochures, price lists, order forms and dealer documents. Keep `docs/manual-gaps.md` current: remove what you added, add new finds you didn't.
2a. **Check service bulletins.** For every maker in `src/bulletins.json` (and every maker in `src/manuals.json` that has an `info.bulletins_page` but no bulletins yet), open its `bulletins_page` (FAA: search the Federal Register for parachute airworthiness directives) and compare with our list. For each new bulletin or AD, add an entry (id, title, date, date_display, applies_to, a one-sentence plain summary from the document itself, status, type `mand`/`adv`/`ad`, `official`, `pdf_source`). Download the PDF into a new empty folder, confirm it starts with `%PDF`, linearize it like the manuals, upload it with `python3 -I tools/upload_downloads.py bulletins/<maker> <file>` and set `file`. Mark bulletins the maker now lists as superseded, expired or cancelled (`superseded: true`). Never delete an entry. Set `checked` to today. Add a `src/updates.json` entry for each new bulletin, and put mandatory ones first in the summary for the owner, because riggers and instructors act on them. Some makers refuse plain scripts: send a normal browser User-Agent. Mirage's file host refuses downloads outright; link those to the official PDF and leave `file` empty.
3. **Check links.** HEAD every `download/` link and every Forward link on the homepage. Fix moved official links. Don't remove a row unless the file or page is truly gone, and say so in the summary.
4. **News.** News now runs every morning from `docs/daily-news.md`. Don't write posts here; just mention in the summary if the week's posts missed an important gear or rules story.
5. **Check dropzones.** Re-fetch the USPA Group Member Dropzone Locator (the same source `src/dropzones.json` names). Only `src/dropzones.json` comes from USPA. Never remove entries from `src/dropzones-extra.json`: the owner added those by hand. Do check that their websites still work, and report any that don't. Add new dropzones, remove ones that left, update moved websites, and set `retrieved` to today. If the source looks broken (for example, the count drops by more than 10%), keep the old data and report it. Dead USPA website links are corrected in `src/dropzones-fixes.json` (keyed by USPA id), not in `src/dropzones.json`, so a refresh cannot bring them back. Each week, check the dropzone websites; for a new dead one, look for the dropzone's own current site (or its old domain forwarding to a new one) and add a fix, or a fix with website "" to send visitors to the USPA listing. Drop a fix once USPA's own link works again.
6. **Add updates.** Add a short `src/updates.json` entry, dated today, for each real change: new or updated manuals and bulletins, and dropzone changes. Don't add one if nothing changed.
7. **Build and test.** Run `python3 -I src/build.py`, then `php -l` on `public_html/news/index.php`. Test with Playwright, using the preinstalled Chromium at desktop and phone sizes. Serve the built files for `www.skymanuals.com` paths and let `/download/` and `/media/` load from the live site. Check `/`, `/start/`, `/dropzones/`, one state page such as `/dropzones/arizona/`, `/winds/?dz=skydive-buckeye-az` (the forecast must load), `/safety/`, `/bulletins/` (filter works, a new bulletin opens in the viewer), `/news/` and `/viewer/?file=` on a changed PDF. You need no console errors, the Google Analytics collect request firing, and search working.
8. **Publish.** Commit to `main` with a clear message, run `python3 -I tools/deploy.py`, then push with `git -c push.negotiate=true push origin main`. If anything changed, run `python3 -I tools/indexnow.py` so Bing, Yandex and the other IndexNow engines recrawl the sitemap (a failure here is not a reason to roll back; just report it).
9. **Verify live.** Load the same pages from the live site in fresh browser contexts. Check there are no errors, GA records a `page_view`, the new content shows, and changed PDFs open in the viewer.
10. **Roll back on failure.** If a step from 7 to 9 fails, `git revert` the commit, run `tools/deploy.py` again, push, and restore any replaced PDFs from the day's `site-backups` folder.
11. **Send the summary.** End with a short summary for the owner: what changed (manuals, bulletins, dropzones, links), what was blocked or skipped and why, and anything that needs a human.


## Homepage library and My Rig

- Manuals live in `src/manuals.json`: `sections` (categories) hold `groups`, and each group is one maker card. A group's `maker` points to `makers`, which drives the card's bulletin badge and the page at `/manuals/<slug>/`.
- When you add a manual for a product people choose in My Rig, add its href to that product's `docs` in `my_rig`. For a new product, add a choice with `kw` (words that mark a bulletin as mentioning it) and optional `nx` (words that rule a bulletin out, for example tandem bulletins on a sport rig).
- A new maker needs an entry in `makers`, with `bulletins` set to its exact name in `src/bulletins.json`.

## Repack reminders (email)

- Code: `server/reminders/lib.php` and `cron.php` live OUTSIDE the web root at `/home/skymanuals/reminders/` (upload with `python3 -I tools/deploy_server.py reminders`). The database is `/home/skymanuals/reminders/data/reminders.sqlite`; never upload over or delete `data/`.
- Web side: `src/pages/reminders-api.php` (signup from My Rig) and `src/pages/reminders.php` (confirm, update, unsubscribe), built to `/reminders/`.
- A cPanel cron job runs `cron.php` once a day (14:17 server time). It writes `data/cron-last.txt` (`active=`, `sent=`, `failed=`). Each week, read that file with Fileman `get_file_content` and include the active count and any failures in the weekly summary. Never print anyone's name or email in a summary.
- Privacy promises on `/privacy/` (keep them true): unconfirmed sign-ups deleted after 7 days, unsubscribed after 30, IP kept only as a hash for 24 hours.

## Manual pages and stats

- Adding or replacing a PDF: run `python3 -I tools/pdfmeta.py` so its page shows the right page count and cover text, then rebuild. The build makes its page, its canonical header in `download/.htaccess` and its line in `manuals/catalog.json`.
- The hourly stats job (`/home/skymanuals/stats/cron.php`, writes `data/cron-last.txt`) counts manual use from the access logs. Each week, read `data/cron-last.txt` (should be under two hours old) and `data/week.txt` (last 7 days: totals and top documents, titles and counts only) with Fileman `get_file_content`, and add the totals and top 5 to the weekly summary. The owner sees everything at `/admin/`.
