<?php
declare(strict_types=1);

/**
 * MuBricourt - Configuración Principal (PHP 8.x + PDO)
 */

// Tipo de motor PDO: 'sqlsrv' (SQL Server / MSSQL) o 'mysql' (MariaDB / MySQL)
define('DB_DRIVER', 'sqlsrv');
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '1433');
define('DB_NAME', 'MuOnline');
define('DB_USER', 'sa');
define('DB_PASS', '');
define('DB_CHARSET', 'UTF-8');

// Configuración de tablas de monedas del servidor (rellena el nombre de tabla según tu BD)
// Ejemplo habitual en servidores Season 12+: 'CashShopData', 'T_MUCore_CashShop', 'MEMB_INFO', etc.
$muCoinsConfig = [
    'wcoins' => [
        'table'           => '', // Ej: 'CashShopData'
        'account_column'  => 'AccountID', // Ej: 'AccountID' o 'memb___id'
        'amount_column'   => 'WCoinC',    // Ej: 'WCoinC' o 'WCoins'
    ],
    'wpoints' => [
        'table'           => '', // Ej: 'CashShopData'
        'account_column'  => 'AccountID', // Ej: 'AccountID' o 'memb___id'
        'amount_column'   => 'WCoinP',    // Ej: 'WCoinP' o 'WPoints'
    ],
    'goblin_points' => [
        'table'           => '', // Ej: 'CashShopData'
        'account_column'  => 'AccountID', // Ej: 'AccountID' o 'memb___id'
        'amount_column'   => 'GoblinPoint', // Ej: 'GoblinPoint' o 'GP'
    ],
];

// Variables directas por si algún módulo las consulta de forma individual
$tablaWCoins        = &$muCoinsConfig['wcoins']['table'];
$tablaWPoints       = &$muCoinsConfig['wpoints']['table'];
$tablaGoblinPoints  = &$muCoinsConfig['goblin_points']['table'];

// Configuración general del sitio y sistema de noticias estilo MuCore
$siteConfig = [
    'site_name'        => 'MuBricourt',
    'news_storage'     => __DIR__ . '/news/data/mucore_news.json',
    'news_per_page'    => 10,
    'admin_panel_user' => 'admin',
    // Cambia este hash usando password_hash('TuClaveSegura', PASSWORD_DEFAULT)
    'admin_pass_hash'  => '$2y$12$exampleReplaceWithPasswordHashGeneratedInPhp8x00000000000000',
];

/**
 * Obtiene una conexión PDO reutilizable y segura.
 *
 * @throws PDOException
 */
function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_DRIVER === 'sqlsrv') {
        $dsn = sprintf('sqlsrv:Server=%s,%s;Database=%s;TrustServerCertificate=1', DB_HOST, DB_PORT, DB_NAME);
    } else {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}
