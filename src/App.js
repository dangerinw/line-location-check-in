import React, { useState, useEffect, useMemo, useRef } from 'react';
import './App.css';
import { MapContainer, TileLayer, Marker, Popup, Circle, Polyline, useMap } from 'react-leaflet';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'leaflet/dist/leaflet.css';
import Modal from './Modal'; // Assume this is your modal component
import L from 'leaflet';

const shiftMap = {
  'NORMAL': 'ปกติ',
  'SMC': 'SMC',
  'LOMORNING': 'เวรเช้า',
  'LOAFTERNON': 'เวรบ่าย',
  'LONIGHT': 'เวรดึก'
};

const COMPANY_LAT = Number(process.env.REACT_APP_COMPANY_LAT) || 13.7563;
const COMPANY_LNG = Number(process.env.REACT_APP_COMPANY_LNG) || 100.5018;
const MAX_DISTANCE = Number(process.env.REACT_APP_MAX_DISTANCE) || 150; // หน่วยเมตร
const API_URL = process.env.REACT_APP_API_URL || '';
const LIFF_ID = process.env.REACT_APP_LIFF_ID || '';
const IS_DEMO_MODE =
  process.env.REACT_APP_DEMO_MODE === 'true' ||
  !API_URL ||
  new URLSearchParams(window.location.search).get('demo') === 'true';
const MAX_REFRESH_COUNT = 5;

const calculateDistance = (lat1, lng1, lat2, lng2) => {
  const R = 6371e3;
  const toRad = (value) => (value * Math.PI) / 180;
  const dLat = toRad(lat2 - lat1);
  const dLng = toRad(lng2 - lng1);
  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
    Math.sin(dLng / 2) * Math.sin(dLng / 2);
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  return R * c;
};

function RecenterMap({ center }) {
  const map = useMap();
  useEffect(() => {
    map.setView(center, map.getZoom(), { animate: true });
  }, [center, map]);
  return null;
}

