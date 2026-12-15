# Praison AI SEO gap implementation plan

## Baseline and scope

The public baseline is WordPress.org 5.2.0. The workspace already contains unreleased Search Console period comparisons, one-URL inspection, three metadata importers and Redirection JSON import. This plan extends those workstreams and covers the four priorities in the December 14 competitor revalidation. It reuses existing linking, site audit, taxonomy SEO, WooCommerce identifiers, sitemap and AI integrations. Feature requests and verification work from earlier reviews remain listed in `gaps.md`.

## 1. Redirect fidelity and migration

- Reuse Redirects Manager and the common importer for admin, REST and CLI. Keep the existing indexed path lookup and evaluate stored source constraints against the original request. Preserve queryless exact and ignore-query modes and supported slash and case settings. Default existing rows to legacy behavior during upgrade. Keep the one-rule-per-source behavior, and explain collisions or unsupported cases before anyone retires their old redirects. Recognize vendor CSV headers and reject rows whose conditions would change during import. Preserve constraints in Praison's own export and import.
- Add a nonwriting preview through the existing Bulk Operations workflow. Use the same normalization and overwrite decisions for preview and apply. Recompute source values, destination values and current permissions at apply time. Show counts by field, bounded examples and skipped outcomes. Include an explicit choice for each additional class of data so a post metadata import does not unexpectedly change settings or redirects.
- Add verified source mappings for Yoast, Rank Math and SEOPress taxonomy fields and compatible templates. Use existing taxonomy metadata and title template storage. Add support for recognized native redirect exports with documented limitations. Report unavailable or unsupported fields. Leave plugin credentials, integration tokens, scripts and unrecognized template expressions untouched.
- Verify repeat and overwrite modes, permissions, no writes on preview, field-level outcomes, mixed statuses, CSV compatibility, queryless exact versus ignored and passed queries, slash and case behavior, disabled or conditional rules, collisions, importer re-entry, and an upgrade from the 5.2.0 redirect schema if a schema change is required.

## 2. Search Console and ranking data

- Extend the existing detailed report with a bounded previous-period page sample and signed changes for matched URLs. Put sorting and drill-down in the current report. Keep missing rows unknown, preserve filters, and state the sample limit. Retain the lightweight overview and preserve the last usable report on a failed refresh.
- Bind the bearer-token cache to the active client and refresh grant, and bind every report to the connection and property before scheduling work. Add opt-in, bounded scheduled checks to URL Inspection. Persist the authorizing administrator, selected posts, connection identity and last usable results. Revalidate the property prefix or domain, URL and editor permission at dispatch. Bound requests and retries, handle overlaps and cancellation, and discard in-flight results after account changes. Use the existing read-only scope and transport. Disconnect and deactivation clear scheduled work.
- Replace the rank tracker stub with an optional DataForSEO Google organic lookup through the existing WP-CLI and REST tracking commands. Require an administrator, an explicit charge confirmation and encrypted credentials that administrators can remove. Bound requests and stop accidental duplicate submissions. Pick organic results for this site, preserve honest no-match and service-error states, and keep Search Console average position out of rank history. Document the configured location, depth, provider costs and information sent. Existing stored results remain readable.
- Verify exact Google request filters and comparison dates, missing data, failures, account and credential rotation, scheduled permissions, quotas, duplicate jobs, and reporting on disabled or disconnected sites. Verify rank request bounds, exact host and post matching, organic rank selection, authentication, sanitized errors and no charge-triggering calls during setup or scheduled work. Test with intercepted provider responses before attempting a live call.

## 3. Builder editing and custom-field templates

