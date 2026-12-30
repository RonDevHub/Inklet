<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/Support/helpers.php';
ob_start();

use Inklet\Core\Markdown;
use Inklet\Core\ContentSecurityPolicy;
use Inklet\Core\Security;
use Inklet\Core\Database;
use Inklet\Core\App;
use Inklet\Core\Env;
use Inklet\Core\Migrator;
use Inklet\Controllers\BlogSettingsController;
use Inklet\Controllers\AdminController;
use Inklet\Controllers\BlogController;
use Inklet\Controllers\BlueskyAccountsController;
use Inklet\Controllers\LegalController;
use Inklet\Controllers\DashboardController;
use Inklet\Controllers\AuthController;
use Inklet\Controllers\InstallController;
use Inklet\Controllers\CommunityAdminController;
use Inklet\Controllers\CommunityController;
use Inklet\Controllers\MaintenanceController;
use Inklet\Controllers\ReactionController;
use Inklet\Services\Mastodon;
use Inklet\Services\MastodonOutbox;
use Inklet\Services\Bluesky;
use Inklet\Services\BlueskyOutbox;
use Inklet\Services\Klipy;
use Inklet\Services\PostScheduler;
use Inklet\Services\MediaUploadException;
use Inklet\Services\Reactions;
use Inklet\Services\MediaUploads;
use Inklet\Services\Captcha;
use Inklet\Services\DraftSharing;
use Inklet\Services\UnderAttack;
use Inklet\Services\PostTransfer;
use Inklet\Services\RememberMe;
use Inklet\Services\Totp;
use Inklet\Services\Maintenance;
use Inklet\Services\WritingActivity;
use Inklet\Services\BlogCustomCss;
use Inklet\Services\EmailChange;
use Inklet\Services\BlogContext;
use Inklet\Services\Community;
use Inklet\Services\BlogEntitlements;
use Inklet\Services\BlogReach;
use Inklet\Services\BlogVisibility;
use Inklet\Services\Passkeys;

function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: " . $message . PHP_EOL;
}

$layoutCss = file_get_contents(dirname(__DIR__) . '/public/assets/css/layout.css');
$editorCss = file_get_contents(dirname(__DIR__) . '/public/assets/css/editor.css');
if (!is_string($layoutCss) || !is_string($editorCss)) {
    throw new RuntimeException('Unable to read extracted layout stylesheets');
}
check(!str_contains($layoutCss, 'image-reveal')
    && !str_contains($editorCss, 'image-reveal'),
    'Images are not hidden behind a delayed reveal animation');

$GLOBALS['config'] = ['key' => bin2hex(random_bytes(32))];
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys=ON');
$migrations = glob(dirname(__DIR__) . '/database/migrations/*.sqlite.sql') ?: [];
sort($migrations, SORT_STRING);
$databaseConnection = new ReflectionProperty(Database::class, 'pdo');
$databaseConnection->setValue(null, $pdo);
$appliedMigrations = Migrator::run(dirname(__DIR__));
$reappliedMigrations = Migrator::run(dirname(__DIR__));
App::boot(dirname(__DIR__));
check(count($appliedMigrations) === count($migrations) && $reappliedMigrations === []
    && $pdo->query('PRAGMA foreign_key_check')->fetchAll() === [],
    'SQLite migration runner applies every migration once with valid foreign keys');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='mastodon_account_outbox'")->fetchColumn() === 1, 'Migrations create the multi-account outbox storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='remember_tokens'")->fetchColumn() === 1, 'Migrations create persistent remember-me token storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='captcha_provider_settings'")->fetchColumn() === 1, 'Migrations create self-hosted Cap endpoint storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='under_attack_configuration'")->fetchColumn() === 1, 'Migrations create Under Attack configuration storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='post_schedules'")->fetchColumn() === 1, 'Migrations create scheduled post storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='draft_shares'")->fetchColumn() === 1, 'Migrations create draft-share token storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='bluesky_accounts'")->fetchColumn() === 1, 'Migrations create Bluesky account storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='bluesky_account_outbox'")->fetchColumn() === 1, 'Migrations create the Bluesky account outbox');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='blog_password_attempts'")->fetchColumn() === 1,
    'Migrations create per-blog password attempt rate limiting');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='passkey_credentials'")->fetchColumn() === 1,
    'Migrations create storage for multiple passkeys per account');
$credentialBytes = random_bytes(32);
check(Passkeys::decodeBase64Url(Passkeys::encodeBase64Url($credentialBytes)) === $credentialBytes,
    'Passkey identifiers round-trip as unpadded base64url');
$previousPublicUrl = $pdo->query("SELECT value FROM settings WHERE key='public_url'")->fetchColumn();
$pdo->prepare(
    'INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value'
)->execute(['public_url', 'https://passkey-test.example']);
$originValidationPassed = false;
$passkeyOptionsValid = false;
try {
    Passkeys::assertExactOrigin('{"origin":"https://passkey-test.example","crossOrigin":false}');
    $rejectedOrigin = false;
    try {
        Passkeys::assertExactOrigin('{"origin":"https://not-passkey-test.example","crossOrigin":false}');
    } catch (InvalidArgumentException $error) {
        $rejectedOrigin = true;
    }
    $originValidationPassed = $rejectedOrigin;
    $registrationOptions = json_decode(json_encode(
        Passkeys::webAuthn()->getCreateArgs(
            Passkeys::userHandle(1),
            'user@example.test',
            'Example user',
            60,
            true,
            true
        )->publicKey
    ), true, 512, JSON_THROW_ON_ERROR);
    $loginOptions = json_decode(json_encode(
        Passkeys::webAuthn()->getGetArgs([], 60, true, true, true, true, true, true)->publicKey
    ), true, 512, JSON_THROW_ON_ERROR);
    $passkeyOptionsValid = is_string($registrationOptions['challenge'] ?? null)
        && is_string($registrationOptions['user']['id'] ?? null)
        && ($registrationOptions['authenticatorSelection']['residentKey'] ?? null) === 'required'
        && ($registrationOptions['authenticatorSelection']['userVerification'] ?? null) === 'required'
        && is_string($loginOptions['challenge'] ?? null)
        && !array_key_exists('allowCredentials', $loginOptions);
} finally {
    if ($previousPublicUrl === false) {
        $pdo->exec("DELETE FROM settings WHERE key='public_url'");
    } else {
        $pdo->prepare('UPDATE settings SET value=? WHERE key=?')->execute([(string)$previousPublicUrl, 'public_url']);
    }
}
check($originValidationPassed, 'Passkey origin validation rejects origins outside the exact configured URL');
check($passkeyOptionsValid,
    'Passkey ceremonies request resident credentials for passwordless sign-in');
$passkeyResponder = new ReflectionMethod(Inklet\Controllers\PasskeyController::class, 'respond');
ob_start();
echo 'unexpected output';
$passkeyResponder->invoke(new Inklet\Controllers\PasskeyController(), ['success' => true]);
$passkeyResponse = (string)ob_get_clean();
check(json_decode($passkeyResponse, true, 512, JSON_THROW_ON_ERROR) === ['success' => true],
    'Passkey API responses remain valid JSON when unexpected output was buffered');
