<?php

declare(strict_types=1);

/** Google OpenID Connect and server-side application authorization. */
final class Auth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function isGoogleAuthenticated(): bool
    {
        return in_array(
            self::$user['role'] ?? null,
            ['admin', 'instructor'],
            true
        )
            && isset($_SESSION['auth_id'], $_SESSION['auth_sub'])
            && $_SESSION['auth_id'] === (self::$user['id'] ?? null);
    }

    public static function requireAdmin(): bool
    {
        if ((self::$user['role'] ?? null) === 'admin') {
            return true;
        }
        http_response_code(403);
        echo 'Administrator access required.';
        return false;
    }

    /** Return true when the request was handled or rejected; false to dispatch. */
    public static function handleRequest(string $method, string $uri): bool
    {
        $method = strtoupper($method);
        $path = parse_url($uri, PHP_URL_PATH);
        // The existing public stylesheet contains no private data.
        if ($path === '/app.css' && in_array($method, ['GET', 'HEAD'], true)) {
            return false;
        }

        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');

        try {
            self::startSession();
            self::refreshUser();
            switch ($path) {
                case '/login':
                    if ($method !== 'GET') { return self::methodNotAllowed('GET'); }
                    if (self::$user !== null) { redirect('/dashboard'); return true; }
                    self::loginPage();
                    return true;
                case '/auth/google':
                    if ($method !== 'POST') { return self::methodNotAllowed('POST'); }
                    if (self::$user !== null) { redirect('/dashboard', 303); return true; }
                    if (require_csrf('login_csrf')) { self::beginGoogle(); }
                    return true;
                case '/auth/callback':
                    if ($method !== 'GET') { return self::methodNotAllowed('GET'); }
                    self::callback();
                    return true;
                case '/logout':
                    if ($method !== 'POST') { return self::methodNotAllowed('POST'); }
                    if (require_csrf('logout_csrf')) { self::logout(); }
                    return true;
            }

            if (self::$user === null) {
                if (in_array($method, ['GET', 'HEAD'], true)) {
                    redirect('/login');
                } else {
                    http_response_code(403);
                    echo 'Sign in before submitting changes.';
                }
                return true;
            }
            return false;
        } catch (Throwable $exception) {
            // Do not log provider responses, credentials, or token contents.
            error_log('Aviate authentication failed: ' . get_class($exception));
            http_response_code(503);
            echo 'Authentication is temporarily unavailable. Please try again.';
            return true;
        }
    }

    private static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) { return; }
        $redirect = Env::get('GOOGLE_REDIRECT_URI');
        $secure = parse_url($redirect, PHP_URL_SCHEME) === 'https';
        // Plain HTTP is permitted only for the local development callback.
        if (!$secure && ($redirect !== 'http://localhost:8000/auth/callback'
            || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true))) {
            throw new RuntimeException('HTTPS required outside local development.');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('AVIATESESSID');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $secure,
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!session_start()) { throw new RuntimeException('Session unavailable.'); }
    }

    private static function client(): Google\Client
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!is_file($autoload)) { throw new RuntimeException('Run composer install.'); }
        require_once $autoload;
        $client = new Google\Client();
        foreach (['GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_REDIRECT_URI'] as $key) {
            if (Env::get($key) === '') { throw new RuntimeException('OAuth configuration missing.'); }
        }
        $client->setClientId(Env::get('GOOGLE_CLIENT_ID'));
        $client->setClientSecret(Env::get('GOOGLE_CLIENT_SECRET'));
        $client->setRedirectUri(Env::get('GOOGLE_REDIRECT_URI'));
        $client->setScopes(['openid', 'email', 'profile']);
        $client->setAccessType('online');
        $client->setPrompt('select_account');
        return $client;
    }

    private static function loginPage(): void
    {
        $error_message = (string) ($_SESSION['login_error'] ?? '');
        unset($_SESSION['login_error']);
        require dirname(__DIR__) . '/views/login.php';
    }

    private static function beginGoogle(): void
    {
        $client = self::client();
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['oauth'] = ['state' => $state, 'nonce' => $nonce,
            'verifier' => $verifier, 'expires' => time() + 600];
        $client->setState($state);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $url = $client->createAuthUrl(null, [
            'nonce' => $nonce, 'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        redirect($url, 303);
    }

    private static function callback(): void
    {
        $flow = $_SESSION['oauth'] ?? null;
        unset($_SESSION['oauth']); // One use only, including failed callbacks.
        $state = $_GET['state'] ?? null;
        $code = $_GET['code'] ?? null;
        if (!is_array($flow) || !is_string($state) || !is_string($code)
            || $code === '' || isset($_GET['error']) || $flow['expires'] < time()
            || !hash_equals($flow['state'], $state)) {
            self::deny('Sign-in was cancelled or expired. Please try again.');
            return;
        }
        $client = self::client();
        $tokens = $client->fetchAccessTokenWithAuthCode($code, $flow['verifier']);
        if (!is_array($tokens) || isset($tokens['error']) || !is_string($tokens['id_token'] ?? null)) {
            self::deny('Google sign-in failed. Please try again.');
            return;
        }
        $claims = $client->verifyIdToken($tokens['id_token']);
        // The library verifies the signature and audience; explicitly enforce
        // issuer, expiration, nonce and verified Gmail identity as well.
        if (!is_array($claims) || !self::validClaims($claims, $flow['nonce'], Env::get('GOOGLE_CLIENT_ID'))) {
            self::deny('Google identity could not be verified.');
            return;
        }
        $email = strtolower(trim($claims['email']));
        $sub = $claims['sub'];
        $user = self::authorizeIdentity($email, $sub);
        if ($user === null) {
            self::deny('This Google account is not authorized to access Aviate with Isaac.');
            return;
        }
        if (!session_regenerate_id(true)) { throw new RuntimeException('Session rotation failed.'); }
        $_SESSION = [
            'auth_id' => $user['id'], 'auth_sub' => $sub,
            'auth_started' => time(), 'auth_seen' => time(),
        ];
        self::$user = $user;
        redirect('/dashboard', 303);
    }

    /** Call only with claims already cryptographically verified by Google Client. */
    public static function validClaims(array $claims, string $nonce, string $audience): bool
    {
        return $audience !== '' && ($claims['aud'] ?? null) === $audience
            && in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            && is_int($claims['exp'] ?? null) && $claims['exp'] > time()
            && is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce'])
            && ($claims['email_verified'] ?? false) === true
            && is_string($claims['email'] ?? null)
            && filter_var($claims['email'], FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with(strtolower($claims['email']), '@gmail.com')
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== '';
    }

    private static function authorizeIdentity(string $email, string $sub): ?array
    {
        $reader = ReadOnlyDatabase::connect();
        $stmt = $reader->prepare('SELECT id, email, full_name, role, google_sub
            FROM aviate_auth.app_users WHERE email = :email AND is_active');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        if (!$row || !in_array($row['role'], ['admin', 'instructor'], true)) { return null; }
        if ($row['google_sub'] === null) {
            // Existing writer can bind only an active, previously unbound account.
            // The predicate also prevents overwriting a concurrent first login.
            $writer = WriteDatabase::connect();
            $bind = $writer->prepare('UPDATE aviate_auth.app_users SET google_sub = :sub
                WHERE id = :id AND is_active AND google_sub IS NULL');
            $bind->execute(['sub' => $sub, 'id' => $row['id']]);
            // Re-read the binding from the database; do not trust the update alone.
            $stmt = $writer->prepare('SELECT id, email, full_name, role, google_sub
                FROM aviate_auth.app_users WHERE id = :id AND is_active');
            $stmt->execute(['id' => $row['id']]);
            $row = $stmt->fetch();
        }
        if (!$row || $row['email'] !== $email || $row['google_sub'] !== $sub
            || !in_array($row['role'], ['admin', 'instructor'], true)) { return null; }
        return $row;
    }

    private static function refreshUser(): void
    {
        if (!isset($_SESSION['auth_id'], $_SESSION['auth_sub'])) { return; }
        // 30 minutes idle, maximum eight hours per sign-in.
        if (time() - (int) ($_SESSION['auth_seen'] ?? 0) > 1800
            || time() - (int) ($_SESSION['auth_started'] ?? 0) > 28800) {
            self::clearSession();
            self::startSession();
            return;
        }
        $stmt = ReadOnlyDatabase::connect()->prepare('SELECT id, email, full_name, role
            FROM aviate_auth.app_users WHERE id = :id AND google_sub = :sub AND is_active');
        $stmt->execute(['id' => $_SESSION['auth_id'], 'sub' => $_SESSION['auth_sub']]);
        $row = $stmt->fetch();
        if (!$row || !in_array($row['role'], ['admin', 'instructor'], true)) {
            self::clearSession();
            self::startSession();
            return;
        }
        self::$user = $row;
        $_SESSION['auth_seen'] = time();
    }

    private static function deny(string $message): void
    {
        // A denied callback must not retain any earlier authentication.
        $_SESSION = [];
        self::$user = null;
        if (!session_regenerate_id(true)) { throw new RuntimeException('Session rotation failed.'); }
        $_SESSION['login_error'] = $message;
        redirect('/login', 303);
    }

    private static function clearSession(): void
    {
        $_SESSION = [];
        self::$user = null;
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $params['path'],
            'domain' => $params['domain'], 'secure' => $params['secure'],
            'httponly' => $params['httponly'], 'samesite' => 'Lax',
        ]);
        session_destroy();
        unset($_COOKIE[session_name()]);
        session_id('');
    }

    private static function logout(): void
    {
        // Implements Scott's logout.php plan: clear the session, destroy it,
        // and redirect to the login page through the existing front controller.
        self::clearSession();
        redirect('/login', 303);
    }

    private static function methodNotAllowed(string $allowed): bool
    {
        http_response_code(405);
        header('Allow: ' . $allowed);
        echo 'Method Not Allowed';
        return true;
    }
}

/** For future admin-only route handlers. */
function require_admin(): bool
{
    return Auth::requireAdmin();
}
