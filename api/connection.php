<?php
mysqli_report(MYSQLI_REPORT_OFF);

$servername = "localhost";
$username = "root";
$password = "";
$db_name = "btk1caom_btk";
$port = 3306;

$conn = @new mysqli($servername, $username, $password, $db_name, $port);
if ($conn->connect_error) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    die(json_encode([
        'status' => 'error',
        'message' => 'Veritabanı bağlantı hatası: ' . $conn->connect_error
    ]));
}
$conn->set_charset("utf8mb4");
