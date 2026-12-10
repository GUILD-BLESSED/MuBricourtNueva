<?php
declare(strict_types=1);

/**
 * Helper de monedas (WCoins, WPoints, Goblin Points) con PDO y validación de identificadores.
 */

function sanitizeSqlIdentifier(string $identifier): ?string
{
    $clean = trim($identifier);
    if ($clean === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $clean)) {
        return null;
    }
    return $clean;
}

function getCoinEntryConfig(string $coinKey, array $muCoinsConfig): ?array
{
    if (!isset($muCoinsConfig[$coinKey])) {
        return null;
    }

    $cfg = $muCoinsConfig[$coinKey];
    $table = sanitizeSqlIdentifier((string)($cfg['table'] ?? ''));
    $accCol = sanitizeSqlIdentifier((string)($cfg['account_column'] ?? 'AccountID'));
    $amtCol = sanitizeSqlIdentifier((string)($cfg['amount_column'] ?? ''));

    if ($table === null || $accCol === null || $amtCol === null) {
        return null;
    }

    return [
        'table'   => $table,
        'acc_col' => $accCol,
        'amt_col' => $amtCol,
    ];
}

function getAccountCoins(PDO $pdo, string $accountId, array $muCoinsConfig): array
{
    $result = [
        'wcoins'        => 0,
        'wpoints'       => 0,
        'goblin_points' => 0,
        'configured'    => [
            'wcoins'        => false,
            'wpoints'       => false,
            'goblin_points' => false,
        ],
    ];

    foreach (['wcoins', 'wpoints', 'goblin_points'] as $coinKey) {
        $entry = getCoinEntryConfig($coinKey, $muCoinsConfig);
        if ($entry === null) {
            continue;
        }

        $result['configured'][$coinKey] = true;
        $sql = sprintf(
            'SELECT TOP 1 [%s] AS balance FROM [%s] WHERE [%s] = :account',
            $entry['amt_col'],
            $entry['table'],
            $entry['acc_col']
        );

        if (DB_DRIVER !== 'sqlsrv') {
            $sql = sprintf(
                'SELECT `%s` AS balance FROM `%s` WHERE `%s` = :account LIMIT 1',
                $entry['amt_col'],
                $entry['table'],
                $entry['acc_col']
            );
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':account' => $accountId]);
        $row = $stmt->fetch();

        if ($row !== false && isset($row['balance'])) {
            $result[$coinKey] = (int)$row['balance'];
        }
    }

    return $result;
}
