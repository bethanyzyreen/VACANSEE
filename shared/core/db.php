<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host1 = '192.168.1.131';
$host2 = '192.168.1.213';
$port = 5432;
$dbname = 'diba';
$user = 'vacansee_web';
$password = 'vacansee_web_1313';

$db_read_only = false;

$pdo_options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_PERSISTENT => false,
    PDO::ATTR_TIMEOUT => 3
];

try {
    try {
        $pdo = new PDO(
            "pgsql:host=$host1,$host2;port=$port;dbname=$dbname;target_session_attrs=read-write",
            $user,
            $password,
            $pdo_options
        );
    } catch (PDOException $e) {
        $pdo = new PDO(
            "pgsql:host=$host1,$host2;port=$port;dbname=$dbname;target_session_attrs=any",
            $user,
            $password,
            $pdo_options
        );
        $db_read_only = (bool) $pdo->query('SELECT pg_is_in_recovery()')->fetchColumn();
    }

    $db_roles = ['class_rep' => 'vacansee_rep', 'class_president' => 'vacansee_president', 'admin' => 'vacansee_admin'];
    $pdo->exec('SET ROLE ' . ($db_roles[$_SESSION['role'] ?? ''] ?? 'vacansee_viewer'));
    $pdo->prepare("SELECT set_config('vacansee.user_id', ?, false)")->execute([$_SESSION['user_id'] ?? '']);
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    die('No database server available.');
}

function dbReadOnlyMessage()
{
    http_response_code(503);
    die('Read-only muna ang system habang hinihintay ang pag-promote ng backup server. Subukan ulit mamaya.');
}

function executeQuery(string $query, array $params = [])
{
    global $pdo;

    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        if ($e->getCode() === '25006') {
            dbReadOnlyMessage();
        }
        die('Query failed: ' . htmlspecialchars($e->getMessage()));
    }
}

function executeProcedure(string $query, array $params = [])
{
    global $pdo;

    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    } catch (PDOException $e) {
        if ($e->getCode() === '25006') {
            dbReadOnlyMessage();
        }
        throw $e;
    }
}