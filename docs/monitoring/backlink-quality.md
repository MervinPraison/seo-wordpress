# AI backlink quality assessment

When you track a link from another site, you can ask your configured [AI provider](../integrations/ai-providers.md) to assess its recorded source URL, target URL, anchor text, and follow status. These fields are sent to the provider. Its assessment can suggest questions for a manual review.

1. Add the referring page through [backlink monitoring](backlinks.md).
2. Run `wp aiseo backlink list` from the WordPress installation and copy the record ID.
3. Run `wp aiseo backlink analyze bl_abc123 --format=json`, substituting that ID.
4. Read the factors and recommendations alongside the score. Open the actual source page to see where the link appears, what surrounds it, and whether it helps readers.

A successful analysis saves the score, quality level, and analysis time for the record. The provider's opinion does not establish how Google values a link. Use the separate **Check** action to test whether the source still contains the target URL.
