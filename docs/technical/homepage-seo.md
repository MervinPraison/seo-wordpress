# Homepage and blog index SEO

The front page and the page listing your latest posts can be the same address or two separate pages. Check **WordPress Settings → Reading** first so you edit the fields that supply the actual URL.

```diagram
type: graph
label: Find the fields that supply the front-page title
direction: LR
nodes:
  - id: reading-settings
    title: Reading settings
    description: Check whether WordPress shows your latest posts or a static page at the root.
  - id: latest-posts
    title: Latest posts
    description: Use Homepage SEO for the title and description of the posts feed at the root URL.
  - id: static-homepage
    title: Static homepage
    description: Review the designated page's SEO fields. A saved page title takes priority over the site setting.
  - id: separate-blog-page
    title: Separate blog page
    description: The designated posts page can supply its own metadata or use the blog-page defaults.
edges:
  - from: reading-settings
    to: latest-posts
  - from: reading-settings
    to: static-homepage
  - from: reading-settings
    to: separate-blog-page
```

<Tabs>
<Tab title="Latest posts on the homepage">

Open **AISEO → Settings → Search Appearance → Homepage SEO**. Write the homepage title and description and save. The setup wizard also offers homepage fields. Test the site's root URL.

</Tab>
<Tab title="Static homepage">

Edit the WordPress page selected as the homepage. Set its SEO title and description in the editor and update the page. A saved page SEO title takes priority over the site's homepage title. Test the site's root URL.

</Tab>
<Tab title="Separate posts page">

Review the designated posts page's SEO fields and the blog title and description in AISEO settings. Saved page-specific values take priority over blog defaults. Test the posts page URL.

</Tab>
</Tabs>

For a site with a static **Home** and a separate **Journal**, open both published URLs in a signed-out browser. Verify each page's browser title and inspect its `meta name="description"`. If you see unexpected wording, check the selected page's saved overrides before changing the site-wide templates.

[Configure a separate posts page](blog-index-seo.md).
