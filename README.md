# Papylon – WordPress / WooCommerce (Woodmart child theme + Pangraf sync plugin)

| Branch | Deploys to | Trigger                                                                                    |
| ------ | ---------- | ------------------------------------------------------------------------------------------ |
| `dev`  | Staging    | push                                                                                       |
| `main` | Production | push (manual approval), while repo variable `PRODUCTION_ENABLED` is `true`                 |

Flow: feature branch → PR into `dev` → test on staging → PR `dev` into `main` → production.

- `wp-content/themes/woodmart-child` – child theme (Gulp 5, SCSS `@use/@forward`: `assets/src` → `assets/dest`)
- `wp-content/plugins/papylon-pangraf-sync` – imports products, prices and stock from Pangraf (WooCommerce → Pangraf sync)
- The parent theme **Woodmart** and all third-party plugins (WooCommerce, etc.) are installed on the servers and are NOT in Git.

Local dev: `cd wp-content/themes/woodmart-child && npm ci && npm start` (edit `proxy` in `gulpfile.js`).
Full setup: `docs/RUNBOOK.md`.
