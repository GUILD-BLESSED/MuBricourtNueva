<?php
declare(strict_types=1);

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function isAdminAuthenticated(): bool
{
    return !empty($_SESSION['is_admin']);
}

function authenticateAdmin(string $username, string $password, array $siteConfig): bool
{
    $configuredUser = (string)($siteConfig['admin_panel_user'] ?? '');
    $passwordHash = (string)($siteConfig['admin_pass_hash'] ?? '');
    if ($configuredUser === '' || $passwordHash === '' || !password_verify($password, $passwordHash)) {
        return false;
    }
    if (!hash_equals($configuredUser, $username)) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['is_admin'] = true;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return true;
}

function requireValidCsrfToken(): void
{
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        throw new RuntimeException('La solicitud expiró. Recarga la página e inténtalo de nuevo.');
    }
}
