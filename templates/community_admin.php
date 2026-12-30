<?php
declare(strict_types=1);
$communityErrors = [
    'invalid_message' => 'Enter a message of no more than 4,000 characters.',
    'invalid_decision' => 'The verification decision or reply is invalid.',
    'invalid_report_action' => 'The report action is invalid.',
    'author_unavailable' => 'The author can no longer receive a private message.',
    'invalid_expiry' => 'The announcement expiry must be a future date and time.',
    'invalid_announcement' => 'Check the title, announcement text, and display mode.',
    'invalid_limit' => 'Verified account limits must be between 1 and 20, or left blank.',
    'invalid_reaction_policy' => 'Choose a valid reaction policy.',
    'invalid_custom_css_policy' => 'Choose a valid custom CSS access policy.',
    'invalid_signature_limit' => 'The verified blog signature limit must be between 2,001 and 100,000 characters, or left blank.',
    'verification_disabled' => 'Turn on verification requests before approving blogs.',
    'invalid_revocation_note' => 'The revocation message must be no more than 3,000 characters.',
    'blog_not_found' => 'The blog could not be found.',
    'post_unavailable' => 'The reported post is no longer available to restrict.',
    'blog_unavailable' => 'The reported blog is no longer available to restrict.',
    'restriction_not_found' => 'There is no active reach restriction to remove for this report.',
    'announcement_not_found' => 'The announcement could not be found.',
];
?>
<h1>Community</h1>
<p class="settings-intro">Review verification requests and post reports, manage private conversations, and publish announcements.</p>
<?php if (!empty($_GET['saved'])): ?><p data-toast="success">Community changes saved.</p><?php endif; ?>
<?php if (!empty($_GET['error']) && isset($communityErrors[$error])): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($communityErrors[$error]) ?></p><?php endif; ?>
<nav class="community-nav" aria-label="Community sections">
    <a href="#inbox">Inbox <span><?= (int)$counts['threads'] ?></span></a>
    <a href="#verification">Verifications <span><?= (int)$counts['verification'] ?></span></a>
    <a href="#reports">Reports <span><?= (int)$counts['reports'] ?></span></a>
    <a href="#announcements">Announcements</a>
    <a href="#benefits">Verified blog benefits</a>
</nav>

