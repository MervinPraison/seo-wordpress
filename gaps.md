# Remaining gaps

Internal checklist for later verification. Do not invent search ranks, volumes, or competitor positions. This file is excluded from the WordPress.org zip.

## 5.4.0 implementation notes · 16 December 2026

The four reproducible failures below now have regression coverage. The existing dashboard, link index, editor history, importer, monitoring and schema modules implement the main workflows in the roadmap. Daily comparisons and the SureRank importer ship with this version. The December 15 assessment below describes the 5.3.1 baseline.

- The Google AI view uses Search Console metrics. Bing observations are entered manually. AI samples have a local count limit. Provider charges and quotas are controlled by the connected account.
- The scan reads public HTTP responses and saved content. It does not execute page JavaScript. Link insertion skips unsupported builder markup. The WooCommerce panel checks generated offers. A storefront comparison is still required.
- Migration imports known fields and flags unsupported variables. Review inherited visibility, third-party custom schema and conditional redirects separately. Use field history for individual post changes and a backup for a full migration rollback.
- Automated tests use API fixtures. Live verified Search Console, GA4, CrUX, paid DataForSEO, AI-provider, licensed Bricks and WPML checks remain separate. No claim of ranking improvement or competitor superiority follows from a passing test suite.

## SEO and AI search priorities · 15 December 2026

**Recommendation** — Fix inaccurate advice and unsafe translation defaults first. Then give each site owner a short list of pages worth improving, the evidence behind each suggestion, a preview and undo, and a way to see what changed afterwards. Put this on the existing dashboard. Keep indexing and link checks useful without Google, paid data or an AI account.

