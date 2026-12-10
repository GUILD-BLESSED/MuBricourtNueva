<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/engine/security.php';
require_once __DIR__ . '/engine/portal.php';
require_once __DIR__ . '/engine/admin.php';
startSecureSession();

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfToken();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'login') {
        if (authenticateAdmin(
            trim((string)($_POST['username'] ?? '')),
            (string)($_POST['password'] ?? ''),
            $siteConfig
        )) {
            $message = 'Sesión iniciada.';
        } else {
            $error = 'Credenciales administrativas incorrectas o sin configurar.';
        }
    } elseif ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        $message = 'Sesión cerrada.';
    } elseif (!isAdminAuthenticated()) {
        http_response_code(401);
        $error = 'Inicia sesión para administrar el portal.';
    } else {
        try {
            if ($action === 'create_shop_item') {
                createShopItem(getDbConnection(), $_POST, $_FILES['item_image'] ?? []);
                $message = 'Objeto añadido a la tienda.';
            } elseif ($action === 'toggle_shop_item') {
                setShopItemStatus(
                    getDbConnection(),
                    (int)($_POST['item_type'] ?? -1),
                    (int)($_POST['item_index'] ?? -1),
                    (int)($_POST['item_pay'] ?? -1),
                    (int)($_POST['active'] ?? 0) === 1
                );
                $message = 'Disponibilidad del objeto actualizada.';
            } elseif ($action === 'create_raffle') {
                createRaffle(getDbConnection(), $_POST);
                $message = 'Rifa creada y activada.';
            }
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
    }
}

