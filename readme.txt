=== Praison AI SEO ===
Contributors: MervinPraison
Tags: seo, ai, schema, sitemap, redirects
Requires at least: 5.4
Tested up to: 7.2
Stable tag: 5.2.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

All-in-one free AI SEO plugin: real-time 20-check analysis, XML sitemaps, schema, redirects, llms.txt, Markdown twins & WP 7.0 AI Connectors.

== Description ==

**Rank higher in Google, Bing, and AI search engines (ChatGPT, Claude, Perplexity) — without bloated dashboards, upsell nags, or paywalled pro tiers.**

**Praison AI SEO** is a fast, modern, 100% free WordPress SEO & GEO (Generative Engine Optimization) plugin built natively for WordPress 7.x and compatible all the way back to WordPress 5.4. Whether you run a personal blog, WooCommerce store, agency portfolio, or high-traffic publication, every essential and advanced SEO tool is unlocked out of the box — with **0 bytes of front-end CSS/JS** and a **single batched front-end database query**.

Switch from Yoast SEO, Rank Math, All in One SEO, or SEOPress in 60 seconds with our built-in Setup Wizard and one-click importer.

= Why Choose Praison AI SEO? =

* **100% Free — Zero Paywalls, Zero Upsell Nags:** Get XML/News/Video/Image sitemaps, 301/410 Redirect Manager, 404 Monitor, Inline Bulk SEO Spreadsheet, Google Search Console analytics, Local/FAQ/HowTo/Event/Job Schema, Image Alt Text AI, `/llms.txt`, `/llms-full.txt`, and Markdown twins for AI agents — features other SEO plugins lock behind $99–$299/year subscriptions.
* **Ultra-Fast by Architecture:** **0 bytes** of front-end CSS or JavaScript, **<= 1 front-end SQL query**, ~2 KB autoloaded options, and zero orphaned background cron jobs.
* **Zero Decision Paralysis (Easy & Advanced Modes):** Start clean with **Easy Mode** and a **60-second Setup Wizard** with live Google SERP preview. Flip to **Advanced Mode** anytime for full technical SEO, robots directives, and AI agent discovery controls.
* **Native WordPress 7.0+ AI Connectors (BYO Provider):** Works seamlessly with WordPress 7.0+ **Settings → Connectors** (OpenAI, Google Gemini, Anthropic Claude, and any installed AI connector) — or connect your own encrypted OpenAI API key on WordPress 5.4–6.x. All core SEO features work completely without an API key.
* **Built for Both Classic Search & AI Search (GEO / AEO):** Ready for today's Google rankings AND tomorrow's AI assistants with `/llms.txt`, `/llms-full.txt`, per-post `.md` Markdown twins, RFC 8288 `Link:` discovery headers, `Content-Signal` in `robots.txt`, and WordPress 6.9+/7.0 **Abilities API / MCP** integration.

= Real-Time Post Editor & Unified Gutenberg SEO Sidebar =

Optimize every post, page, custom post type, category, and tag while you write — no page reloads required:

* **Unified Gutenberg Sidebar with Live Score Pill:** One clean top-toolbar sidebar (General, Readability, Social, Schema, Advanced) instead of cluttered inspector panels.
* **20 Real-Time SEO & Readability Checks:** Live character & pixel-width title/description meters, focus keyword placement (title, meta description, URL slug, intro, H2/H3 headings, image alt text, density, site-wide duplicate keyword check), secondary keywords, internal/external links, word count & reading time, Flesch Reading Ease, passive voice %, transition words %, paragraph/sentence length, and subheading distribution.
* **Live Desktop & Mobile Google Snippet Preview:** Preview your search result in real time with dynamic title template variables (`%title%`, `%sep%`, `%sitename%`, `%category%`).
* **Live Facebook & X (Twitter) Social Card Preview:** Customize Open Graph and Twitter Card titles, descriptions, and images (`summary` & `summary_large_image`).
* **One-Click AI Optimization in the Editor:** Generate SEO titles, meta descriptions, focus keywords, or rewrite individual Gutenberg blocks with a non-destructive side-by-side preview diff.
* **Posts List SEO Column, Filter & Quick/Bulk Edit:** Filter posts by SEO score, missing keyword, missing description, `noindex`, or cornerstone status; edit titles and descriptions directly from Quick Edit or Bulk Edit.

