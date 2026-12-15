<?php
// Common setup for every page: config, database, session, helpers.
declare(strict_types=1);

$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('app/config.php fehlt. Bitte app/config.sample.php kopieren und ausfüllen.');
}
$CONFIG = require $configFile;

require_once __DIR__ . '/SimGridDriver.php';
require_once __DIR__ . '/model.php';
require_once __DIR__ . '/demo.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/layout.php';

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $pdo = new PDO($CONFIG['db_dsn'], $CONFIG['db_user'] ?? null, $CONFIG['db_pass'] ?? null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
        migrate($pdo);
    }
    return $pdo;
}

/**
 * Small schema updates for databases created by an older version.
 * Each entry: table, new column, column definition. Runs only when the column is missing.
 */
function migrate(PDO $pdo): void
{
    $changes = [
        ['communities', 'logo_url', 'VARCHAR(500) NULL'],
    ];
    foreach ($changes as [$table, $column, $def]) {
        try {
            $pdo->query("SELECT $column FROM $table LIMIT 0");
        } catch (PDOException $e) {
            try {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $column $def");
            } catch (PDOException $e) {
                // table does not exist yet (fresh install): install.php creates it
            }
        }
    }
}

/** Run a query with parameters and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Base path of the app, so it also works in a subfolder. */
function base_url(string $path = ''): string
{
    $root = realpath(__DIR__ . '/..');
    $doc  = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $base = ($doc !== '' && strpos($root, $doc) === 0) ? str_replace('\\', '/', substr($root, strlen($doc))) : '';
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

// ---- Session, login, CSRF -------------------------------------------------

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $user = q('SELECT id, username, role FROM users WHERE id = ?', [$_SESSION['user_id']])->fetch() ?: null;
        }
    }
    return $user;
}

function is_superadmin(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === 'superadmin';
}

function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        redirect(base_url('login.php') . '?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    return $u;
}

function require_superadmin(): array
{
    $u = require_login();
    if ($u['role'] !== 'superadmin') {
        http_response_code(403);
        exit('Nur für den Super-Admin.');
    }
    return $u;
}

/** May the current user manage this community? */
function can_manage_community(int $communityId): bool
{
    $u = current_user();
    if ($u === null) {
        return false;
    }
    if ($u['role'] === 'superadmin') {
        return true;
    }
    return (bool)q('SELECT 1 FROM community_admins WHERE community_id = ? AND user_id = ?', [$communityId, $u['id']])->fetchColumn();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültiges Formular. Bitte Seite neu laden.');
    }
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