$pdo->exec('DROP TABLE blog_password_attempts');
$pdo->exec("DELETE FROM schema_migrations WHERE version='035_blog_password_attempts.sqlite.sql'");
$repairedMigrations = Migrator::run(dirname(__DIR__));
check(in_array('035_blog_password_attempts.sqlite.sql', $repairedMigrations, true)
    && (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='blog_password_attempts'")->fetchColumn() === 1,
    'A new migration repairs the password attempt table if an earlier migration was already applied');
$blogColumns = array_column($pdo->query('PRAGMA table_info(blogs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
check(in_array('visibility', $blogColumns, true)
    && in_array('visibility_password_hash', $blogColumns, true),
    'Blog visibility settings and password hashes are migrated');
$mastodonOutboxColumns = array_column(
    $pdo->query('PRAGMA table_info(mastodon_account_outbox)')->fetchAll(PDO::FETCH_ASSOC),
    'name'
);
$blueskyOutboxColumns = array_column(
    $pdo->query('PRAGMA table_info(bluesky_account_outbox)')->fetchAll(PDO::FETCH_ASSOC),
    'name'
);
check(in_array('remote_checked_at', $mastodonOutboxColumns, true)
    && in_array('remote_check_requested', $mastodonOutboxColumns, true)
    && in_array('remote_checked_at', $blueskyOutboxColumns, true)
    && in_array('remote_check_requested', $blueskyOutboxColumns, true),
    'Social outboxes store automatic and manually requested remote post checks');
$publishingWorker = file_get_contents(dirname(__DIR__) . '/bin/mastodon-worker.php');
check(is_string($publishingWorker)
    && str_contains($publishingWorker, 'MastodonOutbox::processAvailable(20)')
    && str_contains($publishingWorker, 'BlueskyOutbox::processAvailable(20)')
    && str_contains($publishingWorker, 'MastodonOutbox::checkRemotePosts(2)')
    && str_contains($publishingWorker, 'BlueskyOutbox::checkRemotePosts(2)'),
    'The persistent publishing worker processes and checks both social queues');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='post_reactions'")->fetchColumn() === 1
    && (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='reaction_rate_limits'")->fetchColumn() === 1,
    'Migrations create anonymous reaction and hashed rate-limit storage');
check((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('community_announcements','community_threads','community_messages','blog_verification_requests','post_reports','community_rate_limits','community_reach_restrictions','post_report_rate_limits')")->fetchColumn() === 8
    && in_array('verified_at', array_column($pdo->query('PRAGMA table_info(blogs)')->fetchAll(PDO::FETCH_ASSOC), 'name'), true),
    'Migrations create community inbox, announcements, verification, reports, and verified blog state');

$encrypted = Security::encrypt('test secret');
check(Security::decrypt($encrypted) === 'test secret', 'Encrypted values round-trip');
$rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
check(Totp::verify($rfcSecret, '287082', 59, 0), 'TOTP matches the RFC 6238 SHA-1 test vector');
check(!Totp::verify($rfcSecret, '287083', 59, 0), 'TOTP rejects an incorrect code');
$recoveryCode = Totp::recoveryCodes(1)[0];
check(
    Totp::hashRecoveryCode($recoveryCode, 'test-key') === Totp::hashRecoveryCode(str_replace('-', '', $recoveryCode), 'test-key'),
    'Recovery-code hashing normalizes display separators'
);
check(
    str_starts_with(Totp::provisioningUri($rfcSecret, 'test@example.org', 'Inklet'), 'otpauth://totp/'),
    'TOTP provisioning URI uses the authenticator standard'
);
$allowedScriptOrigins = ContentSecurityPolicy::parseAllowedOrigins(
    ' https://pixel.s3cr.net/, https://Analytics.example.org:8443, https://pixel.s3cr.net '
);
check($allowedScriptOrigins === ['https://pixel.s3cr.net', 'https://analytics.example.org:8443'],
    'CSP admin origins are normalized and deduplicated');
try {
    ContentSecurityPolicy::parseAllowedOrigins('https://pixel.s3cr.net/metrics, javascript:alert(1)');
    check(false, 'CSP admin origins reject paths and non-HTTPS sources');
} catch (InvalidArgumentException) {
    check(true, 'CSP admin origins reject paths and non-HTTPS sources');
}
check(Bluesky::normalizeServiceUrl('') === 'https://bsky.social',
    'Bluesky defaults to the public PDS');
check(Bluesky::normalizeHandle('@Example.Bsky.Social') === 'example.bsky.social',
    'Bluesky handles are normalized');
check(Bluesky::renderPost('New: {title} {url}', 'Hello', 'https://example.test/post') === 'New: Hello https://example.test/post',
    'Bluesky post templates render title and URL placeholders');
$blueskyThumb = [
    '$type' => 'blob',
    'ref' => ['$link' => 'bafkreitest'],
    'mimeType' => 'image/png',
    'size' => 12,
];
$blueskyExternalEmbed = Bluesky::externalEmbed(
    'https://example.test/post',
    'A post title',
    'A short description',
    $blueskyThumb
);
check(($blueskyExternalEmbed['$type'] ?? null) === 'app.bsky.embed.external'
    && ($blueskyExternalEmbed['external']['uri'] ?? null) === 'https://example.test/post'
    && ($blueskyExternalEmbed['external']['thumb'] ?? null) === $blueskyThumb,
    'Bluesky external link embeds include their uploaded Open Graph thumbnail');
$unsafeBlueskyEmbedRejected = false;
try {
    Bluesky::externalEmbed('javascript:alert(1)', 'Title', 'Description', $blueskyThumb);
} catch (RuntimeException) {
    $unsafeBlueskyEmbedRejected = true;
}
check($unsafeBlueskyEmbedRejected, 'Bluesky external embeds reject unsafe preview URLs');
$blueskyText = 'New 🌍 https://example.test/post.';
$blueskyLinkFacets = Bluesky::linkFacets($blueskyText);
$blueskyLink = 'https://example.test/post';
check(count($blueskyLinkFacets) === 1
    && $blueskyLinkFacets[0]['index']['byteStart'] === strlen('New 🌍 ')
    && $blueskyLinkFacets[0]['index']['byteEnd'] === strlen('New 🌍 ' . $blueskyLink)
    && $blueskyLinkFacets[0]['features'][0]['uri'] === $blueskyLink,
    'Bluesky post links become correctly byte-indexed rich-text facets');
check(Bluesky::postUrl('at://did:plc:testaccount/app.bsky.feed.post/3jzfcijpj2z2a')
    === 'https://bsky.app/profile/did:plc:testaccount/post/3jzfcijpj2z2a'
    && Bluesky::postUrl('javascript:alert(1)') === null,
    'Bluesky post links are derived only from valid record URIs');
$originalCookieEnv = [];
foreach (['SESSION_SECURE_COOKIE', 'APP_URL'] as $key) {
    $originalCookieEnv[$key] = [array_key_exists($key, $_ENV), $_ENV[$key] ?? null];
}
$originalCookiePrefix = [array_key_exists('INKLET_COOKIE_PREFIX', $_ENV), $_ENV['INKLET_COOKIE_PREFIX'] ?? null];
$originalCookiePrefixServer = [array_key_exists('INKLET_COOKIE_PREFIX', $_SERVER), $_SERVER['INKLET_COOKIE_PREFIX'] ?? null];
$originalCookiePrefixProcess = getenv('INKLET_COOKIE_PREFIX');
$_ENV['INKLET_COOKIE_PREFIX'] = 'inklet';
check(Env::cookieName('session') === 'inklet_session'
    && RememberMe::cookieName() === 'inklet_remember'
    && UnderAttack::cookieName() === 'inklet_under_attack',
    'Default cookie names remain compatible');
$_ENV['INKLET_COOKIE_PREFIX'] = 'inklet_blog_one';
check(Env::cookieName('session') === 'inklet_blog_one_session'
    && RememberMe::cookieName() === 'inklet_blog_one_remember'
    && UnderAttack::cookieName() === 'inklet_blog_one_under_attack',
    'Cookie prefix isolates all per-instance cookies');
$_ENV['INKLET_COOKIE_PREFIX'] = 'bad.prefix';
try {
    Env::cookieName('session');
    check(false, 'Invalid cookie prefixes are rejected');
} catch (InvalidArgumentException) {
    check(true, 'Invalid cookie prefixes are rejected');
}
if ($originalCookiePrefix[0]) {
    $_ENV['INKLET_COOKIE_PREFIX'] = $originalCookiePrefix[1];
} else {
    unset($_ENV['INKLET_COOKIE_PREFIX']);
}
if ($originalCookiePrefixServer[0]) {
    $_SERVER['INKLET_COOKIE_PREFIX'] = $originalCookiePrefixServer[1];
} else {
    unset($_SERVER['INKLET_COOKIE_PREFIX']);
}
if ($originalCookiePrefixProcess !== false) {
    putenv('INKLET_COOKIE_PREFIX=' . $originalCookiePrefixProcess);
} else {
    putenv('INKLET_COOKIE_PREFIX');
}
$originalHttpsServerValue = [array_key_exists('HTTPS', $_SERVER), $_SERVER['HTTPS'] ?? null];
$_ENV['SESSION_SECURE_COOKIE'] = 'auto';
$_ENV['APP_URL'] = 'http://localhost:8080';
unset($_SERVER['HTTPS']);
check(!Env::secureCookies(), 'Automatic secure cookies preserve local HTTP development');
$_ENV['APP_URL'] = 'https://blog.example.org';
check(Env::secureCookies(), 'Automatic secure cookies are enabled for HTTPS origins');
$_ENV['APP_URL'] = 'http://blog.example.org';
check(Env::secureCookies(), 'Automatic secure cookies are enabled for non-local production hosts');
$_ENV['SESSION_SECURE_COOKIE'] = 'false';
check(!Env::secureCookies(), 'Secure cookie behavior can be explicitly disabled for local development');
$_ENV['SESSION_SECURE_COOKIE'] = 'true';
check(Env::secureCookies(), 'Secure cookie behavior can be explicitly enabled');
foreach ($originalCookieEnv as $key => [$wasSet, $value]) {
    if ($wasSet) {
        $_ENV[$key] = $value;
    } else {
        unset($_ENV[$key]);
    }
}
if ($originalHttpsServerValue[0]) {
    $_SERVER['HTTPS'] = $originalHttpsServerValue[1];
} else {
    unset($_SERVER['HTTPS']);
}
$GLOBALS['config']['key'] = 'replace-with-short-key';
try {
    Security::encrypt('should fail');
    check(false, 'Invalid APP_KEY is rejected');
} catch (RuntimeException) {
    check(true, 'Invalid APP_KEY is rejected');
}
$GLOBALS['config']['key'] = bin2hex(random_bytes(32));

$_SESSION = [];
$csrf = Security::csrf();
$_POST = ['_csrf' => $csrf];
Security::verifyCsrf();
check(true, 'CSRF token is accepted for its session');

$rendered = Markdown::render('<script>alert(1)</script>' . "\n\n" . '[unsafe](javascript:alert(1))');
check(!str_contains($rendered, '<script>') && !preg_match('/href=["\']javascript:/i', $rendered), 'Markdown output blocks executable markup and URLs');
check(str_contains(Markdown::render('Grüße aus Köln'), 'Grüße aus Köln'), 'Markdown sanitizer preserves UTF-8 text');
check(
    str_contains(Markdown::render('**bold** *italic* ++underlined++ ~~deleted~~'), '<strong>bold</strong>')
        && str_contains(Markdown::render('**bold** *italic* ++underlined++ ~~deleted~~'), '<em>italic</em>')
        && str_contains(Markdown::render('**bold** *italic* ++underlined++ ~~deleted~~'), '<ins>underlined</ins>')
        && str_contains(Markdown::render('**bold** *italic* ++underlined++ ~~deleted~~'), '<del>deleted</del>'),
    'Markdown renderer supports bold, italic, underline and strikethrough'
);
$taskListHtml = Markdown::render("- [ ] Open task\n- [x] Completed **task**");
check(substr_count($taskListHtml, 'type="checkbox"') === 2
    && str_contains($taskListHtml, 'aria-label="Mark task complete"')
    && preg_match('/<input\b[^>]*\bchecked(?:="checked")?/', $taskListHtml) === 1
    && str_contains($taskListHtml, '<del>Completed <strong>task</strong></del>')
    && str_contains($taskListHtml, '<strong>task</strong>')
    && !str_contains($taskListHtml, '[ ]')
    && !str_contains($taskListHtml, '[x]'),
    'Markdown task-list markers render as clickable checked and unchecked checkboxes');
$unsafeCheckboxHtml = Markdown::render('<input type="text" value="unsafe" onclick="alert(1)">');
check(!str_contains($unsafeCheckboxHtml, 'type="text"') && !str_contains($unsafeCheckboxHtml, 'onclick='),
    'Markdown checkbox sanitization only permits safe checkbox controls');
$signatureMarkdown = "**bold**\n*italic* ++underlined++ ~~deleted~~\n\n"
    . '![scaled](/image/image.png =10%) [link](https://example.org)';
$renderedSignature = Markdown::render($signatureMarkdown, true);
check(
    str_contains($renderedSignature, '<br')
        && str_contains($renderedSignature, 'width="10%"')
        && str_contains($renderedSignature, 'src="/image/image.png"')
        && str_contains($renderedSignature, 'href="https://example.org"')
        && str_contains($renderedSignature, '<ins>underlined</ins>'),
    'Signature Markdown supports line breaks, sized uploaded images and safe links'
);
$renderedHtmlSignature = Markdown::render('<div><span>Signature', true, false, ['div']);
check(str_contains($renderedHtmlSignature, '<div>')
    && str_contains($renderedHtmlSignature, '<span>Signature</span></div>'),
    'Signature HTML supports block tags and closes incomplete tags safely');
$renderedSignatureClasses = Markdown::renderSignature(
    '<span class="signature-accent">Signature</span><div class="signature-layout">Footer</div>'
);
$renderedPostClasses = Markdown::render('<span class="custom-post-class">Post</span>');
check(str_contains($renderedSignatureClasses, 'class="signature-accent"')
    && str_contains($renderedSignatureClasses, 'class="signature-layout"')
    && !str_contains($renderedPostClasses, 'custom-post-class'),
    'Signature classes are preserved for blog CSS without relaxing post sanitization');
check(BlogCustomCss::isWellFormed('h1 { color: red; content: "}"; }')
    && !BlogCustomCss::isWellFormed('h1 { color: red;')
    && !BlogCustomCss::isWellFormed('} body { color: red;'),
    'Custom blog CSS rejects incomplete rules and attempts to escape its scope');
$scopedCustomCss = BlogCustomCss::scope('h1 { color: red; } </style><script>');
check(str_starts_with($scopedCustomCss, '@scope (body) {')
    && !str_contains($scopedCustomCss, '</style>'),
    'Custom blog CSS is scoped and cannot terminate its style element');
check(Markdown::readingTime(str_repeat('Wort ', 200)) === '≈ 1 Minute'
    && Markdown::readingTime(str_repeat('Wort ', 201)) === '≈ 2 Minuten',
    'Reading-time estimate rounds up at 200 words per minute');
check(Markdown::wordCount('Ein **Wort** und [noch eins](https://example.org)') === 5,
    'Markdown word count uses rendered article text');
check(Markdown::title("# Ein **Titel**\n\nText") === 'Ein Titel', 'Editor title comes from the first Markdown heading');
foreach (range(1, 4) as $headingLevel) {
    $headingBody = str_repeat('#', $headingLevel) . " Ein Titel\n\nText";
    check(
        Markdown::titleHeadingLevel(['title' => 'Ein Titel', 'body_markdown' => $headingBody]) === $headingLevel,
        'The post title preserves Markdown heading level ' . $headingLevel
    );
}
check(
    Markdown::titleHeadingLevel(['title' => 'Custom title', 'body_markdown' => '## Body heading']) === 1,
    'A separate post title keeps the standard top heading level'
);
check(Markdown::title("Text ohne Überschrift") === '', 'An ordinary first line does not become a title');
check(slugify('') === 'untitled', 'An empty title uses an English fallback slug');
[$before, $after, $hasMore] = Markdown::splitMore("Anfang\n\n<!--more-->\n\nEnde");
check($hasMore && str_contains($before, 'Anfang') && str_contains($after, 'Ende'), 'More marker splits the overview from the rest');
[, , $hasMore] = Markdown::splitMore("```html\n<!--more-->\n```\n    <!--more-->");
check(!$hasMore, 'More markers in code blocks are not treated as separators');
$overviewPost = ['title' => 'Titel', 'body_markdown' => "# Titel\n\nAnfang\n\n<!--more-->\n\nEnde", 'excerpt' => 'Alt'];
[$overview, $hasMore] = Markdown::overview($overviewPost);
check($hasMore && str_contains($overview, 'Anfang') && !str_contains($overview, 'Ende') && !str_contains($overview, 'Alt'), 'Marker takes precedence over an existing excerpt');
$overviewPost['body_markdown'] = 'Vollständiger Text';
[$overview, $hasMore] = Markdown::overview($overviewPost);
check($hasMore && str_contains($overview, 'Alt'), 'Existing excerpts remain visible without a marker');
$overviewPost['excerpt'] = '';
[$overview, $hasMore] = Markdown::overview($overviewPost);
check(!$hasMore && str_contains($overview, 'Vollständiger Text'), 'Unmarked posts without excerpts appear in full');
$overviewPost = [
    'title' => 'Footnote overview',
    'body_markdown' => "Intro[^detail]\n\n<!--more-->\n\nLong text.\n\n[^detail]: Note defined after the overview marker.",
    'excerpt' => '',
];
[$overview, $hasMore] = Markdown::overview($overviewPost);
check($hasMore && str_contains($overview, 'Note defined after the overview marker.')
    && str_contains($overview, 'href="#fn-detail"'),
    'Footnote references in a post overview resolve definitions placed after the more marker');
$extendedMarkdown = Markdown::render(
    '![Markdown image](https://example.org/image.png)' . "\n\n"
    . '<img src="https://example.org/inline.png" onerror="alert(1)"> <sub>sub</sub> <sup>sup</sup> <ins>underlined</ins>'
);
check(
    str_contains($extendedMarkdown, '<img src="https://example.org/image.png"')
        && str_contains($extendedMarkdown, '<img src="https://example.org/inline.png"')
        && !str_contains($extendedMarkdown, 'image-reveal')
        && substr_count($extendedMarkdown, 'decoding="async"') === 2
        && str_contains($extendedMarkdown, '<sub>sub</sub>')
        && str_contains($extendedMarkdown, '<sup>sup</sup>')
        && str_contains($extendedMarkdown, '<ins>underlined</ins>'),
    'Markdown supports HTTPS images and the requested inline HTML tags'
);
$footnoteMarkdown = Markdown::render(
    'Text with a note[^source] and another reference[^source].' . "\n\n"
    . '[^source]: **A formatted note** with a [safe link](https://example.org).'
);
check(
    substr_count($footnoteMarkdown, 'href="#fn-source"') === 2
        && substr_count($footnoteMarkdown, 'id="fn-source"') === 1
        && str_contains($footnoteMarkdown, 'id="fnref-source-1"')
        && str_contains($footnoteMarkdown, 'id="fnref-source-2"')
        && str_contains($footnoteMarkdown, '<strong>A formatted note</strong>')
        && substr_count($footnoteMarkdown, 'class="footnote-backref"') === 2,
    'Markdown footnotes render one numbered endnote with formatted text and a backlink for each reference'
);
$sourceMarkdown = Markdown::render(
    'A claim [@weber2024], cited again [@weber2024].' . "\n\n"
    . '[@weber2024]: Max Weber, **Economy and Society**, [publisher](https://example.org/weber).' . "\n"
    . '[@mueller2021]: Anna Müller, *A Source Without an In-Text Citation*, 2021.'
);
check(
    substr_count($sourceMarkdown, 'href="#src-weber2024"') === 2
        && str_contains($sourceMarkdown, 'id="srcref-weber2024-1"')
        && str_contains($sourceMarkdown, 'id="srcref-weber2024-2"')
        && str_contains($sourceMarkdown, '<strong>Economy and Society</strong>')
        && str_contains($sourceMarkdown, 'href="https://example.org/weber"')
        && str_contains($sourceMarkdown, 'id="src-mueller2021"')
        && str_contains($sourceMarkdown, '<em>A Source Without an In-Text Citation</em>')
        && substr_count($sourceMarkdown, 'class="source-backref"') === 2,
    'Markdown citations link to a formatted sources list that also includes uncited sources'
);
$uncitedSources = Markdown::render(
    'A post with a bibliography only.' . "\n\n"
    . '[@first]: First source.' . "\n"
    . '[@second]: Second source.'
);
check(
    str_contains($uncitedSources, '<h2>Sources</h2>')
        && str_contains($uncitedSources, 'id="src-first"')
        && str_contains($uncitedSources, 'id="src-second"')
        && !str_contains($uncitedSources, 'source-citation'),
    'Source definitions render a bibliography even when no source is cited in the text'
);
$sourceOverviewPost = [
    'title' => 'Sources in overview',
    'body_markdown' => "Intro [@overview-source]\n\n<!--more-->\n\nMore text.\n\n[@overview-source]: Source defined after the overview marker.",
    'excerpt' => '',
];
[$sourceOverview] = Markdown::overview($sourceOverviewPost);
check(
    str_contains($sourceOverview, 'href="#src-overview-source"')
        && str_contains($sourceOverview, 'Source defined after the overview marker.'),
    'Source citations and their definitions remain available in post overviews'
);
$missingFootnote = Markdown::render('A missing reference [^missing].');
check(str_contains($missingFootnote, '[^missing]') && !str_contains($missingFootnote, 'class="footnotes"'),
    'Undefined footnote references remain ordinary text');
$codeFootnote = Markdown::render(
    'Inline code `[^code]` and a valid reference[^code].' . "\n\n"
    . "```markdown\n[^code]: code-only definition\n```\n\n"
    . '[^code]: visible definition'
);
check(
    str_contains($codeFootnote, '<code>[^code]</code>')
        && str_contains($codeFootnote, 'visible definition')
        && str_contains($codeFootnote, '<code>[^code]: code-only definition</code>')
        && substr_count($codeFootnote, 'id="fn-code"') === 1,
    'Footnote syntax inside code remains untouched while real definitions resolve'
);
$codeSource = Markdown::render(
    'Inline code `[@code]`.' . "\n\n"
    . "```markdown\n[@fenced]: Code-only source.\n```\n\n"
    . '[@real]: Actual source.'
);
check(
    str_contains($codeSource, '<code>[@code]</code>')
        && str_contains($codeSource, '<code>[@fenced]: Code-only source.</code>')
        && str_contains($codeSource, 'Actual source.')
        && !str_contains($codeSource, 'Code-only source.</li>'),
    'Source citation syntax and definitions inside code remain untouched'
);
$marginFootnotes = Markdown::render(
    'A note[^margin].' . "\n\n" . '[^margin]: Side note text.',
    false,
    true
);
check(
    str_contains($marginFootnotes, 'class="footnote-reference footnote-margin"')
        && str_contains($marginFootnotes, 'class="footnote-sidenote"')
        && str_contains($marginFootnotes, 'href="#fn-margin-margin"')
        && str_contains($marginFootnotes, 'id="fn-margin-margin"')
        && str_contains($marginFootnotes, 'class="footnotes footnotes-margin"'),
    'The optional margin-note mode emits responsive sidenotes while retaining endnotes as fallback'
);
$sanitizedFootnoteMarkup = Markdown::render(
    '<span id="not-a-footnote" class="evil footnote-margin" onclick="alert(1)">safe</span>'
);
check(
    str_contains($sanitizedFootnoteMarkup, '<span class="footnote-margin">safe</span>')
        && !str_contains($sanitizedFootnoteMarkup, 'onclick')
        && !str_contains($sanitizedFootnoteMarkup, 'not-a-footnote')
        && !str_contains($sanitizedFootnoteMarkup, 'evil'),
    'The footnote sanitizer restricts generated classes and IDs and removes event handlers'
);
$hashtagSource = 'Use #WriteFreely and #Café; foo#bar; URL https://example.org/#fragment; '
    . '`#inline` and [#link](https://example.org) and <a href="https://example.org">#raw-link</a> '
    . 'and <code>#raw-code</code>.' . "\n\n" . "```markdown\n#fenced\n```";
$hashtagHtml = Markdown::render($hashtagSource);
check(
    substr_count($hashtagHtml, 'class="inline-hashtag"') === 2
        && str_contains($hashtagHtml, 'href="/tag/writefreely?name=writefreely"')
        && str_contains($hashtagHtml, 'href="/tag/' . slugify('café') . '?name=caf%C3%A9"')
        && Markdown::hashtags($hashtagSource) === ['writefreely', 'café'],
    'Inline hashtags link to their tag archives while URLs, inline code, fenced code, and link labels are ignored'
);
check(
    !str_contains($extendedMarkdown, 'onerror')
        && !str_contains(Markdown::render('<img src="javascript:alert(1)"><script>alert(1)</script>'), '<script>'),
    'Markdown strips dangerous image attributes, URLs, and executable tags'
);
$safeAudioUrl = '/media/' . str_repeat('a', 64) . '.ogg';
$safeAudio = Markdown::render('<audio controls src="' . $safeAudioUrl . '" onerror="alert(1)"></audio>');
$unsafeAudio = Markdown::render('<audio controls src="https://example.org/audio.ogg"></audio>');
check(
    str_contains($safeAudio, '<audio')
        && str_contains($safeAudio, $safeAudioUrl)
        && !str_contains($safeAudio, 'onerror')
        && !str_contains($unsafeAudio, '<audio'),
    'Markdown supports local OGG audio while rejecting unsafe audio sources and attributes'
);
$imageFilename = str_repeat('b', 64) . '.png';
$sizedImage = Markdown::render(
    '![Wide image](/media/' . $imageFilename . ' =640x360)' . "\n\n"
    . '![Height only](/media/' . $imageFilename . ' =x300)' . "\n\n"
    . '![Percentage](/media/' . $imageFilename . ' =50%)' . "\n\n"
    . '![Public static image](/image/image.png =10%)' . "\n\n"
    . '![External](https://example.org/image.png =25)'
);
check(
    str_contains($sizedImage, 'width="640"')
        && str_contains($sizedImage, 'height="360"')
        && str_contains($sizedImage, 'height="300"')
        && str_contains($sizedImage, 'width="50%"')
        && str_contains($sizedImage, '<img src="https://example.org/image.png"')
        && str_contains($sizedImage, 'width="25"')
        && str_contains($sizedImage, 'src="/image/image.png"')
        && str_contains($sizedImage, 'width="10%"')
        && !str_contains(Markdown::render('![Traversal](/image/../private.png)'), '<img')
        && !str_contains(Markdown::render('![Invalid](/media/' . $imageFilename . ' =6000x9000)'), 'width="6000"')
        && !str_contains(Markdown::render("```\n![Code](/media/" . $imageFilename . " =640x360)\n```"), '<img'),
    'Markdown supports validated image dimensions for local and external images without interpreting image syntax in code blocks'
);
check(
    !str_contains(MediaUploads::removePendingMarkers('Start <!--inklet-media-pending:test--> middle <!--inklet-media-upload:0--> end'), 'inklet-media-'),
    'Incomplete media uploads do not leave pending markers in saved posts'
);
$audioFilename = str_repeat('c', 64) . '.ogg';
$cleanMediaBody = MediaUploads::removeFromMarkdown(
    '![Image](/media/' . $imageFilename . ' =640x360) <audio controls src="/media/' . $audioFilename . '"></audio>',
    $imageFilename
);
check(
    !str_contains($cleanMediaBody, $imageFilename)
        && str_contains($cleanMediaBody, $audioFilename)
        && !str_contains(MediaUploads::removeFromMarkdown($cleanMediaBody, $audioFilename), $audioFilename),
    'Deleting media removes only its references from Markdown and audio embeds'
);
$inlineDescription = Markdown::renderInlineFormatting(
    '**bold** *italic* ++underlined++ ~~struck~~ # No heading <script>alert(1)</script> [link](https://example.org)'
);
check(str_contains($inlineDescription, '<strong>bold</strong>')
    && str_contains($inlineDescription, '<em>italic</em>')
    && str_contains($inlineDescription, '<ins>underlined</ins>')
    && (str_contains($inlineDescription, '<del>struck</del>') || str_contains($inlineDescription, '<s>struck</s>'))
    && !preg_match('/<h[1-6]\\b/', $inlineDescription)
    && !str_contains($inlineDescription, '<script>')
    && !str_contains($inlineDescription, '<a href='),
    'Blog descriptions render only safe inline formatting without headings or Markdown links');

$pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('test@example.org','hash','active',0,1)");
$rememberSelector = str_repeat('a', 32);
$rememberValidator = str_repeat('b', 64);
$pdo->prepare(
    'INSERT INTO remember_tokens(user_id,selector,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)'
)->execute([1, $rememberSelector, hash('sha256', $rememberValidator), time() + 86400, time()]);
$_SESSION = [];
$_COOKIE[RememberMe::cookieName()] = $rememberSelector . '.' . $rememberValidator;
RememberMe::restore();
check(($_SESSION['user_id'] ?? null) === 1, 'A valid remember-me token restores an active user session');
RememberMe::revokeCurrent();
check((int)$pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE selector='" . $rememberSelector . "'")->fetchColumn() === 0
    && !isset($_COOKIE[RememberMe::cookieName()]),
    'Logging out revokes the current remember-me token');
$badRememberSelector = str_repeat('c', 32);
$pdo->prepare(
    'INSERT INTO remember_tokens(user_id,selector,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)'
)->execute([1, $badRememberSelector, hash('sha256', $rememberValidator), time() + 86400, time()]);
unset($_SESSION['user_id']);
$_COOKIE[RememberMe::cookieName()] = $badRememberSelector . '.' . str_repeat('d', 64);
RememberMe::restore();
check(!isset($_SESSION['user_id'])
    && (int)$pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE selector='" . $badRememberSelector . "'")->fetchColumn() === 0,
    'An invalid remember-me token is rejected and revoked');
$_SESSION = ['_2fa_user_id' => 1];
$twoFactorSelector = str_repeat('e', 32);
$pdo->prepare(
    'INSERT INTO remember_tokens(user_id,selector,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)'
)->execute([1, $twoFactorSelector, hash('sha256', $rememberValidator), time() + 86400, time()]);
$_COOKIE[RememberMe::cookieName()] = $twoFactorSelector . '.' . $rememberValidator;
RememberMe::restore();
check(!isset($_SESSION['user_id']) && $_SESSION['_2fa_user_id'] === 1,
    'Remember-me restoration does not bypass an active two-factor challenge');
$_SESSION = [];
unset($_COOKIE[RememberMe::cookieName()]);
RememberMe::issue(1);
$issuedRememberToken = $pdo->query(
    'SELECT selector,token_hash,expires_at FROM remember_tokens
     WHERE user_id=1 AND selector NOT IN (?, ?, ?) LIMIT 1'
);
$issuedRememberToken->execute([$rememberSelector, $badRememberSelector, $twoFactorSelector]);
$issuedRememberToken = $issuedRememberToken->fetch();
check(is_array($issuedRememberToken)
    && preg_match('/^[a-f0-9]{32}$/', (string)$issuedRememberToken['selector']) === 1
    && preg_match('/^[a-f0-9]{64}$/', (string)$issuedRememberToken['token_hash']) === 1
    && (int)$issuedRememberToken['expires_at'] > time() + 29 * 86400,
    'Remember-me login issues a hashed token with a 30-day expiry');
$pdo->prepare('DELETE FROM remember_tokens WHERE selector=?')->execute([$issuedRememberToken['selector']]);
$_SESSION = [];
$pdo->exec("INSERT INTO blogs(user_id,title,slug,created_at) VALUES(1,'Test','test',1)");
$visibilityTestBlog = $pdo->query('SELECT * FROM blogs WHERE id=1')->fetch(PDO::FETCH_ASSOC);
check(is_array($visibilityTestBlog) && $visibilityTestBlog['visibility'] === 'unlisted',
    'New blogs default to unlisted visibility');
$visibilityTestHash = password_hash('correct secure password', PASSWORD_DEFAULT);
$visibilityTestBlog['visibility'] = 'public';
$_SESSION = [];
check(BlogVisibility::canView($visibilityTestBlog),
    'Public blogs are accessible without a session');
$visibilityTestBlog['visibility'] = 'private';
check(!BlogVisibility::canView($visibilityTestBlog),
    'Private blogs reject visitors who are not signed in as the owner');
$_SESSION = ['user_id' => 1];
check(BlogVisibility::canView($visibilityTestBlog),
    'Private blogs remain accessible to their signed-in owner');
$visibilityTestBlog['visibility'] = 'password';
$visibilityTestBlog['visibility_password_hash'] = $visibilityTestHash;
$_SESSION = [];
check(!BlogVisibility::verifyAndGrant($visibilityTestBlog, 'incorrect password')
    && !BlogVisibility::canView($visibilityTestBlog)
    && BlogVisibility::verifyAndGrant($visibilityTestBlog, 'correct secure password')
    && BlogVisibility::canView($visibilityTestBlog),
    'Password-protected blogs require the correct password before access');
$visibilityTestPost = $visibilityTestBlog;
$visibilityTestPost['id'] = 999;
$visibilityTestPost['blog_id'] = 1;
check(BlogVisibility::canView($visibilityTestPost),
    'Password grants also authorize posts and media identified by blog ID');
$visibilityTestBlog['visibility_password_hash'] = password_hash('changed secure password', PASSWORD_DEFAULT);
check(!BlogVisibility::canView($visibilityTestBlog),
    'Changing a blog password invalidates previously granted sessions');
$previousRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';
$passwordAttemptsAllowed = true;
for ($attempt = 0; $attempt < 10; $attempt++) {
    $passwordAttemptsAllowed = BlogVisibility::consumePasswordAttempt(1) && $passwordAttemptsAllowed;
}
check($passwordAttemptsAllowed && !BlogVisibility::consumePasswordAttempt(1),
    'Password unlock attempts are limited per blog and address');
if ($previousRemoteAddress === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $previousRemoteAddress;
}
$_SESSION = [];
$pdo->exec("UPDATE blogs SET visibility='public' WHERE id=1");
$previousVerifiedMastodonLimit = setting('verified_mastodon_account_limit');
$previousVerifiedReactionMode = setting('verified_reactions_mode', 'all');
$previousVerifiedSignatureLimit = setting('verified_blog_signature_max_length');
$previousVerifiedCssMode = setting('verified_custom_css_mode', 'all');
$previousVerificationEnabled = setting('community_verification_enabled', '0');
set_setting('community_verification_enabled', '1');
set_setting('verified_mastodon_account_limit', '5');
set_setting('verified_blog_signature_max_length', '40000');
set_setting('verified_custom_css_mode', 'verified_only');
set_setting('verified_reactions_mode', 'verified_only');
check(BlogEntitlements::accountLimit($pdo, 1, 'mastodon') === 3
    && BlogEntitlements::signatureMaxLength($pdo, 1) === 10000
    && !BlogEntitlements::canUseCustomCss($pdo, 1)
    && !BlogEntitlements::canUseReactions($pdo, 1),
    'Unverified blogs keep existing limits and do not receive verified-only features');
$pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')->execute([time(), 1, 1]);
check(BlogEntitlements::accountLimit($pdo, 1, 'mastodon') === 5
    && BlogEntitlements::signatureMaxLength($pdo, 1) === 40000
    && BlogEntitlements::canUseCustomCss($pdo, 1)
    && BlogEntitlements::reactionsEnabled($pdo, 1, true)
    && !BlogEntitlements::reactionsEnabled($pdo, 1, false),
    'Verified blog benefits raise signature limits and grant CSS access without bypassing local reaction controls');
set_setting('community_verification_enabled', '0');
check(!BlogEntitlements::isVerified($pdo, 1)
    && BlogEntitlements::accountLimit($pdo, 1, 'mastodon') === 3
    && BlogEntitlements::signatureMaxLength($pdo, 1) === 10000
    && !BlogEntitlements::canUseCustomCss($pdo, 1)
    && !BlogEntitlements::reactionsEnabled($pdo, 1, true),
    'Disabling verification hides existing approvals and removes their benefits without deleting approval data');
set_setting('community_verification_enabled', '1');
$pdo->prepare('UPDATE blogs SET verified_at=NULL,verified_by=NULL WHERE id=?')->execute([1]);
set_setting('verified_mastodon_account_limit', $previousVerifiedMastodonLimit);
set_setting('verified_reactions_mode', $previousVerifiedReactionMode);
set_setting('verified_blog_signature_max_length', $previousVerifiedSignatureLimit);
set_setting('verified_custom_css_mode', $previousVerifiedCssMode);
set_setting('community_verification_enabled', $previousVerificationEnabled);

$communityThreadId = Community::createThread($pdo, 1, 1, 'verification', 'Test verification', 'Initial request', 1);
Community::appendMessage($pdo, $communityThreadId, 1, true, 'Please provide more context.');
check((int)$pdo->query('SELECT user_unread FROM community_threads WHERE id=' . $communityThreadId)->fetchColumn() === 1
    && Community::unreadCount($pdo, 1) === 1,
    'Private community replies mark the account inbox unread');
Community::appendMessage($pdo, $communityThreadId, 1, false, 'Here is more context.');
check((int)$pdo->query('SELECT admin_unread FROM community_threads WHERE id=' . $communityThreadId)->fetchColumn() === 1
    && Community::unreadCount($pdo, 1) === 0,
    'User replies move the unread state back to the administrator inbox');
$headerUnreadAdminFlag = (int)$pdo->query('SELECT is_admin FROM users WHERE id=1')->fetchColumn();
$pdo->exec('UPDATE users SET is_admin=1 WHERE id=1');
check(Community::headerUnreadCount($pdo, 1) === 1,
    'Header unread count includes administrator inbox updates');
$pdo->prepare('UPDATE users SET is_admin=? WHERE id=1')->execute([$headerUnreadAdminFlag]);
$pdo->prepare('DELETE FROM community_threads WHERE id=?')->execute([$communityThreadId]);
$unreadCountThreadId = Community::createThread(
    $pdo,
    1,
    1,
    'verification',
    'Unread count test',
    'An unread update',
    1,
    null,
    true
);
$messageCountRoute = false;
foreach (require dirname(__DIR__) . '/routes.php' as $route) {
    if ($route[0] === 'GET' && $route[1] === '~^/messages/unread-count$~'
        && $route[2] === [CommunityController::class, 'unreadCount']) {
        $messageCountRoute = true;
        break;
    }
}
$previousMessageCountSession = $_SESSION;
$_SESSION = ['user_id' => 1];
ob_start();
(new CommunityController())->unreadCount();
$unreadCountResponse = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
check($messageCountRoute && ($unreadCountResponse['count'] ?? null) === 1,
    'Authenticated unread-count endpoint returns the current unread message badge count');
$_SESSION = $previousMessageCountSession;
$pdo->prepare('DELETE FROM community_threads WHERE id=?')->execute([$unreadCountThreadId]);
header_remove('Cache-Control');
header_remove('Content-Type');

$announcementCookie = \Inklet\Core\Env::cookieName('announcement') . '_test';
$pdo->prepare(
    'INSERT INTO community_announcements(title,body_markdown,display_mode,status,published_at,created_at)
     VALUES(?,?,?,?,?,?)'
)->execute(['One-time update', '**Scheduled maintenance**', 'once', 'published', time(), time()]);
$announcementId = (int)$pdo->lastInsertId();
$announcementCookie = \Inklet\Core\Env::cookieName('announcement') . '_' . $announcementId;
unset($_COOKIE[$announcementCookie]);
$announcements = Community::activeAnnouncements($pdo);
$alreadySeenAnnouncements = Community::activeAnnouncements($pdo);
check(count($announcements) === 1 && str_contains($announcements[0]['body_html'], '<strong>Scheduled maintenance</strong>')
    && $alreadySeenAnnouncements === [],
    'One-time announcements render safely and are dismissed by a browser cookie');
unset($_COOKIE[$announcementCookie]);
$pdo->prepare('DELETE FROM community_announcements WHERE id=?')->execute([$announcementId]);

$originalCommunityRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '198.51.100.27';
$allowedPostReports = 0;
for ($attempt = 0; $attempt < 6; $attempt++) {
    if (Community::consumeReportRateLimit($pdo)) {
        $allowedPostReports++;
    }
}
$hashedReportAddress = (string)$pdo->query('SELECT address_hash FROM community_rate_limits LIMIT 1')->fetchColumn();
check($allowedPostReports === 5 && $hashedReportAddress !== '198.51.100.27',
    'Anonymous report submission is rate limited without storing raw IP addresses');
if ($originalCommunityRemoteAddress === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $originalCommunityRemoteAddress;
}
$_GET = [];
ob_start();
(new BlogController())->blogPost('test', 'missing-post');
$missingPostPage = (string)ob_get_clean();
check(http_response_code() === 404
    && str_contains($missingPostPage, 'data-error-kind="post-not-found"')
    && str_contains($missingPostPage, 'data-blog-style='),
    'Missing blog posts render a themed 404 page inside their blog');
http_response_code(200);
header_remove('Cache-Control');
header_remove('X-Robots-Tag');
ob_start();
(new BlogController())->blog('missing-blog');
$missingBlogPage = (string)ob_get_clean();
check(http_response_code() === 404
    && str_contains($missingBlogPage, 'data-error-kind="blog-not-found"')
    && str_contains($missingBlogPage, '<html lang="en" data-design="instance"')
    && str_contains($missingBlogPage, 'font-family:"Inklet SF Pro",Arial,sans-serif'),
    'Missing blogs render a general instance 404 page');
http_response_code(200);
header_remove('Cache-Control');
header_remove('X-Robots-Tag');
$pdo->exec("INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(1,'A title','a-title','### A title\n\nBody','draft',1,1)");
$postReportRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '198.51.100.27';
$postReportLimitFirst = Community::consumePostReportRateLimit($pdo, 1);
$postReportLimitDuplicate = Community::consumePostReportRateLimit($pdo, 1);
$_SERVER['REMOTE_ADDR'] = '198.51.100.28';
$postReportLimitOtherAddress = Community::consumePostReportRateLimit($pdo, 1);
check($postReportLimitFirst && !$postReportLimitDuplicate && $postReportLimitOtherAddress,
    'A connection can report the same post only once per cooldown without blocking other readers');
if ($postReportRemoteAddress === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $postReportRemoteAddress;
}
$pdo->exec('SAVEPOINT anonymous_reactions_test');
$reactionToken = str_repeat('a', 64);
$_COOKIE[Reactions::cookieName()] = $reactionToken;
$visitorHash = Reactions::visitorHash();
unset($_COOKIE[Reactions::cookieName()]);
$pdo->prepare('INSERT INTO post_reactions(post_id,visitor_hash,reaction,created_at,updated_at) VALUES(1,?,?,?,?)')
    ->execute([$visitorHash, 'love', time(), time()]);
$reactionCounts = Reactions::counts($pdo, 1);
$duplicateReactionRejected = false;
try {
    $pdo->prepare('INSERT INTO post_reactions(post_id,visitor_hash,reaction,created_at,updated_at) VALUES(1,?,?,?,?)')
        ->execute([$visitorHash, 'thanks', time(), time()]);
} catch (PDOException) {
    $duplicateReactionRejected = true;
}
check($reactionCounts['love'] === 1 && $reactionCounts['thanks'] === 0 && $duplicateReactionRejected
    && is_string($visitorHash) && preg_match('/^[a-f0-9]{64}$/D', $visitorHash) === 1
    && $visitorHash !== $reactionToken && Reactions::current($pdo, 1, $visitorHash) === 'love',
    'A browser has one active reaction per post, represented by a keyed hash and aggregate totals');
$originalRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '192.0.2.44';
Reactions::consumeRateLimit($pdo);
$storedRateIdentity = (string)$pdo->query('SELECT address_hash FROM reaction_rate_limits LIMIT 1')->fetchColumn();
check($storedRateIdentity !== '' && $storedRateIdentity !== '192.0.2.44'
    && preg_match('/^[a-f0-9]{64}$/D', $storedRateIdentity) === 1,
    'Reaction rate limiting stores only an HMAC of REMOTE_ADDR');
$_SERVER['REMOTE_ADDR'] = '192.0.2.45';
$allowedReactionRequests = 0;
for ($attempt = 0; $attempt < 13; $attempt++) {
    if (Reactions::consumeRateLimit($pdo)) {
        $allowedReactionRequests++;
    }
}
check($allowedReactionRequests === 12, 'Anonymous reaction requests are throttled per hashed client address');
if ($originalRemoteAddress === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $originalRemoteAddress;
}
$pdo->exec('DELETE FROM posts WHERE id=1');
$reactionCascadeCount = (int)$pdo->query('SELECT COUNT(*) FROM post_reactions WHERE post_id=1')->fetchColumn();
$pdo->exec('ROLLBACK TO anonymous_reactions_test');
$pdo->exec('RELEASE anonymous_reactions_test');
check($reactionCascadeCount === 0, 'Post deletion cascades anonymous reaction records');
$GLOBALS['config']['url'] = 'http://localhost:8080';
$draftShareOriginalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
$draftShareOriginalPost = $_POST;
$draftShareOriginalSession = $_SESSION;
$_SESSION['user_id'] = 1;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Security::csrf(), 'action' => 'create'];
ob_start();
(new DashboardController())->draftShare('1');
ob_end_clean();
$firstDraftShareToken = $_SESSION['_draft_share_flash']['token'] ?? '';
$storedDraftShareHash = (string)$pdo->query('SELECT token_hash FROM draft_shares WHERE post_id=1')->fetchColumn();
check(
    is_string($firstDraftShareToken)
        && preg_match('/^[a-f0-9]{64}$/D', $firstDraftShareToken) === 1
        && hash_equals($storedDraftShareHash, hash('sha256', $firstDraftShareToken))
        && $storedDraftShareHash !== $firstDraftShareToken,
    'Draft share creation generates a cryptographic token and stores only its hash'
);
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
(new DashboardController())->edit('1');
$draftShareEditorHtml = (string)ob_get_clean();
check(
    str_contains($draftShareEditorHtml, 'http://localhost:8080/draft-preview/' . $firstDraftShareToken)
        && !isset($_SESSION['_draft_share_flash']),
    'New draft share link is shown once to the owner in the editor'
);
check(
    str_contains($draftShareEditorHtml, 'data-design="instance"')
        && str_contains($draftShareEditorHtml, 'href="/assets/css/layout.css?v=')
        && str_contains($layoutCss, '@media(prefers-color-scheme:dark){html[data-design="instance"]'),
    'Instance pages use the system color-scheme preference'
);
check(
    str_contains($draftShareEditorHtml, 'href="/assets/css/editor.css?v=')
        && str_contains($editorCss, '.editor-publish-menu{position:fixed;top:1rem;right:1rem;left:1rem;width:auto;')
        && str_contains($editorCss, 'max-height:calc(100dvh - 2rem);transform:none;overflow-y:auto'),
    'Mobile publish options remain within the viewport and scroll when needed'
);
ob_start();
(new BlogController())->blog('test');
$publicBlogHtml = (string)ob_get_clean();
check(!str_contains($publicBlogHtml, 'A title'), 'Shared drafts remain absent from public blog listings');
set_setting('community_verification_enabled', '1');
$originalBadgePostStatus = (string)$pdo->query('SELECT status FROM posts WHERE id=1')->fetchColumn();
$pdo->exec("UPDATE posts SET status='published' WHERE id=1");
ob_start();
(new BlogController())->blog('test');
$unverifiedPublishedBlogHtml = (string)ob_get_clean();
check(!str_contains($unverifiedPublishedBlogHtml, 'verified-writing-badge.svg'),
    'Unverified public blogs do not display the writing badge');
$originalBlogVerification = $pdo->query('SELECT verified_at,verified_by FROM blogs WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')->execute([time(), 1, 1]);
ob_start();
(new BlogController())->blog('test');
$verifiedBlogHtml = (string)ob_get_clean();
check(str_contains($verifiedBlogHtml, '<h1>Test<img class="verified-blog-badge verified-blog-badge--title" src="/assets/svg/verified-writing-badge.svg"')
    && str_contains($verifiedBlogHtml, 'class="site-brand"')
    && str_contains($verifiedBlogHtml, 'src="/assets/svg/verified-writing-badge.svg"'),
    'Verified public blogs display the writing badge in the header and beside the blog title');
set_setting('community_verification_enabled', '0');
ob_start();
(new BlogController())->blog('test');
$pausedVerificationHtml = (string)ob_get_clean();
check(!str_contains($pausedVerificationHtml, 'verified-writing-badge.svg'),
    'Disabling verification hides badges for approvals that remain stored');
$pdo->prepare('UPDATE posts SET status=? WHERE id=1')->execute([$originalBadgePostStatus]);
if (is_array($originalBlogVerification)) {
    $pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')
        ->execute([$originalBlogVerification['verified_at'], $originalBlogVerification['verified_by'], 1]);
}
set_setting('community_verification_enabled', $previousVerificationEnabled);
check(str_contains($publicBlogHtml, 'data-design="blog"')
    && str_contains($publicBlogHtml, 'data-blog-style="paper"')
    && str_contains($publicBlogHtml, 'data-error-kind="empty-blog"')
    && str_contains($publicBlogHtml, 'data-live-feed')
    && str_contains($publicBlogHtml, '/assets/js/blog-live.js')
    && str_contains($publicBlogHtml, 'class="blog-search"')
    && str_contains($publicBlogHtml, 'name="blog" value="test"'),
    'Empty public blogs show their themed state and keep scoped search available');
$pdo->exec("UPDATE blogs SET visual_theme='notebook',title_font='playfair-display',article_font='inter',code_font='jetbrains-mono' WHERE id=1");
$pdo->exec("UPDATE posts SET status='published' WHERE id=1");
$pdo->prepare(
    'INSERT INTO blog_reaction_settings(blog_id,enabled) VALUES(?,?)
     ON CONFLICT(blog_id) DO UPDATE SET enabled=excluded.enabled'
)->execute([1, 1]);
$originalReactionOrderSignature = $pdo->query('SELECT signature FROM blog_metadata WHERE blog_id=1')->fetchColumn();
$pdo->prepare(
    'INSERT INTO blog_metadata(blog_id,signature,footnote_margin_notes) VALUES(?,?,0)
     ON CONFLICT(blog_id) DO UPDATE SET signature=excluded.signature'
)->execute([1, 'Reaction order signature']);
ob_start();
(new BlogController())->blog('test');
$notebookBlogHtml = (string)ob_get_clean();
ob_start();
(new BlogController())->blogPost('test', 'a-title');
$notebookPostHtml = (string)ob_get_clean();
check(str_contains($notebookBlogHtml, 'class="blog-post-feed" data-live-feed')
    && str_contains($notebookBlogHtml, '/assets/js/blog-live.js')
    && str_contains($notebookBlogHtml, 'id="toast-stack"'),
    'Public blog post lists enable live refresh and render the shared toast stack');
check(
    str_contains($notebookBlogHtml, 'data-blog-style="notebook"')
        && str_contains($notebookPostHtml, 'data-blog-style="notebook"')
        && str_contains($notebookPostHtml, 'href="/assets/css/layout.css?v=')
        && !str_contains($notebookPostHtml, 'href="/assets/css/editor.css?v=')
        && str_contains($layoutCss, 'html[data-blog-style="notebook"] main')
        && str_contains($notebookPostHtml, '--blog-title-font:"Inklet Playfair Display", Georgia, serif')
        && str_contains($notebookPostHtml, '--blog-article-font:"Inklet Inter", Arial, sans-serif')
        && str_contains($notebookPostHtml, '--blog-code-font:"Inklet JetBrains Mono", monospace')
        && str_contains($layoutCss, '.post-body pre{font-size:.9em;line-height:1.55}')
        && str_contains($layoutCss, '.post-body code{padding:.12em .32em;border-radius:.3em;background:color-mix')
        && str_contains($layoutCss, '.post-body pre code{padding:0;border-radius:0;background:transparent;font-size:inherit}')
        && str_contains($notebookPostHtml, '/assets/fonts/playfair-display-v40-latin-regular.woff2'),
    'Selected visual styles and fonts apply to public blog and post pages'
);
$articleEnd = strpos($notebookPostHtml, '</article>');
$reactionSection = strpos($notebookPostHtml, '<section class="post-reactions"');
$reportTrigger = strpos($notebookPostHtml, 'data-report-trigger');
$signatureAfterReactions = strpos($notebookPostHtml, 'class="blog-signature blog-signature--after-reactions"');
$readingProgressPosition = strpos($notebookPostHtml, '<div id="reading-progress"');
$mainPosition = strpos($notebookPostHtml, '<main>');
check($articleEnd !== false
    && $reactionSection !== false
    && $reportTrigger !== false
    && $signatureAfterReactions !== false
    && $readingProgressPosition !== false
    && $mainPosition !== false
    && $readingProgressPosition < $mainPosition
    && $reactionSection > $articleEnd
    && $reportTrigger > $reactionSection
    && $signatureAfterReactions > $reactionSection
    && str_contains($notebookPostHtml, 'data-reaction-trigger')
    && str_contains($notebookPostHtml, 'aria-label="Report this post"')
    && preg_match('/data-report-panel hidden/', $notebookPostHtml) === 1
    && str_contains($notebookPostHtml, 'Security question:')
    && str_contains($notebookPostHtml, '/assets/js/post-report.js')
    && str_contains($notebookPostHtml, 'aria-expanded="false"')
    && preg_match('/data-reaction-picker[^>]*hidden/', $notebookPostHtml) === 1
    && str_contains($notebookPostHtml, '/assets/thumbs-up.svg')
    && str_contains($notebookPostHtml, 'rel="preload" as="image" href="/assets/thumbs-up.svg" fetchpriority="high"')
    && preg_match('/data-reaction-total="love"[^>]*hidden/', $notebookPostHtml) === 1
    && !str_contains($notebookPostHtml, 'A little appreciation')
    && !str_contains($notebookPostHtml, 'post-reactions__remove'),
    'Post reactions and report controls render together above the blog signature');
if ($originalReactionOrderSignature === false) {
    $pdo->exec('DELETE FROM blog_metadata WHERE blog_id=1');
} else {
    $pdo->prepare('UPDATE blog_metadata SET signature=? WHERE blog_id=?')->execute([$originalReactionOrderSignature, 1]);
}
$previousCommunityMode = setting('mode', 'single');
$previousCommunityVerification = setting('community_verification_enabled', '0');
set_setting('mode', 'multi');
set_setting('community_verification_enabled', '1');
$pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')->execute([time(), 1, 1]);
ob_start();
(new BlogController())->home();
$verifiedOverviewHtml = (string)ob_get_clean();
check(str_contains($verifiedOverviewHtml, '<a href="/blog/test">Test</a> <img class="verified-blog-badge"')
    && str_contains($verifiedOverviewHtml, 'src="/assets/svg/verified-writing-badge.svg"'),
    'Verified blog badge appears beside its name in the instance overview');
$pdo->prepare('UPDATE blogs SET verified_at=NULL,verified_by=NULL WHERE id=?')->execute([1]);
set_setting('mode', $previousCommunityMode);
set_setting('community_verification_enabled', $previousCommunityVerification);
$reachReport = $pdo->prepare(
    'INSERT INTO post_reports(post_id,blog_id,owner_user_id,reason,details,post_title,post_url,status,created_at)
     VALUES(?,?,?,?,?,?,?,?,?)'
);
$reachReport->execute([
    1,
    1,
    1,
    'other',
    'Please review this published post.',
    'A title',
    'http://localhost:8080/blog/test/a-title',
    'reviewing',
    time(),
]);
$reachReportId = (int)$pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO community_reach_restrictions(report_id,target_type,target_id,created_at)
     VALUES(?,?,?,?)'
)->execute([$reachReportId, 'post', 1, time()]);
check(BlogReach::isPostRestricted($pdo, 1, 1), 'Post-level reach restrictions are recognized');
$_GET = [];
ob_start();
(new BlogController())->blogPost('test', 'a-title');
$restrictedPostHtml = (string)ob_get_clean();
check(http_response_code() === 404
    && str_contains($restrictedPostHtml, 'data-error-kind="post-restricted"')
    && str_contains($restrictedPostHtml, 'data-design="blog"'),
    'Restricted posts show a themed 404 to visitors');
http_response_code(200);
header_remove('Cache-Control');
header_remove('X-Robots-Tag');
ob_start();
(new DashboardController())->edit('1');
$restrictedPostEditorHtml = (string)ob_get_clean();
check(str_contains($restrictedPostEditorHtml, 'name="title" value="A title"'),
    'Authors can still edit a post while its public reach is restricted');
$pdo->prepare('DELETE FROM community_reach_restrictions WHERE report_id=?')->execute([$reachReportId]);
$pdo->prepare('DELETE FROM post_reports WHERE id=?')->execute([$reachReportId]);
$reachReport->execute([
    1,
    1,
    1,
    'other',
    'Please review this blog.',
    'A title',
    'http://localhost:8080/blog/test/a-title',
    'reviewing',
    time(),
]);
$reachReportId = (int)$pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO community_reach_restrictions(report_id,target_type,target_id,created_at)
     VALUES(?,?,?,?)'
)->execute([$reachReportId, 'blog', 1, time()]);
ob_start();
(new BlogController())->blog('test');
$restrictedBlogHtml = (string)ob_get_clean();
check(http_response_code() === 404
    && str_contains($restrictedBlogHtml, 'data-error-kind="blog-restricted"')
    && str_contains($restrictedBlogHtml, 'data-design="blog"'),
    'Restricted blogs have their own themed 404 page');
http_response_code(200);
header_remove('Cache-Control');
header_remove('X-Robots-Tag');
$pdo->prepare(
    'INSERT INTO community_announcements(title,body_markdown,display_mode,status,published_at,created_at)
     VALUES(?,?,?,?,?,?)'
)->execute(['Admin announcement test', 'Original message', 'persistent', 'published', time(), time()]);
$adminAnnouncementId = (int)$pdo->lastInsertId();
$previousAdminFlag = (int)$pdo->query('SELECT is_admin FROM users WHERE id=1')->fetchColumn();
$previousAdminSession = $_SESSION;
$pdo->exec('UPDATE users SET is_admin=1 WHERE id=1');
$pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')->execute([time(), 1, 1]);
set_setting('community_verification_enabled', '1');
$_SESSION = ['user_id' => 1];
ob_start();
(new CommunityAdminController())->index();
$communityAdminHtml = (string)ob_get_clean();
check(str_contains($communityAdminHtml, 'Restore public reach')
    && str_contains($communityAdminHtml, 'class="community-messages-link"')
    && str_contains($communityAdminHtml, 'mask:url("/assets/envelope.svg")')
    && str_contains($communityAdminHtml, 'rel="preload" as="image" href="/assets/envelope.svg" fetchpriority="high"')
    && str_contains($communityAdminHtml, '/assets/js/community-nav.js?v=')
    && str_contains($communityAdminHtml, '/admin/community/announcement/' . $adminAnnouncementId . '/edit')
    && str_contains($communityAdminHtml, '/admin/community/announcement/' . $adminAnnouncementId . '/delete')
    && str_contains($communityAdminHtml, '/admin/community/blog/1/revoke-verification'),
    'Community admin page renders reach restoration, announcement editing/deletion, and verification revocation actions');
check(str_contains($communityAdminHtml, '.community-message-list{display:grid;gap:.45rem;')
    && str_contains($communityAdminHtml, '.community-message{margin:0;padding:.65rem .75rem;'),
    'Community conversations use compact, consistent message spacing');
check(str_contains($communityAdminHtml, '.community-announcement{display:grid;grid-template-columns:minmax(0,1fr) auto;')
    && str_contains($communityAdminHtml, '.community-announcement>div:first-child{display:grid;')
    && str_contains($communityAdminHtml, '.community-announcement__actions{display:flex;align-items:center;justify-content:flex-end;flex-wrap:nowrap;')
    && str_contains($communityAdminHtml, 'name="verified_blog_signature_max_length"')
    && str_contains($communityAdminHtml, 'name="verified_custom_css_mode"'),
    'Announcement cards use compact aligned actions and verified benefits expose signature and CSS policies');
$originalCommunityRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
$originalCommunityPost = $_POST;
$_SERVER['REQUEST_METHOD'] = 'POST';
$communityCsrf = Security::csrf();
$previousCommunityBenefitSettings = [];
foreach ([
    'community_verification_enabled',
    'community_reports_enabled',
    'verified_mastodon_account_limit',
    'verified_bluesky_account_limit',
    'verified_reactions_mode',
    'verified_blog_signature_max_length',
    'verified_custom_css_mode',
] as $benefitSettingKey) {
    $previousCommunityBenefitSettings[$benefitSettingKey] = setting($benefitSettingKey);
}
$_POST = [
    '_csrf' => $communityCsrf,
    'community_verification_enabled' => '1',
    'community_reports_enabled' => '1',
    'verified_mastodon_account_limit' => '',
    'verified_bluesky_account_limit' => '',
    'verified_reactions_mode' => 'all',
    'verified_blog_signature_max_length' => '40000',
    'verified_custom_css_mode' => 'verified_only',
];
(new CommunityAdminController())->saveSettings();
check(setting('verified_blog_signature_max_length') === '40000'
    && setting('verified_custom_css_mode') === 'verified_only',
    'Administrators can save the verified signature limit and custom CSS access policy');
$_POST = [
    '_csrf' => $communityCsrf,
    'title' => 'Updated announcement',
    'body' => 'Updated message',
    'display_mode' => 'once',
    'expires_at' => '',
];
(new CommunityAdminController())->updateAnnouncement((string)$adminAnnouncementId);
$updatedAnnouncement = $pdo->query(
    'SELECT title,body_markdown,display_mode FROM community_announcements WHERE id=' . $adminAnnouncementId
)->fetch(PDO::FETCH_ASSOC);
check(is_array($updatedAnnouncement)
    && $updatedAnnouncement['title'] === 'Updated announcement'
    && $updatedAnnouncement['body_markdown'] === 'Updated message'
    && $updatedAnnouncement['display_mode'] === 'once',
    'Administrators can edit announcement content and display settings');
$_POST = ['_csrf' => $communityCsrf];
(new CommunityAdminController())->deleteAnnouncement((string)$adminAnnouncementId);
check((int)$pdo->query(
    'SELECT COUNT(*) FROM community_announcements WHERE id=' . $adminAnnouncementId
)->fetchColumn() === 0, 'Administrators can permanently delete announcements');
$_POST = ['_csrf' => $communityCsrf, 'note' => ''];
(new CommunityAdminController())->revokeVerification('1');
check($pdo->query('SELECT verified_at FROM blogs WHERE id=1')->fetchColumn() === null,
    'Administrators can revoke a blog verification');
if ($originalCommunityRequestMethod === null) {
    unset($_SERVER['REQUEST_METHOD']);
} else {
    $_SERVER['REQUEST_METHOD'] = $originalCommunityRequestMethod;
}
$_POST = $originalCommunityPost;
$pdo->prepare('UPDATE blogs SET verified_at=NULL,verified_by=NULL WHERE id=?')->execute([1]);
$pdo->prepare('UPDATE users SET is_admin=? WHERE id=1')->execute([$previousAdminFlag]);
$_SESSION = $previousAdminSession;
foreach ($previousCommunityBenefitSettings as $key => $value) {
    set_setting($key, $value);
}
$pdo->prepare('DELETE FROM community_reach_restrictions WHERE report_id=?')->execute([$reachReportId]);
$pdo->prepare('DELETE FROM post_reports WHERE id=?')->execute([$reachReportId]);
$reactionGetRoute = false;
foreach (require dirname(__DIR__) . '/routes.php' as $route) {
    if ($route[0] === 'GET' && $route[1] === '~^/posts/([0-9]+)/reactions$~'
        && $route[2] === [ReactionController::class, 'counts']) {
        $reactionGetRoute = true;
        break;
    }
}
$originalRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
$originalReactionRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '192.0.2.46';
ob_start();
(new ReactionController())->counts('1');
$liveReactionPayload = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
check($reactionGetRoute
    && http_response_code() === 200
    && isset($liveReactionPayload['counts']['love'])
    && array_key_exists('current', $liveReactionPayload),
    'Public reaction polling returns aggregate counts and the current browser reaction');
if ($originalRequestMethod === null) {
    unset($_SERVER['REQUEST_METHOD']);
} else {
    $_SERVER['REQUEST_METHOD'] = $originalRequestMethod;
}
if ($originalReactionRemoteAddress === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $originalReactionRemoteAddress;
}
$pdo->prepare('UPDATE blog_reaction_settings SET enabled=0 WHERE blog_id=?')->execute([1]);
$pdo->exec("UPDATE posts SET status='draft' WHERE id=1");
$pdo->exec("UPDATE blogs SET visual_theme='paper',title_font='system',article_font='system',code_font='system' WHERE id=1");
$originalBlogDesign = $pdo->query(
    'SELECT theme,accent_color,background_color,text_color FROM blogs WHERE id=1'
)->fetch(PDO::FETCH_ASSOC);
$pdo->exec(
    "UPDATE blogs SET theme='system',accent_color='#123456',background_color='#123456',text_color='#123456' WHERE id=1"
);
ob_start();
(new BlogController())->blog('test');
$systemBlogHtml = (string)ob_get_clean();
check(
    str_contains($systemBlogHtml, 'data-design="system"')
        && str_contains($systemBlogHtml, ':root{--accent:#315f56;--background:#faf9f6;--text:#252525;')
        && str_contains($systemBlogHtml, 'html[data-design="instance"],html[data-design="system"]{--accent:#a9d2bf;--background:#1b2223;'),
    'System blog theme follows the instance light and dark colors'
);
$restoreBlogDesign = $pdo->prepare(
    'UPDATE blogs SET theme=?,accent_color=?,background_color=?,text_color=? WHERE id=1'
);
$restoreBlogDesign->execute([
    $originalBlogDesign['theme'],
    $originalBlogDesign['accent_color'],
    $originalBlogDesign['background_color'],
    $originalBlogDesign['text_color'],
]);
$draftShareViewsBefore = (int)$pdo->query('SELECT COUNT(*) FROM post_view_counts WHERE post_id=1')->fetchColumn();
ob_start();
(new BlogController())->draftPreview($firstDraftShareToken);
$draftPreviewHtml = (string)ob_get_clean();
$draftShareViewsAfter = (int)$pdo->query('SELECT COUNT(*) FROM post_view_counts WHERE post_id=1')->fetchColumn();
check(
    str_contains($draftPreviewHtml, 'Unpublished draft preview')
        && str_contains($draftPreviewHtml, '<h3>A title</h3>')
        && str_contains($draftPreviewHtml, 'name="robots" content="noindex,nofollow"')
        && !str_contains($draftPreviewHtml, 'rel="canonical"')
        && $draftShareViewsBefore === $draftShareViewsAfter,
    'Draft share renders an unlisted preview without counting a public view'
);
check(DraftSharing::findDraftByToken('invalid-token') === null,
    'Malformed draft-share tokens are rejected');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Security::csrf(), 'action' => 'create'];
