<?php
declare(strict_types=1);
$isAdmin = !empty($isAdmin);
?>
<h1><?= $isAdmin ? 'Community conversation' : 'Messages' ?></h1>
<?php if (!empty($_GET['sent'])): ?><p data-toast="success">Your message was sent.</p><?php endif; ?>
<?php if ($thread === null): ?>
    <p class="settings-intro">Private updates about verification and your published posts appear here.</p>
    <?php if ($threads === []): ?>
        <section class="post-list__empty"><strong>No messages yet</strong><p>There are no open conversations for your blogs.</p></section>
    <?php else: ?>
        <div class="community-thread-list">
            <?php foreach ($threads as $listedThread): ?>
                <a class="community-thread-card<?= !empty($listedThread['user_unread']) ? ' community-thread-card--unread' : '' ?>"
                   href="/messages/<?= (int)$listedThread['id'] ?>">
                    <span class="community-thread-card__top">
                        <strong><?= \Inklet\Core\Security::e($listedThread['subject']) ?></strong>
                        <?php if (!empty($listedThread['user_unread'])): ?><span class="community-unread">New</span><?php endif; ?>
                    </span>
                    <small><?= \Inklet\Core\Security::e(ucwords(str_replace('_', ' ', (string)$listedThread['kind']))) ?>
                        <?php if (!empty($listedThread['blog_title'])): ?> · <?= \Inklet\Core\Security::e($listedThread['blog_title']) ?><?php endif; ?>
                        · <?= date('d.m.Y H:i', (int)$listedThread['updated_at']) ?></small>
                    <span class="community-thread-card__preview"><?= \Inklet\Core\Security::e(mb_substr((string)$listedThread['last_message'], 0, 180)) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <p><a href="<?= $isAdmin ? '/admin/community' : '/messages' ?>">← Back to <?= $isAdmin ? 'community inbox' : 'messages' ?></a></p>
    <section class="community-conversation">
        <header class="community-conversation__heading">
            <div>
                <p class="community-eyebrow"><?= \Inklet\Core\Security::e(ucwords(str_replace('_', ' ', (string)$thread['kind']))) ?></p>
                <h2><?= \Inklet\Core\Security::e($thread['subject']) ?></h2>
                <p>
                    <?= \Inklet\Core\Security::e($thread['blog_title'] ?? 'Blog unavailable') ?>
                    <?php if ($isAdmin): ?> · <?= \Inklet\Core\Security::e($thread['username'] ?? $thread['email'] ?? 'Account unavailable') ?><?php endif; ?>
                </p>
            </div>
            <span class="community-status"><?= \Inklet\Core\Security::e(ucfirst((string)$thread['status'])) ?></span>
        </header>
        <div class="community-message-list">
            <?php foreach ($messages as $message): ?>
                <article class="community-message<?= (int)$message['from_admin'] === 1 ? ' community-message--admin' : ' community-message--user' ?>">
                    <header>
                        <strong><?= (int)$message['from_admin'] === 1 ? 'Inklet administration' : \Inklet\Core\Security::e($message['username'] ?? 'Blog owner') ?></strong>
                        <time datetime="<?= gmdate(DATE_ATOM, (int)$message['created_at']) ?>"><?= date('d.m.Y H:i', (int)$message['created_at']) ?></time>
                    </header>
                    <div class="community-message__body"><?= $message['body_html'] ?></div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($thread['status'] === 'open'): ?>
            <form method="post" action="<?= $isAdmin ? '/admin/community/thread/' . (int)$thread['id'] . '/reply' : '/messages/' . (int)$thread['id'] . '/reply' ?>" class="community-reply">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <label for="community-reply-body">Reply</label>
                <textarea id="community-reply-body" name="body" minlength="1" maxlength="4000" required></textarea>
                <small>Markdown is supported. Maximum 4,000 characters.</small>
                <button type="submit">Send message</button>
            </form>
        <?php else: ?>
            <p class="muted">This conversation is closed.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
