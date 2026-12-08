<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Captcha;
use Inklet\Services\UnderAttack;
use RuntimeException;

final class UnderAttackController {
    public function challenge(): void {
        if (!UnderAttack::isActive()) {
            header('Location: /');
            return;
        }
        header('Cache-Control: no-store');
        $this->renderChallenge();
    }

    public function verify(): void {
        if (!UnderAttack::isActive()) {
            header('Location: /');
            return;
        }
        Security::verifyCsrf();
        try {
            $valid = Captcha::verify('under_attack');
        } catch (RuntimeException $error) {
            error_log('Inklet Under Attack CAPTCHA verification failed (' . get_class($error) . ').');
            $valid = false;
        }
        if (!$valid) {
            http_response_code(422);
            header('Cache-Control: no-store');
            $this->renderChallenge('The CAPTCHA check failed. Please try again.');
            return;
        }
        UnderAttack::issueCookie();
        header('Cache-Control: no-store');
        header('Location: ' . UnderAttack::returnTo(), true, 303);
    }

    private function renderChallenge(?string $error = null): void {
        View::render('under_attack', [
            'captcha' => [
                'provider' => Captcha::provider(),
                'endpoint' => Captcha::capWidgetEndpoint(),
                'assets_base' => Captcha::capAssetsBase(),
                'widget_script_url' => Captcha::capWidgetScriptUrl(),
                'site_key' => Captcha::siteKey(),
            ],
            'challenge' => Captcha::challenge('under_attack'),
            'error' => $error,
        ]);
    }
}
