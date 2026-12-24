# Redirects after slug and status changes

With pretty permalinks enabled, the plugin remembers the public URL of a post or term before it changes. Use this when reorganizing a published section and keeping old inbound links useful.

```diagram
type: graph
label: What happens to a previously public path?
direction: LR
nodes:
  - id: content-change
    title: Content change
    description: The plugin tracks eligible public post and term paths when pretty permalinks are active.
  - id: rename
    title: Rename
    description: An old path can point directly to the latest slug with a 301. Check child paths after renaming a parent.
  - id: remove
    title: Delete permanently
    description: Permanently deleting a published post or term can return 410 at its former path.
  - id: hide
    title: Change visibility
    description: WordPress handles drafts, private posts, the Trash and password forms. Historical redirects resume when the post is public and password-free again.
  - id: restore
    title: Restore
    description: If a public address is reclaimed, request it again and verify that the restored content opens.
edges:
  - from: content-change
    to: rename
  - from: content-change
    to: remove
  - from: content-change
    to: hide
  - from: content-change
    to: restore
```

| Change | What to check |
|---|---|
| Rename a public post or category slug | The old path should return 301 and lead to the new address. |
| Rename a parent of a published hierarchical page or term | Check an affected child's original path as well as the parent's. |
| Permanently delete public content without a replacement | A managed rule can return 410 for its old path. |
| Move a post to Draft, Private or Trash, or set a password | WordPress handles the original address. A password-protected post should still show its password form. |
| Publish content again at an old address | Verify that the reclaimed URL opens directly. |

<AccordionGroup>
<Accordion title="What happens after a second rename?">

Rename a staging post twice. Request the first path and inspect its initial response. Managed historical paths for that post should lead to the latest destination.

If you see another destination, check **AISEO → Technical SEO → Redirects Manager**. Existing manual rules take precedence.

</Accordion>
</AccordionGroup>

Managed changes apply to eligible public, password-free posts and public terms. A query-only permalink has no distinct path for this feature.
