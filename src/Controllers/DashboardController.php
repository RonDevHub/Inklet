<?php
declare(strict_types=1);
namespace Inklet\Controllers;
use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\MastodonOutbox;
use Inklet\Services\MediaUploadException;
use Inklet\Services\MediaUploads;
final class DashboardController {
    private function user(): array {
        if (empty($_SESSION['user_id'])) { header('Location: /login'); exit; }
        $q=Database::connection()->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$_SESSION['user_id']]); $u=$q->fetch();
        if(!$u || $u['status']!=='active'){session_destroy();header('Location: /login');exit;} return $u;
    }
    public function index(): void {
        $u=$this->user();
        $pdo = Database::connection();
        $count = $pdo->prepare('SELECT COUNT(*) FROM posts p JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=?');
        $count->execute([$u['id']]);
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / 10));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min($pages, $requestedPage === false ? 1 : $requestedPage);
        $offset = ($page - 1) * 10;
        $q=$pdo->prepare(
            'SELECT p.* FROM posts p JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=? ORDER BY p.updated_at DESC,p.id DESC LIMIT 10 OFFSET ' . $offset
        );
        $q->execute([$u['id']]);
        $posts = $q->fetchAll();
        $accountsQuery = Database::connection()->prepare(
            'SELECT id,account_handle,instance_url FROM mastodon_accounts WHERE user_id=? ORDER BY id'
        );
        $accountsQuery->execute([$u['id']]);
        $accounts = $accountsQuery->fetchAll();
        $outbox = [];
        if ($posts !== []) {
            $ids = array_column($posts, 'id');
            $outboxQuery = $pdo->prepare(
                'SELECT o.post_id,o.account_id,o.status,o.last_error FROM mastodon_account_outbox o
                 JOIN posts p ON p.id=o.post_id JOIN blogs b ON b.id=p.blog_id
                 WHERE b.user_id=? AND o.event_key=? AND p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
            );
            $outboxQuery->execute(array_merge([$u['id'], 'published-v1'], $ids));
            foreach ($outboxQuery->fetchAll() as $item) {
                $outbox[(int)$item['post_id']][(int)$item['account_id']] = $item;
            }
        }
        $blogQuery = Database::connection()->prepare('SELECT slug FROM blogs WHERE user_id=?');
        $blogQuery->execute([$u['id']]);
        $blogSlug = $blogQuery->fetchColumn();
        View::render('dashboard', [
            'user' => $u,
            'posts' => $posts,
            'page' => $page,
            'pages' => $pages,
            'mastodonAccounts' => $accounts,
            'mastodonOutbox' => $outbox,
            'blogUrl' => $blogSlug === false ? null : rtrim((string)\Inklet\Core\App::config('url'), '/')
                . '/blog/' . rawurlencode((string)$blogSlug),
        ]);
    }
    public function edit(string $id='0'): void {
        $u=$this->user(); $pdo=Database::connection();
        $b=$pdo->prepare('SELECT * FROM blogs WHERE user_id=?');$b->execute([$u['id']]);$blog=$b->fetch();
        if (!$blog) { http_response_code(409); exit('No blog has been set up for this account.'); }
        $post=null;
        $postTags = [];
        $attachments = [];
        $automaticTitle = true;
        $availableTagsQuery = $pdo->prepare('SELECT name FROM tags WHERE blog_id=? ORDER BY name');
        $availableTagsQuery->execute([(int)$blog['id']]);
        $availableTags = $availableTagsQuery->fetchAll(\PDO::FETCH_COLUMN);
        $blogMetadata = $pdo->prepare('SELECT signature FROM blog_metadata WHERE blog_id=?');
        $blogMetadata->execute([(int)$blog['id']]);
        $blogSignature = $blogMetadata->fetchColumn();
        if((int)$id>0){
            $q=$pdo->prepare('SELECT p.* FROM posts p WHERE p.id=? AND p.blog_id=?');$q->execute([(int)$id,$blog['id']]);$post=$q->fetch();if(!$post){http_response_code(404);exit('Nicht gefunden');}
            $titleModeQuery = $pdo->prepare('SELECT 1 FROM post_automatic_titles WHERE post_id=?');
            $titleModeQuery->execute([(int)$post['id']]);
            $automaticTitle = $titleModeQuery->fetchColumn() !== false;
            $tagQuery=$pdo->prepare('SELECT t.name FROM tags t JOIN post_tags pt ON pt.tag_id=t.id WHERE pt.post_id=? ORDER BY t.name');
            $tagQuery->execute([$post['id']]);$postTags=array_column($tagQuery->fetchAll(),'name');
            $mediaQuery = $pdo->prepare(
                'SELECT m.id,m.filename,m.mime_type,m.size_bytes FROM media_assets m
                 JOIN post_media pm ON pm.media_id=m.id WHERE pm.post_id=? AND m.blog_id=? ORDER BY pm.position'
            );
            $mediaQuery->execute([(int)$post['id'], (int)$blog['id']]);
            $attachments = $mediaQuery->fetchAll();
        }
        if($_SERVER['REQUEST_METHOD']==='POST'){
            Security::verifyCsrf();
            $titleInput=$_POST['title']??'';$bodyInput=$_POST['body_markdown']??'';$excerptInput=$_POST['excerpt']??'';$tagInput=$_POST['tags']??'';
            $title=is_string($titleInput)?trim($titleInput):'';
            $body=is_string($bodyInput)?$bodyInput:'';
            $automaticTitle = $title === '';
            if ($automaticTitle) {
                $title = Markdown::title($body) ?: 'Ohne Titel';
            }
            $excerpt=is_string($excerptInput)?trim($excerptInput):'';
            $tags=is_string($tagInput)?array_values(array_unique(array_filter(array_map('trim',explode(',',$tagInput))))):[];
            $status=($_POST['action']??$_POST['status']??'draft')==='published'?'published':'draft';
            $removeMedia = is_array($_POST['remove_media'] ?? null)
                ? array_values(array_filter(array_map('intval', $_POST['remove_media']), static fn(int $mediaId): bool => $mediaId > 0))
                : [];
            if (count($removeMedia) > 4 || count($attachments) - count($removeMedia) > 4) {
                $error='Invalid media selection.';
                $post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);
                $postTags = $tags;
                View::render('editor',compact('post','blog','error','postTags','attachments','blogSignature','automaticTitle','availableTags'));return;
            }
            if(strlen($excerpt)>1000 || count($tags)>10 || count(array_filter($tags,static fn(string $tag):bool=>strlen($tag)>100))>0){
                $error='Der Auszug darf höchstens 1.000 Zeichen und jeder Tag höchstens 100 Zeichen lang sein; maximal zehn Tags sind erlaubt.';
                $post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);
                $postTags = $tags;
                View::render('editor',compact('post','blog','error','postTags','attachments','blogSignature','automaticTitle','availableTags'));return;
            }
            if(trim($body)===''){ $error='Please write a post first.';$post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);$postTags = $tags;View::render('editor',compact('post','blog','error','postTags','attachments','blogSignature','automaticTitle','availableTags'));return;}
            $slug=$post
                ? (string)$post['slug']
                : unique_post_slug($title,$pdo,(int)$blog['id'],$post?(int)$post['id']:null);$now=time();
            $newMediaFiles = [];
            $removedMediaFiles = [];
            try{
                $pdo->beginTransaction();
                if($post){
                    $s=$pdo->prepare('UPDATE posts SET title=?,slug=?,excerpt=?,body_markdown=?,status=?,updated_at=?,published_at=CASE WHEN ? = \'published\' AND published_at IS NULL THEN ? ELSE published_at END WHERE id=? AND blog_id=?');
                    $s->execute([$title,$slug,$excerpt,$body,$status,$now,$status,$now,$post['id'],$blog['id']]);
                    $postId=(int)$post['id'];
                }else{
                    $s=$pdo->prepare('INSERT INTO posts(blog_id,title,slug,excerpt,body_markdown,status,created_at,updated_at,published_at) VALUES(?,?,?,?,?,?,?,?,?)');
                    $s->execute([$blog['id'],$title,$slug,$excerpt,$body,$status,$now,$now,$status==='published'?$now:null]);
                    $postId=(int)$pdo->lastInsertId();
                }
                $pdo->prepare('DELETE FROM post_automatic_titles WHERE post_id=?')->execute([$postId]);
                if ($automaticTitle) {
                    $pdo->prepare('INSERT INTO post_automatic_titles(post_id) VALUES(?)')->execute([$postId]);
                }
                if ($removeMedia !== []) {
                    $removedMediaFiles = $this->removePostMedia((int)$blog['id'], $postId, $removeMedia, $pdo);
                }
                $newMediaFiles = MediaUploads::storeForPost((int)$blog['id'], $postId, $pdo);
                $removeTags=$pdo->prepare('DELETE FROM post_tags WHERE post_id=?');
                $removeTags->execute([$postId]);
                foreach($tags as $tagName){
                    $baseTagSlug=slugify($tagName);$tagSlug=$baseTagSlug;$suffix=2;$tagId=false;
                    do{
                        $findTag=$pdo->prepare('SELECT id,name FROM tags WHERE blog_id=? AND slug=?');
                        $findTag->execute([$blog['id'],$tagSlug]);$existingTag=$findTag->fetch();
                        if(!$existingTag)break;
                        if($existingTag['name']===$tagName){$tagId=$existingTag['id'];break;}
                        $tagSlug=$baseTagSlug.'-'.$suffix++;
                    }while(true);
                    if($tagId===false){
                        $createTag=$pdo->prepare('INSERT INTO tags(blog_id,name,slug) VALUES(?,?,?)');
                        $createTag->execute([$blog['id'],$tagName,$tagSlug]);$tagId=$pdo->lastInsertId();
                    }
                    $link=$pdo->prepare('INSERT INTO post_tags(post_id,tag_id) VALUES(?,?)');
                    $link->execute([$postId,(int)$tagId]);
                }
                if ($status === 'published') {
                    MastodonOutbox::queuePublishedPost($postId);
                }
                $pdo->commit();
            }catch(MediaUploadException $e){
                if($pdo->inTransaction())$pdo->rollBack();
                MediaUploads::removeStored($newMediaFiles);
                $post = array_merge($post ?? [], [
                    'title' => $title,
                    'excerpt' => $excerpt,
                    'body_markdown' => $body,
                    'status' => $status,
                ]);
                $postTags = $tags;
                $error = $e->getMessage();
                View::render('editor',compact('post','blog','error','postTags','attachments','blogSignature','automaticTitle','availableTags'));
                return;
            }catch(\Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                MediaUploads::removeStored($newMediaFiles);
                throw $e;
            }
            MediaUploads::removeStored($removedMediaFiles);
            header('Location: /editor/'.$postId.'?saved=1');return;
        }
        View::render('editor',compact('post','blog','postTags','attachments','blogSignature','automaticTitle','availableTags'));
    }
    public function delete(string $id): void {
        $u=$this->user();Security::verifyCsrf();
        $media = Database::connection()->prepare(
            'SELECT m.filename FROM media_assets m JOIN post_media pm ON pm.media_id=m.id
             JOIN posts p ON p.id=pm.post_id JOIN blogs b ON b.id=p.blog_id
             WHERE p.id=? AND b.user_id=?'
        );
        $media->execute([(int)$id, (int)$u['id']]);
        $filenames = array_column($media->fetchAll(), 'filename');
        $q=Database::connection()->prepare('DELETE FROM posts WHERE id=? AND blog_id IN (SELECT id FROM blogs WHERE user_id=?)');$q->execute([(int)$id,$u['id']]);
        MediaUploads::removeStored($filenames);
        header('Location: /dashboard');
    }

    private function removePostMedia(int $blogId, int $postId, array $mediaIds, \PDO $pdo): array {
        $filenames = [];
        $find = $pdo->prepare(
            'SELECT m.filename FROM media_assets m JOIN post_media pm ON pm.media_id=m.id
             WHERE m.id=? AND m.blog_id=? AND pm.post_id=?'
        );
        $delete = $pdo->prepare('DELETE FROM media_assets WHERE id=? AND blog_id=?');
        foreach (array_unique($mediaIds) as $mediaId) {
            $find->execute([$mediaId, $blogId, $postId]);
            $filename = $find->fetchColumn();
            if ($filename !== false) {
                $filenames[] = (string)$filename;
                $delete->execute([$mediaId, $blogId]);
            }
        }
        return $filenames;
    }

    public function preview(): void {
        $this->user();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            return;
        }
        Security::verifyCsrf();
        $source = is_string($_POST['body_markdown'] ?? null) ? $_POST['body_markdown'] : '';
        if (strlen($source) > 100000) {
            http_response_code(413);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'The text is too long for the preview.'], JSON_THROW_ON_ERROR);
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['html' => Markdown::render($source)], JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    }
}