= AI Content & On-Page Productivity Tools =

* **AI Meta Titles, Descriptions & Keywords:** Generate high-CTR titles (50–60 chars) and meta descriptions (120–160 chars) tailored to your content.
* **AI Image SEO & Bulk Alt Text:** Detect every image missing alt text across your Media Library and generate descriptive, accessible alt text in one click.
* **Smart Content Rewriter:** Improve, simplify, expand, shorten, fix grammar, sharpen clarity, or shift tone while preserving inline formatting.
* **AI Post Creator, Outlines, FAQs & Content Briefs:** Turn topics into structured Gutenberg blocks (headings, lists, FAQ schema blocks) and meta tags.
* **Internal Linking & Orphan Post Detection:** Discover related internal links with 1-click Copy/Insert in Gutenberg and surface orphan posts automatically.

= AI Agent Readiness (GEO / AEO) & MCP Integration =

Make your WordPress site effortlessly readable by AI coding agents, research assistants, and answer engines without risking page-cache poisoning or SEO cloaking:

* **`/llms.txt` & `/llms-full.txt`:** Clean, cached Markdown site indexes that automatically exclude drafts, password-protected posts, `noindex` pages, WooCommerce cart/checkout/account pages, and paywalled content — emitting `X-Robots-Tag: noindex` and `x-markdown-tokens`.
* **Per-Post Markdown Twins (`/*.md` & `/index.md`):** Zero-dependency HTML-to-Markdown conversion with YAML frontmatter, `X-Robots-Tag: noindex`, and `Link: <canonical>; rel="canonical"` — completely cache-safe across WP Rocket, LiteSpeed, WP Engine, Kinsta, and Cloudflare.
* **RFC 8288 HTTP `Link:` Discovery Headers:** Lightweight discovery headers advertising your enabled `/llms.txt`, `.md` mirrors, and MCP endpoints.
* **`Content-Signal` & AI Crawler Controls in `robots.txt`:** Fine-grained `search`, `ai-input`, and `ai-train` preferences plus per-bot controls for GPTBot, OAI-SearchBot, ClaudeBot, Claude-SearchBot, PerplexityBot, Google-Extended, CCBot, and more.
* **WordPress 6.9+/7.0 Abilities API & MCP Server Card:** Exposes 8 native SEO abilities to the official WordPress `mcp-adapter` plus optional `/.well-known/mcp/server-card.json` discovery.
* **Opt-In Same-URL `Accept: text/markdown` Negotiation:** Available in Advanced Mode with `Vary: Accept` and strict cache-bypass headers for uncached origins.

= Complete Technical SEO & Schema Markup =

* **Automatic JSON-LD Schema Markup:** Article, BlogPosting, WebPage, Organization/Person, BreadcrumbList, Product, Event, JobPosting, HowTo, and FAQ schema — with live JSON-LD preview and one-click Google Rich Results Test link.
* **Gutenberg FAQ & Breadcrumbs Blocks (Block API v3):** Native iframe-ready blocks with automatic structured data output.
* **XML, Image, Video, News & HTML Sitemaps:** Fast, cached sitemaps (`sitemap_index.xml`, `wp-sitemap.xml`) with per-post-type and per-post exclusion controls.
* **301 / 302 / 307 / 308 / 410 Redirect Manager & 404 Monitor:** Indexed redirect matching, regex support, automatic slug-change redirects, CSV import/export, and one-click 404-to-301 resolution.
* **IndexNow Instant Indexing:** Automatically notify Bing, Yandex, and participating search engines the moment you publish or update content.
* **Full Robots & Canonical Control:** Custom canonical URLs, `noindex`/`nofollow`, `max-snippet`, `max-image-preview`, `max-video-preview`, RSS feed customization, WooCommerce out-of-stock `noindex`, and Primary Category selection.
* **Taxonomy & Homepage SEO:** Live SERP previews, length meters, and Open Graph overrides for Categories, Tags, custom taxonomies, and your homepage/blog archive.

= Bulk SEO Editor, Monitoring & Analytics =

