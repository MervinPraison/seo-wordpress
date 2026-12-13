# RSS feed customization

Add attribution, a link to the original post or a featured image for people who read your posts in a feed reader.

```diagram
type: flow
label: How a post gains attribution in a feed reader
numbered: true
steps:
  - title: Feed settings
    description: Select before- or after-content text in the Advanced Mode RSS settings.
  - title: Post values
    description: Site and post placeholders expand for each item. The featured-image switch is independent.
  - title: Feed item
    description: Inspect a recent entry in the site's posts feed and open the resulting source link.
```

<Steps>
<Step title="Open RSS settings">

Switch AISEO to **Advanced Mode**. Open **Settings → Search Appearance → RSS feed**.

</Step>
<Step title="Set the attribution">

Enable **Add text before or after each post in the RSS feed**. Put this example in the after-content field and save.

```text
First published on %site_name%: %post_url%
```

</Step>
<Step title="Check a feed item">

Open the site's posts feed, usually `/feed/`, and locate a recent item. Check its content in the raw feed or a feed reader. The placeholders should expand to your site name and post URL.

</Step>
</Steps>

The plugin can also use the post’s SEO title, description and canonical link in its feed entry.

<AccordionGroup>
<Accordion title="How do I include a featured image as well?">

The featured-image switch works independently of the attribution text.

- Assign a featured image to a published post.
- Enable **Include featured images in RSS items and Media RSS**.
- Find that post in the posts feed and check the image URL.

</Accordion>
</AccordionGroup>
