<?php

declare(strict_types=1);
require_once __DIR__ . '/LocalAuth.php';
$failures = 0;
$results = [];
function check(bool $ok, string $message): void {
    global $failures, $results;
    $results[] = ($ok ? 'PASS ' : 'FAIL ') . $message;
    if (!$ok) { $failures++; }
}
$server = ['SERVER_NAME'=>'localhost','SERVER_PORT'=>'8000','REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost:8000'];
check(LocalAuth::localRequest('cli-server', $server), 'Direct localhost accepted');
check(LocalAuth::localRequest('cli-server', array_replace($server, ['REMOTE_ADDR'=>'::1'])), 'IPv6 loopback accepted');
check(!LocalAuth::localRequest('fpm-fcgi', $server), 'Production PHP rejected');
foreach (['SERVER_NAME'=>'0.0.0.0','SERVER_PORT'=>'8001','REMOTE_ADDR'=>'192.0.2.5','HTTP_HOST'=>'evil.example','HTTP_FORWARDED'=>'for=127.0.0.1','HTTP_X_FORWARDED_FOR'=>'127.0.0.1','HTTP_ORIGIN'=>'https://evil.example','HTTP_SEC_FETCH_SITE'=>'cross-site'] as $key=>$value) {
    check(!LocalAuth::localRequest('cli-server', array_replace($server, [$key=>$value])), 'Reject invalid ' . $key);
}
$ref = str_repeat('a', 20);
$other = str_repeat('b', 20);
$url = "https://$ref.supabase.co";
$read = ['aws-0-us-west-2.pooler.supabase.com', "readonly_user.$ref", 'dummy'];
$write = ['aws-0-us-west-2.pooler.supabase.com', "aviate_writer.$ref", 'dummy'];
check(LocalAuth::databaseMatches($ref, $url, [$read,$write]), 'Matching dev database accepted');
check(LocalAuth::databaseMatches($ref, $url, [$read,['','','']]), 'Read-only configuration accepted');
check(LocalAuth::databaseMatches($ref, $url, [["db.$ref.supabase.co",'readonly_user','dummy']]), 'Direct dev database accepted');
check(!LocalAuth::databaseMatches('', $url, [$read,$write]), 'Missing dev ref rejected');
check(!LocalAuth::databaseMatches($ref, "https://$other.supabase.co", [$read,$write]), 'Mismatching API project rejected');
check(!LocalAuth::databaseMatches($ref, $url, [$read,[$write[0],"aviate_writer.$other",'dummy']]), 'Mismatching writer project rejected');
check(!LocalAuth::databaseMatches($ref, $url, [[$read[0],"postgres.$ref",'dummy'],$write]), 'Privileged database login rejected');
check(LocalAuth::user() === null, 'No identity by default');
LocalAuth::activate('instructor');
check(LocalAuth::user()['role'] === 'instructor', 'Instructor identity');
ob_start(); $denied = !LocalAuth::requireAdmin(); ob_end_clean();
check($denied, 'Instructor cannot use admin guard');
LocalAuth::activate('admin');
check(LocalAuth::requireAdmin(), 'Admin identity passes admin guard');
try { LocalAuth::activate('owner'); $rejected = false; } catch (InvalidArgumentException $e) { $rejected = true; }
check($rejected, 'Invalid role rejected');
LocalAuth::deactivate();
check(LocalAuth::user() === null, 'Local logout clears identity');
echo implode(PHP_EOL, $results) . PHP_EOL;
exit($failures ? 1 : 0);
