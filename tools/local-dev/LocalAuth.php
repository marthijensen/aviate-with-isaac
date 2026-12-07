<?php

declare(strict_types=1);

/** Test-only adapter for the Auth interface used by the existing application views. */
final class LocalAuth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        return self::$user;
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

    /** Check the PHP development server's binding as well as the incoming request. */
    public static function localRequest(string $sapi, array $server): bool
    {
        if ($sapi !== 'cli-server'
            || ($server['SERVER_NAME'] ?? '') !== 'localhost'
            || (string) ($server['SERVER_PORT'] ?? '') !== '8000'
            || !in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            || ($server['HTTP_HOST'] ?? '') !== 'localhost:8000') {
            return false;
        }
        foreach (['HTTP_FORWARDED', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_REAL_IP'] as $header) {
            if (isset($server[$header])) { return false; }
        }
        return (!isset($server['HTTP_ORIGIN']) || $server['HTTP_ORIGIN'] === 'http://localhost:8000')
            && ($server['HTTP_SEC_FETCH_SITE'] ?? '') !== 'cross-site';
    }

    /** Match all configured database destinations to the explicitly selected dev project. */
    public static function databaseMatches(string $ref, string $url, array $connections): bool
    {
        if (!preg_match('/\A[a-z0-9]{20}\z/', $ref)
            || rtrim($url, '/') !== 'https://' . $ref . '.supabase.co') {
            return false;
        }
        foreach ($connections as $i => $connection) {
            [$host, $user, $password] = $connection;
            if ($i !== 0 && $host === '' && $user === '' && $password === '') {
                continue; // A read-only developer does not need a writer connection.
            }
            if ($host === '' || $user === '' || $password === '') { return false; }
            $expectedRole = $i === 0 ? 'readonly_user' : 'aviate_writer';
            if ($host === 'db.' . $ref . '.supabase.co' && $user === $expectedRole) {
                continue;
            }
            if (preg_match('/\A[a-z0-9-]+\.pooler\.supabase\.com\z/', $host)
                && $user === $expectedRole . '.' . $ref) {
                continue;
            }
            return false;
        }
        return count($connections) > 0;
    }

    public static function activate(string $role): void
    {
        if (!in_array($role, ['instructor', 'admin'], true)) {
            throw new InvalidArgumentException('Invalid development role.');
        }
        self::$user = [
            'id' => 'local-development',
            'email' => 'developer@example.invalid',
            'full_name' => 'Developer (LOCAL DEV ONLY)',
            'role' => $role,
        ];
    }

    public static function deactivate(): void
    {
        self::$user = null;
    }
}
