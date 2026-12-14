<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$port = 5432;
$dbname = 'vacansee';
// use restricted login role
$user = 'vacansee_web';
$password = 'vacansee_web_1313';

try {
    $pdo = new PDO(
        "pgsql:host=$host;port=$port;dbname=$dbname",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    // switch to signed in role
    $db_roles = ['class_rep' => 'vacansee_rep', 'class_president' => 'vacansee_president', 'admin' => 'vacansee_admin'];
    $pdo->exec('SET ROLE ' . ($db_roles[$_SESSION['role'] ?? ''] ?? 'vacansee_viewer'));
    // set user for audit logging
    $pdo->prepare("SELECT set_config('vacansee.user_id', ?, false)")->execute([$_SESSION['user_id'] ?? '']);
} catch (PDOException $e) {
    die('Connection failed: ' . htmlspecialchars($e->getMessage()));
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

// execute procedure and fetch output
function executeProcedure(string $query, array $params = [])
{
    global $pdo;
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}
