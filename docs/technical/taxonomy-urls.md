# Short taxonomy archive URLs

Turn a category path such as `/category/guides/fieldwork/` into `/guides/fieldwork/` when the shorter path is available. The plugin preserves the term hierarchy and checks the site's rewrite rules for conflicts.

1. Use WordPress pretty permalinks. Open **AISEO → Settings → Search Appearance → Crawl cleanup**.
2. Under **Remove the URL base for these taxonomies**, select a public hierarchical taxonomy, then save. Each selected taxonomy is evaluated separately.
3. Open **Posts → Categories**, choose **View** on the term, and inspect the resulting archive and canonical. Test a child archive too.

If a page already owns the shorter path, a reserved route matches it, or two selected taxonomies request the same path, the plugin keeps the original base. Use the link WordPress generates when updating menus. Inspect existing inbound URLs separately when planning a migration and [add a redirect](redirects.md) if needed.
