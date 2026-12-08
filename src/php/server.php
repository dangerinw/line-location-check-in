<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/db.php'; // แน่ใจว่าชี้ path ถูกต้อง

// รับข้อมูล JSON ที่ส่งมา
$data = file_get_contents("php://input");

// แปลง JSON เป็น Array
$request = json_decode($data, true);

// ตรวจสอบว่ามีข้อมูลครบถ้วนหรือไม่
if (isset($request['GeoCode'], $request['code'], $request['distance'], $request['line'], $request['shift'], $request['type'], $request['checktype'])) {
    
    // เตรียมค่าตัวแปร
    $employee_code = $request['code']; // ใช้รหัส (code) เป็น employee_code
    $time_type = $request['type']; // ประเภทเวลา (IN/OUT)
    $time_stamp = date('Y-m-d H:i:s'); // เวลาปัจจุบัน
    $geocode = $request['GeoCode']; // พิกัดภูมิศาสตร์
    $geostamp = time(); // ใช้ timestamp สำหรับ Geostamp
    $checktype = $request['checktype']; // จะเป็นตัวย่อของ location LO
    $shift = $request['shift']; // ชนิดกะ
    $line_user_id = $request['line']; // รับ Line User ID จาก JSON

    // คำนวณวันที่ตาม shift
    $dateCal = calDate($shift);
    // echo "Calculated Date: " . $dateCal . "\n";

    // สร้างคำสั่ง SQL สำหรับการ insert ข้อมูล
    $query = "INSERT INTO `zdata_1709104133031004400` 
              (employee_code, time_type, time_stamp, geocode, Geostamp, checktype, shift, workdate) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    // เตรียมคำสั่ง SQL
    if ($stmt = $conn->prepare($query)) {
        // Bind ค่าตัวแปรกับ placeholder
        $stmt->bind_param("ssssssss", $employee_code, $time_type, $time_stamp, $geocode, $geostamp, $checktype, $shift, $dateCal);

        // Execute คำสั่ง SQL
        if ($stmt->execute()) {
            // ถ้า insert สำเร็จ
            echo json_encode([
                'status' => 'success',
                'message' => 'Data inserted successfully'
            ]);
            
            // ส่งข้อความแจ้งเตือนไปยัง Line Bot
            $typeWork = ($time_type === "IN") ? "เข้างาน" . textShift($shift) . "แล้ว! " . $time_stamp . " \n ด้วย Location" : "ออกงาน" . textShift($shift) . "แล้ว! " . $time_stamp . " \n ด้วย Location";
            sendLineBotMessage($typeWork, $line_user_id);

        } else {
            // ถ้าเกิดข้อผิดพลาดในการ execute
            echo json_encode([
                'status' => 'error',
                'message' => 'Error: ' . $stmt->error
            ]);
        }

        // ปิด statement หลังจากใช้งานเสร็จ
        $stmt->close();
    } else {
        // ถ้าการเตรียมคำสั่ง SQL ล้มเหลว
        echo json_encode([
            'status' => 'error',
            'message' => 'Error preparing statement: ' . $conn->error
        ]);
    }

    // ปิดการเชื่อมต่อกับฐานข้อมูล
    $conn->close();
} else {
    // ถ้าข้อมูลไม่ครบ
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required data'
    ]);
}

// ฟังก์ชั่นคำนวณวันที่ตาม shift
function calDate($shift) {
    $hour = date('H'); // รับชั่วโมงปัจจุบัน
    $date = new DateTime();

    switch ($shift) {
        case "SMC":
            return $date->format('Y-m-d');
        case "LOAFTERNON":
            if ($hour >= 22) {
                return $date->format('Y-m-d');
            } elseif ($hour >= 0 && $hour <= 2) {
                $date->modify('-1 day');
                return $date->format('Y-m-d');
            } else {
                return $date->format('Y-m-d');
            }
        case "LONIGHT":
            if ($hour >= 22) {
                $date->modify('+1 day');
                return $date->format('Y-m-d');
            } elseif ($hour >= 0 && $hour <= 2) {
                return $date->format('Y-m-d');
            } else {
                return $date->format('Y-m-d');
            }
        default:
            return $date->format('Y-m-d');
    }
}

// ฟังก์ชั่นแปลง shift เป็นข้อความ
function textShift($shift) {
    switch ($shift) {
        case "LOMORNING":
            return "เวรเช้า";
        case "SMC":
            return "SMC";
        case "LOAFTERNON":
            return "เวรบ่าย";
        case "LONIGHT":
            return "เวรดึก";
        case "NORMAL":
            return "ปกติ"; // เพิ่มกรณี "NORMAL"
        default:
            return "";
    }
}

// ฟังก์ชั่นส่งข้อความไปยัง Line Bot
function sendLineBotMessage($message, $line_user_id) {
    $configPath = __DIR__ . '/config.php';
    $config = file_exists($configPath) ? require $configPath : [];
    $accessToken = $config['line_channel_access_token'] ?? (getenv('LINE_CHANNEL_ACCESS_TOKEN') ?: ''); // ใส่ Channel Access Token ใน config.php หรือ Environment Variable

    $url = 'https://api.line.me/v2/bot/message/push';

    // ข้อมูลที่ส่งไปยัง Line Bot API
    $data = [
        'to' => $line_user_id,
        'messages' => [
            [
                'type' => 'text',
                'text' => $message
            ]
        ]
    ];

    // ตั้งค่าการส่ง request
    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $accessToken
    ];

    // ใช้ cURL ในการส่งข้อความไปยัง Line Bot API
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $result = curl_exec($ch);
    curl_close($ch);

    // เช็คผลการส่ง
    return $result;
}

?>
