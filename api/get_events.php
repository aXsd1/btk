<?php
header('Content-Type: application/json');
require_once 'connection.php';

// Fetch the 3 closest upcoming events (or the latest added ones if you prefer, 
// here we'll just sort by event_date ascending assuming they are upcoming events)
$sql = "SELECT id, event_name, event_date, event_des, event_url, event_page FROM event ORDER BY event_date ASC LIMIT 3";
$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    $events = [];
    
    // Turkish month names
    $months = [
        1 => 'OCAK', 2 => 'ŞUBAT', 3 => 'MART', 4 => 'NİSAN', 5 => 'MAYIS', 6 => 'HAZİRAN',
        7 => 'TEMMUZ', 8 => 'AĞUSTOS', 9 => 'EYLÜL', 10 => 'EKİM', 11 => 'KASIM', 12 => 'ARALIK'
    ];
    
    while ($row = $result->fetch_assoc()) {
        $timestamp = strtotime($row['event_date']);
        $day = date('j', $timestamp);
        $month = $months[(int)date('n', $timestamp)];
        $row['formatted_date'] = $day . ' ' . $month; // e.g. "26 EKİM"
        
        $events[] = $row;
    }
    
    echo json_encode(['status' => 'success', 'data' => $events]);
    $stmt->close();
} else {
    // Fallback if table does not exist or another error
    echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası veya tablo bulunamadı.']);
}

$conn->close();
?>
