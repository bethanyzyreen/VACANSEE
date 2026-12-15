<?php
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403);
    exit('Localhost only.');
}

include __DIR__ . '/shared/core/db.php';

header('Content-Type: text/plain');
echo 'Connected to: ' . $pdo->query('SELECT inet_server_addr()')->fetchColumn() . "\n";
echo 'In recovery: ' . ($pdo->query('SELECT pg_is_in_recovery()')->fetchColumn() ? 'yes' : 'no') . "\n";