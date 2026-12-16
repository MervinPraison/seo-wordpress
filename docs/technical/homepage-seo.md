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

Open **AISEO → Settings → Search Appearance → Homepage SEO**. Write the homepage title and description, then save. The setup wizard also offers these fields. A blank description falls back to the site tagline, then a summary using the site name. Check the next page of posts for its page number.

</Tab>
<Tab title="Static homepage">

Edit the page selected as the homepage and update its SEO title and description. A saved page SEO title takes priority over the site’s homepage title.

</Tab>
<Tab title="Separate posts page">

Review the designated posts page’s SEO fields. Saved page-specific values take priority over the blog title and description in AISEO settings.

</Tab>
</Tabs>

Test the published URLs in a signed-out browser.

- For a latest-posts homepage, inspect the root URL.
- For a static **Home** and separate **Journal**, inspect both URLs.
- Compare each browser title and `meta name="description"` with the expected text.

If the wording differs, check the selected page’s saved overrides before editing site-wide templates.

[Configure a separate posts page](blog-index-seo.md).
