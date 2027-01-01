=== Praison AI SEO ===
Contributors: MervinPraison
Tags: seo, ai, schema, sitemap, redirects
Requires at least: 5.4
Tested up to: 7.2
Stable tag: 5.6.14
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free WordPress SEO tools for content audits, search previews, bulk editing, AI writing, WooCommerce schema, XML sitemaps, redirects, and llms.txt.

== Description ==

**Find your next SEO fix on the WordPress dashboard.** Start with prioritized links to setup, indexing, and content fixes. The Content Health Audit groups pages that share a search description, including generated descriptions. It also flags duplicate titles and missing descriptions. Pick a post to see a live search preview, or use the bulk editor to update a group of posts together.

Every plugin feature is free, including WooCommerce product schema, redirects, and AI discovery tools. Core SEO works without an AI account. If you want AI writing or image descriptions, connect your own provider. Its usage charges may apply.

**Switching SEO plugins?** Preview saved metadata from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO, SmartCrawl, and SureRank. Review proposed changes while the active source continues handling your site’s SEO output in migration standby. [See the dashboard, editor, and migration tools](https://wordpress.org/plugins/seo-wordpress/#screenshots).

= Find the pages worth fixing first =

* **Prioritized actions.** Review crawl issues and lost search clicks from the dashboard. Assign a page to an editor or hide the reminder for a week.
* **Link repairs.** Scan for broken destinations and redirect chains, find orphan pages, preview a suggested link in its original paragraph, and undo the edit if needed.
* **Search opportunities.** Compare daily traffic, find queries shared by multiple URLs, and use selected search terms to prepare an optional AI content brief.
* **AI visibility.** Filter Search Console to Google AI results, test crawler access and compare referrals, manually recorded Bing citations and sampled answers separately.
* **SEO change history.** Compare and restore individual fields after an edit or import. Check the dates alongside the page’s search trends.
* **Store and local SEO.** Check WooCommerce offers for missing fields or repeated identifiers. Publish individual branch pages with holiday hours and list them with [aiseo_locations].

= What you can do with Praison AI SEO =

* **Live SEO score and 20+ content checks.** Open the Gutenberg sidebar as you write. Spot titles that may get cut off, focus keywords already used on another post, and paragraphs that run long. Classic Editor users can open the SEO metabox.
* **Search and social previews.** Compare desktop and mobile search snippets, then choose the headline, description, and image readers will see in your Facebook and X card previews.
* **Edit SEO metadata in Elementor.** Open Praison AI SEO in Page Settings to update the title, description, focus keyword, canonical URL and social title from the builder.
* **AI Content Studio and in-editor rewriting.** Turn a topic into a full post draft, brief, outline, or FAQ. When editing an existing article, select one block and compare a rewrite with your original. Use Meta Variations to compare alternative SEO titles and descriptions.
* **Bulk SEO editor and image alt text.** Edit titles, descriptions, and keywords in a spreadsheet-style view. Fill empty descriptions from page text, find images missing alt text, and describe them in the Media Library or generate alt text for a batch of images with AI.
* **Read-only tools for agents.** Opt in to publish a documented public API, an OpenAPI specification and two MCP tools for finding public resources and recent articles. No API key or AI provider required. The included Agent Skills guide shows assistants how to cite the original pages.
* **AI search and agent discovery.** Give AI tools a readable index of your eligible public content at `/llms.txt`, longer excerpts at `/llms-full.txt`, and Markdown versions of individual pages. Set robots.txt rules for individual AI crawlers and publish your preferences for search, AI input, and training.
* **WooCommerce product SEO.** Sell a shirt in several sizes? Product schema can describe its variants, prices, availability, and GTINs using your WooCommerce data. Add shipping details when you have them. Choose how out-of-stock products are indexed.
* **XML sitemaps, redirects, and 404 monitoring.** Help crawlers find articles, images, videos, and news. See which old URLs still get traffic and send visitors to the right replacement.
* **Google Search Console in WordPress.** Compare 28- or 90-day results to see which pages and search queries gained or lost clicks and impressions. Filter by device, country, or page, and save the filtered results as CSV. Check submitted sitemaps, inspect selected posts once or add them to a recurring watchlist, then show saved results in the optional **Google index** column. Open **Pages to review** to find pages with high impressions and few clicks.

= Tools for publishers and content teams =

* **Keyword research and content ideas.** Give your AI provider a seed phrase to get related keywords, or enter a topic in Content Studio to brainstorm articles. Use Search Console for measured query performance.
* **Readability and inclusive language.** Check reading ease, sentence length, and passive voice. Content analysis also flags selected English phrases and suggests alternatives you can use at your discretion.
* **Internal links and orphan posts.** Find published posts with no incoming internal links and get suggestions for related articles to link from your content.
* **Posts list and site-wide templates.** Mark cornerstone articles and filter the posts list for them, missing metadata, or pages marked `noindex`. Use Quick Edit for a single post or title and description formats with approved text or numeric custom fields.
* **Structured data and editor blocks.** Preview JSON-LD for articles, local businesses, events, job postings, FAQs, and how-to guides. Insert FAQ and breadcrumb blocks, choose the primary category and breadcrumb label, and open Google’s Rich Results Test from the editor.
* **Shareable SEO reports.** Open **AISEO → Advanced → Unified Reports** to see how many published posts have SEO metadata and review recent post scores. Download the HTML report to share with your team.
* **Traffic and competitor research.** Compare a competitor page with one of yours on title length, headings, word count, images, and links. Check backlinks you track, connect GA4, or add webmaster verification codes.

= Technical SEO and site management =

* **Custom post types and archive SEO.** Choose which public post types get SEO controls and which taxonomies appear in the sitemap. Write distinct search titles and descriptions for category and tag archives or mark an individual archive `noindex`.
* **Indexing and crawl controls.** Choose canonical URLs, robots directives, search preview limits, and individual crawl cleanup options. Set external link attributes, customize RSS output, or shorten taxonomy archive URLs with collision checks.
* **Sitemaps for people and search engines.** Publish a paginated HTML sitemap for visitors and XML sitemaps that list eligible content, including public post-type archives. Keep site-wide permanent redirects and removed URLs out of sitemap listings. Use IndexNow to notify participating search engines when you publish changes.
* **Automatic URL changes.** Send old post and category URLs to their replacements with 301 redirects, or return 410 Gone for removed content. Use regex rules for URL patterns and CSV import or export for larger moves.
* **Caching for busy sites.** The plugin caches generated XML sitemaps and AI discovery indexes so repeated crawler visits can reuse the same output. XML is generated on request when site code uses the custom canonical filter.
* **Migration and rollback.** Preview metadata from eight SEO plugins, preserve saved values and apply changes in resumable batches. Use WP-CLI to switch SEO output or reactivate the source on a single site, with an optional private database snapshot before applying metadata.
* **Large metadata backups.** Download SEO metadata in batches and check an entire JSON file before restoring it. Pause or retry a batch from the open browser tab. Supported browsers can save directly to disk for large sites.
* **Bring over redirects.** Preview compatible rules from installed Yoast SEO Premium and Redirection data. Keep existing rules and review unsupported matching conditions before applying. CSV and Redirection JSON file imports are also available.
* **Multilingual sites and teams.** Work with WPML, Polylang, or TranslatePress for translated URLs and language annotations. Assign SEO permissions by role. Use Easy or Advanced Mode to choose which controls you see, and jump to SEO screens from the WordPress Command Palette where available.
* **Developer and AI integrations.** Use WP-CLI to preview shorter permalinks or the REST API to retrieve a per-post report with readability, link, and image analysis. Expose SEO abilities through the WordPress MCP Adapter or configure a supported AI provider under **Settings → Connectors** on WordPress 7.0 or later.
* **Optional keyword rank checks.** Connect your own DataForSEO account and confirm a single check in Monitoring, WP-CLI or REST. In Monitoring, you can also authorize a limited series of weekly checks. The history records matching results. DataForSEO charges for each check.

= Get your first result =

* **Starting a site?** Open **AISEO → Setup wizard**, choose **Easy Mode**, and write your homepage search title and description. Visit `/sitemap_index.xml`, then copy and open the posts sitemap URL to see which pages it lists.
* **Improving an established site?** Open **AISEO → Dashboard → Content Health Audit** and expand a group under **Duplicate descriptions**. Open an editable page from the group, write a description for that page, and check its mobile preview before updating. For missing descriptions, select posts in **Posts → All Posts** and apply **Fill empty SEO descriptions from page text**.
* **Choosing what to improve next?** Connect Google Search Console and look at your top pages and queries. If a page earns impressions for a relevant query but few clicks, revisit its title and description, then follow its performance over time.

[Explore the documentation](https://seo.praison.ai/).

== Installation ==

1. In WordPress admin, open **Plugins → Add New Plugin**, search for **Praison AI SEO**, and click **Install Now**. If you already downloaded the ZIP, choose **Upload Plugin** on the same screen.
2. Click **Activate**. Follow the setup wizard, or reopen it from **AISEO → Setup wizard**.
3. Choose your site identity, review the sitemap setting, and save your homepage title and description. Open the dashboard when the wizard finishes.

== Frequently Asked Questions ==

= Do I need to pay or connect an AI provider? =

The plugin is free. Search previews, manual editing, structured data, sitemaps, and redirects work without an AI provider. For optional AI generation, configure a supported provider under **Settings → Connectors** on WordPress 7.0 or later, or enter your OpenAI API key in **AISEO → Settings**. Your provider's usage charges may apply.

= Will search engines use my title and description exactly as written? =

The preview shows how your wording could appear. Search engines choose the title and snippet they display and may adapt them to the query. Use Search Console to follow changes in impressions and clicks over time. A preview or an SEO score cannot predict a ranking.

= Can I bring over metadata from another SEO plugin? =

Back up your site and open **AISEO → Migration**. Choose a source and select **Preview import**. Use **Field report** to review fields that would change, values kept, and items that need attention. Leave overwrite off to protect existing AISEO metadata. Apply the preview in batches, then verify representative URLs after switching the active SEO plugin. [See supported fields and the switching checklist](https://seo.praison.ai/docs/management/migration).

From the command line, run `wp aiseo migrate preflight --user=admin`, then `wp aiseo migrate run yoast --user=admin` for a preview. Substitute your administrator login and source. Add `--apply` only after reviewing the preview. See the [migration guide](https://seo.praison.ai/docs/management/migration) for scope, backups, and switch verification.

= How do I roll back an SEO plugin switch? =

If you switched from WP-CLI, preview with `wp aiseo migrate rollback --user=admin` and add `--apply` when ready. Praison keeps the imported fields and returns public SEO output to the source plugin. A private database snapshot is the recovery point for earlier database values. [See the switching and recovery steps](https://seo.praison.ai/docs/management/migration).

= Do JSON backups preserve inherited indexing rules? =

Backups exported with version 5.6.4 or later save the rules set on each post. When you replace existing values, a post with no saved rule in the backup returns to the current post-type or WooCommerce policy. CSV still shows the effective rules at export time. Check indexing on a staging site after restoring an older JSON backup. [See the backup and restore guide](https://seo.praison.ai/docs/management/backup-restore).

= Does deleting the plugin remove saved SEO data? =

Yes. Deactivate the plugin to pause it. Deleting it invokes WordPress uninstall, which removes Praison AI SEO options, metadata and tables. Download a metadata backup and keep a full database backup before deleting the plugin.

= Can I use the plugin with the Classic Editor or WooCommerce? =

The block editor has an SEO sidebar, and the Classic Editor has an SEO metabox. WooCommerce stores can add product structured data and configure visibility for out-of-stock products.

= Which features send data outside WordPress? =

Optional integrations include AI providers, Google Search Console, DataForSEO, Google Analytics, IndexNow, and checks on competitor or backlink URLs. See the External Services section for what each feature sends and when.

= Where can I get help? =

See the [documentation](https://seo.praison.ai/), ask in the [WordPress.org support forum](https://wordpress.org/support/plugin/seo-wordpress/), or [report an issue on GitHub](https://github.com/MervinPraison/seo-wordpress/issues).

== Screenshots ==

1. See which setup tasks are complete and switch individual SEO features on from the dashboard.
2. Check a focus keyword and edit search metadata alongside the article in the Gutenberg sidebar.
3. Preview a search snippet and see the SEO score while editing a post.
4. Compare individual content analysis scores to decide what to revise first.
5. Connect an AI provider for optional writing tools and choose a title format.
6. Find images with empty alt text and select an image to generate a description.
7. Enter an old URL and its replacement to create a redirect.
8. Review several posts together and edit their titles, descriptions, and keywords in the bulk editor.
9. Write and save alt text beside the image in the WordPress Media Library.
10. Choose individual crawl cleanup settings, shown here with shortlink removal enabled.
11. Preview a Yoast SEO migration. Review proposed changes, existing values and flagged fields before applying the import.
12. See setup detect Yoast SEO and keep its output active while you open the migration preview.
13. Find pages that share a search description. Expand a group and open a page’s SEO controls from Content Health Audit.

== Changelog ==

= 5.6.14 =
* Group duplicate effective search descriptions across distinct eligible URLs in Content Health Audit. Compare matching pages and open their SEO controls from the dashboard.

= 5.6.13 =
* Preserve existing registered routes at short taxonomy pagination URLs. Occupied page numbers retain their original archive URLs in navigation, redirects and canonical tags.

= 5.6.12 =
* Restore short taxonomy archive and feed routes on WordPress 5.4 after a conflicting page is permanently deleted. Existing stale rewrite rules refresh automatically, so there is no need to resave permalinks.
* Let reclaimed short taxonomy URLs serve the archive or feed even when a former page has an automatic removal rule. Keep reclaimed archives eligible for XML sitemaps and preserve redirects you set up yourself.
* Resolve short taxonomy archives and feeds when your server supplies PATH_INFO for index.php permalinks.

= 5.6.11 =
* Keep Site Scan canonical and sitemap checks consistent with the custom canonical filter. Intentional alternate canonicals no longer trigger missing-sitemap warnings. The scan still reports an unexpected HTML canonical or a missing eligible page.

= 5.6.10 =
* Security hardening: escape HTML tags in JSON-LD output (`JSON_HEX_TAG | JSON_UNESCAPED_UNICODE` in `AISEO_Schema::output_schema()`), add IPv6 `AAAA` private/reserved range validation in SSRF checks, bound and author-scope bulk CPT metadata and image alt queries with `wp_slash()` preservation, eliminate PCRE backreference expansion in title template separators, and replace unsafe `maybe_unserialize()` calls with safe JSON/no-object decoding.
* Add regression tests covering `CVE-2026-134055` (`WP_HTML_Tag_Processor` and legacy `wp_html_split` + `wp_kses_hair` fallback), JSON-LD escaping, title separator safety, and SSRF protection.
* WordPress Coding Standards and Plugin Check hygiene: eliminate global variable overrides and file-wide `phpcs:disable` in link repairs view, replace direct `serialize()` and `json_encode()` calls with WordPress APIs, remove `@` error suppression on `DOMDocument::loadHTML()`, and document legacy Universal Analytics alongside GA4 under External Services.

= 5.6.9 =
* Keep XML sitemap entries and language alternates consistent with custom canonical URLs set by a theme or site plugin. Apply the existing canonical filter to posts, terms, and author archives, including when an older sitemap is already cached.

= 5.6.8 =
* Add a **Google index** column to Screen Options on Posts and Pages for administrators who connect Search Console. View saved background inspection results, dates and refresh warnings without using more Google API quota.
* Hide saved URL Inspection results when the public permalink changes, even if WordPress still resolves the old address to the same post.

= 5.6.7 =
* Keep WordPress canonical redirects working for posts and pages whose addresses or tracking parameters contain sitemap-related text. Preserve XML sitemap aliases and register the archive sitemap route.
* Write post sitemap modification dates in UTC. Omit the date when an older import has no recorded UTC timestamp.
* Improve Site Scan indexing checks. It interprets whole robots directives and honors Googlebot scope when reading HTTP headers, avoiding false indexing alerts for image preview limits or rules addressed to other crawlers.

= 5.6.6 =
* Internal linking suggests only public, unprotected destinations and refreshes saved suggestions when a destination becomes unavailable or its permalink changes.
* The block editor requests internal link suggestions when you select **Get suggestions**. Private and restricted source posts use local keyword matching.

= 5.6.5 =
* Serve Praison XML sitemaps at the shared sitemap address while keeping Jetpack News available. Include the latest-posts homepage and eligible public post-type archives.
* Apply Redirect Manager eligibility to XML and HTML sitemaps. Exclude permanent redirects and removed URLs. Keep temporary redirects eligible and evaluate imported query conditions against the listed URL.
* Keep paginated archive canonical, social, and structured data URLs aligned with the site’s language routing. Improve multilingual sitemap eligibility and language links.
* Use the same hierarchy and saved labels in visible breadcrumbs and structured data. Connect archive and post breadcrumbs to the page schema, with a separate control for breadcrumb structured data.
* Improve permanent deletion responses, social image metadata, feed and reading time handling, and webmaster verification. Recheck term visibility before sending IndexNow notifications and restore the daily 404 log cleanup schedule when needed.
* Apply optional image alt suggestions on classic and REST uploads. Preserve authored and decorative alt text and skip generic camera filenames.
* When short taxonomy URLs are enabled, redirect eligible original archive URLs and preserve supported pagination and feed endpoints.

= 5.6.4 =
* Restore saved indexing and follow rules from new JSON backups without turning inherited visibility into a permanent post rule. Preserve existing choices by default and allow an explicit overwrite to restore inheritance.

= 5.6.3 =
* Export large SEO backups in browser batches, stream to disk in supported browsers, and validate a complete JSON backup before restoring it.
* Preview and import supported redirects from Yoast SEO Premium and Redirection without overwriting existing rules.
* Switch SEO output and roll back to the prior plugin with WP-CLI on a single site. Keep imported metadata and support private database snapshots for data recovery.
* Migrate supported Yoast homepage formats, public profiles, site identity, and attachment settings. Improve coverage of dynamic title variables.
* Reduce repeated cache and history writes on bulk import while keeping field undo. Preserve Search Console and rank check schedules on deactivation.
* Refresh sitemap caches, render title and schema text consistently, and include two migration screenshots in the plugin listing.

= 5.6.2 =
* Verify private directory permissions and use WordPress filesystem permissions when creating a WP-CLI migration snapshot.
* Check that the runtime cache API is available before using it during migration. Preserve exclusive creation of paginated backup files.

= 5.6.1 =
* Preview and apply competitor post metadata in resumable batches. Recover a paused import after reloading its tab, protect existing fields and keep the active source in charge of overlapping SEO output.
* Optionally save a private database snapshot before applying a migration in WP-CLI.
* Restore WP-CLI reporting, isolate export commands, and add explicit user checks and migration preflight.
* Preserve more source fields, including assigned WooCommerce primary categories, social images with local media, and supported author and indexing settings.
* Preserve existing sitemap addresses and tighten public agent discovery, including noindex and zero-snippet rules. Inspect the HTTP status of the MCP Server Card and Agent Skills index from URL access.
* Recheck publication status, current permalinks and permissions before sending URLs to Google for manual or scheduled index checks.
* Run a one-time Google index status check on selected posts or pages. Review each result in Scheduled URL checks without setting up a recurring schedule.
* Select published posts or pages in WordPress and add them to the Search Console URL Inspection watchlist with one bulk action. Checks run in the background under existing quotas.
* Keep posts marked 410 (Deleted) out of public Markdown, llms listings, the public posts API and the site-wide schema map. IndexNow can still report a removed URL.
* Remove URLs with permanent redirects or 410 responses set in the post editor from post, image, video and news XML sitemaps. Temporary redirects preserve eligibility.
* Keep duplicate URLs out of XML sitemaps when their canonical points elsewhere. Each eligible URL supplies its own timestamps and media entries.
* Preserve the site-wide search visibility setting and other noindex directives when the internal search-results switch is off.
* Display XML sitemap indexes and child maps in current browsers using CSS.
* Use Google News language codes for saved settings and WordPress locales, including Simplified and Traditional Chinese.

= 5.6.0 =
* Help AI clients find and cite recent public posts with a checksummed Agent Skills guide when the read-only API is enabled.
* Respect visitor access and excluded blocks across Markdown, llms.txt, public post listings and the schema map. Link eligible published privacy policies.
* Check ownership and permissions for REST edits, media, taxonomies, custom post exports and legacy migrations.
* Protect newly saved provider credentials and cached Search Console access tokens with authenticated encryption. Keep existing credentials readable.
* Limit the size and duration of page requests for competitor and backlink analysis.
* Count distinct link destinations, including relative URLs and Divi button links. Treat sponsored and user-generated links separately.
* Preserve existing SEO fields and disabled tracking settings during legacy imports. Require an authorized user for custom post exports.
* Use the WordPress time zone for local Event start times and preserve dates and explicit offsets.

= 5.5.1 =
* Added request limits, retry guidance and a versioning policy for the public tools.
* Added an optional guide shortcut at /api and structured errors for unclaimed API paths. Existing WordPress pages and REST routes keep priority.

= 5.5.0 =
* Added an optional read-only public API, OpenAPI specification, MCP tools and on-site developer documentation.
* Added usage guidance to llms.txt, improved Markdown negotiation and preserved HTTP 404 status for missing Markdown pages.
* Improved social image fallbacks and structured descriptions using existing site settings.

= 5.4.2 =
* Import assigned Yoast primary topics for custom content. Preview changes in WP-CLI and use the topic in breadcrumbs and structured data.
* Keep homepage category filters from hiding eligible posts in XML sitemaps. Preserve explicit exclusions, password protection and noindex rules.
* Use saved archive descriptions and author templates. Add page numbers and fallback descriptions for archives without custom copy.

= 5.4.1 =
* Speed up XML and HTML sitemaps on sites with large post collections. Keep image and news content separate from media feeds and escape XML captions.
* Find migration candidates even when a site filters categories on the front end. Use --published-only with WP-CLI to leave drafts and private content untouched.

= 5.4.0 =
* Review missing incoming links, preview and undo paragraph edits, scan public URLs in batches and follow broken backlink destinations.
* Compare daily web and Google AI performance, inspect competing pages and lost clicks, review up to 100 watched URLs and check IndexNow delivery.
* Group paid rank checks with explicit limits. Review AI access, referral counts, citation samples, conversions and field performance with optional connections.
* Restore previous SEO fields, review WooCommerce offers, publish branch locations and edit more fields in supported builders.
* Import supported SureRank values or only selected fields such as assigned Yoast primary categories. Preserve translated canonicals and indexing preferences by default.
* Fix stale reports, inconsistent orphan scores and false missing metadata warnings. Avoid duplicate Jetpack social tags on covered pages.

= 5.3.1 =
* Compare query gains and losses for the site or a single page. See click and impression changes for queries returned in each period.
* Download page changes, query changes, or top queries as CSV from a saved Search Console report. Exports retain the report filters and mark missing samples with blank cells.
* Preview and import supported All in One SEO Pro taxonomy metadata and saved title and description templates from Lite or Pro. The preview flags incompatible values and visibility settings that need review.

= 5.3.0 =
* Compare 28- and 90-day Search Console reports, sort page gains and losses, and review queries for an individual page. Check submitted sitemaps and schedule URL Inspection for priority pages.
* Preview migrations from seven SEO plugins and preserve existing values. Import compatible Redirection JSON and vendor CSV rules with a report of skipped entries.
* Follow recommended dashboard actions directly to the SEO editor. Edit search titles and descriptions in Elementor and use approved custom fields in metadata formats.
* Added optional, explicitly confirmed DataForSEO rank checks through WP-CLI and REST.
* Improved Search Console authorization and restored robots meta output on WordPress 5.4 through 5.6. Pages marked `nosnippet` are omitted from generated Markdown and AI discovery listings.

= 5.2.0 =
* Added optional crawl cleanup, shorter taxonomy archive URLs with collision checks, and controls for external link attributes.
* Expanded paginated XML and HTML sitemaps with canonical URLs, image galleries, and translated post and term links. Visibility controls apply to protected content and WooCommerce products.
* Added automatic redirect and Gone rules for changed or removed post and term URLs. Existing manually configured redirects take precedence.
* Extended WooCommerce structured data for product variants, prices, identifiers, and shipping. Improved breadcrumbs, social previews, and archive metadata.
* Added Media Library alt-text editing, bulk description filling, and optional inclusive-language suggestions.
* Fixed WordPress AI connector detection for text, structured output, and image descriptions. Saved-key requests respect site AI restrictions.


= 5.1.0 =
* **UI/UX Overhaul (WordPress 7.x Native):** Added Easy & Advanced modes, unified topbar + 5-item primary navigation, 60-second Setup Wizard with inline 1-click SEO import, logo/person picker & live SERP preview, WordPress 7.x Command Palette (`Cmd/Ctrl + K`), WP Admin sidebar shortcuts, and WCAG 2.1 AA keyboard/label accessibility across all screens (0px overflow down to 390px mobile).
* **Unified Gutenberg `PluginSidebar` & 20-Check Live Analyzer:** Consolidated 5 separate inspector panels into 1 top-toolbar `PluginSidebar` with live color-coded score pill, 5 tabs (General, Readability, Social, Schema, Advanced), shared 20-check client/server analyzer (pixel-width SERP meters, site-wide duplicate focus keyword check, passive voice, transition words), 1-click AI generation, non-destructive Gutenberg block rewrite preview, FAQ & Breadcrumbs Block API v3 (`block.json`), and fixed Gutenberg Sidebar ↔ Metabox save desync & FAQ/primary-category overwrites.
* **Dual-Surface AI Agent Readiness (GEO / AEO):** Added cache-safe per-post Markdown twins (`/*.md`, `/index.md`) with zero-dependency HTML-to-Markdown + YAML frontmatter + `x-markdown-tokens` + `X-Robots-Tag: noindex` + canonical `Link:` headers, RFC 8288 HTTP `Link:` discovery headers, `Content-Signal` (`search`, `ai-input`, `ai-train`) & expanded AI crawler controls in `robots.txt`, `/.well-known/mcp/server-card.json`, opt-in `Accept: text/markdown` with strict cache-bypass headers, and hardened `/llms.txt` & `/llms-full.txt` with transient caching and paywall/WooCommerce/noindex protections.
* **WordPress 7.0+ AI Connectors Across All AI Features:** Routed structured content creation, outlines, FAQs, briefs, image alt text, vision, and internal linking through `AISEO_WP_AI` with direct links to `Settings → Connectors`.
* **Inline Bulk SEO Spreadsheet & 4-Tab Monitoring Workbench:** Added paginated inline Bulk SEO Editor with live character meters and batch save, fixed JSON/CSV export and Legacy Praison import, added JSON backup restore, and built an interactive 4-tab Monitoring Workbench (Google Search Console Queries/Pages, 404 Monitor, Backlinks with disavow export, and Competitor Analyzer).
* **Performance & Database Optimization:** Cut front-end singular post SQL queries from 20–35 down to `<= 1` (0 B front-end CSS/JS), eliminated 400+ Dashboard N+1 queries and synchronous `LONGTEXT LIKE` orphan scans, added composite redirect indexes & 0-query fast path, removed 5 dead/write-only activation tables and 2 orphaned cron jobs, and trimmed admin CSS by ~45%.
* **Security & Reliability Hardening:** Eliminated DOM XSS sinks and native browser dialogs across all JS files, added `wp_safe_remote_get()` + SSRF & `LIBXML_NONET` validation on Backlink/Competitor fetchers, enforced `realpath()` uploads containment in Vision helper, blocked Contributor `publish`/`future`/`private` post creation bypass, hardened CSV formula injection across all exporters, fixed draft-to-publish `/` redirect guard, added non-public CPT REST checks, and completed multisite/cron/role-cap cleanup in `uninstall.php`.

= 5.0.14 =
* Tested and verified compatibility with WordPress 7.2
* Align main bootstrap filename (`seo-wordpress.php`) and all i18n text domains to `seo-wordpress`
* Hardening: whitelist `orderby` and `order` parameters in 404 monitor and redirect queries
* Refresh WordPress.org storefront banner and screenshot assets and standardize automated CI/CD release and documentation workflows

= 5.0.13 =
* Use the WordPress 7.0 AI Client and Connectors for title and description generation when available
* Register with the official WordPress AI plugin so generated meta descriptions save into this plugin
* MCP: generate-post-seo ability, plus sitemap and llms.txt resources
* Abilities now include output schemas and MCP Adapter 0.7 public flags

= 5.0.12 =
* Gutenberg SEO sidebar, FAQ and breadcrumbs blocks, extra keywords, and readability checks
* News, video, and image sitemaps; llms.txt; IndexNow; HTML sitemap; optional out-of-stock product noindex
* Google Search Console OAuth, setup wizard, role manager, admin bar, and settings navigation
* Import from SEOPress; WordPress 6.9 abilities for site and post SEO
* Fix: importer noindex keys; admin screens enqueue scripts instead of inline tags

= 5.0.11 =
* Security: Check edit_post for each post in the bulk image alt handler, so a Contributor cannot rewrite images on posts they do not own
* Security: Require the post type's create_posts capability before creating a draft from generated content

= 5.0.10 =
* Security: Require a per-post edit_post capability check before bulk, import, export, and AJAX SEO metadata changes, so a Contributor cannot modify posts they do not own

= 5.0.9 =
* Remove the global browser-console AJAX interceptor that logged every AISEO request's payload and nonce to devtools
* Remove remaining leftover debug console.log statements from the admin screens, metabox, and image SEO scripts

= 5.0.8 =
* Security: Remove nonce verification bypass in the AI title and description AJAX handlers; both now enforce check_ajax_referer() and an edit_posts capability check
* Security: Remove the debug AJAX request logger that wrote nonces, user IDs, and full POST payloads to the error log
* Security: Require the edit_posts capability on the nonce refresh endpoint
* Fix: Stop writing debug messages to the error log on every front-end request and WP-CLI command
* Fix: Give the post editor metabox its own AJAX actions so its handlers are no longer shadowed by the admin screen handlers; the metabox Focus Keyword and Analyze Content buttons work again
* Remove leftover debug logging from the admin screens and browser console

= 5.0.7 =
* Security: Require authentication and capability checks on all aiseo/v1 REST API routes
* Security: Prevent unauthenticated access to settings, redirects, analytics, and post modification endpoints
* Fix: Add per-post and per-term permission checks for object-specific REST routes

= 5.0.1 =
* Fix: Limit to 5 tags as required by WordPress.org

= 5.0.0 =
* Complete rewrite with modern architecture
* Added REST API with 60+ endpoints
* Added WP-CLI support with 70+ commands
* Added Homepage SEO settings (title, description, keywords)
* Added Taxonomy SEO (categories, tags, custom taxonomies)
* Added Webmaster Verification (Google, Bing, Yandex, Pinterest, Baidu)
* Added Google Analytics integration (GA4 support)
* Added Title Templates with placeholders
* Added Global Robots Settings (noindex/nofollow)
* Added Visual Breadcrumbs with shortcode and schema markup
* Added Legacy Sitemap URLs support (sitemap_index.xml, post-sitemap.xml)
* Added RSS Feed Customization
* Added Import from legacy Praison SEO plugin
* Improved AI-powered content generation
* Enhanced schema markup support
* Better performance with caching system

= 4.0.18 =
* Previous version (legacy Praison SEO)

= 1.0.0 =
* Initial release
* AI-powered meta title and description generation
* Content analysis engine with 11 SEO metrics
* Schema markup generator (Article, BlogPosting, WebPage, FAQ, HowTo)
* Meta tags management and injection
* Social media optimization (Open Graph, Twitter Cards)
* XML sitemap generator with smart caching
* Image SEO and alt text generation
* Advanced SEO analysis (40+ factors)
* Bulk editing interface
* Import/Export functionality (Yoast, Rank Math, AIOSEO)
* Multilingual SEO support (WPML, Polylang, TranslatePress)
* Custom post type support
* Internal linking suggestions
* Content suggestions and topic ideas
* 404 monitor and redirection manager
* Permalink optimization
* Enhanced readability analysis
* AI-powered FAQ generator
* Content outline generator
* Smart content rewriter
* Meta description variations
* Unified reporting system
* Automated testing system
* 60+ REST API endpoints
* 70+ WP-CLI commands
* Comprehensive caching system
* Structured logging and monitoring
* Performance optimizations

== Upgrade Notice ==

= 5.6.0 =
Back up the site and its encryption key. Existing keys remain readable. After saving new credentials, reverting to older releases may require re-entering them. Use an authorized --user for WP-CLI post exports.

= 5.2.0 =
Adds sitemap, redirect, product schema, and AI improvements. Existing redirect rules are upgraded automatically. Short taxonomy URLs and crawl cleanup are optional.

= 5.1.0 =
Major feature, performance, and security release: unified WordPress 7.x UI & Gutenberg PluginSidebar, 20-check real-time analyzer, Dual-Surface AI Agent Readiness (Markdown twins, Link headers, Content-Signal), inline Bulk SEO Spreadsheet, 4-tab Monitoring Workbench, <= 1 front-end SQL query, and full security hardening. Seamless upgrade from 5.0.x with automatic settings migration.

= 5.0.11 =
Important security update. The bulk image alt tool now checks that you can edit each post before changing it. Please update immediately.

= 5.0.10 =
Important security update. Bulk, import, export, and AJAX SEO changes now require permission to edit each post. Please update immediately.

= 5.0.9 =
Removes leftover debug logging that exposed AJAX payloads and nonces in the browser console on wp-admin pages.

= 5.0.8 =
Important security update. Removes a nonce verification bypass in the AI generation AJAX handlers and stops debug data being written to the error log. Please update immediately.

= 5.0.7 =
Important security update. Please update immediately.

= 5.0.0 =
Major update! Complete rewrite with modern architecture, REST API, WP-CLI support, and many new features.

== External Services ==

This plugin can optionally connect to external services only when you enable or trigger those features. Core SEO features (meta tags, schema markup, XML sitemaps, redirects, 404 monitor, bulk editor, `/llms.txt`, and Markdown twins) run 100% locally on your WordPress site with zero external requests.

= OpenAI API (optional) =

If you configure an OpenAI API key and trigger an AI generation feature (meta titles, descriptions, keywords, outlines, FAQs, content briefs, rewrites, image alt text, or AI suggestions), the plugin sends the relevant post or image content to the OpenAI API. No data is sent unless you explicitly trigger an AI action, and no data is sent to any service operated by the plugin author.

* Terms of use: https://openai.com/policies/row-terms-of-use/
* Privacy policy: https://openai.com/policies/row-privacy-policy/

= WordPress AI Client and Connectors (optional) =

On WordPress 7.0 or later, AI generation features automatically use the core WordPress AI Client when a connector is configured under **Settings → Connectors** (OpenAI, Google Gemini, Anthropic Claude, or another installed connector) instead of requiring a direct OpenAI key. No data is sent until you trigger an AI feature.

* WordPress privacy policy: https://wordpress.org/about/privacy/
* Provider terms depend on the connector you enable under Settings → Connectors.

= Google Analytics (optional) =

If you enable Google Analytics and enter your own GA4 Measurement ID, the plugin loads Google Tag (`https://www.googletagmanager.com/gtag/js`) on your site's front end. If you enter a legacy Universal Analytics (`UA-`) ID, the plugin loads Google Analytics (`https://www.google-analytics.com/analytics.js`). Disabled by default.

* Terms of service: https://policies.google.com/terms
* Privacy policy: https://policies.google.com/privacy

= Competitor and Backlink Analysis (optional) =

Competitor analysis and backlink monitoring fetch only the public HTTP/HTTPS URLs that an administrator explicitly adds in the Monitoring screen.

= IndexNow (optional) =

When IndexNow is enabled, publishing or updating a public post sends its URL to `api.indexnow.org` so participating search engines (Bing, Yandex, Seznam, Naver) can recrawl it immediately. Only the URL is sent; no post content is transmitted.

* Service information: https://www.indexnow.org/

= Google Search Console (optional) =

When you connect Search Console with your own Google Cloud OAuth client, WordPress exchanges credentials and tokens with Google. The site report sends the property and date range to request read-only performance data. A detailed report also sends any page, device, or country filters you select and requests the property's submitted sitemaps. Manual URL Inspection sends the published permalink you enter. If you add a page to the optional recurring checks, WordPress Cron sends its current published permalink and the property to the same read-only inspection API. WordPress stores connection tokens, the selected page IDs, and cached results locally.

* Terms of service: https://policies.google.com/terms
* Privacy policy: https://policies.google.com/privacy

= DataForSEO keyword ranks (optional) =

When an administrator configures DataForSEO and approves a paid lookup in Monitoring, WP-CLI or REST, or authorizes four or eight weekly checks in Monitoring, the plugin sends the keyword, country, language and device to the DataForSEO Google Organic SERP API. Your DataForSEO account is billed for each lookup. Credentials are encrypted, and matching rank history is stored in WordPress. Disconnect in AISEO → Settings → Connections to remove the saved credentials.

* Service information: https://docs.dataforseo.com/v3/serp/google/organic/live/regular/
* Privacy policy: https://dataforseo.com/privacy-policy

= AI visibility, search briefs and access checks (optional) =

A requested content brief sends the selected query, URL, excerpt and supplied evidence to the configured AI provider. A brand sample sends the question and chosen context to the provider. Provider charges may apply. An optional download of OpenAI crawler IP lists contacts OpenAI to retrieve public network ranges. The matching runs locally. Referral and crawler counts are optional and can miss cached visits. Bing observations are entered manually.

* OpenAI crawler information: https://developers.openai.com/api/docs/bots
* OpenAI privacy policy: https://openai.com/policies/privacy-policy/
* Bing Webmaster Tools: https://www.bing.com/webmasters/
* Microsoft privacy policy: https://privacy.microsoft.com/privacystatement

= Google Analytics reporting and Chrome UX Report (optional) =

On request, WordPress sends a GA4 property, dates, report options and a temporary access token to Google Analytics, or a URL and API key to Chrome UX Report. The reporting tools do not save these credentials. Saved reports can be removed in AI visibility & results. The public rich result test link opens Google's test with the selected URL.

* Google Analytics Data API: https://developers.google.com/analytics/devguides/reporting/data/v1
* Chrome UX Report: https://developer.chrome.com/docs/crux/api
* Terms of service: https://policies.google.com/terms
* Privacy policy: https://policies.google.com/privacy

== Privacy Policy ==

This plugin does not collect, track, or store any personal data on the plugin author's servers. All SEO metadata, analytics caches, and settings remain on your WordPress installation. Your optional OpenAI API key is encrypted at rest using AES-256-GCM (with read-only legacy AES-256-CBC fallback).

== Support ==

For documentation, guides, and support:

* Documentation: https://seo.praison.ai/
* GitHub: https://github.com/MervinPraison/seo-wordpress
* Issues: https://github.com/MervinPraison/seo-wordpress/issues
* Website: https://mer.vin
