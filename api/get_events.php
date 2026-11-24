<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/connection.php';

$showAll = isset($_GET['all']) && $_GET['all'] === '1';
$sql = $showAll
    ? "SELECT id, event_name, event_date, event_des, event_url, event_page FROM event ORDER BY event_date DESC"
    : "SELECT id, event_name, event_date, event_des, event_url, event_page FROM event ORDER BY event_date DESC LIMIT 3";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    $events = [];

    $months = [
        1 => 'OCAK', 2 => 'ŞUBAT', 3 => 'MART', 4 => 'NİSAN', 5 => 'MAYIS', 6 => 'HAZİRAN',
        7 => 'TEMMUZ', 8 => 'AĞUSTOS', 9 => 'EYLÜL', 10 => 'EKİM', 11 => 'KASIM', 12 => 'ARALIK'
    ];

    while ($row = $result->fetch_assoc()) {
        $timestamp = strtotime($row['event_date']);
        $day = date('j', $timestamp);
        $month = $months[(int)date('n', $timestamp)] ?? '';
        $year = date('Y', $timestamp);
        $row['formatted_date'] = $day . ' ' . $month . ' ' . $year;
        $events[] = $row;
    }

    echo json_encode(['status' => 'success', 'data' => $events]);
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası veya tablo bulunamadı.']);
}

$conn->close();
