# WooCommerce product schema

Praison AI SEO uses the details on a public WooCommerce product to build its structured data. Check a priced product against what shoppers see on its page.

```diagram
type: flow
label: How WooCommerce data becomes a product offer
numbered: true
steps:
  - title: Product record
    description: Use the name, images and identifiers shoppers see on the product page.
  - title: Product node
    description: A public catalog item can contribute a Product node to the page's JSON-LD.
  - title: Priced offer
    description: Inspect a priced simple product for an offer with the current currency, price and availability.
```

<Steps>
<Step title="Enable schema">

With WooCommerce active, enable **AISEO → Settings → General & AI → Enable Schema Markup (JSON-LD)**.

</Step>
<Step title="Review the product record">

Open **Products** and edit a published catalog product. Check these details before updating it.

- Name, description and product images.
- SKU, brand and GTIN where available.
- Displayed price and stock status.

</Step>
<Step title="Compare the public offer">

View the product signed out and inspect the JSON-LD in its source. For a simple product, look for a `Product` node and verify the price, currency and availability against the page.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why do I see no rating or a different product type?">

Missing fields can be omitted.

- Ratings require enabled reviews and real review data.
- A [variable product](product-variants.md) can produce a product group.
- Use a publicly listed product for this test. Catalog-hidden items receive different markup.

</Accordion>
</AccordionGroup>

<CardGroup cols={2}>
<Card title="Add shipping and returns" icon="truck" href="/docs/commerce/shipping-and-returns" horizontal>

Describe delivery prices, timing and return terms on product offers.

</Card>
<Card title="Control catalog visibility" icon="eye" href="/docs/commerce/product-visibility" horizontal>

Check which products qualify for the sitemap and product markup.

</Card>
</CardGroup>