ob_start();
(new DashboardController())->draftShare('1');
ob_end_clean();
$replacementDraftShareToken = $_SESSION['_draft_share_flash']['token'] ?? '';
check(
    is_string($replacementDraftShareToken)
        && $replacementDraftShareToken !== $firstDraftShareToken
        && DraftSharing::findDraftByToken($firstDraftShareToken) === null
        && DraftSharing::findDraftByToken($replacementDraftShareToken) !== null,
    'Regenerating a draft share invalidates its previous link'
);
$_POST = ['_csrf' => Security::csrf(), 'action' => 'revoke'];
ob_start();
(new DashboardController())->draftShare('1');
ob_end_clean();
check(DraftSharing::findDraftByToken($replacementDraftShareToken) === null
    && !DraftSharing::hasActiveLink(1),
    'Revoking a draft share immediately invalidates its link');
$_POST = $draftShareOriginalPost;
$_SESSION = $draftShareOriginalSession;
if ($draftShareOriginalMethod === null) {
    unset($_SERVER['REQUEST_METHOD']);
} else {
    $_SERVER['REQUEST_METHOD'] = $draftShareOriginalMethod;
}
$pendingFilename = str_repeat('d', 64) . '.png';
$pdo->prepare(
    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)'
)->execute([1, $pendingFilename, 'image/png', 100, 1, 1, time()]);
$pendingMediaId = (int)$pdo->lastInsertId();
$pendingMediaToken = str_repeat('e', 64);
$pdo->prepare('INSERT INTO editor_media_uploads(media_id,token,created_at) VALUES(?,?,?)')
    ->execute([$pendingMediaId, $pendingMediaToken, time()]);
MediaUploads::attachPendingToPost(1, 1, $pendingMediaToken, [$pendingMediaId], $pdo);
check(
    (int)$pdo->query('SELECT COUNT(*) FROM post_media WHERE post_id=1 AND media_id=' . $pendingMediaId)->fetchColumn() === 1
        && (int)$pdo->query('SELECT COUNT(*) FROM editor_media_uploads WHERE media_id=' . $pendingMediaId)->fetchColumn() === 0,
    'Verified editor uploads are attached to a post when it is saved'
);
$pdo->prepare('DELETE FROM post_media WHERE post_id=? AND media_id=?')->execute([1, $pendingMediaId]);
$pdo->prepare('DELETE FROM media_assets WHERE id=?')->execute([$pendingMediaId]);
$unverifiedFilename = str_repeat('f', 64) . '.png';
$pdo->prepare(
    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)'
)->execute([1, $unverifiedFilename, 'image/png', 100, 1, 1, time()]);
$unverifiedId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO editor_media_uploads(media_id,token,created_at) VALUES(?,?,?)')
    ->execute([$unverifiedId, str_repeat('1', 64), time()]);
$unverifiedRejected = false;
try {
    MediaUploads::attachPendingToPost(1, 1, str_repeat('2', 64), [$unverifiedId], $pdo);
} catch (MediaUploadException) {
    $unverifiedRejected = true;
}
check(
    $unverifiedRejected
        && (int)$pdo->query('SELECT COUNT(*) FROM post_media WHERE media_id=' . $unverifiedId)->fetchColumn() === 0,
    'Only uploads from the current editor token can be attached to a post'
);
$pdo->prepare('DELETE FROM media_assets WHERE id=?')->execute([$unverifiedId]);
check(unique_post_slug('A title', $pdo, 1) === 'a-title-2', 'Post slugs avoid collisions within a blog');
check(valid_username('ronny.dev') && !valid_username('bad name'), 'Usernames follow the allowed format');
$pdo->exec("INSERT INTO user_profiles(user_id,username) VALUES(1,'ronny')");
check(unique_username('ronny', $pdo) === 'ronny-2', 'Generated usernames avoid collisions');

check(App::validPublicUrl('https://blog.example.org') && !App::validPublicUrl('http://blog.example.org')
    && !App::validPublicUrl('https://blog.example.org/path') && App::validPublicUrl('http://localhost:8080'),
    'Public URL allows HTTPS origins and local HTTP, but rejects external HTTP and paths');
set_setting('public_url', 'https://blog.example.org');
$GLOBALS['config']['url'] = 'http://localhost:8080';
check(App::config('url') === 'https://blog.example.org', 'Administrator public URL overrides APP_URL consistently');
set_setting('public_url', '');
set_setting('klipy_api_key_encrypted', '');
check(!Klipy::isConfigured(), 'GIF search stays disabled without a KLIPY API key');
$encryptedKlipyKey = Security::encrypt('klipy-test-api-key');
set_setting('klipy_api_key_encrypted', $encryptedKlipyKey);
check(Klipy::isConfigured()
    && setting('klipy_api_key_encrypted') !== 'klipy-test-api-key'
    && Security::decrypt(setting('klipy_api_key_encrypted')) === 'klipy-test-api-key'
    && Klipy::clientKey() === 'klipy-test-api-key',
    'Configured KLIPY API keys are encrypted at rest and exposed to the editor client');
set_setting('klipy_api_key_encrypted', '');
$originalSetupToken = [array_key_exists('SETUP_TOKEN', $_ENV), $_ENV['SETUP_TOKEN'] ?? null];
$originalRequestMethod = [array_key_exists('REQUEST_METHOD', $_SERVER), $_SERVER['REQUEST_METHOD'] ?? null];
$originalPost = $_POST;
$originalSession = $_SESSION;
unset($_ENV['SETUP_TOKEN']);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SESSION = [];
ob_start();
(new InstallController())->setup();
$lockedSetupHtml = (string)ob_get_clean();
check(str_contains($lockedSetupHtml, 'Initial setup is locked')
    && !str_contains($lockedSetupHtml, 'name="setup_token"'),
    'Initial administrator setup stays locked when no setup token is configured');
$_ENV['SETUP_TOKEN'] = str_repeat('a', 64);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = [];
$setupCsrf = Security::csrf();
$_POST = [
    '_csrf' => $setupCsrf,
    'setup_token' => str_repeat('b', 64),
    'blog_name' => 'Unclaimed blog',
    'username' => 'unclaimed',
    'email' => 'unclaimed@example.org',
    'password' => 'a-strong-enough-password',
    'password_confirmation' => 'a-strong-enough-password',
];
ob_start();
(new InstallController())->setup();
$invalidSetupHtml = (string)ob_get_clean();
check(str_contains($invalidSetupHtml, 'The setup token is invalid')
    && (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_admin=1')->fetchColumn() === 0,
    'Initial administrator setup rejects an invalid one-time token');
if ($originalSetupToken[0]) {
    $_ENV['SETUP_TOKEN'] = $originalSetupToken[1];
} else {
    unset($_ENV['SETUP_TOKEN']);
}
if ($originalRequestMethod[0]) {
    $_SERVER['REQUEST_METHOD'] = $originalRequestMethod[1];
} else {
    unset($_SERVER['REQUEST_METHOD']);
}
$_POST = $originalPost;
$_SESSION = $originalSession;
$_GET = [];
set_setting('mode', 'single');
$pdo->beginTransaction();
$pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('other@example.org','hash','active',0,2)");
$pdo->exec("INSERT INTO blogs(user_id,title,slug,created_at,visibility) VALUES(2,'Other blog','other',2,'public')");
$pdo->exec(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,'Root link test','root-link-test','Body','published',2,2,2)"
);
$pdo->exec(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(2,'Other account post','other-account-post','Body','published',2,2,2)"
);
set_setting('mode', 'single');
ob_start();
(new BlogController())->home();
$singleUserHome = (string)ob_get_clean();
check(str_contains($singleUserHome, '<h1>Test</h1>')
    && str_contains($singleUserHome, 'class="blog-post-feed" data-live-feed')
    && str_contains($singleUserHome, '/assets/js/blog-live.js')
    && str_contains($singleUserHome, 'rel="canonical" href="http://localhost:8080/"')
    && str_contains($singleUserHome, 'property="og:site_name"')
    && str_contains($singleUserHome, 'property="og:image" content="http://localhost:8080/assets/default-og.png"')
    && str_contains($singleUserHome, '"@type":"Blog"')
    && str_contains($singleUserHome, 'name="robots" content="index,follow"')
    && str_contains($singleUserHome, 'rel="manifest" href="/manifest.webmanifest?blog=test"')
    && str_contains($singleUserHome, 'rel="apple-touch-icon" sizes="180x180" href="/assets/app-icon-180.png"')
    && str_contains($singleUserHome, 'href="/blog/test/root-link-test"')
    && !str_contains($singleUserHome, 'Other account post'),
    'Single-user homepage serves the first account blog with public SEO and app metadata');
$_GET = ['blog' => 'other'];
ob_start();
(new BlogController())->manifest();
$otherBlogManifest = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
check($otherBlogManifest['name'] === 'Other blog'
    && $otherBlogManifest['start_url'] === '/blog/other'
    && $otherBlogManifest['display'] === 'standalone'
    && $otherBlogManifest['icons'][0]['sizes'] === '192x192'
    && $otherBlogManifest['icons'][1]['sizes'] === '512x512',
    'Blog-specific web app manifest uses the blog identity and installable icon sizes');
$pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('unlisted@example.org','hash','active',0,3)");
$unlistedUserId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)')
    ->execute([$unlistedUserId, 'Unlisted blog', 'unlisted-blog', 3]);
$unlistedBlogId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(?,?,?,'Hidden from public listings','published',3,3,3)"
)->execute([$unlistedBlogId, 'Unlisted story', 'unlisted-story']);
ob_start();
(new BlogController())->blog('unlisted-blog');
$unlistedBlogPage = (string)ob_get_clean();
check(str_contains($unlistedBlogPage, 'Unlisted story')
    && str_contains($unlistedBlogPage, 'data-design="blog"'),
    'Unlisted blogs remain directly accessible to readers with the link');
