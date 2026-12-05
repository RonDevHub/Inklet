<?php
declare(strict_types=1);
?>
<article>
    <h1>Schreibanleitung</h1>
    <p>Beiträge werden im Editor mit Markdown verfasst. Die Live-Vorschau erscheint neben dem Editor und lässt sich ein- und ausblenden. HTML wird bereinigt: Nur die unten genannten Bild- und Textformat-Tags sind erlaubt; beliebige Attribute und Skripte werden entfernt.</p>
    <h2>Überschriften und Text</h2>
    <pre><code># Überschrift 1
## Überschrift 2

Ein normaler Absatz. Für einen neuen Absatz eine Leerzeile lassen.

*kursiv* und **fett** und ~~durchgestrichen~~</code></pre>
    <h2>Listen und Zitate</h2>
    <pre><code>- Erster Punkt
- Zweiter Punkt

1. Erster Schritt
2. Zweiter Schritt

&gt; Ein eingerücktes Zitat</code></pre>
    <h2>Links und Code</h2>
    <pre><code>[Inklet](https://example.org)

`$variable = true;`

```php
echo "Code wird als Code angezeigt";
```</code></pre>
    <h2>Bilder</h2>
    <p>Markdown-Bilder können auf externe HTTPS-Bilder oder auf Bilder unter „Einstellungen → Blog-Design“ zeigen:</p>
    <pre><code>![Beschreibung](https://example.org/bild.jpg)
![Hochgeladenes Bild](/media/DATEINAME)</code></pre>
    <p>Alternativ ist ein eingeschränktes HTML-Bild möglich. Erlaubt sind nur Quelle, Alternativtext und Titel; Ereignis- und Stilattribute werden entfernt:</p>
    <pre><code>&lt;img src="https://example.org/bild.jpg" alt="Beschreibung"&gt;</code></pre>
    <p>Hochgeladene Bilder werden öffentlich ausgeliefert. Unsichere Quellen wie <code>javascript:</code> und nicht-HTTPS externe Bilder werden blockiert.</p>
    <h2>Inline-Formatierung</h2>
    <pre><code>H&lt;sub&gt;2&lt;/sub&gt;O, x&lt;sup&gt;2&lt;/sup&gt; und &lt;ins&gt;unterstrichener Text&lt;/ins&gt;</code></pre>
    <p>Unterstützt werden dafür nur <code>&lt;sub&gt;</code>, <code>&lt;sup&gt;</code> und <code>&lt;ins&gt;</code> ohne HTML-Attribute.</p>
    <p>Im Editor kannst du außerdem bis zu vier Medien direkt an einen Beitrag anhängen. Mastodon erhält diese Anhänge beim Veröffentlichen; OGG-Audio wird als Audiodatei eingebettet.</p>
    <h2>Beitrag veröffentlichen</h2>
    <ol>
        <li>Wähle einen aussagekräftigen Titel. Daraus wird automatisch die Beitragsadresse erzeugt.</li>
        <li>Der Auszug ist optional und erscheint in Übersichten und Feeds.</li>
        <li>Trage bis zu zehn Tags in das separate Tag-Feld ein; trenne sie durch Kommas.</li>
        <li>Speichere den Beitrag als Entwurf oder wähle „Veröffentlicht“.</li>
    </ol>
    <p>Markdown wird im Inhaltsfeld geschrieben. Tags und Auszug gehören in ihre eigenen Felder und werden nicht in den Markdown-Text eingefügt.</p>
    <p><a class="button" href="/editor">Zum Editor</a></p>
</article>
