<?php
declare(strict_types=1);
use Inklet\Core\Database;
use Inklet\Core\Security;
function setting(string $key,string $default=''): string {
    $pdo=Database::connection();$keyColumn=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'key':'`key`';
    $q=$pdo->prepare('SELECT value FROM settings WHERE '.$keyColumn.'=?');$q->execute([$key]);$v=$q->fetchColumn();return $v===false?$default:(string)$v;
}
function set_setting(string $key,string $value): void {
    $pdo = Database::connection();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $sql = 'INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value';
    } else {
        $sql = 'INSERT INTO settings(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)';
    }
    $q = $pdo->prepare($sql);
    $q->execute([$key, $value]);
}
function all_settings(): array {
    $pdo=Database::connection();$keyColumn=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'key':'`key`';$out=[];
    foreach($pdo->query('SELECT '.$keyColumn.' AS setting_key,value FROM settings') as $r)$out[$r['setting_key']]=$r['value'];
    return $out;
}
function primary_blog_slug(): ?string {
    static $resolved = false;
    static $slug = null;
    if ($resolved) {
        return $slug;
    }
    $resolved = true;
    $query = Database::connection()->query(
        'SELECT b.slug FROM blogs b JOIN users u ON u.id=b.user_id ORDER BY u.created_at ASC,u.id ASC LIMIT 1'
    );
    $primarySlug = $query->fetchColumn();
    $slug = $primarySlug === false ? null : (string)$primarySlug;
    return $slug;
}
function blog_path(string $slug): string {
    if (setting('mode', 'single') === 'single' && primary_blog_slug() === $slug) {
        $query = \Inklet\Core\Database::connection()->prepare('SELECT visibility FROM blogs WHERE slug=?');
        $query->execute([$slug]);
        if ($query->fetchColumn() === 'public') {
            return '/';
        }
    }
    return '/blog/' . rawurlencode($slug);
}
function registration_allowed(): bool {
    return setting('mode', 'single') === 'multi' && setting('registration_enabled', '0') === '1';
}
function slugify(string $s): string {
    $s=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s)?:$s;$s=strtolower($s);$s=preg_replace('/[^a-z0-9]+/','-',$s)??'';return trim($s,'-')?:'untitled';
}
function unique_slug(string $s, PDO $pdo): string {
    $base=slugify($s);$slug=$base;$i=2;
    while(true){$q=$pdo->prepare('SELECT COUNT(*) FROM blogs WHERE slug=?');$q->execute([$slug]);if(!(int)$q->fetchColumn())return $slug;$slug=$base.'-'.$i++;}
}
function unique_post_slug(string $title, PDO $pdo, int $blogId, ?int $postId = null): string {
    $base = slugify($title);
    $slug = $base;
    $suffix = 2;
    do {
        $sql = 'SELECT COUNT(*) FROM posts WHERE blog_id = ? AND slug = ?';
        $params = [$blogId, $slug];
        if ($postId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $postId;
        }
        $query = $pdo->prepare($sql);
        $query->execute($params);
        if ((int)$query->fetchColumn() === 0) {
            return $slug;
        }
        $slug = $base . '-' . $suffix++;
    } while (true);
}
function valid_username(string $username): bool {
    return preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $username) === 1;
}
function unique_username(string $preferred, PDO $pdo): string {
    $base = strtolower(preg_replace('/[^a-z0-9._-]+/', '-', trim($preferred)) ?? '');
    $base = trim(substr($base, 0, 30), '._-');
    if (strlen($base) < 3) {
        $base = 'inklet-user';
    }
    $candidate = $base;
    $suffix = 2;
    do {
        $query = $pdo->prepare('SELECT COUNT(*) FROM user_profiles WHERE username = ?');
        $query->execute([$candidate]);
        if ((int)$query->fetchColumn() === 0) {
            return $candidate;
        }
        $tail = '-' . $suffix++;
        $candidate = substr($base, 0, 30 - strlen($tail)) . $tail;
    } while (true);
}