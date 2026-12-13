# Shipping, returns and item condition

Add shared merchant policy details to WooCommerce product offer markup. These fields describe your existing policies to search engines. Configure actual checkout prices, tax and fulfillment rules separately in WooCommerce.

1. With WooCommerce active, open **AISEO → Settings → Social & Schema → Product offers**.
2. Enter a **Flat shipping price** using your WooCommerce currency. Use `0` for free delivery. Add maximum handling and transit days if appropriate. Leave the price empty to omit shipping details.
3. Enter the return window in days and choose whether returns are free or the customer pays postage. Select the item condition only if it applies to the offers you sell. Save.

Check the country in your local business details or WooCommerce shop settings. On a public, priced product, inspect the JSON-LD for `shippingDetails` and `hasMerchantReturnPolicy`. Compare the destination, charges and timings against the delivery and returns pages your shoppers use. Leave unsupported policies empty if a single shop-wide value would misrepresent them.
