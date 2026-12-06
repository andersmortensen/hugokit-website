<?php
// HugoKit installs that checked for updates, per day, for the Stats app.
// appcast.php writes the checks; this only reads them. The token lives in
// Stats' keychain – only its SHA-256 is here, since the repository is public.
// Version 0.0.0 is the self-test after a deploy and is kept out of the counts.
declare(strict_types=1);

const TOKEN_SHA256 = 'caf0ed0e7f5ad75f3867e487afd11bd06fe4f35fc8a6a886e2bfdba8e4a1a09c';
const TEST_VERSION = '0.0.0';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$token = preg_match('/^Bearer\s+(\S+)$/', $authorization, $match) ? $match[1] : '';
if (!hash_equals(TOKEN_SHA256, hash('sha256', $token))) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

$days = [];
$tests = [];
foreach (glob(dirname(__DIR__) . '/hugokit-installs/*.log') ?: [] as $file) {
    $day = basename($file, '.log');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        continue;
    }
    $versions = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        [$hash, $version] = array_pad(explode(' ', $line, 2), 2, '');
        $versions[$version][$hash] = true;
    }
    $tests[$day] = count($versions[TEST_VERSION] ?? []);
    unset($versions[TEST_VERSION]);
    $counts = array_map('count', $versions);
    $days[$day] = ['installs' => array_sum($counts), 'versions' => (object) $counts];
}
ksort($days);

echo json_encode([
    'since' => array_key_first($days),
    'days' => (object) $days,
    'tests' => (object) array_filter($tests),
], JSON_UNESCAPED_SLASHES);
