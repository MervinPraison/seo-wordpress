# Create a batch of AI drafts

Use [WP-CLI](../integrations/wp-cli.md) when you already have a list of topics and want a separate WordPress draft for each one. Configure an [AI provider](../integrations/ai-providers.md) and first review the result of [creating one post](../content/ai-post-creator.md).

Save a small file named `topics.csv`:

```csv
topic,keyword
How to identify a field maple,field maple leaves
How to identify a silver birch,silver birch bark
```

From the target WordPress installation, run:

```bash
wp aiseo post bulk-create topics.csv --post-status=draft
```

Read the successful and failed counts, then open **Posts → All Posts → Drafts**. Verify each draft's facts, sources, headings, and metadata. Multiple topics can incur multiple provider requests. If some rows fail, retry only the failed topics after checking the drafts already created.
