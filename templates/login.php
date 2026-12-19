<?php
declare(strict_types=1);
?>
<div class="login-page">
    <h1>Welcome back</h1>
    <p class="login-page__intro">Choose how you want to sign in to your account.</p>
    <?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
    <div class="login-options">
        <section class="login-method login-method--password" aria-labelledby="password-login-title">
            <div class="login-method__heading">
                <span class="login-method__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="10" width="16" height="11" rx="2"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>
                    </svg>
                </span>
                <div>
                    <p class="login-method__eyebrow">EMAIL OR USERNAME</p>
                    <h2 id="password-login-title">Sign in with password</h2>
                </div>
            </div>
            <p class="login-method__description">Enter your account details to continue.</p>
            <form id="login-form" method="post">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <label for="identity">Email or username</label>
                <input id="identity" type="text" name="email" required autocomplete="username">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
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
                <p><button type="submit">Log in</button></p>
            </form>
        </section>
        <section class="login-method login-method--passkey passkey-login" id="passkey-login" aria-labelledby="passkey-login-title" hidden>
            <div class="login-method__heading">
                <span class="login-method__icon" aria-hidden="true">
                    <svg viewBox="0 0 512 512"><path fill="currentColor" d="M243.6 37.3c8-3.4 17-3.4 25 0l176.7 75c11.3 4.8 18.9 15.5 18.8 27.6-.5 94-39.4 259.8-195.5 334.5-7.9 3.8-17.2 3.8-25.1 0-156.1-74.7-195-240.4-195.4-334.5-.1-12.1 7.5-22.8 18.8-27.6l176.7-75zM281.1 7.8c-16-6.8-34-6.8-50 0L54.3 82.8c-22 9.3-38.4 31-38.3 57.2 .5 99.2 41.3 280.7 213.6 363.2 16.7 8 36.1 8 52.8 0 172.4-82.5 213.2-264 213.6-363.2 .1-26.2-16.3-47.9-38.3-57.2L281.1 7.8zM256 184a24 24 0 1 1 0 48 24 24 0 1 1 0-48zm56 24c0-30.9-25.1-56-56-56s-56 25.1-56 56c0 25.4 16.9 46.8 40 53.7l0 74.3c0 8.8 7.2 16 16 16s16-7.2 16-16l0-74.3c23.1-6.9 40-28.3 40-53.7z"/></svg>
                </span>
                <div>
                    <p class="login-method__eyebrow">FAST &amp; SECURE</p>
                    <h2 id="passkey-login-title">Sign in with a passkey</h2>
                </div>
            </div>
            <p class="login-method__description">Use a passkey saved on this device or your security key. No password needed.</p>
            <label class="toggle-option login-method__remember">
                <input id="passkey-remember-me" class="toggle-switch" type="checkbox" name="passkey_remember_me" value="1">
                <span>Stay logged in for 30 days</span>
            </label>
            <button id="passkey-login-button" type="button" hidden>
                <svg viewBox="0 0 512 512"><path fill="currentColor" d="M243.6 37.3c8-3.4 17-3.4 25 0l176.7 75c11.3 4.8 18.9 15.5 18.8 27.6-.5 94-39.4 259.8-195.5 334.5-7.9 3.8-17.2 3.8-25.1 0-156.1-74.7-195-240.4-195.4-334.5-.1-12.1 7.5-22.8 18.8-27.6l176.7-75zM281.1 7.8c-16-6.8-34-6.8-50 0L54.3 82.8c-22 9.3-38.4 31-38.3 57.2 .5 99.2 41.3 280.7 213.6 363.2 16.7 8 36.1 8 52.8 0 172.4-82.5 213.2-264 213.6-363.2 .1-26.2-16.3-47.9-38.3-57.2L281.1 7.8zM256 184a24 24 0 1 1 0 48 24 24 0 1 1 0-48zm56 24c0-30.9-25.1-56-56-56s-56 25.1-56 56c0 25.4 16.9 46.8 40 53.7l0 74.3c0 8.8 7.2 16 16 16s16-7.2 16-16l0-74.3c23.1-6.9 40-28.3 40-53.7z"/></svg>
                <span>Continue with passkey</span>
            </button>
            <p class="login-method__note">Your device may ask for your fingerprint, face, or screen lock.</p>
        </section>
    </div>
    <p class="login-page__links"><a href="/forgot-password">Forgot password?</a><span aria-hidden="true">·</span><a href="/resend-confirmation">Resend confirmation email</a></p>
</div>