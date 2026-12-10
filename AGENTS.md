# AGENTS.md — Praison AI SEO (`seo-wordpress`)

## Overview
- **WordPress.org Slug:** `seo-wordpress` (https://wordpress.org/plugins/seo-wordpress/)
- **Main Plugin File:** `seo-wordpress.php` (do **not** rename — preserves `active_plugins` on live sites)
- **Text Domain:** `seo-wordpress`
- **GitHub Repo:** `MervinPraison/seo-wordpress` (branch `main`)
- **Docs Site:** https://seo.praison.ai/

## Version Single Source of Truth
Keep all three identical before tagging `vX.Y.Z`:
1. `seo-wordpress.php` header `Version: X.Y.Z`
2. `seo-wordpress.php` constant `AISEO_VERSION`
3. `readme.txt` `Stable tag: X.Y.Z` + matching `= X.Y.Z =` under the single `== Changelog ==` heading

## WordPress Security & Quality Rules
- Guard every PHP file with `if ( ! defined( 'ABSPATH' ) ) { exit; }`
- Nonce verify (`check_admin_referer` / `wp_verify_nonce`) and capability check (`current_user_can`) on all admin/AJAX/REST mutations
- Always `wp_unslash()` + sanitize inputs (`sanitize_text_field`, `absint`, `wp_kses_post`) and escape outputs (`esc_html`, `esc_attr`, `esc_url`)
- Never commit empty `.wordpress-org/` folders or `.gitkeep` inside `.wordpress-org/`
- Never mutate `readme.txt` inside CI workflows

## Local Audit & Release Commands
From the `wordpress-plugins` control-plane root:
```bash
python3 scripts/audit.py --plugin seo-wordpress --pcp
./scripts/svn-dry-run.sh seo-wordpress
```
From this plugin directory:
```bash
./release.sh --dry-run
./release.sh
```
Pushing annotated tag `vX.Y.Z` triggers GitHub Actions `deploy.yml` to run CI, deploy to WordPress.org SVN, and attach the byte-identical ZIP to the GitHub Release.
