<?php
declare(strict_types=1);
$isBlogSettings = in_array($name, ['blog_settings', 'mastodon_settings', 'bluesky_settings'], true);
$activeSettingsPage = match ($name) {
    'account' => 'account',
    'blogs' => 'blogs',
    'blog_settings' => 'design',
    'mastodon_settings' => 'mastodon',
    'bluesky_settings' => 'bluesky',
    'security' => 'security',
    default => '',
};
$blogId = filter_var(
    isset($blog['id']) ? $blog['id'] : null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$blogQuery = $blogId !== false && $blogId !== null ? '?blog_id=' . (int)$blogId : '';
$settingsTabs = $isBlogSettings
    ? [
        'design' => ['label' => 'Blog & Design', 'href' => '/settings/blog' . $blogQuery],
        'mastodon' => ['label' => 'Mastodon', 'href' => '/settings/mastodon' . $blogQuery],
        'bluesky' => ['label' => 'Bluesky', 'href' => '/settings/bluesky' . $blogQuery],
    ]
    : [
        'account' => ['label' => 'Account Settings', 'href' => '/settings'],
        'blogs' => ['label' => 'My Blogs', 'href' => '/settings/blogs'],
        'security' => ['label' => 'Login security', 'href' => '/settings/security'],
    ];
$settingsGroupLabel = $isBlogSettings ? 'Blog Settings' : 'Account';
$settingsGroupDescription = $isBlogSettings
    ? 'These options apply only to ' . (string)($blog['title'] ?? 'your selected blog') . '.'
    : 'Manage your profile, blogs, and sign-in protection.';
?>
<section class="settings-navigation<?= $isBlogSettings ? ' settings-navigation--blog' : ' settings-navigation--account' ?>">
    <div class="settings-navigation__intro">
        <strong><?= \Inklet\Core\Security::e($settingsGroupLabel) ?></strong>
        <p><?= \Inklet\Core\Security::e($settingsGroupDescription) ?></p>
    </div>
    <nav class="admin-tabs settings-tabs" aria-label="<?= $isBlogSettings ? 'Blog settings sections' : 'Account settings sections' ?>">
        <?php foreach ($settingsTabs as $key => $tab): ?>
            <a href="<?= \Inklet\Core\Security::e($tab['href']) ?>"<?= $activeSettingsPage === $key ? ' aria-current="page"' : '' ?>><?= \Inklet\Core\Security::e($tab['label']) ?></a>
        <?php endforeach; ?>
    </nav>
</section>
