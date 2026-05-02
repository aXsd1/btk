<?php
header('Content-Type: application/json');
require_once 'connection.php';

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
        $projects[] = $row;
    }
    echo json_encode(['status' => 'success', 'data' => $projects]);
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
            $projects[] = $row;
        }
        echo json_encode(['status' => 'success', 'data' => $projects]);
        $stmtFallback->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası veya tablo bulunamadı.']);
    }
}
$conn->close();
?>
