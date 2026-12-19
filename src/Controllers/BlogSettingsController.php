<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\BlogCustomCss;
use Inklet\Services\BlogContext;
use Inklet\Services\BlogEntitlements;
use Inklet\Services\ErrorPages;
use Inklet\Services\BlogFonts;
use Inklet\Services\BlogVisibility;
use Inklet\Services\MediaUploads;
use PDO;
use RuntimeException;

final class BlogSettingsController {
    private const THEMES = ['system', 'paper', 'midnight', 'forest', 'rose', 'ocean', 'arctic', 'nord', 'sunset', 'volcano', 'lavender', 'dracula', 'emerald', 'matrix', 'gold', 'parchment', 'carbon', 'graphite', 'gruvbox', 'monokai', 'tokyonight', 'cyberpunk', 'neon'];
    private const VISUAL_THEMES = [
        'paper' => 'Paper - subtle grain',
        'notebook' => 'Notebook - ruled lines',
        'glass' => 'Glass - frosted surfaces',
        'editorial' => 'Editorial - classic reading',
        'linen' => 'Linen - soft texture',
        'focus' => 'Focus - quiet reading',
    ];

    public function settings(): void {
        $userId = $this->userId();
        $pdo = Database::connection();
        $requestedBlogId = filter_var(
            $_GET['blog_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($requestedBlogId !== false && $requestedBlogId !== null) {
            $blog = BlogContext::select($pdo, $userId, (int)$requestedBlogId);
            if ($blog === null) {
                ErrorPages::render('blog-not-found');
                return;
            }
        } else {
            $blog = BlogContext::current($pdo, $userId);
        }
        if (!$blog) {
            http_response_code(409);
            header('Location: /settings/blogs');
            return;
        }
        $metadataQuery = $pdo->prepare(
            'SELECT signature,footnote_margin_notes,post_word_goal FROM blog_metadata WHERE blog_id=?'
        );
        $metadataQuery->execute([(int)$blog['id']]);
        $metadata = $metadataQuery->fetch() ?: [];
        $blogSignature = (string)($metadata['signature'] ?? '');
        $customCss = (string)($blog['custom_css'] ?? '');
        $visibility = BlogVisibility::mode($blog);
        $blogSignatureMaxLength = BlogEntitlements::signatureMaxLength($pdo, (int)$blog['id']);
        $canUseCustomCss = BlogEntitlements::canUseCustomCss($pdo, (int)$blog['id']);
        $footnoteMarginNotes = (bool)($metadata['footnote_margin_notes'] ?? false);
        $postWordGoal = (int)($metadata['post_word_goal'] ?? 0);
        $viewSettingQuery = $pdo->prepare('SELECT show_view_count FROM blog_view_settings WHERE blog_id=?');
        $viewSettingQuery->execute([(int)$blog['id']]);
        $showViewCount = (bool)$viewSettingQuery->fetchColumn();
        $reactionSettingQuery = $pdo->prepare('SELECT enabled FROM blog_reaction_settings WHERE blog_id=?');
        $reactionSettingQuery->execute([(int)$blog['id']]);
        $allowReactions = (bool)$reactionSettingQuery->fetchColumn();
        $isVerified = BlogEntitlements::isVerified($pdo, (int)$blog['id']);
        $canUseReactions = BlogEntitlements::canUseReactions($pdo, (int)$blog['id']);
        $verificationQuery = $pdo->prepare(
            'SELECT id,thread_id,status,created_at FROM blog_verification_requests WHERE blog_id=? ORDER BY id DESC LIMIT 1'
        );
        $verificationQuery->execute([(int)$blog['id']]);
        $verificationRequest = $verificationQuery->fetch(PDO::FETCH_ASSOC) ?: null;
        $verificationEnabled = setting('community_verification_enabled', '0') === '1';

        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $title = trim($this->postString('title'));
            $description = trim($this->postString('description'));
            $signature = trim($this->postString('signature'));
            $requestedVisibility = $this->postString('visibility', $visibility);
            if (in_array($requestedVisibility, BlogVisibility::MODES, true)) {
                $visibility = $requestedVisibility;
            }
            $visibilityPassword = $this->postString('visibility_password');
            $visibilityPasswordHash = null;
            $visibilityPasswordInvalid = false;
            if ($visibility === 'password') {
                if ($visibilityPassword !== '') {
                    $visibilityPasswordInvalid = mb_strlen($visibilityPassword) < 12
                        || strlen($visibilityPassword) > 72;
                    if (!$visibilityPasswordInvalid) {
                        $newPasswordHash = password_hash($visibilityPassword, PASSWORD_DEFAULT);
                        if (is_string($newPasswordHash)) {
                            $visibilityPasswordHash = $newPasswordHash;
                        } else {
                            $visibilityPasswordInvalid = true;
                        }
                    }
                } elseif (($blog['visibility'] ?? 'unlisted') === 'password'
                    && is_string($blog['visibility_password_hash'] ?? null)
                    && $blog['visibility_password_hash'] !== '') {
                    $visibilityPasswordHash = $blog['visibility_password_hash'];
                } else {
                    $visibilityPasswordInvalid = true;
                }
            }
            $customCss = $canUseCustomCss
                ? $this->postString('custom_css')
                : (string)($blog['custom_css'] ?? '');
            $showViewCount = $this->postString('show_view_count') === '1';
            $allowReactions = $canUseReactions
                ? $this->postString('allow_reactions') === '1'
                : $allowReactions;
            $footnoteMarginNotes = $this->postString('footnote_margin_notes') === '1';
            $wordGoalInput = $this->postString('post_word_goal', (string)$postWordGoal);
            $validatedWordGoal = $wordGoalInput === ''
                ? 0
                : filter_var($wordGoalInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
            $theme = $this->postString('theme', 'paper');
            $visualTheme = $this->postString('visual_theme', (string)($blog['visual_theme'] ?? 'paper'));
            $titleFont = $this->postString('title_font', (string)($blog['title_font'] ?? 'system'));
            $articleFont = $this->postString('article_font', (string)($blog['article_font'] ?? 'system'));
            $codeFont = $this->postString('code_font', (string)($blog['code_font'] ?? 'system'));
            $accent = $this->optionalColor('accent_color');
            $background = $this->optionalColor('background_color');
            $text = $this->optionalColor('text_color');
            if ($visibilityPasswordInvalid) {
                $error = 'The password must be between 12 and 72 bytes long.';
            }
            if ($error !== null || $title === '' || mb_strlen($title) > 190 || mb_strlen($description) > 1000
                || !in_array($requestedVisibility, BlogVisibility::MODES, true)
                || (mb_strlen($signature) > $blogSignatureMaxLength && $signature !== $blogSignature)
                || ($canUseCustomCss && (mb_strlen($customCss) > 10000 || !BlogCustomCss::isWellFormed($customCss)))
                || !in_array($theme, self::THEMES, true)
                || !array_key_exists($visualTheme, self::VISUAL_THEMES)
                || !BlogFonts::isValid($titleFont, 'title')
                || !BlogFonts::isValid($articleFont, 'article')
                || !BlogFonts::isValid($codeFont, 'code')
                || $validatedWordGoal === false
                || $accent === false || $background === false || $text === false) {
                $error ??= 'Please check the blog title, description, design, and colors.';
            } else {
                $postWordGoal = (int)$validatedWordGoal;
                $update = $pdo->prepare(
                    'UPDATE blogs SET title=?,description=?,custom_css=?,theme=?,visual_theme=?,title_font=?,
                        article_font=?,code_font=?,accent_color=?,background_color=?,text_color=?,visibility=?,
                        visibility_password_hash=? WHERE id=? AND user_id=?'
                );
                $update->execute([
                    $title,
                    $description,
                    $customCss,
                    $theme,
                    $visualTheme,
                    $titleFont,
                    $articleFont,
                    $codeFont,
                    $accent,
                    $background,
                    $text,
                    $visibility,
                    $visibilityPasswordHash,
                    (int)$blog['id'],
                    $userId,
                ]);
                $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $signatureSql = $driver === 'sqlite'
                    ? 'INSERT INTO blog_metadata(blog_id,signature,footnote_margin_notes,post_word_goal) VALUES(?,?,?,?)
                       ON CONFLICT(blog_id) DO UPDATE SET signature=excluded.signature,
                           footnote_margin_notes=excluded.footnote_margin_notes,
                           post_word_goal=excluded.post_word_goal'
                    : 'INSERT INTO blog_metadata(blog_id,signature,footnote_margin_notes,post_word_goal) VALUES(?,?,?,?)
                       ON DUPLICATE KEY UPDATE signature=VALUES(signature),
                           footnote_margin_notes=VALUES(footnote_margin_notes),
                           post_word_goal=VALUES(post_word_goal)';
                $pdo->prepare($signatureSql)->execute([
                    (int)$blog['id'],
                    $signature,
                    $footnoteMarginNotes ? 1 : 0,
                    $postWordGoal,
                ]);
                $viewSettingSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? 'INSERT INTO blog_view_settings(blog_id,show_view_count) VALUES(?,?)
                       ON CONFLICT(blog_id) DO UPDATE SET show_view_count=excluded.show_view_count'
                    : 'INSERT INTO blog_view_settings(blog_id,show_view_count) VALUES(?,?)
                       ON DUPLICATE KEY UPDATE show_view_count=VALUES(show_view_count)';
                $pdo->prepare($viewSettingSql)->execute([(int)$blog['id'], $showViewCount ? 1 : 0]);
                $reactionSettingSql = $driver === 'sqlite'
                    ? 'INSERT INTO blog_reaction_settings(blog_id,enabled) VALUES(?,?)
                       ON CONFLICT(blog_id) DO UPDATE SET enabled=excluded.enabled'
                    : 'INSERT INTO blog_reaction_settings(blog_id,enabled) VALUES(?,?)
                       ON DUPLICATE KEY UPDATE enabled=VALUES(enabled)';
                $pdo->prepare($reactionSettingSql)->execute([(int)$blog['id'], $allowReactions ? 1 : 0]);
                $blogSignature = $signature;
                $blog = array_merge($blog, [
                    'title' => $title,
                    'description' => $description,
                    'custom_css' => $customCss,
                    'theme' => $theme,
                    'visual_theme' => $visualTheme,
                    'title_font' => $titleFont,
                    'article_font' => $articleFont,
                    'code_font' => $codeFont,
                    'accent_color' => $accent,
                    'background_color' => $background,
                    'text_color' => $text,
                    'visibility' => $visibility,
                    'visibility_password_hash' => $visibilityPasswordHash,
                ]);
            }

            if ($error === null) {
                try {
                    $this->processUploads((int)$blog['id'], $pdo);
                    header('Location: /settings/blog?saved=1');
                    return;
                } catch (RuntimeException $uploadError) {
                    $error = $uploadError->getMessage();
                }
            }
        }

        $uploads = $pdo->prepare('SELECT kind,filename,width,height FROM upload_metadata WHERE blog_id=?');
        $uploads->execute([(int)$blog['id']]);
        $images = [];
        foreach ($uploads->fetchAll() as $upload) {
            $images[$upload['kind']] = $upload;
        }
        View::render('blog_settings', [
            'blog' => $blog,
            'blogSignature' => $blogSignature,
            'customCss' => $customCss,
            'visibility' => $visibility,
            'blogSignatureMaxLength' => $blogSignatureMaxLength,
            'canUseCustomCss' => $canUseCustomCss,
            'showViewCount' => $showViewCount,
            'allowReactions' => $allowReactions,
            'isVerified' => $isVerified,
            'canUseReactions' => $canUseReactions,
            'verificationEnabled' => $verificationEnabled,
            'verificationRequest' => $verificationRequest,
            'footnoteMarginNotes' => $footnoteMarginNotes,
            'postWordGoal' => $postWordGoal,
            'images' => $images,
            'error' => $error,
            'saved' => ($_GET['saved'] ?? '') === '1',
            'themes' => self::THEMES,
            'visualThemes' => self::VISUAL_THEMES,
            'fontOptions' => [
                'title' => BlogFonts::options('title'),
                'article' => BlogFonts::options('article'),
                'code' => BlogFonts::options('code'),
            ],
        ]);
    }

    private function userId(): int {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare('SELECT id FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $userId = $query->fetchColumn();
        if ($userId === false) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return (int)$userId;
    }

    private function processUploads(int $blogId, PDO $pdo): void {
        foreach (['logo', 'cover', 'favicon', 'og_image'] as $kind) {
            $remove = isset($_POST['remove_' . $kind]);
            $file = $_FILES[$kind] ?? null;
            $hasUpload = is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if (!$remove && !$hasUpload) {
                continue;
            }
            $existingQuery = $pdo->prepare('SELECT filename FROM upload_metadata WHERE blog_id=? AND kind=?');
            $existingQuery->execute([$blogId, $kind]);
            $oldFilename = $existingQuery->fetchColumn();
            if ($remove && !$hasUpload) {
                $pdo->prepare('DELETE FROM upload_metadata WHERE blog_id=? AND kind=?')->execute([$blogId, $kind]);
                MediaUploads::removeStored($oldFilename === false ? [] : [(string)$oldFilename]);
                continue;
            }
            if (!is_array($file)) {
                throw new RuntimeException('The image upload is invalid.');
            }
            $upload = MediaUploads::storeImageUpload($file, $kind === 'favicon');
            $filename = $upload['filename'];

            try {
                $pdo->beginTransaction();
                if ($oldFilename === false) {
                    $save = $pdo->prepare(
                        'INSERT INTO upload_metadata(blog_id,kind,filename,mime_type,size_bytes,width,height,created_at)
                         VALUES(?,?,?,?,?,?,?,?)'
                    );
                    $save->execute([
                        $blogId, $kind, $filename, $upload['mime_type'], $upload['size_bytes'],
                        $upload['width'], $upload['height'], time(),
                    ]);
                } else {
                    $save = $pdo->prepare(
                        'UPDATE upload_metadata SET filename=?,mime_type=?,size_bytes=?,width=?,height=?,created_at=?
                         WHERE blog_id=? AND kind=?'
                    );
                    $save->execute([
                        $filename, $upload['mime_type'], $upload['size_bytes'],
                        $upload['width'], $upload['height'], time(), $blogId, $kind,
                    ]);
                }
                $pdo->commit();
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                MediaUploads::removeStored([$filename]);
                throw $error;
            }
            MediaUploads::removeStored($oldFilename === false ? [] : [(string)$oldFilename]);
        }
    }

    private function colorValue(string $key): string|false|null {
        $value = trim($this->postString($key));
        if ($value === '') {
            return null;
        }
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : false;
    }

    private function optionalColor(string $key): string|false|null {
        if (isset($_POST['clear_' . $key])) {
            return null;
        }
        $customKey = $key . '_custom';
        if (array_key_exists($customKey, $_POST) && $this->postString($customKey) !== '1') {
            return null;
        }
        return $this->colorValue($key);
    }

    private function postString(string $key, string $default = ''): string {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : $default;
    }
}
