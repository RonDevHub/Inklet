<?php
declare(strict_types=1);
?>
<h1>Security check</h1>
<p>Complete the CAPTCHA to continue to the requested page.</p>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<form method="post" action="/under-attack/verify">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <?php if ($captcha['provider'] === 'turnstile'): ?>
        <div class="cf-turnstile" data-sitekey="<?= \Inklet\Core\Security::e($captcha['site_key']) ?>"></div>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php elseif ($captcha['provider'] === 'hcaptcha'): ?>
        <div class="h-captcha" data-sitekey="<?= \Inklet\Core\Security::e($captcha['site_key']) ?>"></div>
        <script src="https://js.hcaptcha.com/1/api.js" async defer></script>
    <?php elseif ($captcha['provider'] === 'cap'): ?>
        <cap-widget data-cap-api-endpoint="<?= \Inklet\Core\Security::e($captcha['endpoint']) ?>"></cap-widget>
        <script src="/assets/js/cap-widget-init.js" data-csp-nonce="<?= \Inklet\Core\Security::e((string)($_SERVER['INKLET_CAPTCHA_SCRIPT_NONCE'] ?? '')) ?>" data-cap-assets-base="<?= \Inklet\Core\Security::e($captcha['assets_base']) ?>" defer></script>
        <script src="<?= \Inklet\Core\Security::e($captcha['widget_script_url']) ?>" defer></script>
    <?php elseif ($captcha['provider'] === 'self_hosted' && !empty($challenge)): ?>
        <label for="captcha_answer">Security question: <?= \Inklet\Core\Security::e($challenge['question']) ?></label>
        <input type="hidden" name="captcha_nonce" value="<?= \Inklet\Core\Security::e($challenge['nonce']) ?>">
        <input id="captcha_answer" type="number" name="captcha_answer" min="4" max="18" required inputmode="numeric">
    <?php endif; ?>
    <p><button>Continue</button></p>
</form>