function App() {
  const [latitude, setLatitude] = useState(null);
  const [longitude, setLongitude] = useState(null);
  const [distance, setDistance] = useState(null);
  const [isInProximity, setIsInProximity] = useState(false);
  const [userLine, setUserLine] = useState(null);
  const [userCode, setUserCode] = useState(null);
  const [shift, setShift] = useState('NORMAL');
  const [loading, setLoading] = useState(false);
  const [showModal, setShowModal] = useState(false);  // Show modal state
  const [modalMessage, setModalMessage] = useState(''); // Message for the modal
  const [demoGpsMode, setDemoGpsMode] = useState('inside'); // 'inside' | 'outside' | 'real'
  const [demoLogs, setDemoLogs] = useState([]);

  const refreshCountRef = useRef(0);

  const customIcon1 = useMemo(() => new L.Icon({
    iconUrl: `${process.env.PUBLIC_URL}/hospital.png`,
    iconSize: [41, 41],
    iconAnchor: [23, 27],
    popupAnchor: [1, -34],
    shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.7.1/images/marker-shadow.png',
    shadowSize: [41, 41],
    shadowAnchor: [15, 30],
  }), []);

  const customIcon = useMemo(() => new L.Icon({
    iconUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.7.1/images/marker-icon.png',
    iconSize: [25, 41],
    iconAnchor: [12, 41],
    popupAnchor: [1, -34],
    shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.7.1/images/marker-shadow.png',
    shadowSize: [41, 41],
  }), []);

  const updateLocationState = (lat, lng) => {
    setLatitude(lat);
    setLongitude(lng);
    const calculatedDistance = calculateDistance(lat, lng, COMPANY_LAT, COMPANY_LNG);
    setDistance(calculatedDistance);
    setIsInProximity(calculatedDistance <= MAX_DISTANCE);
  };

  useEffect(() => {
    if (IS_DEMO_MODE && demoGpsMode !== 'real') {
      const offset = demoGpsMode === 'inside'
        ? { lat: 0.00028, lng: 0.00018 } // ~37m from target
        : { lat: 0.0024, lng: 0.0019 };  // ~335m from target
      updateLocationState(COMPANY_LAT + offset.lat, COMPANY_LNG + offset.lng);
      return;
    }

    let lastUpdate = 0;
    let watchId = null;
    refreshCountRef.current = 0;

    if (!navigator.geolocation) {
      if (!IS_DEMO_MODE) {
        alert('เบราว์เซอร์ไม่รองรับการดึงตำแหน่ง GPS');
      }
      return;
    }

    watchId = navigator.geolocation.watchPosition(
      (position) => {
        if (refreshCountRef.current >= MAX_REFRESH_COUNT) {
          if (watchId !== null) {
            navigator.geolocation.clearWatch(watchId);
          }
          return;
        }

        const now = Date.now();
        if (now - lastUpdate >= 5000 || lastUpdate === 0) {
          const { latitude: lat, longitude: lng } = position.coords;
          updateLocationState(lat, lng);

          refreshCountRef.current += 1;
          lastUpdate = now;

          if (refreshCountRef.current >= MAX_REFRESH_COUNT) {
            navigator.geolocation.clearWatch(watchId);
          }
        }
      },
      (error) => {
        console.error('เกิดข้อผิดพลาดในการดึงตำแหน่ง:', error);
        if (IS_DEMO_MODE) {
          setDemoGpsMode('inside');
        } else {
          alert('ไม่สามารถเข้าถึงตำแหน่ง กรุณาเปิด Location');
        }
      },
      {
        enableHighAccuracy: true,
        timeout: 10000,
        maximumAge: 0
      }
    );

    return () => {
      if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId);
      }
    };
  }, [demoGpsMode]);

  const sendData = (type) => {
    const resultData = {
      code: userCode,
      line: userLine,
      GeoCode: `${latitude},${longitude}`,
      type,
      distance,
      shift,
      checktype: "LO",
    };

    setLoading(true);

    if (IS_DEMO_MODE) {
      const hasExistingInSameShift = demoLogs.some(
        (log) => log.shift === shift && log.timeType === 'IN'
      );
      const resolvedType = hasExistingInSameShift && type === 'IN' ? 'OUT' : type;
      const now = new Date();
      const timeString = now.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });
      const dateTimeString = now.toLocaleString('th-TH');
      const shiftText = shiftMap[shift] || shift;

      setTimeout(() => {
        setDemoLogs((prev) => [
          {
            id: Date.now(),
            code: resultData.code,
            shift,
            shiftText,
            timeType: resolvedType,
            distance: distance ? distance.toFixed(1) : '0.0',
            timestamp: dateTimeString,
            lineMessage: `บันทึก ${shiftText} (${resolvedType}) สำเร็จแล้ว! ${dateTimeString}`,
          },
          ...prev,
        ]);
        setModalMessage(
          `บันทึกสำเร็จ (Demo Mode)\n\nบันทึก ${shiftText} (${resolvedType}) เวลา ${timeString} น. เรียบร้อยแล้ว`
        );
        setLoading(false);
        setShowModal(true);
      }, 350);
      return;
    }

    fetch(API_URL, {
      method: 'POST',
      body: JSON.stringify(resultData),
      headers: { 'Content-type': 'application/json; charset=UTF-8' },
    })
      .then(res => res.text())
      .then(text => {
        try {
          const data = JSON.parse(text);
          if (data.status === 'success') {
            const now = new Date();
            const timeString = now.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });
            const shiftText = shiftMap[shift] || shift;
            setModalMessage(`บันทึกสำเร็จ\n\nบันทึก ${shiftText} เวลา ${timeString} น. เรียบร้อยแล้ว`);
          } else {
            setModalMessage('บันทึกข้อมูลล้มเหลว');
          }
        } catch (error) {
          console.error('JSON parsing error:', error);
          setModalMessage('เกิดข้อผิดพลาดในการบันทึกข้อมูล');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        setModalMessage('เกิดข้อผิดพลาดในการบันทึกข้อมูล');
      })
      .finally(() => setLoading(false));

    setShowModal(true); // Show modal after attempting to send data
  };

  useEffect(() => {
    const urlParams = new URLSearchParams(window.location.search);
    setUserLine(urlParams.get("user") || (IS_DEMO_MODE ? "U_DEMO_LINE_USER" : null));
    setUserCode(urlParams.get("code") || (IS_DEMO_MODE ? "EMP-DEMO-01" : null));
  }, []);

  useEffect(() => {
    if (IS_DEMO_MODE) {
      return;
    }

    // ตรวจสอบว่ามี window.liff หรือไม่
    if (!window.liff) {
      console.error("LIFF SDK ไม่สามารถโหลดได้");
      return;
    }

    // เริ่มต้น LIFF ด้วย liffId จาก Environment Variable
    if (!LIFF_ID) {
      console.warn("ยังไม่ได้ตั้งค่า REACT_APP_LIFF_ID");
      return;
    }
    window.liff.init({ liffId: LIFF_ID })
      .then(() => {
        console.log("LIFF initialization successful!");
      })
      .catch((err) => {
        console.error("LIFF initialization error: ", err);
      });
  }, []);

  const handleModalClose = () => {
    setShowModal(false);

    if (IS_DEMO_MODE) {
      return;
    }

    if (!window.liff) {
      console.error("LIFF SDK ไม่ได้โหลดหรือไม่พร้อมใช้งาน");
      alert("LIFF SDK ไม่ได้โหลด");
      return;
    }

    if (modalMessage.includes('บันทึกสำเร็จ')) {
      if (window.close && !window.opener) {
        window.close();
      } else if (window.liff) {
        window.liff.close();
      }
    }
  };

  return (
    <div className="App container" style={{ fontFamily: '"Kanit", sans-serif' }}>
      {IS_DEMO_MODE && (
        <div className="alert alert-info mt-3 mb-2 text-start" role="alert">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <strong>Interactive Demo Mode</strong> — จำลองการทำงานร่วมกับ LINE LIFF, GPS Geofencing และ LINE Bot Notification (ไม่ต้องต่อ Backend จริง)
            </div>
            <div className="btn-group btn-group-sm" role="group" aria-label="Demo GPS Controls">
              <button
                type="button"
                className={`btn ${demoGpsMode === 'inside' ? 'btn-success' : 'btn-outline-success'}`}
                onClick={() => setDemoGpsMode('inside')}
              >
                อยู่ในพื้นที่ (~37 ม.)
              </button>
              <button
                type="button"
                className={`btn ${demoGpsMode === 'outside' ? 'btn-danger' : 'btn-outline-danger'}`}
                onClick={() => setDemoGpsMode('outside')}
              >
                อยู่นอกพื้นที่ (~335 ม.)
              </button>
              <button
                type="button"
                className={`btn ${demoGpsMode === 'real' ? 'btn-primary' : 'btn-outline-primary'}`}
                onClick={() => setDemoGpsMode('real')}
              >
                ใช้ GPS จริง
              </button>
            </div>
          </div>
        </div>
      )}

      <header className="App-header text-center py-4" style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', position: 'relative', justifyContent: 'space-between' }}>
        <div style={{ textAlign: 'center' }}>
          <h1 className="display-4">ระบบเข้าออกงาน UDCH</h1>
          <h2 className="lead">เข้าออกงานด้วยระบบ GPS Tracking!</h2>
          <p className="mb-0">รหัสพนักงาน: {userCode}</p>

          <div className="mx-auto mt-3">
            <h4>ตำแหน่งปัจจุบัน:</h4>
            <p style={{ fontSize: '70%' }}>Latitude: {latitude ? latitude.toFixed(6) : 'กำลังโหลด...'}</p>
            <p style={{ fontSize: '70%' }}>Longitude: {longitude ? longitude.toFixed(6) : 'กำลังโหลด...'}</p>
            <p>ระยะทางจากโรงพยาบาล: {distance !== null ? `${distance.toFixed(2)} เมตร` : 'กำลังโหลด...'}</p>
          </div>

          <div className="mt-1">
            <label>เลือกเวร:</label>
            <select
              className="mt-2"
              value={shift}
              onChange={(e) => setShift(e.target.value)}
              style={{ width: 'auto', display: 'block', marginTop: '8px', marginLeft: 'auto', marginRight: 'auto' }}
            >
              <option value="" disabled>-- เลือกเวร --</option>
              <option value="NORMAL">ปกติ</option>
              <option value="SMC">SMC</option>
              <option value="LOMORNING">เวรเช้า</option>
              <option value="LOAFTERNON">เวรบ่าย</option>
              <option value="LONIGHT">เวรดึก</option>
            </select>
          </div>

          {loading && <Modal message="กำลังบันทึกข้อมูล..." />}

          <div className="d-grid gap-2 col-6 mx-auto mt-5 mb-2">
            {isInProximity ? (
              <button
                onClick={() => sendData('IN')}
                className="btn btn-success btn-lg custom-btn"
                type="button"
                style={{ fontSize: '100%' }}
              >
                🙋 บันทึกเวลา
              </button>
            ) : (
              <p className="blinking-text">กำลังคำนวณระยะทาง โปรดอยู่ในระยะ {MAX_DISTANCE} เมตร</p>
            )}
          </div>
        </div>

        <div style={{ fontSize: '80%', color: '#888', position: 'absolute', bottom: '10px', right: '10px' }}>
          V.7.3  03/12/2026
        </div>
      </header>

      {latitude && longitude && (
        <div className="my-4">
          <MapContainer center={[latitude, longitude]} zoom={17} style={{ height: '300px', width: '100%' }}>
            <RecenterMap center={[latitude, longitude]} />
            <TileLayer url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
            <Marker position={[latitude, longitude]} icon={customIcon}>
              <Popup>คุณอยู่ที่นี่</Popup>
            </Marker>
            {distance > 200 && (
              <Polyline positions={[[latitude, longitude], [COMPANY_LAT, COMPANY_LNG]]} color="red" />
            )}
            <Marker position={[COMPANY_LAT, COMPANY_LNG]} icon={customIcon1}>
              <Popup>โรงพยาบาล</Popup>
            </Marker>
            <Circle center={[COMPANY_LAT, COMPANY_LNG]} radius={MAX_DISTANCE} color="blue" fillColor="blue" fillOpacity={0.2} />
          </MapContainer>
        </div>
      )}

      {IS_DEMO_MODE && demoLogs.length > 0 && (
        <div className="card my-4 text-start shadow-sm">
          <div className="card-header bg-success text-white">
            <strong>LINE Bot Push Notification Preview (Demo Log)</strong>
          </div>
          <ul className="list-group list-group-flush">
            {demoLogs.map((log) => (
              <li key={log.id} className="list-group-item">
                <div className="d-flex justify-content-between align-items-center">
                  <span className={`badge ${log.timeType === 'IN' ? 'bg-primary' : 'bg-warning text-dark'}`}>
                    {log.timeType} • {log.shiftText}
                  </span>
                  <small className="text-muted">ระยะห่าง {log.distance} ม.</small>
                </div>
                <div className="mt-1">{log.lineMessage}</div>
              </li>
            ))}
          </ul>
        </div>
      )}

      {showModal && (
        <>
          <div className="modal-backdrop fade show" style={{ zIndex: 1040 }}></div>

          <div className="modal fade show" tabIndex="-1" role="dialog" style={{ display: 'block', zIndex: 1050 }}>
            <div className="modal-dialog" role="document">
              <div className="modal-content">
                <div className="modal-header">
                  <h5 className="modal-title">ผลการบันทึกข้อมูล</h5>
                  <button type="button" className="close" data-dismiss="modal" aria-label="Close" onClick={handleModalClose}>
                    <span aria-hidden="true">&times;</span>
                  </button>
                </div>
                <div className="modal-body text-center">
                  <p style={{ whiteSpace: 'pre-line' }}>{modalMessage}</p>
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-secondary" onClick={handleModalClose}>
                    ปิด
                  </button>
                  {!IS_DEMO_MODE && (
                    <button type="button" className="btn btn-primary" onClick={() => window.location.reload()}>
                      ดู
                    </button>
                  )}
                </div>
              </div>
            </div>
          </div>
        </>
      )}
    </div>
  );
}

export default App;