$pdo->exec("UPDATE blogs SET visibility='unlisted' WHERE id=1");
ob_start();
(new BlogController())->home();
$unlistedSingleHome = (string)ob_get_clean();
check(!str_contains($unlistedSingleHome, 'Root link test')
    && !str_contains($unlistedSingleHome, 'Unlisted story'),
    'Unlisted posts do not appear on the single-blog homepage');
$_SESSION = [];
$pdo->exec("UPDATE blogs SET visibility='private' WHERE id=1");
ob_start();
(new BlogController())->home();
$privateAnonymousHome = (string)ob_get_clean();
$_SESSION = ['user_id' => 1];
ob_start();
(new BlogController())->home();
$privateOwnerHome = (string)ob_get_clean();
check(!str_contains($privateAnonymousHome, 'Root link test')
    && str_contains($privateOwnerHome, 'Root link test'),
    'Private primary blog is shown at the single-user homepage only to its owner');
$_SESSION = [];
$returnPathMethod = new ReflectionMethod(BlogController::class, 'safeBlogReturnPath');
check($returnPathMethod->invoke(new BlogController(), 'test', '/blog/test/unlock') === '/blog/test'
    && $returnPathMethod->invoke(new BlogController(), 'test', '/blog/test/root-link-test') === '/blog/test/root-link-test',
    'Password unlock rejects its reserved endpoint as a redirect destination');
$pdo->exec("UPDATE blogs SET visibility='public' WHERE id=1");
$_GET = [];
ob_start();
(new BlogController())->sitemap();
$sitemapXml = (string)ob_get_clean();
ob_start();
(new BlogController())->robots();
$robotsTxt = (string)ob_get_clean();
check(str_contains($sitemapXml, '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">')
    && str_contains($sitemapXml, '<loc>http://localhost:8080/</loc>')
    && str_contains($sitemapXml, '/blog/test/root-link-test')
    && !str_contains($sitemapXml, 'unlisted-blog')
    && !str_contains($sitemapXml, 'unlisted-story')
    && str_contains($robotsTxt, 'Sitemap: http://localhost:8080/sitemap.xml'),
    'Sitemap and robots endpoints expose public blog pages to search engines');
set_setting('mode', 'multi');
ob_start();
(new BlogController())->home();
$multiUserHome = (string)ob_get_clean();
check(str_contains($multiUserHome, '<h1>Thoughts. In peace.</h1>')
    && str_contains($multiUserHome, 'Other account post')
    && str_contains($multiUserHome, 'href="/blog/other"')
    && !str_contains($multiUserHome, 'Unlisted story'),
    'Multi-user homepage retains the cross-blog post feed and blog paths');
set_setting('mode', 'single');
$pdo->rollBack();
set_setting('mode', 'single');

$pdo->beginTransaction();
$pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('search@example.org','hash','active',0,1)");
$searchScopeUserId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO blogs(user_id,title,slug,created_at,visibility) VALUES(?,'Search scope','search-scope',1,'public')")
    ->execute([$searchScopeUserId]);
$searchScopeBlogId = (int)$pdo->lastInsertId();
$searchPosts = $pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,excerpt,body_markdown,status,created_at,updated_at,published_at)
     VALUES(?,?,?,?,?,'published',1,1,1)"
);
$searchPosts->execute([1, 'Cobalt lighthouse', 'search-lighthouse', '', 'A rare orchid appears in this body.']);
$searchPosts->execute([$searchScopeBlogId, 'Cobalt observatory', 'search-observatory', '', 'A distant star.']);
$_GET = ['q' => 'cobalt', 'blog' => 'test'];
ob_start();
(new BlogController())->search();
$blogScopedSearch = (string)ob_get_clean();
check(str_contains($blogScopedSearch, 'Cobalt lighthouse')
    && !str_contains($blogScopedSearch, 'Cobalt observatory')
    && str_contains($blogScopedSearch, 'data-design="blog"')
    && str_contains($blogScopedSearch, 'class="search-result"')
    && str_contains($blogScopedSearch, 'name="blog" value="test"')
    && str_contains($blogScopedSearch, 'Search: cobalt · Test'),
    'Blog search keeps results scoped and renders them with the searched blog design');
$_GET = ['q' => 'cobalt'];
ob_start();
(new BlogController())->search();
$globalSearch = (string)ob_get_clean();
check(str_contains($globalSearch, 'Cobalt lighthouse') && str_contains($globalSearch, 'Cobalt observatory'),
    'Global full-text search returns matching posts from all blogs');
$_GET = ['q' => 'orchid', 'blog' => 'test'];
ob_start();
(new BlogController())->search();
$bodySearch = (string)ob_get_clean();
check(str_contains($bodySearch, 'Cobalt lighthouse'),
    'Full-text search finds terms in post bodies');
$pdo->exec("UPDATE posts SET title='Quartz observatory',body_markdown='Violet nebula.' WHERE slug='search-lighthouse'");
$_GET = ['q' => 'lighthouse', 'blog' => 'test'];
ob_start();
(new BlogController())->search();
$staleSearch = (string)ob_get_clean();
check(!str_contains($staleSearch, 'Cobalt lighthouse') && !str_contains($staleSearch, 'Quartz observatory'),
    'Full-text index removes terms from edited posts');
$_GET = ['q' => 'quartz', 'blog' => 'test'];
ob_start();
(new BlogController())->search();
$updatedSearch = (string)ob_get_clean();
check(str_contains($updatedSearch, 'Quartz observatory'),
    'Full-text index adds terms from edited posts');
$pdo->exec("DELETE FROM posts WHERE slug='search-lighthouse'");
$_GET = ['q' => 'quartz', 'blog' => 'test'];
ob_start();
(new BlogController())->search();
$deletedSearch = (string)ob_get_clean();
check(!str_contains($deletedSearch, 'Quartz observatory'),
    'Full-text index removes deleted posts');
$pdo->rollBack();
$_GET = [];

$_SESSION = ['user_id' => 1];
$_SESSION = [];
$pdo->exec(
    "INSERT INTO captcha_configuration(id,provider,site_key,secret_encrypted,login_enabled,registration_enabled)
     VALUES(1,'none','','',0,0)"
);
$reportChallenge = Captcha::challenge('report');
preg_match('/^(\d+) \+ (\d+) = \?$/', (string)($reportChallenge['question'] ?? ''), $reportOperands);
$_POST = [
    'captcha_nonce' => $reportChallenge['nonce'] ?? '',
    'captcha_answer' => (string)((int)($reportOperands[1] ?? 0) + (int)($reportOperands[2] ?? 0)),
];
check(Captcha::enabledFor('report')
    && Captcha::configurationFor('report')['provider'] === 'self_hosted'
    && is_array($reportChallenge)
    && Captcha::verify('report')
    && !Captcha::verify('report'),
    'Post reports use a one-time self-hosted CAPTCHA when no provider is configured');
$pdo->exec("UPDATE captcha_configuration SET provider='self_hosted',login_enabled=1,registration_enabled=1 WHERE id=1");
$challenge = Captcha::challenge('login');
check(is_array($challenge), 'Self-hosted CAPTCHA generates a login challenge');
preg_match('/^(\d+) \+ (\d+) = \?$/', (string)$challenge['question'], $operands);
$_POST = [
    'captcha_nonce' => $challenge['nonce'],
    'captcha_answer' => (string)((int)$operands[1] + (int)$operands[2]),
];
check(Captcha::verify('login'), 'Self-hosted CAPTCHA accepts a correct answer');
check(!Captcha::verify('login'), 'Self-hosted CAPTCHA challenge cannot be replayed');
$capConfiguration = $pdo->prepare(
    "UPDATE captcha_configuration SET provider='cap',site_key='public-site-key',
     secret_encrypted=?,login_enabled=1,registration_enabled=1 WHERE id=1"
);
$capConfiguration->execute([Security::encrypt('cap-secret')]);
$pdo->prepare(
    "INSERT INTO captcha_provider_settings(id,cap_endpoint) VALUES(1,'https://cap.example.test')
     ON CONFLICT(id) DO UPDATE SET cap_endpoint=excluded.cap_endpoint"
)->execute();
check(Captcha::configurationFor('report')['provider'] === 'cap'
    && Captcha::challenge('report') === null
    && Captcha::capWidgetEndpoint() === 'https://cap.example.test/public-site-key/'
        && Captcha::capAssetsBase() === 'https://cap.example.test/assets'
        && Captcha::capWidgetScriptUrl() === 'https://cap.example.test/assets/widget.js'
        && in_array('https://cap.example.test', Captcha::contentSecurityPolicy()['script'], true)
        && in_array("'wasm-unsafe-eval'", Captcha::contentSecurityPolicy()['script'], true)
        && in_array('https://cap.example.test', Captcha::contentSecurityPolicy()['connect'], true),
    'Self-hosted Cap generates the widget endpoint and corresponding content security policy'
);
check(!Captcha::hasRequiredConfiguration(['provider' => 'none']), 'Under Attack cannot use the no-CAPTCHA provider');
$pdo->exec(
    "UPDATE captcha_configuration SET provider='self_hosted',site_key='',secret_encrypted='',
     login_enabled=1,registration_enabled=1 WHERE id=1"
);
$pdo->exec("UPDATE captcha_provider_settings SET cap_endpoint='' WHERE id=1");
check((int)UnderAttack::configuration()['cookie_hours'] === 24, 'Under Attack verification defaults to a 24-hour cookie');
check(in_array(24, UnderAttack::COOKIE_HOURS, true), 'Under Attack offers the default cookie duration as a selectable option');
$pdo->exec('UPDATE under_attack_configuration SET enabled=1 WHERE id=1');
check(
    UnderAttack::isActive()
        && !UnderAttack::isVerified()
        && !UnderAttack::isExemptPath('/blog/example')
        && UnderAttack::isExemptPath('/feed.xml')
        && UnderAttack::isExemptPath('/atom.xml')
        && UnderAttack::isExemptPath('/manifest.webmanifest')
        && UnderAttack::isExemptPath('/blog/example/feed.xml')
        && UnderAttack::isExemptPath('/cron/' . str_repeat('a', 64))
        && UnderAttack::isExemptPath('/assets/js/cap-widget-init.js')
        && !UnderAttack::isExemptPath('/login'),
    'Under Attack challenges dynamic pages but exempts feeds, app manifests, cron, and static assets'
);
$cookieExpiry = time() + 3600;
$_COOKIE[UnderAttack::cookieName()] = $cookieExpiry . '.'
    . hash_hmac('sha256', 'inklet-under-attack:' . $cookieExpiry, (string)App::config('key'));
check(UnderAttack::isVerified(), 'Valid Under Attack cookie bypasses repeat challenges');
$_COOKIE[UnderAttack::cookieName()] .= 'invalid';
check(!UnderAttack::isVerified(), 'Invalid Under Attack cookies are rejected');
$_COOKIE = [];
$pdo->exec('UPDATE under_attack_configuration SET enabled=0 WHERE id=1');
$_SESSION = ['user_id' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'title' => 'Designed blog',
    'description' => 'A customized blog',
    'show_view_count' => '1',
    'allow_reactions' => '1',
    'footnote_margin_notes' => '1',
    'post_word_goal' => '850',
    'theme' => 'forest',
    'visual_theme' => 'glass',
    'title_font' => 'playfair-display',
    'article_font' => 'inter',
    'code_font' => 'jetbrains-mono',
    'accent_color' => '#315b3c',
    'accent_color_custom' => '0',
    'background_color' => '#f0f3ec',
    'background_color_custom' => '0',
    'text_color' => '#202820',
    'text_color_custom' => '0',
];
$_FILES = [];
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check(
    $pdo->query('SELECT theme FROM blogs WHERE id=1')->fetchColumn() === 'forest',
    'Blog design settings persist a valid theme'
);
check(
    $pdo->query('SELECT visual_theme FROM blogs WHERE id=1')->fetchColumn() === 'glass',
    'Blog design settings persist the selected visual style separately from the color scheme'
);
check(
    $pdo->query('SELECT title_font FROM blogs WHERE id=1')->fetchColumn() === 'playfair-display'
        && $pdo->query('SELECT article_font FROM blogs WHERE id=1')->fetchColumn() === 'inter'
        && $pdo->query('SELECT code_font FROM blogs WHERE id=1')->fetchColumn() === 'jetbrains-mono',
    'Blog design settings persist the selected title, article, and code fonts'
);
check(
    $pdo->query('SELECT accent_color FROM blogs WHERE id=1')->fetchColumn() === null
        && $pdo->query('SELECT background_color FROM blogs WHERE id=1')->fetchColumn() === null
        && $pdo->query('SELECT text_color FROM blogs WHERE id=1')->fetchColumn() === null,
    'Theme palette values are not persisted as custom color overrides'
);
check(
    (int)$pdo->query('SELECT show_view_count FROM blog_view_settings WHERE blog_id=1')->fetchColumn() === 1,
    'Blog design settings persist public post view counts'
);
check(
    (int)$pdo->query('SELECT enabled FROM blog_reaction_settings WHERE blog_id=1')->fetchColumn() === 1,
    'Blog design settings persist the optional anonymous-reactions preference'
);
check(
    (int)$pdo->query('SELECT footnote_margin_notes FROM blog_metadata WHERE blog_id=1')->fetchColumn() === 1,
    'Blog design settings persist the optional margin-note preference'
);
check(
    (int)$pdo->query('SELECT post_word_goal FROM blog_metadata WHERE blog_id=1')->fetchColumn() === 850,
    'Blog design settings persist a per-post word goal'
);
$_POST['post_word_goal'] = '100001';
$_POST['theme'] = 'forest';
ob_start();
(new BlogSettingsController())->settings();
$invalidWordGoalSettings = (string)ob_get_clean();
check(
    (int)$pdo->query('SELECT post_word_goal FROM blog_metadata WHERE blog_id=1')->fetchColumn() === 850
        && str_contains($invalidWordGoalSettings, 'Please check the blog title'),
    'Blog design rejects word goals outside the supported range'
);
$_POST['post_word_goal'] = '';
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check(
    (int)$pdo->query('SELECT post_word_goal FROM blog_metadata WHERE blog_id=1')->fetchColumn() === 0,
    'An empty blog word goal disables the target'
);
$_POST['post_word_goal'] = '850';
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
unset($_POST['show_view_count'], $_POST['allow_reactions'], $_POST['footnote_margin_notes']);
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check(
    (int)$pdo->query('SELECT show_view_count FROM blog_view_settings WHERE blog_id=1')->fetchColumn() === 0,
    'Unchecking public post view counts disables the public display'
);
check(
    (int)$pdo->query('SELECT enabled FROM blog_reaction_settings WHERE blog_id=1')->fetchColumn() === 0,
    'Omitting the anonymous-reactions option disables it'
);
check(
    (int)$pdo->query('SELECT footnote_margin_notes FROM blog_metadata WHERE blog_id=1')->fetchColumn() === 0,
    'Margin notes default to the standard endnote layout when unchecked'
);
$_POST['show_view_count'] = '1';
$_POST['theme'] = 'invalid';
ob_start();
(new BlogSettingsController())->settings();
$invalidDesign = ob_get_clean();
check(
    $pdo->query('SELECT theme FROM blogs WHERE id=1')->fetchColumn() === 'forest'
        && str_contains($invalidDesign, 'Please check the blog title'),
    'Blog design rejects unsupported theme values'
);
$_POST['theme'] = 'forest';
$_POST['visual_theme'] = 'unsupported';
ob_start();
(new BlogSettingsController())->settings();
$invalidVisualTheme = (string)ob_get_clean();
check(
    $pdo->query('SELECT visual_theme FROM blogs WHERE id=1')->fetchColumn() === 'glass'
        && str_contains($invalidVisualTheme, 'Please check the blog title'),
    'Blog design rejects unsupported visual styles without changing the saved style'
);
$_POST['visual_theme'] = 'glass';
$_POST['code_font'] = 'inter';
ob_start();
(new BlogSettingsController())->settings();
$invalidFontSettings = (string)ob_get_clean();
check(
    $pdo->query('SELECT code_font FROM blogs WHERE id=1')->fetchColumn() === 'jetbrains-mono'
        && str_contains($invalidFontSettings, 'Please check the blog title'),
    'Blog design rejects a font that is not supported for code'
);
$_POST['code_font'] = 'jetbrains-mono';
$_POST['theme'] = 'system';
$_POST['visual_theme'] = 'paper';
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check($pdo->query('SELECT theme FROM blogs WHERE id=1')->fetchColumn() === 'system',
    'Blog design settings accept the System scheme');
$_POST = [
    '_csrf' => Security::csrf(),
    'title' => 'Designed blog',
    'description' => 'A customized blog',
    'signature' => str_repeat('x', 2201),
    'custom_css' => 'h1 { color: #123456; }',
    'show_view_count' => '1',
    'theme' => 'forest',
    'visual_theme' => 'paper',
    'accent_color' => '#123456',
    'accent_color_custom' => '1',
    'background_color' => '#f0f3ec',
    'background_color_custom' => '0',
    'text_color' => '#202820',
    'text_color_custom' => '0',
];
set_setting('blog_signature_max_length', '3000');
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check(mb_strlen((string)$pdo->query('SELECT signature FROM blog_metadata WHERE blog_id=1')->fetchColumn()) === 2201
    && $pdo->query('SELECT custom_css FROM blogs WHERE id=1')->fetchColumn() === 'h1 { color: #123456; }',
    'Blog settings save signatures above 2000 characters and per-blog CSS');
$_POST['signature'] = str_repeat('x', 3001);
ob_start();
(new BlogSettingsController())->settings();
$tooLongSignatureHtml = (string)ob_get_clean();
check(mb_strlen((string)$pdo->query('SELECT signature FROM blog_metadata WHERE blog_id=1')->fetchColumn()) === 2201
    && str_contains($tooLongSignatureHtml, 'Please check the blog title'),
    'Blog signature length is enforced using the configured administration limit');
$_POST['signature'] = str_repeat('x', 2201);
$_POST['custom_css'] = 'h1 { color: red;';
ob_start();
(new BlogSettingsController())->settings();
$invalidCustomCssHtml = (string)ob_get_clean();
check($pdo->query('SELECT custom_css FROM blogs WHERE id=1')->fetchColumn() === 'h1 { color: #123456; }'
    && str_contains($invalidCustomCssHtml, 'Please check the blog title'),
    'Invalid custom CSS is rejected without replacing the saved stylesheet');
$_POST['custom_css'] = 'h1 { color: #123456; }';
$_POST['theme'] = 'rose';
$_POST['background_color'] = '#fff5f7';
$_POST['text_color'] = '#30232a';
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check($pdo->query('SELECT theme FROM blogs WHERE id=1')->fetchColumn() === 'rose'
    && $pdo->query('SELECT accent_color FROM blogs WHERE id=1')->fetchColumn() === '#123456'
    && $pdo->query('SELECT background_color FROM blogs WHERE id=1')->fetchColumn() === null
    && $pdo->query('SELECT text_color FROM blogs WHERE id=1')->fetchColumn() === null,
    'Theme changes preserve explicit custom colors but leave other colors on the theme palette');
$pdo->exec(
    "UPDATE blogs SET theme='rose',accent_color='#315b3c',background_color='#f0f3ec',text_color='#202820' WHERE id=1"
);
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
(new BlogSettingsController())->settings();
$legacyColorSettings = (string)ob_get_clean();
check(substr_count($legacyColorSettings, 'custom" value="0"') >= 3,
    'Previously stored theme palette colors are not mistaken for custom overrides');
check(str_contains($legacyColorSettings, 'name="signature" maxlength="3000"')
    && str_contains($legacyColorSettings, 'name="custom_css" maxlength="10000"'),
    'Blog details expose the configured signature limit and custom CSS field');
$previousCustomCssMode = setting('verified_custom_css_mode', 'all');
$previousVerifiedSignatureLimit = setting('verified_blog_signature_max_length');
$previousCustomCssVerificationFlag = setting('community_verification_enabled', '0');
$originalCssTestVerification = $pdo->query('SELECT verified_at,verified_by FROM blogs WHERE id=1')->fetch(PDO::FETCH_ASSOC);
set_setting('community_verification_enabled', '1');
set_setting('verified_custom_css_mode', 'verified_only');
set_setting('verified_blog_signature_max_length', '40000');
$_POST = [];
ob_start();
(new BlogSettingsController())->settings();
$unverifiedCssSettings = (string)ob_get_clean();
check(str_contains($unverifiedCssSettings, '<textarea id="blog_custom_css" maxlength="10000" disabled>')
    && !str_contains($unverifiedCssSettings, 'name="custom_css"')
    && str_contains($unverifiedCssSettings, 'maxlength="3000"'),
    'Unverified blogs see custom CSS disabled and retain the standard signature limit');
$existingBlogCss = (string)$pdo->query('SELECT custom_css FROM blogs WHERE id=1')->fetchColumn();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'title' => 'Designed blog',
    'description' => 'A customized blog',
    'signature' => (string)$pdo->query('SELECT signature FROM blog_metadata WHERE blog_id=1')->fetchColumn(),
    'custom_css' => 'h1 { color: red; }',
    'theme' => 'forest',
    'visual_theme' => 'paper',
    'accent_color_custom' => '0',
    'background_color_custom' => '0',
    'text_color_custom' => '0',
];
ob_start();
(new BlogSettingsController())->settings();
ob_end_clean();
check($pdo->query('SELECT custom_css FROM blogs WHERE id=1')->fetchColumn() === $existingBlogCss,
    'Unverified blogs cannot bypass the custom CSS policy by submitting a crafted form');
$pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')->execute([time(), 1, 1]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
ob_start();
(new BlogSettingsController())->settings();
$verifiedCssSettings = (string)ob_get_clean();
check(str_contains($verifiedCssSettings, 'name="signature" maxlength="40000"')
    && str_contains($verifiedCssSettings, '<textarea id="blog_custom_css" name="custom_css" maxlength="10000">'),
    'Verified blogs receive the configured signature limit and custom CSS access');
if (is_array($originalCssTestVerification)) {
    $pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=1')
        ->execute([$originalCssTestVerification['verified_at'], $originalCssTestVerification['verified_by']]);
}
set_setting('verified_custom_css_mode', $previousCustomCssMode);
set_setting('verified_blog_signature_max_length', $previousVerifiedSignatureLimit);
set_setting('community_verification_enabled', $previousCustomCssVerificationFlag);
check(
    str_contains($legacyColorSettings, 'data-design="instance"')
        && preg_match('/<html\b[^>]*>/', $legacyColorSettings, $settingsDocumentTag) === 1
        && !str_contains($settingsDocumentTag[0], 'data-blog-style=')
        && str_contains($legacyColorSettings, ':root{--accent:#315f56;--background:#faf9f6;--text:#252525;'),
    'Blog settings pages retain the instance design without applying a public blog style'
);
$pdo->exec("UPDATE blogs SET theme='forest',accent_color=NULL,background_color=NULL,text_color=NULL WHERE id=1");
$_SERVER['REQUEST_METHOD'] = 'POST';
$pdo->prepare('UPDATE blog_metadata SET footnote_margin_notes=? WHERE blog_id=?')->execute([1, 1]);
$previewSource = '# Preview' . "\n\n" . 'Text[^note]' . "\n\n" . '[^note]: Preview note.' . "\n\n" . '<script>alert(1)</script>';
$_POST = [
    '_csrf' => Security::csrf(),
    'body_markdown' => $previewSource,
];
ob_start();
(new DashboardController())->preview();
$previewResponse = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
check(
    str_contains($previewResponse['html'], '<h1>Preview</h1>')
        && str_contains($previewResponse['html'], 'class="footnote-reference footnote-margin"')
        && !str_contains($previewResponse['html'], '<script>')
        && $previewResponse['word_count'] === Markdown::wordCount($previewSource),
    'Live editor preview applies the blog footnote layout and removes executable markup'
);
$_POST['word_count_only'] = '1';
ob_start();
(new DashboardController())->preview();
$wordCountResponse = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
check(isset($wordCountResponse['word_count']) && !isset($wordCountResponse['html']),
    'Editor word-count requests return the count without preview markup');
$pdo->prepare('UPDATE blog_metadata SET footnote_margin_notes=? WHERE blog_id=?')->execute([0, 1]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$warningAccountQuery = $pdo->prepare(
    'SELECT u.id,u.email,u.password_hash,u.is_admin,u.status,p.username FROM users u
     JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?'
);
$warningAccountQuery->execute([1]);
$warningAccount = $warningAccountQuery->fetch(PDO::FETCH_ASSOC);
$warningBlog = BlogContext::current($pdo, 1);
ob_start();
$warningAccountPage = [
    'account' => $warningAccount,
    'blog' => $warningBlog,
    'lastActiveAdministrator' => true,
    'pendingEmail' => null,
];
\Inklet\Core\View::render('account', $warningAccountPage);
$lastAdminSettingsHtml = (string)ob_get_clean();
check(str_contains($lastAdminSettingsHtml, 'The last active administrator cannot delete this account')
    && !str_contains($lastAdminSettingsHtml, 'data-toast="error">The last active administrator cannot delete this account'),
    'Last administrator warning stays in the account danger zone instead of appearing as a page-load toast');
$originalRequestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? null;
$activityRowCountBeforeRefresh = (int)$pdo->query('SELECT COUNT(*) FROM writing_daily_totals')->fetchColumn();
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_GET = [];
ob_start();
(new DashboardController())->index();
$dashboardRefreshHtml = (string)ob_get_clean();
if ($originalRequestedWith === null) {
    unset($_SERVER['HTTP_X_REQUESTED_WITH']);
} else {
    $_SERVER['HTTP_X_REQUESTED_WITH'] = $originalRequestedWith;
}
check(str_contains($dashboardRefreshHtml, 'class="dashboard-posts" aria-labelledby="dashboard-posts-heading" data-live-feed')
    && str_contains($dashboardRefreshHtml, 'id="toast-stack"')
    && !str_contains($dashboardRefreshHtml, 'class="active-blog-panel"')
    && (int)$pdo->query('SELECT COUNT(*) FROM writing_daily_totals')->fetchColumn() === $activityRowCountBeforeRefresh,
    'Single-blog dashboard refresh hides blog management and does not write activity statistics');
set_setting('klipy_api_key_encrypted', $encryptedKlipyKey);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    ob_start();
    (new DashboardController())->edit('1');
    $editorHtml = (string)ob_get_clean();
} finally {
    restore_error_handler();
    set_setting('klipy_api_key_encrypted', '');
}
$hashtagMenuPosition = strpos($editorHtml, 'class="editor-hashtag-options"');
$mediaMenuPosition = strpos($editorHtml, 'class="editor-media-options"');
$burgerMenuPosition = strpos($editorHtml, 'class="editor-options"');
$tagInputPosition = strpos($editorHtml, 'name="tags"');
$attachmentInputPosition = strpos($editorHtml, 'id="editor-attachments"');
$saveDraftPosition = strpos($editorHtml, 'id="editor-save-draft"');
$saveDraftClosePosition = $saveDraftPosition === false ? false : strpos($editorHtml, '</button>', $saveDraftPosition);
$lastSavedPosition = strpos($editorHtml, 'id="editor-last-saved"');
$gifMenuPosition = strpos($editorHtml, 'id="editor-gif-options"');
$draftSharePosition = strpos($editorHtml, 'id="editor-draft-share"');
$publishPosition = strpos($editorHtml, 'id="editor-publish"');
$publishMenuPosition = strpos($editorHtml, 'id="editor-publish-menu"');
$scheduleInputPosition = strpos($editorHtml, 'id="editor-publish-at"');
$dashboardIconPosition = strpos($editorHtml, 'class="editor-icon editor-dashboard-icon"');
check(
    substr_count($editorHtml, 'id="editor-mode-toggle"') === 1
        && substr_count($editorHtml, 'id="editor-toolbar-toggle"') === 1
        && str_contains($editorHtml, 'aria-controls="editor-toolbar-tools"')
        && str_contains($editorHtml, 'id="dismiss-local-draft"')
        && substr_count($editorHtml, 'id="editor-theme-toggle"') === 1
        && substr_count($editorHtml, 'id="editor-save-draft"') === 1
        && substr_count($editorHtml, 'id="editor-publish"') === 1
        && $hashtagMenuPosition !== false
        && $mediaMenuPosition !== false
        && $burgerMenuPosition !== false
        && $tagInputPosition !== false
        && $attachmentInputPosition !== false
        && $saveDraftPosition !== false
        && $saveDraftClosePosition !== false
        && $lastSavedPosition !== false
        && $publishPosition !== false
        && $gifMenuPosition !== false
        && $draftSharePosition !== false
        && $publishMenuPosition !== false
        && $scheduleInputPosition !== false
        && $dashboardIconPosition !== false
        && $hashtagMenuPosition < $burgerMenuPosition
        && $mediaMenuPosition < $burgerMenuPosition
        && $tagInputPosition < $burgerMenuPosition
        && $attachmentInputPosition < $burgerMenuPosition
        && $saveDraftPosition > $burgerMenuPosition
        && $lastSavedPosition > $saveDraftPosition
        && $lastSavedPosition < $saveDraftClosePosition
        && $draftSharePosition > $gifMenuPosition
        && $draftSharePosition < $burgerMenuPosition
        && str_contains($editorHtml, 'viewBox="0 0 640 512"')
        && str_contains($editorHtml, 'form="draft-share-create-form"')
        && strpos($editorHtml, 'id="draft-share-create-form"') > strpos($editorHtml, '</form>')
        && $publishPosition > $saveDraftPosition
        && $publishMenuPosition > $publishPosition
        && $scheduleInputPosition > $publishMenuPosition
        && $dashboardIconPosition > $publishPosition
        && !str_contains(substr($editorHtml, $burgerMenuPosition), 'name="tags"')
        && !str_contains(substr($editorHtml, $burgerMenuPosition), 'name="attachments[]"')
        && !str_contains(substr($editorHtml, $burgerMenuPosition), 'name="remove_media[]"')
        && preg_match('/Last saved: \d{2}\.\d{2}\.\d{4} \d{2}:\d{2}/', $editorHtml) === 1
        && str_contains($editorHtml, 'aria-label="Save as draft"')
        && str_contains($editorHtml, 'aria-label="Publish options"')
        && str_contains($editorHtml, 'type="datetime-local"')
        && str_contains($editorHtml, 'placeholder="Search KLIPY"')
        && str_contains($editorHtml, '>Powered by KLIPY</a>')
        && str_contains($editorHtml, 'pre{overflow:auto;background:var(--surface);padding:1rem}')
        && str_contains($editorHtml, 'position:fixed;top:1rem;right:1rem;left:1rem')
        && str_contains($editorHtml, 'name="action" value="published"')
        && str_contains($editorHtml, 'name="action" value="schedule"')
        && str_contains($editorHtml, 'aria-label="Back to dashboard"')
        && str_contains($editorHtml, 'aria-pressed="false" aria-controls="preview-panel"')
        && str_contains($editorHtml, 'name="title" value="A title"')
        && str_contains($editorHtml, 'name="body_markdown"')
        && str_contains($editorHtml, 'id="editor-word-count-value">3</span> words')
        && str_contains($editorHtml, ' · target 850')
        && str_contains($editorHtml, 'aria-label="Post in Markdown" required autofocus'),
    'Existing-post editor renders preview toggle without layout warnings'
);

