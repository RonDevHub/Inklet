<?php
declare(strict_types=1);
?>
<h1>Importing and exporting posts</h1>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (isset($result)): ?>
    <p data-toast="success"><?= (int)$result['imported'] ?> posts imported; <?= (int)$result['skipped'] ?> already existing posts were skipped.</p>
<?php endif; ?>
<h2>Inklet-Export</h2>
<p>The export includes your posts, drafts, tags, and related uploaded media. It also contains non-public drafts and should be kept confidential. Blog settings and external images are not included.</p>
<p><a class="button" href="/dashboard/export">Export posts</a></p>
<h2>Importing posts</h2>
<p>Inlet JSON exports and WriteFreely CSV are supported. Already imported contributions are skipped; existing contributions are not overwritten. Imported contributions are not automatically sent to Mastodon.</p>
<p>WriteFreely-CSV does not contain an explicit publishing status: entries with blog and slug are published, entries without this information are adopted as drafts. Private blog settings are not included in the CSV; check before import whether this mapping fits your file. The slug from the CSV is taken and normalized or supplemented if needed. The first line of content becomes the title without markdown formatting, the rest remains markdown; <code>\n</code> is read as a line break. If the first line is empty, the CSV title or a replacement label is used. If the content has no text after the first line, it remains intact. Externally linked images remain links and are not downloaded.</p>
<form method="post" action="/dashboard/import" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="transfer-format">file format</label>
    <select id="transfer-format" name="format">
        <option value="inklet">Inklet-Export (JSON)</option>
        <option value="writefreely">WriteFreely-Export (CSV)</option>
    </select>
    <label for="transfer-file">File (maximum 50 MB; additional PHP upload limits apply))</label>
    <input id="transfer-file" name="file" type="file" accept=".json,.csv,application/json,text/csv" required>
    <button>Importing posts</button>
</form>
<p><a href="/dashboard">Back to dashboard</a></p>
