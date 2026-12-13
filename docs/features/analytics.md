# Google Analytics (GA4)

Use a GA4 web stream to measure visits after people reach your site. Praison AI SEO can load the Google tag on eligible frontend pages. Events and visitor reports appear in your Google Analytics property.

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

<Steps>
<Step title="Choose the stream">

Copy the measurement ID for the stream that matches your website. A GA4 ID starts with `G-`.

</Step>
<Step title="Connect the Google tag">

In **AISEO → Settings → Connections → Google Analytics**, turn on **Enable Google Analytics** and paste the ID under **Tracking ID**.

</Step>
<Step title="Set the tracking options">

Review the IP anonymization and logged-in user options, then choose **Save Settings**. If another plugin or your theme already inserts the same tag, choose one place to manage it so visits are counted once.

</Step>
</Steps>

## Verify a visit

Open a public page in a signed-out browser session. View its source and search for your measurement ID and `googletagmanager.com/gtag/js`. Then open the property's Realtime report and look for the visit. If the tag is present but the event is absent, check consent settings and browser tracking protection.

<AccordionGroup>
<Accordion title="Why does my own visit fail to appear?">

If you excluded logged-in users, open a private window and visit a public post while signed out. Use the same stream's measurement ID when checking the page source and Realtime report.

</Accordion>
</AccordionGroup>

To find which queries produced search impressions before a visit, use [Google Search Console](/docs/monitoring/search-console).