Three independent reviews covered technical SEO, content workflows and AI visibility. This section supersedes the older planning notes below. The baseline is the [WordPress.org 5.3.1 package](https://downloads.wordpress.org/plugin/seo-wordpress.5.3.1.zip) and [matching source revision](https://github.com/MervinPraison/seo-wordpress/tree/2e064f8959a86aafe9ca92720d118bb422dc827f). The comparison uses vendor documentation, including paid tiers. It does not establish a market ranking or prove that a feature increases traffic.

### Existing features to extend

- **Discovery and indexing** — XML, image, video, news and HTML sitemaps, canonicals, robots settings, hreflang, IndexNow, redirects, 404s, structured data, WooCommerce variants and archive controls.
- **Editing** — Setup wizard, content audit, live previews, content analysis, cornerstone flags, duplicate focus keywords, outbound link suggestions, orphan checks, AI briefs, drafts, block rewrites, FAQ generation, metadata variations and bulk editing.
- **Measurement** — Search Console comparisons over 28 or 90 days, country and device filters, page and query drill-down, CSV, sitemap reporting, URL inspection watchlist, GA tracking code, on-demand paid rank checks, saved backlinks and competitor page comparisons.
- **AI access** — AI crawler preferences, discovery files, Markdown and MCP support. These are different from measuring where a site appears in answers.
- **Work in progress** — Daily Search Console trend comparisons and SureRank import are present in the local candidate only. The released importer covers seven SEO plugins. Reuse these changes and check the release status before starting any work.

### Fix first · four failures reproduced in 5.3.1

I installed the public ZIP on an isolated WordPress 7.2 site with PHP 8.5.1. I repeated the checks with fresh content, including two pages of the same type. The checks called the plugin's PHP methods and inspected unauthenticated page HTML. No external search, paid provider or translation service was required. Paths below refer to the released source.

| Observed result | What to change | Regression test required |
| --- | --- | --- |
| **1. Translation sync can exclude a translated page.** With overwrite disabled, a saved target noindex value of `0` became `1`. The target also inherited the source canonical. Both appeared in its public HTML. | In [multilingual sync](includes/class-aiseo-multilingual.php#L432), distinguish unset from explicit false. Preserve target directives and the target language's canonical by default. Preview sensitive changes and allow restoration. | Copy in both directions with missing, false, true and custom values. Check HTML, sitemap inclusion and reciprocal language alternates. Test the real translation plugin integrations separately. [Google canonical guidance](https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls) |
| **2. Three link checks disagree.** An isolated page was in the orphan queue, earned 10/10 for having incoming links and was marked non-orphan in the unified report. An incoming link ending in `#access` was missed until the fragment was removed. | Use one incoming-link index across [analysis](includes/class-aiseo-advanced-analysis.php#L860), [orphan detection](includes/class-aiseo-internal-linking.php#L528) and [reports](includes/class-aiseo-unified-report.php#L184). Remove fixed answers and show unknown when coverage is incomplete. | Test relative, absolute, fragment, self, redirected and cross-type links. Add, edit and remove the only source. All surfaces must agree, including beyond the first 50 and 1,000 sources. |
| **3. Generated metadata is reported missing.** The report flagged title, description and schema as absent. The public response contained a title, description and JSON-LD. Presence alone does not prove validity. | In the [technical report](includes/class-aiseo-unified-report.php#L100) and [dashboard](admin/views/dashboard.php#L20), distinguish explicit, generated, absent, conflicting and unverified output. Keep “no custom override” separate from “missing on page”. | Compare generated and manual fields, theme duplicates, disabled output, invalid JSON-LD, redirects and failed fetches with actual HTML and headers. Verify more than 200 items. |
| **4. Reports can stay stale and lose history.** After saving a title and clearing the report cache, the report still said missing. Two generations including a forced refresh left one history entry. | Correct [cache invalidation](includes/class-aiseo-unified-report.php#L404) across report options and retain bounded [snapshots](includes/class-aiseo-unified-report.php#L294) separately from the current score. | Change title, links, template and robots settings. Verify the next read, distinct snapshots in order, retention limits and invalidation with persistent caching enabled. |

### Next release cycle · help owners choose and complete a fix

These are proposed extensions based on source inspection and the comparisons linked below. The test in each row is a completion criterion, not a result already achieved.

| Priority | User-facing change | How to verify it |
| --- | --- | --- |
| 5 | **Show the three most useful actions today.** Combine indexability, broken links and Search Console declines. Show affected URL, evidence, confidence, effort and one next step. Offer dismiss, assign, preview, undo and recheck. Start with deterministic rules and work without OAuth. [Squirrly](https://wordpress.org/plugins/squirrly-seo/) · [SmartCrawl](https://wordpress.org/plugins/smartcrawl-seo/) | On a seeded site, accidental noindex outranks title polish. Intentionally excluded pages stay excluded. Items disappear only after a successful check. Retest after disconnecting Google. |
| 6 | **Find lost clicks and competing pages.** Extend [Pages to review](includes/class-aiseo-search-console.php#L1140) beyond 50 impressions and 2% CTR. Compare similar positions, devices, markets and branded segments where supported. Separate demand loss, ranking drops and CTR drops. Find queries with overlapping or alternating URLs and review intent before consolidation. [Rank Math](https://rankmath.com/kb/analytics/) · [SureRank](https://surerank.com/docs/how-to-set-up-and-use-the-surerank-content-performance-table/) | Test seasonal declines, newly published pages, low volume and different intents. Paginate within budgets beyond 500 pages and 25 queries. Mark truncated or suppressed data. Never automatically merge or redirect pages. |
| 7 | **Suggest links into an overlooked page.** Open a candidate source at the relevant paragraph, highlight the proposed anchor, preview and insert with undo. Prioritize cornerstone pages and pages losing clicks. Reuse the orphan queue and editor. [Yoast](https://yoast.com/help/how-to-use-the-yoast-seo-premium-orphaned-content-workout/) · [AIOSEO](https://aioseo.com/docs/link-suggestions-in-the-links-report-in-link-assistant/) | Reject self-links, existing links, private targets and stale edits. Round-trip Gutenberg, classic content and supported builders. Recheck incoming count after save and undo. |
| 8 | **Run a resumable technical crawl.** Reconcile published URLs, sitemap entries and discovered links. Group broken destinations, redirect chains, duplicate output, robots conflicts and unexpected canonicals by template. Show every linking source. [SEOPress](https://www.seopress.org/support/guides/detect-broken-links/) · [SureRank](https://surerank.com/docs/link-manager/) | Test loops, 404/410, 429, 5xx, excluded URLs, timeouts and restart after interruption. Restrict requests to safe destinations. Measure coverage, runtime and memory on 1,000 and 10,000 URLs. |
| 9 | **Explain indexing changes.** Extend the [25-URL watchlist](includes/class-aiseo-search-console.php#L24) with a rotating priority queue, Google-selected canonical, fetch state, last check, change alerts and retry limits. Record [IndexNow](includes/class-aiseo-indexnow.php#L133) delivery outcomes separately from index status. [Rank Math](https://rankmath.com/kb/url-inspection-api-integration/) · [Google quotas](https://developers.google.com/webmaster-tools/limits) · [IndexNow](https://www.indexnow.org/documentation) | Test stale results, mismatched canonicals, exhausted quota, revoked access and duplicate cron jobs. A successful submission must never be described as indexed. |
| 10 | **Record SEO edits and results.** Save field-level changes, author, reason, before/after values and rollback. Mark updates on the existing trend charts. Compare equivalent periods, with optional year-over-year context. [AIOSEO revisions](https://aioseo.com/features/seo-revisions/) · [post statistics](https://aioseo.com/docs/viewing-detailed-search-statistics-for-your-content/) | Restore one field without reverting later edits. Check timezone boundaries and sparse data. Explain concurrent edits, seasonality and uncertainty. Do not call a before/after comparison an A/B test. |

### AI search · prioritize measured visibility

| Priority | User-facing change | How to verify it |
| --- | --- | --- |
| 11 | **Add Google AI performance to the existing Search Console report.** Use [Google's generative AI scope](https://developers.google.com/search/blog/2026/12/search-console-api-ai-platforms) for clicks, impressions and CTR by page, date, device and country. Reuse filters, comparisons, charts and export. This can ship alongside item 6. | Use separate cache keys and [supported request combinations](https://developers.google.com/webmaster-tools/v1/searchanalytics/query). Omit query and position fields, including in CSV and recommendations. Never add the subset to overall totals. Test unsupported dates, unavailable data and a verified property. |
| 12 | **Show Bing citations and grounding queries.** Link to [Bing AI Performance](https://blogs.bing.com/webmaster/2026/2/Introducing-AI-Performance-in-Bing-Webmaster-Tools-Public-Preview/). Verify a supported export or documented interface before promising sync. Identify cited pages and changes over time. | Validate a real export before implementing an importer. Preserve source, date range and aggregation. Never infer exact prompts, clicks or a query-to-URL join from separate totals. |
| 13 | **Test AI crawler access for a URL.** Explain search discovery, user-triggered requests, model training and preview controls separately. Compare [saved rules](includes/class-aiseo-robots.php#L263) with served robots.txt, headers, snippets, Markdown and discovery files. [Google controls](https://developers.google.com/search/docs/fundamentals/gen-ai-controls) · [OpenAI crawlers](https://developers.openai.com/api/docs/bots) | Test CDN overrides, protected pages, excluded excerpts, cache invalidation and conflicting rules. Do not represent Google-Extended as the switch for Google Search. |
| 14 | **Separate AI referrals, crawler traffic and citations.** Offer optional privacy-conscious access logs with short retention, verified versus claimed bots and cache coverage notes. Show actual landing visits separately. [AI Crawl & Citation Report](https://wordpress.org/plugins/ai-crawl-citation-report/) · [FoundByAI](https://wordpress.org/plugins/seo-for-ai-bots/) | Distinguish a bot hit, a referral, a linked citation and a plain mention. Show unavailable when attribution is missing. Confirm opt-out, deletion and no collection of raw visitor queries by default. |
| 15 | **Optional brand and citation comparisons.** Track a stable panel of questions across selected engines, locales and competitor domains. Record model, date, question, linked sources and sample size. Show changes and evidence for each finding. [Yoast AI Brand Insights](https://yoast.com/features/ai-features/ai-brand-insights/) · [Rank Math AI visibility](https://rankmath.com/kb/track-ai-visibility/) | Require consent, budget caps and repeat samples. Test aliases, domains with similar names, missing sources and provider failures. Label this as sampled answers, never population-wide share or Google rankings. |
| 16 | **Ground AI editing in real searches and sources.** Feed selected queries, existing content and user-approved evidence into briefs. Flag unanswered questions, stale claims and missing first-hand evidence. Offer an editable diff with citations instead of rewarding phrase repetition. [Rank Math Content AI](https://rankmath.com/kb/how-to-use-content-ai/) · [Google guidance](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide) | Test multiple languages and unsupported claims. Keep approval mandatory, explain what leaves the site and keep AI estimates distinct from measured search demand. No automatic publication. |

### Specialist workflows · prioritize by site type

| Priority | Extend what ships today | How to verify it |
| --- | --- | --- |
| 17 | **Conversions and page experience.** Add optional read-only GA4 or Site Kit landing-page outcomes and Core Web Vitals by template. Surface leads or sales lost alongside traffic. [Site Kit](https://sitekit.withgoogle.com/documentation/how-tos/how-to-use-the-site-kit-dashboard/) · [Google field metrics](https://developers.google.com/search/docs/appearance/core-web-vitals) | Check consent, currency, timezone, small samples, no field data and URL normalization. Avoid double tracking. Distinguish field measurements from lab tests. |
| 18 | **Rank tracking for non-developers.** Add keyword groups, URL targets, language, location and device controls around the [existing provider](includes/class-aiseo-rank-tracker.php#L177). Capture competitor positions and result features only when returned. Offer capped opt-in schedules. [AIOSEO keyword tracking](https://aioseo.com/docs/using-the-keyword-rank-tracker-feature-in-search-statistics/) | Verify provider support, price confirmation, duplicate jobs, failed lookups and a successful billed sample before launch. Keep “outside tracked depth” separate from “request failed” and Search Console averages. |
| 19 | **WooCommerce eligibility checks.** Audit the [existing variant markup](includes/class-aiseo-schema.php#L1167) for missing identifiers, conflicting offers, currencies, images, shipping and returns. Compare visible stock and prices with JSON-LD. [Google variants](https://developers.google.com/search/docs/appearance/structured-data/product-variants) · [Yoast WooCommerce](https://yoast.com/help/configuration-guide-for-yoast-woocommerce-seo/) | Validate variable products, sale dates, out-of-stock variants and multiple schema emitters. Separate required fields from optional improvements. Test public URLs in Google's Rich Results Test. |
| 20 | **Multiple business locations.** Extend [LocalBusiness](includes/class-aiseo-schema.php#L1818) with location-specific pages, identifiers, contact details, special hours, service areas and a store locator. [Rank Math local SEO](https://rankmath.com/kb/local-seo/) | Check two locations with different hours and holidays. Confirm distinct identifiers, visible details and no duplicate organization markup. Preserve the single-location setup. |
| 21 | **Safer migrations and builder editing.** Add inherited rules, conditional redirects, custom schema and a field-level rollback log. Compare public output before and after migration. Extend [builder controls](includes/class-aiseo-builder-editor.php#L96) beyond title and description where supported. [SEOPress](https://www.seopress.org/solutions/migrate-from/) · [AIOSEO](https://aioseo.com/docs/page-builder-integrations/) · [Slim SEO](https://docs.wpslimseo.com/slim-seo-pro/schema/integrations/page-builders/) | Test real exports, unknown variables, unchanged destination data, re-runs and rollback. Validate edits after reopening Elementor and licensed Bricks before advertising parity. |
| 22 | **Recover external links to broken URLs.** Join [tracked backlinks](includes/class-aiseo-backlink.php#L138) with 404 logs and redirects. Offer an owner-supplied import, source verification and suggested replacements. | Deduplicate sources, separate unavailable from lost links and require approval for redirection. Never auto-disavow a link on a heuristic score. |

### How to decide whether the plugin is better

1. **Compare equivalent sites.** Install each competitor separately on identical copies of a blog, multilingual site and store. Record versions, feature tier, external accounts, setup time and recurring cost. Separate free comparisons from paid comparisons.
2. **Measure successful tasks.** Ask first-time users to find and repair an indexing error, restore a lost internal link, improve a declining page and undo an edit. Compare completion without assistance, time, clicks and accidental changes. Include keyboard and mobile admin use.
3. **Check accuracy at scale.** Seed known problems and valid exceptions. Measure missed defects, false alarms, scan coverage, memory and request counts. Require every critical indexing fixture to pass, no unintended public output changes and no silent partial scan reported as complete.
4. **Measure outcomes honestly.** Follow edited pages over 28 and 90 days alongside similar unchanged pages. Track organic clicks, indexed priority pages, conversions and separately reported AI exposure. Document other changes and search seasonality. Avoid attributing gains to the plugin alone.

**Validation boundary** — The four release defects above were reproduced locally. The other items are source and documentation findings or proposed experiments. A verified Search Console property, real Bing data, paid DataForSEO and AI responses, licensed Bricks and a full WPML workflow remain unverified in this review. Competitor usability and ranking outcomes need the matched-site tests above.

**Defer** — Another generic text generator, another sitemap or robots editor, speculative AI scores and additional discovery files without evidence of use. Prioritize [helpful original content](https://developers.google.com/search/docs/fundamentals/creating-helpful-content), reliable access, accurate measurement and reversible changes.

---

## Follow-up to 5.3.1

The released version already supports site and page comparisons, query drill-down, CSV exports, an inspection watchlist, an orphan page queue, editor link suggestions, and previewed metadata imports. The follow-up closes two gaps in those workflows.

| Priority | Compared with | Follow-up |
| --- | --- | --- |
| High | Rank Math performance graphs, AIOSEO detailed post statistics, and SureRank's page and query reports | The existing Search Console report compares daily clicks and impressions for the site or a page. Both periods use the same device and country filters. The date request count is unchanged and missing days remain gaps. [Rank Math](https://rankmath.com/kb/analytics/) · [AIOSEO](https://aioseo.com/docs/viewing-detailed-search-statistics-for-your-content/) · [SureRank](https://surerank.com/docs/how-to-set-up-and-use-the-surerank-content-performance-table/) |
| High | SEOPress's broader migration support | The existing preview and importer can transfer saved SureRank post and taxonomy fields. Preview flags unsupported variables and keeps existing destination values by default. SureRank's global templates, inherited visibility settings and custom schema need manual review. [SEOPress](https://www.seopress.org/solutions/migrate-from/) · [SureRank metadata](https://surerank.com/docs/editing-meta-box/) |
| Next | Yoast's orphaned content workout, SmartCrawl's site check and Squirrly's Focus Pages | Extend the existing orphan and site-audit queues with suggested linking pages and a way to review progress. [Yoast](https://yoast.com/help/how-to-use-the-yoast-seo-premium-orphaned-content-workout/) · [SmartCrawl](https://wordpress.org/plugins/smartcrawl-seo/) · [Squirrly](https://wordpress.org/plugins/squirrly-seo/) |
| Next | AIOSEO builder controls and Slim SEO schema integration | Broader builder controls and a licensed Bricks verification are still open. [AIOSEO](https://aioseo.com/docs/page-builder-integrations/) · [Slim SEO](https://docs.wpslimseo.com/slim-seo-pro/schema/integrations/page-builders/) |
| Next | The SEO Framework's automated setup and SiteSEO's in-place migration | Benchmark task completion on equivalent sites and expand mapping coverage for inherited settings and redirects. [The SEO Framework](https://wordpress.org/plugins/autodescription/) · [SiteSEO](https://wordpress.org/plugins/siteseo/) |

The detailed reporting comparison also leaves longer post-level histories, SEO revision markers, and wider index coverage open. Local Search Console fixtures measure behaviour and request counts. A live report needs OAuth access to a verified property.

The follow-up passed the reporting, migration, editor and integration suites on WordPress 5.4.26 with PHP 7.4 and WordPress 7.2 with PHP 8.5. A browser test confirmed that the 90-day chart and page drill-down work at 390 px. A cutover from the official SureRank 1.11.3 package preserved the sample post and category's published search titles, descriptions, canonicals, social titles and robots restrictions. The staged plugin passed Plugin Check with the existing slug advisory.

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
