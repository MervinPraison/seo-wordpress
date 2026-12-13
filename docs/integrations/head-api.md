# Read SEO metadata through the REST API

A headless frontend can request Praison AI SEO's metadata for a published post ID. The public head route returns a permalink, metadata, social tags, and schema in one JSON response.

```sh
curl --fail 'https://example.com/wp-json/aiseo/v1/head/123'
```

Substitute your host and post ID. The route returns 404 for a missing or unpublished post, a non-viewable post type, a post that requires a password, or a post with its own noindex flag.

| If you need only… | Authenticated GET route |
| --- | --- |
| SEO meta tags | `/wp-json/aiseo/v1/meta-tags/123` |
| Social tags | `/wp-json/aiseo/v1/social-tags/123` |
| Schema | `/wp-json/aiseo/v1/schema/123`, optionally with a supported `type` such as `article` |

Each individual route requires an account that can edit the post. For authentication, see the [REST API guide](rest-api.md). Compare the returned values with what your frontend rendered and the public HTML served by WordPress when troubleshooting differences.