<section class="community-admin-section" id="inbox">
    <div class="community-section-heading">
        <div><p class="community-eyebrow">Private correspondence</p><h2>Inbox</h2></div>
        <span class="community-status"><?= (int)$counts['threads'] ?> unread</span>
    </div>
    <?php if ($threads === []): ?>
        <p class="muted">No open conversations.</p>
    <?php else: ?>
        <div class="community-thread-list">
            <?php foreach ($threads as $thread): ?>
                <a class="community-thread-card<?= !empty($thread['admin_unread']) ? ' community-thread-card--unread' : '' ?>"
                   href="/admin/community/thread/<?= (int)$thread['id'] ?>">
                    <span class="community-thread-card__top">
                        <strong><?= \Inklet\Core\Security::e($thread['subject']) ?></strong>
                        <?php if (!empty($thread['admin_unread'])): ?><span class="community-unread">Unread</span><?php endif; ?>
                    </span>
                    <small><?= \Inklet\Core\Security::e($thread['username'] ?? $thread['email']) ?>
                        <?php if (!empty($thread['blog_title'])): ?> · <?= \Inklet\Core\Security::e($thread['blog_title']) ?><?php endif; ?>
                        · <?= date('d.m.Y H:i', (int)$thread['updated_at']) ?></small>
                    <span class="community-thread-card__preview"><?= \Inklet\Core\Security::e(mb_substr((string)$thread['last_message'], 0, 180)) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="community-admin-section" id="verification">
    <div class="community-section-heading">
        <div><p class="community-eyebrow">Trust &amp; identity</p><h2>Verification requests</h2></div>
        <span class="community-status"><?= count($verificationRequests) ?> waiting</span>
    </div>
    <?php if ($verificationRequests === []): ?>
        <p class="muted">There are no requests waiting for review.</p>
    <?php else: ?>
        <?php foreach ($verificationRequests as $request): ?>
            <details class="community-case">
                <summary>
                    <span><strong><?= \Inklet\Core\Security::e($request['blog_title']) ?></strong>
                        <small><?= \Inklet\Core\Security::e($request['username'] ?? $request['email']) ?> · <?= \Inklet\Core\Security::e($request['email']) ?></small></span>
                    <span class="community-status"><?= \Inklet\Core\Security::e(ucfirst($request['status'])) ?></span>
                </summary>
                <p data-user-content><?= nl2br(\Inklet\Core\Security::e($request['reason'])) ?></p>
                <p><a href="/admin/community/thread/<?= (int)$request['thread_id'] ?>">Open private conversation</a></p>
                <form method="post" action="/admin/community/verification/<?= (int)$request['id'] ?>" class="community-case__form">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <label for="verification-decision-<?= (int)$request['id'] ?>">Decision</label>
                    <select id="verification-decision-<?= (int)$request['id'] ?>" name="decision">
                        <option value="needs_info">Ask for more information</option>
                        <option value="approved">Approve and verify blog</option>
                        <option value="rejected">Decline request</option>
                    </select>
                    <label for="verification-note-<?= (int)$request['id'] ?>">Message to the blog owner (optional except when requesting more information)</label>
                    <textarea id="verification-note-<?= (int)$request['id'] ?>" name="note" maxlength="3000"></textarea>
                    <button type="submit">Save decision</button>
                </form>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($verifiedBlogs !== []): ?>
        <h3>Verified blogs</h3>
        <ul class="community-verified-list">
            <?php foreach ($verifiedBlogs as $verifiedBlog): ?>
                <li><span><strong><?= \Inklet\Core\Security::e($verifiedBlog['title']) ?></strong>
                    <small><?= \Inklet\Core\Security::e($verifiedBlog['username'] ?? $verifiedBlog['email']) ?> · <?= date('d.m.Y', (int)$verifiedBlog['verified_at']) ?></small></span>
                    <span class="community-verified-list__actions">
                        <a href="<?= \Inklet\Core\Security::e(blog_path((string)$verifiedBlog['slug'])) ?>" target="_blank" rel="noopener noreferrer">View blog</a>
                        <form method="post" action="/admin/community/blog/<?= (int)$verifiedBlog['id'] ?>/revoke-verification"
                              onsubmit="return confirm('Revoke verification for this blog?')">
                            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                            <input type="text" name="note" maxlength="3000" aria-label="Optional message for the blog owner"
                                   placeholder="Optional message">
                            <button type="submit" class="button button--secondary">Revoke verification</button>
                        </form>
                    </span></li>
            <?php endforeach; ?>
        </ul>
    <?php elseif (($settings['community_verification_enabled'] ?? '0') !== '1'): ?>
        <p class="muted">Verification is disabled. Existing approvals are temporarily hidden and their benefits are inactive; they return if verification is enabled again.</p>
    <?php endif; ?>
</section>