$GLOBALS['config']['url'] = 'https://inklet.example';
$globalLogo = str_repeat('c', 64) . '.png';
$globalOgImage = str_repeat('d', 64) . '.png';
$blogFavicon = str_repeat('e', 64) . '.png';
$blogOgImage = str_repeat('f', 64) . '.png';
$pdo->prepare(
    'INSERT INTO site_assets(kind,filename,mime_type,size_bytes,width,height,updated_at) VALUES(?,?,?,?,?,?,?)'
)->execute(['logo', $globalLogo, 'image/png', 100, 100, 100, time()]);
$pdo->prepare(
    'INSERT INTO site_assets(kind,filename,mime_type,size_bytes,width,height,updated_at) VALUES(?,?,?,?,?,?,?)'
)->execute(['og_image', $globalOgImage, 'image/png', 100, 100, 100, time()]);
$pdo->prepare(
    'INSERT INTO upload_metadata(blog_id,kind,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?,?)'
)->execute([1, 'favicon', $blogFavicon, 'image/png', 100, 100, 100, time()]);
$pdo->prepare(
    'INSERT INTO upload_metadata(blog_id,kind,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?,?)'
)->execute([1, 'og_image', $blogOgImage, 'image/png', 100, 100, 100, time()]);
$pdo->exec('UPDATE users SET is_admin=1 WHERE id=1');
$_SESSION = ['user_id' => 1];
ob_start();
(new AdminController())->index();
$adminHtml = (string)ob_get_clean();
check(
    str_contains($adminHtml, 'src="/media/' . $globalLogo . '"')
        && str_contains($adminHtml, 'href="/assets/favicon.svg"'),
    'Administrator global logo and default favicon render'
);
$generalPanelPosition = strpos($adminHtml, 'id="panel-general"');
$registrationPanelPosition = strpos($adminHtml, 'id="panel-registration"');
$designPanelPosition = strpos($adminHtml, 'id="panel-design"');
$generalSavePosition = $generalPanelPosition === false ? false : strpos($adminHtml, 'Save settings</button>', $generalPanelPosition);
$registrationSavePosition = $registrationPanelPosition === false
    ? false
    : strpos($adminHtml, 'Save settings</button>', $registrationPanelPosition);
check($generalSavePosition !== false && $registrationPanelPosition !== false
    && $generalSavePosition < $registrationPanelPosition
    && $registrationSavePosition !== false && $designPanelPosition !== false
    && $registrationSavePosition < $designPanelPosition,
    'General and registration admin tabs each render a save button');
check(str_contains($adminHtml, 'class="admin-tabs settings-tabs"')
    && str_contains($adminHtml, '.settings-tabs button[aria-selected="true"]')
    && str_contains($adminHtml, 'class="admin-tab-panel settings-panel"')
    && str_contains($adminHtml, '<h3>Account access and limits</h3>')
    && str_contains($adminHtml, 'name="blog_signature_max_length"')
    && str_contains($adminHtml, 'class="toggle-switch"')
    && str_contains($adminHtml, 'input[type=file]::file-selector-button')
    && str_contains($adminHtml, 'name="remove_site_logo"')
    && str_contains($adminHtml, 'class="settings-image-delete-badge"')
    && str_contains($adminHtml, 'name="legal_privacy"')
    && str_contains($adminHtml, 'name="legal_imprint"')
    && str_contains($adminHtml, 'name="blogging_rules"')
    && !str_contains($adminHtml, 'Remove existing image'),
    'Administration settings use toggles, styled uploads, and image delete badges');

set_setting('legal_privacy', "Privacy **policy**.");
set_setting('legal_imprint', '');
set_setting('blogging_rules', 'Be respectful to other writers.');
$_SESSION = [];
http_response_code(200);
ob_start();
(new LegalController())->show('privacy');
$legalPageHtml = (string)ob_get_clean();
check(http_response_code() === 200 && str_contains($legalPageHtml, '<strong>policy</strong>')
    && str_contains($legalPageHtml, 'href="/legal/privacy"')
    && str_contains($legalPageHtml, 'href="/legal/blogging-rules"')
    && !str_contains($legalPageHtml, 'href="/legal/imprint"'),
    'Configured legal pages render sanitized Markdown and only configured footer links');

set_setting('mode', 'single');
set_setting('registration_enabled', '1');
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
http_response_code(200);
ob_start();
(new AuthController())->register();
$disabledRegistration = (string)ob_get_clean();
check(http_response_code() === 403 && !str_contains($disabledRegistration, '<form'),
    'Single-user mode blocks the registration page even with the registration flag enabled');
$_SERVER['REQUEST_METHOD'] = 'POST';
http_response_code(200);
ob_start();
(new AuthController())->register();
ob_end_clean();
check(http_response_code() === 403, 'Disabled registration rejects POST before validating form or CAPTCHA');
set_setting('mode', 'multi');
set_setting('registration_enabled', '0');
$_SERVER['REQUEST_METHOD'] = 'GET';
http_response_code(200);
ob_start();
(new AuthController())->register();
ob_end_clean();
check(http_response_code() === 403, 'Multi-user mode also requires registration to be enabled');
set_setting('registration_enabled', '1');
http_response_code(200);
ob_start();
(new AuthController())->register();
$enabledRegistration = (string)ob_get_clean();
check(http_response_code() === 200 && str_contains($enabledRegistration, 'href="/register"')
    && str_contains($enabledRegistration, '<form')
    && str_contains($enabledRegistration, 'name="accept_blog_rules"')
    && str_contains($enabledRegistration, 'name="blogging_rules_hash"')
    && str_contains($enabledRegistration, ' required'),
    'Enabled registration links and requires acceptance of configured blogging rules');
$_SERVER['REQUEST_METHOD'] = 'POST';
$registrationCountBeforeRulesCheck = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$_POST = [
    '_csrf' => Security::csrf(),
    'username' => 'rules_test_user',
    'email' => 'rules-test@example.org',
    'password' => 'Rules test password 1234',
    'password_confirm' => 'Rules test password 1234',
    'blog_name' => 'Rules test blog',
    'blog_slug' => 'rules-test-blog',
    'blogging_rules_hash' => hash('sha256', 'Be respectful to other writers.'),
];
ob_start();
(new AuthController())->register();
$missingRulesHtml = (string)ob_get_clean();
check(str_contains($missingRulesHtml, 'You must accept the blogging rules to create an account.')
    && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === $registrationCountBeforeRulesCheck,
    'Registration rejects missing blogging-rules consent without creating an account');
$_POST['accept_blog_rules'] = '1';
$_POST['blogging_rules_hash'] = str_repeat('0', 64);
ob_start();
(new AuthController())->register();
$staleRulesHtml = (string)ob_get_clean();
check(str_contains($staleRulesHtml, 'You must accept the blogging rules to create an account.')
    && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === $registrationCountBeforeRulesCheck,
    'Registration rejects consent for a stale blogging-rules version');
set_setting('approval_required', '0');
set_setting('confirmation_hours', '0');
$pdo->exec("UPDATE captcha_configuration SET provider='none',registration_enabled=0 WHERE id=1");
$_POST = [
    '_csrf' => Security::csrf(),
    'accept_blog_rules' => '1',
    'blogging_rules_hash' => hash('sha256', 'Be respectful to other writers.'),
    'username' => 'rules_test_user',
    'email' => 'rules-test@example.org',
    'password' => 'Rules test password 1234',
    'password_confirm' => 'Rules test password 1234',
    'blog_name' => 'Rules test blog',
    'blog_slug' => 'rules-test-blog',
];
ob_start();
(new AuthController())->register();
$acceptedRulesHtml = (string)ob_get_clean();
$acceptedRulesQuery = $pdo->prepare(
    'SELECT blogging_rules_accepted_at,blogging_rules_hash FROM users WHERE email=?'
);
$acceptedRulesQuery->execute(['rules-test@example.org']);
$acceptedRules = $acceptedRulesQuery->fetch(PDO::FETCH_ASSOC);
check(str_contains($acceptedRulesHtml, 'Account created. You can sign in now.')
    && is_array($acceptedRules)
    && (int)$acceptedRules['blogging_rules_accepted_at'] > 0
    && hash_equals(hash('sha256', 'Be respectful to other writers.'), (string)$acceptedRules['blogging_rules_hash']),
    'Registration stores the accepted blogging-rules version and timestamp');
$pdo->prepare('DELETE FROM users WHERE email=?')->execute(['rules-test@example.org']);
$pdo->exec("UPDATE captcha_configuration SET provider='self_hosted',registration_enabled=1 WHERE id=1");
$_SERVER['REQUEST_METHOD'] = 'GET';
set_setting('legal_privacy', '');
set_setting('legal_imprint', '');
set_setting('blogging_rules', '');
set_setting('mode', 'single');
ob_start();
\Inklet\Core\View::render('login', ['captcha' => [
    'enabled' => true,
    'provider' => 'cap',
    'cap_endpoint' => 'https://cap.example.test/public-site-key/',
    'cap_assets_base' => 'https://cap.example.test/assets',
    'cap_widget_script_url' => 'https://cap.example.test/assets/widget.js',
]]);
$loginHtml = (string)ob_get_clean();
check(!str_contains($loginHtml, 'href="/register"')
    && str_contains($loginHtml, 'name="remember_me"')
    && str_contains($loginHtml, 'class="toggle-switch"'),
    'Login keeps registration hidden and renders the remember-me switch');
check(
    str_contains($loginHtml, 'html[data-design="instance"] cap-widget{--cap-background:#fff;--cap-color:#18181b;')
        && str_contains($loginHtml, 'html[data-design="instance"] cap-widget{--cap-background:#18181b;--cap-color:#f4f4f5;'),
    'Cap widget follows the instance light and dark color schemes'
);
set_setting('registration_enabled', '0');
$_SESSION = ['user_id' => 1];
$settingsTabPage = static function (string $page, ?array $blog = null): string {
    $name = $page;
    ob_start();
    require dirname(__DIR__) . '/templates/settings_tabs.php';
    return (string)ob_get_clean();
};
$settingsNavigationCases = [
    'account' => [
        'label' => 'Account settings sections',
        'href' => '/settings',
        'links' => ['/settings', '/settings/blogs', '/settings/security'],
        'tabLabels' => ['Account Settings', 'My Blogs', 'Login security'],
        'blog' => null,
    ],
    'blogs' => [
        'label' => 'Account settings sections',
        'href' => '/settings/blogs',
        'links' => ['/settings', '/settings/blogs', '/settings/security'],
        'tabLabels' => ['Account Settings', 'My Blogs', 'Login security'],
        'blog' => null,
    ],
    'security' => [
        'label' => 'Account settings sections',
        'href' => '/settings/security',
        'links' => ['/settings', '/settings/blogs', '/settings/security'],
        'tabLabels' => ['Account Settings', 'My Blogs', 'Login security'],
        'blog' => null,
    ],
    'blog_settings' => [
        'label' => 'Blog settings sections',
        'href' => '/settings/blog?blog_id=7',
        'links' => ['/settings/blog?blog_id=7', '/settings/mastodon?blog_id=7', '/settings/bluesky?blog_id=7'],
        'tabLabels' => ['Blog &amp; Design', 'Mastodon', 'Bluesky'],
        'blog' => ['id' => 7, 'title' => 'Test blog'],
    ],
    'mastodon_settings' => [
        'label' => 'Blog settings sections',
        'href' => '/settings/mastodon?blog_id=7',
        'links' => ['/settings/blog?blog_id=7', '/settings/mastodon?blog_id=7', '/settings/bluesky?blog_id=7'],
        'tabLabels' => ['Blog &amp; Design', 'Mastodon', 'Bluesky'],
        'blog' => ['id' => 7, 'title' => 'Test blog'],
    ],
    'bluesky_settings' => [
        'label' => 'Blog settings sections',
        'href' => '/settings/bluesky?blog_id=7',
        'links' => ['/settings/blog?blog_id=7', '/settings/mastodon?blog_id=7', '/settings/bluesky?blog_id=7'],
        'tabLabels' => ['Blog &amp; Design', 'Mastodon', 'Bluesky'],
        'blog' => ['id' => 7, 'title' => 'Test blog'],
    ],
];
foreach ($settingsNavigationCases as $page => $case) {
    $settingsTabsHtml = $settingsTabPage($page, $case['blog']);
    $allExpectedLinksPresent = true;
    foreach ($case['links'] as $link) {
        $allExpectedLinksPresent = $allExpectedLinksPresent && str_contains($settingsTabsHtml, 'href="' . $link . '"');
    }
    foreach ($case['tabLabels'] as $tabLabel) {
        $allExpectedLinksPresent = $allExpectedLinksPresent && str_contains($settingsTabsHtml, '>' . $tabLabel . '</a>');
    }
    check(str_contains($settingsTabsHtml, 'aria-label="' . $case['label'] . '"')
        && str_contains($settingsTabsHtml, 'href="' . $case['href'] . '" aria-current="page"')
        && substr_count($settingsTabsHtml, '<a href=') === 3
        && $allExpectedLinksPresent,
        'Settings navigation separates account and blog sections for ' . $page);
}
ob_start();
\Inklet\Core\View::render('account', [
    'account' => ['username' => 'testuser', 'email' => 'test@example.org'],
    'blog' => null,
    'siteAssets' => [],
]);
$accountSettingsHtml = (string)ob_get_clean();
$settingsHeaderEnd = strpos($accountSettingsHtml, '</header>');
$settingsHeader = $settingsHeaderEnd === false ? $accountSettingsHtml : substr($accountSettingsHtml, 0, $settingsHeaderEnd);
check(str_contains($accountSettingsHtml, 'aria-label="Account settings sections"')
    && str_contains($accountSettingsHtml, 'href="/settings/security">Login security</a>')
    && !str_contains($settingsHeader, '/settings/mastodon')
    && !str_contains($settingsHeader, '/settings/bluesky')
    && str_contains($accountSettingsHtml, 'class="settings-card"')
    && str_contains($accountSettingsHtml, 'class="settings-field-grid"')
    && str_contains($accountSettingsHtml, 'aria-labelledby="settings-danger-heading"'),
    'Account settings use cards, tab navigation, and a distinct danger zone');
ob_start();
\Inklet\Core\View::render('blogs', [
    'blogs' => [[
        'id' => 1,
        'title' => 'Test blog',
        'slug' => 'test',
        'post_count' => 0,
        'published_count' => 0,
    ]],
    'activeBlogId' => 1,
    'blogLimit' => 2,
    'error' => '',
    'created' => false,
    'deleted' => false,
]);
$blogManagerHtml = (string)ob_get_clean();
check(str_contains($blogManagerHtml, 'data-confirm-open="delete-blog-1"')
    && str_contains($blogManagerHtml, 'id="delete-blog-1"')
    && str_contains($blogManagerHtml, '<script src="/assets/js/confirm-dialog.js" defer></script>'),
    'Blog manager loads the confirmation dialog script for its delete buttons');
$renderSettingsPage = static function (string $page, array $data): string {
    ob_start();
    \Inklet\Core\View::render($page, $data);
    return (string)ob_get_clean();
};
$blogDesignHtml = $renderSettingsPage('blog_settings', [
    'blog' => [
        'title' => 'Test blog',
        'slug' => 'test-blog',
        'description' => '',
        'theme' => 'paper',
        'visual_theme' => 'linen',
        'title_font' => 'playfair-display',
        'article_font' => 'inter',
        'code_font' => 'jetbrains-mono',
        'accent_color' => '',
        'background_color' => '',
        'text_color' => '',
    ],
    'visualThemes' => [
        'paper' => 'Paper - subtle grain',
        'notebook' => 'Notebook - ruled lines',
        'glass' => 'Glass - frosted surfaces',
        'editorial' => 'Editorial - classic reading',
        'linen' => 'Linen - soft texture',
        'focus' => 'Focus - quiet reading',
    ],
    'fontOptions' => [
        'title' => \Inklet\Services\BlogFonts::options('title'),
        'article' => \Inklet\Services\BlogFonts::options('article'),
        'code' => \Inklet\Services\BlogFonts::options('code'),
    ],
    'images' => ['logo' => ['filename' => str_repeat('a', 64) . '.webp']],
]);
check(str_contains($blogDesignHtml, 'class="settings-card"')
    && str_contains($blogDesignHtml, '<h2>Colors and theme</h2>')
    && str_contains($blogDesignHtml, 'data-theme-preview')
    && str_contains($blogDesignHtml, 'class="blog-font-controls"')
    && str_contains($blogDesignHtml, 'background:color-mix(in srgb,var(--preview-text,#252525) 8%,var(--preview-background,#faf9f6))')
    && str_contains($blogDesignHtml, 'class="blog-color-picker"')
    && str_contains($blogDesignHtml, 'name="visual_theme"')
    && str_contains($blogDesignHtml, 'value="linen" selected')
    && str_contains($blogDesignHtml, 'name="title_font"')
    && str_contains($blogDesignHtml, 'value="playfair-display" data-font-stack="&quot;Inklet Playfair Display&quot;, Georgia, serif" selected')
    && str_contains($blogDesignHtml, 'name="article_font"')
    && str_contains($blogDesignHtml, 'name="code_font"')
    && str_contains($blogDesignHtml, 'data-font-stack="&quot;Inklet JetBrains Mono&quot;, monospace" selected')
    && !str_contains($blogDesignHtml, 'Reset accent color to default')
    && str_contains($blogDesignHtml, 'Save blog settings')
    && str_contains($blogDesignHtml, 'class="toggle-switch"')
    && str_contains($blogDesignHtml, 'name="remove_logo"')
    && str_contains($blogDesignHtml, 'class="settings-image-delete-badge"')
    && !str_contains($blogDesignHtml, 'Remove existing image'),
    'Blog design settings render cards, toggles, and image delete badges');
$mastodonSettingsHtml = $renderSettingsPage('mastodon_settings', [
    'accountCount' => 0,
    'accountLimit' => 3,
    'accounts' => [],
    'outbox' => [],
]);
check(str_contains($mastodonSettingsHtml, 'class="settings-card"')
    && str_contains($mastodonSettingsHtml, 'class="settings-list"')
    && str_contains($mastodonSettingsHtml, 'class="toggle-switch"')
    && str_contains($mastodonSettingsHtml, 'Connect with Mastodon (OAuth)'),
    'Mastodon settings render cards and auto-publish toggles');
$loginSecurityHtml = $renderSettingsPage('security', [
    'enabled' => false,
    'pendingSecret' => null,
    'recoveryCodes' => [],
]);
check(str_contains($loginSecurityHtml, 'class="settings-card"')
    && str_contains($loginSecurityHtml, 'Enable two-factor authentication'),
    'Login security renders the two-factor setup in a settings card');
for ($i = 1; $i <= 21; $i++) {
    $pdo->prepare("INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(1,?,?,?,'draft',?,?)")
        ->execute(['Pagination ' . $i, 'pagination-' . $i, 'Body', $i + 10, $i + 10]);
}
$_GET = ['q' => 'dashboardneedle'];
$pdo->prepare("INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(1,?,?,?,'draft',30,30)")
    ->execute(['DashboardNeedle draft', 'dashboard-needle', 'Distinctive dashboard search content']);
ob_start();
(new DashboardController())->index();
$dashboardSearch = (string)ob_get_clean();
check(str_contains($dashboardSearch, '<strong class="post-card__title">DashboardNeedle draft</strong>')
    && !str_contains($dashboardSearch, '<strong class="post-card__title">Pagination 1</strong>')
    && str_contains($dashboardSearch, 'name="q" value="dashboardneedle"')
    && str_contains($dashboardSearch, '/dashboard?filter=draft&amp;q=dashboardneedle'),
    'Dashboard full-text search filters posts and preserves search while changing filters');
$pdo->exec("DELETE FROM posts WHERE slug='dashboard-needle'");
$_GET = ['page' => '2'];
ob_start();
(new DashboardController())->index();
$secondPage = (string)ob_get_clean();
check(str_contains($secondPage, 'Page 2 of 3') && str_contains($secondPage, 'Pagination 11')
    && !str_contains($secondPage, '<strong class="post-card__title">Pagination 21</strong>')
    && str_contains($secondPage, 'href="/dashboard?page=3"')
    && str_contains($secondPage, '<div class="dashboard-post-controls">')
    && str_contains($secondPage, 'id="bulk-delete-form"')
    && str_contains($secondPage, 'class="dashboard-bulk-delete" hidden')
    && str_contains($secondPage, 'aria-label="Delete selected posts"')
    && str_contains($secondPage, 'form="bulk-delete-form"')
    && str_contains($secondPage, 'viewBox="0 0 640 640"'),
    'Dashboard paginates posts and renders aligned filters with the bulk-delete icon');
$_GET = ['page' => '999'];
ob_start();
(new DashboardController())->index();
$lastPage = (string)ob_get_clean();
check(str_contains($lastPage, 'Page 3 of 3')
    && str_contains($lastPage, '<strong class="post-card__title">Pagination 1</strong>')
    && !str_contains($lastPage, 'href="/dashboard?page=4"'), 'Out-of-range dashboard page is clamped to the last page');
$_GET = ['page' => '-1'];
ob_start();
(new DashboardController())->index();
$firstPage = (string)ob_get_clean();
check(str_contains($firstPage, 'Page 1 of 3')
    && str_contains($firstPage, '<strong class="post-card__title">Pagination 21</strong>'),
    'Invalid dashboard page falls back to the first page');
$pdo->prepare(
    'INSERT INTO post_view_counts(post_id,view_count) SELECT id,? FROM posts WHERE slug=?'
)->execute([100, 'pagination-1']);
$pdo->prepare(
    'INSERT INTO post_view_counts(post_id,view_count) SELECT id,? FROM posts WHERE slug=?'
)->execute([50, 'pagination-2']);
$_GET = ['filter' => 'draft'];
ob_start();
(new DashboardController())->index();
$draftPosts = (string)ob_get_clean();
check(str_contains($draftPosts, 'Pagination 21') && !str_contains($draftPosts, 'Public page'),
    'Dashboard draft filter excludes published posts');
$_GET = ['filter' => 'views'];
ob_start();
(new DashboardController())->index();
$viewSortedPosts = (string)ob_get_clean();
check(strpos($viewSortedPosts, 'Pagination 1') < strpos($viewSortedPosts, 'Pagination 2')
    && str_contains($viewSortedPosts, 'href="/dashboard?page=2&amp;filter=views"'),
    'Dashboard views filter sorts by view count and preserves its filter while paging');
$pdo->exec("DELETE FROM posts WHERE slug LIKE 'pagination-%'");
$_GET = [];

ob_start();
(new BlogController())->blog('test');
$emptyBlog = (string)ob_get_clean();
check(!str_contains($emptyBlog, 'aria-label="Blog pages"') && !str_contains($emptyBlog, 'A title</a>'),
    'Empty blog hides pagination and unpublished posts');
$insertBlogPost = $pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,?,?,?,'published',1,1,1)"
);
for ($i = 1; $i <= 101; $i++) {
    $insertBlogPost->execute(['Public page ' . $i, 'public-page-' . $i, 'Body']);
}
$_GET = ['page' => '2'];
ob_start();
(new BlogController())->blog('test');
$secondBlogPage = (string)ob_get_clean();
check(substr_count($secondBlogPage, '<article>') === 10
    && str_contains($secondBlogPage, 'Page 2 of 11')
    && str_contains($secondBlogPage, '01.01.1970 · ≈ 1 Minute')
    && str_contains($secondBlogPage, 'Public page 91</a>') && str_contains($secondBlogPage, 'Public page 82</a>')
    && !str_contains($secondBlogPage, 'Public page 92</a>') && !str_contains($secondBlogPage, 'A title</a>')
    && str_contains($secondBlogPage, 'href="/?page=1"')
    && str_contains($secondBlogPage, 'href="/?page=3"')
    && str_contains($secondBlogPage, 'rel="canonical" href="https://inklet.example/?page=2"'),
    'Blog paginates only published posts, orders ties consistently and exposes a page-specific canonical URL');
$_GET = ['page' => '999'];
ob_start();
(new BlogController())->blog('test');
$lastBlogPage = (string)ob_get_clean();
check(str_contains($lastBlogPage, 'Page 11 of 11') && str_contains($lastBlogPage, 'Public page 1</a>')
    && !str_contains($lastBlogPage, 'href="/?page=12"'),
    'Blog reaches posts beyond the former 100-post limit and clamps an excessive page');
$_GET = ['page' => '-1'];
ob_start();
(new BlogController())->blog('test');
$firstBlogPage = (string)ob_get_clean();
check(str_contains($firstBlogPage, 'Page 1 of 11') && str_contains($firstBlogPage, 'Public page 101</a>')
    && !str_contains($firstBlogPage, 'href="/?page=0"')
    && str_contains($firstBlogPage, 'rel="canonical" href="https://inklet.example/"'),
    'Invalid blog page falls back to the first page with its canonical URL');
$_GET = ['filter' => 'published'];
ob_start();
(new DashboardController())->index();
$publishedPosts = (string)ob_get_clean();
check(str_contains($publishedPosts, 'Public page 101') && !str_contains($publishedPosts, 'A title</strong>'),
    'Dashboard published filter excludes drafts');
