<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/Support/helpers.php';

use Inklet\Controllers\DashboardController;
use Inklet\Controllers\BlogController;
use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\Migrator;
use Inklet\Core\Security;
use Inklet\Services\PostTransfer;

function expect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: $message\n";
}

ob_start();
foreach (range(1, 4) as $level) {
    $body = str_repeat('#', $level) . " Ein **Titel**\n\nText";
    expect(Markdown::title($body) === 'Ein Titel', "Heading level $level produces the title");
    expect(Markdown::titleHeadingLevel(['title' => 'Ein Titel', 'body_markdown' => $body]) === $level,
        "Heading level $level is preserved for the post title");
    expect(!str_contains(Markdown::postBody(['title' => 'Ein Titel', 'body_markdown' => $body]), 'Titel'), "Heading level $level is not duplicated in the post");
}
expect(Markdown::titleHeadingLevel(['title' => 'Custom title', 'body_markdown' => '## Body heading']) === 1,
    'A separate post title keeps the standard top heading level');
expect(Markdown::title("Einleitung\n\n```text\n# Kein Titel\n```\n\n### Erster Titel\n\n# Zweiter Titel") === 'Erster Titel', 'The first real heading wins, including after introductory text');
expect(Markdown::title("##### Nicht unterstützt") === '', 'Heading levels above four do not become titles');
foreach (['<!--more-->Ende', 'Anfang<!--more-->Ende', "Anfang\n<!--more-->Ende", "- Listentext<!--more-->Ende", "- Punkt\n\n    Fortsetzung<!--more-->Ende", "Text\n    Fortsetzung<!--more-->Ende"] as $source) {
    [$before, $after, $found] = Markdown::splitMore($source);
    expect($found && str_ends_with($after, 'Ende') && $before . $after === str_replace('<!--more-->', '', $source), 'Marker splits text at its exact position');
}
foreach (["`<!--more-->`", "`Text\n<!--more-->\nText`", "```\n<!--more-->\n```", "- Punkt\n\n    ```\n    <!--more-->\n    ```", "    <!--more-->", "\\<!--more-->"] as $source) {
    [, , $found] = Markdown::splitMore($source);
    expect(!$found, 'Literal marker in code or escaped text is not treated as a separator');
}
[$before, $after, $found] = Markdown::splitMore("`<!--more-->` und Text<!--more-->Ende");
expect($found && str_contains($before, '`<!--more-->`') && $after === 'Ende', 'Marker after inline code still splits the post');
$inline = ['title' => 'Titel', 'body_markdown' => "## Titel\n\nVorher<!--more-->Nachher", 'excerpt' => ''];
[$html, $more] = Markdown::overview($inline);
expect($more && str_contains($html, 'Vorher') && !str_contains($html, 'Nachher'), 'Overview ends at an inline marker');
expect(str_contains(Markdown::render('Vorher<!--more-->Nachher'), 'VorherNachher'), 'Full rendering removes the inline marker without losing text');

