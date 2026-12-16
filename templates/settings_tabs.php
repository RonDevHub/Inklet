<?php
declare(strict_types=1);
$activeSettingsPage = match ($name) {
    'account' => 'account',
    'blogs' => 'blogs',
    'blog_settings' => 'design',
    'mastodon_settings' => 'mastodon',
    'security' => 'security',
    default => '',
};
$settingsTabs = [
    'account' => ['label' => 'Account Settings', 'href' => '/settings'],
    'blogs' => ['label' => 'My Blogs', 'href' => '/settings/blogs'],
    'design' => ['label' => 'Blog', 'href' => '/settings/blog'],
    'mastodon' => ['label' => 'Mastodon', 'href' => '/settings/mastodon'],
    'security' => ['label' => 'Security', 'href' => '/settings/security'],
];
if ($name === 'account' && empty($blog)) {
    unset($settingsTabs['design']);
}
?>
<nav class="admin-tabs settings-tabs" aria-label="Settings sections">
    <?php foreach ($settingsTabs as $key => $tab): ?>
        <a href="<?= \Inklet\Core\Security::e($tab['href']) ?>"<?= $activeSettingsPage === $key ? ' aria-current="page"' : '' ?>><?= \Inklet\Core\Security::e($tab['label']) ?></a>
    <?php endforeach; ?>
</nav>