$pdo->exec("DELETE FROM posts WHERE slug LIKE 'public-page-%'");
$_GET = [];

$_POST = [];
$pdo->exec(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,'Post views','post-views','Post body[^source]' || char(10) || char(10) || '[^source]: A public footnote.',
            'published',1,1,1)"
);
$originalBlogSignature = $pdo->query('SELECT signature FROM blog_metadata WHERE blog_id=1')->fetchColumn();
$originalReactionSetting = (int)$pdo->query('SELECT enabled FROM blog_reaction_settings WHERE blog_id=1')->fetchColumn();
$pdo->exec('UPDATE blog_reaction_settings SET enabled=1 WHERE blog_id=1');
$pdo->prepare('UPDATE blog_metadata SET signature=? WHERE blog_id=?')->execute([
    "**Bold**\nnext ++underlined++\n\n<span class=\"signature-accent\">accent</span>\n<div class=\"signature-layout\">boxed</div>",
    1,
]);
$pdo->prepare('UPDATE blog_metadata SET footnote_margin_notes=? WHERE blog_id=?')->execute([1, 1]);
$pdo->prepare('UPDATE blog_view_settings SET show_view_count=? WHERE blog_id=?')->execute([1, 1]);
$_GET = [];
ob_start();
(new BlogController())->blogPost('test', 'post-views');
$firstPostViewHtml = (string)ob_get_clean();
$postArticleEnd = strpos($firstPostViewHtml, '</article>');
$postReactionPosition = strpos($firstPostViewHtml, '<section class="post-reactions"');
$postSignaturePosition = strpos($firstPostViewHtml, 'class="blog-signature blog-signature--after-reactions"');
check(str_contains($firstPostViewHtml, '01.01.1970 · ≈ 1 Minute · 1 view · <a')
    && str_contains($firstPostViewHtml, 'id="reading-progress"')
    && str_contains($firstPostViewHtml, 'style="--reading-accent:#315b3c"')
    && str_contains($firstPostViewHtml, 'src="/assets/js/reading-progress.js"')
    && str_contains($firstPostViewHtml, '<style id="blog-custom-css">@scope (body) {')
    && str_contains($firstPostViewHtml, 'h1 { color: #123456; }')
    && str_contains($firstPostViewHtml, '<strong>Bold</strong>')
    && str_contains($firstPostViewHtml, '<ins>underlined</ins>')
    && str_contains($firstPostViewHtml, 'class="signature-accent"')
    && str_contains($firstPostViewHtml, 'class="signature-layout"')
    && str_contains($firstPostViewHtml, 'class="footnote-reference footnote-margin"')
    && str_contains($firstPostViewHtml, 'A public footnote.')
    && str_contains($firstPostViewHtml, '<br')
    && $postArticleEnd !== false
    && $postReactionPosition !== false
    && $postSignaturePosition !== false
    && $postArticleEnd < $postReactionPosition
    && $postReactionPosition < $postSignaturePosition
    && (int)$pdo->query("SELECT view_count FROM post_view_counts WHERE post_id=(SELECT id FROM posts WHERE slug='post-views')")->fetchColumn() === 1,
    'Post page renders reactions between the article and formatted blog signature');
$pdo->prepare('UPDATE blog_metadata SET signature=? WHERE blog_id=?')->execute([$originalBlogSignature, 1]);
$pdo->prepare('UPDATE blog_reaction_settings SET enabled=? WHERE blog_id=?')->execute([$originalReactionSetting, 1]);
$pdo->prepare('UPDATE blog_metadata SET footnote_margin_notes=? WHERE blog_id=?')->execute([0, 1]);
ob_start();
(new BlogController())->blogPost('test', 'post-views');
$secondPostViewHtml = (string)ob_get_clean();
check(str_contains($secondPostViewHtml, '01.01.1970 · ≈ 1 Minute · 2 views · <a')
    && (int)$pdo->query("SELECT view_count FROM post_view_counts WHERE post_id=(SELECT id FROM posts WHERE slug='post-views')")->fetchColumn() === 2,
    'Repeated public post views increment the displayed count');
$pdo->prepare('UPDATE blog_view_settings SET show_view_count=? WHERE blog_id=?')->execute([0, 1]);
ob_start();
(new BlogController())->blogPost('test', 'post-views');
$hiddenPostViewHtml = (string)ob_get_clean();
check(!str_contains($hiddenPostViewHtml, '3 views')
    && (int)$pdo->query("SELECT view_count FROM post_view_counts WHERE post_id=(SELECT id FROM posts WHERE slug='post-views')")->fetchColumn() === 3,
    'Disabling public post views hides the count while tracking continues');
ob_start();
(new DashboardController())->index();
$dashboardViewsHtml = (string)ob_get_clean();
check(str_contains($dashboardViewsHtml, '3 views'),
    'Dashboard displays post views independently of the public display setting');
$pdo->exec("DELETE FROM posts WHERE slug='post-views'");

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'editor_token' => str_repeat('c', 64),
    'editor_media_ids' => '',
    'editor_media_data' => '[]',
    'title' => 'Hashtag archive',
    'body_markdown' => 'Inline #WriteFreely and #Café; foo#bar; `#code` and [#link](https://example.org).',
    'excerpt' => '',
    'tags' => '',
    'action' => 'draft',
];
$_FILES = [];
(new DashboardController())->edit();
$hashtagPostId = (int)$pdo->query("SELECT id FROM posts WHERE slug='hashtag-archive'")->fetchColumn();
$savedHashtags = $pdo->prepare(
    'SELECT t.name FROM tags t JOIN post_tags pt ON pt.tag_id=t.id WHERE pt.post_id=? ORDER BY t.name'
);
$savedHashtags->execute([$hashtagPostId]);
check($savedHashtags->fetchAll(PDO::FETCH_COLUMN) === ['café', 'writefreely'],
    'Saving a post assigns recognized inline hashtags but ignores code, link-label, and embedded hashtags');
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
(new DashboardController())->edit((string)$hashtagPostId);
$hashtagEditor = (string)ob_get_clean();
check(str_contains($hashtagEditor, 'data-tag="writefreely"')
    && str_contains($hashtagEditor, 'data-tag="café"'),
    'Inline hashtags become available in the editor as previously used tags');
$pdo->prepare("UPDATE posts SET status='published',published_at=? WHERE id=?")->execute([time(), $hashtagPostId]);
$_GET = [];
ob_start();
(new BlogController())->blogPost('test', 'hashtag-archive');
$hashtagPostHtml = (string)ob_get_clean();
check(str_contains($hashtagPostHtml, 'href="/tag/writefreely?name=writefreely">#WriteFreely</a>')
    && str_contains($hashtagPostHtml, 'href="/tag/' . slugify('café') . '?name=caf%C3%A9">#Café</a>'),
    'Rendered inline hashtags point to their corresponding hashtag archives');
$_GET = ['name' => 'café'];
ob_start();
(new BlogController())->tag(slugify('café'));
$hashtagArchiveHtml = (string)ob_get_clean();
check(str_contains($hashtagArchiveHtml, 'Hashtag archive')
    && str_contains($hashtagArchiveHtml, 'rel="canonical" href="https://inklet.example/tag/'
        . slugify('café') . '?name=caf%C3%A9"'),
    'Hashtag archive resolves its tag by name even when its slug is transliterated');
$pdo->prepare('DELETE FROM posts WHERE id=?')->execute([$hashtagPostId]);
$pdo->prepare('DELETE FROM tags WHERE blog_id=? AND name IN (?,?)')->execute([1, 'café', 'writefreely']);
$_GET = [];
$_POST = [];

$_SERVER['REQUEST_METHOD'] = 'POST';
$runAutosave = static function (string $postId, string $body): array {
    $_POST = [
        '_csrf' => Security::csrf(),
        'editor_token' => str_repeat('d', 64),
        'editor_media_ids' => '',
        'editor_media_data' => '[]',
        'title' => 'Autosave integration test',
        'body_markdown' => $body,
        'excerpt' => '',
        'tags' => '',
        'action' => 'autosave',
    ];
    $_FILES = [];
    http_response_code(200);
    ob_start();
    (new DashboardController())->edit($postId);
    $response = (string)ob_get_clean();
    return ['status' => http_response_code(), 'body' => json_decode($response, true)];
};
$newAutosave = $runAutosave('0', 'First autosaved version.');
$autosavePostId = (int)($newAutosave['body']['post_id'] ?? 0);
$autosavedPost = $pdo->prepare('SELECT status,body_markdown FROM posts WHERE id=?');
$autosavedPost->execute([$autosavePostId]);
$autosavedPostRow = $autosavedPost->fetch(PDO::FETCH_ASSOC);
$updatedAutosave = $runAutosave((string)$autosavePostId, 'Updated autosaved version.');
$savedAutosaveBody = $pdo->prepare('SELECT body_markdown FROM posts WHERE id=?');
$savedAutosaveBody->execute([$autosavePostId]);
check($newAutosave['status'] === 200
    && $autosavePostId > 0
    && ($newAutosave['body']['post_id'] ?? null) === $autosavePostId
    && $autosavedPostRow === ['status' => 'draft', 'body_markdown' => 'First autosaved version.']
    && $updatedAutosave['status'] === 200
    && ($updatedAutosave['body']['post_id'] ?? null) === $autosavePostId
    && $savedAutosaveBody->fetchColumn() === 'Updated autosaved version.',
    'Automatic saving creates new drafts and updates existing drafts');
$pdo->prepare("UPDATE posts SET status='published',published_at=? WHERE id=?")->execute([time(), $autosavePostId]);
$publishedAutosave = $runAutosave((string)$autosavePostId, 'Must not overwrite a published post.');
check($publishedAutosave['status'] === 409
    && ($publishedAutosave['body']['error'] ?? null) === 'Automatic saving is only available for unscheduled drafts.',
    'Automatic saving rejects published posts');
$pdo->prepare("UPDATE posts SET status='draft',published_at=NULL WHERE id=?")->execute([$autosavePostId]);
$pdo->prepare('INSERT INTO post_schedules(post_id,scheduled_at,created_at) VALUES(?,?,?)')
    ->execute([$autosavePostId, time() + 3600, time()]);
$scheduledAutosave = $runAutosave((string)$autosavePostId, 'Must not overwrite a scheduled post.');
$savedAutosaveBody->execute([$autosavePostId]);
check($scheduledAutosave['status'] === 409
    && $savedAutosaveBody->fetchColumn() === 'Updated autosaved version.',
    'Automatic saving rejects scheduled posts without changing their content');
$pdo->prepare('DELETE FROM posts WHERE id=?')->execute([$autosavePostId]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
http_response_code(200);

$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at)
     VALUES(1,?,?,'Body','draft',1,1)"
)->execute(['Bulk delete one', 'bulk-delete-one']);
$firstBulkId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at)
     VALUES(1,?,?,'Body','draft',1,1)"
)->execute(['Bulk delete two', 'bulk-delete-two']);
$secondBulkId = (int)$pdo->lastInsertId();
$bulkMediaFilename = str_repeat('a', 64) . '.png';
$pdo->prepare(
    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)'
)->execute([1, $bulkMediaFilename, 'image/png', 100, 1, 1, time()]);
$bulkMediaId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,?)')
    ->execute([$firstBulkId, $bulkMediaId, 0]);
$pdo->exec("INSERT INTO blogs(user_id,title,slug,created_at) VALUES(1,'Bulk delete isolation','bulk-delete-isolation',3)");
$bulkOtherBlogId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at)
     VALUES(?,?,'bulk-delete-other-blog','Body','draft',1,1)"
)->execute([$bulkOtherBlogId, 'Other blog post']);
$bulkOtherBlogPostId = (int)$pdo->lastInsertId();
BlogContext::select($pdo, 1, 1);
$_POST = [
    '_csrf' => Security::csrf(),
    'post_ids' => [$firstBulkId, $bulkOtherBlogPostId],
    'return_filter' => 'views',
];
ob_start();
(new DashboardController())->deleteSelected();
ob_end_clean();
check((int)$pdo->query("SELECT COUNT(*) FROM posts WHERE slug LIKE 'bulk-delete-%'")->fetchColumn() === 3,
    'Bulk delete rejects posts from another blog owned by the same account');
$pdo->exec('DELETE FROM blogs WHERE id=' . $bulkOtherBlogId);
$_POST = [
    '_csrf' => Security::csrf(),
    'post_ids' => [$firstBulkId, $secondBulkId],
    'return_filter' => 'views',
];
ob_start();
(new DashboardController())->deleteSelected();
ob_end_clean();
check((int)$pdo->query("SELECT COUNT(*) FROM posts WHERE slug LIKE 'bulk-delete-%'")->fetchColumn() === 0
    && (int)$pdo->query('SELECT COUNT(*) FROM media_assets WHERE id=' . $bulkMediaId)->fetchColumn() === 0,
    'Bulk delete removes selected posts and unreferenced media records');

$previousDescription = $pdo->query('SELECT description FROM blogs WHERE id=1')->fetchColumn();
$pdo->prepare('UPDATE blogs SET description=? WHERE id=?')->execute([
    '**bold** *italic* ++underlined++ ~~struck~~ # Description heading '
        . '@herrstoeckchen@mastodon.social @evapunkt.bsky.social [post=editor-test]',
    1,
]);
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,'Editor test post','editor-test','Body','published',1,1,1)"
)->execute();
$blogLogo = str_repeat('9', 64) . '.png';
$pdo->prepare(
    'INSERT INTO upload_metadata(blog_id,kind,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?,?)'
)->execute([1, 'logo', $blogLogo, 'image/png', 100, 100, 100, time()]);
ob_start();
(new BlogController())->blog('test');
$formattedBlog = (string)ob_get_clean();
$formattedBlogChecks = [
    'bold formatting' => str_contains($formattedBlog, '<strong>bold</strong>'),
    'site brand link' => str_contains($formattedBlog, '<a href="/" class="site-brand">'),
    'blog logo overrides global logo in the navigation' => str_contains($formattedBlog, 'src="/media/' . $blogLogo . '"')
        && !str_contains($formattedBlog, 'src="/media/' . $globalLogo . '"'),
    'blog logo reserves its intrinsic space' => str_contains(
        $formattedBlog,
        'src="/media/' . $blogLogo . '" alt="" width="100" height="100" decoding="async" fetchpriority="high"'
    ),
    'italic formatting' => str_contains($formattedBlog, '<em>italic</em>'),
    'underline formatting' => str_contains($formattedBlog, '<ins>underlined</ins>'),
    'strikethrough formatting' => str_contains($formattedBlog, '<del>struck</del>'),
    'heading suppression' => !str_contains($formattedBlog, '<h2>Description heading</h2>'),
    'Mastodon profile link' => str_contains($formattedBlog, 'href="https://mastodon.social/@herrstoeckchen" rel="me" target="_blank"')
        && str_contains($formattedBlog, '>@herrstoeckchen</a>'),
    'Bluesky profile link' => str_contains($formattedBlog, 'href="https://bsky.app/profile/evapunkt.bsky.social" target="_blank"')
        && str_contains($formattedBlog, '>@evapunkt.bsky.social</a>'),
    'local post link' => str_contains($formattedBlog, '<a href="https://inklet.example/blog/test/editor-test">Editor test post</a>'),
    'local link target' => !str_contains($formattedBlog, '<a href="https://inklet.example/blog/test/editor-test" target="_blank"'),
];
$failedFormattedBlogChecks = array_keys(array_filter($formattedBlogChecks, static fn(bool $passed): bool => !$passed));
check($failedFormattedBlogChecks === [],
    'Blog description formats inline Markdown and links Mastodon, Bluesky, and local post placeholders'
        . ($failedFormattedBlogChecks === [] ? '' : ' (failed: ' . implode(', ', $failedFormattedBlogChecks) . ')'));
$pdo->prepare("DELETE FROM upload_metadata WHERE blog_id=? AND kind='logo'")->execute([1]);
$pdo->prepare("DELETE FROM site_assets WHERE kind='logo'")->execute();
ob_start();
(new BlogController())->blog('test');
$defaultLogoBlog = (string)ob_get_clean();
check(str_contains($defaultLogoBlog, 'src="/assets/favicon.svg" alt=""')
    && !str_contains($defaultLogoBlog, 'image-reveal'),
    'The navigation uses the bundled SVG when neither the blog nor administrator has a logo');
$pdo->exec("DELETE FROM posts WHERE slug='editor-test'");
$pdo->prepare('UPDATE blogs SET description=? WHERE id=?')->execute([$previousDescription, 1]);

$cronToken = Maintenance::token();
check(strlen($cronToken) === 64 && Maintenance::token() === $cronToken
    && str_contains($adminHtml, '/cron/' . $cronToken), 'Admin displays a stable randomly generated cron URL');
$cron = new MaintenanceController();
http_response_code(200);
ob_start();
$cron->run(str_repeat('0', 64));
ob_end_clean();
check(http_response_code() === 404 && (int)$pdo->query('SELECT COUNT(*) FROM maintenance_calls')->fetchColumn() === 0,
    'Invalid cron credentials cannot run maintenance or create logs');
$originalBasePath = App::$basePath;
$testBasePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inklet-maintenance-' . bin2hex(random_bytes(8));
mkdir($testBasePath);
mkdir($testBasePath . DIRECTORY_SEPARATOR . 'storage');
App::boot($testBasePath);
$lockPath = $testBasePath . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'maintenance.lock';
http_response_code(200);
ob_start();
$cron->run($cronToken);
$cronResult = (string)ob_get_clean();
check(http_response_code() === 200 && str_contains($cronResult, 'maintenance complete')
    && $pdo->query("SELECT value FROM maintenance_state WHERE key='last_run_at'")->fetchColumn() !== false,
    'Authenticated cron call runs maintenance');
$lock = fopen($lockPath, 'c');
flock($lock, LOCK_EX);
http_response_code(200);
ob_start();
$cron->run($cronToken);
ob_end_clean();
flock($lock, LOCK_UN);
fclose($lock);
check(http_response_code() === 500 && $pdo->query('SELECT status FROM maintenance_calls ORDER BY id DESC LIMIT 1')->fetchColumn() === 'error',
    'Concurrent maintenance fails explicitly and is logged');
for ($i = 0; $i < 4; $i++) Maintenance::log('success', $i);
check((int)$pdo->query('SELECT COUNT(*) FROM maintenance_calls')->fetchColumn() === 5
    && (int)$pdo->query('SELECT mastodon_sent FROM maintenance_calls ORDER BY id DESC LIMIT 1')->fetchColumn() === 3,
    'Only the last five authenticated cron calls are retained');
unlink($lockPath);
rmdir($testBasePath . DIRECTORY_SEPARATOR . 'storage');
rmdir($testBasePath);
App::boot($originalBasePath);
http_response_code(200);
$_SESSION = ['user_id' => 1];
ob_start();
(new AdminController())->index();
$cronAdminHtml = (string)ob_get_clean();
check(str_contains($cronAdminHtml, '/cron/' . $cronToken)
    && substr_count($cronAdminHtml, 'Success: Mastodon posts sent:') === 4
    && str_contains($cronAdminHtml, 'Failed: see the server log for details.'),
    'Admin general settings display the cron URL and the last five results');
$adminController = new AdminController();
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
$adminController->testCaptcha();
$captchaTestHtml = (string)ob_get_clean();
preg_match('/Security question: (\d+) \+ (\d+) = \?/', $captchaTestHtml, $captchaOperands);
$captchaTestState = $_SESSION['_captcha_challenges']['admin_test'] ?? [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'captcha_nonce' => $captchaTestState['nonce'] ?? '',
    'captcha_answer' => (string)((int)($captchaOperands[1] ?? 0) + (int)($captchaOperands[2] ?? 0)),
];
ob_start();
$adminController->testCaptcha();
$captchaTestResult = (string)ob_get_clean();
check(
    str_contains($captchaTestHtml, 'Security question:')
        && str_contains($captchaTestResult, 'The server-side CAPTCHA check was successful.'),
    'Administrator CAPTCHA test page validates a self-hosted challenge'
);
ob_start();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,'Metadata preview','metadata-preview','A published post for blog metadata.','published',?,?,?)"
)->execute([time(), time(), time()]);
(new BlogController())->blog('test');
$blogHtml = (string)ob_get_clean();
check(
    str_contains($blogHtml, 'href="/media/' . $blogFavicon . '"')
        && str_contains($blogHtml, 'rel="canonical" href="https://inklet.example' . blog_path('test') . '"')
        && str_contains($blogHtml, 'property="og:image" content="https://inklet.example/media/' . $blogOgImage . '"'),
    'Blog-specific favicon and Open-Graph image override the global defaults'
);
$pdo->exec("DELETE FROM posts WHERE slug='metadata-preview'");
$_GET = ['blog' => 'test'];
ob_start();
(new BlogController())->manifest();
$testBlogManifest = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
$_GET = [];
check($testBlogManifest['icons'][0]['src'] === '/media/' . $blogFavicon,
    'Blog-specific favicon is included in its installable app manifest');
$ogPostImage = str_repeat('9', 64) . '.webp';
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,'Article preview','article-preview',?,'published',?,?,?)"
)->execute(['![Article image](/media/' . $ogPostImage . ')', time(), time(), time()]);
ob_start();
(new BlogController())->blogPost('test', 'article-preview');
$articlePreviewHtml = (string)ob_get_clean();
check(str_contains($articlePreviewHtml, 'property="og:type" content="article"')
    && str_contains($articlePreviewHtml, 'property="og:image" content="https://inklet.example/media/' . $ogPostImage . '"')
    && str_contains($articlePreviewHtml, 'property="og:image:type" content="image/webp"')
    && str_contains($articlePreviewHtml, 'property="og:image:alt" content="Article image"')
    && str_contains($articlePreviewHtml, '"@type":"BlogPosting"')
    && str_contains($articlePreviewHtml, 'name="twitter:card" content="summary_large_image"'),
    'Article social previews use the post image, alt text, and structured article metadata');
$pdo->exec("DELETE FROM posts WHERE slug='article-preview'");

$pdo->prepare(
    'INSERT INTO mastodon_accounts(user_id,blog_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
     VALUES(?,?,?,?,?,?,?,?,?)'
)->execute([1, 1, 'https://social.example', 'first@social.example', Security::encrypt('test-token'), '{title} {url}', 1, time(), time()]);
$pdo->prepare(
    'INSERT INTO mastodon_accounts(user_id,blog_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
     VALUES(?,?,?,?,?,?,?,?,?)'
)->execute([1, 1, 'https://elsewhere.example', 'second@elsewhere.example', Security::encrypt('second-token'), '{title}', 1, time(), time()]);
$pdo->exec("INSERT INTO blogs(user_id,title,slug,created_at) VALUES(1,'Second test blog','second-test-blog',2)");
$separateBlogId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO blog_metadata(blog_id,footnote_margin_notes) VALUES(?,0)')
    ->execute([$separateBlogId]);
$pdo->prepare('UPDATE blog_metadata SET footnote_margin_notes=1 WHERE blog_id=?')->execute([1]);
check(BlogContext::select($pdo, 1, $separateBlogId) !== null
    && (int)BlogContext::current($pdo, 1)['id'] === $separateBlogId
    && BlogContext::select($pdo, 2, $separateBlogId) === null,
    'Blog switching selects only blogs owned by the signed-in user');
$_SESSION['user_id'] = 1;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Security::csrf(), 'body_markdown' => "Text[^1]\n\n[^1]: Note"];
ob_start();
(new DashboardController())->preview();
$separateBlogPreview = json_decode((string)ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
check(!str_contains($separateBlogPreview['html'], 'footnote-margin'),
    'Editor preview uses the selected blog footnote layout');
$pdo->prepare('UPDATE blog_metadata SET footnote_margin_notes=0 WHERE blog_id=?')->execute([1]);
BlogContext::select($pdo, 1, 1);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
$pdo->prepare(
    'INSERT INTO mastodon_accounts(user_id,blog_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
     VALUES(?,?,?,?,?,?,?,?,?)'
)->execute([1, $separateBlogId, 'https://social.example', 'first@social.example', Security::encrypt('separate-token'), '{title}', 1, time(), time()]);
$separateAccountId = (int)$pdo->lastInsertId();
check(MastodonOutbox::enqueue(1, $separateAccountId) === false,
    'A Mastodon account connected to another blog cannot publish this blog post');
$pdo->exec("UPDATE posts SET status='published',published_at=1 WHERE id=1");
check(MastodonOutbox::queuePublishedPost(1), 'Auto-publishing queues newly published posts');
check((int)$pdo->query('SELECT COUNT(*) FROM mastodon_account_outbox WHERE post_id=1')->fetchColumn() === 2, 'Auto-publishing queues one job for each linked account');
check((int)$pdo->query('SELECT COUNT(*) FROM mastodon_accounts WHERE blog_id=1')->fetchColumn() === 2
    && (int)$pdo->query('SELECT COUNT(*) FROM mastodon_accounts WHERE blog_id=' . $separateBlogId)->fetchColumn() === 1,
    'Mastodon connections remain isolated and separately counted per blog');
$pdo->exec('DELETE FROM blogs WHERE id=' . $separateBlogId);
check(!MastodonOutbox::queuePublishedPost(1), 'Outbox prevents duplicate publish jobs per account');
$pdo->exec("UPDATE mastodon_account_outbox SET status='failed',attempts=5 WHERE post_id=1 AND account_id=1");
check(MastodonOutbox::enqueue(1, 1), 'Failed Mastodon jobs can be manually retried');
check($pdo->query('SELECT status FROM mastodon_account_outbox WHERE post_id=1 AND account_id=1')->fetchColumn() === 'pending', 'Mastodon retries reset the account outbox state');
$pdo->exec("UPDATE mastodon_accounts SET instance_url='https://127.0.0.1' WHERE id=1");
check(
    $pdo->query('SELECT instance_url FROM mastodon_accounts WHERE id=1')->fetchColumn() === 'https://127.0.0.1',
    'Outbox test account is configured with a rejected loopback address'
);
check(MastodonOutbox::processAvailable(1) === 0, 'Outbox worker does not report rejected remote requests as sent');
check(
    (int)$pdo->query("SELECT COUNT(*) FROM mastodon_account_outbox WHERE post_id=1 AND status='retry'")->fetchColumn() === 1,
    'Outbox worker schedules failed account requests for retry'
);
$statsBlogQuery = $pdo->prepare('SELECT id,timezone FROM blogs WHERE user_id=?');
$statsBlogQuery->execute([(int)$_SESSION['user_id']]);
$statsBlog = $statsBlogQuery->fetch();
$statsTimezone = new DateTimeZone((string)$statsBlog['timezone']);
$statsToday = new DateTimeImmutable('today', $statsTimezone);
$statsTodayKey = $statsToday->format('Y-m-d');
$statsBaseline = ['words' => 0, 'articles' => 0, 'minutes' => 0];
$writingMigrationQuery = $pdo->prepare(
    "SELECT applied_at FROM schema_migrations WHERE version='018_writing_totals.sqlite.sql'"
);
$writingMigrationQuery->execute();
$writingMigrationStartedAt = (int)$writingMigrationQuery->fetchColumn();
$trackingPostBody = 'one two three';
$trackingPostTime = $writingMigrationStartedAt - 172800;
$trackingPostPublishedAt = $writingMigrationStartedAt - 259200;
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(?,?,?,?, 'published',?,?,?)"
)->execute([
    (int)$statsBlog['id'],
    'Writing activity test',
    'writing-activity-test',
    $trackingPostBody,
    $trackingPostTime,
    $trackingPostTime,
    $trackingPostPublishedAt,
]);
$trackingPostId = (int)$pdo->lastInsertId();
$statsBaselineQuery = $pdo->prepare(
    "SELECT title,body_markdown,updated_at FROM posts WHERE blog_id=? AND status='published'"
);
$statsBaselineQuery->execute([(int)$statsBlog['id']]);
foreach ($statsBaselineQuery->fetchAll() as $baselinePost) {
    $baselineBody = Markdown::postBody($baselinePost);
    $baselineWords = Markdown::wordCount($baselineBody);
    $statsBaseline['words'] += $baselineWords;
    $statsBaseline['articles']++;
    $statsBaseline['minutes'] += Markdown::readingTimeMinutes($baselineBody);
}
$statsNow = time();
$statsYesterday = $statsToday->modify('-1 day')->setTime(12, 0)->getTimestamp();
$insertStatsPost = $pdo->prepare(
    'INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(?,?,?,?,?,?,?,?)'
);
$insertStatsPost->execute([(int)$statsBlog['id'], 'Stats today', 'dashboard-stat-today', 'one two three', 'published', $statsNow, $statsNow, $statsNow]);
$insertStatsPost->execute([(int)$statsBlog['id'], 'Stats older', 'dashboard-stat-older', 'four five', 'published', $statsNow, $statsYesterday, $statsYesterday]);
$insertStatsPost->execute([
    (int)$statsBlog['id'],
    'Stats draft',
    'dashboard-stat-draft',
    str_repeat('draftword ', 100),
    'draft',
    $statsNow,
    $statsNow,
    null,
]);
ob_start();
(new DashboardController())->index();
$dashboardHtml = (string)ob_get_clean();
check(str_contains($dashboardHtml, 'Mastodon @first@social.example')
    && !str_contains($dashboardHtml, 'href="https://127.0.0.1/@first"'),
    'Dashboard keeps unsafe Mastodon endpoints visible without linking to them');
