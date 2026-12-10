<?php
declare(strict_types=1);

function getAdminShopItems(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT TOP 200 '
        . muColumn('shop_items', 'type') . ' AS [item_type], '
        . muColumn('shop_items', 'index') . ' AS [item_index], '
        . muColumn('shop_items', 'name') . ' AS [item_name], '
        . muColumn('shop_items', 'level') . ' AS [item_lvl], '
        . muColumn('shop_items', 'price') . ' AS [item_price], '
        . muColumn('shop_items', 'payment') . ' AS [item_pay], '
        . muColumn('shop_items', 'active') . ' AS [item_in_store] FROM '
        . muTable('shop_items') . ' ORDER BY ' . muColumn('shop_items', 'type')
        . ', ' . muColumn('shop_items', 'index')
    );
    return $stmt->fetchAll();
}

function setShopItemStatus(PDO $pdo, int $type, int $index, int $payment, bool $active): void
{
    $stmt = $pdo->prepare(
        'UPDATE ' . muTable('shop_items') . ' SET '
        . muColumn('shop_items', 'active') . ' = :active WHERE '
        . muColumn('shop_items', 'type') . ' = :type AND '
        . muColumn('shop_items', 'index') . ' = :item_index AND '
        . muColumn('shop_items', 'payment') . ' = :payment'
    );
    $stmt->execute([
        'active' => $active ? 1 : 0,
        'type' => $type,
        'item_index' => $index,
        'payment' => $payment,
    ]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('No se encontró el artículo de la tienda.');
    }
}

function createShopItem(PDO $pdo, array $input, array $upload): void
{
    $type = filter_var($input['item_type'] ?? null, FILTER_VALIDATE_INT);
    $index = filter_var($input['item_index'] ?? null, FILTER_VALIDATE_INT);
    $width = filter_var($input['item_x'] ?? null, FILTER_VALIDATE_INT);
    $height = filter_var($input['item_y'] ?? null, FILTER_VALIDATE_INT);
    $level = filter_var($input['item_lvl'] ?? null, FILTER_VALIDATE_INT);
    $price = filter_var($input['item_price'] ?? null, FILTER_VALIDATE_INT);
    $payment = filter_var($input['item_pay'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($input['item_name'] ?? ''));
    if ($type === false || $type < 0 || $type > 15 || $index === false || $index < 0
        || $width === false || $width < 1 || $width > 8 || $height === false || $height < 1 || $height > 15
        || $level === false || $level < 0 || $level > 15 || $price === false || $price < 0
        || $payment === false || $payment < 0 || $payment > 4
        || $name === '' || mb_strlen($name, 'UTF-8') > 30) {
        throw new InvalidArgumentException('Completa los atributos del objeto con valores válidos.');
    }
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$upload['tmp_name'])) {
        throw new InvalidArgumentException('Selecciona una imagen válida para el objeto.');
    }
    if ((int)$upload['size'] < 1 || (int)$upload['size'] > 1048576) {
        throw new InvalidArgumentException('La imagen debe pesar como máximo 1 MB.');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fileInfo->file((string)$upload['tmp_name']);
    $extensions = ['image/gif' => 'gif', 'image/png' => 'png', 'image/jpeg' => 'jpg'];
    if (!isset($extensions[$mime])) {
        throw new InvalidArgumentException('La imagen debe ser GIF, PNG o JPEG.');
    }
    $imageSize = getimagesize((string)$upload['tmp_name']);
    if ($imageSize === false || $imageSize[0] > 128 || $imageSize[1] > 128) {
        throw new InvalidArgumentException('La imagen debe medir como máximo 128 x 128 píxeles.');
    }

    $nameForFile = 'item_' . $type . '_' . $index . '_' . bin2hex(random_bytes(5))
        . '.' . $extensions[$mime];
    $directory = dirname(__DIR__) . '/items2/' . $type;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo crear el directorio de imágenes de la tienda.');
    }
    $destination = $directory . '/' . $nameForFile;
    if (!move_uploaded_file((string)$upload['tmp_name'], $destination)) {
        throw new RuntimeException('No se pudo guardar la imagen del objeto.');
    }

    $itemValues = [
        'type' => $type,
        'index' => $index,
        'name' => $name,
        'width' => $width,
        'height' => $height,
        'serial' => random_bytes(4),
        'level' => $level,
        'option' => (int)($input['item_opc'] ?? 0),
        'excellent' => (int)($input['item_exc'] ?? 0),
        'luck' => !empty($input['item_luck']) ? 1 : 0,
        'skill' => !empty($input['item_skill']) ? 1 : 0,
        'option_380' => !empty($input['item_380']) ? 1 : 0,
        'harmony' => !empty($input['item_harmony']) ? 1 : 0,
        'price' => $price,
        'payment' => $payment,
        'durability' => max(0, min(255, (int)($input['item_dur'] ?? 0))),
        'sockets' => !empty($input['item_soc']) ? 1 : 0,
        'socket_count' => max(0, min(5, (int)($input['item_num_soc'] ?? 0))),
        'ancient' => max(0, min(3, (int)($input['item_anc'] ?? 0))),
        'required_class' => max(0, min(999, (int)($input['item_req_class'] ?? 999))),
        'image' => $nameForFile,
        'image_encoded' => file_get_contents($destination),
        'active' => !empty($input['active']) ? 1 : 0,
    ];
    $columns = [];
    $parameters = [];
    foreach ($itemValues as $key => $value) {
        $columns[] = muColumn('shop_items', $key);
        $parameters[] = ':' . $key;
    }

    try {
        $duplicate = $pdo->prepare(
            'SELECT 1 FROM ' . muTable('shop_items') . ' WHERE '
            . muColumn('shop_items', 'type') . ' = :type AND '
            . muColumn('shop_items', 'index') . ' = :item_index AND '
            . muColumn('shop_items', 'payment') . ' = :payment'
        );
        $duplicate->execute(['type' => $type, 'item_index' => $index, 'payment' => $payment]);
        if ($duplicate->fetchColumn() !== false) {
            throw new InvalidArgumentException('Ya existe un objeto con esa categoría, índice y moneda.');
        }

        $insert = $pdo->prepare(
            'INSERT INTO ' . muTable('shop_items') . ' (' . implode(', ', $columns) . ') VALUES ('
            . implode(', ', $parameters) . ')'
        );
        $insert->execute($itemValues);
    } catch (Throwable $error) {
        unlink($destination);
        throw $error;
    }
}
