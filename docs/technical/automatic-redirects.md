# Redirects after slug and status changes

With pretty permalinks enabled, the plugin remembers the public URL of a post or term before it changes. Use this when reorganizing a published section and keeping old inbound links useful.

| Change | What to check |
|---|---|
| Rename a public post or category slug | The old path should return 301 and lead to the new address. |
| Rename a parent of a published hierarchical page or term | Check an affected child's original path as well as the parent's. |
| Remove public content without a replacement | A managed rule can return 410 for its old path. |
| Publish content again at an old address | Verify that the reclaimed URL opens directly. |

Try a slug change on a staging post and inspect the first response to the former URL. If it moves again, the plugin updates that object's historical rules to lead to the latest destination. Existing manual rules take precedence. Look under **AISEO → Technical SEO → Redirects Manager** if the result differs from the expected path.

Managed changes apply to eligible public, password-free posts and public terms. A query-only permalink has no distinct path for this feature.
