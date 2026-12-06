<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\View;

final class HelpController {
    public function writingGuide(): void {
        View::render('writing_guide');
    }
}
