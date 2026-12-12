=== Praison AI SEO ===
Contributors: MervinPraison
Tags: seo, ai, schema, sitemap, redirects
Requires at least: 5.4
Tested up to: 7.2
Stable tag: 5.2.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Write search titles and descriptions, create XML sitemaps, fix broken links, and add structured data in WordPress. AI writing tools are optional.

== Description ==

When someone finds a page in search, its title and description help them decide whether to visit. Praison AI SEO lets you write both in WordPress, preview them while you edit, and check which published pages still need attention. You can set up your site, edit metadata, and publish a sitemap without an AI account.

= Start with one page =

1. Open **AISEO → Setup wizard**. Choose **Easy** mode, enter your site identity, and write a title and description for your homepage.
2. Edit a post that answers a question your readers ask. Open the SEO panel, write a title that names the topic, and use the description to tell readers what they will learn. Check the desktop and mobile previews, then update the post.
3. Open `/sitemap_index.xml` on your site. Follow the posts sitemap and look for the post you just updated. You can submit the index URL to your site's Google Search Console property.

= Work through an existing site =

* **Find gaps in older posts.** In **Posts → All Posts**, select posts and choose **Fill empty SEO descriptions from page text**. Review the results for clarity. Existing descriptions are preserved.
* **Describe images where you manage them.** Open **Media → Library**, switch to list view, and choose **Missing alt text**. On a phone, expand the image row with **Show more details**. Enter a description and click **Save alt text**. Describe what the image contributes in context. A purely decorative image can have empty alt text.
* **Repair broken links.** Review the 404 monitor for addresses people still visit. If a page has moved, add a redirect to its replacement.
* **Measure search traffic.** Connect your Google Search Console property to see queries, impressions, clicks, and average position. Use these reports to identify pages worth revisiting.

= Other tools you can enable =

* Preview social cards, add canonical URLs, set robots directives, and edit titles and descriptions across several pages in the bulk editor.
* Publish XML, image, video, and news sitemaps. Add breadcrumbs and structured data for articles, organizations, and WooCommerce products.
* Under **AISEO → Settings → Search Appearance**, choose individual crawl cleanup options, such as removing WordPress shortlink tags and headers.
* Publish an `/llms.txt` index and Markdown versions of eligible public posts. Configure AI crawler preferences and IndexNow notifications separately.
* Connect an AI provider for draft titles, descriptions, outlines, and image descriptions. You can review its suggestions before using them.
* Automate supported tasks with WP-CLI or the WordPress REST API. [Read the documentation](https://seo.praison.ai/).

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

The importer supports Yoast SEO, Rank Math, All in One SEO, and SEOPress. Back up your site first. Use the importer in the setup wizard or bulk operations, then compare titles, descriptions, canonicals, and indexing settings on a few important pages before you deactivate the old plugin.

= Can I use the plugin with the Classic Editor or WooCommerce? =

The block editor has an SEO sidebar, and the Classic Editor has an SEO metabox. WooCommerce stores can add product structured data and configure visibility for out-of-stock products.

= Which features send data outside WordPress? =

Optional integrations include AI providers, Google Search Console, Google Analytics, IndexNow, and checks on competitor or backlink URLs. See the External Services section for what each feature sends and when.

= Where can I get help? =

See the [documentation](https://seo.praison.ai/), ask in the [WordPress.org support forum](https://wordpress.org/support/plugin/seo-wordpress/), or [report an issue on GitHub](https://github.com/MervinPraison/seo-wordpress/issues).

== Screenshots ==

1. Dashboard showing the site setup score and switches for individual SEO features.
2. Block editor with the SEO sidebar open alongside an article.
3. Editor metabox showing the page score and suggestions while editing.
4. Content Analysis results with individual scores for the selected page.
5. General settings for AI connections and title formatting.
6. Image SEO dashboard listing images that need an alt-text review.
7. Redirect Manager form for sending an old URL to its replacement.
8. Bulk editor for reviewing and updating metadata across multiple posts.
9. Media Library list view with a saved image description and an alt-text field ready to save.
10. Search Appearance settings with shortlink removal enabled and the other crawl cleanup options visible.

== Changelog ==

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

If you enable Google Analytics and enter your own GA4 Measurement ID, the plugin loads Google Tag (`gtag.js`) on your site's front end. Disabled by default.

* Terms of service: https://policies.google.com/terms
* Privacy policy: https://policies.google.com/privacy

= Competitor and Backlink Analysis (optional) =

Competitor analysis and backlink monitoring fetch only the public HTTP/HTTPS URLs that an administrator explicitly adds in the Monitoring screen.

= IndexNow (optional) =

When IndexNow is enabled, publishing or updating a public post sends its URL to `api.indexnow.org` so participating search engines (Bing, Yandex, Seznam, Naver) can recrawl it immediately. Only the URL is sent; no post content is transmitted.

* Service information: https://www.indexnow.org/

= Google Search Console (optional) =

If you connect Search Console with your own Google Cloud OAuth client, the plugin requests read-only Search Analytics (clicks, impressions, CTR, position, top queries, and top pages) from Google. Tokens are stored on your WordPress site; nothing is sent until you connect and refresh.

* Terms of service: https://policies.google.com/terms
* Privacy policy: https://policies.google.com/privacy

== Privacy Policy ==

This plugin does not collect, track, or store any personal data on the plugin author's servers. All SEO metadata, analytics caches, and settings remain on your WordPress installation. Your optional OpenAI API key is encrypted at rest using AES-256-CBC encryption.

== Support ==

For documentation, guides, and support:

* Documentation: https://seo.praison.ai/
* GitHub: https://github.com/MervinPraison/seo-wordpress
* Issues: https://github.com/MervinPraison/seo-wordpress/issues
* Website: https://mer.vin
