# Redirect an individual post from the editor

Create a redirect directly on a WordPress post that still exists. Use the [redirect manager](redirects.md) for an old path that no longer resolves to a post.

1. Open the post's SEO **Advanced** tab. Under **Redirect type**, select 301 or 308 for a permanent move, or 302 or 307 for a temporary move.
2. Enter the replacement in **Redirect target URL**. Use a same-site path such as `/field-guides/` or a full URL on the same site. The editor redirect uses WordPress's safe redirect handling.
3. Update the post. Load its original URL while signed out and check the first response status and `Location` header. Verify the replacement loads directly.

Select **410 (Deleted)** to serve that status when there is no replacement. Select **None** and update to remove the per-post redirect. Test the original URL again after any change.
