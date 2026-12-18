<?php
declare(strict_types=1);
?>
<h1>Create a blog</h1>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<form method="post">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="blog_name">Blogname</label><input id="blog_name" name="blog_name" required maxlength="120">
    <label for="username">Username (3-30 characters)</label><input id="username" name="username" required minlength="3" maxlength="30" pattern="[a-zA-Z0-9][a-zA-Z0-9._-]{2,29}" autocomplete="username">
    <label for="email">E-Mail</label><input id="email" type="email" name="email" required maxlength="254">
    <label for="password">Password (at least 12 characters)</label><input id="password" type="password" name="password" minlength="12" required autocomplete="new-password">
    <?php if (!empty($bloggingRulesConfigured)): ?>
        <input type="hidden" name="blogging_rules_hash" value="<?= \Inklet\Core\Security::e($bloggingRulesHash ?? '') ?>">
        <label class="toggle-option">
            <input class="toggle-switch" type="checkbox" name="accept_blog_rules" value="1" required>
            <span>I have read and agree to the <a href="/legal/blogging-rules" target="_blank" rel="noopener noreferrer">blogging rules</a>.</span>
        </label>
    <?php endif; ?>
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
    <p><button>Register</button></p>
</form>