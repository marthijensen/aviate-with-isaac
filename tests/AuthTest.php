<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/src/Auth.php';
$valid = ['aud' => 'test-client', 'iss' => 'https://accounts.google.com',
    'exp' => time() + 300, 'nonce' => 'test-nonce', 'email_verified' => true,
    'email' => 'test@gmail.com', 'sub' => 'test-sub'];
$failures = 0;
function checkAuth(bool $ok, string $label): void {
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) { $failures++; }
}
checkAuth(Auth::validClaims($valid, 'test-nonce', 'test-client'), 'Valid verified identity claims');
foreach (['aud'=>'other-client','iss'=>'other-issuer','exp'=>time()-1,'nonce'=>'other-nonce',
    'email_verified'=>false,'email'=>'test@example.com','sub'=>''] as $key=>$value) {
    $bad = $valid; $bad[$key] = $value;
    checkAuth(!Auth::validClaims($bad, 'test-nonce', 'test-client'), 'Reject invalid ' . $key);
}
checkAuth(!Auth::validClaims($valid, 'test-nonce', ''), 'Reject missing client configuration');
checkAuth(Auth::user() === null, 'No authenticated user by default');
exit($failures ? 1 : 0);
