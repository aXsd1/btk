<?php
$servername = "localhost";
$username = "root";
$password = "";
$db_name = "btk";
$port = 3306;

$conn = new mysqli($servername, $username, $password, $db_name, $port);
if ($conn->connect_error) {
    die("Bağlantı hatası: " . $conn->connect_error);
}