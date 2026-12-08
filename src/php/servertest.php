<?php
date_default_timezone_set('Asia/Bangkok'); 

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/db.php';
$conn->query("SET time_zone = '+07:00'"); 

// ตรวจสอบ method ของ request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = file_get_contents("php://input");
    $request = json_decode($data, true);

    // ตรวจสอบพารามิเตอร์สำหรับ insert
    if (isset($request['GeoCode'], $request['code'], $request['distance'], $request['line'], $request['shift'], $request['type'], $request['checktype'])) {
        insertWorkData($request);
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Missing required parameters for insert'
        ]);
    }
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid request method'
    ]);
}

// ฟังก์ชัน insertWorkData
function insertWorkData($request) {
    global $conn;

    $employee_code = $request['code'];
    $time_type = $request['type'];
    $time_stamp = date('Y-m-d H:i:s');
    $geocode = $request['GeoCode'];
    $geostamp = time();
    $checktype = $request['checktype'];
    $shift = $request['shift'];
    $line_user_id = $request['line'];
    $dateCal = calDate($shift);

    // เช็คว่ามีข้อมูลการทำงานในวันนี้ในกะนี้หรือไม่
    $existingWork = getWorkToDay($employee_code, $shift);
    
    // หากพบข้อมูลแล้วและสถานะเป็น "IN" และต้องการเปลี่ยนเป็น "OUT"
    if ($existingWork['status'] == 'success' && $time_type == 'IN') {
        // เปลี่ยนค่าที่รับมาเป็น OUT ก่อนที่จะทำการ insert
        $time_type = 'OUT';  // เปลี่ยนจาก IN เป็น OUT
    }

    // Start transaction
    $conn->begin_transaction();

    $query = "INSERT INTO zdata_1709104133031004400 
              (employee_code, time_type, time_stamp, geocode, Geostamp, checktype, shift, workdate) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    if ($stmt = $conn->prepare($query)) {
        $stmt->bind_param("ssssssss", $employee_code, $time_type, $time_stamp, $geocode, $geostamp, $checktype, $shift, $dateCal);

        if ($stmt->execute()) {
            // สร้างข้อความสำหรับส่งให้ Line
            $shift_text = textShift($shift);
            $message = createLineMessage($time_type, $time_stamp, $geocode, $shift_text);

            // ส่งข้อความไปยัง Line Bot และตรวจสอบผลลัพธ์
            if (sendLineBotMessage($message, $line_user_id)) {
                // ถ้าส่ง Line สำเร็จ, commit transaction
                $conn->commit();
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Data inserted and notification sent successfully'
                ]);
            } else {
                // ถ้าส่ง Line ไม่สำเร็จ, rollback transaction
                $conn->rollback();
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Failed to send Line notification. Data not saved.'
                ]);
            }
        } else {
            // ถ้า insert ไม่สำเร็จ, rollback transaction
            $conn->rollback();
            echo json_encode([
                'status' => 'error',
                'message' => 'Error inserting data: ' . $stmt->error
            ]);
        }
        $stmt->close();
    } else {
        // ถ้า prepare statement ไม่สำเร็จ
        $conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => 'Error preparing statement: ' . $conn->error
        ]);
    }

    $conn->close();
}

function getWorkToDay($code, $shift) {
    global $conn;

    // คำนวณ workdate ตาม shift
    $dateCal = calDate($shift); // เรียกใช้ฟังก์ชัน calDate เพื่อนำค่า workdate มาใช้

    // ตรวจสอบว่า shift เป็นเวรที่อ้างอิงวันที่ปัจจุบัน
    if ($shift === "NORMAL" || $shift === "SMC" || $shift === "LOMORNING") {
        $dateCondition = "DATE(time_stamp) = CURDATE()"; // ใช้ CURDATE()
    } elseif ($shift === "LOAFTERNON" || $shift === "LONIGHT") {
        $dateCondition = "workdate = ?"; // ใช้ workdate
    } else {
        return [
            'status' => 'error',
            'message' => 'Invalid shift type'
        ];
    }

    // สร้างคำสั่ง SQL โดยใส่ $dateCondition
    $query = "SELECT * FROM zdata_1709104133031004400 WHERE $dateCondition AND employee_code = ? AND shift = ?";

    if ($stmt = $conn->prepare($query)) {
        // ตรวจสอบว่าควร bind ค่า dateCal หรือไม่
        if ($shift === "LOAFTERNON" || $shift === "LONIGHT") {
            $stmt->bind_param("sss", $dateCal, $code, $shift);
        } else {
            $stmt->bind_param("ss", $code, $shift);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (!empty($rows)) {
            return [
                'status' => 'success',
                'data' => $rows
            ];
        } else {
            return [
                'status' => 'error',
                'message' => 'No data found'
            ];
        }
    } else {
        return [
            'status' => 'error',
            'message' => 'Error preparing statement: ' . $conn->error
        ];
    }
}


// ฟังก์ชันคำนวณวันที่ตาม shift
function calDate($shift) {
    $hour = date('H'); // รับชั่วโมงปัจจุบัน
    $date = new DateTime();

    switch ($shift) {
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

// ฟังก์ชันแปลง shift เป็นข้อความ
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

// ฟังก์ชันสร้างข้อความสำหรับส่งให้ Line
function createLineMessage($time_type, $time_stamp, $geocode, $shift_text) {
    $message = '';

    // สร้างข้อความตามประเภทการเข้า (IN) หรือออก (OUT)
    if ($time_type == 'IN') {
        $message = "บันทึก $shift_text สำเร็จแล้ว! $time_stamp ";
    } else {
        $message = "บันทึก $shift_text สำเร็จแล้ว! $time_stamp ";
    }

    return $message;
}

// ฟังก์ชันส่งข้อความไปยัง Line Bot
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 10); // เพิ่ม timeout 10 วินาที
    // curl_setopt($ch, CURLOPT_CAINFO, '/home/admin/web/time.udch.work/public_html/api/cacert.pem');

    $result = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    // ตรวจสอบข้อผิดพลาดของ cURL (เช่น network, SSL)
    if ($curl_error) {
        error_log("cURL Error in sendLineBotMessage: " . $curl_error);
        return false;
    }

    // ตรวจสอบ HTTP Status Code จาก LINE API
    if ($httpcode !== 200) {
        // บันทึก Log กรณีที่ LINE API ตอบกลับมาว่ามีปัญหา
        error_log("Line API Error in sendLineBotMessage: HTTP Code $httpcode, Response: $result");
        return false;
    }

    // ส่งสำเร็จ
    return true;
}
?>
