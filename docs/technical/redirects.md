# Redirect manager

A redirect sends a request for an old address to a replacement. Create rules under **AISEO → Technical SEO → Redirects Manager** with an account that can manage redirects.

1. Enter `/old-field-guide/` as **From URL** and the published replacement, such as `/field-guides/`, as **To URL**.
2. Select a status below and choose **Add Redirect**. For **410 Gone**, leave the destination empty.
3. Open the old path in a private browser window. In the Network tab inspect the **first** response, its status and its Location header. Follow the final address to check the content.

| Situation | Status |
|---|---|
| The move is permanent | 301, or 308 to preserve the request method |
| The move is temporary | 302, or 307 to preserve the request method |
| The resource was removed with no replacement | 410, with no Location header |

Exact rules match paths. The optional **From URL is a regular expression** setting matches a group of paths to one fixed target. For example, `^/old-guides/[0-9]+$` can send numbered guides to an overview. Test both a matching and an unrelated path. Exact rules are checked before regular expressions.

[Automatic URL changes](automatic-redirects.md) · [Import redirect rules](redirect-csv.md) · [Find broken links](monitor-404.md)

[Set a redirect on an existing post](post-redirect.md) · [Create a regex rule](regex-redirects.md)
