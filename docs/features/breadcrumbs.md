# Breadcrumb navigation

Breadcrumbs give visitors a route back from a post, product or nested page. A field guide assigned to the primary category “Wildflowers” might show **Home » Wildflowers » Identifying bluebells**.

## Choose where the trail appears

| Placement | How to enable it |
|---|---|
| At the beginning of posts and pages | Open **AISEO → Settings → Search Appearance → Breadcrumbs**, enable **Show the breadcrumb trail at the start of each post and page**, then save. |
| At a specific spot | Insert the plugin's Breadcrumbs block or add the shortcode below to a WordPress Shortcode block. |
| In an existing theme layout | Place a Shortcode block in the template where supported. Preview a single post and check whether the theme already prints a trail. |

```text
[aiseo_breadcrumbs separator="/" home_text="Start"]
```

Automatic placement is off by default. The homepage normally has no trail. Change the site-wide **Separator** and **Home label** in the Breadcrumbs settings. For a post assigned to several categories, choose its primary category in the post's SEO controls.

## Verify the result

Open a published post signed out. Follow the category or parent-page link and confirm it leads to the intended archive. If the page shows two trails, choose one placement method and check the theme template as well as the post content.

[Customize the breadcrumb title of a single post](../editor/breadcrumb-title.md).
