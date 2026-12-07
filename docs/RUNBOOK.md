# Runbook: Git → CI/CD → Staging → Production

## 1. Git repository

Remote: `git@github.com:markotbc/papylon.git`. Branches: `main` (production-ready) and `dev` (staging). Both are permanent.

GitHub → Settings:

- **Branches**: protect `main` (require PR, require status check "Lint & build", no force-push). Protect `dev` lightly (require the check).
- **Environments**: `staging` and `production`. `production` has _Required reviewers_ (you), so every prod deploy needs one click, and _Deployment branches_ limited to `main`.
- Default branch stays `main`. Day-to-day work goes through `dev`: feature branch → PR into `dev` → PR `dev` into `main`.

### Production deploys

A push to `dev` runs lint & build, then deploys to staging. A push to `main` runs lint & build, then deploys to production (https://papylon.me) after approval. The production deploy runs only while the repository variable `PRODUCTION_ENABLED` = `true` (Settings → Secrets and variables → Actions → Variables). Set it to anything else to pause production deploys.

### Secrets / variables (per environment)

| Name              | Type     | Staging                                       | Production                          |
| ----------------- | -------- | --------------------------------------------- | ----------------------------------- |
| `SSH_HOST`        | secret   | `<ssh-host>`                                  | `<ssh-host>` of the live account    |
| `SSH_USER`        | secret   | `<ssh-user>`                                  | `<ssh-user>` of the live account    |
| `SSH_PORT`        | secret   | `222` (the workflow defaults to 222 if unset) | `222`                               |
| `SSH_PRIVATE_KEY` | secret   | contents of the deploy key (private)          | its own deploy key (private)        |
| `SSH_KNOWN_HOSTS` | secret   | output of `ssh-keyscan -p 222 <ssh-host>`     | same, for the live host             |
| `WP_PATH`         | secret   | `<home>/public_html/papylon-staging`          | `<home>/public_html/papylon-new`    |
| `SITE_URL`        | variable | `<staging-url>`                               | `https://papylon.me`                |

Repository variable (not per environment): `PRODUCTION_ENABLED` = `true`.

Staging and production are **separate hosting accounts** under the same Hetzner main account. Each has its own SSH user, `authorized_keys` and paths, so each GitHub environment needs its own secrets and its own deploy key.

**Hetzner:** SSH for commands runs on port **222**. Port 22 is SFTP-only, so rsync/ssh must use 222.

Create one key per environment: `ssh-keygen -t ed25519 -f deploy_key -C "github-deploy-<env>"`. Add `deploy_key.pub` to `~/.ssh/authorized_keys` of that hosting account (or via the Hetzner panel), paste the private key into the secret, then delete the local copy.

## 2. Theme structure & assets

Theme path: `wp-content/themes/woodmart-child`. Same layout as the weareai theme: `assets/src/scss` (base / layout / components / pages / utils, entry `main.scss`) and `assets/src/js` are compiled by Gulp into `assets/dest/css` and `assets/dest/js`.

Both `dest/css` and `dest/js` are generated (in CI by `npm run build:production`) and git-ignored. Only `.gitkeep` is tracked. Never edit or commit them.

The original child `style.css` header and `woodmart_child_enqueue_styles()` are kept. `functions.php` enqueues `main.css`, `main.js` and `shop.js` only if they exist. `papylon_asset()` adds a `?time=` cache-buster whenever `WP_ENVIRONMENT_TYPE` is not `production`. Every `inc/*.php` file is auto-loaded.

Add new JS files in `assets/src/js` and add their handle to the `foreach` array in `functions.php`.

## 3. Deploy (what CI does)

1. Build: PHP syntax check, `npm ci && npm run build:production` in the theme. Pull requests stop here.
2. On push: `rsync -az --delete` over SSH (port 222) of the theme to `$WP_PATH/wp-content/themes/woodmart-child/` and of the plugin to `$WP_PATH/wp-content/plugins/papylon-pangraf-sync/`. Other plugins are not touched.
3. `wp cache flush && wp rewrite flush` via WP-CLI (`~/bin/wp`). Skipped if WP-CLI is missing.
4. Health check: `SITE_URL` must return HTTP 200.

Because of `--delete`, never edit theme or plugin files directly on the server. They are overwritten on the next deploy.

## 4. Server setup

1. Hosting: Hetzner shared hosting, two hosting accounts under one Hetzner main account. Staging lives in `public_html/papylon-staging` of the staging account. Production (papylon.me) is a separate hosting account.
2. Install WordPress + the **Woodmart parent theme** (premium, licence from ThemeForest) + WooCommerce and other third-party plugins manually, once per environment. These are **not** in Git. Plugin settings live in the database.
3. WP-CLI is installed at `~/bin/wp`.
4. `wp-config.php` (per environment, never in Git):

```php
define('WP_ENVIRONMENT_TYPE', 'staging');      // 'local' / 'staging' / 'production' – used by papylon_asset()
define('WP_DEBUG', false);
define('DISALLOW_FILE_EDIT', true);
define('WP_AUTO_UPDATE_CORE', 'minor');
```

5. Staging: protect with HTTP basic auth, and turn ON `Settings → Reading → Discourage search engines`. Production: `WP_ENVIRONMENT_TYPE` must be `'production'`, search engines allowed, no basic auth.
6. Backups: daily DB + `uploads` backup with an off-server copy. Test a restore once. Back up before any WooCommerce / Woodmart update (they can change the database).
7. First deploy: activate the theme "Woodmart Child" and the plugin "Papylon Pangraf Sync" in wp-admin.
8. Configure **WooCommerce → Pangraf sync**: API URL, token, supplier IDs (`id_dobavljac`), `id_m` values, image URL pattern, schedule. Use **Test connection**, then **Run sync now** once before enabling the schedule. The token can instead be set in `wp-config.php` as `define('PAPYLON_PANGRAF_TOKEN', '...');`.
9. **Server cron (required for the Pangraf sync).** The sync runs on Action Scheduler, which by default is started by WP-Cron, and WP-Cron only fires on page loads. With little or no traffic, the scheduled sync starts late or not at all, and the chained fetch/batch steps crawl along one visit at a time. Run cron from the server instead, on **both** staging and production:
   1. In the Hetzner panel of that hosting account, add a cron job:
      - **Interpreter:** the PHP version the site runs on (CI lints with PHP 8.2)
      - **Script (absolute path):** `<WP_PATH>/wp-cron.php`. Same path as the `WP_PATH` secret for that environment. To check it, SSH in (port 222), `cd` to the WordPress folder and run `pwd`.
      - **Freetext:** `*/15 * * * *` (every 15 minutes). If the panel rejects `*/15`, use `0,15,30,45 * * * *`.

      This runs `wp-cron.php` with PHP directly, not over HTTP, so staging's basic auth doesn't block it. Each run also processes the Action Scheduler queue, which hooks into WP-Cron.

      The cron job is only a clock tick: it runs whatever is due and exits. **How often the sync runs is set in the plugin** (WooCommerce → Pangraf sync → schedule and start time, default once a day at 03:00). Don't set the cron job itself to once a day. One sync is a chain of fetch/build/batch actions and each tick processes only about 30 s of it, so a daily tick would stretch one import over days. With `DISABLE_WP_CRON` on, the same tick also drives WooCommerce's own scheduled tasks (sale prices, pending-order cleanup, emails).
   2. Once the cron job has run at least once, add this to `wp-config.php`:

      ```php
      define('DISABLE_WP_CRON', true);   // cron is triggered by the server cron job, not by visitors
      ```

      Don't set this before the server cron works, or nothing scheduled will run.
   3. Check it: **WooCommerce → Status → Scheduled Actions**, group `papylon-pangraf-sync`. Nothing should sit in "Past-due", and "Next scheduled run" on **WooCommerce → Pangraf sync** should keep moving forward.

---

> **Reference:** papylon.me is live. Sections 5–7 are kept for re-checks and future migrations.

## 5. DNS (production)

| Record  | Name  | Value               |
| ------- | ----- | ------------------- |
| A       | `@`   | production IP       |
| CNAME/A | `www` | `@` / production IP |

- Lower TTL to **300 s at least 24 h before launch**; raise to 3600 after.
- Keep MX/TXT (email, SPF, DKIM) records untouched.
- Issue the TLS cert (hosting panel / certbot) after DNS points to the server, or use DNS-01 validation.
- Redirect `www` ↔ apex (pick one canonical) and http → https.

## 6. Launch day

1. Create the `production` environment with secrets and `SITE_URL`; set `PRODUCTION_ENABLED` = `true`.
2. Code freeze; merge `dev` → `main` via PR; approve the production deploy.
3. Full backup (DB + files).
4. If migrating from staging: `wp search-replace '<staging-url>' '<production-url>' --all-tables --skip-columns=guid` (run with `--dry-run` first), then `wp cache flush`.
5. Turn OFF "Discourage search engines" on production. Never copy staging robots/basic-auth settings to production.
6. Switch DNS A/CNAME records. Watch `dig +short <domain>` and check propagation.
7. Confirm HTTPS cert is valid and redirects work.
8. `wp rewrite flush`, resave permalinks, purge CDN/page cache.

## 7. Post-launch checklist

- [ ] Homepage, shop, category, product, cart, checkout load (HTTP 200)
- [ ] Place a real test order (payment gateway in LIVE mode, then refund); order emails arrive (SMTP/SPF/DKIM)
- [ ] Woodmart theme options / page builder pages and header/footer builder render; JS console has no errors
- [ ] WooCommerce: currency, taxes, shipping zones, stock, webhooks
- [ ] `robots.txt` allows crawling; no `noindex` meta; sitemap URL submitted in Search Console
- [ ] Product schema renders; canonical URLs correct
- [ ] Server cron job set up and `DISABLE_WP_CRON` on (section 4, step 9); `wp cron event list` shows nothing overdue; no past-due `papylon-pangraf-sync` actions
- [ ] Mixed content check (no http:// assets), PageSpeed/Lighthouse run
- [ ] Analytics/Tag Manager firing; 301s from old URLs if structure changed
- [ ] Error log clean for 24–48 h; uptime monitor (UptimeRobot etc.) added
- [ ] Backups run on schedule; DNS TTL raised back

## 8. Rollback

Revert the bad merge commit on the branch (`git revert -m 1 <sha>`) and push. CI redeploys the previous code (staging for `dev`, production for `main`). For DB issues, restore the latest backup.