- Extend the existing title and description formatter with text or numeric custom fields explicitly authorized in Settings. Explain that allowed field values may be published. Resolve only approved exact field names in the current public post context. Strip missing and unsupported tokens, reject protected metadata, replace in a single pass, and avoid copying resolved values into saved SEO overrides so revocation takes effect immediately.
- Reuse the canonical SEO title and description fields for builder editing. Validate Elementor against its public document API. Use Bricks public extension points where they can be verified, with the shared SEO editor as the fallback. Preserve the current Bricks saved-text excerpt fallback and check that front-end head output has one title, description and canonical.
- Verify publication context, field revocation, value `0`, invalid and missing fields, per-post permissions, literal markup, fallback behavior, editor saves and front-end output. Test current Elementor and an applicable licensed Bricks installation if available.

## 4. A first-action workflow

- Add up to three prioritized actions to the existing dashboard. Reuse setup readiness, cached audit results and monitoring signals. Link directly to the relevant editor or panel. Show actionable issues ahead of optional connections, respect permissions and avoid a second scanner or setup wizard.
- Verify installs with no content, migration, published content, intentional staging robots settings, non-admin views, and resolved issues. Check desktop and narrow admin layouts, keyboard access and that dashboard rendering makes no remote requests.

## Cross-workstream verification and release evidence

- Three parallel audits and a cross-review traced the proposed work to existing entry points. They identified the v3-to-v4 redirect upgrade and format round-trip, old OAuth responses after rotation, charge confirmation for rank checks, and accidental publication or static persistence of custom fields. Each is listed above with a corresponding acceptance test. The integration step checks these boundaries again after merging the parallel changes.
- Run targeted tests on WordPress 5.4 with PHP 7.4 and WordPress 7.2 with PHP 8.5, plus the existing regression suites, staged Plugin Check and PHP compatibility checks. Exercise admin workflows in a disposable WordPress browser session. Validate the PraisonAIUI docs build and update the existing interactive feature guides alongside behavior changes.
- A live Google test requires a test site, verified property, OAuth callback registration and consent. A paid live ranking call requires a suitable account and authorization to incur charges. A genuine Bricks editor test requires a licensed package. Record these individually if they cannot be completed. Comparative rankings, speed and task completion claims require side-by-side evidence.

## Verification results

| Check | Result |
| --- | --- |
| Supported WordPress and PHP endpoints | WordPress 5.4 with PHP 7.4.33 and WordPress 7.2 with PHP 8.5 each passed 53 security and contract checks, 41 existing feature integration checks, 32 Search Console checks, 21 editor and dashboard checks, and 14 rank checks. Provider checks used intercepted HTTP responses. |
| Search Console browser | A 90-day report showed six additional clicks for the sample page. The query drill-down retained the mobile and country filters. The watchlist displayed the indexed result after WordPress ran the scheduled event, and removal succeeded. |
| Editor and dashboard browser | Elementor 4.4.3 saved both fields to their shared WordPress metadata. The public page had one title, description and canonical. The dashboard recommendations were inspected at a narrow viewport. |
| Migration | Both WordPress and PHP environments passed 28 migration fidelity checks and 30 combined detailed reporting and import checks. A disposable site upgraded in place from the 5.2.0 redirect schema and preserved a legacy 307 response. A narrow-screen browser test previewed proposed field changes without a write, showed an unsupported description for review, then applied the supported metadata. |
| Legacy runtime | The HTTP tests exposed missing FAQ and breadcrumb registrations on WordPress 5.4, a PHP 8-only string call in redirect lookup and an insufficient link-local URL check. These were corrected and the end-to-end regression suite reran successfully. |
| Documentation | The strict PraisonAIUI build generated 601 files. Seven updated feature routes rendered and appeared in navigation. Browser checks exercised builder tabs and PraisonAI diagram playback across six feature guides. |
| Release package | Staged Plugin Check reported zero errors and one existing trademark warning for the WordPress.org slug. PHPCompatibilityWP reported zero errors and zero warnings across PHP 7.4–8.5. |

The candidate uses opt-in scheduled inspection, one supported rule per normalized redirect source, and explicitly confirmed rank lookups. Migration reports surface unsupported or colliding rules for review. Live Google OAuth, paid DataForSEO requests, and the licensed Bricks editor still require separate integration tests.
