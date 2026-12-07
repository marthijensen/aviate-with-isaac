<?php

declare(strict_types=1);

// Standalone local test entry point. Never include this from public/index.php.
require_once __DIR__ . '/LocalAuth.php';

header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

if (!LocalAuth::localRequest(PHP_SAPI, $_SERVER)) {
    http_response_code(403);
    echo 'Local developer router requires a direct localhost:8000 PHP development server.';
    return true;
}

$root = dirname(__DIR__, 2);
require_once $root . '/src/bootstrap.php';

$role = Env::get('AVIATE_DEV_ROLE', 'instructor');
$connections = [];
foreach (['READONLY', 'WRITE'] as $prefix) {
    $connections[] = [Env::get($prefix . '_DB_HOST'), Env::get($prefix . '_DB_USER'), Env::get($prefix . '_DB_PASSWORD')];
}
if (Env::get('AVIATE_DEV_MODE', '0') !== '1'
    || !in_array($role, ['instructor', 'admin'], true)
    || !LocalAuth::databaseMatches(Env::get('AVIATE_DEV_DB_REF'), Env::get('SUPABASE_URL'), $connections)) {
    http_response_code(403);
    echo 'Local development is disabled or the development database/role configuration does not match. See tools/local-dev/README.md.';
    return true;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH);
if (in_array($method, ['GET', 'HEAD'], true)
    && in_array($path, ['/login.css', '/account.css'], true)
    && is_file($root . '/public' . $path)) {
    return false;
}

// The normal Google Auth class is intentionally not loaded in this process.
// Only this dedicated router installs the test adapter, which is never persisted in a real account.
class_alias(LocalAuth::class, 'Auth');
function require_admin(): bool { return LocalAuth::requireAdmin(); }

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('AVIATEDEVSESSID');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => false,
    'httponly' => true, 'samesite' => 'Strict',
]);
if (!session_start()) {
    http_response_code(503);
    echo 'Local development session could not be started.';
    return true;
}

// Keep the existing CSRF checks and local-write guards in all feature handlers.
// A separate session cookie ensures this identity cannot be mistaken for a Google session.
if (empty($_SESSION['local_signed_out'])) { LocalAuth::activate($role); }

if ($path === '/logout') {
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
    } elseif (require_csrf('logout_csrf')) {
        $_SESSION = ['local_signed_out' => true];
        if (!session_regenerate_id(true)) {
            session_destroy();
            http_response_code(503);
            echo 'Local session could not be rotated.';
            return true;
        }
        LocalAuth::deactivate();
        redirect('/login', 303);
    }
    return true;
}

if ($path === '/login') {
    if (LocalAuth::user() !== null) {
        redirect('/dashboard', 303);
    } elseif ($method === 'GET') {
        $token = e(csrf_token('local_resume_csrf'));
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Local development</title><h1>Local development only</h1><p>You are signed out of your simulated developer session. Use the normal server command to test Google SSO.</p><form method="post" action="/login"><input type="hidden" name="csrf_token" value="' . $token . '"><button type="submit">Resume local testing</button></form></html>';
    } elseif ($method === 'POST') {
        if (require_csrf('local_resume_csrf')) {
            if (!session_regenerate_id(true)) {
                http_response_code(503);
                echo 'Local session could not be rotated.';
                return true;
            }
            $_SESSION = [];
            LocalAuth::activate($role);
            redirect('/dashboard', 303);
        }
    } else {
        http_response_code(405);
        header('Allow: GET, POST');
    }
    return true;
}

if (in_array($path, ['/auth/google', '/auth/callback'], true)) {
    http_response_code(404);
    echo 'Google authentication is available only through the normal application server.';
    return true;
}

if ($path !== '/app.css' && LocalAuth::user() === null) {
    if (in_array($method, ['GET', 'HEAD'], true)) {
        redirect('/login');
    } else {
        http_response_code(403);
        echo 'Resume local testing before submitting changes.';
    }
    return true;
}

app_router()->dispatch($method, $uri);
return true;
