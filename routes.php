<?php
declare(strict_types=1);
use Inklet\Controllers\AuthController;
use Inklet\Controllers\BlogController;
use Inklet\Controllers\DashboardController;
use Inklet\Controllers\AdminController;
use Inklet\Controllers\AccountController;
use Inklet\Controllers\HelpController;
use Inklet\Controllers\SecurityController;
use Inklet\Controllers\BlogSettingsController;
use Inklet\Controllers\MediaController;
use Inklet\Controllers\MastodonAccountsController;
use Inklet\Controllers\BlueskyAccountsController;
use Inklet\Controllers\PostTransferController;
use Inklet\Controllers\MaintenanceController;
use Inklet\Controllers\UnderAttackController;
use Inklet\Controllers\LegalController;
use Inklet\Controllers\EmailChangeController;
use Inklet\Controllers\BlogManagementController;
use Inklet\Controllers\ReactionController;
use Inklet\Controllers\CommunityController;
use Inklet\Controllers\CommunityAdminController;
use Inklet\Controllers\BlogVerificationController;
use Inklet\Controllers\PostReportController;
use Inklet\Controllers\PasskeyController;
return [
 ['GET','~^/under-attack$~',[UnderAttackController::class,'challenge']],
 ['POST','~^/under-attack/verify$~',[UnderAttackController::class,'verify']],
 ['GET','~^/$~',[BlogController::class,'home']],
 ['GET','~^/manifest\.webmanifest$~',[BlogController::class,'manifest']],
 ['GET','~^/robots\.txt$~',[BlogController::class,'robots']],
 ['GET','~^/sitemap\.xml$~',[BlogController::class,'sitemap']],
 ['GET','~^/feed\.xml$~',[BlogController::class,'rss']],
 ['GET','~^/atom\.xml$~',[BlogController::class,'atom']],
 ['GET','~^/draft-preview/([a-f0-9]{64})$~',[BlogController::class,'draftPreview']],
 ['GET','~^/blog/([a-z0-9-]+)/feed\.xml$~',[BlogController::class,'blogRss']],
 ['GET','~^/dokumentation$~',[HelpController::class,'writingGuide']],
 ['GET','~^/legal/(privacy|imprint|blogging-rules)$~',[LegalController::class,'show']],
 ['GET','~^/cron/([a-f0-9]{64})$~',[MaintenanceController::class,'run']],
 ['GET','~^/search$~',[BlogController::class,'search']],
 ['GET','~^/tag/([a-z0-9-]+)$~',[BlogController::class,'tag']],
 ['GET','~^/p/([a-z0-9-]+)$~',[BlogController::class,'post']],
 ['POST','~^/blog/([a-z0-9-]+)/unlock$~',[BlogController::class,'unlock']],
 ['GET','~^/blog/([a-z0-9-]+)/([a-z0-9-]+)$~',[BlogController::class,'blogPost']],
 ['GET','~^/posts/([0-9]+)/reactions$~',[ReactionController::class,'counts']],
 ['POST','~^/posts/([0-9]+)/reactions$~',[ReactionController::class,'update']],
 ['POST','~^/posts/([0-9]+)/report$~',[PostReportController::class,'submit']],
 ['GET','~^/messages/unread-count$~',[CommunityController::class,'unreadCount']],
 ['GET','~^/messages$~',[CommunityController::class,'index']],
 ['GET','~^/messages/([0-9]+)$~',[CommunityController::class,'show']],
 ['POST','~^/messages/([0-9]+)/reply$~',[CommunityController::class,'reply']],
 ['GET','~^/admin/community$~',[CommunityAdminController::class,'index']],
 ['POST','~^/admin/community/settings$~',[CommunityAdminController::class,'saveSettings']],
 ['POST','~^/admin/community/announcement$~',[CommunityAdminController::class,'createAnnouncement']],
 ['POST','~^/admin/community/announcement/([0-9]+)/archive$~',[CommunityAdminController::class,'archiveAnnouncement']],
 ['POST','~^/admin/community/announcement/([0-9]+)/edit$~',[CommunityAdminController::class,'updateAnnouncement']],
 ['POST','~^/admin/community/announcement/([0-9]+)/delete$~',[CommunityAdminController::class,'deleteAnnouncement']],
 ['POST','~^/admin/community/verification/([0-9]+)$~',[CommunityAdminController::class,'verificationDecision']],
 ['POST','~^/admin/community/blog/([0-9]+)/revoke-verification$~',[CommunityAdminController::class,'revokeVerification']],
 ['POST','~^/admin/community/report/([0-9]+)$~',[CommunityAdminController::class,'reportAction']],
 ['GET','~^/admin/community/thread/([0-9]+)$~',[CommunityAdminController::class,'showThread']],
 ['POST','~^/admin/community/thread/([0-9]+)/reply$~',[CommunityAdminController::class,'reply']],
 ['POST','~^/settings/blog/verify$~',[BlogVerificationController::class,'request']],
 ['GET','~^/blog/([a-z0-9-]+)$~',[BlogController::class,'blog']],
 ['GET','~^/login$~',[AuthController::class,'login']],['POST','~^/login$~',[AuthController::class,'login']],
 ['POST','~^/passkeys/login/options$~',[PasskeyController::class,'loginOptions']],
 ['POST','~^/passkeys/login$~',[PasskeyController::class,'login']],
 ['GET','~^/register$~',[AuthController::class,'register']],['POST','~^/register$~',[AuthController::class,'register']],
 ['GET','~^/confirm$~',[AuthController::class,'confirmEmail']],['POST','~^/confirm$~',[AuthController::class,'confirmEmail']],
 ['GET','~^/confirm-email-change$~',[EmailChangeController::class,'confirm']],['POST','~^/confirm-email-change$~',[EmailChangeController::class,'confirm']],
 ['GET','~^/resend-confirmation$~',[AuthController::class,'resendConfirmation']],['POST','~^/resend-confirmation$~',[AuthController::class,'resendConfirmation']],
 ['GET','~^/forgot-password$~',[AuthController::class,'forgotPassword']],['POST','~^/forgot-password$~',[AuthController::class,'forgotPassword']],
 ['GET','~^/reset-password$~',[AuthController::class,'resetPassword']],['POST','~^/reset-password$~',[AuthController::class,'resetPassword']],
 ['GET','~^/login/2fa$~',[AuthController::class,'loginTwoFactor']],['POST','~^/login/2fa$~',[AuthController::class,'loginTwoFactor']],
 ['POST','~^/logout$~',[AuthController::class,'logout']],
 ['GET','~^/dashboard$~',[DashboardController::class,'index']],
 ['POST','~^/dashboard/social/check$~',[DashboardController::class,'checkSocialPosts']],
 ['POST','~^/dashboard/social/check$~',[DashboardController::class,'checkSocialPosts']],
 ['GET','~^/dashboard/transfer$~',[PostTransferController::class,'index']],
 ['GET','~^/dashboard/export$~',[PostTransferController::class,'export']],
 ['POST','~^/dashboard/import$~',[PostTransferController::class,'import']],
 ['GET','~^/settings$~',[AccountController::class,'settings']],['POST','~^/settings$~',[AccountController::class,'settings']],
 ['GET','~^/settings/blogs$~',[BlogManagementController::class,'index']],
 ['POST','~^/settings/blogs/create$~',[BlogManagementController::class,'create']],
 ['POST','~^/settings/blogs/select$~',[BlogManagementController::class,'select']],
 ['POST','~^/settings/blogs/delete/([0-9]+)$~',[BlogManagementController::class,'delete']],
 ['POST','~^/settings/delete-blog$~',[AccountController::class,'deleteBlog']],
 ['POST','~^/settings/delete-account$~',[AccountController::class,'deleteAccount']],
 ['GET','~^/settings/security$~',[SecurityController::class,'settings']],['POST','~^/settings/security$~',[SecurityController::class,'settings']],
 ['POST','~^/settings/security/passkeys/options$~',[PasskeyController::class,'registrationOptions']],
 ['POST','~^/settings/security/passkeys$~',[PasskeyController::class,'register']],
 ['POST','~^/settings/security/passkeys/([0-9]+)/delete$~',[PasskeyController::class,'delete']],
 ['GET','~^/settings/blog$~',[BlogSettingsController::class,'settings']],['POST','~^/settings/blog$~',[BlogSettingsController::class,'settings']],
 ['GET','~^/media/([a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg))$~',[MediaController::class,'show']],
 ['GET','~^/settings/mastodon$~',[MastodonAccountsController::class,'settings']],['POST','~^/settings/mastodon$~',[MastodonAccountsController::class,'settings']],
 ['POST','~^/settings/mastodon/oauth/start$~',[MastodonAccountsController::class,'oauthStart']],
 ['GET','~^/settings/mastodon/oauth/callback$~',[MastodonAccountsController::class,'oauthCallback']],
 ['POST','~^/settings/mastodon/account/([0-9]+)$~',[MastodonAccountsController::class,'account']],
 ['POST','~^/settings/mastodon/test/([0-9]+)$~',[MastodonAccountsController::class,'test']],
 ['POST','~^/mastodon/publish/([0-9]+)/([0-9]+)$~',[MastodonAccountsController::class,'publish']],
 ['POST','~^/mastodon/publish/([0-9]+)$~',[MastodonAccountsController::class,'publish']],
 ['GET','~^/settings/bluesky$~',[BlueskyAccountsController::class,'settings']],['POST','~^/settings/bluesky$~',[BlueskyAccountsController::class,'settings']],
 ['POST','~^/settings/bluesky/account/([0-9]+)$~',[BlueskyAccountsController::class,'account']],
 ['POST','~^/settings/bluesky/test/([0-9]+)$~',[BlueskyAccountsController::class,'test']],
 ['POST','~^/bluesky/publish/([0-9]+)/([0-9]+)$~',[BlueskyAccountsController::class,'publish']],
 ['POST','~^/bluesky/publish/([0-9]+)$~',[BlueskyAccountsController::class,'publish']],
 ['POST','~^/editor/preview$~',[DashboardController::class,'preview']],
 ['POST','~^/editor/media/upload$~',[DashboardController::class,'uploadMedia']],
 ['POST','~^/editor/media/delete$~',[DashboardController::class,'deleteEditorMedia']],
 ['POST','~^/editor/([0-9]+)/draft-share$~',[DashboardController::class,'draftShare']],
 ['GET','~^/editor/([0-9]+)$~',[DashboardController::class,'edit']],['POST','~^/editor/([0-9]+)$~',[DashboardController::class,'edit']],
 ['GET','~^/editor$~',[DashboardController::class,'edit']],['POST','~^/editor$~',[DashboardController::class,'edit']],
 ['POST','~^/delete-selected$~',[DashboardController::class,'deleteSelected']],
 ['POST','~^/delete/([0-9]+)$~',[DashboardController::class,'delete']],
 ['GET','~^/admin$~',[AdminController::class,'index']],['POST','~^/admin/settings$~',[AdminController::class,'save']],
 ['POST','~^/admin/smtp$~',[AdminController::class,'saveSmtp']],
 ['POST','~^/admin/smtp/test$~',[AdminController::class,'testSmtp']],
 ['POST','~^/admin/captcha$~',[AdminController::class,'saveCaptcha']],
 ['GET','~^/admin/captcha/test$~',[AdminController::class,'testCaptcha']],['POST','~^/admin/captcha/test$~',[AdminController::class,'testCaptcha']],
 ['POST','~^/admin/user/create$~',[AdminController::class,'createUser']],
 ['POST','~^/admin/user/([0-9]+)$~',[AdminController::class,'user']],
];