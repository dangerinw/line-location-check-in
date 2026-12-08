# UDCH Check-in App — LINE LIFF + GPS Geofencing

[![Live Demo](https://img.shields.io/badge/Live%20Demo-GitHub%20Pages-222222?logo=githubpages&logoColor=white)](https://dangerinw.github.io/line-location-check-in/)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=white)](https://react.dev/)
[![LINE LIFF](https://img.shields.io/badge/LINE-LIFF%20SDK-00C300?logo=line&logoColor=white)](https://developers.line.biz/en/docs/liff/overview/)
[![Leaflet](https://img.shields.io/badge/Leaflet-OpenStreetMap-199900?logo=leaflet&logoColor=white)](https://leafletjs.com/)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)](https://getbootstrap.com/)
[![PHP](https://img.shields.io/badge/PHP-Backend-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-Database-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)

ระบบบันทึกเวลาเข้า-ออกงานผ่าน **LINE LIFF** ร่วมกับการตรวจสอบพิกัด **GPS (Geofencing)** ในรัศมีที่กำหนด พร้อมแผนที่โต้ตอบแบบเรียลไทม์ และระบบแจ้งเตือนผลการลงเวลาผ่าน **LINE Messaging API**

> **Live Demo:** https://dangerinw.github.io/line-location-check-in/  
> *(หน้า Demo ทำงานใน Interactive Demo Mode — สามารถสลับจำลองพิกัดอยู่ในพื้นที่ / นอกพื้นที่, เลือกเวร และดูตัวอย่าง LINE Bot Push Notification ได้ทันทีโดยไม่ต้องเชื่อมต่อ LINE App หรือฐานข้อมูลจริง)*

---

## Architecture & Workflow

```mermaid
sequenceDiagram
    actor Employee as พนักงาน (LINE App)
    participant LIFF as React + LINE LIFF UI
    participant GPS as Browser Geolocation
    participant API as PHP Backend (servertest.php)
    participant DB as MySQL Database
    participant LINE as LINE Messaging API

    Employee->>LIFF: เปิดลิงก์ LIFF (?user=...&code=...)
    LIFF->>GPS: ขอพิกัดตำแหน่งปัจจุบัน (watchPosition)
    GPS-->>LIFF: คืนค่า Latitude / Longitude
    LIFF->>LIFF: คำนวณระยะห่าง (Haversine) เทียบจุดเช็กอิน
    alt อยู่ในรัศมีที่กำหนด (เช่น <= 150 เมตร)
        Employee->>LIFF: เลือกเวร และกด "บันทึกเวลา"
        LIFF->>API: POST JSON (code, line, GeoCode, shift, type)
        API->>DB: เริ่ม Transaction & ตรวจข้อมูลลงเวลาซ้ำ (IN -> OUT)
        API->>DB: INSERT ข้อมูลลงเวลา (workdate ตามกะ)
        API->>LINE: ส่ง Push Message แจ้งเตือนผลลงเวลา
        alt ส่ง LINE สำเร็จ
            API->>DB: Commit Transaction
            API-->>LIFF: { status: "success" }
            LIFF-->>Employee: แสดง Modal สำเร็จ & ปิดหน้าต่าง LIFF
        else ส่ง LINE ไม่สำเร็จ
            API->>DB: Rollback Transaction
            API-->>LIFF: { status: "error" }
        end
    else อยู่นอกรัศมี
        LIFF-->>Employee: แจ้งเตือนให้เข้าใกล้จุดเช็กอินในระยะที่กำหนด
    end
```

---

## Key Features (ความสามารถหลัก)

| Feature | Details |
| :--- | :--- |
| **LINE LIFF Integration** | เชื่อมต่อผ่าน `window.liff.init()` รับรหัสพนักงาน (`code`) และ LINE User ID (`user`) จาก URL Parameters พร้อมปิดหน้าต่าง LIFF อัตโนมัติหลังบันทึกสำเร็จ |
| **GPS Geofencing** | ดึงพิกัดความแม่นยำสูงผ่าน Geolocation API (`enableHighAccuracy: true`) และคำนวณระยะทางบนผิวโลกด้วยสูตร **Haversine** |
| **Interactive Map** | แสดงแผนที่ OpenStreetMap ผ่าน `react-leaflet` พร้อมหมุดตำแหน่งผู้ใช้ หมุดสถานที่ทำงาน วงกลมขอบเขตพื้นที่เช็กอิน และเส้นเชื่อมระยะทางเมื่อห่างเกิน 200 เมตร |
| **Shift & Overnight Logic** | รองรับกะการทำงาน 5 ประเภท พร้อมฟังก์ชัน `calDate()` ใน PHP สำหรับคำนวณ `workdate` ให้เวรบ่ายและเวรดึกข้ามเที่ยงคืน |
| **Auto IN / OUT & Transaction** | `servertest.php` ตรวจสอบประวัติการลงเวลาของพนักงานในวัน/กะเดียวกัน หากมีรายการอยู่แล้วจะสลับเป็น `OUT` และใช้ MySQL Transaction ป้องกันข้อมูลไม่ตรงกับแจ้งเตือน |

### Supported Shifts (กะการทำงานที่รองรับ)

| Code | ชื่อเวร | หมายเหตุการคำนวณวันที่ (`workdate`) |
| :--- | :--- | :--- |
| `NORMAL` | ปกติ | อ้างอิงวันที่ปัจจุบัน |
| `SMC` | SMC | อ้างอิงวันที่ปัจจุบัน |
| `LOMORNING` | เวรเช้า | อ้างอิงวันที่ปัจจุบัน |
| `LOAFTERNON` | เวรบ่าย | ช่วง `00:00 - 02:59` น. นับย้อนหลัง 1 วัน |
| `LONIGHT` | เวรดึก | ตั้งแต่ `22:00` น. เป็นต้นไป นับล่วงหน้า 1 วัน |

---

## Tech Stack

- **Frontend:** React 19, `@line/liff`, `leaflet`, `react-leaflet`, Bootstrap 5
- **Backend:** PHP (MySQLi Prepared Statements, cURL)
- **Database:** MySQL
- **External Services:** LINE LIFF SDK, LINE Messaging API (Push Message), OpenStreetMap Tiles

---

## Project Structure

```text
check-in-app/
├── public/                     # Static assets, manifest.json, index.html (LIFF SDK)
├── src/
│   ├── App.js                  # Main UI, GPS tracking, Haversine distance & Leaflet map
│   ├── App.css                 # Custom layout and modal styling
│   ├── Map.js                  # Embedded Google Map component
│   ├── Modal.js                # Reusable modal component
│   └── php/
│       ├── config.example.php  # Configuration template (DB & LINE Access Token)
│       ├── db.php              # MySQLi connection loader
│       ├── server.php          # Basic check-in endpoint + LINE push notification
│       └── servertest.php      # Transaction-safe endpoint with IN/OUT auto-toggle
├── .env.example                # Frontend environment variable template
└── package.json
```

---

## Database Schema Overview

ตารางบันทึกเวลาใน `src/php/servertest.php` (`zdata_1709104133031004400`) ใช้คอลัมน์หลักดังนี้:

- `employee_code` — รหัสพนักงาน
- `time_type` — ประเภทการลงเวลา (`IN` / `OUT`)
- `time_stamp` — วัน-เวลาที่บันทึก (`Y-m-d H:i:s`)
- `geocode` — พิกัด `latitude,longitude`
- `Geostamp` — Unix timestamp
- `checktype` — รูปแบบการเช็กอิน (`LO` สำหรับ Location)
- `shift` — รหัสเวร (`NORMAL`, `SMC`, `LOMORNING`, `LOAFTERNON`, `LONIGHT`)
- `workdate` — วันที่ปฏิบัติงานที่คำนวณตามกะ (`Y-m-d`)

---

## Setup & Configuration

### 1. Frontend (React)

1. คัดลอกไฟล์ `.env.example` เป็น `.env` แล้วกำหนดค่าจริง:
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
2. ติดตั้ง dependencies และรันโหมดพัฒนา:
   ```bash
   npm install
   npm start
   ```
3. Build สำหรับ Production:
   ```bash
   npm run build
   ```

### 2. Backend (PHP & MySQL)

1. คัดลอกไฟล์ `src/php/config.example.php` เป็น `src/php/config.php`:
   ```bash
   cp src/php/config.example.php src/php/config.php
   ```
2. ระบุค่าเชื่อมต่อ MySQL และ `line_channel_access_token` ใน `src/php/config.php` (หรือผ่าน Environment Variables)
3. Deploy ไฟล์ใน `src/php/` บน PHP server ของคุณ (ห้าม commit ไฟล์ `.env` และ `src/php/config.php` ลง Git)
