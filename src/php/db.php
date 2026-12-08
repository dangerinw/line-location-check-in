<?php
date_default_timezone_set('Asia/Bangkok'); // ตั้งเวลา PHP เป็นไทย (UTC+7)

$configPath = __DIR__ . '/config.php';
$config = file_exists($configPath) ? require $configPath : [];

$host = $config['db_host'] ?? (getenv('DB_HOST') ?: 'localhost'); // Database host
$dbname = $config['db_name'] ?? (getenv('DB_NAME') ?: ''); // Database name
$username = $config['db_user'] ?? (getenv('DB_USER') ?: ''); // Database username
$password = $config['db_pass'] ?? (getenv('DB_PASS') ?: ''); // Database password
$port = (int) ($config['db_port'] ?? (getenv('DB_PORT') ?: 3306)); // Database port

// สร้างการเชื่อมต่อ
$conn = new mysqli($host, $username, $password, $dbname, $port);

// ตรวจสอบการเชื่อมต่อ
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    header('Content-Type: application/json; charset=UTF-8');
    die(json_encode([
        'status' => 'error',
        'message' => 'Database connection failed'
    ]));
}

// ตั้งค่าภาษาไทยและ Timezone ของ MySQL ให้ตรงกับ PHP
$conn->set_charset("utf8mb4");
$conn->query("SET time_zone = '+07:00'");
?>