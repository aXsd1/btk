<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/helpers.php';

$user = btk_current_user($conn);
if (!$user) {
    echo json_encode(['logged_in' => false]);
    $conn->close();
    exit;
}

$level = btk_get_user_level($user);
echo json_encode([
    'logged_in'        => true,
    'id'               => (int)$user['id'],
    'name'             => $user['name'],
    'surname'          => $user['surname'],
    'email'            => $user['email'],
    'level'            => $level,
    'is_active_member' => (int)$user['is_active_member'],
    'club_role'        => $user['club_role'],
    'department'       => $user['department'],
    'is_manager'       => btk_is_manager($user),
    'can_view_members' => btk_can_access_panel($user),
]);
$conn->close();
