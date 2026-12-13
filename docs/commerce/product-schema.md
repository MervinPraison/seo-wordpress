# WooCommerce product schema

For a public catalog product, Praison AI SEO builds JSON-LD from WooCommerce data. It can include the product name, description, images, SKU, brand, GTIN and a priced offer. Populate the actual product record so the markup matches what shoppers see.

1. With WooCommerce active, enable **AISEO → Settings → General & AI → Enable Schema Markup (JSON-LD)**.
2. Open **Products**, edit a published catalog product, and check its displayed price, stock status, images and identifying fields. Update the product.
3. View the product signed out and inspect the JSON-LD in its source. For a simple product, look for a `Product` node and verify the price, currency and availability against the page.

A missing value can be omitted. For example, aggregate ratings depend on reviews being enabled and actual review data. A [variable product](product-variants.md) can produce a product group. A catalog-hidden product receives different treatment, so use a publicly listed product when verifying the integration.

[Add shipping and returns](shipping-and-returns.md) · [Control catalog visibility](product-visibility.md)
