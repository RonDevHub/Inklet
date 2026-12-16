<?php
declare(strict_types=1);
?>
<article>
    <h1>Writing Instructions</h1>
    <p>Posts and blog signatures are written in Markdown. A subtle live word count appears in the writing pane; you can set an optional word goal for each post under <strong>Settings → Blog Design</strong>. You can show the live preview and switch between light and soft dark editor themes. HTML is sanitized: only the image and text-formatting tags listed below are allowed; all attributes and scripts are removed.</p>
    <h2>Headings and Text</h2>
    <pre><code># Heading 1
## Heading 2

A normal paragraph. Leave a blank line for a new paragraph.

*italic*, **bold**, ++underlined++, and ~~strikethrough~~</code></pre>
    <h2>Lists and Quotes</h2>
    <pre><code>- First point
- Second point

1. First step
2. Second step

&gt; An indented quote</code></pre>
    <p>Use task lists for clickable checkboxes. Press Enter at the end of a list item to continue; press Enter on an empty item to leave the list.</p>
    <pre><code>- [ ] An open task
- [x] A completed task</code></pre>
    <h2>Links and Code</h2>
    <pre><code>[Inklet](https://example.org)

`$variable = true;`

```php
echo "Code is displayed as code";
```</code></pre>
    <p>Write hashtags directly in a paragraph, for example <code>#WriteFreely</code>. They are linked to their hashtag page and automatically added to the post's tags and the editor's previously used hashtags. Hashtags inside code or link text are left unchanged.</p>
    <h2>Footnotes</h2>
    <pre><code>A sentence with a footnote[^source].

[^source]: The footnote text can use **Markdown** and [links](https://example.org).</code></pre>
    <p>Footnotes are numbered automatically and include links back to each reference. They appear at the end of the post by default. Blog owners can enable side notes on wide screens under <strong>Settings → Blog Design</strong>; on smaller screens they remain at the end.</p>
    <h2>Sources and citations</h2>
    <pre><code>A claim can cite a source[@weber2024]. A source can also appear only in the bibliography.

[@weber2024]: Max Weber, **Economy and Society**, [publisher](https://example.org)
[@other2021]: Anna Müller, *Another Source*, 2021</code></pre>
    <p>Every source definition appears in the automatically generated “Sources” section, whether or not it is cited in the text. In-text citations are numbered and link to their entries; repeated citations link to the same entry. Source descriptions support Markdown formatting and links.</p>
    <h2>Images</h2>
    <p>Markdown images can point to external HTTPS images or to images under "Settings → Blog Design":</p>
    <pre><code>![Description](https://example.org/image.jpg)
![Uploaded image](/media/FILENAME)
![Sized image](/media/FILENAME =640x360)
![Percentage width](/media/FILENAME =50%)</code></pre>
    <p>Images support optional dimensions in the image destination, including external HTTPS images: <code>=640x360</code> sets width and height in pixels, <code>=640</code> sets width, <code>=x360</code> sets height, and <code>=50%</code> sets width as a percentage. Pixel dimensions are limited to 5,000 and percentages to 1-100%. For example: <code>![External](https://example.org/image.jpg =25)</code>.</p>
    <p>Alternatively, you can use a restricted HTML image. Only the source, alternative text, title, and validated dimensions are allowed; event-handler and style attributes are removed:</p>
    <pre><code>&lt;img src="https://example.org/image.jpg" alt="Description"&gt;</code></pre>
    <p>Uploaded images are publicly displayed. Insecure sources such as <code>javascript:</code> and non-HTTPS external images are blocked.</p>
    <h2>Inline formatting</h2>
    <pre><code>H&lt;sub&gt;2&lt;/sub&gt;O, x&lt;sup&gt;2&lt;/sup&gt; and &lt;ins&gt;underlined text&lt;/ins&gt;

![Sized image](/media/FILENAME =10%)
![Public static image](/image/image.png =10%)
[A link](https://example.org)</code></pre>
    <p>Blog signatures support the same formatting, links, images, line breaks, and sanitized HTML such as <code>&lt;span&gt;</code> and <code>&lt;div&gt;</code>. Unclosed tags are automatically closed at the end of the signature.</p>
    <p>For public static images, use an image file under <code>public/image/</code> and refer to it with a root-relative path such as <code>/image/image.png</code>. Uploaded images continue to use their <code>/media/</code> paths.</p>
    <p>Use the paperclip menu in the editor to upload up to four media files (10 MB each, 25 MB total). The Docker image includes GD with WebP support, so JPEG and PNG images are converted when WebP is smaller. GIF animations are converted to animated WebP when Imagick supports WebP. Otherwise, or when conversion would increase the file size, the original is kept and the editor reports that. A subtle progress bar shows transfer and conversion activity. Uploads are available immediately, inserted at the current cursor position, and shown with a working media link. Use the trash icon to delete an attachment immediately. Images appear inline and OGG audio is embedded as an audio player. Mastodon receives these attachments upon publishing.</p>
    <h2>Publish article</h2>
    <ol>
        <li>Start writing. The first Markdown heading from <code>#</code> to <code>####</code> becomes the title and keeps its heading level in the article. Without one, the title is "Untitled". You can set a separate title in the post options.</li>
        <li>Put <code>&lt;!--more--&gt;</code> in the text to end the overview there. Without it, the full post appears in overviews. Existing separate excerpts remain available in the post options and are used when there is no marker.</li>
        <li>Optionally choose previously used tags or enter up to ten tags, separated by commas, under post options.</li>
        <li>Save the post as a draft or publish it. Local caching lasts only for the current browser session and does not replace saving.</li>
    </ol>
    <p>The post address stays the same when you edit a title. The marker is ignored inside code blocks and inline code.</p>
    <p><a class="button" href="/editor">To the editor</a></p>
</article>