* **Inline Spreadsheet Bulk SEO Editor:** Search, filter by post type/status/missing metadata, edit SEO titles, descriptions, and focus keywords inline with live character meters, or run batch AI fills and save all modified rows in one click.
* **One-Click SEO Migration & Backup:** Import titles, descriptions, keywords, canonicals, social tags, and robots settings from **Yoast SEO**, **Rank Math**, **All in One SEO (AIOSEO)**, **SEOPress**, and legacy Praison SEO — plus full JSON/CSV export and JSON restore.
* **4-Tab Monitoring Workbench:** Built-in **Google Search Console** (clicks, impressions, CTR, average position, top queries & top pages), **404 Monitor**, **Backlink Monitor** (with disavow export), and **Competitor Analyzer** (side-by-side on-page SEO diff).
* **Webmaster Verification & GA4:** One-field verification for Google, Bing, Yandex, Pinterest, and Baidu, plus optional Google Analytics 4 with IP anonymization and admin exclusion.
* **Role-Based Access Control:** Delegate SEO settings or redirect management safely to Editors and SEO Managers.

= Built for Developers, Agencies & Multilingual Sites =

* **60+ REST API Endpoints (`aiseo/v1`):** Full headless WordPress and automation support with strict capability checks.
* **70+ WP-CLI Commands:** Script bulk meta generation, audits, sitemaps, redirects, imports, and exports from the terminal.
* **Multilingual Ready:** Compatible with WPML, Polylang, and TranslatePress.
* **WordPress 7.x Command Palette (`Cmd/Ctrl + K`):** Jump directly to any AISEO screen from anywhere in WordPress.
* **Clean Security & Uninstall:** AES-256-CBC API key encryption, SSRF/XSS/CSV-injection hardening, and clean single-site and multisite uninstall.

== Installation ==

= Automatic Installation =

1. Log in to your WordPress admin dashboard.
2. Go to **Plugins → Add New**.
3. Search for **Praison AI SEO** (or **AISEO**).
4. Click **Install Now**, then click **Activate**.

= Quick 60-Second Setup =

1. Follow the automatic **Setup Wizard** (or open **AISEO → Setup wizard** anytime).
2. If another SEO plugin is detected (Yoast SEO, Rank Math, AIOSEO, or SEOPress), click **Import** right inside Step 1 to migrate your existing SEO data safely.
3. Choose your site identity (Organization or Person), toggle core features, and preview your homepage Google snippet.
4. *(Optional)* To enable AI generation: on **WordPress 7.0+**, configure any provider under **Settings → Connectors** (OpenAI, Google Gemini, Anthropic Claude); on earlier WordPress versions, add your OpenAI API key under **AISEO → Settings**.

= Manual Installation =

1. Download the plugin ZIP file from WordPress.org.
2. In your WordPress admin, go to **Plugins → Add New → Upload Plugin**.
3. Upload the ZIP file, click **Install Now**, and **Activate**.

== Frequently Asked Questions ==

= Is Praison AI SEO really 100% free? =

Yes. Every feature in Praison AI SEO — including XML/News/Video/Image sitemaps, Redirect Manager, 404 Monitor, Inline Bulk SEO Spreadsheet, Google Search Console reports, Image SEO alt text, `/llms.txt`, `/llms-full.txt`, Markdown twins, Schema Markup, REST API, and WP-CLI — is 100% free with no pro paywall or locked tabs. If you choose to use optional AI generation features, you connect your own AI provider (via WordPress 7.0 Connectors or your own OpenAI API key) and pay only your provider's direct usage rate (typically fractions of a cent per post).

= Can I migrate from Yoast SEO, Rank Math, All in One SEO, or SEOPress without losing rankings? =

Yes! Praison AI SEO includes a built-in one-click importer (inside both the Setup Wizard and **AISEO → Bulk Operations**) that automatically detects your existing plugin, shows how many posts have SEO data, and migrates your meta titles, meta descriptions, focus keywords, canonical URLs, social metadata, and `noindex`/`nofollow` settings across all public post types (posts, pages, and custom post types). You can also export full JSON or CSV backups anytime.

= Do I need an OpenAI API key to use this plugin? =

No. All non-AI SEO features — real-time 20-check content analysis, Google SERP & social previews, XML sitemaps, JSON-LD schema markup, 301/410 redirects, 404 monitor, bulk spreadsheet editing, Google Search Console, IndexNow, `/llms.txt`, and Markdown twins — work 100% without any API key. On **WordPress 7.0+**, AI features work natively with **Settings → Connectors** (OpenAI, Google Gemini, Anthropic Claude, and more). On WordPress 5.4–6.x, you can optionally add an OpenAI API key under **AISEO → Settings**.

