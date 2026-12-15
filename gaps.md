# Remaining gaps

Internal checklist for later verification. Do not invent search ranks, volumes, or competitor positions. This file is excluded from the WordPress.org zip.

## 5.3.0 revalidation, 15 December 2026

| Workstream | Verified coverage | Remaining gap |
| --- | --- | --- |
| Setup and first fix | The released dashboard prioritizes indexing, setup, metadata and repeated 404s. The earlier browser run saved SEO metadata and confirmed it in public HTML. | Comparable task times and measured ranking outcomes across plugins are still open. |
| Search Console | 5.3.0 has 28- and 90-day comparisons, sortable page gains and losses, a filtered top-query drill-down and scheduled inspection for up to 25 URLs. The follow-up branch exports the saved page and query tables. | Each query table covers up to ten queries for the current period. Query-level gains and losses, longer per-post history and broader index coverage remain open. Live end-to-end OAuth and reporting also need a verified property. [AIOSEO Search Statistics](https://aioseo.com/docs/using-the-search-statistics-in-all-in-one-seo/) · [Rank Math URL inspection](https://rankmath.com/kb/url-inspection-api-integration/) |
| Migration and redirects | Preview and apply cover seven post metadata sources. Yoast, Rank Math and SEOPress also have selected term and template mappings. Redirection JSON and compatible vendor CSV rules preserve supported matching options. | Broader source mappings are still open. All in One SEO taxonomy data, global settings, redirects and custom schema are the most immediate coverage gaps. Advanced conditional and regex redirect imports also remain limited. [SEOPress migration sources](https://www.seopress.org/solutions/migrate-from/) |
| Builders and formats | The earlier Elementor browser run verified saved titles and descriptions in public HTML. Local checks covered Bricks metadata and approved custom-field formats. | Bricks needs a licensed editor run. Divi uses the shared WordPress editor workflow. [AIOSEO builder coverage](https://aioseo.com/docs/page-builder-integrations/) |
| Keyword rank checks | The released DataForSEO workflow has on-demand WP-CLI and REST calls, cost confirmation and rank history. Local tests covered provider responses and error handling. | A live billed lookup is still needed. A WordPress rank dashboard and keyword groups remain open. [AIOSEO keyword tracker](https://aioseo.com/docs/using-the-keyword-rank-tracker-feature-in-search-statistics/) |

Regression tests used the public 5.3.0 package on WordPress 5.4.26 with PHP 7.4.33 and WordPress 7.2 with PHP 8.5.1. The standalone suite passed 72 checks on each. Both WordPress installations passed the migration, editor, feature integration, rank provider and Search Console suites. The HTTP contract suite passed 54 checks on both. One `nosnippet` assertion initially failed on WordPress 7.2 and passed all subsequent runs without a code change. The CSV follow-up passed 37 Search Console checks on both installations.

The strict docs build produced 146 pages. The published Search Console, migration and builder guides were reachable. The CSV guide remains on the follow-up branch.

WordPress.org and GitHub have matching release ZIPs. The release used the authenticated SVN checkout because the GitHub deployment environment still lacks its SVN credentials. [Deployment run](https://github.com/MervinPraison/seo-wordpress/actions/runs/49428022513)

## Follow-up implementation

- Search Console compares up to 25 queries per period for the site or selected page. The comparison and CSV retain device, country and page filters. Unknown values stay blank in the export. The workflow passed on WordPress 5.4 and 7.2, including the download through an authenticated WordPress session. Live OAuth and longer-term reporting remain open.
- The All in One SEO import preview covers supported term metadata and default title and description templates. A local cutover from All in One SEO Lite 5.0.6.2 verified matching public titles and descriptions for a page and category. Pro term imports passed database fixture tests. Pro redirects, custom schema and broader global settings remain open.

## Comparison with the 5.0.11 working copy

The comparison used the uncommitted changes in `~/aiseo` at `6f35ddb` and the 5.1.0 plugin at `fcaf4b2`. The older checkout also contains implementations of the breadcrumb block, Markdown/llms.txt, redirects, HTML sitemap, IndexNow, SEO scoring, and schema. The integration uses the 5.1.0 entry points for those features.

Regression coverage lives in `tests/source-integration-test.php`. Run it with WP-CLI on a disposable site using pretty permalinks. WooCommerce adds product assertions when active. The external IndexNow transport is intercepted. Browser coverage included a Gutenberg robots setting, a crawl setting, and saving alt text from the Media Library.

The 5.2.0 release checks covered an in-place upgrade from 5.1.0, WordPress 5.4 with PHP 7.4, WordPress 7.2 with WooCommerce, and bilingual post and term sitemaps with Polylang. WPML end-to-end output and live AI-provider responses still need verification.

## Editor

- The Gutenberg advanced sidebar was verified on local WordPress 7.2. The improver still needs an end-to-end check with an AI provider.
- Table of contents is an analysis hint only; there is no insertable TOC block.
- Copy SEO fields to translations from the post editor (sync already exists on CLI/REST).
- Dual surfaces: classic metabox and block-editor sidebar both remain.

## WooCommerce

- Extra product identifier fields in the metabox (brand, GTIN) beyond what WooCommerce already stores and Product schema already reads.
- Dedicated shop-page SEO screen (the shop page currently uses the normal page metabox).
- Product category archive extras beyond the shared taxonomy SEO fields.

## Search data

- Google Search Console OAuth has not been live-tested with a real Google Cloud client.
- The 5.3.0 release includes 28- and 90-day reports, sortable page changes, filtered query drill-down, and an opt-in inspection watchlist for up to 25 pages.
- The CLI and REST rank commands support explicit, paid DataForSEO lookups for English desktop Google results in four countries. Live provider billing and API responses still need verification.

## Migrations and redirects

- Native Redirection JSON preserves supported query, slash and case handling for unconditional path rules and 410 actions. Review skipped regex, conditional and colliding rules. Compatible vendor CSV imports and the migration preview report unsupported rows and fields.
- All in One SEO now imports modern and legacy post metadata. Global settings, taxonomy metadata, redirects and custom schema still need separate source mappings.
- The SEO Framework, Slim SEO and SmartCrawl now import supported saved post metadata. Review global templates, taxonomies and unsupported social settings during cutover.

## WordPress SEO competitor benchmark

The 14 December 2026 baseline used the WordPress.org 5.2.0 ZIP, which matched its Git tag for the Search Console, import and redirect classes. That release showed top pages and queries. The working copy at the time added filtered reports, period comparisons, sitemap status, URL Inspection, three metadata sources, and Redirection JSON. Those changes shipped in 5.3.0.

Praison combines bulk editing, redirects, WooCommerce structured data, AI discovery, and WP-CLI, REST and MCP workflows in one free plugin. It also already has in-editor internal-link suggestions and a dashboard orphan-page queue. The review found specific workflow leads among competitors. It did not measure ranking outcomes, frontend performance, or task completion time across the group.

| Plugin | Published capability to benchmark |
| --- | --- |
| [Yoast SEO](https://yoast.com/help/how-to-use-yoast-seo-in-elementor/) | Dedicated Elementor editing controls, plus guided SEO workflows and a WooCommerce add-on. |
| [Rank Math](https://rankmath.com/kb/url-inspection-api-integration/) | Scheduled index checks across content with filters and crawl diagnostics. |
| [All in One SEO](https://aioseo.com/docs/using-the-search-statistics-in-all-in-one-seo/) | Winning and declining pages, per-post history and tracked keywords in Search Statistics. |
| [SEOPress](https://www.seopress.org/solutions/migrate-from/) | More source plugins and migrations for redirects and settings where supported. |
| [The SEO Framework](https://wordpress.org/plugins/autodescription/) | Automated metadata with a lean settings workflow. |
| [Slim SEO](https://docs.wpslimseo.com/slim-seo-pro/schema/integrations/page-builders/) | Documented builder-content integration for dynamic schema fields. |
| [SmartCrawl](https://wordpress.org/plugins/smartcrawl-seo/) | Guided site SEO checkup and recommendations. |
| [Squirrly SEO](https://wordpress.org/plugins/squirrly-seo/) | Focus Pages with prioritized optimization tasks. |
| [SureRank](https://surerank.com/docs/how-to-set-up-and-use-the-surerank-content-performance-table/) | Free, sortable page-level Search Console report with a query drill-down. |
| [SiteSEO](https://wordpress.org/plugins/siteseo/) | In-place migration and Search Console reporting in Pro. |
| [Visibility](https://wordpress.org/plugins/native-aeo-pack/) | Markdown and `llms.txt` controls, including an option to apply `nosnippet` to generated content. |

### Findings from the pre-implementation revalidation

1. **Preserve redirect matching before shipping.** The local importer accepts Redirection's default `exact` query mode, while Praison's path normalization strips the request query string. The same imported path matched with and without a query string in a direct code check. Preserve the match condition or explicitly skip the rule. Add a preview and a field-level outcome report to the existing migration flow, then map term metadata, global templates and native redirect exports from the major source plugins. [Redirection query matching](https://redirection.me/support/matching-a-url/)
2. **Make Search Console actionable.** Test OAuth and refresh with a real property. Extend the existing report with sortable page gains and losses, query drill-down and quota-aware scheduled inspection. Report Search Console position separately from tracked ranks, which still require a provider. Use the existing report and snippet queue as the entry points. [SureRank content report](https://surerank.com/docs/how-to-set-up-and-use-the-surerank-content-performance-table/) · [Google API limits](https://developers.google.com/webmaster-tools/limits)
3. **Close builder and custom-field gaps.** The current description fallback reads saved Bricks text. Add tested in-builder editing and opt-in custom-field template support for common builder workflows, starting with Elementor and Bricks. [Yoast in Elementor](https://yoast.com/help/how-to-use-yoast-seo-in-elementor/) · [Slim SEO builder integrations](https://docs.wpslimseo.com/slim-seo-pro/schema/integrations/page-builders/)
4. **Guide users from setup to a first fix.** Build on the setup wizard, site audit, existing linking tools and 404 monitor with a shortlist of prioritized actions. Benchmark a fresh install, a migration and a first SEO fix on matching sites before making usability or speed claims. [SmartCrawl setup and checkup](https://wordpress.org/plugins/smartcrawl-seo/) · [Squirrly Focus Pages](https://wordpress.org/plugins/squirrly-seo/)

### Follow-up benchmark

Each free plugin ran alone on the same disposable WordPress 7.2 site with the same public post and theme. The check used activation defaults and blocked external requests. A passing title, canonical or description means the post returned one nonempty tag. Every plugin served the post with HTTP 200, one title, one canonical and an XML sitemap at a standard URL. WordPress supplied the title, canonical and sitemap with all plugins disabled. No setup wizard, premium add-on, account or external keyword provider was involved in this default-output snapshot.

| Plugin | Tested version | Automatic description | `/llms.txt` response |
| --- | --- | --- | --- |
| Praison AI SEO candidate | 5.2.0 working copy | Yes | Yes |
| [Yoast SEO](https://wordpress.org/plugins/wordpress-seo/) | 29.1 | — | — |
| [Rank Math](https://wordpress.org/plugins/seo-by-rank-math/) | 1.0.285 | — | — |
| [All in One SEO](https://wordpress.org/plugins/all-in-one-seo-pack/) | 5.0.6.2 | Yes | — |
| [SEOPress](https://wordpress.org/plugins/wp-seopress/) | 10.4 | Yes | — |
| [SureRank](https://wordpress.org/plugins/surerank/) | 1.11.3 | Yes | — |
| [The SEO Framework](https://wordpress.org/plugins/autodescription/) | 5.2.3 | Yes | — |
| [Slim SEO](https://wordpress.org/plugins/slim-seo/) | 4.11.8 | Yes | — |
| [SmartCrawl](https://wordpress.org/plugins/smartcrawl-seo/) | 3.17.2 | Yes | — |
| [Squirrly SEO](https://wordpress.org/plugins/squirrly-seo/) | 14.2.16 | — | Yes |
| [SiteSEO](https://wordpress.org/plugins/siteseo/) | 1.4.3 | Yes | — |
| [Visibility](https://wordpress.org/plugins/native-aeo-pack/) | 3.5.1 | Yes | — |

The candidate gives users automatic metadata and sitemap output before setup, with manual editing available for important pages. The setup review highlights blocked indexing, and the dashboard suggests specific pages and issues to review. Search Console reports connect page declines to query detail and a snippet editing workflow. The benchmark measured local behavior. Search ranking improvements require observed data over time.

A Chromium run followed setup at a mobile viewport, resolved WordPress search visibility, and opened the SEO panel from the dashboard. After saving a title and description, the run reloaded the editor and verified both exact values in the public HTML.

The vendor workflow comparison still shows room to improve in three areas.

- **Search reporting.** Praison compares page metrics across periods, shows the selected period's top queries and supports a scheduled inspection watchlist. Rank Math documents index status across its content list. AIOSEO documents keyword groups and post-level history in its paid tier. Praison's separate DataForSEO workflow checks an actual results page for a location and keyword. [Rank Math URL inspection](https://rankmath.com/kb/url-inspection-api-integration/) · [AIOSEO Search Statistics](https://aioseo.com/docs/using-the-search-statistics-in-all-in-one-seo/) · [AIOSEO keyword tracker](https://aioseo.com/docs/using-the-keyword-rank-tracker-feature-in-search-statistics/)
- **Migration.** Praison previews supported fields from seven SEO plugins and imports redirects through a dedicated workflow. SEOPress advertises more source plugins, with global metadata and redirects mapped for supported sources. [SEOPress migration sources](https://www.seopress.org/solutions/migrate-from/)
- **Builder editing.** Praison provides title and description editing in Elementor and Bricks. Yoast documents a broader panel in Elementor. AIOSEO documents SEO controls in Bricks, Divi and other builders. [Yoast Elementor panel](https://yoast.com/help/how-to-use-yoast-seo-in-elementor/) · [AIOSEO page builders](https://aioseo.com/docs/page-builder-integrations/)

### Integration verification and corrections

| Integration | Exercised | Live verification still needed |
| --- | --- | --- |
| Google Search Console | Google's API accepted the available identity and returned an empty property list. Local fixtures covered consent state, refreshed tokens, reports, page-query drill-down and inspection scheduling. | Complete browser authorization and validate reports against an owned property. [Google authorization](https://developers.google.com/webmaster-tools/v1/how-tos/authorizing) |
| DataForSEO | Local fixtures covered cost confirmation, request and response handling, rank matching, and history. | Verify an account-backed response and the billed lookup. [DataForSEO trial](https://dataforseo.com/help-center/how-does-your-free-unlimited-trial-work) |
| Bricks | Local fixtures covered SEO metadata, editing permissions and the conditions that suppress duplicate head output. | Save and reload the fields in a licensed Bricks editor and verify the published HTML. [Bricks installation](https://academy.bricksbuilder.io/getting-started/installation-setup/) |

- Replaced Search Console authorization state with a short-lived value tied to the WordPress login session. Stale, superseded and replayed callbacks are rejected before code exchange.
- Applied the `nosnippet` preference to automatically generated Markdown and both `llms.txt` listings. The regular HTML remains available with its robots directive. [Visibility](https://wordpress.org/plugins/native-aeo-pack/) · [Google robots directives](https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag)
- Restored HTML robots output on WordPress 5.4–5.6 so per-page directives and the WordPress search visibility setting take effect. [WordPress robots template reference](https://developer.wordpress.org/reference/functions/wp_robots/)
- The setup review flags when indexing is discouraged. The dashboard and builder links open the SEO controls directly, including in Gutenberg after its URL resets.

## Monitoring

- Competitor URL comparison and backlink add/check forms are available in Monitoring.
- 404 email or Slack notifications.

## Templates and builders

- Approved text and scalar custom fields can be used in title and description formats. Complex field types and unapproved fields still need manual SEO copy.
- Elementor SEO title and description saves passed a real editor test. Bricks controls need a licensed editor test. Divi continues to use the shared WordPress editing controls.

## Admin quality

- Remaining inline `style=` attributes on some admin views.
- Main menu is visible to `edit_posts`; settings are capability-gated but authors still see the plugin.
- Settings is still one form; the side nav only jumps to sections.

## WordPress AI (as of November 2026)

Core and canonical plugins, not our own OpenAI client:

- Gutenberg SEO sidebar still uses custom AJAX on 7.0+, not `@wordpress/abilities` `runAbility()`.
- Official AI plugin Meta Description: PHP filter is registered; Gutenberg `ai.metaDescription.seoAdapters` JS adapter not added (REST meta already `show_in_rest`).
- WordPress AI connectors handle text, structured output, and vision on supported sites. Live provider responses remain a separate integration check.
- WordPress 7.2 (RC in November 2026, due 8 December) adds `required_capabilities` and `prepare_input()`. Keep `permission_callback` until 7.2 is the floor.
- Official AI plugin also has alt text, slug suggestions, editorial SEO notes, and markdown feeds. We already cover alt, permalinks, and llms.txt ourselves; only share keys/connectors, do not duplicate those UIs.

## AI assistants

- MCP abilities are registered for WordPress 6.9+ with output schemas, `meta.public`, `meta.show_in_rest`, and `meta.mcp.public`. Verified on the local HTTPS site against official MCP Adapter 0.7.2: HTTP `initialize`, `tools/call` discover, and `tools/call` execute for site SEO, post SEO, and list posts. A named desktop assistant (Claude Desktop / Cursor MCP config) has not been click-tested.

## Internationalisation

- No shipped `.pot` / translations. Do not add `load_plugin_textdomain()` on WordPress 6.7+ (Plugin Check ERROR).

## Earlier backlog still open

- Dedicated WooCommerce product SEO UI (brand/GTIN metabox, shop screen).
- Live Search Console OAuth against a real Google client.
- A paid DataForSEO smoke test.
- Browser verification of the AI rewrite preview with a live provider.
- Desktop MCP client config (Claude Desktop / Cursor) against the local Valet HTTPS endpoint.
- Gutenberg `runAbility()` instead of custom AJAX on WordPress 7.0+.
