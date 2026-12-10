<?php
declare(strict_types=1);

function envValue(string $name, string $default = ''): string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

define('DB_HOST', envValue('MU_DB_HOST', '127.0.0.1'));
define('DB_PORT', envValue('MU_DB_PORT', '1433'));
define('DB_NAME', envValue('MU_DB_NAME', 'MuOnline'));
define('DB_USER', envValue('MU_DB_USER'));
define('DB_PASS', envValue('MU_DB_PASS'));
define('MU_GAME_HOST', envValue('MU_GAME_HOST', '127.0.0.1'));
define('MU_GAME_PORT', max(1, min(65535, (int)envValue('MU_GAME_PORT', '55900'))));
define('MU_DB_TRUST_CERT', envValue('MU_DB_TRUST_CERT', '0') === '1');

$muSchema = [
    'accounts' => [
        'table' => 'MEMB_INFO',
        'id' => 'memb___id',
        'password' => 'memb__pwd',
        'name' => 'memb_name',
        'identity' => 'sno__numb',
        'country' => 'post_code',
        'address' => 'addr_info',
        'address_detail' => 'addr_deta',
        'telephone' => 'tel__numb',
        'phone' => 'phon_numb',
        'email' => 'mail_addr',
        'password_question' => 'fpas_ques',
        'password_answer' => 'fpas_answ',
        'job_code' => 'job__code',
        'application_date' => 'appl_days',
        'modified_date' => 'modi_days',
        'out_date' => 'out__days',
        'true_date' => 'true_days',
        'email_verified' => 'mail_chek',
        'blocked' => 'bloc_code',
        'control' => 'ctl1_code',
        'level' => 'accountlevel',
        'expires' => 'accountexpiredate',
    ],
    'account_status' => [
        'table' => 'MEMB_STAT',
        'id' => 'memb___id',
        'connected' => 'ConnectStat',
    ],
    'characters' => [
        'table' => 'Character',
        'account_id' => 'AccountID',
        'name' => 'Name',
        'class' => 'Class',
        'level' => 'cLevel',
        'resets' => 'ResetCount',
        'master_resets' => 'MasterResetCount',
        'points' => 'leveluppoint',
        'experience' => 'experience',
        'map' => 'MapNumber',
        'map_x' => 'MapPosX',
        'map_y' => 'MapPosY',
        'inventory' => 'Inventory',
        'magic_list' => 'MagicList',
        'money' => 'Money',
        'control' => 'CtlCode',
        'pk_level' => 'pklevel',
        'strength' => 'Strength',
        'dexterity' => 'Dexterity',
        'vitality' => 'Vitality',
        'energy' => 'Energy',
        'command' => 'Leadership',
    ],
    'guilds' => [
        'table' => 'Guild',
        'name' => 'G_Name',
        'score' => 'G_Score',
        'master' => 'G_Master',
    ],
    'shop_items' => [
        'table' => 'Webshop_Items',
        'type' => 'item_type',
        'index' => 'item_index',
        'name' => 'item_name',
        'level' => 'item_lvl',
        'price' => 'item_price',
        'payment' => 'item_pay',
        'active' => 'item_in_store',
        'width' => 'item_x',
        'height' => 'item_y',
        'serial' => 'item_serial',
        'option' => 'item_opc',
        'excellent' => 'item_exc',
        'luck' => 'item_luck',
        'skill' => 'item_skill',
        'option_380' => 'item_380',
        'harmony' => 'item_harmony',
        'sockets' => 'item_soc',
        'socket_count' => 'item_num_soc',
        'ancient' => 'item_anc',
        'durability' => 'item_dur',
        'required_class' => 'item_req_class',
        'image' => 'item_img',
        'image_encoded' => 'item_img_enc',
    ],
    'warehouse' => [
        'table' => 'warehouse',
        'account_id' => 'AccountID',
        'items' => 'Items',
        'money' => 'Money',
        'warehouse_version' => 'Warehouse',
    ],
    'vip' => [
        'free_level' => 1,
        'free_days' => 90,
        'required_resets' => 5000,
        'required_master_resets' => 500,
        'required_zen' => 2000000000,
        'required_jewels_each' => 5,
        'jewel_items' => [
            'soul' => '1f1000',
            'bless' => '1e1000',
            'harmony' => '2a0096',
            'guardian' => '1f004b',
            'life' => '100000',
            'chaos' => '0f0000',
        ],
    ],
    'chat' => [
        'table' => 'chat',
        'name' => 'name',
        'ip' => 'ip',
        'message' => 'msg',
        'date' => 'date_msg',
    ],
    'raffles' => [
        'table' => 'Rifas_System',
        'id' => 'id',
        'name' => 'Nombre',
        'date' => 'fecha_rifa',
        'type' => 'tipo',
        'ticket_count' => 'tickets',
        'prize' => 'premio',
        'active' => 'rifa_on_off',
    ],
    'raffle_tickets' => [
        'table' => 'Rifas_System2',
        'id' => 'id',
        'name' => 'Nombre',
        'registered' => 'tickets_reg',
        'available' => 'tickets_dis',
        'sold' => 'tickets_com',
    ],
    'raffle_entries' => [
        'table' => 'Rifas_System3',
        'id' => 'id',
        'name' => 'Nombre',
        'number' => 'numero',
        'account' => 'usuario',
        'payment' => 'pago',
    ],
    'raffle_winners' => [
        'table' => 'Rifas_System4',
        'id' => 'id',
        'name' => 'Nombre',
        'winning_number' => 'numero_ganador',
    ],
    'raffle_payments' => [
        'credit_table' => 'Memb_Credits',
        'credit_account' => 'AccountID',
        'credits' => 'Credits',
        'pcpoint_table' => 'PCPointData',
        'pcpoint_account' => 'AccountID',
        'pcpoints' => 'Pcpoint',
    ],
];

