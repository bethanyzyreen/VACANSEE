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

try {
    $pdo = new PDO(
        "pgsql:host=$host1,$host2;port=$port;dbname=$dbname;target_session_attrs=read-write",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_PERSISTENT => false,
            // PDO's own 30 s default would override connect_timeout in the DSN
            PDO::ATTR_TIMEOUT => 3
        ]
    );

    $db_roles = ['class_rep' => 'vacansee_rep', 'class_president' => 'vacansee_president', 'admin' => 'vacansee_admin'];
    $pdo->exec('SET ROLE ' . ($db_roles[$_SESSION['role'] ?? ''] ?? 'vacansee_viewer'));
    $pdo->prepare("SELECT set_config('vacansee.user_id', ?, false)")->execute([$_SESSION['user_id'] ?? '']);
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    die('No writable database server available.');
}

function executeQuery(string $query, array $params = [])
{
    global $pdo;

    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        die('Query failed: ' . htmlspecialchars($e->getMessage()));
    }
}

function executeProcedure(string $query, array $params = [])
{
    global $pdo;
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}