<section class="community-admin-section" id="reports">
    <div class="community-section-heading">
        <div><p class="community-eyebrow">Reader safety</p><h2>Post reports</h2></div>
        <span class="community-status"><?= count($reports) ?> open / restricted</span>
    </div>
    <?php if ($reports === []): ?>
        <p class="muted">There are no reports waiting for review.</p>
    <?php else: ?>
        <?php foreach ($reports as $report): ?>
            <details class="community-case">
                <summary>
                    <span><strong><?= \Inklet\Core\Security::e($report['post_title']) ?></strong>
                        <small><?= \Inklet\Core\Security::e($report['blog_title'] ?? 'Blog unavailable') ?> · <?= date('d.m.Y H:i', (int)$report['created_at']) ?></small></span>
                    <span class="community-status"><?= \Inklet\Core\Security::e(ucfirst($report['status'])) ?></span>
                </summary>
                <p><strong>Reason:</strong> <?= \Inklet\Core\Security::e(ucfirst((string)$report['reason'])) ?></p>
                <p data-user-content><?= nl2br(\Inklet\Core\Security::e($report['details'])) ?></p>
                <p><a href="<?= \Inklet\Core\Security::e((string)$report['post_url']) ?>" target="_blank" rel="noopener noreferrer">Open reported post</a></p>
                <form method="post" action="/admin/community/report/<?= (int)$report['id'] ?>" class="community-case__inline-form">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <label for="report-status-<?= (int)$report['id'] ?>">Review status</label>
                    <select id="report-status-<?= (int)$report['id'] ?>" name="action">
                        <option value="reviewing">Under review</option>
                        <option value="resolved">Resolved</option>
                        <option value="dismissed">Dismiss as not actionable</option>
                    </select>
                    <button type="submit">Update report</button>
                </form>
                <?php if (!empty($report['reach_target_type'])): ?>
                    <div class="community-reach-state">
                        <span>Public reach is restricted for this <?= $report['reach_target_type'] === 'blog' ? 'blog' : 'post' ?>.
                            <?php if ((int)$report['active_target_restrictions'] > 1): ?>
                                <?= (int)$report['active_target_restrictions'] ?> active restrictions cover this content; each must be lifted before it becomes public again.
                            <?php endif; ?>
                        </span>
                        <form method="post" action="/admin/community/report/<?= (int)$report['id'] ?>">
                            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                            <input type="hidden" name="action" value="restore_reach">
                            <button type="submit" class="button button--secondary">Restore public reach</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="community-reach-actions">
                        <?php if (!empty($report['post_id'])): ?>
                            <form method="post" action="/admin/community/report/<?= (int)$report['id'] ?>"
                                  onsubmit="return confirm('Temporarily hide this post from public pages and feeds?')">
                                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                                <input type="hidden" name="action" value="restrict_post">
                                <button type="submit" class="button button--secondary">
                                    Restrict this post
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php if (!empty($report['blog_id'])): ?>
                            <form method="post" action="/admin/community/report/<?= (int)$report['id'] ?>"
                                  onsubmit="return confirm('Temporarily hide this entire blog from public pages and feeds?')">
                                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                                <input type="hidden" name="action" value="restrict_blog">
                                <button type="submit" class="button button--secondary">
                                    Restrict this blog
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <small class="community-reach-hint">The author can still edit the content. Visitors see a themed 404 page until the restriction is lifted.</small>
                <?php endif; ?>
                <?php if (!empty($report['owner_user_id'])): ?>
                    <form method="post" action="/admin/community/report/<?= (int)$report['id'] ?>" class="community-case__form">
                        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                        <input type="hidden" name="action" value="contact_author">
                        <label for="report-contact-<?= (int)$report['id'] ?>">Private message to the blog owner</label>
                        <textarea id="report-contact-<?= (int)$report['id'] ?>" name="body" minlength="1" maxlength="4000" required></textarea>
                        <button type="submit">Send private message</button>
                    </form>
                    <?php if (!empty($report['contact_thread_id'])): ?><p><a href="/admin/community/thread/<?= (int)$report['contact_thread_id'] ?>">Open author conversation</a></p><?php endif; ?>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="community-admin-section" id="announcements">
    <div class="community-section-heading">
        <div><p class="community-eyebrow">Keep users informed</p><h2>Announcements</h2></div>
    </div>
    <form method="post" action="/admin/community/announcement" class="community-form">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="announcement-title">Title</label>
        <input id="announcement-title" name="title" maxlength="180" required>
        <label for="announcement-body">Message</label>
        <textarea id="announcement-body" name="body" maxlength="6000" required></textarea>
        <small>Sanitized Markdown is supported. Announcements appear on signed-in users' dashboards.</small>
        <label for="announcement-display">Display</label>
        <select id="announcement-display" name="display_mode">
            <option value="persistent">Keep visible on the dashboard</option>
            <option value="once">Show once in this browser</option>
        </select>
        <label for="announcement-expires">Optional expiry</label>
        <input id="announcement-expires" name="expires_at" type="datetime-local">
        <button type="submit">Publish announcement</button>
    </form>
    <?php if ($announcements !== []): ?>
        <h3>Recent announcements</h3>
        <div class="community-announcement-list">
            <?php foreach ($announcements as $announcement): ?>
                <article class="community-announcement">
                    <div><strong><?= \Inklet\Core\Security::e($announcement['title']) ?></strong>
                        <small><?= $announcement['display_mode'] === 'once' ? 'Once per browser' : 'Persistent' ?> · <?= \Inklet\Core\Security::e(ucfirst($announcement['status'])) ?></small></div>
                    <div class="community-announcement__actions">
                        <details class="community-announcement__editor">
                            <summary>Edit</summary>
                            <form method="post" action="/admin/community/announcement/<?= (int)$announcement['id'] ?>/edit">
                                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                                <label for="announcement-title-<?= (int)$announcement['id'] ?>">Title</label>
                                <input id="announcement-title-<?= (int)$announcement['id'] ?>" name="title" maxlength="180" required
                                       value="<?= \Inklet\Core\Security::e($announcement['title']) ?>">
                                <label for="announcement-body-<?= (int)$announcement['id'] ?>">Message</label>
                                <textarea id="announcement-body-<?= (int)$announcement['id'] ?>" name="body" maxlength="6000" required><?= \Inklet\Core\Security::e($announcement['body_markdown']) ?></textarea>
                                <label for="announcement-display-<?= (int)$announcement['id'] ?>">Display</label>
                                <select id="announcement-display-<?= (int)$announcement['id'] ?>" name="display_mode">
                                    <option value="persistent" <?= $announcement['display_mode'] === 'persistent' ? 'selected' : '' ?>>Keep visible on the dashboard</option>
                                    <option value="once" <?= $announcement['display_mode'] === 'once' ? 'selected' : '' ?>>Show once in this browser</option>
                                </select>
                                <label for="announcement-expires-<?= (int)$announcement['id'] ?>">Optional expiry</label>
                                <input id="announcement-expires-<?= (int)$announcement['id'] ?>" name="expires_at" type="datetime-local"
                                       value="<?= $announcement['expires_at'] === null ? '' : date('Y-m-d\TH:i', (int)$announcement['expires_at']) ?>">
                                <button type="submit">Save announcement</button>
                            </form>
                        </details>
                        <?php if ($announcement['status'] === 'published'): ?>
                            <form method="post" action="/admin/community/announcement/<?= (int)$announcement['id'] ?>/archive">
                                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                                <button type="submit" class="button button--secondary">Archive</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="/admin/community/announcement/<?= (int)$announcement['id'] ?>/delete"
                              onsubmit="return confirm('Delete this announcement permanently?')">
                            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                            <button type="submit" class="button button--secondary">Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="community-admin-section" id="benefits">
    <div class="community-section-heading">
        <div><p class="community-eyebrow">Optional access policy</p><h2>Verified blog benefits</h2></div>
    </div>
    <p>Leave a benefit blank or unrestricted to keep the current policy. Verified-only benefits pause automatically when verification is disabled or revoked.</p>
    <form method="post" action="/admin/community/settings" class="community-form">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="verified-mastodon-limit">Maximum Mastodon accounts per verified blog</label>
        <input id="verified-mastodon-limit" name="verified_mastodon_account_limit" type="number" min="1" max="20"
               value="<?= \Inklet\Core\Security::e($settings['verified_mastodon_account_limit'] ?? '') ?>" placeholder="Use current limit">
        <label for="verified-bluesky-limit">Maximum Bluesky accounts per verified blog</label>
        <input id="verified-bluesky-limit" name="verified_bluesky_account_limit" type="number" min="1" max="20"
               value="<?= \Inklet\Core\Security::e($settings['verified_bluesky_account_limit'] ?? '') ?>" placeholder="Use current limit">
        <label for="verified-signature-limit">Maximum blog signature length for verified blogs</label>
        <input id="verified-signature-limit" name="verified_blog_signature_max_length" type="number" min="2001" max="100000"
               value="<?= \Inklet\Core\Security::e($settings['verified_blog_signature_max_length'] ?? '') ?>" placeholder="Use current limit">
        <small>Verified blogs receive this limit only when it is higher than the standard signature limit.</small>
        <label for="verified-custom-css-mode">Custom CSS access</label>
        <select id="verified-custom-css-mode" name="verified_custom_css_mode">
            <option value="all" <?= ($settings['verified_custom_css_mode'] ?? 'all') === 'all' ? 'selected' : '' ?>>Allow every blog (current behavior)</option>
            <option value="verified_only" <?= ($settings['verified_custom_css_mode'] ?? 'all') === 'verified_only' ? 'selected' : '' ?>>Verified blogs only</option>
            <option value="disabled" <?= ($settings['verified_custom_css_mode'] ?? 'all') === 'disabled' ? 'selected' : '' ?>>Disable custom CSS for all blogs</option>
        </select>
        <label for="verified-reactions-mode">Reaction access</label>
        <select id="verified-reactions-mode" name="verified_reactions_mode">
            <option value="all" <?= ($settings['verified_reactions_mode'] ?? 'all') === 'all' ? 'selected' : '' ?>>Keep existing per-blog controls for everyone</option>
            <option value="verified_only" <?= ($settings['verified_reactions_mode'] ?? 'all') === 'verified_only' ? 'selected' : '' ?>>Only verified blogs may enable reactions</option>
        </select>
        <label class="toggle-option">
            <input class="toggle-switch" type="checkbox" name="community_verification_enabled" value="1"
                <?= ($settings['community_verification_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
            <span>Accept blog verification requests</span>
        </label>
        <small>Turning this off temporarily hides all verification badges and disables verified benefits. Existing approvals are preserved and restored when verification is enabled again.</small>
        <label class="toggle-option">
            <input class="toggle-switch" type="checkbox" name="community_reports_enabled" value="1"
                <?= ($settings['community_reports_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
            <span>Allow readers to report posts</span>
        </label>
        <button type="submit">Save community settings</button>
    </form>
</section>
