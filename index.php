<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/engine/security.php';
require_once __DIR__ . '/engine/portal.php';
require_once __DIR__ . '/engine/coins.php';
require_once __DIR__ . '/news/mucore_news.php';

startSecureSession();

function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$page = (string)($_GET['page'] ?? 'home');
$allowedPages = ['home', 'login', 'register', 'account', 'rankings', 'guilds', 'webshop', 'chat', 'raffles'];
if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    $page = 'home';
}

$statusMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrfToken();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'login') {
        $account = trim((string)($_POST['account'] ?? ''));
        if (authenticateGameAccount(getDbConnection(), $account, (string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['game_account'] = $account;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ?page=account');
            exit;
        }
        $errorMessage = 'La cuenta o la contraseña no son correctas.';
        $page = 'login';
    } elseif ($action === 'register') {
        try {
            registerGameAccount(getDbConnection(), $_POST);
            $statusMessage = 'Cuenta creada. Ya puedes iniciar sesión.';
            $page = 'login';
        } catch (InvalidArgumentException $error) {
            $errorMessage = $error->getMessage();
            $page = 'register';
        }
    } elseif ($action === 'chat_message') {
        $account = (string)($_SESSION['game_account'] ?? '');
        if ($account === '') {
            http_response_code(401);
            $errorMessage = 'Inicia sesión para participar en el chat.';
            $page = 'login';
        } elseif (time() - (int)($_SESSION['chat_last_message'] ?? 0) < 3) {
            $errorMessage = 'Espera unos segundos antes de enviar otro mensaje.';
            $page = 'chat';
        } else {
            addChatMessage(
                getDbConnection(),
                $account,
                (string)($_POST['message'] ?? ''),
                (string)($_SERVER['REMOTE_ADDR'] ?? '')
            );
            $_SESSION['chat_last_message'] = time();
            $statusMessage = 'Mensaje enviado.';
            $page = 'chat';
        }
    } elseif ($action === 'buy_raffle_ticket') {
        $account = (string)($_SESSION['game_account'] ?? '');
        $raffleId = filter_var($_POST['raffle_id'] ?? null, FILTER_VALIDATE_INT);
        $paymentType = filter_var($_POST['payment_type'] ?? null, FILTER_VALIDATE_INT);
        if ($account === '') {
            http_response_code(401);
            $errorMessage = 'Inicia sesión para comprar un ticket.';
            $page = 'login';
        } elseif ($raffleId === false || $paymentType === false) {
            $errorMessage = 'La rifa o el método de pago no son válidos.';
            $page = 'raffles';
        } else {
            try {
                $ticket = buyRaffleTicket(getDbConnection(), $account, $raffleId, $paymentType);
                $statusMessage = "Ticket #{$ticket} registrado correctamente.";
            } catch (InvalidArgumentException $error) {
                $errorMessage = $error->getMessage();
            }
            $page = 'raffles';
        }
    } elseif (in_array($action, [
        'reset', 'master_reset', 'allocate_points', 'delete_character',
        'change_class', 'free_vip', 'clear_warehouse', 'clear_inventory', 'add_skill',
    ], true)) {
        $account = (string)($_SESSION['game_account'] ?? '');
        if ($account === '') {
            http_response_code(401);
            $errorMessage = 'Inicia sesión para administrar tus personajes.';
            $page = 'login';
        } else {
            try {
                if ($action === 'add_skill') {
                    addCharacterSkill(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? '')),
                        (string)($_POST['skill'] ?? '')
                    );
                    $statusMessage = 'Habilidad agregada correctamente.';
                } elseif ($action === 'allocate_points') {
                    allocateCharacterPoints(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? '')),
                        (string)($_POST['stat'] ?? ''),
                        filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT) ?: 0
                    );
                    $statusMessage = 'Puntos asignados correctamente.';
                } elseif ($action === 'delete_character') {
                    deleteCharacter(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? ''))
                    );
                    $statusMessage = 'Personaje eliminado.';
                } elseif ($action === 'change_class') {
                    changeCharacterClass(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? '')),
                        filter_var($_POST['class'] ?? null, FILTER_VALIDATE_INT) ?: -1
                    );
                    $statusMessage = 'Clase del personaje actualizada.';
                } elseif ($action === 'free_vip') {
                    grantFreeVip(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? ''))
                    );
                    $statusMessage = 'VIP gratuito activado durante 90 días.';
                } elseif ($action === 'clear_warehouse') {
                    clearWarehouse(getDbConnection(), $account);
                    $statusMessage = 'Almacén vaciado.';
                } elseif ($action === 'clear_inventory') {
                    clearCharacterInventory(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? ''))
                    );
                    $statusMessage = 'Inventario del personaje vaciado.';
                } else {
                    $count = resetCharacter(
                        getDbConnection(),
                        $account,
                        trim((string)($_POST['character'] ?? '')),
                        $action === 'master_reset'
                    );
                    $statusMessage = $action === 'master_reset'
                        ? "Master reset realizado. Total: {$count}."
                        : "Reset realizado. Total: {$count}.";
                }
                $page = 'account';
            } catch (InvalidArgumentException $error) {
                $errorMessage = $error->getMessage();
                $page = 'account';
            }
        }
    } elseif ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        $statusMessage = 'Sesión cerrada.';
        $page = 'home';
    }
}

