<?php
// DB接続の共通処理。このファイルを読み込んだだけでは接続しない。

const DB_LOCAL_HOST = '127.0.0.1';
const DB_LOCAL_PORT = 3306;
const DB_CHARSET = 'utf8mb4';
const DB_TIME_ZONE = '+09:00';

// 失敗時は短い案内だけを返し、例外の原文や設定内容は出さない
function stopDbConnection($message)
{
    throw new RuntimeException($message);
}

function isPathInsideDirectory($path, $directory)
{
    if (!is_string($path) || !is_string($directory) || $path === '' || $directory === '') {
        return false;
    }
    if ($path === $directory) {
        return true;
    }
    $prefix = $directory . DIRECTORY_SEPARATOR;
    return strpos($path, $prefix) === 0;
}

// 実行中のファイル位置だけで、ローカルか公開用かを決める。URLやHostは見ない
function resolveDbConfigLocation()
{
    $includesDir = realpath(__DIR__);
    if ($includesDir === false) {
        stopDbConnection('データベース設定を読めません。');
    }

    $appRoot = dirname($includesDir);
    $parentDir = dirname($appRoot);
    $homeFromApp = dirname($parentDir);

    // さくら配置: <ホーム>/www/plumbline08/includes/db.php
    if (basename($appRoot) === 'plumbline08' && basename($parentDir) === 'www') {
        if ($homeFromApp === '' || $homeFromApp === $parentDir) {
            stopDbConnection('データベース設定を読めません。');
        }
        return [
            'environment' => 'production',
            'configFile' => $homeFromApp . '/private/plumbline/kadai08-db.php',
            'allowedConfigDir' => $homeFromApp . '/private/plumbline',
            'publicRoot' => $parentDir,
        ];
    }

    $homeDir = getenv('HOME');
    if (!is_string($homeDir) || $homeDir === '') {
        stopDbConnection('データベース設定を読めません。');
    }

    return [
        'environment' => 'local',
        'configFile' => $homeDir . '/.config/plumbline/kadai08-db.php',
        'allowedConfigDir' => $homeDir . '/.config/plumbline',
        'publicRoot' => $appRoot,
    ];
}

function assertDbConfigFileIsSafe($configFile, $allowedConfigDir, $publicRoot)
{
    if (!is_string($configFile) || $configFile === '' || !is_file($configFile) || !is_readable($configFile)) {
        stopDbConnection('データベース設定を読めません。');
    }

    $realConfigFile = realpath($configFile);
    $realAllowedDir = realpath($allowedConfigDir);
    $realPublicRoot = realpath($publicRoot);
    if ($realConfigFile === false || $realAllowedDir === false || $realPublicRoot === false) {
        stopDbConnection('データベース設定を読めません。');
    }
    if (!isPathInsideDirectory($realConfigFile, $realAllowedDir)) {
        stopDbConnection('データベース設定を読めません。');
    }
    if (isPathInsideDirectory($realConfigFile, $realPublicRoot)) {
        stopDbConnection('データベース設定を読めません。');
    }
}

function dbConfigHasControlChars($value)
{
    return is_string($value) && preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
}

function isSafeProductionHost($host)
{
    if (!is_string($host) || $host === '' || strlen($host) > 253) {
        return false;
    }
    if (dbConfigHasControlChars($host)) {
        return false;
    }
    if (preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/', $host) !== 1) {
        return false;
    }

    $lowerHost = strtolower($host);
    if ($lowerHost === 'localhost' || $lowerHost === '127.0.0.1' || strpos($lowerHost, '127.') === 0) {
        return false;
    }
    return true;
}

function isSafeDbName($dbName)
{
    return is_string($dbName) && preg_match('/^[A-Za-z0-9_]+$/', $dbName) === 1;
}

function isSafeDbUser($dbUser)
{
    if (!is_string($dbUser) || $dbUser === '' || dbConfigHasControlChars($dbUser)) {
        return false;
    }
    if (strpbrk($dbUser, ";=/\\ \t") !== false) {
        return false;
    }
    return true;
}

function normalizeDbPort($port)
{
    if (is_int($port)) {
        $normalizedPort = $port;
    } elseif (is_string($port) && preg_match('/^[0-9]+$/', $port) === 1) {
        $normalizedPort = (int) $port;
    } else {
        return false;
    }
    if ($normalizedPort < 1 || $normalizedPort > 65535) {
        return false;
    }
    return $normalizedPort;
}

function assertDbEnvironmentMatches($dbConfig, $expectedEnvironment)
{
    $hasEnvironment = array_key_exists('environment', $dbConfig);
    $environment = $hasEnvironment ? $dbConfig['environment'] : null;

    if ($expectedEnvironment === 'production') {
        if ($environment !== 'production') {
            stopDbConnection('データベース設定を読めません。');
        }
        return;
    }

    if ($hasEnvironment && $environment !== 'local') {
        stopDbConnection('データベース設定を読めません。');
    }
}

// 配置に合う非公開設定だけを読む。見本や別環境へは切り替えない
function loadDbConfig()
{
    $location = resolveDbConfigLocation();
    assertDbConfigFileIsSafe($location['configFile'], $location['allowedConfigDir'], $location['publicRoot']);

    try {
        $dbConfig = require $location['configFile'];
    } catch (Throwable $throwable) {
        stopDbConnection('データベース設定を読めません。');
    }

    if (!is_array($dbConfig)) {
        stopDbConnection('データベース設定を読めません。');
    }

    assertDbEnvironmentMatches($dbConfig, $location['environment']);
    $dbConfig['_resolvedEnvironment'] = $location['environment'];
    return $dbConfig;
}

function getDbConfigText($dbConfig, $key)
{
    $value = $dbConfig[$key] ?? '';
    if (!is_string($value) || $value === '') {
        stopDbConnection('データベース設定を読めません。');
    }
    return $value;
}

// 設定を読んでPDOを返す。ローカルは 127.0.0.1:3306、公開用は専用設定のホストとポートを使う
function getDbConnection()
{
    $dbConfig = loadDbConfig();
    $environment = $dbConfig['_resolvedEnvironment'] ?? '';

    $host = getDbConfigText($dbConfig, 'host');
    $dbName = getDbConfigText($dbConfig, 'dbName');
    $dbUser = getDbConfigText($dbConfig, 'dbUser');

    $dbPassword = $dbConfig['dbPassword'] ?? null;
    if (!is_string($dbPassword) || dbConfigHasControlChars($dbPassword)) {
        stopDbConnection('データベース設定を読めません。');
    }
    if (!isSafeDbUser($dbUser) || !isSafeDbName($dbName) || dbConfigHasControlChars($host)) {
        stopDbConnection('データベース設定を読めません。');
    }

    $port = normalizeDbPort($dbConfig['port'] ?? null);
    if ($port === false) {
        stopDbConnection('データベースに接続できません。');
    }

    if ($environment === 'local') {
        if ($host !== DB_LOCAL_HOST || $port !== DB_LOCAL_PORT) {
            stopDbConnection('データベースに接続できません。');
        }
    } elseif ($environment === 'production') {
        if (!isSafeProductionHost($host)) {
            stopDbConnection('データベースに接続できません。');
        }
    } else {
        stopDbConnection('データベース設定を読めません。');
    }

    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbName . ';charset=' . DB_CHARSET;

    try {
        $pdo = new PDO($dsn, $dbUser, $dbPassword, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('SET time_zone = ' . $pdo->quote(DB_TIME_ZONE));
    } catch (PDOException $pdoException) {
        stopDbConnection('データベースに接続できません。');
    }

    return $pdo;
}
