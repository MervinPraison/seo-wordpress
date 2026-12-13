# Shipping, returns and item condition

Add shared merchant policy details to WooCommerce product offer markup. These fields describe your existing policies to search engines. Configure actual checkout prices, tax and fulfillment rules separately in WooCommerce.

```diagram
type: graph
label: What belongs in a merchant offer?
direction: LR
nodes:
  - id: offer-policies
    title: Offer policies
    description: Choose shop-wide values that apply to the products carrying this markup.
  - id: delivery
    title: Delivery
    description: Use the shop currency, destination, flat price and timing that match your published delivery terms.
  - id: returns
    title: Returns
    description: Use the return window and postage responsibility shown in the shop's returns policy.
  - id: condition
    title: Condition
    description: Select the item condition only where it consistently describes the goods on offer.
edges:
  - from: offer-policies
    to: delivery
  - from: offer-policies
    to: returns
  - from: offer-policies
    to: condition
```

<Steps>
<Step title="Open product offers">

With WooCommerce active, open **AISEO → Settings → Social & Schema → Product offers**.

</Step>
<Step title="Enter delivery terms">

Enter a **Flat shipping price** using your WooCommerce currency. Use `0` for free delivery. Add maximum handling and transit days if appropriate. Leave the price empty to omit shipping details.

</Step>
<Step title="Save the return policy">

Enter the return window in days and choose whether returns are free or the customer pays postage. Select the item condition only if it applies to the offers you sell. Save.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="How can I verify the published policy details?">

Check the country in your local business details or WooCommerce shop settings. On a public, priced product, inspect the JSON-LD for `shippingDetails` and `hasMerchantReturnPolicy`. Compare the destination, charges and timings against the delivery and returns pages your shoppers use. Leave unsupported policies empty if a single shop-wide value would misrepresent them.

</Accordion>
</AccordionGroup>