= Will Praison AI SEO slow down my WordPress website? =

No. Praison AI SEO loads **0 bytes of front-end CSS or JavaScript** on visitor pages, runs at most **1 batched front-end SQL query** (with 0 redirect queries when no redirects are configured), keeps autoloaded options under ~2.1 KB, caches sitemaps and `/llms.txt` documents, and lazy-loads admin/AI/REST classes only when needed.

= How does Praison AI SEO optimize my site for AI search engines like ChatGPT, Claude, and Perplexity (GEO / AEO)? =

Beyond clean semantic JSON-LD schema markup and IndexNow, Praison AI SEO publishes a clean, cached `/llms.txt` (and optional `/llms-full.txt`), lets you enable cache-safe per-post Markdown twins (`/*.md` with YAML frontmatter, `X-Robots-Tag: noindex`, and canonical `Link:` headers), emits RFC 8288 HTTP `Link:` discovery headers, configures `Content-Signal` (`search`, `ai-input`, `ai-train`) and AI crawler rules in `robots.txt`, and registers 8 native WordPress Abilities API / MCP tools.

= Does it work with Gutenberg, Classic Editor, WooCommerce, and custom post types? =

Yes! You get a unified Gutenberg `PluginSidebar` with a live top-bar SEO score badge, full Classic Editor metabox support, automatic WooCommerce product schema and cart/checkout/out-of-stock protections, Taxonomy SEO for categories/tags/custom taxonomies, and per-post-type controls for all custom post types.

= Does it work with page cache plugins like WP Rocket, LiteSpeed Cache, WP Engine, Kinsta, or Cloudflare? =

Yes. `/llms.txt`, `/llms-full.txt`, XML sitemaps, HTTP `Link:` headers, and per-post `.md` Markdown twins all use distinct URLs or client-agnostic headers and have **zero** risk of page-cache poisoning. Same-URL `Accept: text/markdown` negotiation is strictly opt-in (off by default) with `Vary: Accept`, `DONOTCACHEPAGE`, and `Cache-Control: private, no-store` safeguards.

= Is my site data sent to any third-party servers? =

No data is ever sent to the plugin author's servers. External requests only happen when you explicitly trigger an optional feature (such as clicking an AI generate button, enabling IndexNow, connecting your own Google Search Console OAuth app, enabling GA4, or analyzing a competitor/backlink URL you enter). Your API key is stored encrypted in your database using AES-256-CBC.

= Does it support WP-CLI, REST API, and multilingual plugins? =

Yes! Praison AI SEO includes **70+ WP-CLI commands**, **60+ REST API endpoints** under `aiseo/v1`, WordPress 6.9+/7.0 Abilities API / MCP support, and compatibility with **WPML**, **Polylang**, and **TranslatePress**.

= Where can I get documentation or report an issue? =

* Documentation: https://seo.praison.ai/
* GitHub Repository: https://github.com/MervinPraison/seo-wordpress
* Issue Tracker: https://github.com/MervinPraison/seo-wordpress/issues
* Website: https://praison.ai

== Screenshots ==

1. Praison AI SEO dashboard with Easy/Advanced mode, site setup score, 1-click module toggles (Schema, XML sitemaps, llms.txt, IndexNow, MCP abilities), and metadata overview
2. Unified Gutenberg SEO sidebar with live toolbar score badge, 20 real-time SEO & readability checks, 1-click AI generation, and desktop/mobile Google snippet preview
3. Post editor SEO metabox with 0-100 real-time score, AI generation buttons, and SEO, Readability, Social, Schema, and Advanced tabs
4. Content Analysis tool evaluating 20+ real-time SEO and readability factors including keyword density, passive voice, transition words, and link checks
5. Settings screen with WordPress 7.0 AI Connectors support, Title Format variable chips, AI Agent Discovery (Markdown twins & MCP), Search appearance, and Connections
6. Image SEO & Alt Text Optimization dashboard tracking missing alt text across your Media Library with one-click bulk AI generation
7. Technical SEO Redirects Manager supporting 301/302/307/308/410 redirects, regular expressions, CSV import/export, and WP-CLI commands
8. Inline Bulk SEO Editor & Import/Export with live character meters, one-click migration from Yoast SEO, Rank Math, All in One SEO, and SEOPress, plus JSON/CSV export and restore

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
