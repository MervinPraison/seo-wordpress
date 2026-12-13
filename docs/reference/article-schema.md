# Articles, blog posts, and web pages

Leave the [schema type](../editor/schema.md) on **Automatic** for most posts and pages. Pages default to WebPage. Standard posts use BlogPosting or Article according to length. The news post type uses NewsArticle.

## Which editorial type fits?

```diagram
type: graph
label: "Articles, blog posts, and web pages. Which editorial type fits?"
direction: LR
nodes:
  - id: topic
    title: Which editorial type fits?
    description: What should I check besides the type name? Inspect the page URL and publisher.
  - id: choice1
    title: Article
    description: Use Article for an editorial feature or general article.
  - id: choice2
    title: BlogPosting
    description: Use BlogPosting for a post written as a blog entry.
  - id: choice3
    title: NewsArticle
    description: Use NewsArticle for a reported story from a news publisher.
  - id: choice4
    title: WebPage
    description: Use WebPage for an ordinary site page such as a service overview.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
  - from: topic
    to: choice4
```

## Check an automatic type or override

| Choose an override when… | Type to inspect |
|---|---|
| An editorial feature should identify itself as an article | `Article` |
| The content is an entry in a blog | `BlogPosting` |
| A newsroom publishes a reported story | `NewsArticle` |
| The page is an ordinary site page, such as a services overview | `WebPage` |

Edit the post, select a type in the SEO **Schema** tab, and save. Inspect the published graph for the chosen type, URL and publisher.

For articles, also compare the author and publication date with the visible byline.

- Manage bylines with [author SEO](../technical/author-seo.md).
- Review [news sitemaps](../technical/news-sitemap.md) for the separate news feed.

<Accordion title="What should I check besides the type name?">

Inspect the page URL and publisher. For an article, also compare the author and publication date against the visible byline and date.

</Accordion>