$shopItems = isAdminAuthenticated() ? getAdminShopItems(getDbConnection()) : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administración — <?= htmlspecialchars($siteConfig['site_name'], ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body { max-width: 1050px; margin: auto; padding: 20px; font-family: system-ui, sans-serif; background: #10131a; color: #e8ecf4; }
        section { background: #161b26; border: 1px solid #273043; border-radius: 8px; padding: 18px; margin: 16px 0; }
        input, select, button { box-sizing: border-box; padding: 9px; margin: 5px 0 12px; }
        input, select { width: 100%; }
        button { cursor: pointer; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
        .message { color: #86efac; } .error { color: #fca5a5; }
        table { width: 100%; border-collapse: collapse; } td, th { text-align: left; padding: 8px; border-bottom: 1px solid #273043; }
        a { color: #93c5fd; }
    </style>
</head>
<body>
    <a href="index.php">← Volver al portal</a> · <a href="newsmaker.php">Administrar noticias</a>
    <h1>Panel de administración</h1>
    <?php if ($message !== ''): ?><p class="message"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>

    <?php if (!isAdminAuthenticated()): ?>
        <section>
            <h2>Iniciar sesión</h2>
            <form method="post">
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <label for="username">Usuario administrador</label>
                <input id="username" name="username" autocomplete="username" required>
                <label for="password">Contraseña</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <button type="submit">Ingresar</button>
            </form>
        </section>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Cerrar sesión administrativa</button>
        </form>

        <section>
            <h2>Agregar objeto a la tienda</h2>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="create_shop_item">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <div class="grid">
                    <label>Categoría (0-15)<input type="number" name="item_type" min="0" max="15" required></label>
                    <label>Índice<input type="number" name="item_index" min="0" max="255" required></label>
                    <label>Nombre<input name="item_name" maxlength="30" required></label>
                    <label>Ancho (casillas)<input type="number" name="item_x" min="1" max="8" required></label>
                    <label>Alto (casillas)<input type="number" name="item_y" min="1" max="15" required></label>
                    <label>Nivel máximo (0-15)<input type="number" name="item_lvl" min="0" max="15" value="0" required></label>
                    <label>Opción (0-28)<input type="number" name="item_opc" min="0" max="28" step="4" value="0"></label>
                    <label>Excellent (0-5)<input type="number" name="item_exc" min="0" max="5" value="0"></label>
                    <label>Precio<input type="number" name="item_price" min="0" required></label>
                    <label>Moneda
                        <select name="item_pay">
                            <option value="0">Créditos</option><option value="1">PC Points</option>
                            <option value="2">Zen + Resets</option><option value="3">Resets + Master Resets</option>
                            <option value="4">Intercambio</option>
                        </select>
                    </label>
                    <label>Durabilidad<input type="number" name="item_dur" min="0" max="255" value="255"></label>
                    <label>Máx. sockets<input type="number" name="item_num_soc" min="0" max="5" value="0"></label>
                    <label>Ancient (0-3)<input type="number" name="item_anc" min="0" max="3" value="0"></label>
                    <label>Clase requerida
                        <select name="item_req_class">
                            <option value="999">Cualquiera</option><option value="0">Dark Wizard</option>
                            <option value="16">Dark Knight</option><option value="32">Fairy Elf</option>
                            <option value="48">Magic Gladiator</option><option value="64">Dark Lord</option>
                            <option value="80">Summoner</option>
                        </select>
                    </label>
                    <label>Imagen (GIF/PNG/JPEG, máx. 128×128)
                        <input type="file" name="item_image" accept="image/gif,image/png,image/jpeg" required>
                    </label>
                </div>
                <label><input type="checkbox" name="item_luck" value="1"> Luck</label>
                <label><input type="checkbox" name="item_skill" value="1"> Skill</label>
                <label><input type="checkbox" name="item_380" value="1"> Opción 380</label>
                <label><input type="checkbox" name="item_harmony" value="1"> Harmony</label>
                <label><input type="checkbox" name="item_soc" value="1"> Tiene sockets</label>
                <label><input type="checkbox" name="active" value="1" checked> Publicar en tienda</label>
                <button type="submit">Guardar objeto</button>
            </form>
        </section>

        <section>
            <h2>Crear rifa</h2>
            <form method="post">
                <input type="hidden" name="action" value="create_raffle">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <label>Nombre<input name="name" maxlength="100" required></label>
                <label>Fecha y hora<input type="datetime-local" name="date" required></label>
                <label>Cantidad de tickets<input type="number" name="tickets" min="1" max="100000" required></label>
                <label>Tipo de premio
                    <select name="type">
                        <option value="1">Créditos</option><option value="2">PC Points</option>
                        <option value="3">Set</option><option value="4">Objeto</option>
                    </select>
                </label>
                <label>Descripción del premio<input name="prize" maxlength="500" required></label>
                <button type="submit">Crear rifa</button>
            </form>
        </section>

        <section>
            <h2>Objetos registrados en tienda</h2>
            <table><thead><tr><th>Tipo</th><th>Índice</th><th>Objeto</th><th>Precio</th><th>Moneda</th><th>Estado</th><th></th></tr></thead><tbody>
            <?php foreach ($shopItems as $item): ?>
                <tr>
                    <td><?= (int)$item['item_type'] ?></td><td><?= (int)$item['item_index'] ?></td>
                    <td><?= htmlspecialchars((string)$item['item_name'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= (int)$item['item_price'] ?></td><td><?= (int)$item['item_pay'] ?></td>
                    <td><?= (int)$item['item_in_store'] === 1 ? 'Publicado' : 'Oculto' ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="action" value="toggle_shop_item">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="item_type" value="<?= (int)$item['item_type'] ?>">
                            <input type="hidden" name="item_index" value="<?= (int)$item['item_index'] ?>">
                            <input type="hidden" name="item_pay" value="<?= (int)$item['item_pay'] ?>">
                            <input type="hidden" name="active" value="<?= (int)$item['item_in_store'] === 1 ? 0 : 1 ?>">
                            <button type="submit"><?= (int)$item['item_in_store'] === 1 ? 'Ocultar' : 'Publicar' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        </section>
    <?php endif; ?>
</body>
</html>
