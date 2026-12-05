<?php
declare(strict_types=1);
namespace Inklet\Controllers;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\MastodonOutbox;
final class DashboardController {
    private function user(): array {
        if (empty($_SESSION['user_id'])) { header('Location: /login'); exit; }
        $q=Database::connection()->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$_SESSION['user_id']]); $u=$q->fetch();
        if(!$u || $u['status']!=='active'){session_destroy();header('Location: /login');exit;} return $u;
    }
    public function index(): void {
        $u=$this->user(); $q=Database::connection()->prepare(
            'SELECT p.*,
                    EXISTS(SELECT 1 FROM mastodon_connections c WHERE c.user_id=b.user_id) AS mastodon_connected,
                    (SELECT o.status FROM mastodon_outbox o WHERE o.post_id=p.id AND o.event_key=? LIMIT 1) AS mastodon_status
             FROM posts p JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=? ORDER BY p.updated_at DESC'
        );
        $q->execute(['published-v1',$u['id']]); View::render('dashboard',['user'=>$u,'posts'=>$q->fetchAll()]);
    }
    public function edit(string $id='0'): void {
        $u=$this->user(); $pdo=Database::connection();
        $b=$pdo->prepare('SELECT * FROM blogs WHERE user_id=?');$b->execute([$u['id']]);$blog=$b->fetch();
        if (!$blog) { http_response_code(409); exit('Für dieses Konto ist kein Blog eingerichtet.'); }
        $post=null;
        $postTags = [];
        if((int)$id>0){
            $q=$pdo->prepare('SELECT p.* FROM posts p WHERE p.id=? AND p.blog_id=?');$q->execute([(int)$id,$blog['id']]);$post=$q->fetch();if(!$post){http_response_code(404);exit('Nicht gefunden');}
            $tagQuery=$pdo->prepare('SELECT t.name FROM tags t JOIN post_tags pt ON pt.tag_id=t.id WHERE pt.post_id=? ORDER BY t.name');
            $tagQuery->execute([$post['id']]);$postTags=array_column($tagQuery->fetchAll(),'name');
        }
        if($_SERVER['REQUEST_METHOD']==='POST'){
            Security::verifyCsrf();
            $titleInput=$_POST['title']??'';$bodyInput=$_POST['body_markdown']??'';$excerptInput=$_POST['excerpt']??'';$tagInput=$_POST['tags']??'';
            $title=is_string($titleInput)?trim($titleInput):'';
            $body=is_string($bodyInput)?$bodyInput:'';
            $excerpt=is_string($excerptInput)?trim($excerptInput):'';
            $tags=is_string($tagInput)?array_slice(array_unique(array_filter(array_map('trim',explode(',',$tagInput)))),0,10):[];
            $status=($_POST['status']??'draft')==='published'?'published':'draft';
            if(strlen($excerpt)>1000 || count(array_filter($tags,static fn(string $tag):bool=>strlen($tag)>100))>0){
                $error='Der Auszug darf höchstens 1000 Zeichen lang sein; Tags dürfen höchstens 100 Zeichen lang sein.';
                View::render('editor',compact('post','blog','error','postTags'));return;
            }
            if($title===''||$body===''){ $error='Titel und Inhalt sind erforderlich.';View::render('editor',compact('post','blog','error'));return;}
            $slug=unique_post_slug($title,$pdo,(int)$blog['id'],$post?(int)$post['id']:null);$now=time();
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
            }catch(\Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                throw $e;
            }
            header('Location: /editor/'.$postId);return;
        }
        View::render('editor',compact('post','blog','postTags'));
    }
    public function delete(string $id): void {
        $u=$this->user();Security::verifyCsrf();
        $q=Database::connection()->prepare('DELETE FROM posts WHERE id=? AND blog_id IN (SELECT id FROM blogs WHERE user_id=?)');$q->execute([(int)$id,$u['id']]);
        header('Location: /dashboard');
    }
}