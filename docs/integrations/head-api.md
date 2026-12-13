# Read SEO metadata through the REST API

A headless frontend can request Praison AI SEO's metadata for a published post ID. The public head route returns a permalink, metadata, social tags, and schema in one JSON response.

```diagram
type: graph
label: Head metadata access
direction: LR
nodes:
  - title: Choose a request
    description: Use the post ID to read fields suitable for the frontend you are building.
    id: n0
  - title: Public head
    description: The head route combines the permalink, metadata, social tags and schema for an eligible public post.
    id: n1
  - title: Field-specific route
    description: Request meta-tags, social-tags or schema separately as an account that can edit this post.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Request public metadata

```sh
curl --fail 'https://example.com/wp-json/aiseo/v1/head/123'
```

Use your host and a published post ID in place of `example.com` and `123`.

<Accordion title="Why does the public head route return 404?">

The route returns 404 for a missing or unpublished post, a non-viewable post type, a post that requires a password, or a post with its own noindex flag.

</Accordion>

| If you need only… | Authenticated GET route |
| --- | --- |
| SEO meta tags | `/wp-json/aiseo/v1/meta-tags/123` |
| Social tags | `/wp-json/aiseo/v1/social-tags/123` |
| Schema | `/wp-json/aiseo/v1/schema/123`, optionally with a supported `type` such as `article` |

Each individual route requires an account that can edit the post. See the [REST API guide](rest-api.md) for authentication.

To troubleshoot a mismatch, compare the response with your frontend’s rendered tags and the public HTML served by WordPress.
