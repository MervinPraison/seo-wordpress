# Site identity

Choose who publishes your site so the homepage structured data can identify the right organization or person.

```diagram
type: graph
direction: LR
label: A site has one publisher identity selected in WordPress, which is represented in the homepage JSON-LD.
nodes:
  - {id: role, title: Who publishes this site?, description: "Choose the publisher visitors recognize. A byline can still credit the author of an article."}
  - {id: organization, title: An organization, description: "Enter its public name and select its logo. Add official profiles in Organisation profiles."}
  - {id: person, title: A person, description: "Select the WordPress user who represents the site and check their public profile."}
  - {id: output, title: Inspect the homepage, description: "Check the publisher entity in application/ld+json for the right type and details."}
edges:
  - {from: role, to: organization}
  - {from: role, to: person}
  - {from: organization, to: output}
  - {from: person, to: output}
```

## Set the publisher details

<Tabs>
<Tab title="Organization">

1. Choose **Organization or Brand** in the [setup wizard](setup-wizard.md).
2. Enter the public name and choose the logo from the Media Library.
3. To add official profile URLs or public details, open **AISEO → Settings → Social & Schema → Organisation profiles**.

For a business with an address, see [local business schema](../technical/local-business.md).

</Tab>
<Tab title="Person">

1. Choose **Person** and select the WordPress user who represents the site. If the user is missing or deleted, the publisher falls back to the site name and URL. Private organization details stay hidden.
2. Check their public display name, biography, and avatar in their WordPress profile.

Article authors can still have individual [author archive settings](../technical/author-seo.md).

</Tab>
</Tabs>

## Check the homepage output

- Save the settings and find `application/ld+json` in the public homepage source.
- Check the entity type, public name, and logo or profile URL.

<Accordion title="What if I see two publisher entities?">

If another tool supplies structured data, compare both sets of nodes before choosing which tool publishes the site identity. An article can still credit its own author when an organization publishes the site.

</Accordion>
