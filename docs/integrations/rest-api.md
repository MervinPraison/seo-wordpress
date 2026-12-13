# WordPress REST API

Use the `aiseo/v1` namespace to integrate a site with reporting tools or an editorial workflow. The namespace index on your own installation lists available routes, methods, and arguments.

## Inspect an installation

1. Open `https://example.com/wp-json/aiseo/v1`, substituting your site URL. For plain permalinks, use `https://example.com/?rest_route=/aiseo/v1`.
2. For authenticated requests, use a WordPress account with permission for the task. On a site with Application Passwords enabled, create a dedicated one in the user's profile.
3. Request the site's status over HTTPS. Replace the example username and host. When curl prompts for the password, enter the application password.

```sh
curl --user 'seo-manager' 'https://example.com/wp-json/aiseo/v1/status'
```

The status endpoint requires permission to manage AISEO settings and returns the plugin version, AI readiness, and feature flags. An authenticated per-post request such as `GET /wp-json/aiseo/v1/report/unified/123` instead requires permission to edit that post.

| Response | What to check |
| --- | --- |
| 401 | The endpoint requires an authenticated WordPress user. Check your username and application password. |
| 403 | Check the authenticated account's site or post permissions. |
| 404 | Verify the namespace in the site's REST index, the route spelling, and the post ID where applicable. |

[Role permissions](/docs/management/roles) · [Per-post report](/docs/integrations/post-report)

[Read headless metadata, social tags, and schema](head-api.md).
