<?php
declare(strict_types=1);
?>
<h1>Log in</h1>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<form method="post">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="identity">Email or username</label><input id="identity" type="text" name="email" required autocomplete="username">
    <label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password">
    <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="remember_me" value="1"><span>Stay logged in for 30 days</span></label>
    <?php if (!empty($captcha['enabled'])): ?>
        <?php if ($captcha['provider'] === 'turnstile'): ?>
            <div class="cf-turnstile" data-sitekey="<?= \Inklet\Core\Security::e($captcha['site_key']) ?>"></div>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <?php elseif ($captcha['provider'] === 'hcaptcha'): ?>
            <div class="h-captcha" data-sitekey="<?= \Inklet\Core\Security::e($captcha['site_key']) ?>"></div>
            <script src="https://js.hcaptcha.com/1/api.js" async defer></script>
        <?php elseif ($captcha['provider'] === 'cap'): ?>
            <cap-widget data-cap-api-endpoint="<?= \Inklet\Core\Security::e($captcha['cap_endpoint']) ?>"></cap-widget>
            <script src="/assets/js/cap-widget-init.js" data-csp-nonce="<?= \Inklet\Core\Security::e((string)($_SERVER['INKLET_CAPTCHA_SCRIPT_NONCE'] ?? '')) ?>" data-cap-assets-base="<?= \Inklet\Core\Security::e($captcha['cap_assets_base']) ?>" defer></script>
            <script src="<?= \Inklet\Core\Security::e($captcha['cap_widget_script_url']) ?>" defer></script>
        <?php elseif ($captcha['provider'] === 'self_hosted' && !empty($captcha['challenge'])): ?>
            <label for="captcha_answer">Security question: <?= \Inklet\Core\Security::e($captcha['challenge']['question']) ?></label>
            <input type="hidden" name="captcha_nonce" value="<?= \Inklet\Core\Security::e($captcha['challenge']['nonce']) ?>">
            <input id="captcha_answer" type="number" name="captcha_answer" min="4" max="18" required inputmode="numeric">
        <?php endif; ?>
    <?php endif; ?>
    <p><button>Log in</button></p>
</form>
<p><a href="/forgot-password">Forgot password?</a> · <a href="/resend-confirmation">Resend confirmation email</a></p>