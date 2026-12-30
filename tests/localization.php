<?php
declare(strict_types=1);

require __DIR__ . '/../src/Support/helpers.php';

$languages = available_languages();
if (detect_language('', 'fr-CA, de-AT,de;q=0.9,en;q=0.8', $languages) !== 'de') {
    throw new RuntimeException('A supported browser language was not detected.');
}
if (detect_language('de', 'en-US,en;q=0.9', $languages) !== 'de') {
    throw new RuntimeException('A saved language preference must take precedence over the browser.');
}
if (detect_language('fr', 'fr-FR,fr;q=0.9', $languages) !== 'en') {
    throw new RuntimeException('Unsupported languages must fall back to English.');
}
if (detect_language('', 'pt-BR,pt;q=0.9', ['en' => [], 'pt-br' => []]) !== 'pt-br') {
    throw new RuntimeException('Additional regional language catalogs must be selectable.');
}
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-DE,de;q=0.9,en;q=0.8';
if (current_language() !== 'de') {
    throw new RuntimeException('The current language must use the browser preference.');
}
if (translate('Search') !== 'Suchen') {
    throw new RuntimeException('The selected language catalog was not applied.');
}
if (!isset($languages['en'], $languages['de'])) {
    throw new RuntimeException('The base and German catalogs must be available.');
}
if (translate('An untranslated value') !== 'An untranslated value') {
    throw new RuntimeException('Untranslated strings must fall back to their source text.');
}

echo "Localization tests passed.\n";
