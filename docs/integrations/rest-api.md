# WordPress REST API

Use the `aiseo/v1` namespace to integrate a site with reporting tools or an editorial workflow. The namespace index on your own installation lists available routes, methods, and arguments.

```diagram
type: flow
label: Inspect the REST namespace
steps:
  - title: Find the namespace
    description: Open /wp-json/aiseo/v1 on the intended installation to list its registered routes and HTTP methods.
  - title: Choose an account
    description: Use a dedicated Application Password over HTTPS where enabled, with WordPress permissions appropriate for the request.
  - title: Read the site status
    description: Start with the read-only status request shown below. Confirm the site before using a route that updates data.
```

## Inspect an installation

<Steps>
<Step title="Discover installed routes">

Open `https://example.com/wp-json/aiseo/v1`, substituting your site URL. For plain permalinks, use `https://example.com/?rest_route=/aiseo/v1`.

</Step>

<Step title="Prepare authentication">

For authenticated requests, use a WordPress account with permission for the task. On a site with Application Passwords enabled, create a dedicated one in the user's profile.

</Step>

<Step title="Make a status request">

Request the site's status over HTTPS. Replace the example username and host. When curl prompts for the password, enter the application password.

</Step>
</Steps>

```sh
curl --user 'seo-manager' 'https://example.com/wp-json/aiseo/v1/status'
```

The status endpoint requires permission to manage AISEO settings and returns the plugin version, AI readiness, and feature flags.

<Accordion title="How do I check access for a specific post?">

Request `GET /wp-json/aiseo/v1/report/unified/123` with the account and post ID you intend to use. The account needs permission to edit that post.

</Accordion>

| Response | What to check |
| --- | --- |
| 401 | The endpoint requires an authenticated WordPress user. Check your username and application password. |
| 403 | Check the authenticated account's site or post permissions. |
| 404 | Verify the namespace in the site's REST index, the route spelling, and the post ID where applicable. |

[Role permissions](/docs/management/roles) · [Per-post report](/docs/integrations/post-report)

[Read headless metadata, social tags, and schema](head-api.md).