if ($page === 'account' && empty($_SESSION['game_account'])) {
    $page = 'login';
}
if ($page === 'webshop' && empty($_SESSION['game_account'])) {
    $page = 'login';
}

$pdo = getDbConnection();
$summary = getPortalSummary($pdo);
$rankingClass = filter_input(INPUT_GET, 'class', FILTER_VALIDATE_INT);
$rankingClass = $rankingClass === false ? null : $rankingClass;
$topCharacters = getTopCharacters($pdo, 10);
$rankedCharacters = getTopCharacters($pdo, 100, $page === 'rankings' ? $rankingClass : null);
$topGuilds = getTopGuilds($pdo, 10);
$accountCoins = !empty($_SESSION['game_account'])
    ? getAccountCoins($pdo, (string)$_SESSION['game_account'], $muCoinsConfig)
    : [];
$characters = !empty($_SESSION['game_account'])
    ? getCharacterDetails($pdo, (string)$_SESSION['game_account'])
    : [];
$characterSkillOptions = [];
if ($page === 'account' && !empty($_SESSION['game_account'])) {
    foreach ($characters as $character) {
        $characterSkillOptions[$character['Name']] = getCharacterSkillOptions(
            $pdo,
            (string)$_SESSION['game_account'],
            (string)$character['Name']
        );
    }
}
$accountProfile = !empty($_SESSION['game_account'])
    ? getAccountProfile($pdo, (string)$_SESSION['game_account'])
    : [];
$warehouse = !empty($_SESSION['game_account'])
    ? getWarehouse($pdo, (string)$_SESSION['game_account'])
    : null;
$selectedCharacter = trim((string)($_GET['character'] ?? ''));
$characterInventory = !empty($_SESSION['game_account']) && $selectedCharacter !== ''
    ? getCharacterInventory($pdo, (string)$_SESSION['game_account'], $selectedCharacter)
    : null;
$shopCategory = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT);
$shopItems = $page === 'webshop' && $shopCategory !== null && $shopCategory !== false
    ? getShopItems($pdo, $shopCategory)
    : [];
