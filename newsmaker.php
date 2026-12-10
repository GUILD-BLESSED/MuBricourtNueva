<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/engine/security.php';
require_once __DIR__ . '/news/mucore_news.php';
startSecureSession();

$statusMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'create');

    if ($action === 'login') {
        requireValidCsrfToken();
        if (authenticateAdmin(
            trim((string)($_POST['username'] ?? '')),
            (string)($_POST['password'] ?? ''),
            $siteConfig
        )) {
            $statusMessage = 'Sesión iniciada.';
        } else {
            $errorMessage = 'Usuario o contraseña incorrectos, o faltan credenciales de administrador.';
        }
    } elseif ($action === 'logout') {
        requireValidCsrfToken();
        $_SESSION = [];
        session_regenerate_id(true);
        $statusMessage = 'Sesión cerrada.';
    } elseif (!isAdminAuthenticated()) {
        http_response_code(401);
        $errorMessage = 'Debes iniciar sesión para administrar las noticias.';
    } else {
        requireValidCsrfToken();
        if ($action === 'create') {
            $title = trim((string)($_POST['title'] ?? ''));
            $content = trim((string)($_POST['content'] ?? ''));
            if ($title === '' || $content === '') {
                $errorMessage = 'El título y el contenido de la noticia son obligatorios.';
            } else {
                try {
                    createNewsItem($siteConfig, array_merge($_POST, [
                        'author' => (string)$siteConfig['admin_panel_user'],
                    ]));
                    $statusMessage = 'Noticia publicada correctamente en el sistema estilo MuCore.';
                } catch (InvalidArgumentException $error) {
                    $errorMessage = $error->getMessage();
                }
            }
        } elseif ($action === 'delete') {
            $id = trim((string)($_POST['id'] ?? ''));
            if ($id !== '' && deleteNewsItem($siteConfig, $id)) {
                $statusMessage = 'Noticia eliminada.';
            } else {
                $errorMessage = 'No se pudo eliminar la noticia.';
            }
        }
    }
}

$newsList = isAdminAuthenticated() ? loadNewsItems($siteConfig) : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>News Maker (Estilo MuCore) - <?= htmlspecialchars($siteConfig['site_name'], ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body { font-family: Arial, sans-serif; background: #10131a; color: #e8ecf4; margin: 0; padding: 20px; }
        .container { max-width: 960px; margin: 0 auto; }
        .card { background: #161b26; border: 1px solid #273043; border-radius: 8px; padding: 18px; margin-bottom: 20px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        label { display: block; font-size: 13px; margin-bottom: 6px; color: #cbd5e1; }
        input[type="text"], select, textarea { width: 100%; box-sizing: border-box; background: #0f131c; border: 1px solid #2e384d; color: #fff; padding: 9px 11px; border-radius: 6px; margin-bottom: 12px; }
        textarea { min-height: 150px; }
        .toolbar { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
        .toolbar button, .btn { background: #222b3d; color: #fff; border: 1px solid #374563; padding: 7px 12px; border-radius: 6px; cursor: pointer; font-size: 13px; text-decoration: none; }
        .btn-primary { background: #2563eb; border-color: #3b82f6; }
        .btn-danger { background: #991b1b; border-color: #dc2626; }
        .alert-ok { background: #14532d; color: #bbf7d0; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; }
        .alert-err { background: #7f1d1d; color: #fecaca; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #273043; padding: 10px; text-align: left; font-size: 14px; }
    </style>
</head>
<body>
<div class="container">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
        <h1>Gestor de Noticias — Estilo MuCore</h1>
        <a class="btn" href="news.php">Ver Noticias Públicas</a>
    </div>

    <?php if ($statusMessage !== ''): ?>
        <div class="alert-ok"><?= htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($errorMessage !== ''): ?>
        <div class="alert-err"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (!isAdminAuthenticated()): ?>
    <div class="card">
        <h2>Acceso de administración</h2>
        <form method="post">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <label for="username">Usuario</label>
            <input id="username" type="text" name="username" autocomplete="username" required>
            <label for="password">Contraseña</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
            <button class="btn btn-primary" type="submit">Iniciar sesión</button>
        </form>
    </div>
    <?php else: ?>
    <form method="post" style="margin-bottom:16px;">
        <input type="hidden" name="action" value="logout">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
        <button class="btn" type="submit">Cerrar sesión</button>
    </form>

    <div class="card">
        <h2>Publicar Nueva Noticia</h2>
        <form method="post">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="grid">
                <div>
                    <label for="title">Título</label>
                    <input id="title" type="text" name="title" required placeholder="Ej: Evento Doble EXP este fin de semana">
                </div>
                <div>
                    <label for="category">Categoría</label>
                    <select id="category" name="category">
                        <option value="Anuncio">Anuncio</option>
                        <option value="Evento">Evento</option>
                        <option value="Actualización">Actualización</option>
                        <option value="Mantenimiento">Mantenimiento</option>
                    </select>
                </div>
                <div>
                    <label for="tag">Etiqueta / Prefijo</label>
                    <input id="tag" type="text" name="tag" value="SEASON 6 EPISODE 3" placeholder="Ej: EVENTO, PATCH, PVP">
                </div>
            </div>

            <label for="summary">Resumen corto (opcional)</label>
            <input id="summary" type="text" name="summary" placeholder="Breve descripción mostrada en el listado">

            <label for="content">Contenido (se permiten párrafos y formato básico)</label>
            <div class="toolbar">
                <button type="button" onclick="wrapTag('<strong>', '</strong>')">Negrita</button>
                <button type="button" onclick="wrapTag('<em>', '</em>')">Cursiva</button>
                <button type="button" onclick="wrapTag('<p>', '</p>')">Párrafo</button>
                <button type="button" onclick="wrapTag('<ul><li>', '</li></ul>')">Lista</button>
                <button type="button" onclick="wrapTag('<blockquote>', '</blockquote>')">Cita</button>
            </div>
            <textarea id="content" name="content" required placeholder="Escribe los detalles de la noticia..."></textarea>

            <label style="display:flex; align-items:center; gap:8px; margin-bottom:14px;">
                <input type="checkbox" name="pinned" value="1">
                Fijar noticia en la parte superior
            </label>

            <button class="btn btn-primary" type="submit">Publicar Noticia</button>
        </form>
    </div>

    <div class="card">
        <h2>Noticias Publicadas (<?= count($newsList) ?>)</h2>
        <table>
            <thead>
                <tr>
                    <th>Título</th>
                    <th>Categoría</th>
                    <th>Etiqueta</th>
                    <th>Fecha</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($newsList as $row): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$row['title'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)$row['category'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)$row['tag'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)$row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                        <form method="post" style="display:inline;" onsubmit="return confirm('¿Eliminar esta noticia?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id" value="<?= htmlspecialchars((string)$row['id'], ENT_QUOTES, 'UTF-8') ?>">
                            <button class="btn btn-danger" type="submit">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<script>
function wrapTag(openTag, closeTag) {
    const area = document.getElementById('content');
    const start = area.selectionStart || 0;
    const end = area.selectionEnd || 0;
    const selected = area.value.substring(start, end);
    const replacement = openTag + selected + closeTag;
    area.value = area.value.substring(0, start) + replacement + area.value.substring(end);
    area.focus();
}
</script>
</body>
</html>
