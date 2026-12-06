<?php
declare(strict_types=1);
?>
<article>
    <h1>Writing Instructions</h1>
    <p>Posts are written in the editor using Markdown. The live preview appears next to the editor and can be shown or hidden. HTML is cleaned up: Only the image and text format tags listed below are allowed; any attributes and scripts are removed.</p>
    <h2>Headings and Text</h2>
    <pre><code># Headings 1
## Headings 2

A normal paragraph. Leave a blank line for a new paragraph.

*kursiv* und **bold** und ~~crossed out~~</code></pre>
    <h2>Lists and Quotes</h2>
    <pre><code>- First point
- Second point

1. First step
2. Second step

&gt; An indented quote</code></pre>
    <h2>Links and Code</h2>
    <pre><code>[Inklet](https://example.org)

`$variable = true;`

```php
echo "Code is displayed as code";
```</code></pre>
    <h2>Images</h2>
    <p>Markdown images can point to external HTTPS images or to images under "Settings → Blog Design":</p>
    <pre><code>![Description](https://example.org/image.jpg)
![Uploaded image](/media/FILENAME)</code></pre>
    <p>Alternatively, a restricted HTML image is possible. Only source, alternative text, and title are allowed; Event and style attributes are removed:</p>
    <pre><code>&lt;img src="https://example.org/image.jpg" alt="Description"&gt;</code></pre>
    <p>Uploaded images are publicly displayed. Insecure sources such as <code>javascript:</code> and non-HTTPS external images are blocked.</p>
    <h2>Inline formatting</h2>
    <pre><code>H&lt;sub&gt;2&lt;/sub&gt;O, x&lt;sup&gt;2&lt;/sup&gt; and &lt;ins&gt;underlined text&lt;/ins&gt;</code></pre>
    <p>Only supported for this purpose <code>&lt;sub&gt;</code>, <code>&lt;sup&gt;</code> and <code>&lt;ins&gt;</code> without HTML attributes.</p>
    <p>In the editor, you can also attach up to four media directly to a post. Mastodon receives these attachments upon publishing; OGG audio is embedded as an audio file.</p>
    <h2>Publish article</h2>
    <ol>
        <li>Choose a meaningful title. This will automatically generate the post address.</li>
        <li>The excerpt is optional and appears in overviews and feeds.</li>
        <li>Enter up to ten tags in the separate tag field; separate them with commas.</li>
        <li>Save the post as a draft or select "Published".</li>
    </ol>
    <p>Markdown is written in the content field. Tags and excerpts belong in their own fields and are not inserted into the Markdown text.</p>
    <p><a class="button" href="/editor">To the editor</a></p>
</article>
