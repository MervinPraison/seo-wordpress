# WooCommerce product schema

For a public catalog product, Praison AI SEO builds JSON-LD from WooCommerce data. It can include the product name, description, images, SKU, brand, GTIN and a priced offer. Populate the actual product record so the markup matches what shoppers see.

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

Open **Products**, edit a published catalog product, and check its displayed price, stock status, images and identifying fields. Update the product.

</Step>
<Step title="Compare the public offer">

View the product signed out and inspect the JSON-LD in its source. For a simple product, look for a `Product` node and verify the price, currency and availability against the page.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why do I see no rating or a different product type?">

A missing value can be omitted. For example, aggregate ratings depend on reviews being enabled and actual review data. A [variable product](product-variants.md) can produce a product group. A catalog-hidden product receives different treatment, so use a publicly listed product when verifying the integration.

</Accordion>
</AccordionGroup>

[Add shipping and returns](shipping-and-returns.md) · [Control catalog visibility](product-visibility.md)
