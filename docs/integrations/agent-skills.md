# Agent Skills discovery

Let an assistant answer “What are the three latest posts on this site?” with links readers can verify. The public guide uses anonymous, read-only requests.

```diagram
type: flow
label: From a question to a citation
steps:
  - title: Find the index
    description: Read the site’s skill list and select read-public-posts.
  - title: Verify the guide
    description: Compare the downloaded Markdown with the SHA-256 digest in the index.
  - title: Cite the articles
    description: Fetch recent titles and URLs, open the source pages and cite them.
```

## Try it signed out

<Steps>
<Step title="Enable the public API">

Follow [Public API and MCP tools](/docs/integrations/public-api). Leave it off on a private site. Confirm that anonymous access is appropriate and check your privacy policy.

</Step>
<Step title="Open the index">

Visit `/.well-known/agent-skills/index.json` under your WordPress home URL. Look for **read-public-posts**. The directory URL serves the same index when the path is free.

</Step>
<Step title="Check a real answer">

Follow the entry’s `url`. Try the posts request in the guide and compare each title and link to the public article. Fewer than three results can be correct when posts are excluded.

</Step>
</Steps>

## Verify the files

<Tabs>
<Tab title="Browser">

Open `/.well-known/agent-skills/read-public-posts/SKILL.md`. The **When to use this skill** section describes the task. The guide never needs login cookies or a provider key.

</Tab>
<Tab title="Terminal">

Replace the example URL with your site's home URL, including any subdirectory. Compare the hash to the part after `sha256:` in the index.

```sh
site=https://example.org
curl -fsS "$site/.well-known/agent-skills/index.json"
curl -fsS "$site/.well-known/agent-skills/read-public-posts/SKILL.md" | shasum -a 256
```

</Tab>
</Tabs>

<Accordion title="What if another plugin serves an index?">

Existing pages and custom routes take precedence. To leave the entire path to another provider, add this filter to your site plugin.

```php
add_filter( 'aiseo_public_skills_enabled', '__return_false' );
```

</Accordion>

<Accordion title="Why is the index missing or the digest different?">

Check the public API switch, search visibility and server rules for dot directories. Purge stale copies of both files. If a proxy rewrites Markdown or adds a banner, exclude these files from rewriting. Stop using the guide until its digest matches.

</Accordion>
