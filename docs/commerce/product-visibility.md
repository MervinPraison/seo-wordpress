# WooCommerce catalog visibility and indexing

A product can be public while temporarily unavailable. Decide whether it should stay discoverable during that period. The out-of-stock noindex option starts off.

1. Go to **AISEO → Settings → Search Appearance**.
2. Enable **Noindex out-of-stock WooCommerce products** if unavailable items should leave the plugin's XML sitemap and receive a noindex directive. Save.
3. Compare one in-stock and one out-of-stock product. Inspect the public robots meta tag and search for each canonical URL in the product sitemap.

Catalog visibility is a separate WooCommerce setting. Items marked **exclude from catalog** are excluded from product sitemap listings and do not receive this plugin's full product schema. Cart, checkout and My Account page IDs are excluded from the page sitemap. Filtered shop and product taxonomy URLs using supported sorting or price query parameters also receive specific indexing treatment.

After restocking an item, revisit both its source and the [XML sitemap](../features/sitemap.md). If a product remains absent, check its catalog visibility, page-level robots directive and canonical URL.
