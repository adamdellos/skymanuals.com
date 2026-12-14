# Daily news runbook

This is what the daily news scheduled task does, every morning. It runs fully automatically: it publishes, then tells the owner what it posted. Edit this file to change what it does; the scheduled task reads it on every run. Manuals, bulletins, links and dropzones stay in the Friday run (`docs/weekly-update.md`).

## Ground rules

- Sources: official ones (manufacturers, USPA, FAA, NTSB, the Federal Register, PIA) and established aviation and skydiving outlets. Never forums, social media posts, mirrors or file-sharing sites.
- Cite every fact. Each post lists 2 or more sources.
- Never copy article text. Write in your own words, skydiver to skydiver: plain, direct and useful to jumpers. Don't invent anecdotes, quotes or experiences.
- Don't work around bot checks, CAPTCHAs, 403s or paywalls.
- No em dashes anywhere: not in posts, commit messages or the summary.
- Never print or log credentials. cPanel access works through the environment's network secret for `cpanel.skymanuals.com`, and `tools/deploy.py` already uses it.
- A day with no post is fine. A weak or repeated post is not, and a broken site is worse.

## Steps

1. **Set up.** Work on `main`. Run `python3 -I src/build.py` and confirm `git status` is clean. If it isn't, stop and report it.
2. **Find news.** Look at the last 48 hours: service bulletins and airworthiness directives for skydiving gear, new gear and recalls, USPA and FAA rule changes and proposals, NTSB findings on jump aircraft, records and competitions, and general aviation items that matter to jumpers and jump pilots.
3. **Skip repeats.** Read `src/news.json`. Don't post a story already covered in the last 30 days unless there is a real new development (then say what changed).
4. **Write up to 2 posts.** Add each to `src/news.json`, newest first: a unique slug, today's date, a title, a 1 to 2 paragraph `summary`, `why_it_matters` and 2 or more `sources`. Set `related_manual` when the post is about gear the site hosts. Add one short `src/updates.json` entry per post. If there's no real news, change nothing and skip to step 8.
5. **Build and test.** Run `python3 -I src/build.py`, then `php -l public_html/news/index.php`. Test `/`, `/news/` and each new post page with Playwright (the preinstalled Chromium) at desktop and phone sizes: no console errors, the post shows, its source links work.
6. **Publish.** Commit to `main` ("News: <title>"), run `python3 -I tools/deploy.py`, then push with `git -c push.negotiate=true push origin main`. Run `python3 -I tools/indexnow.py` (a failure there is not a reason to roll back; just report it).
7. **Verify live, or roll back.** Load `/news/` and each new post from the live site in a fresh browser context with "SkyManualsTest" added to the user agent (the stats skip it). If anything is wrong, `git revert` the commit, run `tools/deploy.py` again and push.
8. **Report.** If you posted, send a push notification ("SkyManuals news: <titles>") and end with the titles and their links. If nothing was worth posting, end with one line, "SkyManuals news: nothing new today.", and send no notification. If something blocked the run (GitHub push, cPanel), say exactly what and what the owner can do.
