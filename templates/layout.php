<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= \Inklet\Core\Security::e($title ?? setting('service_name','Inklet')) ?></title>
<meta name="color-scheme" content="light dark">
<style>
:root{font-family:ui-serif,Georgia,serif;color:#252525;background:#faf9f6;line-height:1.7}*{box-sizing:border-box}body{margin:0}a{color:#315f56;text-decoration-thickness:1px;text-underline-offset:3px}header,main,footer{max-width:760px;margin:auto;padding:1.25rem}header{display:flex;justify-content:space-between;border-bottom:1px solid #ddd}header a{text-decoration:none}h1,h2{line-height:1.2}h1{font-size:clamp(2rem,6vw,3rem)}article{margin:2.5rem 0}input,textarea,select{width:100%;padding:.75rem;border:1px solid #bbb;border-radius:5px;background:transparent;color:inherit;font:inherit;margin:.25rem 0 1rem}textarea{min-height:320px}button,.button{border:0;border-radius:5px;background:#315f56;color:white;padding:.7rem 1rem;font:inherit;cursor:pointer}small,.muted{color:#777}nav{display:flex;gap:1rem;align-items:center}pre,code{font-family:ui-monospace,monospace}pre{overflow:auto;background:#eee;padding:1rem} .error{color:#a22}.post-body img{max-width:100%}.post-body{overflow-wrap:anywhere}footer{border-top:1px solid #ddd;margin-top:4rem;color:#777}
@media(prefers-color-scheme:dark){:root{color:#e8e5df;background:#171918}a{color:#9bc9bb}input,textarea,select{border-color:#555}pre{background:#242827}header,footer{border-color:#444}}
</style>
<?= $head_code ?? '' ?>
<style id="admin-custom-css"><?= setting('admin_css', '') ?></style>
<?= setting('admin_head_code', '') ?>
</head><body>
<header><a href="/"><strong><?= \Inklet\Core\Security::e(setting('service_name','Inklet')) ?></strong></a><nav>
<?php if(empty($setup)): ?>
<?php if(!empty($_SESSION['user_id'])): ?><a href="/dashboard">Dashboard</a><?php else: ?><a href="/login">Anmelden</a><a href="/register">Registrieren</a><?php endif; ?>
<?php if(!empty($_SESSION['user_id'])): ?><a href="/settings">Einstellungen</a><?php endif; ?>
<?php endif; ?>
</nav></header>
<main><?php require __DIR__ . '/' . $name . '.php'; ?></main>
<footer>Mit Inklet veröffentlicht · <a href="/">Startseite</a></footer>
<?= $footer_code ?? '' ?>
<?= setting('admin_footer_code', '') ?>
</body></html>