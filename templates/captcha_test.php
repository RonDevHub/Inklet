<?php
declare(strict_types=1);
?>
<h1>Test CAPTCHA service</h1>
<?php if ($success === true): ?><p data-toast="success">The server-side CAPTCHA check was successful.</p><?php endif; ?>
<?php if ($success === false): ?><p class="error" data-toast="error">The CAPTCHA check failed. Check key, site domain, and service status.</p><?php endif; ?>
<?php if ($provider === 'none'): ?>
    <p>No CAPTCHA service is configured. Select a provider in the admin settings and save it first.</p>
<?php else: ?>
    <p>Active provider: <?= \Inklet\Core\Security::e($provider) ?></p>
    <form method="post" action="/admin/captcha/test">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <?php if ($provider === 'turnstile'): ?>
            <div class="cf-turnstile" data-sitekey="<?= \Inklet\Core\Security::e($siteKey) ?>"></div>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <?php elseif ($provider === 'hcaptcha'): ?>
            <div class="h-captcha" data-sitekey="<?= \Inklet\Core\Security::e($siteKey) ?>"></div>
            <script src="https://js.hcaptcha.com/1/api.js" async defer></script>
        <?php elseif ($provider === 'cap' && !empty($capEndpoint) && !empty($capWidgetScriptUrl)): ?>
            <cap-widget data-cap-api-endpoint="<?= \Inklet\Core\Security::e($capEndpoint) ?>"></cap-widget>
            <script src="/assets/js/cap-widget-init.js" data-csp-nonce="<?= \Inklet\Core\Security::e((string)($_SERVER['INKLET_CAPTCHA_SCRIPT_NONCE'] ?? '')) ?>" data-cap-assets-base="<?= \Inklet\Core\Security::e($capAssetsBase) ?>" defer></script>
            <script src="<?= \Inklet\Core\Security::e($capWidgetScriptUrl) ?>" defer></script>
        <?php elseif ($provider === 'self_hosted' && !empty($challenge)): ?>
            <label for="captcha_answer">Security question: <?= \Inklet\Core\Security::e($challenge['question']) ?></label>
            <input type="hidden" name="captcha_nonce" value="<?= \Inklet\Core\Security::e($challenge['nonce']) ?>">
            <input id="captcha_answer" type="number" name="captcha_answer" min="4" max="18" required>
        <?php endif; ?>
        <p><button>Run check</button></p>
    </form>
<?php endif; ?>
