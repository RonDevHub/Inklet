<?php
declare(strict_types=1);
?>
<article>
    <h1>Writing Instructions</h1>
    <p>Posts and blog signatures are written in Markdown. A subtle live word count appears in the writing pane; you can set an optional word goal for each post under <strong>Settings → Blog Design</strong>. You can show the live preview and switch between light and soft dark editor themes. HTML is sanitized: only the image and text-formatting tags listed below are allowed; all attributes and scripts are removed.</p>
    <h2>Headings and Text</h2>
    <pre><code># Überschrift 1
## Überschrift 2

Ein normaler Absatz. Für einen neuen Absatz eine Leerzeile lassen.

*kursiv*, **fett**, ++unterstrichen++ und ~~durchgestrichen~~</code></pre>
    <h2>Lists and Quotes</h2>
    <pre><code>- Erster Punkt
- Zweiter Punkt

1. Erster Schritt
2. Zweiter Schritt

&gt; Ein eingerücktes Zitat</code></pre>
    <p>Use task lists for clickable checkboxes. Press Enter at the end of a list item to continue; press Enter on an empty item to leave the list.</p>
    <pre><code>- [ ] Offene Aufgabe
- [x] Abgeschlossene Aufgabe</code></pre>
    <h2>Links and Code</h2>
    <pre><code>[Inklet](https://example.org)

`$variable = true;`

```php
echo "Code wird als Code angezeigt";
```</code></pre>
    <p>Write hashtags directly in a paragraph, for example <code>#WriteFreely</code>. They are linked to their hashtag page and automatically added to the post's tags and the editor's previously used hashtags. Hashtags inside code or link text are left unchanged.</p>
    <h2>Footnotes</h2>
    <pre><code>Ein Satz mit einer Fußnote[^source].

[^source]: Der Fußnotentext kann **Markdown** und [Links](https://example.org) verwenden.</code></pre>
    <p>Footnotes are numbered automatically and include links back to each reference. They appear at the end of the post by default. Blog owners can enable side notes on wide screens under <strong>Settings → Blog Design</strong>; on smaller screens they remain at the end.</p>
    <h2>Sources and citations</h2>
    <pre><code>Eine Aussage kann eine Quelle zitieren[@weber2024]. Eine Quelle kann auch nur im Literaturverzeichnis erscheinen.

[@weber2024]: Max Weber, **Wirtschaft und Gesellschaft**, [Verlag](https://example.org)
[@other2021]: Anna Müller, *Eine weitere Quelle*, 2021</code></pre>
    <p>Every source definition appears in the automatically generated “Sources” section, whether or not it is cited in the text. In-text citations are numbered and link to their entries; repeated citations link to the same entry. Source descriptions support Markdown formatting and links.</p>
    <h2>Images</h2>
    <p>Markdown images can point to external HTTPS images or to images under "Settings → Blog Design":</p>
    <pre><code>![Beschreibung](https://example.org/image.jpg)
![Hochgeladenes Bild](/media/FILENAME)
![Bild mit Abmessungen](/media/FILENAME =640x360)
![Prozentuale Breite](/media/FILENAME =50%)</code></pre>
    <p>Images support optional dimensions in the image destination, including external HTTPS images: <code>=640x360</code> sets width and height in pixels, <code>=640</code> sets width, <code>=x360</code> sets height, and <code>=50%</code> sets width as a percentage. Pixel dimensions are limited to 5,000 and percentages to 1-100%. For example: <code>![External](https://example.org/image.jpg =25)</code>.</p>
    <p>Alternatively, you can use a restricted HTML image. Only the source, alternative text, title, and validated dimensions are allowed; event-handler and style attributes are removed:</p>
    <pre><code>&lt;img src="https://example.org/image.jpg" alt="Beschreibung"&gt;</code></pre>
    <p>Uploaded images are publicly displayed. Insecure sources such as <code>javascript:</code> and non-HTTPS external images are blocked.</p>
    <h2>Inline formatting</h2>
    <pre><code>H&lt;sub&gt;2&lt;/sub&gt;O, x&lt;sup&gt;2&lt;/sup&gt; und &lt;ins&gt;unterstrichener Text&lt;/ins&gt;

![Bild mit Abmessungen](/media/FILENAME =10%)
![Öffentliches statisches Bild](/image/image.png =10%)
[Ein Link](https://example.org)</code></pre>
    <p>Blog signatures support the same formatting, links, images, line breaks, and sanitized HTML such as <code>&lt;span&gt;</code> and <code>&lt;div&gt;</code>. Unclosed tags are automatically closed at the end of the signature.</p>
    <p>For public static images, use an image file under <code>public/image/</code> and refer to it with a root-relative path such as <code>/image/image.png</code>. Uploaded images continue to use their <code>/media/</code> paths.</p>
    <p>Use the paperclip menu in the editor to upload up to four media files (10 MB each, 25 MB total). The Docker image includes GD with WebP support, so JPEG and PNG images are converted when WebP is smaller. GIF animations are converted to animated WebP when Imagick supports WebP. Otherwise, or when conversion would increase the file size, the original is kept and the editor reports that. A subtle progress bar shows transfer and conversion activity. Uploads are available immediately, inserted at the current cursor position, and shown with a working media link. Use the trash icon to delete an attachment immediately. Images appear inline and OGG audio is embedded as an audio player. Mastodon receives these attachments upon publishing.</p>
    <h2>Publish article</h2>
    <ol>
        <li>Start writing. The first Markdown heading in the range <code>#</code>–<code>####</code> becomes the title and keeps its heading level in the article. Without one, the title is "Untitled". You can set a separate title in the post options.</li>
        <li>Place the marker <code>&lt;!--more--&gt;</code> in the text to end the overview there. Without it, the full post appears in overviews. Existing separate excerpts remain available in the post options and are used when there is no marker.</li>
        <li>Optionally choose previously used tags or enter up to ten tags, separated by commas, under post options.</li>
        <li>Save the post as a draft or publish it. Local caching lasts only for the current browser session and does not replace saving.</li>
    </ol>
    <p>The post address stays the same when you edit a title. The marker is ignored inside code blocks and inline code.</p>
    <p><a class="button" href="/editor">To the editor</a></p>
</article>
