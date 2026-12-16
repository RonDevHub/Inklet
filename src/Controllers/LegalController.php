<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Markdown;
use Inklet\Core\View;
use Inklet\Services\ErrorPages;

final class LegalController {
    private const PAGES = [
        'privacy' => ['setting' => 'legal_privacy', 'title' => 'Privacy policy'],
        'imprint' => ['setting' => 'legal_imprint', 'title' => 'Imprint'],
        'blogging-rules' => ['setting' => 'blogging_rules', 'title' => 'Blogging rules'],
    ];

    public function show(string $slug): void {
        if (!isset(self::PAGES[$slug])) {
            ErrorPages::render('page-not-found');
            return;
        }
        $page = self::PAGES[$slug];
        $content = setting($page['setting']);
        if (trim($content) === '') {
            ErrorPages::render('page-not-found');
            return;
        }

        View::render('legal_page', [
            'title' => $page['title'],
            'legalBodyHtml' => Markdown::render($content),
        ]);
    }
}
