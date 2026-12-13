# Google Analytics (GA4)

Use a GA4 web stream to measure visits to eligible frontend pages. Praison AI SEO loads the Google tag, and reports appear in your Analytics property.

```diagram
type: flow
label: How a page visit reaches your GA4 property
numbered: true
steps:
  - title: Web stream
    description: Copy the measurement ID from the GA4 stream for this website.
  - title: Google tag
    description: The Connections setting loads the tag on eligible public pages. Check the ID in the signed-out page source.
  - title: Realtime visit
    description: Open the matching GA4 property's Realtime report after visiting a tracked page.
```

## Connect a web stream

**Before enabling the tag**, check whether another plugin or your theme already inserts it. Use one installation of the tag so visits are counted once.

<Steps>
<Step title="Choose the stream">

Copy the measurement ID for the stream that matches your website. A GA4 ID starts with `G-`.

</Step>
<Step title="Connect the Google tag">

In **AISEO → Settings → Connections → Google Analytics**, turn on **Enable Google Analytics** and paste the ID under **Tracking ID**.

</Step>
<Step title="Set the tracking options">

Review the IP anonymization and logged-in user options, then choose **Save Settings**.

</Step>
</Steps>

## Verify a visit

1. Open a public page in a signed-out browser session.
2. Search the page source for your measurement ID and `googletagmanager.com/gtag/js`.
3. Open the property’s Realtime report and look for your visit.

If the tag is present but no visit appears, check consent settings and browser tracking protection.

<AccordionGroup>
<Accordion title="Why does my own visit fail to appear?">

If you excluded logged-in users, open a private window and visit a public post while signed out. Use the same stream's measurement ID when checking the page source and Realtime report.

</Accordion>
</AccordionGroup>

To find which queries produced search impressions before a visit, use [Google Search Console](/docs/monitoring/search-console).
