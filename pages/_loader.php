<?php
$env = 'development';
if ($env === 'development') { ini_set('display_errors','1'); ini_set('display_startup_errors','1'); error_reporting(E_ALL); }
else { ini_set('display_errors','0'); ini_set('log_errors','1'); ini_set('error_log', __DIR__ . '/../logs/php_errors.log'); error_reporting(E_ALL); }

$accept  = $_SERVER['HTTP_ACCEPT'] ?? '';
$is_api  = (stripos($accept, 'application/json') !== false);

// Resolve request path
$request = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$base = 'byp';
if ($base !== '' && strncmp($request, $base, strlen($base)) === 0) $request = trim(substr($request, strlen($base)), '/');

// Layout rules (add your routes here)
$skip_exact  = ['misc/player']; // 'employee/tours/export'
$skip_prefix = ['api/', 'ajax/'];

// tiny prefix checker
$starts_with_any = static function(string $s, array $prefixes): bool {
    foreach ($prefixes as $p) if ($p !== '' && strncmp($s, $p, strlen($p)) === 0) return true;
    return false;
};

$skip_layout = $is_api || in_array($request, $skip_exact, true) || $starts_with_any($request, $skip_prefix);

// routing
if ($request === '' || $request === 'index') {
    if (!$skip_layout) require_once __DIR__ . '/../includes/header.php';
    require __DIR__ . '/index.php';
    if (!$skip_layout) require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$target = __DIR__ . '/' . $request . '.php';
if (is_file($target)) {
    if (!$skip_layout) require_once __DIR__ . '/../includes/header.php';
    require $target;
    if (!$skip_layout) require_once __DIR__ . '/../includes/footer.php';
} else {
    http_response_code(404);
    if (!$skip_layout) require_once __DIR__ . '/../includes/header.php';
    require __DIR__ . '/errors/404.php';
    if (!$skip_layout) require_once __DIR__ . '/../includes/footer.php';
}
exit;
