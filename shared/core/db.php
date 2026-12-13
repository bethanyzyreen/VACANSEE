<?php
$projectRoot = dirname(__DIR__, 2);
$envFile = $projectRoot . DIRECTORY_SEPARATOR . '.env';

if (!is_file($envFile)) {
    throw new RuntimeException('Database configuration is missing. Copy .env.example to .env and set the database values.');
}

$envLines = file($envFile, FILE_IGNORE_NEW_LINES);
if ($envLines === false) {
    throw new RuntimeException('Unable to read the database configuration file.');
}

$databaseConfig = [];
foreach ($envLines as $lineNumber => $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') {
        continue;
    }

    $separator = strpos($line, '=');
    if ($separator === false) {
        throw new RuntimeException('Invalid database configuration on line ' . ($lineNumber + 1) . '.');
    }

    $name = trim(substr($line, 0, $separator));
    $value = trim(substr($line, $separator + 1));
    if (!preg_match('/^[A-Z_][A-Z0-9_]*$/', $name)) {
        throw new RuntimeException('Invalid database configuration key on line ' . ($lineNumber + 1) . '.');
    }

    $quote = substr($value, 0, 1);
    if ($quote === '"' || $quote === "'") {
        if (substr($value, -1) !== $quote) {
            throw new RuntimeException('Unclosed quote in database configuration on line ' . ($lineNumber + 1) . '.');
        }
        $value = substr($value, 1, -1);
    }

    $databaseConfig[$name] = $value;
}

foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
    $environmentValue = getenv($name);
    if ($environmentValue !== false) {
        $databaseConfig[$name] = $environmentValue;
    }
    if (!array_key_exists($name, $databaseConfig) || ($name !== 'DB_PASSWORD' && $databaseConfig[$name] === '')) {
        throw new RuntimeException('Missing required database setting: ' . $name . '.');
    }
}

$port = filter_var($databaseConfig['DB_PORT'], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535]
]);
if ($port === false) {
    throw new RuntimeException('DB_PORT must be a valid port number.');
}

$pdo = new PDO(
    'pgsql:host=' . $databaseConfig['DB_HOST'] . ';port=' . $port . ';dbname=' . $databaseConfig['DB_NAME'],
    $databaseConfig['DB_USER'],
    $databaseConfig['DB_PASSWORD'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]
);
