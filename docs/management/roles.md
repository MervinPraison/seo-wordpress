# SEO roles and permissions

Give a team responsibility for redirects or SEO settings through its WordPress role. A change affects everyone assigned that role on the site.

1. Sign in with permission to manage WordPress options and go to **AISEO → Advanced → Role manager**.
2. Find the role and select the capabilities its members need.
3. Save the role settings, then open a separate session as a member of that role to check the intended task.

| Capability | Typical assignment |
| --- | --- |
| Manage redirects | An editor who maintains old URLs after moving content. |
| Manage AISEO settings | A site manager responsible for site-wide SEO and integrations. |

Administrators retain both capabilities. Editing a particular post still depends on WordPress permissions for that post. For automation, test under the same account that will run the job. [REST API access](/docs/integrations/rest-api)
