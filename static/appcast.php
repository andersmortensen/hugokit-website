<?php
// Sparkle asks for /appcast.xml, and .htaccess hands the request here. The feed
// goes out byte for byte as the static file, and every HugoKit that asks is
// counted once a day for Stats (installs.php). Nothing here may stop the feed:
// the count runs after the feed is sent, and any error in it is ignored.
declare(strict_types=1);

$feed = __DIR__ . '/appcast.xml';
$size = @filesize($feed);
if ($size === false) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/xml');
header('Content-Length: ' . $size);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', (int) filemtime($feed)) . ' GMT');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    readfile($feed);
}
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

try {
    countCheck();
} catch (Throwable $e) {
}

// One line per check: a hash of today's salt, the address and the user agent,
// and the app version. The address itself is never written down.
function countCheck(): void
{
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !preg_match('#^HugoKit/([0-9][0-9A-Za-z.\-]*)#', $agent, $match)) {
        return;
    }
    date_default_timezone_set('Europe/Copenhagen');
    $dir = dirname(__DIR__) . '/hugokit-installs';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        return;
    }
    $day = date('Y-m-d');
    $salt = dailySalt($dir, $day);
    if ($salt === null) {
        return;
    }
    $forwarded = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
    $address = $forwarded !== '' ? $forwarded : ($_SERVER['REMOTE_ADDR'] ?? '');
    $hash = substr(hash('sha256', $salt . '|' . $address . '|' . $agent), 0, 32);
    @file_put_contents("$dir/$day.log", "$hash {$match[1]}\n", FILE_APPEND | LOCK_EX);
}

// A new random salt every day, and the old ones deleted, so a stored hash can't
// be matched to an address afterwards – not even by whoever has the files.
function dailySalt(string $dir, string $day): ?string
{
    $path = "$dir/salt-$day";
    $handle = @fopen($path, 'x');
    if ($handle !== false) {
        fwrite($handle, bin2hex(random_bytes(32)));
        fclose($handle);
        foreach (glob("$dir/salt-*") ?: [] as $old) {
            if ($old !== $path) {
                @unlink($old);
            }
        }
    }
    $salt = @file_get_contents($path);
    return $salt !== false && strlen($salt) === 64 ? $salt : null;
}
