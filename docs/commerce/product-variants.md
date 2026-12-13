# Product variants and grouped offers

Describe the choices a shopper can actually buy. A shirt sold in small and medium can appear as a `ProductGroup` with separate `hasVariant` entries, each carrying its own offer.

1. Create or edit a **Variable product** in WooCommerce. Set up its variation attributes, add the variations, give each an actual price and make it visible. Add variation-level SKUs, identifiers or images where applicable.
2. Publish and open the product page. Search its source for `ProductGroup`, `productGroupID` and `hasVariant`. Compare the entries with the choices shown on the storefront.
3. Change a staging variation's price and reopen the source after clearing page caches. Confirm the matching variant's offer changed.

<AccordionGroup>
<Accordion title="Why is a size missing from the group?">

Check the variation's enabled state and price. Compare its public product selector with the structured data.

</Accordion>
<Accordion title="Why does a bundle show a price range?">

For a grouped product, the plugin can summarize the prices of eligible children with an `AggregateOffer`, including a range and an offer count.

</Accordion>
</AccordionGroup>

Only visible variations with priced offers qualify for individual entries. If you expected a variant and see only a parent product, review its type, variation visibility and pricing.

[Product schema setup](product-schema.md)
