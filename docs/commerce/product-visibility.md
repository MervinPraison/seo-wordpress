# WooCommerce catalog visibility and indexing

A product can be public while temporarily unavailable. Decide whether it should stay discoverable during that period. The out-of-stock noindex option starts off.

```diagram
type: graph
label: Which WooCommerce settings affect discovery?
direction: LR
nodes:
  - id: product-listing
    title: Product listing
    description: Compare the catalog visibility and stock settings for a specific product.
  - id: catalog-exclusion
    title: Catalog exclusion
    description: A product excluded from the catalog is left out of product sitemap listings.
  - id: stock-status
    title: Stock status
    description: Enabling the out-of-stock option applies noindex and removes unavailable products from the sitemap.
  - id: restocked-item
    title: Restocked item
    description: Recheck the public robots directive, canonical and sitemap after the stock status changes.
edges:
  - from: product-listing
    to: catalog-exclusion
  - from: product-listing
    to: stock-status
  - from: product-listing
    to: restocked-item
```

<Steps>
<Step title="Locate the stock policy">

Go to **AISEO → Settings → Search Appearance**.

</Step>
<Step title="Save the indexing choice">

Enable **Noindex out-of-stock WooCommerce products** if unavailable items should leave the plugin's XML sitemap and receive a noindex directive. Save.

</Step>
<Step title="Compare two products">

Compare one in-stock and one out-of-stock product. Inspect the public robots meta tag and search for each canonical URL in the product sitemap.

</Step>
</Steps>

| WooCommerce setting or URL | Effect |
| --- | --- |
| **Exclude from catalog** | Leaves the product out of the product sitemap and omits this plugin’s full product schema. |
| Cart, checkout and My Account | The assigned pages are excluded from the page sitemap. |
| Filtered shop or product taxonomy | Sorting, price filters and supported filtering parameters can add a noindex directive. |

<AccordionGroup>
<Accordion title="What should I check after restocking?">

Open the [XML sitemap](../features/sitemap.md) and check the product’s public robots tag again.

If it is still absent, inspect its catalog visibility, page-level robots directive and canonical URL.

</Accordion>
</AccordionGroup>
