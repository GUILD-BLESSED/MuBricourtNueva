<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/news/mucore_news.php';

$allNews = loadNewsItems($siteConfig);
$selectedCategory = trim((string)($_GET['category'] ?? 'Todas'));
$searchQuery = mb_strtolower(trim((string)($_GET['q'] ?? '')));

$categories = ['Todas', 'Anuncio', 'Evento', 'Actualización', 'Mantenimiento'];

$filteredNews = array_values(array_filter($allNews, static function (array $item) use ($selectedCategory, $searchQuery): bool {
    if ($selectedCategory !== '' && $selectedCategory !== 'Todas') {
        if (strcasecmp((string)($item['category'] ?? ''), $selectedCategory) !== 0) {
            return false;
        }
    }
    if ($searchQuery !== '') {
        $haystack = mb_strtolower(
            (string)($item['title'] ?? '') . ' ' .
            (string)($item['summary'] ?? '') . ' ' .
            (string)($item['content'] ?? '') . ' ' .
            (string)($item['tag'] ?? '')
        );
        if (!str_contains($haystack, $searchQuery)) {
            return false;
        }
    }
    return true;
}));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Noticias - <?= htmlspecialchars($siteConfig['site_name'], ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body { font-family: Arial, sans-serif; background: #10131a; color: #e8ecf4; margin: 0; padding: 20px; }
        .container { max-width: 920px; margin: 0 auto; }
        .topbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 20px; }
        .filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
        .filters a, .filters button, .btn { background: #1c2230; color: #e8ecf4; border: 1px solid #2e384d; padding: 8px 12px; border-radius: 6px; text-decoration: none; cursor: pointer; font-size: 14px; }
        .filters a.active, .btn-primary { background: #2563eb; border-color: #3b82f6; color: #fff; }
        .news-card { background: #161b26; border: 1px solid #273043; border-radius: 8px; padding: 16px; margin-bottom: 14px; }
        .news-header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; background: #263248; color: #93c5fd; }
        .badge-pinned { background: #78350f; color: #fde68a; }
        .meta { font-size: 12px; color: #9aa6bd; margin-bottom: 10px; }
        .search-form { display: flex; gap: 8px; flex-wrap: wrap; }
        .search-form input { background: #161b26; border: 1px solid #2e384d; color: #fff; padding: 8px 12px; border-radius: 6px; }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <h1><?= htmlspecialchars($siteConfig['site_name'], ENT_QUOTES, 'UTF-8') ?> — Noticias</h1>
        <a class="btn btn-primary" href="newsmaker.php">+ Crear / Gestionar Noticias (Estilo MuCore)</a>
    </div>

    <div class="filters">
        <?php foreach ($categories as $cat): ?>
            <?php $activeClass = strcasecmp($selectedCategory, $cat) === 0 ? 'active' : ''; ?>
            <a class="<?= $activeClass ?>" href="?category=<?= urlencode($cat) ?>&q=<?= urlencode($searchQuery) ?>">
                <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>

    <form class="search-form" method="get" style="margin-bottom: 20px;">
        <input type="hidden" name="category" value="<?= htmlspecialchars($selectedCategory, ENT_QUOTES, 'UTF-8') ?>">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>" placeholder="Buscar noticia o etiqueta...">
        <button class="btn" type="submit">Buscar</button>
    </form>

    <?php if (empty($filteredNews)): ?>
        <div class="news-card">No se encontraron noticias con los filtros seleccionados.</div>
    <?php else: ?>
        <?php foreach ($filteredNews as $news): ?>
            <article class="news-card">
                <div class="news-header">
                    <h2 style="margin: 0; font-size: 19px;"><?= htmlspecialchars((string)$news['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                    <div>
                        <?php if (!empty($news['pinned'])): ?>
                            <span class="badge badge-pinned">FIJADA</span>
                        <?php endif; ?>
                        <span class="badge"><?= htmlspecialchars((string)$news['category'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (!empty($news['tag'])): ?>
                            <span class="badge"><?= htmlspecialchars((string)$news['tag'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="meta">
                    Por <strong><?= htmlspecialchars((string)$news['author'], ENT_QUOTES, 'UTF-8') ?></strong> · <?= htmlspecialchars((string)$news['created_at'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <?php if (!empty($news['summary'])): ?>
                    <p style="margin-top: 0; color: #cbd5e1;"><?= htmlspecialchars((string)$news['summary'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <div><?= (string)$news['content'] ?></div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>