$todayActivityQuery = $pdo->prepare(
    'SELECT words_written FROM writing_daily_totals WHERE blog_id=? AND activity_date=?'
);
$todayActivityQuery->execute([(int)$statsBlog['id'], $statsTodayKey]);
$todayStatsWords = (int)($todayActivityQuery->fetchColumn() ?: 0);
$actualStats = [];
preg_match_all('/data-stat="([^"]+)" data-value="(\d+)"/', $dashboardHtml, $actualStatMatches, PREG_SET_ORDER);
foreach ($actualStatMatches as $actualStatMatch) {
    $actualStats[$actualStatMatch[1]] = (int)$actualStatMatch[2];
}
check(($actualStats['words-today'] ?? null) === $todayStatsWords
    && ($actualStats['words-total'] ?? null) === $statsBaseline['words'] + 5
    && ($actualStats['published-articles'] ?? null) === $statsBaseline['articles'] + 2
    && ($actualStats['reading-minutes'] ?? null) === $statsBaseline['minutes'] + 2
    && preg_match('/data-date="' . preg_quote($statsTodayKey, '/') . '"\s+data-words="' . $todayStatsWords . '"/', $dashboardHtml) === 1,
    'Dashboard totals include published articles while daily activity starts with the writing-tracking migration');
$trackingPublicationDate = (new DateTimeImmutable('@' . $trackingPostPublishedAt))
    ->setTimezone($statsTimezone)->format('Y-m-d');
$trackingLastEditDate = (new DateTimeImmutable('@' . $trackingPostTime))
    ->setTimezone($statsTimezone)->format('Y-m-d');
$publicationCell = preg_match(
    '/data-date="' . preg_quote($trackingPublicationDate, '/') . '"\s+data-words="(\d+)"/',
    $dashboardHtml,
    $publicationCellMatch
);
$lastEditCell = preg_match(
    '/data-date="' . preg_quote($trackingLastEditDate, '/') . '"\s+data-words="(\d+)"/',
    $dashboardHtml,
    $lastEditCellMatch
);
check(
    $publicationCell === 1 && (int)$publicationCellMatch[1] === 3
        && $lastEditCell === 1 && (int)$lastEditCellMatch[1] === 0,
    'Legacy heatmap activity is assigned to publication date, not last edit date'
);
$pdo->exec("DELETE FROM posts WHERE slug LIKE 'dashboard-stat-%'");
$trackingBaselineWords = WritingActivity::publishedWordCount($pdo, (int)$statsBlog['id']);
$pdo->prepare(
    'UPDATE writing_daily_totals SET starting_words=?,words_written=0 WHERE blog_id=? AND activity_date=?'
)->execute([$trackingBaselineWords, (int)$statsBlog['id'], $statsTodayKey]);

$saveTrackingPost = static function (string $body) use ($trackingPostId): void {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_FILES = [];
    $_POST = [
        '_csrf' => Security::csrf(),
        'editor_token' => str_repeat('d', 64),
        'editor_media_ids' => '',
        'editor_media_data' => '[]',
        'title' => 'Writing activity test',
        'body_markdown' => $body,
        'excerpt' => '',
        'tags' => '',
        'action' => 'published',
    ];
    (new DashboardController())->edit((string)$trackingPostId);
};
$saveTrackingPost($trackingPostBody);
$trackingDateQuery = $pdo->prepare(
    'SELECT activity_date,words_written FROM writing_daily_totals WHERE blog_id=?'
);
$trackingDateQuery->execute([(int)$statsBlog['id']]);
$trackingRows = $trackingDateQuery->fetchAll();
$trackingToday = (new DateTimeImmutable('today', $statsTimezone))->format('Y-m-d');
$trackingTodayWords = 0;
$legacyTrackingWords = 0;
foreach ($trackingRows as $trackingRow) {
    if ((string)$trackingRow['activity_date'] === $trackingToday) {
        $trackingTodayWords += (int)$trackingRow['words_written'];
    } elseif ((string)$trackingRow['activity_date'] === $trackingPublicationDate) {
        $legacyTrackingWords = (int)$trackingRow['words_written'];
    }
}
check($trackingTodayWords === 0 && $legacyTrackingWords === 3
    && (int)$pdo->query('SELECT published_at FROM posts WHERE id=' . $trackingPostId)->fetchColumn() === $trackingPostPublishedAt,
    'Editing a legacy published post preserves its original publication-day activity');
$saveTrackingPost($trackingPostBody . ' ' . str_repeat('addedword ', 100));
$todayActivityQuery->execute([(int)$statsBlog['id'], $trackingToday]);
$trackingTodayWords = (int)$todayActivityQuery->fetchColumn();
check($trackingTodayWords === 100, 'Adding words increases today by the net growth in published content');
$saveTrackingPost($trackingPostBody);
$todayActivityQuery->execute([(int)$statsBlog['id'], $trackingToday]);
check((int)$todayActivityQuery->fetchColumn() === 0,
    'Removing 100 words after adding them cancels the increase instead of leaving an inflated total');
ob_start();
(new DashboardController())->index();
$activityDashboardHtml = (string)ob_get_clean();
$publicationCell = preg_match(
    '/data-date="' . preg_quote($trackingPublicationDate, '/') . '"\s+data-words="(\d+)"/',
    $activityDashboardHtml,
    $publicationCellMatch
);
$lastEditCell = preg_match(
    '/data-date="' . preg_quote($trackingLastEditDate, '/') . '"\s+data-words="(\d+)"/',
    $activityDashboardHtml,
    $lastEditCellMatch
);
check(preg_match('/data-stat="words-today" data-value="(\d+)"/', $activityDashboardHtml, $activityStatsMatch) === 1
    && (int)$activityStatsMatch[1] === 0
    && $publicationCell === 1 && (int)$publicationCellMatch[1] === 3
    && $lastEditCell === 1 && (int)$lastEditCellMatch[1] === 0,
    'Dashboard preserves a post on its publication date after editing');
$saveTrackingPost($trackingPostBody);
$todayActivityQuery->execute([(int)$statsBlog['id'], $trackingToday]);
check((int)$todayActivityQuery->fetchColumn() === 0,
    'Repeated no-op saves do not increase daily writing activity');
$pdo->prepare('DELETE FROM posts WHERE id=?')->execute([$trackingPostId]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
$pdo->prepare(
    'INSERT INTO bluesky_accounts(user_id,blog_id,service_url,account_handle,account_did,app_password_encrypted,status_template,auto_publish,created_at,updated_at)
     VALUES(?,?,?,?,?,?,?,?,?,?)'
)->execute([
    1, 1, 'https://bsky.social', 'stoeckchen.bsky.social', 'did:plc:testaccount',
    Security::encrypt('test-app-password'), '{title} {url}', 0, time(), time(),
]);
$blueskyDashboardAccountId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO bluesky_account_outbox(post_id,account_id,event_key,status,attempts,remote_status_id,remote_status_url,published_at,created_at,updated_at)
     VALUES(?,?,'published-v1','sent',1,?,?,?,?,?)"
)->execute([
    1,
    $blueskyDashboardAccountId,
    'at://did:plc:testaccount/app.bsky.feed.post/3jzfcijpj2z2a',
    'https://bsky.app/profile/did:plc:testaccount/post/3jzfcijpj2z2a',
    time(),
    time(),
    time(),
]);
$pdo->prepare(
    'INSERT INTO bluesky_accounts(user_id,blog_id,service_url,account_handle,account_did,app_password_encrypted,status_template,auto_publish,profile_url,avatar_url,profile_checked_at,created_at,updated_at)
     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'
)->execute([
    1, 1, 'https://bsky.social', 'other.bsky.social', 'did:plc:otheraccount',
    Security::encrypt('test-app-password'), '{title} {url}', 0,
    'https://bsky.app/profile/other.bsky.social', 'https://cdn.bsky.app/avatar/test', time(), time(), time(),
]);
$unpublishedBlueskyAccountId = (int)$pdo->lastInsertId();
ob_start();
(new DashboardController())->index();
$dashboardHtml = (string)ob_get_clean();
$lastError = $pdo->query("SELECT last_error FROM mastodon_account_outbox WHERE post_id=1 AND status='retry'")->fetchColumn();
$dashboardSocialChecks = [
    'first Mastodon account' => str_contains($dashboardHtml, '@first@social.example'),
    'second Mastodon account' => str_contains($dashboardHtml, '@second@elsewhere.example'),
    'retry status' => str_contains($dashboardHtml, 'retry'),
    'pending status' => str_contains($dashboardHtml, 'pending'),
    'single-blog panel hidden' => !str_contains($dashboardHtml, 'class="active-blog-panel"'),
    'blog settings link' => str_contains($dashboardHtml, 'href="/settings/blog?blog_id=1">Blog Settings</a>'),
    'social publishing group' => str_contains($dashboardHtml, 'class="post-card__social-grid" role="group" aria-label="Social account publishing"'),
    'Mastodon card' => str_contains($dashboardHtml, 'class="post-card__social-card post-card__social-card--mastodon"'),
    'Bluesky card' => str_contains($dashboardHtml, 'class="post-card__social-card post-card__social-card--bluesky"'),
    'retry data status' => str_contains($dashboardHtml, 'data-status="retry"'),
    'sent data status' => str_contains($dashboardHtml, 'data-status="sent"'),
    'Mastodon failure detail' => is_string($lastError) && $lastError !== '' && str_contains($dashboardHtml, Security::e($lastError)),
    'Bluesky account label' => str_contains($dashboardHtml, 'Bluesky @stoeckchen.bsky.social'),
    'Bluesky service URL' => str_contains($dashboardHtml, 'https://bsky.social</small>'),
    'Bluesky sent URL' => str_contains($dashboardHtml, 'href="https://bsky.app/profile/did:plc:testaccount/post/3jzfcijpj2z2a"'),
    'Bluesky publish action' => str_contains($dashboardHtml, 'Send as Bluesky @other.bsky.social'),
    'Bluesky publish route' => str_contains($dashboardHtml, '/bluesky/publish/1/' . $unpublishedBlueskyAccountId),
    'manual all-post check action' => str_contains($dashboardHtml, 'action="/dashboard/social/check"')
        && str_contains($dashboardHtml, 'Check all social posts')
        && str_contains($dashboardHtml, 'Automatic checks every 12 hours'),
    'no cross-network account label' => !str_contains($dashboardHtml, 'Mastodon @stoeckchen.bsky.social'),
    'no obsolete Mastodon action' => !str_contains($dashboardHtml, 'Send now to Mastodon'),
];
$failedDashboardSocialChecks = array_keys(array_filter(
    $dashboardSocialChecks,
    static fn(bool $passed): bool => !$passed
));
check($failedDashboardSocialChecks === [],
    'Dashboard keeps Bluesky and Mastodon account labels and delivery states separate'
        . ($failedDashboardSocialChecks === [] ? '' : ' (failed: ' . implode(', ', $failedDashboardSocialChecks) . ')'));
$_SESSION['user_id'] = 1;
$_POST = ['_csrf' => Security::csrf()];
(new BlueskyAccountsController())->publish('1', (string)$unpublishedBlueskyAccountId);
check($pdo->query(
    "SELECT status FROM bluesky_account_outbox WHERE post_id=1 AND account_id=" . $unpublishedBlueskyAccountId
)->fetchColumn() === 'pending'
    && $pdo->query(
        'SELECT status FROM bluesky_account_outbox WHERE post_id=1 AND account_id=' . $blueskyDashboardAccountId
    )->fetchColumn() === 'sent',
    'Manual Bluesky publishing queues only the account selected in the dashboard');
$_POST = [];
$pdo->exec("UPDATE mastodon_account_outbox SET status='failed' WHERE post_id=1 AND account_id=1");
$pdo->exec(
    "UPDATE mastodon_account_outbox SET status='sent',remote_status_id='123456',
     remote_status_url='https://elsewhere.example/@second/123456' WHERE post_id=1 AND account_id=2"
);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Security::csrf()];
(new DashboardController())->checkSocialPosts();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];
check((int)$pdo->query(
    'SELECT remote_check_requested FROM mastodon_account_outbox WHERE post_id=1 AND account_id=2'
)->fetchColumn() === 1
    && (int)$pdo->query(
        'SELECT remote_check_requested FROM bluesky_account_outbox WHERE post_id=1 AND account_id='
            . $blueskyDashboardAccountId
    )->fetchColumn() === 1,
    'Dashboard manual check queues sent Mastodon and Bluesky posts for the active blog');
$missingPostError = 'This post is no longer available on ';
$pdo->prepare(
    "UPDATE mastodon_account_outbox SET status='failed',last_error=? WHERE post_id=1 AND account_id=2"
)->execute([$missingPostError . 'Mastodon. You can send it again.']);
$pdo->prepare(
    "UPDATE bluesky_account_outbox SET status='failed',last_error=? WHERE post_id=1 AND account_id=?"
)->execute([$missingPostError . 'Bluesky. You can send it again.', $blueskyDashboardAccountId]);
ob_start();
(new DashboardController())->index();
$missingSocialPostsHtml = (string)ob_get_clean();
check(str_contains($missingSocialPostsHtml, 'Send again as Mastodon @second@elsewhere.example'),
    'Missing Mastodon posts offer a send-again action');
check(str_contains($missingSocialPostsHtml, 'Send again as Bluesky @stoeckchen.bsky.social'),
    'Missing Bluesky posts offer a send-again action');
$pdo->prepare(
    "UPDATE mastodon_account_outbox SET status='sent',last_error=NULL WHERE post_id=1 AND account_id=2"
)->execute();
$pdo->prepare(
    "UPDATE bluesky_account_outbox SET status='sent',last_error=NULL WHERE post_id=1 AND account_id=?"
)->execute([$blueskyDashboardAccountId]);
ob_start();
(new DashboardController())->index();
$dashboardHtml = (string)ob_get_clean();
$requeueDashboardChecks = [
    'failed state' => str_contains($dashboardHtml, 'failed'),
    'sent state' => str_contains($dashboardHtml, 'sent'),
    'failed account retry action' => str_contains($dashboardHtml, 'Send as Mastodon @first@social.example'),
    'sent account has no retry action' => !str_contains($dashboardHtml, 'Send as Mastodon @second@elsewhere.example'),
    'sent post URL' => str_contains($dashboardHtml, 'href="https://elsewhere.example/@second/123456"'),
    'sent account cannot be requeued' => !MastodonOutbox::enqueue(1, 2),
    'failed account can be requeued' => MastodonOutbox::enqueue(1, 1),
];
$failedRequeueDashboardChecks = array_keys(array_filter(
    $requeueDashboardChecks,
    static fn(bool $passed): bool => !$passed
));
check($failedRequeueDashboardChecks === [],
    'Only failed jobs are requeued when another account has already published'
        . ($failedRequeueDashboardChecks === [] ? '' : ' (failed: ' . implode(', ', $failedRequeueDashboardChecks) . ')'));
$scheduledNow = time();
$dueScheduledAt = $scheduledNow - 120;
$insertScheduledPost = $pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at,published_at)
     VALUES(1,?,?,'Scheduled body','draft',?,?,?)"
);
$insertScheduledPost->execute(['Scheduled first publish', 'scheduled-first-publish', $scheduledNow, $scheduledNow, null]);
$firstScheduledPostId = (int)$pdo->lastInsertId();
$insertScheduledPost->execute([
    'Scheduled republish',
    'scheduled-republish',
    $scheduledNow,
    $scheduledNow,
    $scheduledNow - 86400,
]);
$republishedScheduledPostId = (int)$pdo->lastInsertId();
$insertScheduledPost->execute(['Future scheduled post', 'future-scheduled-post', $scheduledNow, $scheduledNow, null]);
$futureScheduledPostId = (int)$pdo->lastInsertId();
$insertScheduledPost->execute(['Editor scheduled post', 'editor-scheduled-post', $scheduledNow, $scheduledNow, null]);
$editorScheduledPostId = (int)$pdo->lastInsertId();
$editorScheduleTimezone = new \DateTimeZone('Europe/Berlin');
$editorScheduleInput = (new \DateTimeImmutable('@' . ($scheduledNow + 3600)))
    ->setTimezone($editorScheduleTimezone)
    ->format('Y-m-d\TH:i');
$editorScheduleExpected = \DateTimeImmutable::createFromFormat(
    '!Y-m-d\TH:i',
    $editorScheduleInput,
    $editorScheduleTimezone
)->getTimestamp();
$_SESSION = ['user_id' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'editor_token' => str_repeat('b', 64),
    'editor_media_ids' => '',
    'editor_media_data' => '[]',
    'title' => 'Editor scheduled post',
    'body_markdown' => 'Scheduled from the editor',
    'excerpt' => '',
    'tags' => '',
    'action' => 'schedule',
    'publish_at' => $editorScheduleInput,
    'publish_timezone' => 'Europe/Berlin',
];
$_FILES = [];
(new DashboardController())->edit((string)$editorScheduledPostId);
check($pdo->query('SELECT status FROM posts WHERE id=' . $editorScheduledPostId)->fetchColumn() === 'draft'
    && (int)$pdo->query('SELECT scheduled_at FROM post_schedules WHERE post_id=' . $editorScheduledPostId)->fetchColumn() === $editorScheduleExpected,
    'The editor stores future publication times without publishing posts early');
$pastScheduleInput = (new \DateTimeImmutable('@' . (time() - 3600)))
    ->setTimezone($editorScheduleTimezone)
    ->format('Y-m-d\TH:i');
$_POST['publish_at'] = $pastScheduleInput;
ob_start();
(new DashboardController())->edit((string)$editorScheduledPostId);
$invalidScheduleHtml = (string)ob_get_clean();
check(str_contains($invalidScheduleHtml, 'The scheduled time must be in the future.')
    && (int)$pdo->query('SELECT scheduled_at FROM post_schedules WHERE post_id=' . $editorScheduledPostId)->fetchColumn() === $editorScheduleExpected,
    'The server rejects past schedule times without changing an existing schedule');
$insertSchedule = $pdo->prepare('INSERT INTO post_schedules(post_id,scheduled_at,created_at) VALUES(?,?,?)');
$insertSchedule->execute([$firstScheduledPostId, $dueScheduledAt, $scheduledNow]);
$scheduledDraftShareToken = DraftSharing::createForDraft($firstScheduledPostId);
$insertSchedule->execute([$republishedScheduledPostId, $dueScheduledAt, $scheduledNow]);
$insertSchedule->execute([$futureScheduledPostId, $scheduledNow + 3600, $scheduledNow]);
check(PostScheduler::publishDue($scheduledNow, 10) === 2
    && $pdo->query('SELECT status FROM posts WHERE id=' . $firstScheduledPostId)->fetchColumn() === 'published'
    && (int)$pdo->query('SELECT published_at FROM posts WHERE id=' . $firstScheduledPostId)->fetchColumn() === $dueScheduledAt
    && (int)$pdo->query('SELECT COUNT(*) FROM post_schedules WHERE post_id=' . $firstScheduledPostId)->fetchColumn() === 0
    && (int)$pdo->query('SELECT COUNT(*) FROM mastodon_account_outbox WHERE post_id=' . $firstScheduledPostId)->fetchColumn() === 2
    && DraftSharing::findDraftByToken($scheduledDraftShareToken) === null,
    'Due scheduled posts are published and first publications enter the Mastodon outbox');
check($pdo->query('SELECT status FROM posts WHERE id=' . $republishedScheduledPostId)->fetchColumn() === 'published'
    && (int)$pdo->query('SELECT published_at FROM posts WHERE id=' . $republishedScheduledPostId)->fetchColumn() === $scheduledNow - 86400
    && (int)$pdo->query('SELECT COUNT(*) FROM mastodon_account_outbox WHERE post_id=' . $republishedScheduledPostId)->fetchColumn() === 0
    && $pdo->query('SELECT status FROM posts WHERE id=' . $futureScheduledPostId)->fetchColumn() === 'draft',
    'Scheduled republishes do not requeue Mastodon and future posts remain drafts');
$insertScheduledPost->execute([
    'Manual republish',
    'manual-republish',
    $scheduledNow,
    $scheduledNow,
    $scheduledNow - 86400,
]);
$manualRepublishPostId = (int)$pdo->lastInsertId();
$_SESSION = ['user_id' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'editor_token' => str_repeat('a', 64),
    'editor_media_ids' => '',
    'editor_media_data' => '[]',
    'title' => 'Manual republish',
    'body_markdown' => 'Republished body',
    'excerpt' => '',
    'tags' => '',
    'action' => 'published',
];
$_FILES = [];
(new DashboardController())->edit((string)$manualRepublishPostId);
check((int)$pdo->query('SELECT COUNT(*) FROM mastodon_account_outbox WHERE post_id=' . $manualRepublishPostId)->fetchColumn() === 0,
    'Manually republishing an existing post does not queue a duplicate Mastodon publication');
check(Mastodon::normalizeInstance('https://social.example/') === 'https://social.example', 'Mastodon instance URLs are normalized');
check(Mastodon::statusUrl('https://mastodon.social', 'herrstoeckchen', '123456')
    === 'https://mastodon.social/@herrstoeckchen/123456',
    'Mastodon status links are derived from the connected instance and status identifier');
$resolveMethod = new ReflectionMethod(Mastodon::class, 'pinnedResolution');
check(
    $resolveMethod->invoke(null, 'social.example', ['1.1.1.1', '8.8.8.8', '2001:4860:4860::8888'])
        === 'social.example:443:1.1.1.1,8.8.8.8,[2001:4860:4860::8888]',
    'Mastodon pins all validated IPv4 and IPv6 addresses in one cURL resolve entry'
);
check(
    str_contains(Mastodon::authorizationUrl('https://social.example', 'app-id', 'https://inklet.example/callback', 'csrf-state'), 'state=csrf-state'),
    'Mastodon OAuth authorization URL carries its CSRF state'
);
try {
    Mastodon::normalizeInstance('http://social.example');
    check(false, 'Mastodon connections require HTTPS');
} catch (RuntimeException) {
    check(true, 'Mastodon connections require HTTPS');
}
check(
    Mastodon::renderStatus('New post: {title} ({url})', 'Hello', 'https://example.test/hello')
        === 'New post: Hello (https://example.test/hello)',
    'Mastodon post templates render supported placeholders'
);

$testDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inklet-transfer-' . bin2hex(random_bytes(8));
if (!mkdir($testDirectory, 0700) || !mkdir($testDirectory . DIRECTORY_SEPARATOR . 'storage', 0700)
    || !mkdir($testDirectory . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads', 0700)) {
    throw new RuntimeException('Unable to prepare transfer test directory');
}
$testUploads = $testDirectory . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
$testFiles = [];
$testMediaFiles = [];
try {
    App::boot($testDirectory);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=', true);
    $imageName = str_repeat('a', 64) . '.png';
    file_put_contents($testUploads . DIRECTORY_SEPARATOR . $imageName, $png);
    $testMediaFiles[] = $imageName;
    $pdo->prepare('INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)')
        ->execute([1, $imageName, 'image/png', strlen($png), 1, 1, 1]);
    $mediaId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,?)')->execute([1, $mediaId, 0]);
    $externalName = str_repeat('b', 64) . '.png';
    $pdo->prepare('UPDATE posts SET body_markdown=? WHERE id=1')->execute([
        '![img](https://old.example/media/' . $imageName . ') ![external](https://external.example/media/' . $externalName . ')',
    ]);
    $pdo->exec("INSERT INTO tags(blog_id,name,slug) VALUES(1,'Tag','tag')");
    $tagId = (int)$pdo->query("SELECT id FROM tags WHERE blog_id=1 AND slug='tag'")->fetchColumn();
    $pdo->prepare('INSERT INTO post_tags(post_id,tag_id) VALUES(?,?)')->execute([1, $tagId]);
    $export = PostTransfer::export($pdo, 1);
    $exportedPosts = json_decode($export, true, 64, JSON_THROW_ON_ERROR)['posts'];
    $exportPath = $testDirectory . DIRECTORY_SEPARATOR . 'export.json';
    file_put_contents($exportPath, $export);
    $testFiles[] = $exportPath;
    $pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('transfer@example.org','hash','active',0,1)");
    $transferUserId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)')
        ->execute([$transferUserId, 'Transfer', 'transfer', 1]);
    $transferBlogId = (int)$pdo->lastInsertId();
    $result = PostTransfer::import($pdo, $transferBlogId, $exportPath, 'inklet');
    $again = PostTransfer::import($pdo, $transferBlogId, $exportPath, 'inklet');
    $importedPostQuery = $pdo->prepare(
        'SELECT p.* FROM posts p JOIN imported_post_sources s ON s.post_id=p.id
         WHERE s.blog_id=? AND s.source_hash=?'
    );
    $importedPostQuery->execute([$transferBlogId, $exportedPosts[0]['source']]);
    $importedPost = $importedPostQuery->fetch(PDO::FETCH_ASSOC);
    $importedMediaQuery = $pdo->prepare(
        'SELECT m.filename FROM post_media pm JOIN media_assets m ON m.id=pm.media_id WHERE pm.post_id=?'
    );
    $importedMediaQuery->execute([(int)$importedPost['id']]);
    $importedMedia = $importedMediaQuery->fetchColumn();
    if (is_string($importedMedia)) $testMediaFiles[] = $importedMedia;
    $expectedImportCount = count($exportedPosts);
    check($result === ['imported' => $expectedImportCount, 'skipped' => 0]
        && $again === ['imported' => 0, 'skipped' => $expectedImportCount],
        'Inklet import skips already-imported posts');
    check(is_string($importedMedia) && $importedMedia !== $imageName,
        'Inklet import assigns a new name to media');
    check(str_contains($importedPost['body_markdown'], '/media/' . $importedMedia)
        && !str_contains($importedPost['body_markdown'], 'old.example')
        && str_contains($importedPost['body_markdown'], 'https://external.example/media/' . $externalName),
        'Inklet import rewrites local media links but preserves external links');
    check(file_get_contents($testUploads . DIRECTORY_SEPARATOR . $importedMedia) === $png
        && (int)$pdo->query('SELECT COUNT(*) FROM post_tags WHERE post_id=' . (int)$importedPost['id'])->fetchColumn() === 1
        && (int)$pdo->query('SELECT COUNT(*) FROM post_media WHERE post_id=' . (int)$importedPost['id'])->fetchColumn() === 1,
        'Inklet export and import preserve media bytes, tags and attachments');

    $pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('rollback@example.org','hash','active',0,1)");
    $rollbackUserId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)')
        ->execute([$rollbackUserId, 'Rollback', 'rollback', 1]);
    $rollbackBlogId = (int)$pdo->lastInsertId();
    $invalidExport = json_decode($export, true, 64, JSON_THROW_ON_ERROR);
    $invalidExport['posts'][] = $invalidExport['posts'][0];
    $invalidExport['posts'][1]['source'] = str_repeat('f', 64);
    $invalidExport['posts'][1]['status'] = 'invalid';
    $invalidPath = $testDirectory . DIRECTORY_SEPARATOR . 'invalid.json';
    file_put_contents($invalidPath, json_encode($invalidExport, JSON_THROW_ON_ERROR));
    $testFiles[] = $invalidPath;
    try {
        PostTransfer::import($pdo, $rollbackBlogId, $invalidPath, 'inklet');
        check(false, 'Invalid import rolls back posts and uploaded media');
    } catch (RuntimeException) {
        $rollbackPostCount = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE blog_id=?');
        $rollbackPostCount->execute([$rollbackBlogId]);
        $rollbackMediaCount = $pdo->prepare('SELECT COUNT(*) FROM media_assets WHERE blog_id=?');
        $rollbackMediaCount->execute([$rollbackBlogId]);
        check((int)$rollbackPostCount->fetchColumn() === 0
            && (int)$rollbackMediaCount->fetchColumn() === 0
            && count(glob($testUploads . DIRECTORY_SEPARATOR . '*') ?: []) === count($testMediaFiles),
            'Invalid import rolls back posts and uploaded media');
    }

    $csvPath = $testDirectory . DIRECTORY_SEPARATOR . 'writefreely.csv';
    $csv = fopen($csvPath, 'wb');
    fputcsv($csv, ['id','slug','blog','url','created','title','body'], ',', '"', '');
    fputcsv($csv, ['one','published','blog','https://write.example/blog/published','2025-11-03T13:37:14Z','Alter Titel','# **Erste** [Zeile](https://example.org)' . '\n\n' . 'Weitere **Zeile**' . '\n' . 'Noch eine'], ',', '"', '');
    fputcsv($csv, ['two','','','https://write.example/two','2025-11-03T13:37:14Z','Entwurf','Inhalt'], ',', '"', '');
    fputcsv($csv, ['three','original-slug','blog','https://write.example/three','2025-11-03T13:37:14Z','','## Titel &amp; Text' . "\r\n" . '*Inhalt*' . "\r\n" . 'Ende'], ',', '"', '');
    fputcsv($csv, ['four','published','blog','https://write.example/four','2025-11-03T13:37:14Z','Ersatztitel','\nText mit \*Escape\*'], ',', '"', '');
    fputcsv($csv, ['five','last-line','blog','https://write.example/five','2025-11-03T13:37:14Z','','# Einzelner Titel\n\n'], ',', '"', '');
    fclose($csv);
    $testFiles[] = $csvPath;
    $result = PostTransfer::import($pdo, $transferBlogId, $csvPath, 'writefreely');
    $again = PostTransfer::import($pdo, $transferBlogId, $csvPath, 'writefreely');
    $csvPostQuery = $pdo->prepare('SELECT id,title,slug,status,body_markdown FROM posts WHERE blog_id=? ORDER BY id');
    $csvPostQuery->execute([$transferBlogId]);
    $csvPosts = $csvPostQuery->fetchAll(PDO::FETCH_ASSOC);
    $csvPosts = array_column($csvPosts, null, 'title');
    check($result === ['imported' => 5, 'skipped' => 0] && $again === ['imported' => 0, 'skipped' => 5]
        && $csvPosts['Erste Zeile']['slug'] === 'published'
        && $csvPosts['Erste Zeile']['status'] === 'published'
        && $csvPosts['Erste Zeile']['body_markdown'] === "Weitere **Zeile**\nNoch eine"
        && $csvPosts['Titel & Text']['slug'] === 'original-slug'
        && $csvPosts['Titel & Text']['body_markdown'] === "*Inhalt*\nEnde"
        && $csvPosts['Inhalt']['status'] === 'draft' && $csvPosts['Inhalt']['body_markdown'] === 'Inhalt'
        && $csvPosts['Ersatztitel']['slug'] === 'published-2'
        && $csvPosts['Ersatztitel']['body_markdown'] === 'Text mit \*Escape\*'
        && $csvPosts['Einzelner Titel']['body_markdown'] === "# Einzelner Titel\n\n",
        'WriteFreely CSV splits Markdown titles, preserves slugs and bodies, handles line endings and skips duplicates');
    App::boot(dirname(__DIR__));
    $_SESSION = ['user_id' => $transferUserId];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['_csrf' => Security::csrf(), 'title' => 'Titel & Text', 'body_markdown' => 'Edited content', 'status' => 'published'];
    $_FILES = [];
    (new DashboardController())->edit((string)$csvPosts['Titel & Text']['id']);
    check($pdo->query('SELECT slug FROM posts WHERE id=' . (int)$csvPosts['Titel & Text']['id'])->fetchColumn() === 'original-slug',
        'Editing an imported body without changing its title preserves its CSV slug');
    App::boot($testDirectory);
    $importedOutboxQuery = $pdo->prepare(
        'SELECT COUNT(*) FROM mastodon_account_outbox o JOIN posts p ON p.id=o.post_id WHERE p.blog_id=?'
    );
    $importedOutboxQuery->execute([$transferBlogId]);
    check((int)$importedOutboxQuery->fetchColumn() === 0,
        'Importing published posts does not queue Mastodon jobs');
} finally {
    foreach ($testMediaFiles as $testMediaFile) unlink($testUploads . DIRECTORY_SEPARATOR . $testMediaFile);
    foreach ($testFiles as $testFile) unlink($testFile);
    rmdir($testUploads);
    rmdir($testDirectory . DIRECTORY_SEPARATOR . 'storage');
    rmdir($testDirectory);
    App::boot(dirname(__DIR__));
}

$previousRemoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '192.0.2.77';
$pdo->exec("UPDATE captcha_configuration SET provider='none',login_enabled=0 WHERE id=1");
$authEmail = 'login-flow@example.org';
$authPassword = 'correct horse battery staple';
$pdo->prepare(
    'INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,0,?)'
)->execute([$authEmail, password_hash($authPassword, PASSWORD_DEFAULT), 'active', time()]);
$authUserId = (int)$pdo->lastInsertId();
$emailChangeUser = $pdo->prepare(
    'INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,0,?)'
);
$emailChangeUser->execute([
    'email-change-before@example.org',
    password_hash('Email change test password 1234', PASSWORD_DEFAULT),
    'active',
    time(),
]);
$emailChangeUserId = (int)$pdo->lastInsertId();
$pdo->beginTransaction();
$emailChangeToken = EmailChange::queue($pdo, $emailChangeUserId, 'email-change-after@example.org');
$pdo->commit();
$emailChangePending = EmailChange::pendingForUser($pdo, $emailChangeUserId);
$emailChangeOriginal = $pdo->prepare('SELECT email FROM users WHERE id=?');
$emailChangeOriginal->execute([$emailChangeUserId]);
check($emailChangeOriginal->fetchColumn() === 'email-change-before@example.org'
    && $emailChangePending === 'email-change-after@example.org'
    && EmailChange::detailsForToken($emailChangeToken) === ['email' => 'email-change-after@example.org'],
    'Email changes remain pending until a valid confirmation token is used');
check(EmailChange::confirm($emailChangeToken) === 'confirmed'
    && EmailChange::confirm($emailChangeToken) === 'invalid'
    && EmailChange::pendingForUser($pdo, $emailChangeUserId) === null,
    'Email confirmation applies the new address once and consumes its token');
$emailChangeOriginal->execute([$emailChangeUserId]);
check($emailChangeOriginal->fetchColumn() === 'email-change-after@example.org',
    'Confirmed email address becomes the active account address');
if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    throw new RuntimeException('Unable to start a session for authentication integration tests.');
}
$_SESSION = [];
$_COOKIE = [];
$authController = new AuthController();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'email' => $authEmail,
    'password' => 'incorrect password',
];
ob_start();
$authController->login();
$failedLoginHtml = (string)ob_get_clean();
check(str_contains($failedLoginHtml, 'Login failed or account not yet activated.')
    && !isset($_SESSION['user_id']),
    'Login rejects an incorrect password without creating an authenticated session');
$_POST = [
    '_csrf' => Security::csrf(),
    'email' => $authEmail,
    'password' => $authPassword,
    'remember_me' => '1',
];
ob_start();
$authController->login();
ob_end_clean();
check(($_SESSION['user_id'] ?? null) === $authUserId
    && (int)$pdo->query('SELECT COUNT(*) FROM remember_tokens WHERE user_id=' . $authUserId)->fetchColumn() === 1,
    'Login creates an authenticated session and remember-me token for valid credentials');

$totpSecret = Totp::generateSecret();
$recoveryCode = Totp::recoveryCodes(1)[0];
$currentTotpCode = static function (string $secret): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($secret) as $character) {
        $position = strpos($alphabet, $character);
        if ($position === false) {
            throw new RuntimeException('Invalid test TOTP secret.');
        }
        $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) {
            $key .= chr(bindec($chunk));
        }
    }
    $counter = intdiv(time(), 30);
    $digest = hash_hmac('sha1', pack('N2', intdiv($counter, 0x100000000), $counter % 0x100000000), $key, true);
    $offset = ord($digest[strlen($digest) - 1]) & 0x0f;
    $binary = ((ord($digest[$offset]) & 0x7f) << 24)
        | ((ord($digest[$offset + 1]) & 0xff) << 16)
        | ((ord($digest[$offset + 2]) & 0xff) << 8)
        | (ord($digest[$offset + 3]) & 0xff);
    return str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
};
$pdo->prepare('INSERT INTO user_security(user_id,totp_secret,totp_enabled_at) VALUES(?,?,?)')
    ->execute([$authUserId, Security::encrypt($totpSecret), time()]);
$pdo->prepare('INSERT INTO recovery_codes(user_id,code_hash,created_at) VALUES(?,?,?)')
    ->execute([$authUserId, Totp::hashRecoveryCode($recoveryCode, (string)App::config('key')), time()]);
$_SESSION = [];
$_POST = [
    '_csrf' => Security::csrf(),
    'email' => $authEmail,
    'password' => $authPassword,
    'remember_me' => '1',
];
ob_start();
$authController->login();
ob_end_clean();
check(isset($_SESSION['_2fa_user_id']) && (int)$_SESSION['_2fa_user_id'] === $authUserId
    && !isset($_SESSION['user_id']) && !isset($_SESSION['_csrf']),
    'Valid credentials enter the second-factor challenge without authenticating the user');
$_POST = ['_csrf' => Security::csrf(), 'code' => 'not-a-code'];
ob_start();
$authController->loginTwoFactor();
$invalidTwoFactorHtml = (string)ob_get_clean();
check(str_contains($invalidTwoFactorHtml, 'The code is invalid or has already been used.')
    && isset($_SESSION['_2fa_user_id']) && !isset($_SESSION['user_id']),
    'Invalid second-factor codes do not complete authentication');
$_POST = ['_csrf' => Security::csrf(), 'code' => $currentTotpCode($totpSecret)];
ob_start();
$authController->loginTwoFactor();
ob_end_clean();
check(($_SESSION['user_id'] ?? null) === $authUserId && !isset($_SESSION['_2fa_user_id'])
    && (int)$pdo->query('SELECT COUNT(*) FROM remember_tokens WHERE user_id=' . $authUserId)->fetchColumn() === 2,
    'A valid TOTP completes the second-factor challenge and preserves remember-me');
$_SESSION = [];
$_POST = [
    '_csrf' => Security::csrf(),
    'email' => $authEmail,
    'password' => $authPassword,
    'remember_me' => '1',
];
ob_start();
$authController->login();
ob_end_clean();
$_POST = ['_csrf' => Security::csrf(), 'code' => $recoveryCode];
ob_start();
$authController->loginTwoFactor();
ob_end_clean();
$usedRecoveryCode = $pdo->prepare('SELECT used_at FROM recovery_codes WHERE user_id=?');
$usedRecoveryCode->execute([$authUserId]);
$usedRecoveryAt = $usedRecoveryCode->fetchColumn();
check(($_SESSION['user_id'] ?? null) === $authUserId
    && !isset($_SESSION['_2fa_user_id'])
    && $usedRecoveryAt !== false && $usedRecoveryAt !== null
    && (int)$pdo->query('SELECT COUNT(*) FROM remember_tokens WHERE user_id=' . $authUserId)->fetchColumn() === 3,
    'A recovery code completes two-factor login and preserves remember-me');
$_SESSION = [];
$_POST = [
    '_csrf' => Security::csrf(),
    'email' => $authEmail,
    'password' => $authPassword,
];
ob_start();
$authController->login();
ob_end_clean();
$_POST = ['_csrf' => Security::csrf(), 'code' => $recoveryCode];
ob_start();
$authController->loginTwoFactor();
$reusedRecoveryHtml = (string)ob_get_clean();
check(str_contains($reusedRecoveryHtml, 'The code is invalid or has already been used.')
    && isset($_SESSION['_2fa_user_id']) && !isset($_SESSION['user_id'])
    && (int)$pdo->query('SELECT COUNT(*) FROM remember_tokens WHERE user_id=' . $authUserId)->fetchColumn() === 3,
    'A recovery code cannot be reused for a second two-factor login');

$_SESSION = ['_2fa_user_id' => $authUserId];
$_COOKIE = [];
$passkeyRedirect = $authController->finishPasskeyLogin($authUserId, false, hash('sha256', 'passkey-test-ip'));
check($passkeyRedirect === '/dashboard'
    && (int)($_SESSION['user_id'] ?? 0) === $authUserId
    && !isset($_SESSION['_2fa_user_id']),
    'A passkey login completes authentication without an additional TOTP challenge');

$pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$authUserId]);
$restoreSelector = bin2hex(random_bytes(16));
$restoreValidator = bin2hex(random_bytes(32));
$pdo->prepare(
    'INSERT INTO remember_tokens(user_id,selector,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)'
)->execute([$authUserId, $restoreSelector, hash('sha256', $restoreValidator), time() + 86400, time()]);
$_SESSION = [];
$_COOKIE[RememberMe::cookieName()] = $restoreSelector . '.' . $restoreValidator;
RememberMe::restore();
check(($_SESSION['user_id'] ?? null) === $authUserId,
    'A valid remember-me cookie restores the authenticated user session');
$_POST = ['_csrf' => Security::csrf()];
ob_start();
$authController->logout();
ob_end_clean();
check(!isset($_SESSION['user_id']) && !isset($_COOKIE[RememberMe::cookieName()])
    && (int)$pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE selector='" . $restoreSelector . "'")->fetchColumn() === 0,
    'Logout clears the session and revokes its remember-me token');

$_SESSION = ['user_id' => 1];
$adminDeleteUser = $pdo->prepare(
    'INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)'
);
$adminDeleteUser->execute(['admin-delete-test@example.org', password_hash('Test password 1234', PASSWORD_DEFAULT), 'active', 0, time()]);
$adminDeleteUserId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)')->execute([$adminDeleteUserId, 'admin_delete_test']);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'action' => 'update',
    'email' => 'admin-delete-changed@example.org',
    'username' => 'admin_delete_test',
    'status' => 'active',
    'password' => '',
];
ob_start();
(new AdminController())->user((string)$adminDeleteUserId);
ob_end_clean();
$adminEmailAfterChangeAttempt = $pdo->prepare('SELECT email FROM users WHERE id=?');
$adminEmailAfterChangeAttempt->execute([$adminDeleteUserId]);
check($adminEmailAfterChangeAttempt->fetchColumn() === 'admin-delete-test@example.org'
    && EmailChange::pendingForUser($pdo, $adminDeleteUserId) === null,
    'Admin email edits never replace the active address before confirmation is deliverable');
$_SERVER['REQUEST_METHOD'] = 'GET';
$pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)')
    ->execute([$adminDeleteUserId, 'Admin deletion test blog', 'admin-deletion-test', time()]);
$adminDeleteBlogId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(?,?,?,?,'published',?,?)"
)->execute([$adminDeleteBlogId, 'Admin deletion test post', 'admin-deletion-test-post', 'Post body', time(), time()]);
$adminDeletePostId = (int)$pdo->lastInsertId();
$adminDeleteMediaFilename = bin2hex(random_bytes(32)) . '.png';
$pdo->prepare(
    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)'
)->execute([$adminDeleteBlogId, $adminDeleteMediaFilename, 'image/png', 100, 10, 10, time()]);
$adminDeleteMediaId = (int)$pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,?)'
)->execute([$adminDeletePostId, $adminDeleteMediaId, 0]);
ob_start();
(new AdminController())->index();
$adminDeleteDialogHtml = (string)ob_get_clean();
check(str_contains($adminDeleteDialogHtml, '<dialog class="confirm-dialog"')
    && str_contains($adminDeleteDialogHtml, 'data-confirm-open="delete-user-dialog-' . $adminDeleteUserId . '"'),
    'Manage users renders modal delete confirmations');
$_POST = ['_csrf' => Security::csrf(), 'action' => 'delete'];
(new AdminController())->user((string)$adminDeleteUserId);
$adminDeleteStillExists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id=?');
$adminDeleteStillExists->execute([$adminDeleteUserId]);
check((int)$adminDeleteStillExists->fetchColumn() === 1,
    'Admin account deletion requires the explicit confirmation phrase');
$_POST = ['_csrf' => Security::csrf(), 'action' => 'delete', 'delete_confirmation' => 'DELETE'];
(new AdminController())->user((string)$adminDeleteUserId);
$deletedAdminRows = [];
foreach ([
    ['users', 'id', $adminDeleteUserId],
    ['blogs', 'id', $adminDeleteBlogId],
    ['posts', 'id', $adminDeletePostId],
    ['media_assets', 'id', $adminDeleteMediaId],
] as [$table, $column, $id]) {
    $query = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . '=?');
    $query->execute([$id]);
    $deletedAdminRows[] = (int)$query->fetchColumn();
}
check($deletedAdminRows === [0, 0, 0, 0],
    'Admin account deletion cascades through its blog, posts, and media');

$blogDeletePassword = 'Blog-delete-test-password';
$blogDeleteUser = $pdo->prepare(
    'INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)'
);
$blogDeleteUser->execute(['blog-delete-test@example.org', password_hash($blogDeletePassword, PASSWORD_DEFAULT), 'active', 0, time()]);
$blogDeleteUserId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)')->execute([$blogDeleteUserId, 'blog_delete_test']);
$pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)')
    ->execute([$blogDeleteUserId, 'Self-delete test blog', 'self-delete-test', time()]);
$blogDeleteBlogId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(?,?,?,?,'published',?,?)"
)->execute([$blogDeleteBlogId, 'Self-delete test post', 'self-delete-test-post', 'Post body', time(), time()]);
$blogDeletePostId = (int)$pdo->lastInsertId();
$blogDeleteMediaFilename = bin2hex(random_bytes(32)) . '.png';
$pdo->prepare(
    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)'
)->execute([$blogDeleteBlogId, $blogDeleteMediaFilename, 'image/png', 100, 10, 10, time()]);
$blogDeleteMediaId = (int)$pdo->lastInsertId();
$_SESSION = ['user_id' => $blogDeleteUserId];
$_SERVER['REQUEST_METHOD'] = 'POST';
$blogDeleteCsrf = Security::csrf();
$_POST = [
    '_csrf' => $blogDeleteCsrf,
    'blog_id' => (string)$blogDeleteBlogId,
    'current_password' => 'incorrect password',
    'delete_confirmation' => 'DELETE',
];
ob_start();
(new \Inklet\Controllers\AccountController())->deleteBlog();
$blogDeleteFailureHtml = (string)ob_get_clean();
$blogStillExists = $pdo->prepare('SELECT COUNT(*) FROM blogs WHERE id=?');
$blogStillExists->execute([$blogDeleteBlogId]);
check((int)$blogStillExists->fetchColumn() === 1
    && str_contains($blogDeleteFailureHtml, 'data-confirm-autoshow'),
    'Self-service blog deletion requires the current password and keeps the confirmation modal open on failure');
http_response_code(200);
$_POST = [
    '_csrf' => $blogDeleteCsrf,
    'blog_id' => (string)$blogDeleteBlogId,
    'current_password' => $blogDeletePassword,
    'delete_confirmation' => 'DELETE',
];
(new \Inklet\Controllers\AccountController())->deleteBlog();
$blogOwnerStillExists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id=?');
$blogOwnerStillExists->execute([$blogDeleteUserId]);
$deletedBlogRows = [];
foreach ([
    ['blogs', 'id', $blogDeleteBlogId],
    ['posts', 'id', $blogDeletePostId],
    ['media_assets', 'id', $blogDeleteMediaId],
] as [$table, $column, $id]) {
    $query = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . '=?');
    $query->execute([$id]);
    $deletedBlogRows[] = (int)$query->fetchColumn();
}
check((int)$blogOwnerStillExists->fetchColumn() === 1 && $deletedBlogRows === [0, 0, 0],
    'Account Settings blog deletion removes the blog, posts, and media while keeping the user account');

$accountDeletePassword = 'Full-account-delete-test-password';
$accountDeleteUser = $pdo->prepare(
    'INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)'
);
$accountDeleteUser->execute([
    'full-account-delete-test@example.org',
    password_hash($accountDeletePassword, PASSWORD_DEFAULT),
    'active',
    1,
    time(),
]);
$accountDeleteUserId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)')
    ->execute([$accountDeleteUserId, 'full_account_delete_test']);
$pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)')
    ->execute([$accountDeleteUserId, 'Full account delete blog', 'full-account-delete-blog', time()]);
$accountDeleteBlogId = (int)$pdo->lastInsertId();
$pdo->prepare(
    "INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(?,?,?,?,'published',?,?)"
)->execute([$accountDeleteBlogId, 'Full account delete post', 'full-account-delete-post', 'Post body', time(), time()]);
$accountDeletePostId = (int)$pdo->lastInsertId();
$accountDeleteMediaFilename = bin2hex(random_bytes(32)) . '.png';
$pdo->prepare(
    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)'
)->execute([$accountDeleteBlogId, $accountDeleteMediaFilename, 'image/png', 100, 10, 10, time()]);
$accountDeleteMediaId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,0)')
    ->execute([$accountDeletePostId, $accountDeleteMediaId]);
$accountDeleteBrandFilename = bin2hex(random_bytes(32)) . '.png';
$pdo->prepare(
    'INSERT INTO upload_metadata(blog_id,kind,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?,?)'
)->execute([$accountDeleteBlogId, 'logo', $accountDeleteBrandFilename, 'image/png', 100, 10, 10, time()]);
$rememberSelector = bin2hex(random_bytes(16));
$pdo->prepare(
    'INSERT INTO remember_tokens(user_id,selector,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)'
)->execute([$accountDeleteUserId, $rememberSelector, hash('sha256', random_bytes(32)), time() + 3600, time()]);
$_SESSION = ['user_id' => $accountDeleteUserId];
$_SERVER['REQUEST_METHOD'] = 'POST';
$accountDeleteCsrf = Security::csrf();
$_POST = [
    '_csrf' => $accountDeleteCsrf,
    'current_password' => 'incorrect password',
    'delete_confirmation' => 'DELETE ACCOUNT',
];
ob_start();
(new \Inklet\Controllers\AccountController())->deleteAccount();
$accountDeleteFailureHtml = (string)ob_get_clean();
$accountStillExists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id=?');
$accountStillExists->execute([$accountDeleteUserId]);
check((int)$accountStillExists->fetchColumn() === 1
    && str_contains($accountDeleteFailureHtml, 'data-confirm-autoshow'),
    'Whole-account deletion requires the password and confirmation phrase');
http_response_code(200);
$_POST = [
    '_csrf' => $accountDeleteCsrf,
    'current_password' => $accountDeletePassword,
    'delete_confirmation' => 'DELETE ACCOUNT',
];
(new \Inklet\Controllers\AccountController())->deleteAccount();
$deletedAccountRows = [];
foreach ([
    ['users', 'id', $accountDeleteUserId],
    ['user_profiles', 'user_id', $accountDeleteUserId],
    ['blogs', 'id', $accountDeleteBlogId],
    ['posts', 'id', $accountDeletePostId],
    ['media_assets', 'id', $accountDeleteMediaId],
    ['upload_metadata', 'blog_id', $accountDeleteBlogId],
    ['remember_tokens', 'user_id', $accountDeleteUserId],
] as [$table, $column, $id]) {
    $query = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . '=?');
    $query->execute([$id]);
    $deletedAccountRows[] = (int)$query->fetchColumn();
}
$lastAdminQuery = $pdo->prepare('SELECT id,is_admin,status FROM users WHERE id=1');
$lastAdminQuery->execute();
$lastAdmin = $lastAdminQuery->fetch();
check($deletedAccountRows === array_fill(0, 7, 0)
    && !isset($_SESSION['user_id'])
    && \Inklet\Services\ActiveAdministratorGuard::wouldRemoveLast($pdo, $lastAdmin, 'deleted', 0),
    'Account Settings removes the full account and content, signs out, and protects the last administrator');

$originalLastAdminPasswordHash = $pdo->query('SELECT password_hash FROM users WHERE id=1')->fetchColumn();
$lastAdminPassword = 'Last-admin-test-password';
$pdo->prepare('UPDATE users SET password_hash=? WHERE id=1')
    ->execute([password_hash($lastAdminPassword, PASSWORD_DEFAULT)]);
$_SESSION = ['user_id' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    '_csrf' => Security::csrf(),
    'current_password' => $lastAdminPassword,
    'delete_confirmation' => 'DELETE ACCOUNT',
];
ob_start();
(new \Inklet\Controllers\AccountController())->deleteAccount();
$lastAdminDeleteHtml = (string)ob_get_clean();
$lastAdminStillExists = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE id=1')->fetchColumn();
check(http_response_code() === 409
    && $lastAdminStillExists === 1
    && str_contains($lastAdminDeleteHtml, 'The last active administrator cannot delete this account'),
    'Account Settings refuses to delete the only active administrator');
$pdo->prepare('UPDATE users SET password_hash=? WHERE id=1')->execute([$originalLastAdminPasswordHash]);
http_response_code(200);

$_SESSION = ['user_id' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_FILES = [];
$_POST = [
    '_csrf' => Security::csrf(),
    'editor_token' => str_repeat('e', 64),
    'editor_media_ids' => '',
    'editor_media_data' => '[]',
    'title' => "Draft \u{2013} title",
    'body_markdown' => "Draft \u{2013} body",
    'excerpt' => "Draft \u{2013} excerpt",
    'tags' => '',
    'action' => 'draft',
];
(new DashboardController())->edit();
$dashPostId = (int)$pdo->query("SELECT id FROM posts WHERE slug='draft-title'")->fetchColumn();
$normalizedDraft = $pdo->prepare('SELECT title,excerpt,body_markdown FROM posts WHERE id=?');
$normalizedDraft->execute([$dashPostId]);
$normalizedDraftFields = $normalizedDraft->fetch(PDO::FETCH_ASSOC);
$_POST = [
    '_csrf' => Security::csrf(),
    'editor_token' => str_repeat('e', 64),
    'editor_media_ids' => '',
    'editor_media_data' => '[]',
    'title' => "Published \u{2013} title",
    'body_markdown' => "Published \u{2013} body",
    'excerpt' => "Published \u{2013} excerpt",
    'tags' => '',
    'action' => 'published',
];
(new DashboardController())->edit((string)$dashPostId);
$normalizedPublished = $pdo->prepare('SELECT title,excerpt,body_markdown,status FROM posts WHERE id=?');
$normalizedPublished->execute([$dashPostId]);
check($normalizedDraftFields === [
    'title' => 'Draft - title',
    'excerpt' => 'Draft - excerpt',
    'body_markdown' => 'Draft - body',
]
    && $normalizedPublished->fetch(PDO::FETCH_ASSOC) === [
        'title' => 'Published - title',
        'excerpt' => 'Published - excerpt',
        'body_markdown' => 'Published - body',
        'status' => 'published',
    ],
    'Saving and publishing posts converts en dashes to regular hyphens');
$pdo->prepare('DELETE FROM posts WHERE id=?')->execute([$dashPostId]);

session_write_close();
$_SESSION = [];
$_POST = [];
$_COOKIE = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
if ($previousRemoteAddress === null) {
    unset($_SERVER['REMOTE_ADDR']);
} else {
    $_SERVER['REMOTE_ADDR'] = $previousRemoteAddress;
}

echo "All Inklet tests passed." . PHP_EOL;
ob_end_flush();
