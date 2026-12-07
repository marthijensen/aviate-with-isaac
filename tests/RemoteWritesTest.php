<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Auth.php';

function checkRemote(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}

putenv('AVIATE_LOCAL_WRITES=0');
putenv('AVIATE_REMOTE_WRITES=1');
putenv('GOOGLE_REDIRECT_URI=https://example.test/auth/callback');

$_SERVER['REMOTE_ADDR'] = '192.0.2.1';

session_start();
$_SESSION = [];

checkRemote(
    !application_writes_enabled(),
    'Unauthenticated writes must be blocked'
);

// Simulate a verified identity for testing only.
$userProperty = new ReflectionProperty(Auth::class, 'user');

$_SESSION = [
    'auth_id' => 'test-user',
    'auth_sub' => 'test-google-sub'
];

foreach (['admin', 'instructor'] as $role) {
    $userProperty->setValue(null, [
        'id' => 'test-user',
        'role' => $role
    ]);

    checkRemote(
        application_writes_enabled(),
        "Authenticated $role should be allowed"
    );
}

$userProperty->setValue(null, [
    'id' => 'test-user',
    'role' => 'unauthorized'
]);

checkRemote(
    !application_writes_enabled(),
    'Unauthorized role must be blocked'
);

$userProperty->setValue(null, [
    'id' => 'test-user',
    'role' => 'admin'
]);

$_SESSION['auth_id'] = 'different-user';

checkRemote(
    !application_writes_enabled(),
    'Mismatched identity must be blocked'
);

$_SESSION['auth_id'] = 'test-user';

putenv('AVIATE_REMOTE_WRITES=0');

checkRemote(
    !application_writes_enabled(),
    'Disabled remote writes must be blocked'
);

putenv('AVIATE_REMOTE_WRITES=1');
putenv('GOOGLE_REDIRECT_URI=http://example.test/auth/callback');

checkRemote(
    !application_writes_enabled(),
    'Non-HTTPS remote configuration must be blocked'
);

putenv('GOOGLE_REDIRECT_URI=https://example.test/auth/callback');

$_SESSION['schedule_csrf'] = 'expected-token';
$_POST = ['csrf_token' => 'invalid-token'];

ob_start();
app_router()->dispatch('POST', '/schedule');
ob_end_clean();

checkRemote(
    http_response_code() === 403,
    'Invalid CSRF token must be rejected'
);

$userProperty->setValue(null, null);
$_SESSION = [];

checkRemote(
    !application_writes_enabled(),
    'Signed-out writes must be blocked'
);

ob_start();
$blocked = Auth::handleRequest('POST', '/schedule');
ob_end_clean();

checkRemote(
    $blocked && http_response_code() === 403,
    'Unauthenticated scheduling request must be rejected'
);

session_destroy();

echo "All remote write security tests passed." . PHP_EOL;