# Site identity

Structured data can identify the publisher as an organization or an individual. Configure the entity that readers actually see on your site. For example, a magazine can represent its publishing organization while each article credits its own author.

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

Choose **Organization or Brand** in the [setup wizard](setup-wizard.md). Enter the public name and choose the logo from the Media Library. In **AISEO → Settings → Social & Schema → Organisation profiles**, you can add official profile URLs and the public details that identify the same organization. For a business with an address, see [local business schema](../technical/local-business.md).

</Tab>
<Tab title="Person">

Choose **Person** and select the WordPress user who represents the site. Review that user's public display name, biography, and avatar in their WordPress profile. Article authors can still have individual [author archive settings](../technical/author-seo.md).

</Tab>
</Tabs>

Save the settings and inspect the published homepage source for `application/ld+json`. Check the entity type, name, and logo or profile URL. If another tool also supplies site-wide structured data, check both sets of nodes before changing which tool produces them.
