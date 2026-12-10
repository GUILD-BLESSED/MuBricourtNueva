<?php
declare(strict_types=1);

/**
 * Sistema de Noticias estilo MuCore (PHP 8.x)
 * Soporta creación, edición, fijado (sticky), categorías y vista pública.
 */

function getNewsStorePath(array $siteConfig): string
{
    $path = (string)($siteConfig['news_storage'] ?? (__DIR__ . '/data/mucore_news.json'));
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    if (!file_exists($path)) {
        $initial = [
            [
                'id'         => 'news_init_1',
                'title'      => 'Bienvenido a MuBricourt - Sistema de Noticias MuCore',
                'category'   => 'Anuncio',
                'tag'        => 'SEASON 12',
                'author'     => 'Admin',
                'pinned'     => true,
                'summary'    => 'Portal actualizado a PHP 8.x + PDO con gestión de noticias moderna estilo MuCore.',
                'content'    => "<p>¡Hola comunidad! Hemos modernizado la base del portal a <strong>PHP 8.x + PDO</strong> y renovado el gestor de noticias al estilo <strong>MuCore</strong>.</p><p>Desde aquí podrás publicar avisos de eventos, mantenimientos programados y notas de parche con etiquetas y noticias fijadas.</p>",
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ],
        ];
        file_put_contents($path, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    return $path;
}

function loadNewsItems(array $siteConfig): array
{
    $path = getNewsStorePath($siteConfig);
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    usort($decoded, static function (array $a, array $b): int {
        $pinA = !empty($a['pinned']) ? 1 : 0;
        $pinB = !empty($b['pinned']) ? 1 : 0;
        if ($pinA !== $pinB) {
            return $pinB <=> $pinA;
        }
        return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
    });

    return $decoded;
}

function saveNewsItems(array $siteConfig, array $items): bool
{
    $path = getNewsStorePath($siteConfig);
    return file_put_contents($path, json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
}

function createNewsItem(array $siteConfig, array $input): array
{
    $items = loadNewsItems($siteConfig);
    $now = date('Y-m-d H:i:s');
    $newItem = [
        'id'         => 'news_' . bin2hex(random_bytes(6)),
        'title'      => trim((string)($input['title'] ?? 'Sin título')),
        'category'   => trim((string)($input['category'] ?? 'Anuncio')),
        'tag'        => strtoupper(trim((string)($input['tag'] ?? 'NEWS'))),
        'author'     => trim((string)($input['author'] ?? 'Admin')),
        'pinned'     => !empty($input['pinned']),
        'summary'    => trim((string)($input['summary'] ?? '')),
        'content'    => (string)($input['content'] ?? ''),
        'created_at' => $now,
        'updated_at' => $now,
    ];
    array_unshift($items, $newItem);
    saveNewsItems($siteConfig, $items);
    return $newItem;
}

function deleteNewsItem(array $siteConfig, string $id): bool
{
    $items = loadNewsItems($siteConfig);
    $filtered = array_values(array_filter($items, static fn(array $item): bool => (string)($item['id'] ?? '') !== $id));
    if (count($filtered) === count($items)) {
        return false;
    }
    return saveNewsItems($siteConfig, $filtered);
}
