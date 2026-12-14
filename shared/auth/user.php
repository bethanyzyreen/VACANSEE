<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include_once __DIR__ . "/../core/paths.php";
$page = PAGE_PATH;
$user = ["name" => "Guest", "role" => "guest", "label" => "View only"];

if (isset($_SESSION["user_id"])) {
    include_once __DIR__ . "/../core/db.php";
    $stmt = $pdo->prepare("SELECT u.full_name, u.role, u.must_change_password, s.name AS section
    FROM users u LEFT JOIN sections s USING (section_id) WHERE u.user_id = ?");
    $stmt->execute([$_SESSION["user_id"]]);
    $account = $stmt->fetch();

    if ($account["must_change_password"]) {
        header("Location: " . BASE_URL . "account/change_password.php");
        exit;
    }

    $labels = ["class_rep" => "Class Rep", "class_president" => "Class President", "admin" => "Administrator"];
    $user = ["name" => $account["full_name"], "role" => $account["role"], "label" => $labels[$account["role"]]];
    if ($account["section"]) {
        $user["label"] .= " · " . $account["section"];
    }
} else if ($page != "rooms.php" && $page != "rooms/room_details.php") {
    header("Location: " . BASE_URL . "account/login.php");
    exit;
}

$access = [
    "class_rep/reservation_form.php" => "class_rep",
    "class_rep/reservation_confirmed.php" => "class_rep",
    "class_rep/report_cancellation.php" => "class_rep",
    "class_rep/my_requests.php" => "class_rep",
    "class_president/add_schedule.php" => "class_president",
    "class_president/edit_class.php" => "class_president",
    "class_president/schedule_added.php" => "class_president",
    "class_president/view_schedule.php" => "class_president",
    "class_president/cancellation_reports.php" => "class_president",
    "admin/admin_dashboard.php" => "admin",
    "admin/reservation_activity.php" => "admin",
    "admin/rooms_schedules.php" => "admin",
    "admin/records.php" => "admin",
];
if (isset($access[$page]) && $access[$page] != $user["role"]) {
    header("Location: " . BASE_URL . "rooms.php");
    exit;
}