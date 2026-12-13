# Product variants and grouped offers

Describe the choices a shopper can actually buy. A shirt sold in small and medium can appear as a `ProductGroup` with separate `hasVariant` entries, each carrying its own offer.

```diagram
type: graph
label: How WooCommerce represents related products
direction: LR
nodes:
  - id: product-type
    title: Product type
    description: Check whether shoppers select a variation of one product or buy separate grouped products.
  - id: variable-product
    title: Variable product
    description: Visible, priced choices can appear as individual variants beneath a ProductGroup.
  - id: variation-offer
    title: Variation offer
    description: Each qualifying variation can carry its own price and identifying data.
  - id: grouped-product
    title: Grouped product
    description: A grouped product can summarize its eligible child prices with an AggregateOffer.
edges:
  - from: product-type
    to: variable-product
  - from: variable-product
    to: variation-offer
  - from: product-type
    to: grouped-product
```

<Steps>
<Step title="Prepare the variations">

Create or edit a **Variable product** in WooCommerce.

- Set its variation attributes and add the choices customers can buy.
- Give each variation a price and make it visible.
- Add its SKU, identifiers or images where available.

</Step>
<Step title="Inspect the product group">

Publish and open the product page. Search its source for `ProductGroup`, `productGroupID` and `hasVariant`. Compare the entries with the choices shown on the storefront.

</Step>
<Step title="Check a price change">

Change a staging variation's price and reopen the source after clearing page caches. Confirm the matching variant's offer changed.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why is a size missing from the group?">

Check the product type, enable the missing variation and give it a price. Compare the visible choices in the storefront selector with the entries in the structured data.

</Accordion>
<Accordion title="Why does a bundle show a price range?">

For a grouped product, the plugin can summarize the prices of eligible children with an `AggregateOffer`, including a range and an offer count.

</Accordion>
</AccordionGroup>

Only visible variations with priced offers qualify for individual entries.

[Product schema setup](product-schema.md)
