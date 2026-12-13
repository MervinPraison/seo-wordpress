# Google Analytics (GA4)

Use a GA4 web stream to measure visits after people reach your site. Praison AI SEO can load the Google tag on eligible frontend pages. Events and visitor reports appear in your Google Analytics property.

## Connect a web stream

1. Copy the measurement ID for the stream that matches your website. A GA4 ID starts with `G-`.
2. In **AISEO → Settings → Connections → Google Analytics**, turn on **Enable Google Analytics** and paste the ID under **Tracking ID**.
3. Review the IP anonymization and logged-in user options, then choose **Save Settings**. If another plugin or your theme already inserts the same tag, choose one place to manage it so visits are counted once.

## Verify a visit

Open a public page in a signed-out browser session. View its source and search for your measurement ID and `googletagmanager.com/gtag/js`. Then open the property's Realtime report and look for the visit. If the tag is present but the event is absent, check consent settings and browser tracking protection.

To find which queries produced search impressions before a visit, use [Google Search Console](/docs/monitoring/search-console).