$GLOBALS['config'] = ['key' => bin2hex(random_bytes(32)), 'url' => 'http://localhost'];
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
Migrator::run(dirname(__DIR__));
App::boot(dirname(__DIR__));
$pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('editor@example.org','hash','active',0,1)");
$pdo->exec("INSERT INTO blogs(user_id,title,slug,created_at) VALUES(1,'Blog','blog',1)");
$pdo->exec("INSERT INTO tags(blog_id,name,slug) VALUES(1,'Gedanken','gedanken')");
$_SESSION = ['user_id' => 1];
$_FILES = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$csrf = Security::csrf();
$controller = new DashboardController();
$_POST = ['_csrf' => $csrf, 'title' => '', 'body_markdown' => "# Erster Titel\n\nText", 'excerpt' => '', 'tags' => 'Gedanken', 'action' => 'draft'];
$controller->edit();
$post = $pdo->query('SELECT * FROM posts WHERE id=1')->fetch(PDO::FETCH_ASSOC);
expect($post['title'] === 'Erster Titel' && $post['slug'] === 'erster-titel' && $post['status'] === 'draft', 'New draft derives its title and address');
expect((int)$pdo->query('SELECT COUNT(*) FROM post_automatic_titles WHERE post_id=1')->fetchColumn() === 1, 'Automatic title mode is recorded');
$_POST['body_markdown'] = "### Neuer Titel\n\nNeuer Text";
$controller->edit('1');
$post = $pdo->query('SELECT * FROM posts WHERE id=1')->fetch(PDO::FETCH_ASSOC);
expect($post['title'] === 'Neuer Titel' && $post['slug'] === 'erster-titel', 'Editing the heading updates the title without changing the address');
$_POST['body_markdown'] = 'Ein Text ohne Überschrift';
$controller->edit('1');
expect($pdo->query('SELECT title FROM posts WHERE id=1')->fetchColumn() === 'Untitled', 'A post without a heading can be saved');
$pdo->exec("INSERT INTO posts(blog_id,title,slug,excerpt,body_markdown,status,created_at,updated_at) VALUES(1,'Alter Titel','alter-titel','Alter Auszug','# Andere Überschrift','draft',1,1)");
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
$controller->edit('2');
$editor = (string)ob_get_clean();
expect(str_contains($editor, 'name="title" value="Alter Titel"') && str_contains($editor, 'data-tag="Gedanken"'), 'Existing title and blog tags are available in the editor');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => $csrf, 'title' => 'Alter Titel', 'body_markdown' => "# Geänderte Überschrift\n\nText", 'excerpt' => 'Alter Auszug', 'tags' => '', 'action' => 'published'];
$controller->edit('2');
$legacy = $pdo->query('SELECT title,slug,excerpt,status FROM posts WHERE id=2')->fetch(PDO::FETCH_ASSOC);
expect($legacy === ['title' => 'Alter Titel', 'slug' => 'alter-titel', 'excerpt' => 'Alter Auszug', 'status' => 'published'], 'Existing title, address and excerpt survive editing and publishing');
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
$controller->edit('2');
$publishedEditor = (string)ob_get_clean();
expect(strpos($publishedEditor, 'name="action" value="published"') < strpos($publishedEditor, 'name="action" value="draft"'), 'Default submit preserves an already published post');
$pdo->exec("INSERT INTO posts(blog_id,title,slug,body_markdown,status,created_at,updated_at) VALUES(1,'Scheduled','scheduled','Body','draft',1,1)");
$scheduledPostId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO post_schedules(post_id,scheduled_at,created_at) VALUES(?,?,?)')
    ->execute([$scheduledPostId, time() + 3600, time()]);
ob_start();
$controller->edit((string)$scheduledPostId);
$scheduledEditor = (string)ob_get_clean();
expect(strpos($scheduledEditor, 'name="action" value="schedule"') < strpos($scheduledEditor, 'name="action" value="draft"'),
    'Default submit preserves a scheduled post');
$export = json_decode(PostTransfer::export($pdo, 1), true, 512, JSON_THROW_ON_ERROR);
expect($export['posts'][0]['automatic_title'] === true && $export['posts'][1]['automatic_title'] === false, 'Export preserves automatic title mode');
$pdo->exec("INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES('other@example.org','hash','active',0,1)");
$pdo->exec("INSERT INTO blogs(user_id,title,slug,created_at) VALUES(2,'Other','other',1)");
$path = tempnam(sys_get_temp_dir(), 'inklet-editor-test-');
try {
    file_put_contents($path, json_encode($export, JSON_THROW_ON_ERROR));
    PostTransfer::import($pdo, 2, $path, 'inklet');
    expect((int)$pdo->query('SELECT COUNT(*) FROM post_automatic_titles a JOIN posts p ON p.id=a.post_id WHERE p.blog_id=2')->fetchColumn() === 1, 'Import restores automatic title mode');
} finally {
    unlink($path);
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => $csrf, 'title' => '', 'body_markdown' => "## Neuer Titel\n\nAnfang<!--more-->Ende", 'excerpt' => '', 'tags' => '', 'action' => 'published'];
$controller->edit('1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
ob_start();
(new BlogController())->blog('blog');
$blogHtml = (string)ob_get_clean();
expect(str_contains($blogHtml, 'Anfang') && !str_contains($blogHtml, 'Ende') && str_contains($blogHtml, 'Read more'), 'Blog overview stops at the marker');
ob_start();
(new BlogController())->blogPost('blog', 'erster-titel');
$postHtml = (string)ob_get_clean();
expect(str_contains($postHtml, '<h2>Neuer Titel</h2>')
    && !str_contains($postHtml, '<h1>Neuer Titel</h1>')
    && str_contains($postHtml, 'Anfang') && str_contains($postHtml, 'Ende')
    && !str_contains($postHtml, '&lt;!--more--&gt;'),
    'Full post preserves the first heading level and includes both parts without displaying the marker');
ob_start();
(new BlogController())->atom();
$atom = (string)ob_get_clean();
expect(str_contains($atom, 'Anfang') && str_contains($atom, 'Ende') && !str_contains($atom, '&lt;!--more--&gt;'), 'Atom feed includes the complete text without the marker');
$output = ob_get_clean();
echo $output;
