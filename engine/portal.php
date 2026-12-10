<?php
declare(strict_types=1);

function getPortalSummary(PDO $pdo): array
{
    $users = (int)$pdo->query('SELECT COUNT(*) FROM ' . muTable('accounts'))->fetchColumn();
    $online = (int)$pdo->query(
        'SELECT COUNT(*) FROM ' . muTable('account_status') . ' WHERE '
        . muColumn('account_status', 'connected') . ' = 1'
    )->fetchColumn();
    $guilds = (int)$pdo->query('SELECT COUNT(*) FROM ' . muTable('guilds'))->fetchColumn();

    return ['users' => $users, 'online' => $online, 'guilds' => $guilds];
}

function isGameServerOnline(): bool
{
    $connection = @fsockopen(MU_GAME_HOST, MU_GAME_PORT, $errorCode, $errorMessage, 1.0);
    if ($connection === false) {
        return false;
    }

    fclose($connection);
    return true;
}

function getTopCharacters(PDO $pdo, int $limit = 20, ?int $class = null): array
{
    $limit = max(1, min($limit, 100));
    $sql = 'SELECT TOP ' . $limit . ' '
        . muColumn('characters', 'name') . ' AS [Name], '
        . muColumn('characters', 'class') . ' AS [Class], '
        . muColumn('characters', 'level') . ' AS [cLevel], '
        . muColumn('characters', 'resets') . ' AS [ResetCount], '
        . muColumn('characters', 'master_resets') . ' AS [MasterResetCount] FROM '
        . muTable('characters') . ' WHERE ' . muColumn('characters', 'control') . ' = 0';
    if ($class !== null && $class >= 0 && $class <= 255) {
        $sql .= ' AND ' . muColumn('characters', 'class') . ' = :class';
    } else {
        $class = null;
    }
    $sql .= ' ORDER BY ' . muColumn('characters', 'master_resets') . ' DESC, '
        . muColumn('characters', 'resets') . ' DESC, '
        . muColumn('characters', 'level') . ' DESC, '
        . muColumn('characters', 'name') . ' ASC';
    $stmt = $pdo->prepare($sql);
    if ($class !== null) {
        $stmt->bindValue('class', $class, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll();
}

function getTopGuilds(PDO $pdo, int $limit = 20): array
{
    $limit = max(1, min($limit, 100));
    $stmt = $pdo->query(
        'SELECT TOP ' . $limit . ' '
        . muColumn('guilds', 'name') . ' AS [G_Name], '
        . muColumn('guilds', 'score') . ' AS [G_Score], '
        . muColumn('guilds', 'master') . ' AS [G_Master] FROM ' . muTable('guilds')
        . ' ORDER BY ' . muColumn('guilds', 'score') . ' DESC, '
        . muColumn('guilds', 'name') . ' ASC'
    );
    return $stmt->fetchAll();
}

function authenticateGameAccount(PDO $pdo, string $account, string $password): bool
{
    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('accounts', 'id') . ' AS [memb___id], '
        . muColumn('accounts', 'password') . ' AS [memb__pwd] FROM ' . muTable('accounts')
        . ' WHERE ' . muColumn('accounts', 'id') . ' = :account'
    );
    $stmt->execute(['account' => $account]);
    $row = $stmt->fetch();

    return is_array($row)
        && hash_equals((string)$row['memb___id'], $account)
        && hash_equals((string)$row['memb__pwd'], $password);
}

function registerGameAccount(PDO $pdo, array $input): void
{
    $account = trim((string)($input['account'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $email = trim((string)($input['email'] ?? ''));

    if (!preg_match('/^[A-Za-z0-9_-]{3,12}$/', $account)) {
        throw new InvalidArgumentException('La cuenta debe tener entre 3 y 12 caracteres alfanuméricos.');
    }
    if (strlen($password) < 4 || strlen($password) > 12) {
        throw new InvalidArgumentException('La contraseña debe tener entre 4 y 12 caracteres para ser compatible con el servidor de juego.');
    }
    if (!hash_equals($password, (string)($input['password_confirmation'] ?? ''))) {
        throw new InvalidArgumentException('Las contraseñas no coinciden.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
        throw new InvalidArgumentException('Ingresa un correo electrónico válido (máximo 50 caracteres).');
    }
    if (!isAdultDate((string)($input['birthdate'] ?? ''))) {
        throw new InvalidArgumentException('Debes tener al menos 18 años para registrarte.');
    }

    $pdo->beginTransaction();
    try {
        $check = $pdo->prepare(
            'SELECT 1 FROM ' . muTable('accounts') . ' WHERE '
            . muColumn('accounts', 'id') . ' = :account'
        );
        $check->execute(['account' => $account]);
        if ($check->fetchColumn() !== false) {
            throw new InvalidArgumentException('La cuenta ya existe.');
        }

        $fields = [
            'id', 'password', 'name', 'identity', 'country', 'address', 'address_detail',
            'telephone', 'phone', 'email', 'password_question', 'password_answer',
            'job_code', 'application_date', 'modified_date', 'out_date', 'true_date',
            'email_verified', 'blocked', 'control', 'level', 'expires',
        ];
        $fieldSql = implode(', ', array_map(
            static fn(string $field): string => muColumn('accounts', $field),
            $fields
        ));
        $valueSql = ':account, :password, :name, :identity, :country, \'\', \'\', \'\', \'\',
                    :email, \'\', \'\', \'\', \'\', \'\', \'\', \'\', \'1\', \'0\', \'0\', \'0\', \'\'';
        $insert = $pdo->prepare(
            'INSERT INTO ' . muTable('accounts') . ' (' . $fieldSql . ') VALUES (' . $valueSql . ')'
        );
        $insert->execute([
            'account'  => $account,
            'password' => $password,
            'name'     => $account,
            'identity' => '123456789012345678',
            'country'  => base64_encode(trim((string)($input['country'] ?? ''))),
            'email'    => $email,
        ]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function isAdultDate(string $date): bool
{
    $birthdate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $errors = DateTimeImmutable::getLastErrors();
    if ($birthdate === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        return false;
    }
    return $birthdate->modify('+18 years') <= new DateTimeImmutable('today');
}

function getShopItems(PDO $pdo, int $category): array
{
    if ($category < 0 || $category > 15) {
        throw new InvalidArgumentException('Categoría de tienda no válida.');
    }

    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('shop_items', 'type') . ' AS [item_type], '
        . muColumn('shop_items', 'index') . ' AS [item_index], '
        . muColumn('shop_items', 'name') . ' AS [item_name], '
        . muColumn('shop_items', 'level') . ' AS [item_lvl], '
        . muColumn('shop_items', 'price') . ' AS [item_price], '
        . muColumn('shop_items', 'payment') . ' AS [item_pay] FROM '
        . muTable('shop_items') . ' WHERE ' . muColumn('shop_items', 'type')
        . ' = :category AND ' . muColumn('shop_items', 'active') . ' = 1 ORDER BY '
        . muColumn('shop_items', 'index') . ' ASC'
    );
    $stmt->execute(['category' => $category]);
    return $stmt->fetchAll();
}

function getChatMessages(PDO $pdo, int $limit = 50): array
{
    $limit = max(1, min($limit, 100));
    $stmt = $pdo->query(
        'SELECT TOP ' . $limit . ' '
        . muColumn('chat', 'name') . ' AS [Name], '
        . muColumn('chat', 'date') . ' AS [date_msg], '
        . muColumn('chat', 'message') . ' AS [msg] FROM ' . muTable('chat')
        . ' ORDER BY ' . muColumn('chat', 'date') . ' DESC'
    );
    return $stmt->fetchAll();
}

function addChatMessage(PDO $pdo, string $account, string $message, string $ip): void
{
    $message = trim($message);
    if ($message === '' || mb_strlen($message, 'UTF-8') > 500) {
        throw new InvalidArgumentException('El mensaje debe tener entre 1 y 500 caracteres.');
    }

    $blockedWords = [
        'puta', 'puto', 'maldito', 'maldita', 'mierda', 'coño', 'joder',
        'cabron', 'mamar', 'maman', 'chup', 'pene', 'vagin', 'culo', 'cuca', 'pito',
    ];
    foreach ($blockedWords as $word) {
        $message = preg_replace('/' . preg_quote($word, '/') . '/iu', '****', $message) ?? $message;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO ' . muTable('chat') . ' ('
        . muColumn('chat', 'name') . ', ' . muColumn('chat', 'ip') . ', '
        . muColumn('chat', 'message') . ', ' . muColumn('chat', 'date')
        . ') VALUES (:name, :ip, :message, :date)'
    );
    $stmt->execute([
        'name'    => $account,
        'ip'      => $ip,
        'message' => $message,
        'date'    => date('d/m/Y h:i:s A'),
    ]);
}

function getCharactersForAccount(PDO $pdo, string $account): array
{
    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('characters', 'name') . ' AS [Name], '
        . muColumn('characters', 'class') . ' AS [Class], '
        . muColumn('characters', 'level') . ' AS [cLevel], '
        . muColumn('characters', 'points') . ' AS [leveluppoint], '
        . muColumn('characters', 'resets') . ' AS [ResetCount], '
        . muColumn('characters', 'master_resets') . ' AS [MasterResetCount] FROM '
        . muTable('characters') . ' WHERE ' . muColumn('characters', 'account_id')
        . ' = :account ORDER BY ' . muColumn('characters', 'name') . ' ASC'
    );
    $stmt->execute(['account' => $account]);
    return $stmt->fetchAll();
}

function getCharacterSkillOptions(PDO $pdo, string $account, string $character): array
{
    global $muSkillConfig;
    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('characters', 'class') . ' AS [Class], '
        . muColumn('characters', 'magic_list') . ' AS [MagicList] FROM '
        . muTable('characters') . ' WHERE ' . muColumn('characters', 'account_id')
        . ' = :account AND ' . muColumn('characters', 'name') . ' = :character'
    );
    $stmt->execute(['account' => $account, 'character' => $character]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        throw new InvalidArgumentException('No se encontró el personaje de esta cuenta.');
    }

    $allowedSkills = $muSkillConfig['class_skills'][(int)$row['Class']] ?? [];
    if ($allowedSkills === []) {
        return [];
    }

    $magicList = $row['MagicList'];
    if (is_resource($magicList)) {
        $magicList = stream_get_contents($magicList);
    }
    if (!is_string($magicList) || strlen($magicList) !== 180) {
        throw new RuntimeException('La lista de habilidades del personaje tiene un formato inesperado.');
    }

    $slots = str_split($magicList, 3);
    $emptySlots = array_map('hex2bin', $muSkillConfig['empty_slots']);
    $hasEmptySlot = array_intersect($slots, $emptySlots) !== [];
    if (!$hasEmptySlot) {
        return [];
    }

    $learnedSkills = array_map('bin2hex', $slots);
    return array_values(array_map(
        static fn(string $skill): array => [
            'id' => $skill,
            'name' => $muSkillConfig['names'][$skill] ?? $skill,
        ],
        array_filter(
            $allowedSkills,
            static fn(string $skill): bool => !in_array($skill, $learnedSkills, true)
        )
    ));
}

function addCharacterSkill(PDO $pdo, string $account, string $character, string $skill): void
{
    global $muSkillConfig;
    $skill = strtolower($skill);
    if (!preg_match('/^[a-f0-9]{6}$/', $skill)) {
        throw new InvalidArgumentException('La habilidad seleccionada no es válida.');
    }

    $pdo->beginTransaction();
    try {
        $online = $pdo->prepare(
            'SELECT 1 FROM ' . muTable('account_status') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('account_status', 'id') . ' = :account AND '
            . muColumn('account_status', 'connected') . ' = 1'
        );
        $online->execute(['account' => $account]);
        if ($online->fetchColumn() !== false) {
            throw new InvalidArgumentException('Cierra sesión del juego antes de agregar habilidades.');
        }

        $characterStmt = $pdo->prepare(
            'SELECT ' . muColumn('characters', 'class') . ' AS [Class], '
            . muColumn('characters', 'magic_list') . ' AS [MagicList] FROM '
            . muTable('characters') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('characters', 'account_id') . ' = :account AND '
            . muColumn('characters', 'name') . ' = :character'
        );
        $characterStmt->execute(['account' => $account, 'character' => $character]);
        $row = $characterStmt->fetch();
        if (!is_array($row)) {
            throw new InvalidArgumentException('No se encontró el personaje de esta cuenta.');
        }

        $allowedSkills = $muSkillConfig['class_skills'][(int)$row['Class']] ?? [];
        if (!in_array($skill, $allowedSkills, true)) {
            throw new InvalidArgumentException('Esta habilidad no está disponible para la clase del personaje.');
        }

        $magicList = $row['MagicList'];
        if (is_resource($magicList)) {
            $magicList = stream_get_contents($magicList);
        }
        if (!is_string($magicList) || strlen($magicList) !== 180) {
            throw new RuntimeException('La lista de habilidades del personaje tiene un formato inesperado.');
        }

        $slots = str_split($magicList, 3);
        $learnedSkills = array_map('bin2hex', $slots);
        if (in_array($skill, $learnedSkills, true)) {
            throw new InvalidArgumentException('El personaje ya tiene esta habilidad.');
        }

        $emptySlots = array_map('hex2bin', $muSkillConfig['empty_slots']);
        $emptyPosition = null;
        foreach ($slots as $position => $slot) {
            if (in_array($slot, $emptySlots, true)) {
                $emptyPosition = $position;
                break;
            }
        }
        if ($emptyPosition === null) {
            throw new InvalidArgumentException('No hay espacios disponibles en la lista de habilidades.');
        }

        $skillBytes = hex2bin($skill);
        if ($skillBytes === false) {
            throw new InvalidArgumentException('La habilidad seleccionada no es válida.');
        }
        $slots[$emptyPosition] = $skillBytes;
        $updatedMagicList = implode('', $slots);

        $update = $pdo->prepare(
            'UPDATE ' . muTable('characters') . ' SET '
            . muColumn('characters', 'magic_list') . ' = :magic_list WHERE '
            . muColumn('characters', 'account_id') . ' = :account AND '
            . muColumn('characters', 'name') . ' = :character'
        );
        $update->bindValue('magic_list', $updatedMagicList, PDO::PARAM_LOB);
        $update->bindValue('account', $account, PDO::PARAM_STR);
        $update->bindValue('character', $character, PDO::PARAM_STR);
        $update->execute();
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('No se pudo actualizar la lista de habilidades.');
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function getAccountProfile(PDO $pdo, string $account): array
{
    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('accounts', 'level') . ' AS [accountlevel], '
        . muColumn('accounts', 'expires') . ' AS [accountexpiredate] FROM '
        . muTable('accounts') . ' WHERE ' . muColumn('accounts', 'id') . ' = :account'
    );
    $stmt->execute(['account' => $account]);
    $profile = $stmt->fetch();
    if (!is_array($profile)) {
        throw new RuntimeException('No se encontró la cuenta autenticada.');
    }
    return $profile;
}

function getCharacterDetails(PDO $pdo, string $account): array
{
    $columns = [
        'name' => 'Name',
        'class' => 'Class',
        'level' => 'cLevel',
        'strength' => 'Strength',
        'dexterity' => 'Dexterity',
        'vitality' => 'Vitality',
        'energy' => 'Energy',
        'command' => 'Leadership',
        'resets' => 'ResetCount',
        'master_resets' => 'MasterResetCount',
        'points' => 'leveluppoint',
        'pk_level' => 'pklevel',
        'map' => 'MapNumber',
        'map_x' => 'MapPosX',
        'map_y' => 'MapPosY',
        'money' => 'Money',
    ];
    $select = [];
    foreach ($columns as $key => $alias) {
        $select[] = muColumn('characters', $key) . ' AS ' . quoteSqlIdentifier($alias);
    }
    $stmt = $pdo->prepare(
        'SELECT ' . implode(', ', $select) . ' FROM ' . muTable('characters')
        . ' WHERE ' . muColumn('characters', 'account_id') . ' = :account ORDER BY '
        . muColumn('characters', 'name')
    );
    $stmt->execute(['account' => $account]);
    return $stmt->fetchAll();
}

function deleteCharacter(PDO $pdo, string $account, string $character): void
{
    $profile = getAccountProfile($pdo, $account);
    if ((int)$profile['accountlevel'] < 1) {
        throw new InvalidArgumentException('Borrar personajes está disponible solo para cuentas VIP.');
    }

    $stmt = $pdo->prepare(
        'DELETE FROM ' . muTable('characters') . ' WHERE '
        . muColumn('characters', 'account_id') . ' = :account AND '
        . muColumn('characters', 'name') . ' = :character'
    );
    $stmt->execute(['account' => $account, 'character' => $character]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('No se encontró el personaje de esta cuenta.');
    }
}

function changeCharacterClass(PDO $pdo, string $account, string $character, int $class): void
{
    $classes = [0, 16, 32, 48, 64, 80];
    if (!in_array($class, $classes, true)) {
        throw new InvalidArgumentException('Clase seleccionada no válida.');
    }
    $profile = getAccountProfile($pdo, $account);
    if ((int)$profile['accountlevel'] < 1) {
        throw new InvalidArgumentException('Cambiar la clase está disponible solo para cuentas VIP.');
    }
    $stmt = $pdo->prepare(
        'UPDATE ' . muTable('characters') . ' SET ' . muColumn('characters', 'class')
        . ' = :class WHERE ' . muColumn('characters', 'account_id') . ' = :account AND '
        . muColumn('characters', 'name') . ' = :character'
    );
    $stmt->execute(['class' => $class, 'account' => $account, 'character' => $character]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('No se encontró el personaje de esta cuenta.');
    }
}

function clearWarehouse(PDO $pdo, string $account): void
{
    $emptyWarehouse = hex2bin(str_repeat('ff', 120 * 16));
    if ($emptyWarehouse === false) {
        throw new RuntimeException('No se pudo preparar el almacén vacío.');
    }
    $stmt = $pdo->prepare(
        'UPDATE ' . muTable('warehouse') . ' SET ' . muColumn('warehouse', 'items')
        . ' = :items WHERE ' . muColumn('warehouse', 'account_id') . ' = :account'
    );
    $stmt->bindValue('items', $emptyWarehouse, PDO::PARAM_LOB);
    $stmt->bindValue('account', $account, PDO::PARAM_STR);
    $stmt->execute();
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('No existe un almacén para esta cuenta.');
    }
}

function clearCharacterInventory(PDO $pdo, string $account, string $character): void
{
    $emptyInventory = hex2bin(str_repeat('ff', 108 * 16));
    if ($emptyInventory === false) {
        throw new RuntimeException('No se pudo preparar el inventario vacío.');
    }
    $stmt = $pdo->prepare(
        'UPDATE ' . muTable('characters') . ' SET ' . muColumn('characters', 'inventory') . ' = :items WHERE '
        . muColumn('characters', 'account_id') . ' = :account AND '
        . muColumn('characters', 'name') . ' = :character'
    );
    $stmt->bindValue('items', $emptyInventory, PDO::PARAM_LOB);
    $stmt->bindValue('account', $account, PDO::PARAM_STR);
    $stmt->bindValue('character', $character, PDO::PARAM_STR);
    $stmt->execute();
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('No se encontró el personaje de esta cuenta.');
    }
}

function getWarehouse(PDO $pdo, string $account): ?array
{
    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('warehouse', 'items') . ' AS [items], '
        . muColumn('warehouse', 'money') . ' AS [money] FROM ' . muTable('warehouse')
        . ' WHERE ' . muColumn('warehouse', 'account_id') . ' = :account'
    );
    $stmt->execute(['account' => $account]);
    $warehouse = $stmt->fetch();
    if (!is_array($warehouse)) {
        return null;
    }
    $warehouse['items_hex'] = bin2hex((string)$warehouse['items']);
    $warehouse['slots'] = getMuItemSlots($pdo, (string)$warehouse['items']);
    return $warehouse;
}

function getCharacterInventory(PDO $pdo, string $account, string $character): ?array
{
    $stmt = $pdo->prepare(
        'SELECT ' . muColumn('characters', 'inventory') . ' AS [items], '
        . muColumn('characters', 'money') . ' AS [money] FROM '
        . muTable('characters') . ' WHERE ' . muColumn('characters', 'account_id')
        . ' = :account AND ' . muColumn('characters', 'name') . ' = :character'
    );
    $stmt->execute(['account' => $account, 'character' => $character]);
    $inventory = $stmt->fetch();
    if (!is_array($inventory)) {
        return null;
    }
    $inventory['items_hex'] = bin2hex((string)$inventory['items']);
    $inventory['slots'] = getMuItemSlots($pdo, (string)$inventory['items']);
    return $inventory;
}

function getMuItemSlots(PDO $pdo, string $blob): array
{
    $slots = [];
    foreach (str_split($blob, 16) as $position => $data) {
        if (strlen($data) !== 16 || substr($data, 0, 3) === "\xff\xff\xff") {
            continue;
        }
        $hex = bin2hex($data);
        $index = hexdec(substr($hex, 0, 2));
        $type = hexdec(substr($hex, 18, 1));
        $stmt = $pdo->prepare(
            'SELECT ' . muColumn('shop_items', 'name') . ' FROM ' . muTable('shop_items')
            . ' WHERE ' . muColumn('shop_items', 'type') . ' = :type AND '
            . muColumn('shop_items', 'index') . ' = :item_index'
        );
        $stmt->execute(['type' => $type, 'item_index' => $index]);
        $name = $stmt->fetchColumn();
        $slots[] = [
            'position' => $position + 1,
            'type' => $type,
            'index' => $index,
            'name' => $name === false ? 'Objeto desconocido' : (string)$name,
        ];
    }
    return $slots;
}

function grantFreeVip(PDO $pdo, string $account, string $character): void
{
    global $muSchema;
    $vip = $muSchema['vip'];
    $pdo->beginTransaction();
    try {
        $online = $pdo->prepare(
            'SELECT 1 FROM ' . muTable('account_status') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('account_status', 'id') . ' = :account AND '
            . muColumn('account_status', 'connected') . ' = 1'
        );
        $online->execute(['account' => $account]);
        if ($online->fetchColumn() !== false) {
            throw new InvalidArgumentException('Cierra sesión del juego antes de solicitar el VIP.');
        }

        $profile = $pdo->prepare(
            'SELECT ' . muColumn('accounts', 'level') . ' AS [accountlevel] FROM '
            . muTable('accounts') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('accounts', 'id') . ' = :account'
        );
        $profile->execute(['account' => $account]);
        $accountLevel = $profile->fetchColumn();
        if ($accountLevel === false || (int)$accountLevel > 0) {
            throw new InvalidArgumentException('La cuenta no existe o ya tiene nivel VIP.');
        }

        $select = $pdo->prepare(
            'SELECT ' . muColumn('characters', 'inventory') . ' AS [Inventory], '
            . muColumn('characters', 'money') . ' AS [Money], '
            . muColumn('characters', 'resets') . ' AS [ResetCount], '
            . muColumn('characters', 'master_resets') . ' AS [MasterResetCount] FROM '
            . muTable('characters') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('characters', 'account_id') . ' = :account AND '
            . muColumn('characters', 'name') . ' = :character'
        );
        $select->execute(['account' => $account, 'character' => $character]);
        $characterRow = $select->fetch();
        if (!is_array($characterRow)) {
            throw new InvalidArgumentException('No se encontró el personaje de esta cuenta.');
        }

        $requirements = [];
        foreach ($vip['jewel_items'] as $jewel => $hex) {
            $requirements[strtolower($hex)] = (int)$vip['required_jewels_each'];
        }
        $inventory = (string)$characterRow['Inventory'];
        $slots = str_split($inventory, 16);
        $counts = array_fill_keys(array_keys($requirements), 0);
        foreach ($slots as $index => $slot) {
            if ($index < 12 || strlen($slot) !== 16) {
                continue;
            }
            $itemPrefix = strtolower(bin2hex(substr($slot, 0, 3)));
            if (isset($requirements[$itemPrefix]) && $counts[$itemPrefix] < $requirements[$itemPrefix]) {
                $counts[$itemPrefix]++;
                $slots[$index] = str_repeat("\xff", 16);
            }
        }
        foreach ($requirements as $item => $required) {
            if ($counts[$item] < $required) {
                throw new InvalidArgumentException('Al personaje le faltan joyas para solicitar el VIP gratuito.');
            }
        }
        if ((int)$characterRow['Money'] < (int)$vip['required_zen']
            || (int)$characterRow['ResetCount'] < (int)$vip['required_resets']
            || (int)$characterRow['MasterResetCount'] < (int)$vip['required_master_resets']) {
            throw new InvalidArgumentException('El personaje no cumple los requisitos de Zen, resets y master resets.');
        }

        $updateCharacter = $pdo->prepare(
            'UPDATE ' . muTable('characters') . ' SET '
            . muColumn('characters', 'inventory') . ' = :inventory, '
            . muColumn('characters', 'money') . ' = 0, '
            . muColumn('characters', 'resets') . ' = 0, '
            . muColumn('characters', 'master_resets') . ' = 0 WHERE '
            . muColumn('characters', 'account_id') . ' = :account AND '
            . muColumn('characters', 'name') . ' = :character'
        );
        $updateCharacter->bindValue('inventory', implode('', $slots), PDO::PARAM_LOB);
        $updateCharacter->bindValue('account', $account, PDO::PARAM_STR);
        $updateCharacter->bindValue('character', $character, PDO::PARAM_STR);
        $updateCharacter->execute();

        $expires = (new DateTimeImmutable('today'))
            ->modify('+' . (int)$vip['free_days'] . ' days')
            ->format('m/d/Y');
        $updateAccount = $pdo->prepare(
            'UPDATE ' . muTable('accounts') . ' SET '
            . muColumn('accounts', 'level') . ' = :level, '
            . muColumn('accounts', 'expires') . ' = :expires WHERE '
            . muColumn('accounts', 'id') . ' = :account'
        );
        $updateAccount->execute([
            'level' => (int)$vip['free_level'],
            'expires' => $expires,
            'account' => $account,
        ]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function getActiveRaffles(PDO $pdo): array
{
    $raffle = $pdo->query(
        'SELECT ' . muColumn('raffles', 'id') . ' AS [id], '
        . muColumn('raffles', 'name') . ' AS [name], '
        . muColumn('raffles', 'date') . ' AS [raffle_date], '
        . muColumn('raffles', 'type') . ' AS [prize_type], '
        . muColumn('raffles', 'ticket_count') . ' AS [ticket_count], '
        . muColumn('raffles', 'prize') . ' AS [prize] FROM ' . muTable('raffles')
        . ' WHERE ' . muColumn('raffles', 'active') . ' = 1 ORDER BY '
        . muColumn('raffles', 'date') . ' ASC'
    )->fetchAll();

    foreach ($raffle as &$entry) {
        $tickets = $pdo->prepare(
            'SELECT ' . muColumn('raffle_tickets', 'registered') . ' AS [registered] FROM '
            . muTable('raffle_tickets') . ' WHERE ' . muColumn('raffle_tickets', 'id')
            . ' = :id AND ' . muColumn('raffle_tickets', 'name') . ' = :name'
        );
        $tickets->execute(['id' => $entry['id'], 'name' => $entry['name']]);
        $registered = $tickets->fetchColumn();
        $entry['registered'] = array_values(array_filter(
            array_map('intval', explode(',', (string)$registered)),
            static fn(int $number): bool => $number > 0
        ));
    }
    unset($entry);

    return $raffle;
}

function buyRaffleTicket(PDO $pdo, string $account, int $raffleId, int $paymentType): int
{
    global $muSchema, $muRaffleConfig;
    if (!in_array($paymentType, [0, 1], true)) {
        throw new InvalidArgumentException('Método de pago no válido.');
    }

    $payments = $muSchema['raffle_payments'];
    $walletTableKey = $paymentType === 0 ? 'credit_table' : 'pcpoint_table';
    $walletAccountKey = $paymentType === 0 ? 'credit_account' : 'pcpoint_account';
    $walletAmountKey = $paymentType === 0 ? 'credits' : 'pcpoints';
    $cost = $paymentType === 0
        ? (int)$muRaffleConfig['credit_ticket_cost']
        : (int)$muRaffleConfig['pcpoint_ticket_cost'];

    $pdo->beginTransaction();
    try {
        $raffleStmt = $pdo->prepare(
            'SELECT ' . muColumn('raffles', 'name') . ' AS [name], '
            . muColumn('raffles', 'ticket_count') . ' AS [ticket_count] FROM '
            . muTable('raffles') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('raffles', 'id') . ' = :id AND '
            . muColumn('raffles', 'active') . ' = 1'
        );
        $raffleStmt->execute(['id' => $raffleId]);
        $raffle = $raffleStmt->fetch();
        if (!is_array($raffle)) {
            throw new InvalidArgumentException('La rifa ya no está activa.');
        }

        $ticketsStmt = $pdo->prepare(
            'SELECT ' . muColumn('raffle_tickets', 'registered') . ' AS [registered] FROM '
            . muTable('raffle_tickets') . ' WITH (UPDLOCK, HOLDLOCK) WHERE '
            . muColumn('raffle_tickets', 'id') . ' = :id AND '
            . muColumn('raffle_tickets', 'name') . ' = :name'
        );
        $ticketsStmt->execute(['id' => $raffleId, 'name' => $raffle['name']]);
        $registeredValue = $ticketsStmt->fetchColumn();
        if ($registeredValue === false) {
            throw new RuntimeException('La rifa no tiene registro de tickets.');
        }
        $registered = array_values(array_filter(
            array_map('intval', explode(',', (string)$registeredValue)),
            static fn(int $number): bool => $number > 0
        ));
        $total = (int)$raffle['ticket_count'];
        $available = array_values(array_diff(range(1, max(1, $total)), $registered));
        if ($total < 1 || $available === []) {
            throw new InvalidArgumentException('No quedan tickets disponibles.');
        }

        $walletTable = quoteSqlIdentifier($payments[$walletTableKey]);
        $walletAccount = quoteSqlIdentifier($payments[$walletAccountKey]);
        $walletAmount = quoteSqlIdentifier($payments[$walletAmountKey]);
        $walletStmt = $pdo->prepare(
            'UPDATE ' . $walletTable . ' SET ' . $walletAmount . ' = ' . $walletAmount
            . ' - :cost WHERE ' . $walletAccount . ' = :account AND ' . $walletAmount . ' >= :minimum'
        );
        $walletStmt->execute(['cost' => $cost, 'account' => $account, 'minimum' => $cost]);
        if ($walletStmt->rowCount() !== 1) {
            throw new InvalidArgumentException(
                $paymentType === 0 ? 'No tienes créditos suficientes.' : 'No tienes PC Points suficientes.'
            );
        }

        $ticket = $available[random_int(0, count($available) - 1)];
        $newList = implode(',', [...$registered, $ticket]);
        $updateTickets = $pdo->prepare(
            'UPDATE ' . muTable('raffle_tickets') . ' SET '
            . muColumn('raffle_tickets', 'registered') . ' = :registered, '
            . muColumn('raffle_tickets', 'available') . ' = :available, '
            . muColumn('raffle_tickets', 'sold') . ' = :sold WHERE '
            . muColumn('raffle_tickets', 'id') . ' = :id AND '
            . muColumn('raffle_tickets', 'name') . ' = :name'
        );
        $updateTickets->execute([
            'registered' => $newList,
            'available' => max(0, $total - count($registered) - 1),
            'sold' => count($registered) + 1,
            'id' => $raffleId,
            'name' => $raffle['name'],
        ]);
        $insertEntry = $pdo->prepare(
            'INSERT INTO ' . muTable('raffle_entries') . ' ('
            . muColumn('raffle_entries', 'id') . ', '
            . muColumn('raffle_entries', 'name') . ', '
            . muColumn('raffle_entries', 'number') . ', '
            . muColumn('raffle_entries', 'account') . ', '
            . muColumn('raffle_entries', 'payment')
            . ') VALUES (:id, :name, :number, :account, :payment)'
        );
        $insertEntry->execute([
            'id' => $raffleId,
            'name' => $raffle['name'],
            'number' => $ticket,
            'account' => $account,
            'payment' => $paymentType,
        ]);
        $pdo->commit();
        return $ticket;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function createRaffle(PDO $pdo, array $input): int
{
    $name = trim((string)($input['name'] ?? ''));
    $date = trim((string)($input['date'] ?? ''));
    $tickets = filter_var($input['tickets'] ?? null, FILTER_VALIDATE_INT);
    $type = filter_var($input['type'] ?? null, FILTER_VALIDATE_INT);
    $prize = trim((string)($input['prize'] ?? ''));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 100 || $tickets === false || $tickets < 1
        || $tickets > 100000 || $type === false || $type < 1 || $type > 4
        || $prize === '' || mb_strlen($prize, 'UTF-8') > 500) {
        throw new InvalidArgumentException('Completa los datos de la rifa con valores válidos.');
    }
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date);
    if ($dateValue === false || $dateValue <= new DateTimeImmutable()) {
        throw new InvalidArgumentException('La fecha de sorteo debe ser futura.');
    }

    $id = random_int(100000000, 999999999);
    $pdo->beginTransaction();
    try {
        $insertRaffle = $pdo->prepare(
            'INSERT INTO ' . muTable('raffles') . ' ('
            . implode(', ', [
                muColumn('raffles', 'id'),
                muColumn('raffles', 'name'),
                muColumn('raffles', 'type'),
                muColumn('raffles', 'ticket_count'),
                muColumn('raffles', 'prize'),
                muColumn('raffles', 'date'),
                muColumn('raffles', 'active'),
            ]) . ') VALUES (:id, :name, :type, :tickets, :prize, :date, 1)'
        );
        $insertRaffle->execute([
            'id' => $id,
            'name' => $name,
            'type' => $type,
            'tickets' => $tickets,
            'prize' => $prize,
            'date' => $dateValue->format('Y-m-d H:i:s'),
        ]);
        $insertTickets = $pdo->prepare(
            'INSERT INTO ' . muTable('raffle_tickets') . ' ('
            . muColumn('raffle_tickets', 'id') . ', '
            . muColumn('raffle_tickets', 'name') . ', '
            . muColumn('raffle_tickets', 'registered') . ', '
            . muColumn('raffle_tickets', 'available') . ', '
            . muColumn('raffle_tickets', 'sold')
            . ') VALUES (:id, :name, :registered, :available, 0)'
        );
        $insertTickets->execute([
            'id' => $id,
            'name' => $name,
            'registered' => '0',
            'available' => $tickets,
        ]);
        $winner = random_int(1, $tickets);
        $insertWinner = $pdo->prepare(
            'INSERT INTO ' . muTable('raffle_winners') . ' ('
            . muColumn('raffle_winners', 'id') . ', '
            . muColumn('raffle_winners', 'name') . ', '
            . muColumn('raffle_winners', 'winning_number')
            . ') VALUES (:id, :name, :winner)'
        );
        $insertWinner->execute(['id' => $id, 'name' => $name, 'winner' => $winner]);
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}


function resetCharacter(PDO $pdo, string $account, string $character, bool $masterReset = false): int
{
    $pdo->beginTransaction();
    try {
        $online = $pdo->prepare(
            'SELECT 1 FROM ' . muTable('account_status') . ' WHERE '
            . muColumn('account_status', 'id') . ' = :account AND '
            . muColumn('account_status', 'connected') . ' = 1'
        );
        $online->execute(['account' => $account]);
        if ($online->fetchColumn() !== false) {
            throw new InvalidArgumentException('Cierra sesión del juego antes de modificar el personaje.');
        }

        $stmt = $pdo->prepare(
            'SELECT ' . muColumn('characters', 'class') . ' AS [Class], '
            . muColumn('characters', 'level') . ' AS [cLevel], '
            . muColumn('characters', 'resets') . ' AS [ResetCount], '
            . muColumn('characters', 'master_resets') . ' AS [MasterResetCount], '
            . muColumn('characters', 'points') . ' AS [leveluppoint] FROM '
            . muTable('characters') . ' WHERE ' . muColumn('characters', 'account_id')
            . ' = :account AND ' . muColumn('characters', 'name') . ' = :character'
        );
        $stmt->execute(['account' => $account, 'character' => $character]);
        $row = $stmt->fetch();
        if (!is_array($row) || (int)$row['cLevel'] <= 380) {
            throw new InvalidArgumentException('El personaje no existe o no cumple el nivel requerido.');
        }

        $class = (int)$row['Class'];
        $resets = (int)$row['ResetCount'];
        $masterResets = (int)$row['MasterResetCount'];
        $points = (int)$row['leveluppoint'];
        if ($masterReset && $resets <= 299) {
            throw new InvalidArgumentException('Se requieren al menos 300 resets para realizar un master reset.');
        }

        $newResets = $masterReset ? $resets - 300 : $resets + 1;
        $newMasterResets = $masterReset ? $masterResets + 1 : $masterResets;
        $newPoints = $points + ($masterReset ? 1000 : 300);
        $map = $class < 80 ? 0 : 52;
        $x = $class < 80 ? 135 : 43;
        $y = $class < 80 ? 128 : 223;

        $update = $pdo->prepare(
            'UPDATE ' . muTable('characters') . ' SET '
            . muColumn('characters', 'experience') . ' = 0, '
            . muColumn('characters', 'points') . ' = :points, '
            . muColumn('characters', 'map') . ' = :map, '
            . muColumn('characters', 'map_x') . ' = :x, '
            . muColumn('characters', 'map_y') . ' = :y, '
            . muColumn('characters', 'resets') . ' = :resets, '
            . muColumn('characters', 'master_resets') . ' = :master_resets, '
            . muColumn('characters', 'level') . ' = 1 WHERE '
            . muColumn('characters', 'account_id') . ' = :account AND '
            . muColumn('characters', 'name') . ' = :character AND '
            . muColumn('characters', 'level') . ' > 380 AND '
            . muColumn('characters', 'resets') . ' = :old_resets AND '
            . muColumn('characters', 'master_resets') . ' = :old_master_resets'
        );
        $update->execute([
            'points'        => $newPoints,
            'map'           => $map,
            'x'             => $x,
            'y'             => $y,
            'resets'        => $newResets,
            'master_resets' => $newMasterResets,
            'account'       => $account,
            'character'     => $character,
            'old_resets'    => $resets,
            'old_master_resets' => $masterResets,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('No se pudo actualizar el personaje.');
        }

        $pdo->commit();
        return $masterReset ? $newMasterResets : $newResets;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function allocateCharacterPoints(PDO $pdo, string $account, string $character, string $stat, int $amount): void
{
    $statColumns = [
        'strength'  => 'strength',
        'dexterity' => 'dexterity',
        'vitality'  => 'vitality',
        'energy'    => 'energy',
        'command'   => 'command',
    ];
    if (!isset($statColumns[$stat]) || $amount < 1) {
        throw new InvalidArgumentException('Atributo o cantidad de puntos no válidos.');
    }

    $column = muColumn('characters', $statColumns[$stat]);
    $characterStmt = $pdo->prepare(
        'SELECT ' . muColumn('characters', 'class') . ' FROM ' . muTable('characters')
        . ' WHERE ' . muColumn('characters', 'account_id') . ' = :account AND '
        . muColumn('characters', 'name') . ' = :character AND '
        . muColumn('characters', 'points') . ' >= :amount'
    );
    $characterStmt->execute([
        'account'   => $account,
        'character' => $character,
        'amount'    => $amount,
    ]);
    $characterClass = $characterStmt->fetchColumn();
    if ($characterClass === false) {
        throw new InvalidArgumentException('No hay suficientes puntos o el personaje no pertenece a esta cuenta.');
    }
    if ($stat === 'command' && ((int)$characterClass <= 63 || (int)$characterClass >= 67)) {
        throw new InvalidArgumentException('Este personaje no puede asignar puntos de comando.');
    }

    $pointsColumn = muColumn('characters', 'points');
    $sql = 'UPDATE ' . muTable('characters')
        . ' SET ' . $pointsColumn . ' = ' . $pointsColumn . ' - :amount_points, '
        . $column . ' = ' . $column . ' + :amount_stat WHERE '
        . muColumn('characters', 'account_id') . ' = :account AND '
        . muColumn('characters', 'name') . ' = :character AND '
        . $pointsColumn . ' >= :amount_check';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'amount_points' => $amount,
        'amount_stat'   => $amount,
        'account'       => $account,
        'character'     => $character,
        'amount_check'  => $amount,
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('No hay suficientes puntos o el personaje no pertenece a esta cuenta.');
    }
}
