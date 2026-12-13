# SEO roles and permissions

Give a team responsibility for redirects or SEO settings through its WordPress role. A change affects everyone assigned that role on the site.

```diagram
type: graph
label: Choose a capability
direction: LR
nodes:
  - title: Team responsibilities
    description: Grant a capability to a role whose members all need that task. Test using another account with that role.
    id: n0
  - title: Manage redirects
    description: Assign this to people maintaining old URLs when content moves. Test the redirect workflow using their role.
    id: n1
  - title: Manage AISEO settings
    description: Assign this to people changing site-wide settings and integrations. Editing an individual article still depends on its post permissions.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Assign and test permissions

<Steps>
<Step title="Open Role manager">

Sign in with permission to manage WordPress options and go to **AISEO → Advanced → Role manager**.

</Step>

<Step title="Choose capabilities">

Find the role and select the capabilities its members need.

</Step>

<Step title="Test as a role member">

Save the role settings, then open a separate session as a member of that role to check the intended task.

</Step>
</Steps>

| Capability | Typical assignment |
| --- | --- |
| Manage redirects | An editor who maintains old URLs after moving content. |
| Manage AISEO settings | A site manager responsible for site-wide SEO and integrations. |

<Accordion title="Why can a user open settings but not edit a post?">

Administrators retain both capabilities. Editing a particular post still depends on WordPress permissions for that post.

</Accordion>

For automation, test under the same account that will run the job. [REST API access](/docs/integrations/rest-api)
