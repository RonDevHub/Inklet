<?php
declare(strict_types=1);
?>
<h1>Beiträge importieren und exportieren</h1>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (isset($result)): ?>
    <p><?= (int)$result['imported'] ?> Beiträge importiert; <?= (int)$result['skipped'] ?> bereits vorhandene Beiträge übersprungen.</p>
<?php endif; ?>
<h2>Inklet-Export</h2>
<p>Der Export enthält deine Beiträge, Entwürfe, Tags und zugehörige hochgeladene Medien. Er enthält auch nicht öffentliche Entwürfe und sollte vertraulich aufbewahrt werden. Blog-Einstellungen und externe Bilder sind nicht enthalten.</p>
<p><a class="button" href="/dashboard/export">Beiträge exportieren</a></p>
<h2>Beiträge importieren</h2>
<p>Unterstützt werden Inklet-JSON-Exporte und WriteFreely-CSV. Bereits importierte Beiträge werden übersprungen; bestehende Beiträge werden nicht überschrieben. Importierte Beiträge werden nicht automatisch an Mastodon gesendet.</p>
<p>WriteFreely-CSV enthält keinen ausdrücklichen Veröffentlichungsstatus: Einträge mit Blog und Slug werden veröffentlicht, Einträge ohne diese Angaben als Entwurf übernommen. Private Blog-Einstellungen sind in der CSV nicht enthalten; prüfe vor dem Import, ob diese Zuordnung für deine Datei passt. Der Slug aus der CSV wird übernommen und bei Bedarf normalisiert oder bei Kollision ergänzt. Die erste Zeile des Inhalts wird ohne Markdown-Formatierung zum Titel, der Rest bleibt Markdown; <code>\n</code> wird als Zeilenumbruch gelesen. Falls die erste Zeile leer ist, wird der CSV-Titel oder eine Ersatzbezeichnung verwendet. Hat der Inhalt keinen Text nach der ersten Zeile, bleibt er vollständig erhalten. Extern verlinkte Bilder bleiben Links und werden nicht heruntergeladen.</p>
<form method="post" action="/dashboard/import" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="transfer-format">Dateiformat</label>
    <select id="transfer-format" name="format">
        <option value="inklet">Inklet-Export (JSON)</option>
        <option value="writefreely">WriteFreely-Export (CSV)</option>
    </select>
    <label for="transfer-file">Datei (maximal 50 MB; zusätzlich gelten die PHP-Uploadlimits)</label>
    <input id="transfer-file" name="file" type="file" accept=".json,.csv,application/json,text/csv" required>
    <button>Beiträge importieren</button>
</form>
<p><a href="/dashboard">Zurück zum Dashboard</a></p>
