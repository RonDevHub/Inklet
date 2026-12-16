<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\EmailChange;

final class EmailChangeController {
    public function confirm(): void {
        $token = is_string($_POST['token'] ?? null)
            ? $_POST['token']
            : (is_string($_GET['token'] ?? null) ? $_GET['token'] : '');
        $result = null;
        $email = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $result = EmailChange::confirm($token);
        } else {
            $details = EmailChange::detailsForToken($token);
            if ($details === null) {
                $result = 'invalid';
            } else {
                $email = $details['email'];
            }
        }

        View::render('email_change_confirmation', compact('email', 'result', 'token'));
    }
}
