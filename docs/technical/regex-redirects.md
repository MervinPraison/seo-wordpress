# Redirect a group of URLs with one rule

Use a regular expression when a family of old URLs shares a predictable pattern and all matches should go to the same destination.

1. Open **AISEO → Technical SEO → Redirects Manager**.
2. Enter a pattern such as `^/old-guides/[0-9]+/?$` in **From URL**. Turn on **From URL is a regular expression**.
3. Enter one fixed **To URL**, select the status, and save.
4. Test a matching path such as `/old-guides/42/` and a path that should stay untouched, such as `/old-guides/about/`. Check the initial status and destination before trying a broader pattern.

Exact manager rules take precedence over regex rules. Use [CSV import](redirect-csv.md) when the old URLs each need their own destination.
