<?php
// PHP内蔵サーバー専用。画面とCSS・JS・画像だけを通し、内部ファイルの直接取得を拒否する。

if (!isset($_SERVER['REQUEST_URI']) || !is_string($_SERVER['REQUEST_URI']) || $_SERVER['REQUEST_URI'] === '') {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

$requestUri = $_SERVER['REQUEST_URI'];
$queryPos = strpos($requestUri, '?');
if ($queryPos === false) {
    $requestPath = $requestUri;
} else {
    $requestPath = substr($requestUri, 0, $queryPos);
}

if ($requestPath === '') {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

if (strpos($requestPath, '..') !== false) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

$blockedPrefixes = [
    '/sql',
    '/data',
    '/config',
    '/includes',
    '/.git',
];
foreach ($blockedPrefixes as $blockedPrefix) {
    if ($requestPath === $blockedPrefix || strpos($requestPath, $blockedPrefix . '/') === 0) {
        http_response_code(403);
        echo 'Forbidden';
        return true;
    }
}

$allowedPages = [
    '/' => true,
    '/index.php' => true,
    '/documents.php' => true,
    '/settings.php' => true,
    '/review.php' => true,
    '/write.php' => true,
];
if (isset($allowedPages[$requestPath])) {
    return false;
}

$allowedAssets = [
    '/css/style.css' => true,
    '/js/main.js' => true,
    '/img/logo.svg' => true,
    '/img/sample-drawing.svg' => true,
];
if (isset($allowedAssets[$requestPath])) {
    $assetFile = __DIR__ . $requestPath;
    if (is_file($assetFile)) {
        return false;
    }
    http_response_code(404);
    echo 'Not Found';
    return true;
}

http_response_code(403);
echo 'Forbidden';
return true;