$newsItems = array_slice(loadNewsItems($siteConfig), 0, (int)$siteConfig['news_per_page']);
$chatMessages = $page === 'chat' ? getChatMessages($pdo) : [];
$raffles = $page === 'raffles' ? getActiveRaffles($pdo) : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($siteConfig['site_name']) ?></title>
    <style>
        :root { color-scheme: dark; font-family: system-ui, sans-serif; background: #10131a; color: #e8ecf4; }
        body { margin: 0; }
        a { color: #93c5fd; }
        header, main { max-width: 1080px; margin: auto; padding: 18px; }
        header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; }
        nav { display: flex; flex-wrap: wrap; gap: 12px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; }
        .card { background: #161b26; border: 1px solid #273043; border-radius: 8px; padding: 16px; margin-bottom: 14px; }
        .alert { padding: 12px; border-radius: 6px; margin-bottom: 14px; }
        .ok { background: #14532d; } .error { background: #7f1d1d; }
        input, select, button { box-sizing: border-box; width: 100%; padding: 10px; margin: 6px 0 12px; }
        button { cursor: pointer; background: #2563eb; border: 0; border-radius: 5px; color: white; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 9px; border-bottom: 1px solid #273043; text-align: left; }
        .muted { color: #9aa6bd; }
    </style>
</head>
<body>
<header>
    <a href="?page=home"><strong><?= h($siteConfig['site_name']) ?></strong></a>
    <nav>
        <a href="?page=home">Inicio</a>
        <a href="?page=rankings">Personajes</a>
        <a href="?page=guilds">Guilds</a>
        <a href="?page=webshop">Tienda</a>
        <a href="?page=chat">Chat</a>
        <a href="?page=raffles">Rifas</a>
        <a href="news.php">Noticias</a>
        <a href="admin.php">Administración</a>
        <?php if (!empty($_SESSION['game_account'])): ?>
            <a href="?page=account">Mi cuenta</a>
            <form method="post" style="margin:0;">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <button type="submit" style="width:auto;margin:0;padding:4px 8px;">Cerrar sesión</button>
            </form>
        <?php else: ?>
            <a href="?page=login">Ingresar</a>
            <a href="?page=register">Crear cuenta</a>
        <?php endif; ?>
    </nav>
</header>
<main>
    <?php if ($statusMessage !== ''): ?><div class="alert ok"><?= h($statusMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage !== ''): ?><div class="alert error"><?= h($errorMessage) ?></div><?php endif; ?>

    <?php if ($page === 'home'): ?>
        <section class="grid">
            <div class="card"><strong>Jugadores registrados</strong><br><?= $summary['users'] ?></div>
            <div class="card"><strong>En línea</strong><br><?= $summary['online'] ?></div>
            <div class="card"><strong>Guilds</strong><br><?= $summary['guilds'] ?></div>
            <div class="card"><strong>Servidor de juego</strong><br><?= isGameServerOnline() ? 'En línea' : 'Fuera de línea' ?></div>
        </section>
        <section class="card">
            <h1><?= h($siteConfig['site_name']) ?> — Season 6 Episode 3</h1>
            <p class="muted">Portal de cuentas, rankings, tienda y noticias del servidor.</p>
        </section>
        <section class="card">
            <h2>Noticias</h2>
            <?php foreach ($newsItems as $news): ?>
                <article>
                    <h3><?= h($news['title'] ?? '') ?></h3>
                    <p class="muted"><?= h($news['category'] ?? '') ?> · <?= h($news['created_at'] ?? '') ?></p>
                    <p><?= h($news['summary'] ?? '') ?></p>
                    <div><?= (string)($news['content'] ?? '') ?></div>
                </article>
            <?php endforeach; ?>
            <a href="news.php">Todas las noticias</a>
        </section>
        <section class="card">
            <h2>Top personajes</h2>
            <?php renderCharacters($topCharacters); ?>
        </section>
    <?php elseif ($page === 'login'): ?>
        <section class="card">
            <h1>Ingresar</h1>
            <form method="post">
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <label for="account">Cuenta</label>
                <input id="account" name="account" maxlength="12" autocomplete="username" required>
                <label for="password">Contraseña</label>
                <input id="password" type="password" name="password" maxlength="12" autocomplete="current-password" required>
                <button type="submit">Ingresar</button>
            </form>
        </section>
    <?php elseif ($page === 'register'): ?>
        <section class="card">
            <h1>Crear cuenta</h1>
            <form method="post">
                <input type="hidden" name="action" value="register">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <label for="account">Cuenta (3-12 caracteres)</label>
                <input id="account" name="account" maxlength="12" autocomplete="username" required>
                <label for="password">Contraseña (4-12 caracteres)</label>
                <input id="password" type="password" name="password" maxlength="12" autocomplete="new-password" required>
                <label for="password_confirmation">Repetir contraseña</label>
                <input id="password_confirmation" type="password" name="password_confirmation" maxlength="12" autocomplete="new-password" required>
                <label for="email">Correo</label>
                <input id="email" type="email" name="email" maxlength="50" required>
                <label for="birthdate">Fecha de nacimiento</label>
                <input id="birthdate" type="date" name="birthdate" required>
                <label for="country">País</label>
                <input id="country" name="country" maxlength="40">
                <button type="submit">Crear cuenta</button>
            </form>
        </section>
    <?php elseif ($page === 'account'): ?>
        <section class="card">
            <h1>Mi cuenta: <?= h($_SESSION['game_account']) ?></h1>
            <p>Créditos: <?= (int)($accountCoins['credits'] ?? 0) ?></p>
            <p>Créditos especiales: <?= (int)($accountCoins['scredits'] ?? 0) ?></p>
            <p>Nivel VIP: <?= (int)($accountProfile['accountlevel'] ?? 0) ?> · Vence: <?= h($accountProfile['accountexpiredate'] ?? 'No aplica') ?></p>
            <h2>Almacén</h2>
            <?php if ($warehouse !== null): ?>
                <p>Zen: <?= (int)$warehouse['money'] ?></p>
                <p>Casillas ocupadas: <?= count($warehouse['slots']) ?></p>
                <?php if ($warehouse['slots'] !== []): ?>
                    <details><summary>Ver objetos del almacén</summary>
                        <ul>
                            <?php foreach ($warehouse['slots'] as $slot): ?>
                                <li>Casilla <?= (int)$slot['position'] ?>: <?= h($slot['name']) ?> (tipo <?= (int)$slot['type'] ?>, índice <?= (int)$slot['index'] ?>)</li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
                <form method="post" onsubmit="return confirm('Esto borrará todos los objetos del almacén. ¿Continuar?');">
                    <input type="hidden" name="action" value="clear_warehouse">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <button type="submit">Vaciar almacén</button>
                </form>
            <?php endif; ?>
            <h2>Personajes</h2>
            <?php if ($characters === []): ?>
                <p class="muted">No hay personajes asociados a esta cuenta.</p>
            <?php else: ?>
                <table><thead><tr><th>Nombre</th><th>Nivel</th><th>Resets</th><th>Master resets</th><th>Acciones</th></tr></thead><tbody>
                <?php foreach ($characters as $character): ?>
                    <tr>
                        <td><?= h($character['Name']) ?></td>
                        <td><?= (int)$character['cLevel'] ?></td>
                        <td><?= (int)$character['ResetCount'] ?></td>
                        <td><?= (int)$character['MasterResetCount'] ?></td>
                        <td>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="character" value="<?= h($character['Name']) ?>">
                                <input type="hidden" name="action" value="reset">
                                <button type="submit" onclick="return confirm('¿Realizar reset?')">Reset</button>
                            </form>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="character" value="<?= h($character['Name']) ?>">
                                <input type="hidden" name="action" value="master_reset">
                                <button type="submit" onclick="return confirm('¿Realizar master reset?')">Master reset</button>
                            </form>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="character" value="<?= h($character['Name']) ?>">
                                <input type="hidden" name="action" value="clear_inventory">
                                <button type="submit" onclick="return confirm('Esto borrará todo el inventario del personaje. ¿Continuar?')">Vaciar inventario</button>
                            </form>
                            <?php if (!empty($characterSkillOptions[$character['Name']])): ?>
                                <form method="post" style="display:inline-block;">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="character" value="<?= h($character['Name']) ?>">
                                    <input type="hidden" name="action" value="add_skill">
                                    <select name="skill" aria-label="Habilidad para <?= h($character['Name']) ?>" required>
                                        <?php foreach ($characterSkillOptions[$character['Name']] as $skill): ?>
                                            <option value="<?= h($skill['id']) ?>"><?= h($skill['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit">Agregar habilidad</button>
                                </form>
                            <?php endif; ?>
                            <?php if ((int)($accountProfile['accountlevel'] ?? 0) > 0): ?>
                                <form method="post" style="display:inline-block;">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="character" value="<?= h($character['Name']) ?>">
                                    <input type="hidden" name="action" value="delete_character">
                                    <button type="submit" onclick="return confirm('Esto eliminará el personaje permanentemente. ¿Continuar?')">Eliminar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
                <h3>Estado de personajes</h3>
                <table><thead><tr><th>Personaje</th><th>Clase</th><th>STR</th><th>AGI</th><th>VIT</th><th>ENE</th><th>Comando</th><th>PK</th><th>Ubicación</th><th>Zen</th></tr></thead><tbody>
                <?php foreach ($characters as $character): ?>
                    <tr>
                        <td><?= h($character['Name']) ?></td>
                        <td><?= (int)$character['Class'] ?></td>
                        <td><?= (int)$character['Strength'] ?></td>
                        <td><?= (int)$character['Dexterity'] ?></td>
                        <td><?= (int)$character['Vitality'] ?></td>
                        <td><?= (int)$character['Energy'] ?></td>
                        <td><?= (int)$character['Leadership'] ?></td>
                        <td><?= (int)$character['pklevel'] ?></td>
                        <td><?= (int)$character['MapNumber'] ?> (<?= (int)$character['MapPosX'] ?>, <?= (int)$character['MapPosY'] ?>)</td>
                        <td><?= (int)$character['Money'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
                <h3>Inventario por personaje</h3>
                <form method="get">
                    <input type="hidden" name="page" value="account">
                    <label for="inventory_character">Personaje</label>
                    <select id="inventory_character" name="character" required>
                        <?php foreach ($characters as $character): ?>
                            <option value="<?= h($character['Name']) ?>" <?= $selectedCharacter === $character['Name'] ? 'selected' : '' ?>><?= h($character['Name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Ver inventario</button>
                </form>
                <?php if ($characterInventory !== null): ?>
                    <p>Zen: <?= (int)$characterInventory['money'] ?> · Objetos: <?= count($characterInventory['slots']) ?></p>
                    <?php if ($characterInventory['slots'] !== []): ?>
                        <ul>
                            <?php foreach ($characterInventory['slots'] as $slot): ?>
                                <li>Casilla <?= (int)$slot['position'] ?>: <?= h($slot['name']) ?> (tipo <?= (int)$slot['type'] ?>, índice <?= (int)$slot['index'] ?>)</li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('Esto borrará todo el inventario del personaje. ¿Continuar?');">
                        <input type="hidden" name="action" value="clear_inventory">
                        <input type="hidden" name="character" value="<?= h($selectedCharacter) ?>">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <button type="submit">Vaciar este inventario</button>
                    </form>
                <?php endif; ?>
                <?php if ((int)($accountProfile['accountlevel'] ?? 0) > 0): ?>
                    <h3>Cambiar clase (VIP)</h3>
                    <form method="post">
                        <input type="hidden" name="action" value="change_class">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <label for="class_character">Personaje</label>
                        <select id="class_character" name="character" required>
                            <?php foreach ($characters as $character): ?>
                                <option value="<?= h($character['Name']) ?>"><?= h($character['Name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="new_class">Clase inicial</label>
                        <select id="new_class" name="class">
                            <option value="0">Dark Wizard</option>
                            <option value="16">Dark Knight</option>
                            <option value="32">Fairy Elf</option>
                            <option value="48">Magic Gladiator</option>
                            <option value="64">Dark Lord</option>
                            <option value="80">Summoner</option>
                        </select>
                        <button type="submit">Cambiar clase</button>
                    </form>
                <?php endif; ?>
                <h3>Activar VIP gratuito</h3>
                <p>Requiere 5.000 resets, 500 master resets, 2.000.000.000 Zen y 5 unidades de cada joya del requisito. La operación consume los recursos.</p>
                <form method="post" onsubmit="return confirm('Se consumirán resets, Zen y joyas para activar VIP. ¿Continuar?');">
                    <input type="hidden" name="action" value="free_vip">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <label for="vip_character">Personaje</label>
                    <select id="vip_character" name="character" required>
                        <?php foreach ($characters as $character): ?>
                            <option value="<?= h($character['Name']) ?>"><?= h($character['Name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" <?= (int)($accountProfile['accountlevel'] ?? 0) > 0 ? 'disabled' : '' ?>>Solicitar VIP 1</button>
                </form>
                <h3>Asignar puntos</h3>
                <form method="post">
                    <input type="hidden" name="action" value="allocate_points">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <label for="character">Personaje</label>
                    <select id="character" name="character" required>
                        <?php foreach ($characters as $character): ?>
                            <option value="<?= h($character['Name']) ?>"><?= h($character['Name']) ?> (<?= (int)$character['leveluppoint'] ?> puntos)</option>
                        <?php endforeach; ?>
                    </select>
                    <label for="stat">Atributo</label>
                    <select id="stat" name="stat" required>
                        <option value="strength">Fuerza</option>
                        <option value="dexterity">Agilidad</option>
                        <option value="vitality">Vitalidad</option>
                        <option value="energy">Energía</option>
                        <option value="command">Comando (Dark Lord)</option>
                    </select>
                    <label for="amount">Cantidad de puntos</label>
                    <input id="amount" type="number" name="amount" min="1" required>
                    <button type="submit">Asignar</button>
                </form>
                <?php foreach ($characters as $character): ?>
                    <p class="muted"><?= h($character['Name']) ?> — puntos disponibles: <?= (int)$character['leveluppoint'] ?></p>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php elseif ($page === 'rankings'): ?>
        <section class="card">
            <h1>Ranking de personajes</h1>
            <form method="get">
                <input type="hidden" name="page" value="rankings">
                <label for="class">Filtrar por clase (opcional)</label>
                <input id="class" type="number" name="class" min="0" max="255" value="<?= $rankingClass === null ? '' : (int)$rankingClass ?>">
                <button type="submit">Filtrar</button>
            </form>
            <?php renderCharacters($rankedCharacters); ?>
        </section>
    <?php elseif ($page === 'guilds'): ?>
        <section class="card"><h1>Ranking de guilds</h1><?php renderGuilds($topGuilds); ?></section>
    <?php elseif ($page === 'webshop'): ?>
        <section class="card">
            <h1>Tienda</h1>
            <p>Selecciona una categoría de objetos:</p>
            <div class="grid">
                <?php for ($category = 0; $category <= 15; $category++): ?>
                    <a href="?page=webshop&category=<?= $category ?>">Categoría <?= $category ?></a>
                <?php endfor; ?>
            </div>
        </section>
        <?php if ($shopCategory !== null && $shopCategory !== false): ?>
            <section class="card">
                <h2>Objetos disponibles</h2>
                <?php if ($shopItems === []): ?>
                    <p class="muted">No hay objetos activos en esta categoría.</p>
                <?php else: ?>
                    <table><thead><tr><th>Objeto</th><th>Nivel</th><th>Precio</th><th>Moneda</th></tr></thead><tbody>
                    <?php foreach ($shopItems as $item): ?>
                        <tr>
                            <td><?= h($item['item_name']) ?></td>
                            <td><?= (int)$item['item_lvl'] ?></td>
                            <td><?= (int)$item['item_price'] ?></td>
                            <td><?= h($item['item_pay']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody></table>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php elseif ($page === 'chat'): ?>
        <section class="card">
            <h1>Chat de la comunidad</h1>
            <?php if (empty($_SESSION['game_account'])): ?>
                <p><a href="?page=login">Inicia sesión</a> para enviar mensajes.</p>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="action" value="chat_message">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <label for="message">Mensaje (máximo 500 caracteres)</label>
                    <textarea id="message" name="message" maxlength="500" required></textarea>
                    <button type="submit">Enviar mensaje</button>
                </form>
            <?php endif; ?>
        </section>
        <section class="card">
            <h2>Mensajes recientes</h2>
            <?php foreach ($chatMessages as $message): ?>
                <article>
                    <strong><?= h($message['Name']) ?></strong>
                    <span class="muted"><?= h($message['date_msg']) ?></span>
                    <p><?= nl2br(h($message['msg'])) ?></p>
                </article>
            <?php endforeach; ?>
        </section>
    <?php elseif ($page === 'raffles'): ?>
        <section class="card">
            <h1>Rifas</h1>
            <p>Un ticket cuesta <?= (int)$muRaffleConfig['credit_ticket_cost'] ?> créditos o <?= (int)$muRaffleConfig['pcpoint_ticket_cost'] ?> PC Points.</p>
        </section>
        <?php if ($raffles === []): ?>
            <section class="card"><p class="muted">No hay rifas activas.</p></section>
        <?php endif; ?>
        <?php foreach ($raffles as $raffle): ?>
            <section class="card">
                <h2><?= h($raffle['name']) ?></h2>
                <p>Fecha: <?= h($raffle['raffle_date']) ?></p>
                <p>Premio: <?= h($raffle['prize']) ?></p>
                <p>Tickets restantes: <?= max(0, (int)$raffle['ticket_count'] - count($raffle['registered'])) ?> / <?= (int)$raffle['ticket_count'] ?></p>
                <p>Números ocupados: <?= h(implode(', ', $raffle['registered'])) ?></p>
                <?php if (!empty($_SESSION['game_account'])): ?>
                    <?php foreach ([0 => 'Créditos', 1 => 'PC Points'] as $paymentType => $paymentLabel): ?>
                        <form method="post" style="display:inline-block;">
                            <input type="hidden" name="action" value="buy_raffle_ticket">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="raffle_id" value="<?= (int)$raffle['id'] ?>">
                            <input type="hidden" name="payment_type" value="<?= $paymentType ?>">
                            <button type="submit" <?= count($raffle['registered']) >= (int)$raffle['ticket_count'] ? 'disabled' : '' ?>>Comprar con <?= h($paymentLabel) ?></button>
                        </form>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="?page=login">Inicia sesión para comprar</a>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>

<?php
function renderCharacters(array $characters): void
{
    if ($characters === []) {
        echo '<p class="muted">No hay personajes para mostrar.</p>';
        return;
    }
    echo '<table><thead><tr><th>Personaje</th><th>Clase</th><th>Nivel</th><th>Resets</th><th>Master Resets</th></tr></thead><tbody>';
    foreach ($characters as $character) {
        echo '<tr><td>' . h($character['Name']) . '</td><td>' . (int)$character['Class']
            . '</td><td>' . (int)$character['cLevel'] . '</td><td>' . (int)$character['ResetCount']
            . '</td><td>' . (int)$character['MasterResetCount'] . '</td></tr>';
    }
    echo '</tbody></table>';
}

function renderGuilds(array $guilds): void
{
    if ($guilds === []) {
        echo '<p class="muted">No hay guilds para mostrar.</p>';
        return;
    }
    echo '<table><thead><tr><th>Guild</th><th>Maestro</th><th>Puntuación</th></tr></thead><tbody>';
    foreach ($guilds as $guild) {
        echo '<tr><td>' . h($guild['G_Name']) . '</td><td>' . h($guild['G_Master'])
            . '</td><td>' . (int)$guild['G_Score'] . '</td></tr>';
    }
    echo '</tbody></table>';
}
?>
