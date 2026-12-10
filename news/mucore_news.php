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
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('No se pudo crear el directorio de noticias.');
    }
    if (!file_exists($path)) {
        $initial = [
            [
                'id'         => 'news_init_1',
                'title'      => 'Bienvenido a MuBricourt - Sistema de Noticias MuCore',
                'category'   => 'Anuncio',
                'tag'        => 'SEASON 6 EPISODE 3',
                'author'     => 'Admin',
                'pinned'     => true,
                'summary'    => 'Portal actualizado a PHP 8.x + PDO con gestión de noticias moderna estilo MuCore.',
                'content'    => "<p>¡Hola comunidad! Hemos modernizado la base del portal a <strong>PHP 8.x + PDO</strong> y renovado el gestor de noticias al estilo <strong>MuCore</strong>.</p><p>Desde aquí podrás publicar avisos de eventos, mantenimientos programados y notas de parche con etiquetas y noticias fijadas.</p>",
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ],
        ];
        $json = json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo inicializar el archivo de noticias.');
        }
    }
    return $path;
}

function loadNewsItems(array $siteConfig): array
{
    $path = getNewsStorePath($siteConfig);
    $raw = file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException('No se pudo leer el archivo de noticias.');
    }
    if (trim($raw) === '') {
        throw new RuntimeException('El archivo de noticias está vacío.');
    }
    $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new UnexpectedValueException('El archivo de noticias no contiene una lista válida.');
    }

    foreach ($decoded as &$item) {
        if (!is_array($item)) {
            throw new UnexpectedValueException('El archivo de noticias contiene una entrada no válida.');
        }
        if (isset($item['content'])) {
            $item['content'] = sanitizeNewsHtml((string)$item['content']);
        }
    }
    unset($item);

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
    $json = json_encode(
        array_values($items),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    return file_put_contents($path, $json, LOCK_EX) !== false;
}

function createNewsItem(array $siteConfig, array $input): array
{
    $items = loadNewsItems($siteConfig);
    $now = date('Y-m-d H:i:s');
    $title = trim((string)($input['title'] ?? ''));
    $category = trim((string)($input['category'] ?? 'Anuncio'));
    $summary = trim((string)($input['summary'] ?? ''));
    $content = (string)($input['content'] ?? '');
    if ($title === '' || mb_strlen($title, 'UTF-8') > 150) {
        throw new InvalidArgumentException('El título es obligatorio y no puede superar 150 caracteres.');
    }
    if (!in_array($category, ['Anuncio', 'Evento', 'Actualización', 'Mantenimiento'], true)) {
        throw new InvalidArgumentException('La categoría de la noticia no es válida.');
    }
    if (mb_strlen($summary, 'UTF-8') > 300 || mb_strlen($content, 'UTF-8') > 20000) {
        throw new InvalidArgumentException('El resumen o el contenido supera el límite permitido.');
    }
    $newItem = [
        'id'         => 'news_' . bin2hex(random_bytes(6)),
        'title'      => $title,
        'category'   => $category,
        'tag'        => strtoupper(trim((string)($input['tag'] ?? 'NEWS'))),
        'author'     => trim((string)($input['author'] ?? 'Admin')),
        'pinned'     => !empty($input['pinned']),
        'summary'    => $summary,
        'content'    => sanitizeNewsHtml($content),
        'created_at' => $now,
        'updated_at' => $now,
    ];
    array_unshift($items, $newItem);
    if (!saveNewsItems($siteConfig, $items)) {
        throw new RuntimeException('No se pudo guardar la noticia.');
    }
    return $newItem;
}

function sanitizeNewsHtml(string $html): string
{
    if (!class_exists(DOMDocument::class)) {
        throw new RuntimeException('La extensión PHP DOM es necesaria para mostrar noticias seguras.');
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $allowedTags = ['div', 'p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'a', 'blockquote'];
    $root = $document->getElementsByTagName('div')->item(0);
    if (!$root instanceof DOMElement) {
        return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    $sanitizeNode = static function (DOMNode $node) use (&$sanitizeNode, $allowedTags): void {
        for ($child = $node->firstChild; $child !== null;) {
            $next = $child->nextSibling;
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (!in_array($tag, $allowedTags, true)) {
                    while ($child->firstChild !== null) {
                        $child->parentNode?->insertBefore($child->firstChild, $child);
                    }
                    $child->parentNode?->removeChild($child);
                } else {
                    foreach (iterator_to_array($child->attributes) as $attribute) {
                        $name = strtolower($attribute->name);
                        $value = trim($attribute->value);
                        $safeHref = $tag === 'a'
                            && $name === 'href'
                            && preg_match('~^(https?://|mailto:)~i', $value) === 1;
                        if (!$safeHref) {
                            $child->removeAttributeNode($attribute);
                        }
                    }
                    $sanitizeNode($child);
                }
            }
            $child = $next;
        }
    };
    $sanitizeNode($root);

    $result = '';
    foreach ($root->childNodes as $child) {
        $result .= $document->saveHTML($child);
    }
    return $result;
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
