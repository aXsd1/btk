<?php
session_start();
header('Content-Type: application/json');
require_once 'connection.php';

$is_logged_in = isset($_SESSION['user_id']);
$user_id = $is_logged_in ? $_SESSION['user_id'] : null;

$voted_projects = [];
if ($is_logged_in) {
    $vote_stmt = $conn->prepare("SELECT project_id FROM hackathon26_vote WHERE user_id = ?");
    if ($vote_stmt) {
        $vote_stmt->bind_param("i", $user_id);
        $vote_stmt->execute();
        $vote_res = $vote_stmt->get_result();
        while ($row = $vote_res->fetch_assoc()) {
            $voted_projects[] = $row['project_id'];
        }
        $vote_stmt->close();
    }
}

$sql = "
    SELECT h.id, h.team, h.project_name, h.project_des, h.project_url, h.github, h.video_url, h.time, h.team_members,
    (SELECT GROUP_CONCAT(CONCAT(u.name, ' ', u.surname) SEPARATOR '|') 
     FROM users u 
     WHERE FIND_IN_SET(u.id, REPLACE(h.team_members, ' ', '')) > 0) AS team_member_names
    FROM hackathon26 h 
    ORDER BY h.time DESC
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    $projects = [];
    while ($row = $result->fetch_assoc()) {
        $row['has_voted'] = in_array($row['id'], $voted_projects);
        $projects[] = $row;
    }
    echo json_encode(['status' => 'success', 'is_logged_in' => $is_logged_in, 'data' => $projects]);
    $stmt->close();
} else {
    // Fallback in case team_members column is not created or syntax fails
    $fallbackSql = "SELECT id, team, project_name, project_des, project_url, github, video_url, time FROM hackathon26 ORDER BY time DESC";
    $stmtFallback = $conn->prepare($fallbackSql);
    if ($stmtFallback) {
        $stmtFallback->execute();
        $resultFallback = $stmtFallback->get_result();
        $projects = [];
        while ($row = $resultFallback->fetch_assoc()) {
            $row['team_member_names'] = null;
            $row['has_voted'] = in_array($row['id'], $voted_projects);
            $projects[] = $row;
        }
        echo json_encode(['status' => 'success', 'is_logged_in' => $is_logged_in, 'data' => $projects]);
        $stmtFallback->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası veya tablo bulunamadı.']);
    }
}
$conn->close();
?>
