# Weekly update runbook

This is what the Friday scheduled task does. It runs fully automatically: it publishes, then sends the owner a summary. Edit this file to change what it does; the scheduled task reads it on every run.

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
   - Look for important new products from the same makers, too. Add a row to `src/index.master.html` and an entry in `library.json`, following the existing pattern.
3. **Check links.** HEAD every `download/` link and every Forward link on the homepage. Fix moved official links. Don't remove a row unless the file or page is truly gone, and say so in the summary.
4. **Write news.** Add up to 3 new posts to `src/news.json`, newest first, about the past week's skydiving gear (service bulletins, ADs, new products), USPA and FAA rule changes, records and competitions, and general aviation items that matter to jumpers and jump pilots. Each post needs a unique slug, a date, a title, a 1 to 2 paragraph `summary`, `why_it_matters`, and 2 or more `sources`. Set `related_manual` when the post is about gear the site hosts. If there's no real news, add none.
5. **Check dropzones.** Re-fetch the USPA Group Member Dropzone Locator (the same source `src/dropzones.json` names). Only `src/dropzones.json` comes from USPA. Never remove entries from `src/dropzones-extra.json`: the owner added those by hand. Do check that their websites still work, and report any that don't. Add new dropzones, remove ones that left, update moved websites, and set `retrieved` to today. If the source looks broken (for example, the count drops by more than 10%), keep the old data and report it.
6. **Add updates.** Add a short `src/updates.json` entry, dated today, for each real change: new or updated manuals, new posts and dropzone changes. Don't add one if nothing changed.
7. **Build and test.** Run `python3 -I src/build.py`, then `php -l` on `public_html/news/index.php`. Test with Playwright, using the preinstalled Chromium at desktop and phone sizes. Serve the built files for `www.skymanuals.com` paths and let `/download/` and `/media/` load from the live site. Check `/`, `/start/`, `/dropzones/`, one state page such as `/dropzones/arizona/`, `/winds/?dz=skydive-buckeye-az` (the forecast must load), `/safety/`, `/news/`, a new news post and `/viewer/?file=` on a changed PDF. You need no console errors, the Google Analytics collect request firing, and search working.
8. **Publish.** Commit to `main` with a clear message, run `python3 -I tools/deploy.py`, then push with `git -c push.negotiate=true push origin main`. If anything changed, run `python3 -I tools/indexnow.py` so Bing, Yandex and the other IndexNow engines recrawl the sitemap (a failure here is not a reason to roll back; just report it).
9. **Verify live.** Load the same pages from the live site in fresh browser contexts. Check there are no errors, GA records a `page_view`, the new content shows, and changed PDFs open in the viewer.
10. **Roll back on failure.** If a step from 7 to 9 fails, `git revert` the commit, run `tools/deploy.py` again, push, and restore any replaced PDFs from the day's `site-backups` folder.
11. **Send the summary.** End with a short summary for the owner: what changed (manuals, news posts, dropzones, links), what was blocked or skipped and why, and anything that needs a human.
