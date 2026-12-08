# UDCH Check-in App (LINE LIFF + GPS Geofencing)

ระบบลงเวลาเข้า-ออกงานผ่าน **LINE LIFF** ร่วมกับการตรวจสอบพิกัด **GPS (Geofencing)** ด้วย React, Leaflet และ PHP + MySQL พร้อมส่งข้อความแจ้งเตือนกลับไปยังผู้ใช้ผ่าน **LINE Messaging API**

---

## Features (ฟีเจอร์หลัก)

- **LINE LIFF Integration**: เปิดใช้งานผ่าน LINE พร้อมรับข้อมูลรหัสพนักงาน (`code`) และ LINE User ID (`user`) จาก URL parameters และสั่งปิดหน้าต่าง LIFF เมื่อบันทึกสำเร็จ
- **GPS Tracking & Geofencing**: ดึงพิกัดตำแหน่งปัจจุบันด้วย Geolocation API (`watchPosition`) และคำนวณระยะห่างจากจุดเช็กอินด้วยสูตร **Haversine** (ค่าเริ่มต้นกำหนดรัศมีอนุญาต `150` เมตร)
- **Interactive Map**: แสดงแผนที่ OpenStreetMap ผ่าน `react-leaflet` พร้อมหมุดตำแหน่งผู้ใช้ หมุดสถานที่ทำงาน และวงกลมขอบเขตพื้นที่เช็กอิน
- **Shift Management**: รองรับการเลือกเวร/กะการทำงาน (`ปกติ`, `SMC`, `เวรเช้า`, `เวรบ่าย`, `เวรดึก`) พร้อมคำนวณวันที่ทำงาน (`workdate`) สำหรับเวรข้ามคืนในฝั่ง Backend
- **Auto IN/OUT Detection & Transaction Safety**: ตรวจสอบข้อมูลลงเวลาซ้ำในวัน/กะเดียวกันเพื่อสลับสถานะเป็น `OUT` และใช้ MySQL Transaction ร่วมกับการส่ง LINE Bot Push Notification (`src/php/servertest.php`)

---

## Tech Stack

- **Frontend**: React 19, `@line/liff`, `react-leaflet` / `leaflet`, Bootstrap 5
- **Backend**: PHP (MySQLi Prepared Statements, cURL)
- **Database**: MySQL
- **External APIs**: LINE LIFF SDK, LINE Messaging API (Push Message), OpenStreetMap Tiles

---

## Project Structure

```text
check-in-app/
├── public/                 # Static assets, icons, manifest.json, index.html (LIFF SDK)
├── src/
│   ├── App.js              # Main check-in UI, GPS tracking, distance check & Leaflet map
│   ├── App.css             # Custom styles and modal layout
│   ├── Map.js              # Embedded Google Map component
│   ├── Modal.js            # Reusable modal component
│   └── php/
│       ├── config.example.php  # Template for DB & LINE Bot credentials
│       ├── db.php              # MySQLi database connection
│       ├── server.php          # Basic check-in endpoint + LINE notification
│       └── servertest.php      # Transaction-safe endpoint with IN/OUT check
├── .env.example            # Template for frontend environment variables
└── package.json
```

---

## Setup & Configuration

### 1. Frontend (React)

1. คัดลอกไฟล์ `.env.example` เป็น `.env` แล้วใส่ค่าจริงของระบบ:
   ```bash
   cp .env.example .env
   ```
   ```env
   REACT_APP_LIFF_ID=your-line-liff-id
   REACT_APP_API_URL=https://your-backend-domain.com/api/servertest.php
   REACT_APP_COMPANY_LAT=13.756300
   REACT_APP_COMPANY_LNG=100.501800
   REACT_APP_MAX_DISTANCE=150
   ```
2. ติดตั้ง dependencies และรันโปรเจ็กต์:
   ```bash
   npm install
   npm start
   ```
3. สำหรับ Build ขึ้น Production:
   ```bash
   npm run build
   ```

### 2. Backend (PHP & MySQL)

1. คัดลอกไฟล์ `src/php/config.example.php` เป็น `src/php/config.php`:
   ```bash
   cp src/php/config.example.php src/php/config.php
   ```
2. ระบุข้อมูลเชื่อมต่อฐานข้อมูล MySQL (`db_host`, `db_name`, `db_user`, `db_pass`, `db_port`) และ `line_channel_access_token` ใน `src/php/config.php` (หรือใช้ Environment Variables)
3. อัปโหลดไฟล์ใน `src/php/` ไปยัง PHP server ของคุณ (อย่าอัปโหลดหรือ commit ไฟล์ที่เก็บความลับลง Git)
