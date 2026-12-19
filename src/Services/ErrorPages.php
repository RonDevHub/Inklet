<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Database;
use Inklet\Core\View;

final class ErrorPages {
    private const STATES = [
        'page-not-found' => [
            'status' => 404,
            'code' => '404',
            'title' => 'This page wandered off.',
            'message' => 'We could not find the page you were looking for. It may have moved or the address may be incorrect.',
            'action' => 'Back to Inklet',
        ],
        'blog-not-found' => [
            'status' => 404,
            'code' => '404',
            'title' => 'Blog not found.',
            'message' => 'That blog is not available at this address. Check the link or return to the instance homepage.',
            'action' => 'Back to Inklet',
        ],
        'post-not-found' => [
            'status' => 404,
            'code' => '404',
            'title' => 'Post not found.',
            'message' => 'This post may have been moved, unpublished, or removed.',
            'action' => 'Back to the blog',
        ],
        'blog-restricted' => [
            'status' => 404,
            'code' => '404',
            'title' => 'This blog is taking a brief pause.',
            'message' => 'This blog is not available right now. Please return to the instance homepage.',
            'action' => 'Back to Inklet',
        ],
        'post-restricted' => [
            'status' => 404,
            'code' => '404',
            'title' => 'This story is taking a brief pause.',
            'message' => 'This post is not available right now. Please check back later.',
            'action' => 'Back to the blog',
        ],
        'no-blog' => [
            'status' => 409,
            'code' => 'NO BLOG',
            'title' => 'No blog selected yet.',
            'message' => 'Create or select a blog before continuing.',
            'action' => 'Manage your blogs',
        ],
        'empty-instance' => [
            'status' => 200,
            'code' => 'NO POSTS',
            'title' => 'A quiet moment.',
            'message' => 'There are no published posts here yet. Check back when the next story is ready.',
            'action' => 'Sign in',
        ],
        'empty-blog' => [
            'status' => 200,
            'code' => 'NO POSTS',
            'title' => 'This blog is just getting started.',
            'message' => 'There are no published posts here yet. Please check back later.',
            'action' => 'Back to Inklet',
        ],
        'forbidden' => [
            'status' => 403,
            'code' => '403',
            'title' => 'This page is private.',
            'message' => 'You do not have permission to view this page.',
            'action' => 'Back to Inklet',
        ],
        'bad-request' => [
            'status' => 400,
            'code' => '400',
            'title' => 'That request did not look right.',
            'message' => 'Check the address or try the action again.',
            'action' => 'Back to Inklet',
        ],
        'method-not-allowed' => [
            'status' => 405,
            'code' => '405',
            'title' => 'That action is not available here.',
            'message' => 'Use the page controls to perform this action.',
            'action' => 'Back to Inklet',
        ],
        'conflict' => [
            'status' => 409,
            'code' => '409',
            'title' => 'This action cannot be completed.',
            'message' => 'The content may have changed. Refresh the page and try again.',
            'action' => 'Back to Inklet',
        ],
        'rate-limited' => [
            'status' => 429,
            'code' => '429',
            'title' => "Let's take a breath.",
            'message' => 'Too many requests arrived at once. Please wait a moment and try again.',
            'action' => 'Back to Inklet',
        ],
        'server-error' => [
            'status' => 500,
            'code' => '500',
            'title' => 'Something went wrong.',
            'message' => 'Inklet could not complete this request. Please try again in a moment.',
            'action' => 'Back to Inklet',
        ],
        'service-unavailable' => [
            'status' => 503,
            'code' => '503',
            'title' => 'Inklet is taking a short pause.',
            'message' => 'This service is temporarily unavailable. Please try again shortly.',
            'action' => 'Back to Inklet',
        ],
    ];

    public static function render(string $kind, ?array $blog = null): void {
        if (!isset(self::STATES[$kind])) {
            throw new \InvalidArgumentException('Unknown error page state.');
        }
        $state = self::STATES[$kind];
        $images = [];
        if ($blog !== null && isset($blog['id'])) {
            $query = Database::connection()->prepare(
                'SELECT kind,filename,width,height FROM upload_metadata WHERE blog_id=?'
            );
            $query->execute([(int)$blog['id']]);
            foreach ($query->fetchAll() as $image) {
                $images[$image['kind']] = $image;
            }
        }

        $actionUrl = '/';
        $actionLabel = $state['action'];
        if (in_array($kind, ['post-not-found', 'post-restricted'], true) && $blog !== null) {
            $actionUrl = blog_path((string)$blog['slug']);
            $actionLabel = 'Back to ' . (string)$blog['title'];
        } elseif ($kind === 'no-blog') {
            $actionUrl = '/settings/blogs';
        } elseif ($kind === 'empty-instance') {
            $actionUrl = empty($_SESSION['user_id']) ? '/login' : '/settings/blogs';
            $actionLabel = empty($_SESSION['user_id']) ? 'Sign in' : 'Manage your blogs';
        } elseif ($kind === 'empty-blog' && $blog !== null) {
            $actionUrl = blog_path((string)$blog['slug']);
            $actionLabel = 'Back to ' . (string)$blog['title'];
        }

        http_response_code((int)$state['status']);
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        View::render('error', [
            'blog' => $blog,
            'images' => $images,
            'errorKind' => $kind,
            'errorCode' => $state['code'],
            'errorTitle' => $state['title'],
            'errorMessage' => $state['message'],
            'errorActionUrl' => $actionUrl,
            'errorActionLabel' => $actionLabel,
        ]);
    }
}