$muRaffleConfig = [
    'credit_ticket_cost' => 50,
    'pcpoint_ticket_cost' => 30,
];

$muSkillConfig = [
    'empty_slots' => ['ff00ff', 'ff0000'],
    'class_skills' => [
        2 => ['260000', '280000', '2d0000', 'e90000'],
        17 => ['e80000'],
        18 => ['e80000'],
        33 => ['2e0000', '330000', '340000', '4d0000', 'ea0000', 'eb0000'],
        34 => ['2e0000', '330000', '340000', '4d0000', 'ea0000', 'eb0000'],
        48 => ['ed0000'],
        50 => ['ed0000'],
        64 => ['4a0000', '4e0000'],
        66 => ['4a0000', '4e0000'],
    ],
    'names' => [
        '260000' => 'Decay',
        '280000' => 'Nova',
        '2d0000' => 'Mana Glaive',
        'e80000' => 'Swash Of Destruction',
        'e90000' => 'Horse Power',
        '2e0000' => 'Starfall',
        '330000' => 'Ice Arrow',
        '340000' => 'Penetration',
        '4d0000' => 'Non-Shade Arrow',
        'ea0000' => 'Reduce Dmg Shield',
        'eb0000' => 'Five Shots',
        'ed0000' => 'Gigantic Storm',
        '4a0000' => 'Fire Blast',
        '4e0000' => 'Fire Tornado',
    ],
];

$muCoinsConfig = [
    'wcoins' => [
        'table'          => envValue('MU_WCOINS_TABLE'),
        'account_column' => envValue('MU_WCOINS_ACCOUNT_COLUMN', 'AccountID'),
        'amount_column'  => envValue('MU_WCOINS_AMOUNT_COLUMN', 'WCoinC'),
    ],
    'wpoints' => [
        'table'          => envValue('MU_WPOINTS_TABLE'),
        'account_column' => envValue('MU_WPOINTS_ACCOUNT_COLUMN', 'AccountID'),
        'amount_column'  => envValue('MU_WPOINTS_AMOUNT_COLUMN', 'WCoinP'),
    ],
    'goblin_points' => [
        'table'          => envValue('MU_GOBLIN_POINTS_TABLE'),
        'account_column' => envValue('MU_GOBLIN_POINTS_ACCOUNT_COLUMN', 'AccountID'),
        'amount_column'  => envValue('MU_GOBLIN_POINTS_AMOUNT_COLUMN', 'GoblinPoint'),
    ],
    'credits' => [
        'table'          => envValue('MU_CREDITS_TABLE', 'memb_credits'),
        'account_column' => envValue('MU_CREDITS_ACCOUNT_COLUMN', 'memb___id'),
        'amount_column'  => envValue('MU_CREDITS_AMOUNT_COLUMN', 'credits'),
    ],
    'scredits' => [
        'table'          => envValue('MU_SCREDITS_TABLE', 'memb_scredits'),
        'account_column' => envValue('MU_SCREDITS_ACCOUNT_COLUMN', 'memb___sid'),
        'amount_column'  => envValue('MU_SCREDITS_AMOUNT_COLUMN', 'scredits'),
    ],
    'pcpoints' => [
        'table'          => envValue('MU_PCPOINTS_TABLE', 'PCPointData'),
        'account_column' => envValue('MU_PCPOINTS_ACCOUNT_COLUMN', 'AccountID'),
        'amount_column'  => envValue('MU_PCPOINTS_AMOUNT_COLUMN', 'Pcpoint'),
    ],
];

$siteConfig = [
    'site_name'        => envValue('MU_SITE_NAME', 'MuBricourt'),
    'news_storage'     => envValue('MU_NEWS_STORAGE', __DIR__ . '/news/data/mucore_news.json'),
    'news_per_page'    => 10,
    'admin_panel_user' => envValue('MU_ADMIN_USER'),
    'admin_pass_hash'  => envValue('MU_ADMIN_PASSWORD_HASH'),
];

function muTable(string $group): string
{
    global $muSchema;
    if (!isset($muSchema[$group]['table'])) {
        throw new InvalidArgumentException('No existe una tabla configurada para: ' . $group);
    }
    return quoteSqlIdentifier((string)$muSchema[$group]['table']);
}

function muColumn(string $group, string $column): string
{
    global $muSchema;
    if (!isset($muSchema[$group][$column]) || $column === 'table') {
        throw new InvalidArgumentException('No existe una columna configurada para: ' . $group . '.' . $column);
    }
    return quoteSqlIdentifier((string)$muSchema[$group][$column]);
}

function quoteSqlIdentifier(string $identifier): string
{
    $parts = explode('.', $identifier);
    if (count($parts) > 2) {
        throw new InvalidArgumentException('Identificador SQL no válido en config.php: ' . $identifier);
    }
    foreach ($parts as $part) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $part)) {
            throw new InvalidArgumentException('Identificador SQL no válido en config.php: ' . $identifier);
        }
    }
    return implode('.', array_map(static fn(string $part): string => '[' . $part . ']', $parts));
}

function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!in_array('sqlsrv', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('El controlador PDO_SQLSRV no está instalado.');
    }
    if (DB_USER === '' || DB_PASS === '') {
        throw new RuntimeException('Configura MU_DB_USER y MU_DB_PASS en el entorno del servidor.');
    }

    $server = DB_HOST;
    if (DB_PORT !== '') {
        $server .= ',' . DB_PORT;
    }
    $dsn = sprintf(
        'sqlsrv:Server=%s;Database=%s;TrustServerCertificate=%d',
        $server,
        DB_NAME,
        MU_DB_TRUST_CERT ? 1 : 0
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}
